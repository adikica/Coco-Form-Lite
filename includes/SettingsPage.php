<?php
// includes/SettingsPage.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Coco Form Lite → Settings: one form in six sections. Without JavaScript every section is open and the form saves as
 * it stands; assets/js/settings.js adds the section tabs, the search, the live states and the preview.
 */
final class SettingsPage
{
    private const NONCE_ACTION = 'cfl_save_settings';
    private const NONCE_FIELD  = 'cfl_settings_nonce';

    /** Query argument and nonce action of the sample form in the «Look» section. */
    private const LOOK = 'cfl_look';

    /** @var string[] Own texts that were not taken. */
    private array $wrong_texts = [];

    /** Lines shown in «What the rules held»; the sums above count all of them. */
    private const STAT_ROWS = 12;

    public function hooks(): void
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('template_redirect', [$this, 'look'], -1); // before WordPress prepares its admin bar (0)
    }

    public function enqueue(string $hook): void
    {
        if (!str_ends_with($hook, '_page_coco-form-lite-settings')) {
            return;
        }

        Look::enqueue();
        $base = plugin_dir_url(__DIR__) . 'assets/';
        $dir  = plugin_dir_path(__DIR__) . 'assets/';
        wp_enqueue_style('cfl-settings', $base . 'css/settings.css', [], (string) filemtime($dir . 'css/settings.css'));
        wp_enqueue_script('cfl-settings', $base . 'js/settings.js', ['cfl-look'], (string) filemtime($dir . 'js/settings.js'), ['in_footer' => true]);
        wp_localize_script('cfl-settings', 'cflSettings', [
            'lookUrl'  => add_query_arg([self::LOOK => 1, '_wpnonce' => wp_create_nonce(self::LOOK)], home_url('/')),
            'tryNonce' => wp_create_nonce(SpamTools::TRY_ACTION),
            'aiNonce'  => wp_create_nonce(SpamTools::AI_ACTION),
            'suggest'  => AiCheck::provider() !== '' ? wp_create_nonce(Suggestions::LIST_ACTION) : '',
            'aiOff'    => function_exists('wp_supports_ai') && !wp_supports_ai(),
            'aiPaused' => AiCheck::is_on() && AiCheck::state()['paused'],
            'aiKeys'   => array_values(array_filter(array_keys(AiClient::PROVIDERS), static fn(string $id): bool => AiCheck::config_key() !== '' ? in_array(AiCheck::provider(), ['', $id], true) : AiCheck::connector_key($id) !== '')),
            'missing'  => Settings::missing_recommended_words(Settings::str('forbidden_words')),
            'text'     => [
                'saved'       => __('Everything is saved.', 'coco-form-lite'),
                'change'      => __('1 change is not saved.', 'coco-form-lite'),
                /* translators: %s: number of changed settings */
                'changes'     => __('%s changes are not saved.', 'coco-form-lite'),
                'on'          => __('On', 'coco-form-lite'),
                'off'         => __('Off', 'coco-form-lite'),
                /* translators: %s: number of phrases */
                'phrases'     => __('Phrases: %s', 'coco-form-lite'),
                'noLimit'     => __('No limit', 'coco-form-lite'),
                'noLinks'     => __('No links', 'coco-form-lite'),
                /* translators: %s: number of links */
                'upTo'        => __('Up to %s', 'coco-form-lite'),
                /* translators: %s: submissions per minute */
                'perMinute'   => __('%s a minute', 'coco-form-lite'),
                /* translators: %s: submissions per hour */
                'perHour'     => __('%s an hour', 'coco-form-lite'),
                /* translators: %s: lowest accepted score */
                'from'        => __('From %s', 'coco-form-lite'),
                'noSecret'    => __('Secret key missing', 'coco-form-lite'),
                'noKey'       => __('Key missing', 'coco-form-lite'),
                'notes'       => __('Marks spam', 'coco-form-lite'),
                'holds'       => __('Holds spam', 'coco-form-lite'),
                /* translators: %s: words */
                'addPhrase'   => __('Add «%s» to the list', 'coco-form-lite'),
                'add'         => __('Add', 'coco-form-lite'),
                'testing'     => __('Asking…', 'coco-form-lite'),
                'paused'      => __('Paused', 'coco-form-lite'),
                /* translators: 1: rules that are on, 2: all rules */
                'rules'       => __('%1$s of %2$s rules on', 'coco-form-lite'),
                'languages'   => count(Language::locales()) > 1 ? (string) count(Language::locales()) : strtoupper(Language::code(get_locale())),
                'forever'     => __('Entries stay', 'coco-form-lite'),
                /* translators: %s: number of days */
                'days'        => __('Entries: %s days', 'coco-form-lite'),
                'standard'    => __('Standard', 'coco-form-lite'),
                /* translators: %s: number of settings that differ from the standard */
                'special'     => __('Switched on: %s', 'coco-form-lite'),
                /* translators: %s: number of phrases */
                'added'       => __('Phrases added: %s. Save to keep them.', 'coco-form-lite'),
                'nothing'     => __('No setting with these words.', 'coco-form-lite'),
                'tryError'    => __('Could not check. Reload the page and try again.', 'coco-form-lite'),
            ],
        ]);
    }

    /* ============================================================
     *   THE SCREEN
     * ============================================================ */

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'coco-form-lite'), 403);
        }

        $saved = $this->maybe_save();
        $o     = Settings::all();
        $tabs  = [
            'spam'    => ['shield', __('Protection', 'coco-form-lite')],
            'captcha' => ['google', __('reCAPTCHA', 'coco-form-lite')],
            'ai'      => ['lightbulb', __('AI', 'coco-form-lite')],
            'look'    => ['art', __('Look', 'coco-form-lite')],
            'texts'   => ['translation', __('Texts', 'coco-form-lite')],
            'files'   => ['paperclip', __('Files', 'coco-form-lite')],
            'privacy' => ['lock', __('Privacy', 'coco-form-lite')],
            'tech'    => ['admin-tools', __('Technical', 'coco-form-lite')],
        ];

        echo '<div class="wrap cfl-s">';
        echo '<div class="cfl-s-top"><h1>' . esc_html__('Coco Form Lite: Settings', 'coco-form-lite') . '</h1>';
        echo '<div class="cfl-s-find" hidden><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" id="cfl-find" placeholder="' . esc_attr__('Find a setting', 'coco-form-lite') . '" aria-label="' . esc_attr__('Find a setting', 'coco-form-lite') . '" autocomplete="off"></div></div>';
        echo '<hr class="wp-header-end">';
        if ($saved) {
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__('Settings saved.', 'coco-form-lite') . '</strong></p></div>';
        }

        if ($this->wrong_texts !== []) {
            /* translators: %s: the texts */
            echo '<div class="notice notice-error"><p>' . esc_html(sprintf(__('Not saved, because a placeholder such as %%s is missing or changed: %s', 'coco-form-lite'), '«' . implode('», «', $this->wrong_texts) . '»')) . '</p></div>';
        }

        echo '<form method="post" id="cfl-settings" class="cfl-s-form">';
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);

        echo '<div class="cfl-s-nav" role="tablist" aria-orientation="vertical" aria-label="' . esc_attr__('Sections', 'coco-form-lite') . '" hidden>';
        foreach ($tabs as $key => [$icon, $label]) {
            printf(
                '<button type="button" role="tab" id="cfl-s-tab-%1$s" aria-controls="cfl-s-%1$s" data-tab="%1$s"><span class="dashicons dashicons-%2$s" aria-hidden="true"></span><span><b>%3$s</b><small data-state="%1$s"></small></span></button>',
                esc_attr($key),
                esc_attr($icon),
                esc_html($label)
            );
        }
        echo '</div><div class="cfl-s-panels">';

        foreach ($tabs as $key => [, $label]) {
            echo '<section class="cfl-s-panel" id="cfl-s-' . esc_attr($key) . '" data-panel="' . esc_attr($key) . '" aria-label="' . esc_attr($label) . '"><h2 class="cfl-s-title">' . esc_html($label) . '</h2>';
            match ($key) {
                'spam'    => $this->spam($o),
                'captcha' => $this->captcha($o),
                'ai'      => $this->ai($o),
                'look'    => $this->appearance($o),
                'texts'   => $this->texts(),
                'files'   => $this->files($o),
                'privacy' => $this->privacy($o),
                'tech'    => $this->technical($o),
            };
            echo '</section>';
        }

        echo '<p class="cfl-s-nothing" id="cfl-nothing" role="status" hidden></p>';
        echo '<div class="cfl-s-save"><span id="cfl-changes" role="status"></span>'
            . '<button type="button" class="button" id="cfl-discard" hidden>' . esc_html__('Discard', 'coco-form-lite') . '</button>'
            . '<button type="submit" class="button button-primary">' . esc_html__('Save changes', 'coco-form-lite') . '</button></div>';
        echo '</div></form></div>';
    }

    /** @param array<string,mixed> $o */
    private function spam(array $o): void
    {
        $stats = SpamTools::stats();
        $this->path($stats);

        $this->card(__('What a message says', 'coco-form-lite'));
        echo '<div class="cfl-s-row is-wide" data-row="words"><div class="cfl-s-text"><label for="forbidden_words">' . esc_html__('Forbidden words', 'coco-form-lite') . '</label><p id="forbidden_words-help">'
            . esc_html__('One word or phrase per line. A message with one of them goes to the Spam folder (Entries → Spam) and is not emailed; the visitor sees the normal thank-you.', 'coco-form-lite') . '</p>';
        $this->more(__('Capital letters, accents, invisible characters and look-alike letters of another alphabet make no difference.', 'coco-form-lite'));
        echo '</div><div class="cfl-s-control"><textarea id="forbidden_words" name="forbidden_words" rows="7" class="code" aria-describedby="forbidden_words-help">' . esc_textarea((string) $o['forbidden_words']) . '</textarea>';
        $missing = Settings::missing_recommended((string) $o['forbidden_words']);
        if ($missing > 0) { // nothing to offer when the list already holds them all (or the list file is missing)
            /* translators: %d: number of phrases still missing from the list */
            $offer = sprintf(_n('Add %d recommended spam phrase', 'Add %d recommended spam phrases', $missing, 'coco-form-lite'), $missing);
            echo '<p><button type="button" class="button" id="cfl-recommended" hidden>' . esc_html($offer) . '</button> <span id="cfl-recommended-done" role="status"></span></p>';
            echo '<noscript><label><input type="checkbox" name="forbidden_words_add_recommended" value="1"> ' . esc_html($offer) . '</label></noscript>';
        }
        echo '<div id="cfl-suggest" class="cfl-suggest" hidden><h4>' . esc_html__('The AI found these in your spam', 'coco-form-lite') . '</h4><p>' . esc_html__('A line here holds such messages for free, before the AI is asked, and also when its credit has ended.', 'coco-form-lite') . '</p><ul></ul></div>';
        echo '</div></div>';
        $this->toggle($o, 'forbidden_whole_words', __('Whole words only', 'coco-form-lite'), __('«seo» does not match «Seoul».', 'coco-form-lite'), __('A longer word still matches with a short ending («casino», «casinos»). Off, a line matches anywhere, also inside other words.', 'coco-form-lite'));
        $this->number($o, 'max_links', __('Links allowed in a message', 'coco-form-lite'), __('Empty: no limit. 0 refuses every link, which stops most «proof of payment» and SEO spam.', 'coco-form-lite'), '', 0, 50, __('A link is https://…, www.…, or a domain with a path such as example.com/file. The visitor is asked to take the links out, and a copy is kept in the Spam folder. Email addresses and fields of type url do not count.', 'coco-form-lite'), 'links');
        $this->card_end();

        $this->card(__('Who sends it', 'coco-form-lite'));
        $this->toggle($o, 'block_bot_names', __('Bot-style names', 'coco-form-lite'), __('Refuses names like KevinexhabNH, which spam tools make, and names of one letter.', 'coco-form-lite'), __('A name ending in two capitals after six or more small letters, or a one-letter name (R, C.), which is asked to enter the full name. Only person-name fields are checked, not a company name. Not refused: one-character Chinese, Korean or Japanese names, the same name typed twice (Mohamed Mohamed), short brands in a single name field (OpenAI). A name glued to a suffix (JohnathanJR) can be refused.', 'coco-form-lite'), 'names');
        $this->toggle($o, 'block_disposable_emails', __('Disposable email addresses', 'coco-form-lite'), __('Refuses addresses of temporary mailbox services, subdomains included.', 'coco-form-lite'), '', 'emails');
        $this->toggle($o, 'rate_limit_enabled', __('Rate limiting', 'coco-form-lite'), __('Limits how often one IP address may send. Strongly recommended.', 'coco-form-lite'), __('Without it, changing a single character defeats the check for double messages.', 'coco-form-lite'), 'pace');
        $this->number($o, 'rate_limit_per_minute', __('Messages per minute', 'coco-form-lite'), __('Per IP address. 0 switches this window off.', 'coco-form-lite'), '', 0, 60);
        $this->number($o, 'rate_limit_per_hour', __('Messages per hour', 'coco-form-lite'), __('Per IP address. 0 switches this window off.', 'coco-form-lite'), '', 0, 500);
        $this->card_end();

        $this->card(__('Spam folder', 'coco-form-lite'));
        $this->toggle($o, 'spam_digest', __('Email a summary of held messages', 'coco-form-lite'), __('One short email the next morning when something new was held, so a real enquiry is not missed. No email on days without spam.', 'coco-form-lite'));
        $this->number($o, 'spam_retention_days', __('Empty the Spam folder after', 'coco-form-lite'), __('Older held messages are deleted with their files. 0 keeps them, unless entries are deleted earlier under Privacy.', 'coco-form-lite'), __('days', 'coco-form-lite'), 0, 365);
        $this->card_end();

        $this->held($stats);
    }

    /**
     * The checks in the order Submit runs them, with what each one held. The states are filled in by the script, from
     * the settings on the screen, saved or not.
     *
     * @param array<int,array{reason:string,detail:string,held:int,real:int}> $stats
     */
    private function path(array $stats): void
    {
        $held = $real = 0;
        $by   = [];
        foreach ($stats as $row) {
            $held += $row['held'];
            $real += $row['real'];
            $by[$row['reason']] = ($by[$row['reason']] ?? 0) + $row['held'];
        }

        $stations = [
            'robots'  => [__('Traps', 'coco-form-lite'), ''],
            'pace'    => [__('Pace', 'coco-form-lite'), ''],
            'emails'  => [__('Address', 'coco-form-lite'), 'disposable_email'],
            'words'   => [__('Words', 'coco-form-lite'), 'forbidden_content'],
            'names'   => [__('Name', 'coco-form-lite'), 'bot_name'],
            'links'   => [__('Links', 'coco-form-lite'), 'too_many_links'],
            'captcha' => [__('reCAPTCHA', 'coco-form-lite'), 'recaptcha_low_score'],
            'seen'    => [__('Seen', 'coco-form-lite'), 'seen_before'],
            'ai'      => [__('AI', 'coco-form-lite'), 'ai_spam'],
        ];

        $always = [
            'robots' => __('A hidden field only robots fill in, and a signed time: a form sent within a moment is not from a person.', 'coco-form-lite'),
            'seen'   => __('A text that you or the AI called spam in the last 7 days is held at once when it comes again, whoever sends it.', 'coco-form-lite'),
        ];

        echo '<div class="cfl-path" id="cfl-path" data-row hidden><div class="cfl-path-head"><h3>' . esc_html__('The way of a message', 'coco-form-lite') . '</h3><p>';
        if ($held === 0) {
            /* translators: %d: number of days */
            echo esc_html(sprintf(__('Nothing was held in the last %d days.', 'coco-form-lite'), SpamTools::DAYS));
        } else {
            echo wp_kses(sprintf(
                /* translators: 1: messages held, 2: number of days, 3: messages a person moved back to the inbox */
                __('<b>%1$s</b> held in the last %2$d days, <b>%3$s</b> of them real.', 'coco-form-lite'),
                number_format_i18n($held),
                SpamTools::DAYS,
                number_format_i18n($real)
            ), ['b' => []]);
        }
        echo '</p></div><ol class="cfl-path-line">';
        foreach ($stations as $key => [$label, $reason]) {
            $count = $by[$reason] ?? 0;
            $inner = '<i aria-hidden="true"></i><b>' . esc_html($label) . '</b><span data-station="' . esc_attr($key) . '">' . (isset($always[$key]) ? esc_html__('Always on', 'coco-form-lite') : '') . '</span>'
                /* translators: %s: number of messages */
                . ($count > 0 ? '<em>' . esc_html(sprintf(__('%s held', 'coco-form-lite'), number_format_i18n($count))) . '</em>' : '');
            echo '<li data-rule="' . esc_attr($key) . '"' . (isset($always[$key]) ? ' data-always' : '') . '>' . (isset($always[$key])
                ? '<div class="cfl-path-stop" title="' . esc_attr($always[$key]) . '">' . $inner . '</div>'
                : '<button type="button" class="cfl-path-stop">' . $inner . '</button>') . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
        }
        echo '<li data-rule="inbox" class="is-end"><div class="cfl-path-stop"><i aria-hidden="true"></i><b>' . esc_html__('Your inbox', 'coco-form-lite') . '</b><span>' . esc_html__('Email and Entries', 'coco-form-lite') . '</span></div></li></ol>';

        echo '<div class="cfl-try"><label for="cfl_try_text">' . esc_html__('Try a message', 'coco-form-lite') . '</label>'
            . '<textarea id="cfl_try_text" rows="2" placeholder="' . esc_attr__('Paste a message you received, spam or real', 'coco-form-lite') . '" aria-describedby="cfl_try_help"></textarea>'
            . '<button type="button" id="cfl_try_button">' . esc_html__('Send it through', 'coco-form-lite') . '</button>'
            . '<p id="cfl_try_result" role="status" aria-live="polite"></p>'
            . '<p id="cfl_try_help">' . esc_html__('Checks words, links and, if it is on, the AI, with the settings on this screen before you save. Nothing is stored or emailed.', 'coco-form-lite') . '</p></div></div>';
    }

    /** @param array<int,array{reason:string,detail:string,held:int,real:int}> $stats */
    private function held(array $stats): void
    {
        if ($stats === []) {
            return; // the path above says so already
        }

        $most = max(array_column($stats, 'held'));
        $this->card(__('What the rules held', 'coco-form-lite'));
        echo '<div class="cfl-s-row is-wide" data-row><div class="cfl-s-control"><table class="cfl-held"><thead><tr><th scope="col">' . esc_html__('Rule', 'coco-form-lite') . '</th><th scope="col">' . esc_html__('Held', 'coco-form-lite') . '</th><th scope="col">' . esc_html__('«Not spam»', 'coco-form-lite') . '</th></tr></thead><tbody>';
        foreach (array_slice($stats, 0, self::STAT_ROWS) as $row) {
            echo '<tr><th scope="row">' . esc_html(SpamFolder::rule_name($row['reason'], $row['detail'])) . '</th>'
                . '<td><span class="cfl-bar" style="--n:' . esc_attr((string) round($row['held'] / $most, 3)) . '"></span>' . esc_html(number_format_i18n($row['held'])) . '</td>'
                . '<td' . ($row['real'] > 0 ? ' class="is-real"' : '') . '>' . ($row['real'] > 0
                    /* translators: %s: number of messages */
                    ? esc_html(sprintf(__('%s: it stopped real messages', 'coco-form-lite'), number_format_i18n($row['real'])))
                    : '0') . '</td></tr>';
        }
        echo '</tbody></table><p>';
        if (count($stats) > self::STAT_ROWS) {
            /* translators: %s: number of rules */
            echo esc_html(sprintf(__('And %s more with fewer messages.', 'coco-form-lite'), number_format_i18n(count($stats) - self::STAT_ROWS))) . ' ';
        }
        echo esc_html(sprintf(
            /* translators: %d: number of days */
            __('Last %d days, as far as the messages still exist. A phrase that stops real messages is too short or too common: make it longer or take it out.', 'coco-form-lite'),
            SpamTools::DAYS
        )) . '</p></div></div>';
        $this->card_end();
    }

    /** @param array<string,mixed> $o */
    private function captcha(array $o): void
    {
        $this->card(__('Google reCAPTCHA v3', 'coco-form-lite'), sprintf(
            /* translators: %s: link to the Google reCAPTCHA admin console */
            __('Works without a puzzle: Google gives every visitor a score. The two keys come from %s. Without them the other checks still work.', 'coco-form-lite'),
            '<a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener">Google reCAPTCHA</a>'
        ));
        $this->text($o, 'recaptcha_site_key', __('Site key', 'coco-form-lite'), __('Empty it to switch reCAPTCHA off; the secret key is then deleted too.', 'coco-form-lite'), 'captcha');
        $has = $o['recaptcha_secret'] !== '';
        $this->row('recaptcha_secret', __('Secret key', 'coco-form-lite'), $has ? __('A secret key is saved. It is not shown here; type a new one to replace it.', 'coco-form-lite') : __('Stays on the server, visitors never see it.', 'coco-form-lite'));
        // new-password: a browser must not put the saved login of this site in here.
        echo '<input type="password" id="recaptcha_secret" name="recaptcha_secret" value="" class="regular-text code" autocomplete="new-password" data-1p-ignore data-lpignore="true" data-saved="' . ($has ? '1' : '') . '" placeholder="' . ($has ? '••••••••••••••••' : '') . '" aria-describedby="recaptcha_secret-help">';
        $this->row_end();
        $this->slider($o, 'recaptcha_threshold', __('Lowest score that passes', 'coco-form-lite'), __('0 lets everybody through, 1 only certain humans. Google suggests 0.5. A message below it goes to the Spam folder.', 'coco-form-lite'), '0', '1', '0.1', '');
        $this->card_end();
    }

    /** @param array<string,mixed> $o */
    private function ai(array $o): void
    {
        $service = AiCheck::provider();
        $state   = AiCheck::state();
        if ($state['paused'] && AiCheck::is_on()) {
            echo '<div class="notice notice-warning inline" id="cfl-ai-paused"><p><strong>' . esc_html__('The AI check is paused. Your forms keep working.', 'coco-form-lite') . '</strong> ' . esc_html(AiCheck::reason($state)) . '</p></div>';
        }
        if (function_exists('wp_supports_ai') && !wp_supports_ai()) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__('AI is switched off for this whole site (in wp-config.php or by another plugin), so this check does not run.', 'coco-form-lite') . '</p></div>';
        }

        $this->card(__('A last look by AI', 'coco-form-lite'), esc_html__('Reads only the messages that got through every other check, once each. What it finds in spam is offered to you as new «Forbidden words», so the free checks get stronger. It needs a key of one of these services, which charges a small amount per message. If the credit ends or the service fails, your forms work as without it.', 'coco-form-lite'));
        $this->row('ai_provider', __('Service', 'coco-form-lite'), __('Off: no message leaves this site.', 'coco-form-lite'), 'ai');
        echo '<select id="ai_provider" name="ai_provider" aria-describedby="ai_provider-help"><option value="">' . esc_html__('Off', 'coco-form-lite') . '</option>';
        foreach (AiClient::PROVIDERS as $id => $one) {
            echo '<option value="' . esc_attr($id) . '" data-model="' . esc_attr($one['model']) . '" ' . selected($service, $id, false) . '>' . esc_html($one['name']) . '</option>';
        }
        echo '</select>';
        $this->row_end();

        $has = $o['ai_key'] !== '';
        $this->row('ai_key', __('Key', 'coco-form-lite'), match (true) {
            AiCheck::config_key() !== '' => __('The key in wp-config.php (CFL_AI_KEY) is used.', 'coco-form-lite'),
            $has                  => __('A key is saved. It is not shown here; type a new one to replace it.', 'coco-form-lite'),
            default               => __('Stays on the server, visitors never see it.', 'coco-form-lite'),
        }, '', __('Without a key here, the one from Settings → Connectors is used when WordPress knows the service (Claude, ChatGPT, Gemini). Set a monthly spending limit at the service: then a flood of messages can never cost more than that.', 'coco-form-lite'));
        echo '<input type="password" id="ai_key" name="ai_key" value="" class="regular-text code" autocomplete="new-password" data-1p-ignore data-lpignore="true" data-saved="' . ($has ? '1' : '') . '" placeholder="' . ($has ? '••••••••••••••••' : '') . '" aria-describedby="ai_key-help">';
        echo '<p><button type="button" class="button" id="cfl-ai-test">' . esc_html__('Test the connection', 'coco-form-lite') . '</button> <span id="cfl-ai-result" role="status" aria-live="polite"></span></p>';
        foreach (AiClient::PROVIDERS as $id => $one) {
            /* translators: %s: name of an AI service */
            echo '<p class="cfl-ai-get" data-ai-note="' . esc_attr($id) . '"><a href="' . esc_url($one['keys']) . '" target="_blank" rel="noopener">' . esc_html(sprintf(__('Get a key at %s', 'coco-form-lite'), $one['name'])) . '</a></p>';
        }
        $this->row_end();

        echo '<div class="cfl-s-row is-wide" data-row><div class="cfl-s-text"><b>' . esc_html__('What the service gets', 'coco-form-lite') . '</b><p>' . esc_html__('What the visitor wrote and chose, the name of the form and the kind of attached files. A short answer such as a name, a phone number or an address is not sent, only that there is one; of an email address only the part after the @. Not the IP address, not the files. What somebody writes about themselves inside the message is sent with it. Mention the service in your privacy policy.', 'coco-form-lite') . '</p>';
        foreach (self::ai_notes() as $id => [$text, $link]) {
            echo '<p data-ai-note="' . esc_attr($id) . '">' . esc_html(AiClient::PROVIDERS[$id]['name'] . ': ' . $text) . ' <a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html__('Read it there', 'coco-form-lite') . '</a></p>';
        }
        echo '</div></div>';
        $this->card_end();

        $this->card(__('What happens with its answer', 'coco-form-lite'));
        $this->row('ai_mode', __('When the AI is sure it is spam', 'coco-form-lite'), __('Start with «Only mark it» and look at Entries for a week or two. Move to Spam what it marked rightly; if it is always right, let it hold them.', 'coco-form-lite'));
        echo '<select id="ai_mode" name="ai_mode" aria-describedby="ai_mode-help"><option value="note" ' . selected($o['ai_mode'], 'note', false) . '>' . esc_html__('Only mark it, still email it', 'coco-form-lite') . '</option><option value="hold" ' . selected($o['ai_mode'], 'hold', false) . '>' . esc_html__('Hold it in the Spam folder', 'coco-form-lite') . '</option></select>';
        $this->row_end();
        $this->row('ai_business', __('What you do, in one sentence', 'coco-form-lite'), __('For example: «Windows and doors in Tirana, for homes and builders». The AI then knows a real enquiry better.', 'coco-form-lite'));
        echo '<input type="text" id="ai_business" name="ai_business" value="' . esc_attr((string) $o['ai_business']) . '" class="regular-text" maxlength="300" aria-describedby="ai_business-help">';
        $this->row_end();
        [$used] = AiCheck::today();
        /* translators: %d: number of messages */
        $this->number($o, 'ai_daily_max', __('Messages a day, at most', 'coco-form-lite'), sprintf(__('Protects your credit from a flood. More than that are delivered without this check. Today so far: %d.', 'coco-form-lite'), $used), '', 1, 10000);
        $this->row('ai_mail', __('Tell this address when the service stops', 'coco-form-lite'), __('Whoever pays for the key. One email when the credit ends or the key is refused, one when it works again. Empty: the address of the site\'s administrator.', 'coco-form-lite'));
        echo '<input type="email" id="ai_mail" name="ai_mail" value="' . esc_attr((string) $o['ai_mail']) . '" class="regular-text" placeholder="' . esc_attr((string) get_option('admin_email')) . '" aria-describedby="ai_mail-help">';
        $this->row_end();
        $this->text($o, 'ai_model', __('Model', 'coco-form-lite'), __('Empty: the small, cheap one this plugin chose. Only for people who know the service.', 'coco-form-lite'));
        $this->card_end();
    }

    /** What each service says about the data it gets (read 2026-12-25). @return array<string,array{0:string,1:string}> */
    private static function ai_notes(): array
    {
        return [
            'anthropic' => [__('does not train its models with it by default, and deletes it within 30 days.', 'coco-form-lite'), 'https://privacy.claude.com/en/articles/7996868-is-my-data-used-for-model-training'],
            'openai'    => [__('does not train its models with it by default, and keeps logs for up to 30 days.', 'coco-form-lite'), 'https://developers.openai.com/api/docs/guides/your-data'],
            'google'    => [__('for visitors in the EU, the UK and Switzerland its terms allow only the paid version. The free one may use the texts to improve its products, and people may read them.', 'coco-form-lite'), 'https://ai.google.dev/gemini-api/terms'],
            'mistral'   => [__('a company in France. It may train its models with the texts unless you switch that off in your account there.', 'coco-form-lite'), 'https://help.mistral.ai/en/articles/347617-do-you-use-my-user-data-to-train-your-artificial-intelligence-models'],
            'deepseek'  => [__('stores data in China and may train its models with it. For visitors in the EU ask a lawyer first.', 'coco-form-lite'), 'https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html'],
        ];
    }

    /** @param array<string,mixed> $o */
    private function appearance(array $o): void
    {
        echo '<div class="cfl-look"><div>';
        $this->card(__('How forms look', 'coco-form-lite'), esc_html__('For every form of the site. A form can differ: open it and choose «Look». The styles load only on pages with a form, and once, however many forms are there.', 'coco-form-lite'));
        Look::controls(Look::site());
        $this->card_end();
        $this->card(__('Mistakes in a form', 'coco-form-lite'));
        $this->toggle($o, 'inline_errors', __('Messages next to the field', 'coco-form-lite'), __('Shows below each field what is wrong, in the visitor\'s language, instead of the browser\'s bubble at the first one.', 'coco-form-lite'), __('Look at your forms once after switching it on: it adds a line of text below a field.', 'coco-form-lite'));
        $this->card_end();
        echo '</div><div class="cfl-look-preview" id="cfl-look" hidden><h3>' . esc_html__('Preview in your theme', 'coco-form-lite') . '</h3>'
            // No scripts and no sending inside: it only shows.
            . '<iframe title="' . esc_attr__('Sample form', 'coco-form-lite') . '" sandbox="allow-same-origin" class="is-loading"></iframe>'
            . '<p>' . esc_html__('A sample form. A section of a page can still change colours and widths.', 'coco-form-lite') . '</p></div></div>';
    }

    private function texts(): void
    {
        $this->card(__('What the plugin says to visitors', 'coco-form-lite'), esc_html__('Questions, buttons and the thank-you message are yours already, in each form. These are the sentences around them. Leave a box empty to use the grey text; write in it to use your own words. Keep %s, %1$s and %2$d: a name or a number stands there later.', 'coco-form-lite'));
        $this->card_end();
        Language::controls();
    }

    /** @param array<string,mixed> $o */
    private function files(array $o): void
    {
        $this->card(__('What visitors may attach', 'coco-form-lite'));
        $this->number($o, 'max_file_size', __('Largest file', 'coco-form-lite'), sprintf(
            /* translators: %s: the server-side upload limit, e.g. "8 MB" */
            __('1 to 50 MB. This server accepts at most %s per request.', 'coco-form-lite'),
            size_format((int) wp_max_upload_size())
        ), 'MB', 1, 50);
        $this->text($o, 'allowed_file_types', __('Allowed extensions', 'coco-form-lite'), __('With commas between them. Files a server or browser could run (php, js, svg, html, exe and others) are refused, whatever stands here.', 'coco-form-lite'));
        $this->toggle($o, 'protect_uploads', __('Protect uploaded files', 'coco-form-lite'), __('Files open only for administrators, through a link in Entries. Recommended.', 'coco-form-lite'), __('Off, anybody who has the address of a file can download what a visitor sent you.', 'coco-form-lite'));
        $this->card_end();
    }

    /** @param array<string,mixed> $o */
    private function privacy(array $o): void
    {
        $this->card(__('What is kept, and how long', 'coco-form-lite'));
        $this->toggle($o, 'anonymize_ip', __('Anonymise IP addresses', 'coco-form-lite'), __('Stores 203.0.113.0 instead of 203.0.113.42.', 'coco-form-lite'), __('Rate limiting still uses the full address in memory.', 'coco-form-lite'));
        $this->number($o, 'retention_days', __('Delete entries after', 'coco-form-lite'), __('0 keeps them. Any other number runs a daily cleanup that also deletes the attached files.', 'coco-form-lite'), __('days', 'coco-form-lite'), 0, 3650);
        $this->toggle($o, 'delete_data_on_uninstall', __('Delete everything on uninstall', 'coco-form-lite'), __('When the plugin is deleted, all forms, entries, files and settings go too. Off, an accidental delete can be undone.', 'coco-form-lite'));
        $this->card_end();
    }

    /** @param array<string,mixed> $o */
    private function technical(array $o): void
    {
        $this->card(__('For special servers and themes', 'coco-form-lite'), esc_html__('Leave these as they are unless one of the sentences describes your site.', 'coco-form-lite'));
        $this->toggle($o, 'plain_post_only', __('Send without AJAX', 'coco-form-lite'), __('Only if visitors cannot reach wp-admin/admin-ajax.php, for example behind Cloudflare Access or a firewall rule for /wp-admin/.', 'coco-form-lite'), __('All forms then send as a normal page: it reloads and shows the message. Sends are checked by where they come from (the browser\'s origin headers) instead of the AJAX security token. Empty the page cache after changing this. Off, forms send in the background and use a normal page by themselves when that request is blocked.', 'coco-form-lite'));
        $this->toggle($o, 'trust_proxy', __('Behind a proxy or CDN', 'coco-form-lite'), __('Reads the visitor\'s IP from the headers of Cloudflare or a load balancer.', 'coco-form-lite'), __('Only if the site really is behind one: otherwise visitors can write that header themselves and get around rate limiting.', 'coco-form-lite'));
        $this->toggle($o, 'strict_fields', __('Strict field matching', 'coco-form-lite'), __('Drops every value whose field is not in the form\'s HTML, so nobody can add their own text to your emails.', 'coco-form-lite'), __('Leave it off if your theme adds fields with JavaScript.', 'coco-form-lite'));
        $this->card_end();
    }

    /* ============================================================
     *   ROWS
     * ============================================================ */

    /** @param string $intro Safe HTML (a link may stand in it). */
    private function card(string $title, string $intro = ''): void
    {
        echo '<div class="cfl-s-card"><h3>' . esc_html($title) . '</h3>' . ($intro !== '' ? '<p class="cfl-s-intro">' . wp_kses_post($intro) . '</p>' : '');
    }

    private function card_end(): void
    {
        echo '</div>';
    }

    private function row(string $name, string $label, string $help, string $rule = '', string $more = ''): void
    {
        echo '<div class="cfl-s-row" data-row="' . esc_attr($rule) . '"><div class="cfl-s-text"><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label><p id="' . esc_attr($name) . '-help">' . esc_html($help) . '</p>';
        $this->more($more);
        echo '</div><div class="cfl-s-control">';
    }

    private function row_end(): void
    {
        echo '</div></div>';
    }

    private function more(string $text): void
    {
        if ($text !== '') {
            echo '<details><summary>' . esc_html__('More about this', 'coco-form-lite') . '</summary><p>' . esc_html($text) . '</p></details>';
        }
    }

    /** @param array<string,mixed> $o */
    private function toggle(array $o, string $name, string $label, string $help, string $more = '', string $rule = ''): void
    {
        $this->row($name, $label, $help, $rule, $more);
        printf('<input type="checkbox" role="switch" class="cfl-switch" id="%1$s" name="%1$s" value="1" aria-describedby="%1$s-help" %2$s>', esc_attr($name), checked('1', (string) $o[$name], false));
        $this->row_end();
    }

    /** @param array<string,mixed> $o */
    private function number(array $o, string $name, string $label, string $help, string $unit, int $min, int $max, string $more = '', string $rule = ''): void
    {
        $this->row($name, $label, $help, $rule, $more);
        printf('<span class="cfl-unit"><input type="number" id="%1$s" name="%1$s" value="%2$s" min="%3$d" max="%4$d" step="1" inputmode="numeric" aria-describedby="%1$s-help">%5$s</span>', esc_attr($name), esc_attr((string) $o[$name]), $min, $max, $unit !== '' ? ' <span>' . esc_html($unit) . '</span>' : ''); // phpcs:ignore WordPress.Security.EscapeOutput -- the unit is escaped in place.
        $this->row_end();
    }

    /** @param array<string,mixed> $o */
    private function text(array $o, string $name, string $label, string $help, string $rule = ''): void
    {
        $this->row($name, $label, $help, $rule);
        printf('<input type="text" id="%1$s" name="%1$s" value="%2$s" class="regular-text code" autocomplete="off" spellcheck="false" aria-describedby="%1$s-help">', esc_attr($name), esc_attr((string) $o[$name]));
        $this->row_end();
    }

    /** @param array<string,mixed> $o */
    private function slider(array $o, string $name, string $label, string $help, string $min, string $max, string $step, string $unit): void
    {
        $this->row($name, $label, $help);
        printf('<span class="cfl-slider"><input type="range" id="%1$s" name="%1$s" value="%2$s" min="%3$s" max="%4$s" step="%5$s" aria-describedby="%1$s-help"><output for="%1$s" data-unit="%6$s">%2$s%6$s</output></span>', esc_attr($name), esc_attr((string) $o[$name]), esc_attr($min), esc_attr($max), esc_attr($step), esc_attr($unit !== '' ? ' ' . $unit : ''));
        $this->row_end();
    }

    /* ============================================================
     *   SAVING
     * ============================================================ */

    private function maybe_save(): bool
    {
        if (!isset($_POST[self::NONCE_FIELD])
            || !wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST[self::NONCE_FIELD])), self::NONCE_ACTION)
            || !current_user_can('manage_options')) {
            return false;
        }

        $post = wp_unslash($_POST);

        $forbidden = sanitize_textarea_field((string) ($post['forbidden_words'] ?? ''));
        if (isset($post['forbidden_words_add_recommended'])) {
            $forbidden = Settings::merge_words($forbidden, Settings::recommended_forbidden_words());
        }

        // An empty secret field means «unchanged»: the saved key is not printed into the page. No site key, no reCAPTCHA.
        $site_key = sanitize_text_field((string) ($post['recaptcha_site_key'] ?? ''));
        $secret   = sanitize_text_field((string) ($post['recaptcha_secret'] ?? ''));

        // The same for the key of the AI service; another service needs its own.
        $ai      = sanitize_key((string) ($post['ai_provider'] ?? ''));
        $ai      = isset(AiClient::PROVIDERS[$ai]) ? $ai : '';
        $ai_key  = trim(sanitize_text_field((string) ($post['ai_key'] ?? '')));
        $ai_key  = $ai_key !== '' || $ai !== AiCheck::provider() ? $ai_key : Settings::str('ai_key');
        $ai_mail = sanitize_email((string) ($post['ai_mail'] ?? ''));
        $before  = [AiCheck::provider(), Settings::str('ai_key'), Settings::str('ai_model')];

        Settings::save([
            'ai_provider'              => $ai,
            'ai_key'                   => $ai === '' ? '' : $ai_key,
            'ai_model'                 => (string) preg_replace('/[^A-Za-z0-9._:\/-]/', '', (string) ($post['ai_model'] ?? '')),
            'ai_mode'                  => ($post['ai_mode'] ?? '') === 'hold' ? 'hold' : 'note',
            'ai_business'              => mb_substr(sanitize_text_field((string) ($post['ai_business'] ?? '')), 0, 300),
            'ai_daily_max'             => (string) max(1, min(10000, (int) ($post['ai_daily_max'] ?? 300))),
            'ai_mail'                  => is_email($ai_mail) ? $ai_mail : '',
            'recaptcha_site_key'       => $site_key,
            'recaptcha_secret'         => $site_key === '' ? '' : ($secret !== '' ? $secret : Settings::str('recaptcha_secret')),
            'recaptcha_threshold'      => (string) max(0, min(1, (float) ($post['recaptcha_threshold'] ?? 0.5))),
            // Plain text, not wp_kses_post(): these are literal strings to match
            // against, and running them through an HTML filter mangled any term
            // containing < or &.
            'forbidden_words'          => $forbidden,
            'forbidden_whole_words'    => isset($post['forbidden_whole_words']) ? '1' : '0',
            // Not a number (or empty) means no limit, never 0, which would refuse every link.
            'max_links'                => is_numeric(trim((string) ($post['max_links'] ?? ''))) ? (string) max(0, min(50, (int) $post['max_links'])) : '',
            'block_bot_names'          => isset($post['block_bot_names']) ? '1' : '0',
            'block_disposable_emails'  => isset($post['block_disposable_emails']) ? '1' : '0',
            'rate_limit_enabled'       => isset($post['rate_limit_enabled']) ? '1' : '0',
            'rate_limit_per_minute'    => (string) max(0, min(60, (int) ($post['rate_limit_per_minute'] ?? 3))),
            'rate_limit_per_hour'      => (string) max(0, min(500, (int) ($post['rate_limit_per_hour'] ?? 15))),
            'spam_digest'              => isset($post['spam_digest']) ? '1' : '0',
            'spam_retention_days'      => (string) max(0, min(365, (int) ($post['spam_retention_days'] ?? 30))),
            'trust_proxy'              => isset($post['trust_proxy']) ? '1' : '0',
            'strict_fields'            => isset($post['strict_fields']) ? '1' : '0',
            'plain_post_only'          => isset($post['plain_post_only']) ? '1' : '0',
            'max_file_size'            => (string) max(1, min(50, (int) ($post['max_file_size'] ?? 5))),
            'allowed_file_types'       => sanitize_text_field((string) ($post['allowed_file_types'] ?? 'jpg,jpeg,png,gif,webp,pdf,doc,docx,txt')),
            'protect_uploads'          => isset($post['protect_uploads']) ? '1' : '0',
            'anonymize_ip'             => isset($post['anonymize_ip']) ? '1' : '0',
            'retention_days'           => (string) max(0, min(3650, (int) ($post['retention_days'] ?? 0))),
            'delete_data_on_uninstall' => isset($post['delete_data_on_uninstall']) ? '1' : '0',
            'inline_errors'            => isset($post['inline_errors']) ? '1' : '0',
        ] + Look::settings_from($post));

        if ($before !== [AiCheck::provider(), Settings::str('ai_key'), Settings::str('ai_model')]) {
            AiCheck::forget_state();
        }
        $this->wrong_texts = Language::save($post);

        // The .htaccess body depends on protect_uploads, and the retention cron
        // should only exist while one of the two retention settings is above zero.
        Security::harden_upload_dir();
        Retention::reschedule();
        SpamFolder::queue_digest(); // switched on just now: what is held already is told the next morning

        return true;
    }

    /* ============================================================
     *   THE SAMPLE FORM
     * ============================================================ */

    /** Both stylesheets are in the page and the script picks one by its class, so a choice shows at once. */
    public function look(): void
    {
        if (!isset($_GET[self::LOOK])) {
            return;
        }
        if (!current_user_can('manage_options') || !wp_verify_nonce(sanitize_text_field((string) wp_unslash($_GET['_wpnonce'] ?? '')), self::LOOK)) {
            wp_die(esc_html__('This preview is not available.', 'coco-form-lite'), '', ['response' => 403]);
        }

        Shortcode::enqueue_all_styles();
        $html = '<div class="cfl-wrap"><div class="cfl-title">' . esc_html__('Contact us', 'coco-form-lite') . '</div><form class="cfl-form">'
            . '<div class="cfl-field cfl-half"><label for="s1">' . esc_html__('Full name', 'coco-form-lite') . ' *</label><input id="s1" type="text"></div>'
            . '<div class="cfl-field cfl-half"><label for="s2">' . esc_html__('Email', 'coco-form-lite') . ' *</label><input id="s2" type="email"></div>'
            . '<fieldset class="cfl-field"><legend>' . esc_html__('How can we reach you?', 'coco-form-lite') . '</legend><label><input type="radio" name="s3" checked> ' . esc_html__('Email', 'coco-form-lite') . '</label><label><input type="radio" name="s3"> ' . esc_html__('Phone', 'coco-form-lite') . '</label></fieldset>'
            . '<div class="cfl-field"><label for="s4">' . esc_html__('Message', 'coco-form-lite') . '</label><textarea id="s4" rows="3"></textarea></div>'
            . '<div class="cfl-actions"><button type="submit">' . esc_html__('Send', 'coco-form-lite') . '</button></div></form></div>';

        FormEditor::preview_page($html);
    }
}
