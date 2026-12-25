<?php
// includes/Submit.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * AJAX submission endpoint.
 *
 * Ordering matters here and is deliberate: cheap local checks (nonce, honeypot,
 * signed timestamp, rate limit) run before anything that costs a remote round
 * trip (reCAPTCHA) or touches the disk (uploads), so a flood costs the server
 * almost nothing.
 */
final class Submit
{
    private const DUPLICATE_WINDOW = 300; // 5 minutes

    private Uploads $uploads;

    public function __construct()
    {
        $this->uploads = new Uploads();
    }

    public function hooks(): void
    {
        add_action('wp_ajax_cfl_submit',        [$this, 'handle']);
        add_action('wp_ajax_nopriv_cfl_submit', [$this, 'handle']);
    }

    /** The AJAX endpoint: the browser script posts here with fetch(). */
    public function handle(): void
    {
        try {
            $payload = $this->process($_POST, $_FILES ?? [], true);
        } catch (SubmitRejected $e) {
            wp_send_json_error(['code' => $e->reason, 'message' => $e->getMessage()]);
        }

        wp_send_json_success($payload);
    }

    /**
     * Every gate, in order, shared by the AJAX endpoint and the plain-POST fallback.
     *
     * @param array<string,mixed> $post  The request body (still slashed, like $_POST).
     * @param array<string,mixed> $files The $_FILES array.
     * @param bool $check_nonce The AJAX endpoint checks the form nonce. The plain-POST fallback cannot: it exists for
     *                          visitors whose AJAX is blocked, and the only cure for the expired nonce a page cache
     *                          serves is the AJAX refresh (cfl_refresh_nonce), which is blocked too. Its CSRF guard is
     *                          instead the browser's own Origin / Sec-Fetch-Site headers (Security::cross_site_problem,
     *                          checked by FallbackPost before this runs). The signed timestamp, honeypot, rate limit
     *                          and reCAPTCHA run on both paths.
     * @return array<string,mixed> The success payload (entry_id, message, redirect or warning).
     * @throws SubmitRejected
     */
    public function process(array $post, array $files, bool $check_nonce): array
    {
        $form_id = isset($post['form_id']) ? (int) $post['form_id'] : 0;

        if ($form_id <= 0 || get_post_type($form_id) !== 'coco_form') {
            $this->fail('invalid_form', __('This form is no longer available.', 'coco-form-lite'));
        }

        if ($check_nonce && !wp_verify_nonce((string) ($post['_wpnonce'] ?? ''), 'cfl_submit_' . $form_id)) {
            // Almost always a page-cache serving a nonce older than 24h.
            $this->fail('bad_nonce', __('Your session expired. Please reload the page and try again.', 'coco-form-lite'));
        }

        if ((string) get_post_meta($form_id, '_cfl_is_active', true) !== '1') {
            $this->fail('inactive', __('This form is not accepting submissions right now.', 'coco-form-lite'));
        }

        $ip = Security::client_ip();

        // --- Cheap, local anti-abuse first -------------------------------
        $raw = wp_unslash($post);

        // The plain-POST retry of a submission whose AJAX answer was lost: same answer, nothing stored or sent again.
        $sid     = Security::submit_id($raw);
        $earlier = Security::earlier_result($form_id, $sid);
        if ($earlier !== null) {
            return $earlier;
        }

        foreach ([
            Security::check_honeypot($form_id, $raw),
            Security::verify_timestamp((string) ($raw['_cfl_ts'] ?? ''), $form_id),
            Security::check_rate_limit($form_id, $ip),
        ] as $check) {
            if (is_wp_error($check)) {
                $this->fail($check->get_error_code(), $check->get_error_message());
            }
        }

        // --- Field extraction + server-side contract ---------------------
        $form_html = (string) get_post_meta($form_id, '_cfl_form_html', true);
        $spec      = Validator::spec_for($form_id, $form_html);
        $fields    = $this->extract_fields($form_id, $raw, $spec);

        $validated = Validator::validate($fields, $spec, Settings::bool('strict_fields'));
        if ($validated['error'] instanceof \WP_Error) {
            $this->fail($validated['error']->get_error_code(), $validated['error']->get_error_message());
        }
        $fields = $validated['fields'];

        // A spam rule never throws a message away. Something the visitor can put right (links, a one-letter name, a
        // temporary address) is refused with the reason, and a copy is kept; anything else is held and the visitor
        // thanked, because «try again» would not help them and would teach a spammer. Both land in the Spam folder.
        $spam    = $this->check_spam($fields, $spec);
        $refused = is_wp_error($spam) && !self::is_held($spam);

        if (!$refused && $this->is_duplicate_submission($form_id, $fields, $ip)) {
            $this->fail('duplicate', __('We already received that message. Please wait a few minutes before sending it again.', 'coco-form-lite'));
        }

        // --- Expensive checks last ---------------------------------------
        // Before anything is kept: without a good token nothing is stored, or a robot could fill the Spam folder.
        $captcha = $this->verify_captcha($form_id, (string) ($raw['recaptcha_token'] ?? ''));
        if (is_wp_error($captcha) && !self::is_held($captcha)) {
            $this->fail($captcha->get_error_code(), $captcha->get_error_message());
        }

        if ($refused) {
            $this->keep_refused($form_id, $fields, $files, $ip, $raw, $spam);
            $this->fail($spam->get_error_code(), $spam->get_error_message());
        }
        $held = is_wp_error($spam) ? $spam : (is_wp_error($captcha) ? $captcha : null);

        // --- One request per submit id from here on ------------------------
        // The AJAX call can still be running at the origin when the browser already gave up on it (a CDN timeout) and
        // sent the plain-POST retry: only the request holding the claim may store and send.
        $claim = Security::claim_submission($form_id, $sid);
        if ($claim === null) {
            $earlier = Security::earlier_result($form_id, $sid);
            if ($earlier !== null) {
                return $earlier;
            }
            $this->fail('in_progress', __('Your message is already being sent. Please wait a moment and check before sending it again.', 'coco-form-lite'));
        }

        try {
            // The holder may have finished between the first look and the claim.
            $earlier = Security::earlier_result($form_id, $sid);
            if ($earlier !== null) {
                return $earlier;
            }

            // What costs nothing found nothing. Now: the same text was judged spam before, and last the AI, which costs
            // money and seconds: once per message, so only here, under the claim.
            $held ??= SpamFolder::seen_before($form_id, $fields);
            $ai     = $held === null ? AiCheck::look($form_id, $fields, $spec, $files) : null;
            $held ??= AiCheck::hold($ai);

            return $this->deliver($form_id, $fields, $files, $ip, $raw, $sid, $held, $ai);
        } finally {
            Security::release_submission($form_id, $sid, $claim);
        }
    }

