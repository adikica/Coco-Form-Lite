<?php
// includes/Suggestions.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * New lines for «Forbidden words», taken from spam: so the free check learns from the AI and goes on without it.
 *
 * Nothing is added by itself. Whoever writes a message writes its phrases too: a sender could put «need a quote» into
 * two spam messages, and a list that learns alone would then hold real enquiries. So every phrase is counted against
 * the messages this site has, and a person decides.
 */
final class Suggestions
{
    public const LIST_ACTION = 'cfl_suggestions';
    public const ADD_ACTION  = 'cfl_add_phrase';

    private const DAYS     = 90;
    private const MESSAGES = 500; // the newest ones of each kind
    private const SHOWN    = 10;
    private const IN_SPAM  = 2;   // different spam messages with the phrase
    private const TO_COMPARE = 10; // real messages, before a phrase of the AI is offered

    /** Addresses everybody uses: a line with one of them would hold every customer who has it. */
    private const EVERYBODY = '/^(?:[\w-]+\.)*(?:google|gmail|googlemail|youtube|goo|hotmail|outlook|live|msn|microsoft|office|sharepoint|yahoo|ymail|icloud|me|apple|aol|proton|protonmail|gmx|web|zoho|libero|virgilio|tiscali|alice|orange|wanadoo|free|laposte|sfr|mail|yandex|qq|163|126|facebook|fb|messenger|instagram|threads|linkedin|lnkd|twitter|x|t|tiktok|pinterest|whatsapp|wa|telegram|viber|skype|zoom|wikipedia|amazon|ebay|paypal|booking|airbnb|tripadvisor|dropbox|wetransfer|we|canva|calendly|github|bit|tinyurl|youtu|wordpress|w3)\.[a-z]{2,4}(?:\.[a-z]{2})?$/';

    /** @var array{spam:array<int|string,string[]>,real:array<int|string,string[]>}|null */
    private static ?array $messages = null;

    public function hooks(): void
    {
        add_action('wp_ajax_' . self::LIST_ACTION, [$this, 'handle_list']);
        add_action('admin_post_' . self::ADD_ACTION, [$this, 'handle_add']);
    }

    /* ============================================================
     *   WHAT THE AI FOUND
     * ============================================================ */

    /**
     * Phrases of the AI that stand in two or more different spam messages, in no real one, and that the list does not
     * have yet. Empty while there are too few real messages: on a new site any phrase looks like spam.
     *
     * @return array<int,array{phrase:string,spam:int,real:int,of:int,example:string}> Most useful first.
     */
    public static function all(): array
    {
        $found = [];
        foreach (self::entries([SpamFolder::STATUS], [['key' => AiCheck::META, 'compare' => 'EXISTS']]) as $id) {
            $ai = get_post_meta($id, AiCheck::META, true);
            foreach (is_array($ai) && ($ai['verdict'] ?? '') === 'spam' ? (array) ($ai['phrases'] ?? []) : [] as $phrase) {
                $phrase = is_string($phrase) ? self::usable($phrase) : '';
                if ($phrase !== '') {
                    $found[Phrases::plain($phrase)] ??= $phrase;
                }
            }
        }
        if ($found === [] || count(self::messages()['real']) < self::TO_COMPARE) {
            return [];
        }

        $ours  = self::our_words();
        $list  = Settings::str('forbidden_words');
        $items = [];
        foreach ($found as $plain => $phrase) {
            $plain = (string) $plain;
            if (str_contains($ours, $plain) || Settings::find_forbidden([$phrase], $list) !== null) {
                continue;
            }
            $item = self::preview($phrase);
            if ($item['spam'] >= self::IN_SPAM && $item['real'] === 0) {
                $items[] = $item;
            }
        }
        usort($items, static fn(array $a, array $b): int => $b['spam'] <=> $a['spam'] ?: strcmp($a['phrase'], $b['phrase']));

        return array_slice($items, 0, self::SHOWN);
    }

    /**
     * What a line would have done to the messages of the last 90 days, counted the way the real check matches.
     *
     * @return array{phrase:string,spam:int,real:int,of:int,example:string} example: a real message with it, else a spam one
     */
    public static function preview(string $phrase): array
    {
        $needle = Phrases::plain($phrase);
        $whole  = Settings::bool('forbidden_whole_words');
        $counts = ['spam' => 0, 'real' => 0];
        $seen   = ['spam' => '', 'real' => ''];
        foreach (self::messages() as $kind => $messages) {
            foreach ($needle === '' ? [] : $messages as $answers) {
                foreach ($answers as $answer) {
                    if (Phrases::stands_in($answer, $needle, $whole)) {
                        $counts[$kind]++;
                        $seen[$kind] = $seen[$kind] ?: self::around($answer, $needle);
                        break;
                    }
                }
            }
        }

        return ['phrase' => $phrase, 'spam' => $counts['spam'], 'real' => $counts['real'], 'of' => count(self::messages()['real']), 'example' => $seen['real'] ?: $seen['spam']];
    }

