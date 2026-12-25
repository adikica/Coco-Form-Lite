<?php
// includes/SpamTools.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Settings → Spam prevention: try a message against the rules as they stand on the screen, and see what each rule held
 * and how often a person said «Not spam». So a rule can be corrected from facts instead of guesses.
 */
final class SpamTools
{
    public const TRY_ACTION = 'cfl_try_message';
    public const AI_ACTION  = 'cfl_test_ai';

    /** Days the «What the rules held» table looks back. */
    public const DAYS = 90;

    public function hooks(): void
    {
        add_action('wp_ajax_' . self::TRY_ACTION, [$this, 'handle_try']);
        add_action('wp_ajax_' . self::AI_ACTION, [$this, 'handle_ai']);
    }

    /**
     * «Test the connection», and the last station of «Try a message». Reads service, key and model from the request:
     * they need not be saved yet. An empty key means the saved one, but only for the service it was saved for.
     */
    public function handle_ai(): void
    {
        check_ajax_referer(self::AI_ACTION);
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }

        $post     = wp_unslash($_POST);
        $str      = static fn(string $key): string => is_string($post[$key] ?? null) ? trim(sanitize_text_field($post[$key])) : '';
        $provider = isset(AiClient::PROVIDERS[$str('provider')]) ? $str('provider') : '';
        $saved    = AiCheck::provider();
        if ($provider !== '' && $str('key') === '' && AiCheck::config_key() !== '' && $saved !== '' && $saved !== $provider) {
            wp_send_json_success(['ok' => false, 'held' => false, 'text' => __('The key in wp-config.php belongs to the service that is saved now. Put the new key there, save this page, then test.', 'coco-form-lite')]);
        }
        $key = $str('key') ?: ($provider === $saved || AiCheck::config_key() !== '' ? AiCheck::key($provider) : AiCheck::connector_key($provider));
        if ($provider === '' || $key === '') {
            wp_send_json_success(['ok' => false, 'held' => false, 'text' => __('Choose a service and enter its key first.', 'coco-form-lite')]);
        }

        // The same way a visitor's words go: without the numbers and addresses in them, and not when there are too few.
        $text = is_string($post['text'] ?? null) ? AiCheck::without_people(mb_substr(trim(sanitize_textarea_field($post['text'])), 0, 4000)) : '';
        if ($text !== '' && mb_strlen($text) < AiCheck::MIN_TEXT) {
            wp_send_json_success(['ok' => true, 'held' => false, 'text' => __('Is emailed. The AI is not asked: too little text.', 'coco-form-lite')]);
        }

        $result  = AiCheck::question('Contact', $text !== '' ? ['Message' => $text] : AiCheck::sample(), [], ['provider' => $provider, 'key' => $key, 'model' => $str('model')]);
        $verdict = is_string($result['data']['verdict'] ?? null) ? strtolower($result['data']['verdict']) : '';
        $answer  = AiCheck::words(['verdict' => $verdict, 'kind' => is_string($result['data']['kind'] ?? null) ? strtolower($result['data']['kind']) : '']);
        $wrong   = match (true) {
            !$result['ok'] && $result['error'] !== 'unusable'        => AiCheck::reason(['why' => $result['error'], 'status' => $result['status'], 'message' => $result['message']]),
            !in_array($verdict, ['spam', 'unsure', 'real'], true)    => __('The service answers, but not in the form we need. Another model may help.', 'coco-form-lite'),
            default                                                  => '',
        };

        // The saved service works: a pause has nothing to wait for any more.
        $as_saved = $provider === $saved && $key === AiCheck::key($provider) && $str('model') === Settings::str('ai_model');
        if ($wrong === '' && $as_saved) {
            AiCheck::forget_state();
        }