    /**
     * Store, mail and answer: the side effects, run only by the request that holds the submit-id claim.
     *
     * @param array<string,string> $fields Validated.
     * @param array<string,mixed>  $files
     * @param array<string,mixed>  $raw    Unslashed request body.
     * @param \WP_Error|null       $held   Why this goes to the Spam folder: stored, not mailed, and the hooks of a real
     *                                     submission do not run (a theme mails the visitor from cfl_after_submit).
     * @param array<string,mixed>|null $ai What the AI said, for the entry.
     * @return array<string,mixed>
     * @throws SubmitRejected
     */
    private function deliver(int $form_id, array $fields, array $files, string $ip, array $raw, string $sid, ?\WP_Error $held = null, ?array $ai = null): array
    {
        if ($held === null) {
            /**
             * Fires after every validation gate has passed, before any file is
             * written or mail is sent. Returning a WP_Error from a listener is not
             * supported; use `cfl_pre_submit_check` for that.
             */
            do_action('cfl_before_submit', $form_id, $fields);

            $gate = apply_filters('cfl_pre_submit_check', true, $form_id, $fields);
            if (is_wp_error($gate)) {
                $this->fail($gate->get_error_code(), $gate->get_error_message());
            }
        }

        $uploaded = $this->uploads->handle($form_id, $files);
        if (is_wp_error($uploaded)) {
            $this->fail($uploaded->get_error_code(), $uploaded->get_error_message());
        }

        // Store first, then mail. If wp_mail() dies on a misconfigured SMTP the
        // submission is still on record — previously it was stored either way
        // but the visitor was told to retry, and the duplicate guard then
        // blocked the retry for five minutes.
        $lock     = '';
        $entry_id = $this->store_entry($form_id, $fields, $uploaded, $ip, (string) ($raw['_cfl_user_agent'] ?? ''), $held, $lock);
        if ($ai !== null && $entry_id > 0) {
            update_post_meta($entry_id, AiCheck::META, wp_slash($ai));
        }

        if ($held !== null) {
            Security::release_submission($form_id, 'entry-' . $entry_id, $lock); // nothing is mailed here
            if ($entry_id <= 0) {
                Uploads::delete_files($uploaded);
                $this->fail('not_saved', __('Your message could not be saved or sent. Please try again in a few minutes.', 'coco-form-lite'));
            }

            $payload = $this->accepted_payload($form_id, $entry_id); // the same answer as for a real message
            Security::remember_result($form_id, $sid, $payload);
            $this->remember_submission($form_id, $fields, $ip);
            if ($held->get_error_code() === 'ai_spam') {
                SpamFolder::remember_text($entry_id);
            }
            SpamFolder::queue_digest();
            do_action('cfl_held_as_spam', $form_id, $entry_id, (string) $held->get_error_code());

            return $payload;
        }

        // This request holds the entry's lock since store_entry(), so «Send again» cannot mail it before or beside us.
        try {
            // Remembered at once: if the mail step dies, a retry still finds the entry instead of storing a second one.
            // Only a real entry: store_entry() answers 0 when the insert failed, and that is nothing to replay.
            if ($entry_id > 0) {
                Security::remember_result($form_id, $sid, ['entry_id' => $entry_id, 'message' => $this->success_message($form_id)]);
            }

            $result = $this->send_notification_email($form_id, $entry_id, $fields, $uploaded, $ip);
            $this->record_email_result($entry_id, $result);
            $sent = $result['sent'];
        } finally {
            Security::release_submission($form_id, 'entry-' . $entry_id, $lock);
        }
        if ($entry_id <= 0) {
            Uploads::delete_files($uploaded); // no entry names them, and the mail carried them
        }

        do_action('cfl_after_submit', $form_id, $entry_id, $sent);
        if ($sent) {
            $this->reply_to_visitor($form_id, $entry_id, $fields);
        }

        if ($entry_id <= 0 && !$sent) {
            // Neither stored nor sent: the message is lost unless the visitor sends it again. Say so.
            $this->log(sprintf('Form #%d: the entry could not be stored and the notification mail failed.', $form_id));
            $this->fail('not_saved', __('Your message could not be saved or sent. Please try again in a few minutes.', 'coco-form-lite'));
        }

        if (!$sent) {
            // The entry is safe; say so rather than implying the message was lost.
            $this->log(sprintf('Mail delivery failed for form #%d, entry #%d.', $form_id, $entry_id));
            $payload = [
                'entry_id' => $entry_id,
                'warning'  => self::mail_warning(),
                'message'  => $this->success_message($form_id),
            ];
            Security::remember_result($form_id, $sid, $payload);
            return $payload;
        }

        $this->remember_submission($form_id, $fields, $ip);

        $payload = $this->accepted_payload($form_id, $entry_id);
        Security::remember_result($form_id, $sid, $payload);

        return $payload;
    }

