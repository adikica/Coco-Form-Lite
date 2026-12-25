<?php
// includes/SpamFolder.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Messages a spam rule stopped: kept, not thrown away.
 *
 * A held message is a normal entry with the post status `cfl_spam`. It is never mailed and the hooks other code uses
 * for a real submission do not run for it. «Not spam» puts it in the inbox, mails it once and runs those hooks then.
 *
 *   _cfl_spam_reason  the rule (forbidden_content, too_many_links, bot_name, disposable_email, recaptcha_low_score,
 *                     seen_before, ai_spam)
 *                     or «manual», when a person moved it here
 *   _cfl_spam_detail  what the rule saw: the phrase, «7 > 0», the score
 *   _cfl_spam_asked   1 when the visitor was asked to correct the message instead of being thanked
 *   _cfl_spam_files   how many chosen files were not kept (only with _cfl_spam_asked)
 *   _cfl_spam_told    1 once the summary mail named it
 *   _cfl_text_key     the transient that holds copies of its text (remember_text())
 *   _cfl_hooks_due    1 until the hooks of a real submission have run for it (Submit::send_stored())
 */
final class SpamFolder
{
    /** Post status of a held message. At most 20 characters (wp_posts.post_status). */
    public const STATUS = 'cfl_spam';

    public const CRON_DIGEST = 'cfl_spam_digest';

    /** Messages written out in one summary mail; the rest is a number. */
    private const DIGEST_LINES = 20;

    /** How long a text judged spam is recognised when it comes again. */
    private const SEEN_FOR = 7 * DAY_IN_SECONDS;

    public function hooks(): void
    {
        add_action(self::CRON_DIGEST, [self::class, 'send_digest']);
    }

    /** WP_Query only finds a status that is registered. */
    public static function register_status(): void
    {
        register_post_status(self::STATUS, [
            'label'                     => __('Spam', 'coco-form-lite'),
            'internal'                  => true,
            'public'                    => false,
            'exclude_from_search'       => true,
            'show_in_admin_all_list'    => false,
            'show_in_admin_status_list' => false,
        ]);
    }

    /* ============================================================
     *   IN AND OUT
     * ============================================================ */

    /** A person says an inbox entry is spam. */
    public static function mark(int $entry_id): bool
    {
        if (!self::move($entry_id, 'private', self::STATUS)) {
            return false;
        }

        update_post_meta($entry_id, '_cfl_spam_reason', 'manual');
        update_post_meta($entry_id, '_cfl_spam_told', '1'); // whoever moved it knows
        delete_post_meta($entry_id, '_cfl_spam_detail');
        delete_post_meta($entry_id, '_cfl_spam_asked');
        self::remember_text($entry_id);

        return true;
    }

    /**
     * «Not spam»: into the inbox, then the mail the client never got. The move comes first, so a mail that fails
     * leaves a normal inbox entry marked «email failed», which can be sent again from there.
     *
     * @return string Submit::send_stored()'s answer; 'unknown' when a person moved it here and it may have been mailed
     *                before: it is not mailed; 'missing' only when the entry was not moved; 'busy' when it was moved and
     *                could not be read or mailed now.
     */
    public static function release(int $entry_id): string
    {
        if (!self::move($entry_id, self::STATUS, 'private')) {
            return 'missing';
        }
        $key = (string) get_post_meta($entry_id, '_cfl_text_key', true)
            ?: self::text_key((int) get_post_meta($entry_id, '_cfl_form_id', true), (array) get_post_meta($entry_id, '_cfl_fields', true));
        if ($key !== '') {
            delete_transient($key);
        }
        if (Submit::mail_state($entry_id) === 'unknown') {
            return 'unknown';
        }
        $result = (new Submit())->send_stored($entry_id);

        return $result === 'missing' ? 'busy' : $result;
    }

    /**
     * Spam comes in waves: the same text from many addresses. Once the AI or a person called it spam, the next copies
     * are held without asking anybody.
     *
     * @param array<string|int,mixed> $fields
     */
    public static function seen_before(int $form_id, array $fields): ?\WP_Error
    {
        $key = self::text_key($form_id, $fields);

        return $key !== '' && get_transient($key) ? new \WP_Error('seen_before', '', ['hold' => true, 'detail' => '']) : null;
    }

    /**
     * Remembers the text of an entry that was judged spam; the entry keeps the key, so «Not spam» can take it back.
     * Not while the same text stands in the inbox: many visitors then send it, for example a sentence the page fills in.
     */
    public static function remember_text(int $entry_id): void
    {
        $form_id = (int) get_post_meta($entry_id, '_cfl_form_id', true);
        $fields  = (array) get_post_meta($entry_id, '_cfl_fields', true);
        $spec    = FreeText::spec($form_id);
        $text    = self::free_text($fields, $spec);
        $key     = self::text_key($form_id, $fields);
        if ($key === '') {
            return;
        }

        $inbox = get_posts([
            'post_type'              => 'coco_form_entry',
            'post_status'            => 'private',
            'fields'                 => 'ids',
            'numberposts'            => 200,
            'orderby'                => 'ID',
            'order'                  => 'DESC',
            'update_post_term_cache' => false,
            'meta_query'             => [['key' => '_cfl_form_id', 'value' => $form_id]],
        ]);
        update_meta_cache('post', $inbox);
        foreach ($inbox as $id) {
            if ((int) $id !== $entry_id && self::free_text((array) get_post_meta($id, '_cfl_fields', true), $spec) === $text) {
                return;
            }
        }

        update_post_meta($entry_id, '_cfl_text_key', $key);
        set_transient($key, 1, self::SEEN_FOR);
    }