        $held = $wrong === '' && $verdict === 'spam' && $str('mode') === 'hold';
        wp_send_json_success(['ok' => $wrong === '', 'held' => $held, 'saved' => $as_saved, 'text' => match (true) {
            /* translators: %s: seconds */
            $text === ''         => $wrong !== '' ? $wrong : sprintf(__('Works. It answered in %s seconds.', 'coco-form-lite'), number_format_i18n($result['ms'] / 1000, 1)),
            /* translators: %s: what is wrong with the AI service */
            $wrong !== ''        => sprintf(__('Is emailed: the AI gave no answer. %s', 'coco-form-lite'), $wrong),
            /* translators: %s: what the AI says, e.g. "Spam: advertising" */
            $held                => sprintf(__('Goes to the Spam folder. The AI says: %s.', 'coco-form-lite'), $answer),
            /* translators: %s: what the AI says, e.g. "A real message" */
            default              => sprintf(__('Is emailed. The AI says: %s.', 'coco-form-lite'), $answer),
        }]);
    }

    /* ============================================================
     *   TRY A MESSAGE
     * ============================================================ */

    /** Answers with one sentence. Reads the rules from the request: they need not be saved yet. Stores and mails nothing. */
    public function handle_try(): void
    {
        check_ajax_referer(self::TRY_ACTION);
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }

        $post = wp_unslash($_POST);
        $str  = static fn(string $key): string => is_string($post[$key] ?? null) ? $post[$key] : '';
        $text = sanitize_textarea_field($str('text'));

        wp_send_json_success(self::verdict(
            $text,
            sanitize_textarea_field($str('forbidden_words')),
            $str('forbidden_whole_words') === '1',
            is_numeric($str('max_links')) ? max(0, (int) $str('max_links')) : null
        ));
    }

    /** @return array{rule:string,text:string,empty?:bool} rule: 'words' or 'links' when one of them stops the message */
    public static function verdict(string $text, string $list, bool $whole_words, ?int $max_links): array
    {
        if (trim($text) === '') {
            return ['rule' => '', 'empty' => true, 'text' => __('Write or paste a message first.', 'coco-form-lite')];
        }

        $hit = Phrases::find([$text], $list, $whole_words);
        if ($hit !== null) {
            /* translators: %s: the line of the «Forbidden words» list */
            return ['rule' => 'words', 'text' => sprintf(__('Goes to the Spam folder: it contains «%s».', 'coco-form-lite'), $hit)];
        }

        $links = Settings::count_links($text);
        if ($max_links !== null && $links > $max_links) {
            /* translators: 1: links in the message, 2: links allowed */
            return ['rule' => 'links', 'text' => sprintf(__('The visitor is asked to take links out: %1$d in the message, %2$d allowed. A copy goes to the Spam folder.', 'coco-form-lite'), $links, $max_links)];
        }

        return ['rule' => '', 'text' => __('Passes these two rules and is emailed. Names, addresses, speed and reCAPTCHA are checked on the real form only.', 'coco-form-lite')];
    }

    /* ============================================================
     *   WHAT THE RULES HELD
     * ============================================================ */

    /**
     * Per rule, and per phrase for the forbidden words: how many messages it stopped and how many of them a person
     * moved to the inbox. A message moved to Spam by hand is not a rule's work.
     *
     * @return array<int,array{reason:string,detail:string,held:int,real:int}>
     */
    public static function stats(): array
    {
        global $wpdb;

        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT r.meta_value AS reason,
                    CASE WHEN r.meta_value = 'forbidden_content' THEN COALESCE(d.meta_value, '') ELSE '' END AS detail,
                    COUNT(*) AS held,
                    SUM(CASE WHEN p.post_status = 'private' THEN 1 ELSE 0 END) AS real_ones
               FROM {$wpdb->posts} p
               INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = '_cfl_spam_reason'
               LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_cfl_spam_detail'
              WHERE p.post_type = 'coco_form_entry'
                AND p.post_date_gmt > %s
                AND r.meta_value <> 'manual'
              GROUP BY 1, 2
              ORDER BY held DESC, reason ASC, detail ASC
              LIMIT 500",
            gmdate('Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS)
        ));

        return array_map(static fn(object $row): array => [
            'reason' => (string) $row->reason,
            'detail' => (string) $row->detail,
            'held'   => (int) $row->held,
            'real'   => (int) $row->real_ones,
        ], $rows);
    }
}