    /** @return array<string,mixed> What the browser gets for an accepted message. */
    private function accepted_payload(int $form_id, int $entry_id): array
    {
        return array_filter([
            'entry_id' => $entry_id,
            'message'  => $this->success_message($form_id),
            'redirect' => $this->resolve_redirect($form_id),
        ]);
    }

    /**
     * A refused message the visitor was asked to correct: keep the text, once. Chosen files are only
     * counted: the form is about to be sent again, with them.
     *
     * @param array<string,string> $fields
     * @param array<string,mixed>  $files
     * @param array<string,mixed>  $raw
     */
    private function keep_refused(int $form_id, array $fields, array $files, string $ip, array $raw, \WP_Error $why): void
    {
        $key = $this->duplicate_key($form_id, $fields, $ip) . '_kept';
        if (get_transient($key)) {
            return;
        }

        $lock     = '';
        $entry_id = $this->store_entry($form_id, $fields, [], $ip, (string) ($raw['_cfl_user_agent'] ?? ''), $why, $lock);
        Security::release_submission($form_id, 'entry-' . $entry_id, $lock);
        if ($entry_id <= 0) {
            return;
        }
        set_transient($key, 1, self::DUPLICATE_WINDOW);
        update_post_meta($entry_id, '_cfl_spam_asked', '1');

        $chosen = 0;
        foreach ($files as $file) {
            $chosen += count(array_filter((array) ($file['name'] ?? []), static fn($name): bool => $name !== ''));
        }
        if ($chosen > 0) {
            update_post_meta($entry_id, '_cfl_spam_files', (string) $chosen);
        }

        SpamFolder::queue_digest();
        do_action('cfl_held_as_spam', $form_id, $entry_id, (string) $why->get_error_code());
    }

    /** Whether a spam rule's answer means «hold it and thank the visitor» rather than «say what to correct». */
    private static function is_held(\WP_Error $error): bool
    {
        return !empty(((array) $error->get_error_data())['hold']);
    }

    /**
     * Mail a stored entry the client never got: «Not spam», or a notification that failed. Two clicks, or two people,
     * send one mail: the claim lets one of them in, and what is already sent is not sent again. A message whose result
     * is not known (see mail_state()) is sent when this is called: the callers leave that to a person who looked.
     *
     * A message that was held runs the submission hooks here, once: they have not run for it (`_cfl_hooks_due`).
     *
     * @return string 'sent', 'failed', 'already' (it was mailed before), 'busy' (another request is at it, or the
     *                database refuses: nothing was done) or 'missing' (not a readable entry of the inbox)
     */
    public function send_stored(int $entry_id): string
    {
        if (get_post_type($entry_id) !== 'coco_form_entry') {
            return 'missing';
        }

        $form_id = (int) get_post_meta($entry_id, '_cfl_form_id', true);
        $claim   = Security::claim_submission($form_id, 'entry-' . $entry_id);
        if ($claim === null || $claim === '') {
            return 'busy'; // '' = the database refused the claim: rather not now than twice
        }

        try {
            clean_post_cache($entry_id); // read what the request before this one wrote
            $fields = get_post_meta($entry_id, '_cfl_fields', true);
            if ($form_id <= 0 || !is_array($fields) || get_post_status($entry_id) !== 'private') {
                return 'missing'; // one that cannot be read would go out empty
            }

            // All of it is read here, in one query with the fields: taking a note off makes WordPress forget the entry,
            // and a second read that fails would send the message without its files, as sent.
            $uploaded  = array_filter((array) get_post_meta($entry_id, '_cfl_uploaded_files', true), 'is_array');
            $ip        = (string) get_post_meta($entry_id, '_cfl_sender_ip', true);
            $hooks_due = get_post_meta($entry_id, '_cfl_hooks_due', true) === '1';
            $state     = self::mail_state($entry_id);
            if ($state === 'sent') {
                return 'already';
            }
            if (!self::readable($form_id)) {
                return 'busy'; // its recipients are unknown: the message would go to the site's admin instead
            }

            // Both notes go before the mail and the hooks do: what cannot be noted is not begun.
            if ($state === 'failed' && !delete_post_meta($entry_id, '_cfl_sent')) {
                return 'busy';
            }
            if ($hooks_due && !delete_post_meta($entry_id, '_cfl_hooks_due')) {
                update_post_meta($entry_id, '_cfl_sent', '0');
                return 'busy';
            }

            if ($hooks_due) {
                do_action('cfl_before_submit', $form_id, $fields);
            }

            $result = $this->send_notification_email($form_id, $entry_id, $fields, $uploaded, $ip);
            $this->record_email_result($entry_id, $result);

            if ($hooks_due) {
                do_action('cfl_after_submit', $form_id, $entry_id, $result['sent']);
            }
            if ($result['sent']) {
                $this->reply_to_visitor($form_id, $entry_id, $fields);
            }

            return $result['sent'] ? 'sent' : 'failed';
        } finally {
            Security::release_submission($form_id, 'entry-' . $entry_id, $claim);
        }
    }

    /** Only when the owner has the message: «we received it» must be true. */
    private function reply_to_visitor(int $form_id, int $entry_id, array $fields): void
    {
        try {
            Mails::reply($form_id, $entry_id, $fields, $this->get_email_config($form_id, $fields)['from']);
        } catch (\Throwable $e) { // the message is delivered: nothing here may change what the visitor reads
            $this->log('reply to the visitor: ' . $e->getMessage());
        }
    }

    /** One answer per field of the form, for a test and a preview. @return array<string,string> */
    public static function example_fields(int $form_id, string $to): array
    {
        $fields = [];
        foreach (Validator::spec_for($form_id, (string) get_post_meta($form_id, '_cfl_form_html', true)) as $name => $rules) {
            $fields[$name] = match (true) {
                ($rules['type'] ?? '') === 'file'      => '',
                ($rules['type'] ?? '') === 'email'     => $to,
                !empty($rules['options'])              => (string) (array_values(array_filter($rules['options']))[0] ?? ''),
                ($rules['type'] ?? '') === 'textarea'  => __('This is a test. If you can read it, messages from this form arrive.', 'coco-form-lite'),
                default                                => __('Example', 'coco-form-lite'),
            };
        }

        return $fields;
    }