    /** @param array{spam:int,real:int,of:int} $item */
    public static function words(array $item): string
    {
        /* translators: %d: number of messages */
        $spam = sprintf(_n('In %d spam message', 'In %d spam messages', $item['spam'], 'coco-form-lite'), $item['spam']);

        return $spam . match (true) {
            $item['of'] === 0   => ' ' . __('(no real messages yet to compare with).', 'coco-form-lite'),
            /* translators: %d: number of messages */
            $item['real'] === 0 => ' ' . sprintf(_n('and not in your %d real one.', 'and in none of your %d real ones.', $item['of'], 'coco-form-lite'), $item['of']),
            /* translators: 1: real messages with the phrase, 2: all real messages */
            default             => ', ' . sprintf(__('but also in %1$d of your %2$d real ones: they would have been held.', 'coco-form-lite'), $item['real'], $item['of']),
        };
    }

    /**
     * The line for a phrase of the AI, or '' when it must not become one: a single word says too little, and an address
     * everybody uses says nothing. A link becomes its host: the rest of it is new in every message.
     */
    private static function usable(string $phrase): string
    {
        $phrase = trim(sanitize_text_field($phrase), " \t\"'«»“”.,;:!?()");
        if (preg_match('~^(?:https?://)?(?:www\.)?((?:[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?\.)+\p{L}{2,})(?:[/?#:]\S*)?$~iu', $phrase, $link)) {
            $host = mb_strtolower($link[1]);

            return preg_match(self::EVERYBODY, $host) ? '' : $host;
        }

        $plain = Phrases::plain($phrase);
        $words = preg_match_all('/[\p{L}\p{N}]+/u', $plain);

        return $words >= 2 && $words <= 8 && preg_match_all('/\p{L}/u', $plain) >= 6 && !preg_match('~[\[\]@]|://~', $plain) ? $phrase : '';
    }

    /** What stands in this site's own forms, its name, address and business: a customer repeats it. */
    private static function our_words(): string
    {
        $words = [(string) get_bloginfo('name'), (string) get_bloginfo('description'), Settings::str('ai_business'), (string) get_option('admin_email'), (string) wp_parse_url(home_url(), PHP_URL_HOST)];
        $words[] = (string) preg_replace('/^www\./', '', end($words));
        foreach (get_posts(['post_type' => 'coco_form', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => 100]) as $form) {
            $html    = (string) get_post_meta($form->ID, '_cfl_form_html', true);
            $words[] = $form->post_title;
            $words[] = $html; // with its placeholders and values
            $words[] = wp_strip_all_tags(str_replace('<', ' <', $html));
            foreach (['_cfl_email_to', '_cfl_html_title', '_cfl_html_subtitle', '_cfl_upper_title', '_cfl_open_label'] as $key) {
                $words[] = (string) get_post_meta($form->ID, $key, true);
            }
        }

        return implode("\n", array_map(static fn(string $text): string => Phrases::plain(wp_specialchars_decode($text, ENT_QUOTES)), $words));
    }

    /* ============================================================
     *   THE MESSAGES TO COUNT IN
     * ============================================================ */

    /**
     * The answers in the plain form. What is in the Spam folder is spam and what is in the inbox is real, also with a
     * «spam» of the AI next to it: a person has not agreed yet. A wave of one spam text counts as one message, real
     * messages count one by one.
     *
     * @return array{spam:array<int|string,string[]>,real:array<int|string,string[]>}
     */
    private static function messages(): array
    {
        if (self::$messages !== null) {
            return self::$messages;
        }

        $out = ['spam' => [], 'real' => []];
        foreach (['spam' => SpamFolder::STATUS, 'real' => 'private'] as $kind => $status) {
            foreach (self::entries([$status]) as $id) {
                $fields  = (array) get_post_meta($id, '_cfl_fields', true);
                $answers = [];
                foreach ($fields as $value) {
                    $text = Phrases::plain(is_array($value) ? implode("\n", array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : ''));
                    if ($text !== '') {
                        $answers[] = $text;
                    }
                }
                if ($answers !== []) {
                    $free = FreeText::of($fields, FreeText::spec((int) get_post_meta($id, '_cfl_form_id', true)));
                    $key  = $kind === 'real' ? $id : md5($free !== [] ? Phrases::plain(implode("\n", $free)) : implode("\n", $answers));
                    $out[$kind][$key] ??= $answers;
                }
            }
        }

        return self::$messages = $out;
    }

    /**
     * @param string[] $statuses
     * @param array<int,array<string,string>> $meta
     * @return int[]
     */
    private static function entries(array $statuses, array $meta = []): array
    {
        $ids = get_posts([
            'post_type'              => 'coco_form_entry',
            'post_status'            => $statuses,
            'fields'                 => 'ids',
            'numberposts'            => self::MESSAGES,
            'orderby'                => 'ID',
            'order'                  => 'DESC',
            'date_query'             => [['after' => self::DAYS . ' days ago']],
            'meta_query'             => $meta,
        ]);
        _prime_post_caches($ids, false, true);

        return array_map('intval', $ids);
    }

