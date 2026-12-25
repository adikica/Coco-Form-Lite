<?php
// includes/Retention.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Data lifecycle: automatic pruning, orphan-file cleanup, and the GDPR
 * export/erase endpoints WordPress exposes under Tools.
 *
 * The previous build kept every entry and every uploaded file forever, with no
 * way to answer a subject-access or erasure request short of hand-editing the
 * database — and deleting an entry left its files on disk indefinitely.
 */
final class Retention
{
    public const CRON_HOOK = 'cfl_prune_entries';

    public function hooks(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'prune']);

        // Files belong to the entry; when the entry goes, they go.
        add_action('before_delete_post', [self::class, 'on_delete_entry'], 10, 1);

        add_filter('wp_privacy_personal_data_exporters', [self::class, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers',   [self::class, 'register_eraser']);
        add_action('admin_init', [self::class, 'privacy_text']);
    }

    /** A draft for the site's privacy policy (Settings → Privacy → Policy Guide): WordPress tells the owner when it changes. */
    public static function privacy_text(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $days = Settings::int('retention_days');
        $text = '<p>' . __('When you send a form, we store what you write, the files you add, the time and your IP address on this website, and send them to us by email.', 'coco-form-lite') . ' '
            . ($days > 0
                /* translators: %d: number of days */
                ? sprintf(_n('We delete them from the website after %d day.', 'We delete them from the website after %d days.', $days, 'coco-form-lite'), $days)
                : __('They stay there until we delete them.', 'coco-form-lite')) . '</p>';
        if (AiCheck::provider() !== '') {
            $text .= '<p>' . sprintf(
                /* translators: %s: name of an AI service, e.g. "Claude (Anthropic)" */
                __('To keep spam out, the text of a message and the options you choose are also read by the AI service %s. Short answers such as your name, phone number or address, the first part of email addresses, your IP address and your files are not sent. What you write about yourself inside the message is sent with it. A message taken for spam is kept, and a person can still read it.', 'coco-form-lite'),
                esc_html(AiClient::PROVIDERS[AiCheck::provider()]['name'])
            ) . '</p>';
        }
        wp_add_privacy_policy_content('Coco Form Lite', $text);
    }

    /* ============================================================
     *   SCHEDULE
     * ============================================================ */

    public static function reschedule(): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK);

        if (Settings::int('retention_days') <= 0 && self::spam_days() <= 0) {
            if ($scheduled) {
                wp_unschedule_event($scheduled, self::CRON_HOOK);
            }
            return;
        }

        if (!$scheduled) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    public static function unschedule(): void
    {
        $scheduled = wp_next_scheduled(self::CRON_HOOK);
        if ($scheduled) {
            wp_unschedule_event($scheduled, self::CRON_HOOK);
        }
    }

    /* ============================================================
     *   PRUNING
     * ============================================================ */

    public static function prune(): void
    {
        self::prune_older(['private', 'trash'], Settings::int('retention_days'));

        // A spam wave can store more in a day than one batch deletes, so the Spam folder gets several.
        for ($batch = 0; $batch < 10; $batch++) {
            if (self::prune_older([SpamFolder::STATUS], self::spam_days()) < self::PRUNE_BATCH) {
                break;
            }
        }

        SpamFolder::queue_digest(); // a summary that got lost (its own read failed, the plugin was off) is planned again
    }

    /** Days a held message is kept: its own setting, or the general one when that is shorter. 0 = for good. */
    public static function spam_days(): int
    {
        $limits = array_filter([Settings::int('spam_retention_days', 30), Settings::int('retention_days')], static fn(int $d): bool => $d > 0);

        return $limits === [] ? 0 : min($limits);
    }

    private const PRUNE_BATCH = 200;

    /** @param string[] $statuses @return int How many were deleted. */
    private static function prune_older(array $statuses, int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        // Batched: a site with 200k entries must not try to load them all into
        // memory in one cron tick.
        $query = new \WP_Query([
            'post_type'              => 'coco_form_entry',
            'post_status'            => $statuses,
            'posts_per_page'         => self::PRUNE_BATCH,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'date_query'             => [[
                'column' => 'post_date_gmt',
                'before' => gmdate('Y-m-d H:i:s', time() - ($days * DAY_IN_SECONDS)),
            ]],
        ]);

        $deleted = 0;
        foreach ($query->posts as $entry_id) {
            $deleted += wp_delete_post((int) $entry_id, true) ? 1 : 0; // before_delete_post removes the files.
        }

        return $deleted;
    }

    public static function on_delete_entry(int $post_id): void
    {
        if (get_post_type($post_id) === 'coco_form_entry') {
            Uploads::delete_for_entry($post_id);
        }
    }

    /* ============================================================
     *   GDPR — Tools → Export / Erase Personal Data
     * ============================================================ */

    public static function register_exporter(array $exporters): array
    {
        $exporters['coco-form-lite'] = [
            'exporter_friendly_name' => __('Coco Form Lite submissions', 'coco-form-lite'),
            'callback'               => [self::class, 'export'],
        ];
        return $exporters;
    }

    public static function register_eraser(array $erasers): array
    {
        $erasers['coco-form-lite'] = [
            'eraser_friendly_name' => __('Coco Form Lite submissions', 'coco-form-lite'),
            'callback'             => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /** @return array{data:array,done:bool}|\WP_Error */
    public static function export(string $email, int $page = 1): array|\WP_Error
    {
        $items = [];
        $all   = self::find_by_email($email);
        if (is_wp_error($all)) {
            return $all;
        }

        foreach (array_slice($all, max(0, $page - 1) * self::PER_PAGE, self::PER_PAGE, true) as $entry_id => $fields) {
            $post = get_post($entry_id);
            $ip   = (string) get_post_meta($entry_id, '_cfl_sender_ip', true);
            if (!$post || self::read_failed()) {
                return self::read_error();
            }
            $data = [];

            foreach ($fields as $key => $value) {
                $data[] = [
                    'name'  => Validator::humanize((string) $key),
                    'value' => is_array($value) ? implode(', ', $value) : (string) $value,
                ];
            }

            $data[] = ['name' => __('Submitted', 'coco-form-lite'), 'value' => (string) get_the_date('c', $post)];
            $data[] = ['name' => __('IP address', 'coco-form-lite'), 'value' => $ip];

            $items[] = [
                'group_id'    => 'coco-form-lite',
                'group_label' => __('Form submissions', 'coco-form-lite'),
                'item_id'     => 'cfl-entry-' . $entry_id,
                'data'        => $data,
            ];
        }

        return ['data' => $items, 'done' => count($all) <= max(1, $page) * self::PER_PAGE];
    }

    /** @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}|\WP_Error */
    public static function erase(string $email, int $page = 1): array|\WP_Error
    {
        $all = self::find_by_email($email);
        if (is_wp_error($all)) {
            return $all;
        }

        global $wpdb;

        // $page is not used: the entries deleted by the last call are gone, so the first ones left are always next.
        $removed  = 0;
        $retained = 0;
        $done     = true;

        foreach (array_keys($all) as $entry_id) {
            if ($removed >= self::PER_PAGE) {
                $done = false;
                break;
            }
            $wpdb->last_error = ''; // an entry already in memory asks nothing, and the last one's error would count for it
            get_post_meta($entry_id, '_cfl_uploaded_files', true); // its files go with it, so their list must be readable
            if (self::read_failed()) {
                $retained++;
                continue;
            }
            wp_delete_post($entry_id, true) ? $removed++ : $retained++;
        }

        return [
            'items_removed'  => $removed > 0,
            'items_retained' => $retained > 0,
            'messages'       => $done && $retained > 0
                ? [__('Some form submissions could not be deleted. Please delete them under Coco Form Lite → Entries.', 'coco-form-lite')]
                : [],
            'done'           => $done,
        ];
    }

    private const PER_PAGE = 50;

    /**
     * Entries are stored as a serialised meta array, so there is no indexed
     * column to match on. A LIKE against the serialised blob is the pragmatic
     * option; results are re-checked in PHP so a partial string match cannot
     * return someone else's entry. ALL of them, in every folder: a page of the
     * unchecked matches is not a page of the person's entries.
     *
     * @return array<int,array<string,mixed>>|\WP_Error Entry id => its fields. The error when a read failed: «nothing
     *                                                  found» would tell the person nothing is stored.
     */
    private static function find_by_email(string $email): array|\WP_Error
    {
        global $wpdb;

        $email = sanitize_email($email);
        if ($email === '') {
            return [];
        }

        $matched = [];
        $after   = 0;

        do {
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT pm.post_id, pm.meta_value
                   FROM {$wpdb->postmeta} pm
                   INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                  WHERE pm.meta_key = '_cfl_fields'
                    AND pm.meta_value LIKE %s
                    AND p.post_type = 'coco_form_entry'
                    AND pm.post_id > %d
                  ORDER BY pm.post_id ASC
                  LIMIT 200",
                '%' . $wpdb->esc_like($email) . '%',
                $after
            ));
            if (self::read_failed()) {
                return self::read_error();
            }

            foreach ($rows as $row) {
                $after = (int) $row->post_id;
                $fields = (array) maybe_unserialize($row->meta_value);
                foreach ($fields as $value) {
                    $value = is_array($value) ? implode(' ', $value) : (string) $value;
                    if (strcasecmp(trim($value), $email) === 0) {
                        $matched[$after] = $fields;
                        break;
                    }
                }
            }
        } while (count($rows) === 200);

        return $matched;
    }

    /** Whether the last query failed. WordPress itself answers a failed read like an empty one. */
    private static function read_failed(): bool
    {
        global $wpdb;

        return $wpdb->last_error !== '';
    }

    private static function read_error(): \WP_Error
    {
        return new \WP_Error('cfl_read_failed', __('The form submissions could not be read. Please try again.', 'coco-form-lite'));
    }
}