    /** The form's mail with example answers, to one address only. Nothing is stored and no hook of a submission runs. */
    public function send_test(int $form_id, string $to): bool
    {
        $fields = self::example_fields($form_id, $to);
        $only = static function (array $config) use ($to): array {
            /* translators: %s: the form's email subject */
            return ['to' => [$to], 'cc' => [], 'bcc' => [], 'subject' => sprintf(__('[Test] %s', 'coco-form-lite'), $config['subject'])] + $config;
        };

        return $this->send_notification_email($form_id, 0, $fields, [], '', $only)['sent'];
    }

    /** Reads a form's settings into memory. False when the database did not answer: WordPress would call them empty. */
    private static function readable(int $form_id): bool
    {
        global $wpdb;

        // Asked anew, and an empty answer is not kept: WordPress remembers a failed read as «no settings», and
        // clean_post_cache() does nothing while the post itself cannot be read.
        wp_cache_delete($form_id, 'post_meta');
        $wpdb->last_error = '';
        get_post_meta($form_id);
        if ($wpdb->last_error === '') {
            return true;
        }
        wp_cache_delete($form_id, 'post_meta');

        return false;
    }

    /**
     * What is known about an entry's mail. No note at all means that it is on its way right now, or that the server
     * stopped (or could not write) between the mail and the note: it may have arrived.
     *
     * @return string 'sent', 'failed' (also: held, never sent) or 'unknown'
     */
    public static function mail_state(int $entry_id): string
    {
        return match ((string) get_post_meta($entry_id, '_cfl_sent', true)) {
            '1'     => 'sent',
            '0'     => 'failed',
            default => 'unknown',
        };
    }

    /** Shown when the entry was stored but the notification mail failed (AJAX answer and the plain-POST page). */
    public static function mail_warning(): string
    {
        return __('Your message was received, but the notification email could not be delivered.', 'coco-form-lite');
    }

    /* ============================================================
     *   FIELD EXTRACTION
     * ============================================================ */

    /**
     * @param array<string,mixed> $raw   Already unslashed.
     * @param array<string,array<string,mixed>> $spec
     * @return array<string,string|string[]> A multi-choice field stays a list until Validator has checked each choice.
     */
    private function extract_fields(int $form_id, array $raw, array $spec): array
    {
        $reserved = array_merge(Validator::RESERVED, [Security::honeypot_name($form_id)]);

        $fields = [];

        foreach ($raw as $key => $value) {
            $key = sanitize_text_field((string) $key);
            $key = preg_replace('/\[\]$/', '', $key) ?? $key;

            if ($key === '' || in_array($key, $reserved, true)) {
                continue;
            }

            // sanitize_text_field() collapses newlines, so every textarea used to
            // arrive as one run-on line and the nl2br() in the mail builder was
            // a no-op. Multi-line fields get the textarea-aware sanitiser.
            $multiline = ($spec[$key]['type'] ?? '') === 'textarea';

            if (is_array($value)) {
                $parts = array_map(
                    static fn($item): string => $multiline
                        ? sanitize_textarea_field((string) $item)
                        : sanitize_text_field((string) $item),
                    $value
                );
                $fields[$key] = array_values(array_filter($parts, static fn($p) => $p !== ''));
                continue;
            }

            $fields[$key] = $multiline
                ? sanitize_textarea_field((string) $value)
                : sanitize_text_field((string) $value);
        }

        return $fields;
    }

    /* ============================================================
     *   SPAM
     * ============================================================ */

    /**
     * The error's data: 'detail' = what the rule saw (for the Spam folder), 'hold' = the visitor cannot put it right,
     * so say thank you and hold the message (see process()).
     *
     * @param array<string,array<string,mixed>> $spec
     */
    private function check_spam(array $fields, array $spec): true|\WP_Error
    {
        if (Settings::bool('block_disposable_emails')) {
            foreach ($fields as $value) {
                if (is_email((string) $value) && $this->is_disposable_email((string) $value)) {
                    return new \WP_Error('disposable_email', __('Please use a permanent email address.', 'coco-form-lite'), ['detail' => '']);
                }
            }
        }

        // Field by field (a phrase cannot straddle two fields), the public message stays generic.
        $hit = Settings::find_forbidden($fields, Settings::str('forbidden_words'));
        if ($hit !== null) {
            $this->log('Forbidden phrase matched: ' . $hit); // the phrase, never the visitor's text
            return new \WP_Error('forbidden_content', __('Your message contains content we cannot accept.', 'coco-form-lite'), ['detail' => $hit, 'hold' => true]);
        }

        // Settings → Spam prevention → Refuse bot-style names (KevinexhabNH, or one value in first and last name).
        if (Settings::bool('block_bot_names')) {
            $why = Settings::bot_name_problem($fields, $spec);
            if ($why !== '') {
                $this->log('Bot-style name: ' . $why);
                return new \WP_Error('bot_name', $why === 'short'
                    ? __('Please enter your full name.', 'coco-form-lite')
                    : __('Please check the name you entered.', 'coco-form-lite'), ['detail' => $why, 'hold' => $why === 'pattern']);
            }
        }

        // Settings → Spam prevention → Links allowed in a message. Fields the form declares as url (a «Website»
        // field) or hidden hold links by design and are not counted.
        $limit = trim(Settings::str('max_links'));
        if ($limit !== '') {
            $limit = max(0, (int) $limit);
            $links = 0;
            foreach ($fields as $name => $value) {
                $type = $spec[$name]['type'] ?? '';
                if ($type === 'url' || $type === 'hidden') {
                    continue;
                }
                foreach ((array) $value as $part) {
                    $links += Settings::count_links(is_scalar($part) ? (string) $part : '');
                }
            }
            if ($links > $limit) {
                $this->log('Links over the limit: ' . $links . ' > ' . $limit);
                return new \WP_Error('too_many_links', $limit === 0
                    ? __('Please remove the links from your message.', 'coco-form-lite')
                    : sprintf(
                        /* translators: %d: number of links allowed in one message */
                        _n('Please use at most %d link in your message.', 'Please use at most %d links in your message.', $limit, 'coco-form-lite'),
                        $limit
                    ), ['detail' => $links . ' > ' . $limit]);
            }
        }

        return true;
    }