    /**
     * Only what the visitor wrote freely, in the plain form of Phrases: a consent text, a choice or a hidden value is the
     * same for everybody. '' when that is short («Please call me» is written by many) or stands in the form itself.
     *
     * @param array<string|int,mixed> $fields
     */
    private static function text_key(int $form_id, array $fields): string
    {
        $text = self::free_text($fields, FreeText::spec($form_id));
        if (mb_strlen($text) < 40) {
            return '';
        }
        $form = Phrases::plain(html_entity_decode((string) get_post_meta($form_id, '_cfl_form_html', true), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return str_contains($form, $text) ? '' : 'cfl_seen_' . md5($text);
    }

    /** @param array<string|int,mixed> $fields @param array<string,array<string,mixed>> $spec */
    private static function free_text(array $fields, array $spec): string
    {
        return Phrases::plain(implode("\n", FreeText::of($fields, $spec)));
    }

    private static function move(int $entry_id, string $from, string $to): bool
    {
        if (get_post_type($entry_id) !== 'coco_form_entry' || get_post_status($entry_id) !== $from) {
            return false;
        }

        $moved = wp_update_post(['ID' => $entry_id, 'post_status' => $to], true);

        return !is_wp_error($moved) && get_post_status($entry_id) === $to;
    }

    /** Why a message is here, in words a client understands. */
    public static function reason(int $entry_id): string
    {
        $text = self::rule_name(
            (string) get_post_meta($entry_id, '_cfl_spam_reason', true),
            (string) get_post_meta($entry_id, '_cfl_spam_detail', true)
        );

        return get_post_meta($entry_id, '_cfl_spam_asked', true) === '1'
            ? $text . ' — ' . __('the sender was asked to correct it', 'coco-form-lite')
            : $text;
    }

    /** The rule in words. An empty detail names the rule alone. */
    public static function rule_name(string $reason, string $detail): string
    {
        $text = match ($reason) {
            /* translators: %s: the phrase from the «Forbidden words» list */
            'forbidden_content'   => sprintf(__('Contains «%s»', 'coco-form-lite'), $detail),
            /* translators: %s: number of links and the limit, e.g. "7 > 0" */
            'too_many_links'      => sprintf(__('Too many links (%s)', 'coco-form-lite'), $detail),
            'bot_name'            => __('The name looks made by a spam tool', 'coco-form-lite'),
            'disposable_email'    => __('Temporary email address', 'coco-form-lite'),
            /* translators: %s: the score and the threshold, e.g. "0.10 < 0.50" */
            'recaptcha_low_score' => sprintf(__('Low reCAPTCHA score (%s)', 'coco-form-lite'), $detail),
            'manual'              => __('Marked as spam by hand', 'coco-form-lite'),
            'seen_before'         => __('The same text was judged spam before', 'coco-form-lite'),
            /* translators: %s: what the AI says, e.g. "Spam: advertising" */
            'ai_spam'             => $detail === '' ? __('AI check', 'coco-form-lite') : sprintf(__('AI check — %s', 'coco-form-lite'), AiCheck::kind($detail)),
            default               => __('Held as spam', 'coco-form-lite'),
        };

        return $detail === '' ? trim(str_replace(['()', '«»'], '', $text)) : $text;
    }

    /* ============================================================
     *   THE SUMMARY MAIL
     *
     *   The visitor was thanked, and clients live in their inbox, not in
     *   wp-admin: without this mail a real enquiry held by mistake is lost
     *   and nobody knows. One mail at most a day, none when nothing is held.
     * ============================================================ */

    /** Something was just held: make sure the next morning's mail and the daily cleanup are planned. */
    public static function queue_digest(): void
    {
        Retention::reschedule(); // a site updated by FTP may not have had an admin visit since

        if (!Settings::bool('spam_digest') || wp_next_scheduled(self::CRON_DIGEST)) {
            return;
        }

        $eight = new \DateTimeImmutable('today 08:00', wp_timezone());
        if ($eight->getTimestamp() <= time()) {
            $eight = $eight->modify('+1 day');
        }
        wp_schedule_single_event($eight->getTimestamp(), self::CRON_DIGEST);
    }

    public static function send_digest(): void
    {
        if (!Settings::bool('spam_digest')) {
            return;
        }

        $ids = get_posts([
            'post_type'              => 'coco_form_entry',
            'post_status'            => self::STATUS,
            'fields'                 => 'ids',
            'numberposts'            => -1, // ids only
            'orderby'                => 'ID',
            'order'                  => 'DESC',
            'update_post_term_cache' => false,
            'meta_query'             => [['key' => '_cfl_spam_told', 'compare' => 'NOT EXISTS']],
        ]);

        // One mail per set of recipients, however many forms go to them.
        $submit = new Submit();
        $mails  = [];
        foreach ($ids as $id) {
            $config = $submit->get_email_config((int) get_post_meta($id, '_cfl_form_id', true), []);
            if ($config['to'] === []) {
                continue;
            }
            $key = implode(',', $config['to']);
            $mails[$key] ??= ['config' => $config, 'ids' => []];
            $mails[$key]['ids'][] = (int) $id;
        }

        $failed = false;
        foreach ($mails as $mail) {
            $count   = count($mail['ids']);
            $subject = sprintf(
                /* translators: 1: number of messages, 2: site name */
                _n('%1$d message in the Spam folder of %2$s', '%1$d messages in the Spam folder of %2$s', $count, 'coco-form-lite'),
                $count,
                wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES)
            );

            try {
                $sent = (bool) wp_mail(
                    $mail['config']['to'],
                    $subject,
                    self::digest_html($mail['ids']),
                    $submit->build_headers($mail['config']['from'], [], [], null)
                );
            } catch (\Throwable) { // some SMTP plugins throw
                $sent = false;
            }

            if (!$sent) {
                $failed = true;
                continue;
            }
            foreach ($mail['ids'] as $id) {
                update_post_meta($id, '_cfl_spam_told', '1');
            }
        }

        if ($failed) {
            self::queue_digest(); // the ones not named yet are tried again the next morning
        }
    }

    /** @param int[] $ids Newest first. */
    private static function digest_html(array $ids): string
    {
        $html = '<div style="font-family:Helvetica,Arial,sans-serif;color:#333;line-height:1.5;max-width:640px;">'
            . '<p>' . esc_html__('These messages looked like spam, so they were not emailed to you. If one is a real enquiry, open it and press «Not spam», or write to the sender yourself.', 'coco-form-lite') . '</p>';

        foreach (array_slice($ids, 0, self::DIGEST_LINES) as $id) {
            [$name, $email, $text] = self::gist((array) get_post_meta($id, '_cfl_fields', true));

            $html .= '<div style="border-top:1px solid #ddd;padding:10px 0;">'
                . '<strong>' . esc_html(trim($name . ' ' . ($email !== '' ? '(' . $email . ')' : ''))) . '</strong><br>'
                . ($text !== '' ? esc_html($text) . '<br>' : '')
                . '<span style="color:#666;font-size:13px;">' . esc_html(get_the_date('Y-m-d H:i', $id) . ' · ' . self::reason($id)) . '</span> '
                . '<a href="' . esc_url(Submit::entry_admin_url($id)) . '" style="font-size:13px;">' . esc_html__('Open', 'coco-form-lite') . '</a>'
                . '</div>';
        }

        $more = count($ids) - self::DIGEST_LINES;
        if ($more > 0) {
            /* translators: %d: number of messages not listed in the mail */
            $html .= '<p><a href="' . esc_url(AdminEntries::list_url('spam')) . '">' . esc_html(sprintf(_n('And %d more in the Spam folder.', 'And %d more in the Spam folder.', $more, 'coco-form-lite'), $more)) . '</a></p>';
        }

        $days = Retention::spam_days();
        if ($days > 0) {
            /* translators: %d: number of days */
            $html .= '<p style="color:#666;font-size:13px;">' . esc_html(sprintf(_n('Held messages are deleted after %d day.', 'Held messages are deleted after %d days.', $days, 'coco-form-lite'), $days)) . '</p>';
        }

        return $html . '</div>';
    }

    /**
     * Who wrote and how it starts. Links are taken out: a mail full of a spammer's links lands in the client's own
     * spam folder, and nobody should open one from here.
     *
     * @param array<string,mixed> $fields
     * @return array{string,string,string} Name, email address, first words of the longest answer.
     */
    private static function gist(array $fields): array
    {
        $name  = [];
        $email = '';
        $text  = '';
        foreach ($fields as $key => $value) {
            $value = trim(is_array($value) ? implode(', ', $value) : (string) $value);
            if ($email === '' && is_email($value)) {
                $email = $value;
            } elseif (Settings::is_person_name_field((string) $key)) {
                $name[] = $value;
            } elseif (mb_strlen($value) > mb_strlen($text)) {
                $text = $value;
            }
        }

        return [self::without_links(implode(' ', $name), 80), $email, self::without_links($text, 160)];
    }

    private static function without_links(string $text, int $length): string
    {
        $words = [];
        foreach (preg_split('/\s+/u', mb_substr($text, 0, 2000), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $words[] = preg_match('~://|^\W*www\.|[A-Za-z0-9-]\.[A-Za-z]{2,}~i', $word) ? '[link]' : $word;
        }
        $text = implode(' ', $words);

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '…' : $text;
    }
}