    private static function around(string $text, string $needle): string
    {
        $at    = (int) mb_strpos($text, $needle);
        $start = max(0, $at - 40);
        $part  = mb_substr($text, $start, mb_strlen($needle) + 80);

        return ($start > 0 ? '…' : '') . trim($part) . (mb_strlen($text) > $start + mb_strlen($part) ? '…' : '');
    }

    /* ============================================================
     *   ON THE SCREEN
     * ============================================================ */

    /** For Settings → Protection: asked by the page once it is open, so counting never slows the page down. */
    public function handle_list(): void
    {
        check_ajax_referer(self::LIST_ACTION);
        if (!current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }
        wp_send_json_success(array_map(static fn(array $item): array => ['phrase' => $item['phrase'], 'words' => self::words($item), 'example' => $item['example']], self::all()));
    }

    /** On the page of a held message: try a phrase of it, then add it. Works without JavaScript. */
    public static function card(int $entry_id): void
    {
        $typed = is_string($_GET['phrase'] ?? null) ? trim(sanitize_text_field(wp_unslash($_GET['phrase']))) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only shows numbers
        $typed = mb_substr($typed, 0, 200);
        $offer = $typed;
        if ($offer === '') {
            $ai = get_post_meta($entry_id, AiCheck::META, true);
            foreach (is_array($ai) ? (array) ($ai['phrases'] ?? []) : [] as $phrase) {
                $offer = $offer ?: (is_string($phrase) ? self::usable($phrase) : '');
            }
        }

        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;" id="cfl-phrase">';
        echo '<h2 style="margin-top:0;">' . esc_html__('Hold the next ones like this', 'coco-form-lite') . '</h2>';
        echo '<p>' . esc_html__('Two or three words, or the web address, that only such messages have. They become a line of «Forbidden words».', 'coco-form-lite') . '</p>';
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '#cfl-phrase"><input type="hidden" name="page" value="coco-form-lite-entries"><input type="hidden" name="view" value="' . esc_attr((string) $entry_id) . '">'
            . '<label class="screen-reader-text" for="cfl-phrase-text">' . esc_html__('Words', 'coco-form-lite') . '</label><input type="text" id="cfl-phrase-text" name="phrase" value="' . esc_attr($offer) . '" class="regular-text" maxlength="200" required> '
            . '<button type="submit" class="button">' . esc_html__('What would it hold?', 'coco-form-lite') . '</button></form>';

        if ($typed !== '') {
            $have = Settings::find_forbidden([$typed], Settings::str('forbidden_words'));
            if ($have !== null) {
                /* translators: %s: the line of the «Forbidden words» list */
                echo '<p role="status"><strong>' . esc_html(sprintf(__('Such messages are held already: the list has «%s».', 'coco-form-lite'), $have)) . '</strong></p>';
            } elseif (mb_strlen(Phrases::plain($typed)) < 3) {
                echo '<p role="status">' . esc_html__('Too short: it would hold nearly everything.', 'coco-form-lite') . '</p>';
            } else {
                $item = self::preview($typed);
                echo '<p role="status"' . ($item['real'] > 0 ? ' style="color:#8a4b00;"' : '') . '><strong>' . esc_html(self::words($item)) . '</strong>' . ($item['example'] !== '' ? '<br><span class="description">' . esc_html($item['example']) . '</span>' : '') . '</p>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::ADD_ACTION) . '"><input type="hidden" name="entry" value="' . esc_attr((string) $entry_id) . '"><input type="hidden" name="phrase" value="' . esc_attr($typed) . '">';
                wp_nonce_field(self::ADD_ACTION);
                /* translators: %s: words */
                echo '<button type="submit" class="button' . ($item['real'] > 0 ? '' : ' button-primary') . '">' . esc_html(sprintf($item['real'] > 0 ? __('Add «%s» anyway', 'coco-form-lite') : __('Add «%s» to Forbidden words', 'coco-form-lite'), $typed)) . '</button></form>';
            }
        }
        echo '</div>';
    }

    public function handle_add(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'coco-form-lite'), '', ['response' => 403]);
        }
        check_admin_referer(self::ADD_ACTION);

        $phrase = is_string($_POST['phrase'] ?? null) ? mb_substr(trim(sanitize_text_field(wp_unslash($_POST['phrase']))), 0, 200) : '';
        if (mb_strlen(Phrases::plain($phrase)) >= 3) {
            Settings::save(['forbidden_words' => Settings::merge_words(Settings::str('forbidden_words'), [$phrase])]);
        }
        wp_safe_redirect(add_query_arg('phrase', rawurlencode($phrase), AdminEntries::list_url('spam', 0, ['view' => absint($_POST['entry'] ?? 0)])) . '#cfl-phrase');
        exit;
    }
}