    private function duplicate_key(int $form_id, array $fields, string $ip): string
    {
        ksort($fields); // Field order in $_POST is not stable; the content is.
        return 'cfl_sub_' . $form_id . '_' . substr(md5(wp_json_encode($fields) . '|' . $ip), 0, 20);
    }

    private function is_duplicate_submission(int $form_id, array $fields, string $ip): bool
    {
        return (bool) get_transient($this->duplicate_key($form_id, $fields, $ip));
    }

    /**
     * Marked only once the message actually went out. The old code set the flag
     * during the check, so a submission that failed downstream still poisoned
     * the retry.
     */
    private function remember_submission(int $form_id, array $fields, string $ip): void
    {
        set_transient($this->duplicate_key($form_id, $fields, $ip), 1, self::DUPLICATE_WINDOW);
    }

    private function is_disposable_email(string $email): bool
    {
        $at = strrchr($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = strtolower(substr($at, 1));
        if ($domain === '') {
            return false;
        }

        static $disposables = null;
        if ($disposables === null) {
            $disposables = [];
            foreach ([__DIR__ . '/disposable-domains.json', plugin_dir_path(__DIR__) . 'disposable-domains.json'] as $file) {
                if (is_readable($file)) {
                    $decoded = json_decode((string) file_get_contents($file), true);
                    if (is_array($decoded)) {
                        // Flip to a hash map: in_array() over a ~100k entry list
                        // is a linear scan on every submission.
                        $disposables = array_fill_keys(array_map('strtolower', $decoded), true);
                        break;
                    }
                }
            }
        }

        // Subdomains of a blocked domain are blocked too (mail.10minutemail.com).
        $parts = explode('.', $domain);
        while (count($parts) >= 2) {
            if (isset($disposables[implode('.', $parts)])) {
                return true;
            }
            array_shift($parts);
        }

        return false;
    }

    /* ============================================================
     *   reCAPTCHA
     * ============================================================ */

    /**
     * Fail-closed. The previous condition was
     * `if ($secret && $token && !verify($secret, $token))` — omitting
     * `recaptcha_token` skipped verification entirely, which is precisely what
     * an automated poster does. If a secret is configured, a valid token is now
     * mandatory.
     */
    private function verify_captcha(int $form_id, string $token): true|\WP_Error
    {
        $secret = Settings::str('recaptcha_secret');
        if ($secret === '') {
            return true;
        }

        if ($token === '') {
            return new \WP_Error('recaptcha_missing', __('Spam protection did not load. Please reload the page and try again.', 'coco-form-lite'));
        }

        $response = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
            'timeout' => 8,
            'body'    => [
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => Security::client_ip(),
            ],
        ]);

        if (is_wp_error($response)) {
            // Google unreachable. Blocking every visitor because of an outage on
            // someone else's network is worse than the spam it prevents — the
            // honeypot, signed timestamp and rate limiter still applied.
            $this->log('reCAPTCHA transport error: ' . $response->get_error_message());
            return true;
        }

        if (wp_remote_retrieve_response_code($response) !== 200) {
            $this->log('reCAPTCHA HTTP ' . wp_remote_retrieve_response_code($response));
            return true;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($body)) {
            return new \WP_Error('recaptcha_failed', __('Spam protection check failed. Please try again.', 'coco-form-lite'));
        }

        if (empty($body['success'])) {
            $codes = implode(', ', (array) ($body['error-codes'] ?? []));
            $this->log('reCAPTCHA rejected: ' . $codes);

            // A bad/mismatched secret is the admin's problem, not the visitor's.
            if (array_intersect(['invalid-input-secret', 'missing-input-secret'], (array) ($body['error-codes'] ?? []))) {
                return true;
            }

            return new \WP_Error('recaptcha_failed', __('Spam protection check failed. Please reload the page and try again.', 'coco-form-lite'));
        }

        // The token must have been made for THIS form action on THIS site (see Security::captcha_problem).
        $problem = Security::captcha_problem($body, Security::CAPTCHA_ACTION, Security::allowed_hosts($form_id));
        if ($problem !== '') {
            $this->log(sprintf('reCAPTCHA token refused: %s mismatch (action «%s», hostname «%s»).', $problem, (string) ($body['action'] ?? ''), (string) ($body['hostname'] ?? '')));
            return new \WP_Error('recaptcha_failed', __('Spam protection check failed. Please reload the page and try again.', 'coco-form-lite'));
        }

        if (isset($body['score'])) {
            $threshold =(float) apply_filters('cfl_recaptcha_threshold', Settings::float('recaptcha_threshold', 0.5), $form_id);
            if ((float) $body['score'] < $threshold) {
                $this->log(sprintf('reCAPTCHA score %.2f below threshold %.2f.', (float) $body['score'], $threshold));
                return new \WP_Error('recaptcha_low_score', __('Your submission was flagged as automated. Please try again.', 'coco-form-lite'), [
                    'detail' => sprintf('%.2f < %.2f', (float) $body['score'], $threshold),
                    'hold'   => true,
                ]);
            }
        }

        return true;
    }

    /* ============================================================
     *   EMAIL
     * ============================================================ */

    /** @param (callable(array<string,mixed>):array<string,mixed>)|null $change Changes recipients and subject (the test mail). */
    private function send_notification_email(int $form_id, int $entry_id, array $fields, array $uploaded, string $ip, ?callable $change = null): array
    {
        $config = $this->get_email_config($form_id, $fields);
        if ($change !== null) {
            $config = $change($config);
        }

        if ($config['to'] === []) {
            $this->log(sprintf('Form #%d has no valid recipient.', $form_id));
            return ['sent' => false, 'to' => [], 'cc' => [], 'bcc' => [], 'reply_to' => null, 'invalid' => ['no-recipient']];
        }

        $body    = $this->email_body($form_id, $entry_id, $fields, $uploaded, $ip, $config['subject']);
        $body    = (string) apply_filters('cfl_email_body', $body, $form_id, $fields);
        $subject = (string) apply_filters('cfl_email_subject', $config['subject'], $form_id, $fields);
        $headers = $this->build_headers($config['from'], $config['cc'], $config['bcc'], $config['reply_to']);

        $attachments = [];
        // Without an entry there is no page to open the files from: the mail is the only place left for them.
        if ($uploaded !== [] && ($entry_id <= 0 || get_post_meta($form_id, '_cfl_attach_uploads', true) === '1')) {
            $attachments = array_values(array_filter(array_column($uploaded, 'path'), 'is_file'));
        }

        // wp_mail() throws on some SMTP plugins instead of returning false.
        try {
            $sent = (bool) wp_mail($config['to'], $subject, $body, $headers, $attachments);
        } catch (\Throwable $e) {
            $this->log('wp_mail threw: ' . $e->getMessage());
            $sent = false;
        }

        return [
            'sent'     => $sent,
            'to'       => $config['to'],
            'cc'       => $config['cc'],
            'bcc'      => $config['bcc'],
            'reply_to' => $config['reply_to'],
            'invalid'  => $config['invalid_headers'],
        ];
    }

    /**
     * In the look chosen for the form (Mails), else the template of before 1.7.0.
     *
     * @param array<string,string>|null $with A look that is not saved yet.
     */
    private function email_body(int $form_id, int $entry_id, array $fields, array $uploaded, string $ip, string $subject, ?array $with = null): string
    {
        $entry = $entry_id > 0 ? self::entry_admin_url($entry_id) : AdminEntries::list_url('inbox');

        return Mails::owner($form_id, $fields, ['subject' => $subject, 'files' => $uploaded !== [] ? $this->build_uploaded_files_html($uploaded, $entry_id) : '', 'ip' => $ip, 'entry' => $entry], $with)
            ?? strtr($this->load_email_template(), [
                '%%subject%%'     => esc_html($subject),
                '%%form_fields%%' => $this->build_form_fields_html($fields, $uploaded, $entry_id),
                '%%site_url%%'    => esc_url(home_url('/')),
                '%%site_name%%'   => esc_html((string) get_bloginfo('name')),
                '%%visitor_ip%%'  => esc_html($ip !== '' ? $ip : __('Unknown', 'coco-form-lite')),
                '%%entry_url%%'   => esc_url($entry),
                '%%date%%'        => esc_html((string) wp_date(get_option('date_format') . ' ' . get_option('time_format'))),
            ]);
    }

    /** @param array<string,string> $with Look and HTML on the screen. @return array{0:string,1:string} subject, HTML */
    public function preview_mail(int $form_id, array $fields, array $with): array
    {
        $subject = $this->get_email_config($form_id, $fields)['subject'];

        return [$subject, $this->email_body($form_id, 0, $fields, [], '203.0.113.7', $subject, $with)];
    }

    public function get_email_config(int $form_id, array $fields): array
    {
        $to = $this->normalize_email_list((string) get_post_meta($form_id, '_cfl_email_to', true));
        if ($to === []) {
            $to = $this->normalize_email_list((string) get_option('admin_email'));
        }

        $subject = trim((string) get_post_meta($form_id, '_cfl_email_subject', true));
        if ($subject === '') {
            $subject = sprintf(
                /* translators: %s: form title */
                __('New submission: %s', 'coco-form-lite'),
                (string) get_the_title($form_id)
            );
        }

        $from = sanitize_email((string) get_post_meta($form_id, '_cfl_email_from', true));
        if ($from === '' || !is_email($from)) {
            // Match the site's own domain so SPF/DKIM alignment holds. A From:
            // on the visitor's domain is the fastest route to the spam folder.
            $host = (string) (wp_parse_url(home_url(), PHP_URL_HOST) ?: 'example.com');
            $from = 'wordpress@' . preg_replace('/^www\./i', '', $host);
        }

        $cc_meta  = get_post_meta($form_id, '_cfl_email_cc', true);
        $bcc_meta = get_post_meta($form_id, '_cfl_email_bcc', true);
        $cc  = is_array($cc_meta)  ? array_values(array_filter(array_map('sanitize_email', $cc_meta)))  : [];
        $bcc = is_array($bcc_meta) ? array_values(array_filter(array_map('sanitize_email', $bcc_meta))) : [];

        $invalid_headers = [];
        if ($cc === [] && $bcc === []) {
            $legacy = (string) get_post_meta($form_id, '_cfl_additional_headers', true);
            if (trim($legacy) !== '') {
                $parsed          = $this->parse_additional_headers($legacy);
                $cc              = $parsed['cc'];
                $bcc             = $parsed['bcc'];
                $invalid_headers = $parsed['invalid'];
            }
        }

        return [
            'to'              => $to,
            'subject'         => $subject,
            'from'            => $from,
            'reply_to'        => $this->get_reply_to($form_id, $fields),
            'cc'              => $cc,
            'bcc'             => $bcc,
            'invalid_headers' => $invalid_headers,
        ];
    }

    private function get_reply_to(int $form_id, array $fields): ?string
    {
        $field_name = (string) get_post_meta($form_id, '_cfl_reply_to_field', true);
        if ($field_name !== '' && isset($fields[$field_name])) {
            $email = sanitize_email((string) $fields[$field_name]);
            if ($this->is_valid_email_header($email)) {
                return $email;
            }
        }

        // No explicit mapping: fall back to the first email-shaped value so
        // "Reply" in the mail client reaches the visitor.
        if ($field_name === '') {
            foreach ($fields as $value) {
                $email = sanitize_email((string) $value);
                if ($email !== '' && $this->is_valid_email_header($email)) {
                    return $email;
                }
            }
        }

        $static = sanitize_email((string) get_post_meta($form_id, '_cfl_reply_to', true));

        return $this->is_valid_email_header($static) ? $static : null;
    }

    private function is_valid_email_header(string $email): bool
    {
        return $email !== ''
            && !preg_match('/[\r\n]/', $email)
            && strlen($email) <= 254
            && (bool) is_email($email);
    }

    private function build_form_fields_html(array $fields, array $uploaded, int $entry_id): string
    {
        $html    = '';
        $exclude = array_merge(Validator::RESERVED, ['privacy_ok']);

        foreach ($fields as $key => $value) {
            if (in_array($key, $exclude, true)) {
                continue;
            }
            $value = is_array($value) ? implode(', ', $value) : (string) $value;
            if (trim($value) === '') {
                continue;
            }

            $html .= sprintf(
                '<div class="field-item"><span class="field-label">%s</span><div class="field-value">%s</div></div>',
                esc_html(Validator::humanize($key)),
                nl2br(esc_html($value))
            );
        }

        if ($uploaded !== []) {
            $html .= $this->build_uploaded_files_html($uploaded, $entry_id);
        }

        return $html;
    }

    private function build_uploaded_files_html(array $uploaded, int $entry_id): string
    {
        $html  = '<div class="field-item" style="margin-top:24px;padding-top:24px;border-top:2px solid #f3f4f6;">';
        $html .= '<span class="field-label">' . esc_html__('Uploaded files', 'coco-form-lite') . '</span>';
        $html .= '<div class="field-value">';

        foreach ($uploaded as $index => $file) {
            $name = (string) ($file['original'] ?? $file['name'] ?? 'file');
            $name = $entry_id > 0
                ? sprintf(
                    '<a href="%s" style="color:#2e5a73;text-decoration:none;font-weight:500;">%s</a>',
                    esc_url(Uploads::file_link($entry_id, (int) $index, $file)),
                    esc_html($name)
                )
                : esc_html($name); // attached, see send_notification_email()

            $html .= sprintf(
                '<div style="margin-bottom:12px;">%s <span style="color:#848484;font-size:14px;">(%s)</span></div>',
                $name,
                esc_html(size_format((int) ($file['size'] ?? 0)))
            );
        }

        // Inline <img> previews were dropped: with `protect_uploads` on the URL
        // needs an admin session, so every mail client would render a broken
        // image, and remote images in email leak open-tracking either way.
        $html .= '</div></div>';

        return $html;
    }

    public function build_headers(string $from, array $cc, array $bcc, ?string $reply_to): array
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        $from_email = sanitize_email($from);
        if ($from_email !== '' && !preg_match('/[\r\n]/', $from_email)) {
            $name = str_replace(['"', "\r", "\n"], '', (string) get_bloginfo('name'));
            $headers[] = $name !== ''
                ? sprintf('From: "%s" <%s>', $name, $from_email)
                : 'From: ' . $from_email;
        }

        if ($reply_to !== null && $this->is_valid_email_header($reply_to)) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }

        foreach (['Cc' => $cc, 'Bcc' => $bcc] as $label => $list) {
            $valid = array_values(array_filter(array_map('sanitize_email', $list), [$this, 'is_valid_email_header']));
            if ($valid !== []) {
                // One header per type; PHPMailer parses the comma list itself.
                $headers[] = $label . ': ' . implode(', ', $valid);
            }
        }

        return $headers;
    }

    private function normalize_email_list(string $input): array
    {
        if (trim($input) === '') {
            return [];
        }

        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $input, $matches)) {
            $emails = array_filter(array_map('sanitize_email', $matches[0]), [$this, 'is_valid_email_header']);
            return array_values(array_unique($emails));
        }

        return [];
    }

    private function parse_additional_headers(string $headers): array
    {
        $result = ['cc' => [], 'bcc' => [], 'invalid' => []];

        foreach (preg_split('/\r\n|\r|\n/', $headers) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (preg_match_all('/\b(Cc|Bcc)\s*:\s*([^;]+?)(?=\s+\b(?:Cc|Bcc)\s*:|$)/i', $line, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $type   = strtolower($match[1]);
                    $emails = $this->normalize_email_list(trim($match[2]));
                    if ($emails !== []) {
                        $result[$type] = array_merge($result[$type], $emails);
                    } else {
                        $result['invalid'][] = $line;
                    }
                }
                continue;
            }

            $result['invalid'][] = $line;
        }

        foreach (['cc', 'bcc', 'invalid'] as $key) {
            $result[$key] = array_values(array_unique($result[$key]));
        }

        return $result;
    }

    /**
     * Template lookup, most specific first.
     *
     * The old list probed `assets/mail-template.html` and the plugin root — but
     * the file ships in `templates/`, so the branded template was never loaded
     * and every notification used the bare inline fallback.
     */
    private function load_email_template(): string
    {
        $candidates = apply_filters('cfl_email_template_paths', [
            trailingslashit(get_stylesheet_directory()) . 'coco-form-lite/mail-template.html',
            trailingslashit(get_template_directory()) . 'coco-form-lite/mail-template.html',
            plugin_dir_path(__DIR__) . 'templates/mail-template.html',
        ]);

        foreach ($candidates as $path) {
            if (is_readable($path)) {
                $contents = (string) file_get_contents($path);
                if (trim($contents) !== '') {
                    return $contents;
                }
            }
        }

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head>'
            . '<body style="font-family:Helvetica,Arial,sans-serif;color:#333;line-height:1.6;">'
            . '<h2>%%subject%%</h2><div>%%form_fields%%</div>'
            . '<p style="font-size:13px;color:#848484;margin-top:24px;">%%date%% &middot; IP: %%visitor_ip%% &middot; '
            . '<a href="%%site_url%%">%%site_url%%</a></p></body></html>';
    }

    /* ============================================================
     *   ENTRY STORAGE
     * ============================================================ */

    /**
     * @param \WP_Error|null $spam Why it goes to the Spam folder; null = the inbox.
     * @param string         $lock Set to the token of the new entry's lock (the one send_stored() takes); the caller
     *                             releases it.
     */
    private function store_entry(int $form_id, array $fields, array $uploaded, string $ip, string $user_agent, ?\WP_Error $spam = null, string &$lock = ''): int
    {
        $entry_id = wp_insert_post([
            'post_type'   => 'coco_form_entry',
            'post_status' => $spam === null ? 'private' : SpamFolder::STATUS,
            'post_title'  => sprintf('Entry for #%d — %s', $form_id, current_time('mysql')),
        ], true);

        if (is_wp_error($entry_id)) {
            $this->log('Could not store entry: ' . $entry_id->get_error_message());
            return 0;
        }

        $entry_id = (int) $entry_id;

        // The lock comes before the message: send_stored() mails nothing without one, so no other request can have
        // this entry's mail first. No lock, no entry: the message then goes out by mail alone.
        $lock = (string) Security::claim_submission($form_id, 'entry-' . $entry_id);
        if ($lock === '') {
            $this->log(sprintf('Could not lock entry #%d.', $entry_id));
            wp_delete_post($entry_id, true);
            return 0;
        }

        // What an entry cannot do without: the message, the form (it names the client's address), and the files. If one
        // is refused the entry goes again and the caller hears it: half an entry is not a stored message.
        $needed = ['_cfl_fields' => $fields, '_cfl_form_id' => $form_id];
        if ($spam !== null) {
            $needed += ['_cfl_spam_reason' => (string) $spam->get_error_code(), '_cfl_hooks_due' => '1', '_cfl_sent' => '0'];
        }
        if ($uploaded !== []) {
            $needed['_cfl_uploaded_files'] = $uploaded; // last: deleting an entry that has it deletes the files too
        }
        foreach ($needed as $key => $value) {
            // wp_slash(): WordPress takes one level of backslashes off every meta value it stores.
            if (!update_post_meta($entry_id, $key, wp_slash($value))) {
                $this->log(sprintf('Could not store %s of entry #%d.', $key, $entry_id));
                wp_delete_post($entry_id, true);
                Security::release_submission($form_id, 'entry-' . $entry_id, $lock);
                $lock = '';
                return 0;
            }
        }

        if ($spam !== null) {
            update_post_meta($entry_id, '_cfl_spam_detail', wp_slash((string) (((array) $spam->get_error_data())['detail'] ?? '')));
        }
        update_post_meta($entry_id, '_cfl_sender_ip', Settings::bool('anonymize_ip') ? Security::anonymize_ip($ip) : $ip);
        update_post_meta($entry_id, '_cfl_user_agent', wp_slash(sanitize_text_field($user_agent)));

        return $entry_id;
    }

    private function record_email_result(int $entry_id, array $result): void
    {
        if ($entry_id <= 0) {
            return;
        }

        update_post_meta($entry_id, '_cfl_sent', $result['sent'] ? '1' : '0');
        if ($result['sent'] && get_post_meta($entry_id, '_cfl_sent', true) !== '1') {
            $this->log(sprintf('Entry #%d was mailed, but that could not be noted: it is listed as «Not known».', $entry_id));
        }
        update_post_meta($entry_id, '_cfl_email_to_used', $result['to']);

        foreach (['cc' => '_cfl_email_cc_used', 'bcc' => '_cfl_email_bcc_used'] as $key => $meta) {
            if (!empty($result[$key])) {
                update_post_meta($entry_id, $meta, $result[$key]);
            }
        }

        if (!empty($result['reply_to'])) {
            update_post_meta($entry_id, '_cfl_reply_to_used', $result['reply_to']);
        }

        if (!empty($result['invalid'])) {
            update_post_meta($entry_id, '_cfl_email_headers_invalid', $result['invalid']);
        }
    }

    public static function entry_admin_url(int $entry_id): string
    {
        return add_query_arg(
            ['page' => 'coco-form-lite-entries', 'view' => $entry_id],
            admin_url('admin.php')
        );
    }

    /* ============================================================
     *   RESPONSE HELPERS
     * ============================================================ */

    private function success_message(int $form_id): string
    {
        $message = trim((string) get_post_meta($form_id, '_cfl_success_message', true));

        return $message !== '' ? $message : __('Thank you — your message has been sent.', 'coco-form-lite');
    }

    /**
     * Only same-host redirects are handed back. The target is admin-authored, so
     * this is belt-and-braces, but the browser follows whatever we return and a
     * compromised meta row should not become an open redirect.
     */
    private function resolve_redirect(int $form_id): string
    {
        $redirect = trim((string) get_post_meta($form_id, '_cfl_redirect_to', true));
        if ($redirect === '') {
            return '';
        }

        return (string) wp_validate_redirect(esc_url_raw($redirect), '');
    }

    /**
     * Always HTTP 200 with `success: false`, the WordPress AJAX convention.
     * A 4xx here is liable to be swallowed and rewritten as an HTML error
     * page by a host WAF or CDN, which turns a precise validation message
     * into an unexplained "Network error" in the browser. The machine
     * readable reason travels in `code` instead.
     */
    private function fail(string $code, string $message): never
    {
        throw new SubmitRejected($code, $message);
    }

    private function log(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[Coco Form Lite] ' . $message);
        }
    }
}
