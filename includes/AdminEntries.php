<?php
// includes/AdminEntries.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class AdminEntries {
    public function hooks(): void {
        add_action('admin_post_cfl_export_csv', [$this, 'export_csv']);
        add_action('admin_post_cfl_export_excel', [$this, 'export_excel']); // NEW
        add_action('admin_post_cfl_export_pdf_html', [$this, 'export_pdf_html']);
        add_action('admin_post_cfl_bulk_action', [$this, 'handle_bulk_action']);
    }

    /** The screen's folders. Spam and Trash are post statuses; «failed» is the inbox entries not known to be mailed. */
    private const FOLDERS = ['inbox', 'failed', 'spam', 'trash'];

    /** Bulk action => its label, per folder. The handler checks each entry's own state again. */
    private static function actions(string $folder): array {
        $spam    = ['notspam' => __('Not spam: move to the inbox, email what was not emailed yet', 'coco-form-lite')];
        $resend  = ['resend' => __('Send the email again', 'coco-form-lite')];
        $common  = ['spam' => __('Move to Spam', 'coco-form-lite'), 'trash' => __('Move to Trash', 'coco-form-lite')];
        $exports = [
            'export_csv'   => __('Export Selected (CSV)', 'coco-form-lite'),
            'export_excel' => __('Export Selected (Excel)', 'coco-form-lite'),
            'export_pdf'   => __('Export Selected (Print/PDF)', 'coco-form-lite'),
        ];

        return match ($folder) {
            'spam'   => $spam,
            'trash'  => ['restore' => __('Restore', 'coco-form-lite')],
            'failed' => $resend + $exports + $common,
            default  => $exports + $common,
        } + ['delete' => __('Delete Permanently', 'coco-form-lite')];
    }

    /** @return array<string,mixed> WP_Query arguments. */
    private static function folder_query(string $folder, int $form): array {
        $meta = [];
        if ($form > 0) {
            $meta[] = ['key' => '_cfl_form_id', 'value' => $form, 'compare' => '='];
        }
        if ($folder === 'failed') {
            // No value at all: see Submit::mail_state().
            $meta[] = [
                'relation' => 'OR',
                ['key' => '_cfl_sent', 'compare' => 'NOT EXISTS'],
                ['key' => '_cfl_sent', 'value' => ['', '0'], 'compare' => 'IN'],
            ];
        }

        return [
            'post_type'   => 'coco_form_entry',
            'post_status' => match ($folder) {
                'spam'  => SpamFolder::STATUS,
                'trash' => 'trash',
                default => 'private',
            },
        ] + ($meta === [] ? [] : ['meta_query' => $meta]);
    }

    public static function list_url(string $folder, int $form = 0, array $more = []): string {
        return add_query_arg(array_filter([
            'page'   => 'coco-form-lite-entries',
            'folder' => $folder === 'inbox' ? null : $folder,
            'form'   => $form ?: null,
        ]) + $more, admin_url('admin.php'));
    }

    public function render_entries_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        // NEW: Check if viewing single entry details
        $view_entry = isset($_GET['view']) ? (int) $_GET['view'] : 0;
        if ($view_entry > 0) {
            $this->render_entry_detail($view_entry);
            return;
        }

        $folder = sanitize_key((string) ($_GET['folder'] ?? ''));
        $folder = in_array($folder, self::FOLDERS, true) ? $folder : 'inbox';
        $paged  = max(1, (int)($_GET['paged'] ?? 1));
        $per    = max(10, min(100, (int)($_GET['per'] ?? 20)));
        $form   = max(0, (int)($_GET['form'] ?? 0));

        $args = self::folder_query($folder, $form) + ['posts_per_page' => $per, 'paged' => $paged];
        $q    = new \WP_Query($args);
        if (!$q->have_posts() && $paged > 1) { // the last page was just emptied
            $paged = 1;
            $q     = new \WP_Query(['paged' => 1] + $args);
        }

        echo '<div class="wrap"><h1>' . esc_html__('Entries', 'coco-form-lite') . '</h1>';
        $this->render_notice();

        // Folders
        $links = [];
        foreach ([
            'inbox'  => __('Inbox', 'coco-form-lite'),
            'failed' => __('Email failed', 'coco-form-lite'),
            'spam'   => __('Spam', 'coco-form-lite'),
            'trash'  => __('Trash', 'coco-form-lite'),
        ] as $key => $label) {
            $count   = $key === $folder ? $q : new \WP_Query(self::folder_query($key, $form) + ['posts_per_page' => 1, 'fields' => 'ids']);
            $links[] = sprintf(
                '<li><a href="%s"%s>%s <span class="count">(%s)</span></a>',
                esc_url(self::list_url($key, $form)),
                $key === $folder ? ' class="current" aria-current="page"' : '',
                esc_html($label),
                esc_html(number_format_i18n((int) $count->found_posts))
            );
        }
        echo '<ul class="subsubsub">' . implode(" |</li>\n", $links) . '</li></ul><br class="clear">';

        if ($folder === 'spam') {
            $days = Retention::spam_days();
            echo '<p class="description">' . esc_html__('Messages a spam rule held, and those you moved here. «Not spam» moves a message to the inbox and emails it if it was not emailed yet.', 'coco-form-lite');
            if ($days > 0) {
                /* translators: %d: number of days */
                echo ' ' . esc_html(sprintf(_n('They are deleted after %d day.', 'They are deleted after %d days.', $days, 'coco-form-lite'), $days));
            }
            echo '</p>';
        } elseif ($folder === 'failed') {
            echo '<p class="description">' . esc_html__('These messages are saved, but the notification email did not go out, or («Not known») may not have. If several fail, check the site\'s email (SMTP) settings first.', 'coco-form-lite') . '</p>';
        }

        // Filter and export forms
        echo '<form method="get" style="margin:12px 0;">';
        echo '<input type="hidden" name="page" value="coco-form-lite-entries" />';
        echo '<input type="hidden" name="folder" value="' . esc_attr($folder) . '" />';
        echo '<label>Form ID: <input type="number" name="form" value="' . esc_attr((string)$form) . '" style="width:120px;"></label> ';
        echo '<label>Per page: <input type="number" name="per" value="' . esc_attr((string)$per) . '" style="width:80px;"></label> ';
        echo '<button class="button">Apply</button> ';
        
        // Export buttons: they export the inbox, so they stand in the inbox
        if ($folder === 'inbox') {
            $csv = wp_nonce_url(
                admin_url('admin-post.php?action=cfl_export_csv&form=' . $form),
                'cfl_export_csv_' . $form
            );
            $excel = wp_nonce_url(
                admin_url('admin-post.php?action=cfl_export_excel&form=' . $form),
                'cfl_export_excel_' . $form
            );
            $pdf = wp_nonce_url(
                admin_url('admin-post.php?action=cfl_export_pdf_html&form=' . $form),
                'cfl_export_pdf_html_' . $form
            );
            echo '<a class="button button-primary" href="' . esc_url($csv) . '">📄 CSV</a> ';
            echo '<a class="button button-primary" href="' . esc_url($excel) . '">📊 Excel</a> ';
            echo '<a class="button" href="' . esc_url($pdf) . '">🖨️ PDF (print)</a>';
        }
        echo '</form>';

        if ($q->have_posts()) {
            $bulk_action_url = admin_url('admin-post.php');
            echo '<form method="post" action="' . esc_url($bulk_action_url) . '" id="cfl-bulk-form">';
            echo '<input type="hidden" name="action" value="cfl_bulk_action" />';
            echo '<input type="hidden" name="folder" value="' . esc_attr($folder) . '" />';
            echo '<input type="hidden" name="form" value="' . esc_attr((string)$form) . '" />';
            echo '<input type="hidden" name="paged" value="' . esc_attr((string)$paged) . '" />';
            echo '<input type="hidden" name="per" value="' . esc_attr((string)$per) . '" />';
            wp_nonce_field('cfl_bulk_action', 'cfl_bulk_nonce');

            // Bulk actions
            echo '<div class="tablenav top" style="margin-bottom:12px;">';
            echo '<div class="alignleft actions bulkactions">';
            echo '<label class="screen-reader-text" for="cfl-bulk-action-select">' . esc_html__('Bulk action', 'coco-form-lite') . '</label>';
            echo '<select name="bulk_action" id="cfl-bulk-action-select">';
            echo '<option value="">' . esc_html__('Bulk Actions', 'coco-form-lite') . '</option>';
            foreach (self::actions($folder) as $value => $label) {
                echo '<option value="' . esc_attr($value) . '">' . esc_html($label) . '</option>';
            }
            echo '</select> ';
            echo '<button type="submit" class="button action" id="cfl-bulk-apply">' . esc_html__('Apply', 'coco-form-lite') . '</button>';
            echo '</div></div>';

            // Entries table
            $state = $folder === 'spam' ? __('Why it was held', 'coco-form-lite') : __('Email', 'coco-form-lite');
            echo '<div style="overflow-x:auto;"><table class="widefat striped">'; // on a phone the table scrolls, not the page
            echo '<thead><tr>';
            echo '<th style="width:40px;"><input type="checkbox" id="cfl-select-all" aria-label="' . esc_attr__('Select all', 'coco-form-lite') . '" /></th>';
            echo '<th>ID</th><th>Form</th><th>Date</th><th>IP</th><th>' . esc_html($state) . '</th><th>Fields (preview)</th><th>Actions</th>';
            echo '</tr></thead><tbody>';

            while ($q->have_posts()) {
                $q->the_post();
                $id = get_the_ID();
                $form_id = (int) get_post_meta($id, '_cfl_form_id', true);
                $ip = (string) get_post_meta($id, '_cfl_sender_ip', true);
                $fields = (array) get_post_meta($id, '_cfl_fields', true);
                
                $preview = [];
                foreach ($fields as $k => $v) {
                    $preview[] = $k . ': ' . wp_html_excerpt(is_array($v) ? implode(', ', $v) : (string)$v, 200, '…');
                    if (count($preview) >= 3) break;
                }

                $view_url = self::list_url($folder, $form, ['view' => $id]);

                echo '<tr>';
                /* translators: %d: entry number */
                echo '<td><input type="checkbox" name="entry_ids[]" value="' . esc_attr((string)$id) . '" class="cfl-entry-checkbox" aria-label="' . esc_attr(sprintf(__('Select entry %d', 'coco-form-lite'), $id)) . '" /></td>';
                echo '<td><a href="' . esc_url($view_url) . '"><strong>' . esc_html((string)$id) . '</strong></a></td>';
                echo '<td>' . esc_html((string)$form_id) . '</td>';
                echo '<td>' . esc_html(get_the_date('Y-m-d H:i')) . '</td>';
                echo '<td>' . esc_html($ip) . '</td>';
                $ai = $folder === 'spam' ? null : get_post_meta($id, AiCheck::META, true);
                echo '<td>' . esc_html($folder === 'spam' ? SpamFolder::reason($id) : self::mail_state($id)) . (is_array($ai) && ($ai['verdict'] ?? '') === 'spam' ? '<br><span style="color:#8a4b00;">' . esc_html__('AI', 'coco-form-lite') . ' — ' . esc_html(AiCheck::words($ai)) . '</span>' : '') . '</td>';
                echo '<td style="overflow-wrap:anywhere;">' . esc_html(implode(' | ', $preview)) . '</td>';
                echo '<td><a href="' . esc_url($view_url) . '" class="button button-small">View Details</a>';
                $quick = ['spam' => ['notspam', __('Not spam', 'coco-form-lite')], 'failed' => ['resend', __('Send again', 'coco-form-lite')], 'trash' => ['restore', __('Restore', 'coco-form-lite')]][$folder] ?? null;
                if ($folder === 'inbox' && is_array($ai) && ($ai['verdict'] ?? '') === 'spam') {
                    $quick = ['spam', __('Move to Spam', 'coco-form-lite')]; // the AI only marked it: a person agrees
                }
                if ($quick !== null && ($folder !== 'failed' || Submit::mail_state($id) === 'failed')) {
                    echo ' <button type="submit" name="cfl_one" value="' . esc_attr($quick[0] . ':' . $id) . '" class="button button-small">' . esc_html($quick[1]) . '</button>';
                }
                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody></table></div>';
            echo '</form>';

            // Pagination
            $total = (int) $q->found_posts;
            $pages = max(1, (int) ceil($total / $per));
            
            if ($pages > 1) {
                echo '<div class="tablenav"><div class="tablenav-pages">';
                for ($i = 1; $i <= $pages; $i++) {
                    $url = self::list_url($folder, $form, ['per' => $per, 'paged' => $i]);
                    $cls = $i === $paged ? 'button button-primary' : 'button';
                    echo '<a class="' . $cls . '" href="' . esc_url($url) . '">' . $i . '</a> ';
                }
                echo '</div></div>';
            }

            // JavaScript
            echo '<script>
                (function() {
                    const masterCheckbox = document.getElementById("cfl-select-all");
                    const checkboxes = document.querySelectorAll(".cfl-entry-checkbox");
                    const form = document.getElementById("cfl-bulk-form");
                    const bulkSelect = document.getElementById("cfl-bulk-action-select");

                    if (masterCheckbox) {
                        masterCheckbox.addEventListener("change", function() {
                            checkboxes.forEach(cb => cb.checked = this.checked);
                        });
                    }

                    checkboxes.forEach(cb => {
                        cb.addEventListener("change", function() {
                            const allChecked = Array.from(checkboxes).every(c => c.checked);
                            const someChecked = Array.from(checkboxes).some(c => c.checked);
                            if (masterCheckbox) {
                                masterCheckbox.checked = allChecked;
                                masterCheckbox.indeterminate = someChecked && !allChecked;
                            }
                        });
                    });

                    if (form) {
                        form.addEventListener("submit", function(e) {
                            if (e.submitter && e.submitter.name === "cfl_one") return; // a button of one row
                            const action = bulkSelect.value;
                            const checked = Array.from(checkboxes).filter(c => c.checked);

                            if (!action) {
                                e.preventDefault();
                                alert("Please select a bulk action.");
                                return false;
                            }

                            if (checked.length === 0) {
                                e.preventDefault();
                                alert("Please select at least one entry.");
                                return false;
                            }

                            if (action === "delete") {
                                if (!confirm("Are you sure you want to permanently delete " + checked.length + " entries? This cannot be undone.")) {
                                    e.preventDefault();
                                    return false;
                                }
                            } else if (action === "trash") {
                                if (!confirm("Move " + checked.length + " entries to trash?")) {
                                    e.preventDefault();
                                    return false;
                                }
                            }
                        });
                    }
                })();
            </script>';

            wp_reset_postdata();
        } else {
            echo '<p>' . esc_html(match ($folder) {
                'failed' => __('No failed emails.', 'coco-form-lite'),
                'spam'   => __('The Spam folder is empty.', 'coco-form-lite'),
                'trash'  => __('The trash is empty.', 'coco-form-lite'),
                default  => __('No entries found.', 'coco-form-lite'),
            }) . '</p>';
        }

        echo '</div>';
    }

    private static function mail_state(int $entry_id): string {
        return match (Submit::mail_state($entry_id)) {
            'sent'   => __('Sent', 'coco-form-lite'),
            'failed' => __('Not sent', 'coco-form-lite'),
            default  => __('Not known', 'coco-form-lite'),
        };
    }

    /** What the last action did, from the counts handle_bulk_action() put in the address. */
    private function render_notice(): void {
        $did = sanitize_key((string) ($_GET['cfl_did'] ?? ''));
        [$done, $mailed, $failed, $skipped, $waiting] = array_map(
            static fn(string $key): int => max(0, (int) ($_GET[$key] ?? 0)),
            ['cfl_n', 'cfl_m', 'cfl_x', 'cfl_k', 'cfl_w']
        );

        /* translators: %d: number of entries */
        $text = match ($did) {
            /* translators: 1: number of messages moved, 2: number of messages emailed */
            'notspam' => sprintf(__('Moved to the inbox: %1$d. Emailed: %2$d.', 'coco-form-lite'), $done, $mailed),
            'resend'  => sprintf(__('Emailed: %d.', 'coco-form-lite'), $done),
            'spam'    => sprintf(__('Moved to Spam: %d.', 'coco-form-lite'), $done),
            'trash'   => sprintf(__('Moved to the trash: %d.', 'coco-form-lite'), $done),
            'restore' => sprintf(__('Restored: %d.', 'coco-form-lite'), $done),
            'delete'  => sprintf(__('Deleted permanently: %d.', 'coco-form-lite'), $done),
            default   => '',
        };
        if ($text === '') {
            return;
        }

        if ($failed > 0) {
            /* translators: %d: number of messages */
            $text .= ' ' . sprintf(__('The email failed for %d: they are under «Email failed». Check the site\'s email (SMTP) settings.', 'coco-form-lite'), $failed);
        }
        if ($waiting > 0) {
            /* translators: %d: number of messages */
            $text .= ' ' . sprintf(__('Not emailed now: %d. Open the message: it says whether it was emailed before, and «Send again» emails it.', 'coco-form-lite'), $waiting);
        }
        if ($skipped > 0) {
            /* translators: %d: number of entries */
            $text .= ' ' . sprintf(__('Not changed: %d.', 'coco-form-lite'), $skipped);
        }

        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            $failed > 0 ? 'error' : ($done > 0 && $waiting === 0 ? 'success' : 'warning'),
            esc_html($text)
        );
    }

    /* =======================
     *   ENTRY DETAIL VIEW (NEW)
     * ======================= */

    private function render_entry_detail(int $entry_id): void {
        $post = get_post($entry_id);
        
        if (!$post || $post->post_type !== 'coco_form_entry') {
            echo '<div class="wrap"><h1>Entry Not Found</h1>';
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=coco-form-lite-entries')) . '">&larr; Back to Entries</a></p>';
            echo '</div>';
            return;
        }

        $form_id = (int) get_post_meta($entry_id, '_cfl_form_id', true);
        $fields = get_post_meta($entry_id, '_cfl_fields', true);
        $fields = is_array($fields) ? $fields : [];
        $ip = (string) get_post_meta($entry_id, '_cfl_sender_ip', true);
        $status = (string) get_post_status($entry_id);
        $folder = $status === SpamFolder::STATUS ? 'spam' : ($status === 'trash' ? 'trash' : 'inbox');
        $back = sanitize_key((string) ($_GET['folder'] ?? ''));
        $back = self::list_url(in_array($back, self::FOLDERS, true) ? $back : $folder, max(0, (int) ($_GET['form'] ?? 0)));
        $mail = Submit::mail_state($entry_id);
        $sent = $mail === 'sent';
        $uploaded_files = get_post_meta($entry_id, '_cfl_uploaded_files', true);
        $uploaded_files = is_array($uploaded_files) ? $uploaded_files : [];
        $to_meta = get_post_meta($entry_id, '_cfl_email_to_used', true);
        $to = is_array($to_meta) ? $to_meta : ($to_meta ? [$to_meta] : []);
        $reply_to = (string) get_post_meta($entry_id, '_cfl_reply_to_used', true);

        echo '<div class="wrap">';
        echo '<h1>Entry Details #' . esc_html((string)$entry_id) . '</h1>';
        $this->render_notice();
        echo '<p><a href="' . esc_url($back) . '">&larr; Back to Entries</a></p>';

        if ($folder === 'spam') {
            echo '<div class="notice notice-warning inline"><p><strong>' . esc_html(match ($mail) {
                'sent'   => __('In the Spam folder. It was emailed before it came here.', 'coco-form-lite'),
                'failed' => __('Held as possible spam, not emailed.', 'coco-form-lite'),
                default  => __('In the Spam folder. It is not known whether it was emailed before.', 'coco-form-lite'),
            }) . '</strong> ' . esc_html(SpamFolder::reason($entry_id)) . '.';
            if (get_post_meta($entry_id, '_cfl_spam_asked', true) === '1') {
                echo ' ' . esc_html__('A corrected copy may already be in the inbox.', 'coco-form-lite');
            }
            $dropped = (int) get_post_meta($entry_id, '_cfl_spam_files', true);
            if ($dropped > 0) {
                /* translators: %d: number of files */
                echo ' ' . esc_html(sprintf(_n('The %d file chosen with it was not kept.', 'The %d files chosen with it were not kept.', $dropped, 'coco-form-lite'), $dropped));
            }
            echo '</p></div>';
        } elseif ($folder === 'inbox' && $mail === 'unknown') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('It is not known whether this message was emailed: it may be on its way right now, or the server stopped in the middle. Look in your mailbox before you send it again.', 'coco-form-lite') . '</p></div>';
        }

        // What can be done with it: the same handler as the list's bulk actions
        $buttons = match (true) {
            $folder === 'spam'  => ['notspam' => $mail === 'failed' ? __('Not spam: move to the inbox and email it', 'coco-form-lite') : __('Not spam: move to the inbox', 'coco-form-lite')],
            $folder === 'trash' => ['restore' => __('Restore', 'coco-form-lite')],
            default             => ($sent ? [] : ['resend' => __('Send the email again', 'coco-form-lite')])
                + ['spam' => __('Move to Spam', 'coco-form-lite'), 'trash' => __('Move to Trash', 'coco-form-lite')],
        };
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0;">';
        echo '<input type="hidden" name="action" value="cfl_bulk_action" /><input type="hidden" name="back" value="entry" /><input type="hidden" name="seen" value="' . esc_attr($mail) . '" />';
        echo '<input type="hidden" name="folder" value="' . esc_attr($folder) . '" />';
        wp_nonce_field('cfl_bulk_action', 'cfl_bulk_nonce');
        foreach ($buttons as $action => $label) {
            echo '<button type="submit" name="cfl_one" value="' . esc_attr($action . ':' . $entry_id) . '" class="button' . (in_array($action, ['notspam', 'resend', 'restore'], true) ? ' button-primary' : '') . '">' . esc_html($label) . '</button> ';
        }
        echo '</form>';

        // Summary card
        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;">';
        echo '<h2 style="margin-top:0;">Summary</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th>Entry ID:</th><td><strong>' . esc_html((string)$entry_id) . '</strong></td></tr>';
        echo '<tr><th>Form ID:</th><td>' . esc_html((string)$form_id) . ' <a href="' . esc_url(get_edit_post_link($form_id)) . '">Edit Form</a></td></tr>';
        echo '<tr><th>Submitted:</th><td>' . esc_html(get_the_date('F j, Y g:i A', $entry_id)) . '</td></tr>';
        echo '<tr><th>IP Address:</th><td>' . esc_html($ip) . '</td></tr>';
        echo '<tr><th>Email Sent:</th><td>' . match ($mail) { 'sent' => '✅ Yes', 'failed' => '❌ No', default => '❔ ' . esc_html(self::mail_state($entry_id)) } . '</td></tr>';
        if ($to) {
            echo '<tr><th>' . ($sent ? 'Sent To:' : 'Addressed To:') . '</th><td>' . esc_html(implode(', ', $to)) . '</td></tr>';
        }
        $ai = AiCheck::words(get_post_meta($entry_id, AiCheck::META, true));
        if ($ai !== '') {
            echo '<tr><th>' . esc_html__('AI check:', 'coco-form-lite') . '</th><td>' . esc_html($ai) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '</div>';

        // Form fields card
        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;">';
        echo '<h2 style="margin-top:0;">Submitted Fields</h2>';
        echo '<table class="widefat striped"><thead><tr><th>Field Name</th><th>Value</th></tr></thead><tbody>';
        foreach ($fields as $k => $v) {
            $value = is_array($v) ? implode(', ', $v) : (string)$v;
            echo '<tr>';
            echo '<td><strong>' . esc_html($k) . '</strong></td>';
            echo '<td>' . nl2br(esc_html($value)) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';

        if ($folder === 'spam') {
            Suggestions::card($entry_id);
        }

        // Uploaded files card (if any)
        if (!empty($uploaded_files)) {
            echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;">';
            echo '<h2 style="margin-top:0;">📎 Uploaded Files</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Filename</th><th>Size</th><th>Actions</th></tr></thead><tbody>';
            foreach ($uploaded_files as $index => $file) {
                // Uploads::file_link() returns the authenticated admin-post
                // endpoint when "Protect uploaded files" is on, and the plain
                // URL when it is off. Never read $file['url'] directly.
                $download = Uploads::file_link($entry_id, (int) $index, $file);
                $missing  = empty($file['path']) || !is_file((string) $file['path']);

                echo '<tr>';
                echo '<td><strong>' . esc_html((string) ($file['original'] ?? $file['name'] ?? '')) . '</strong></td>';
                echo '<td>' . esc_html(size_format((int) ($file['size'] ?? 0))) . '</td>';
                echo '<td>';
                if ($missing) {
                    echo '<span class="description">' . esc_html__('File no longer on disk', 'coco-form-lite') . '</span>';
                } else {
                    echo '<a href="' . esc_url($download) . '" class="button button-small">' . esc_html__('Download', 'coco-form-lite') . '</a>';
                }
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
            echo '</div>';
        }

        // Reply button (if reply-to available)
        if ($reply_to) {
            $mailto = 'mailto:' . rawurlencode($reply_to) . '?subject=' . rawurlencode('Re: Form Submission #' . $entry_id);
            echo '<p><a href="' . esc_url($mailto) . '" class="button button-primary button-large">✉️ Reply to Sender</a></p>';
        }

        echo '</div>';
    }

    /* =======================
     *   BULK ACTION HANDLER
     * ======================= */

    public function handle_bulk_action(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }

        check_admin_referer('cfl_bulk_action', 'cfl_bulk_nonce');

        $bulk_action = sanitize_key((string) ($_POST['bulk_action'] ?? ''));

        // array_map() over a scalar is a fatal, and $_POST['entry_ids'] is
        // whatever the client sent — a string, or 50k ids.
        $raw_ids   = isset($_POST['entry_ids']) && is_array($_POST['entry_ids']) ? $_POST['entry_ids'] : [];
        $entry_ids = array_values(array_filter(array_map('intval', $raw_ids)));
        $entry_ids = array_slice(array_unique($entry_ids), 0, 500);

        // A button that acts on one entry: «action:id»
        if (is_string($_POST['cfl_one'] ?? null) && preg_match('/^([a-z]+):(\d+)$/', $_POST['cfl_one'], $one)) {
            $bulk_action = $one[1];
            $entry_ids   = [(int) $one[2]];
        }

        $folder = sanitize_key((string) ($_POST['folder'] ?? ''));
        $folder = in_array($folder, self::FOLDERS, true) ? $folder : 'inbox';
        $back   = self::list_url($folder, max(0, (int) ($_POST['form'] ?? 0)), [
            'paged' => max(1, (int) ($_POST['paged'] ?? 1)),
            'per'   => max(10, min(100, (int) ($_POST['per'] ?? 20))),
        ]);
        if (($_POST['back'] ?? '') === 'entry' && count($entry_ids) === 1 && !in_array($bulk_action, ['trash', 'delete'], true)) {
            $back = Submit::entry_admin_url($entry_ids[0]);
        }

        if (empty($entry_ids) || empty($bulk_action)) {
            wp_die('Invalid bulk action request');
        }

        match ($bulk_action) {
            'export_csv' => $this->stream_csv($this->selected_entries($entry_ids), 'coco_form_entries_selected'),
            'export_excel' => $this->stream_excel($this->selected_entries($entry_ids), 'coco_form_entries_selected'),
            'export_pdf' => $this->bulk_export_pdf($entry_ids),
            'notspam', 'resend', 'spam', 'trash', 'restore', 'delete' => $this->change($bulk_action, $entry_ids, $back),
            default => wp_die('Unknown bulk action')
        };
    }

    /* =======================
     *   EXPORT FUNCTIONS
     * ======================= */

    public function export_csv(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        
        $form = (int)($_GET['form'] ?? 0);
        check_admin_referer('cfl_export_csv_' . $form);

        $this->stream_csv($this->get_entries_for_export($form), 'coco_form_entries');
    }

    public function export_excel(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        
        $form = (int)($_GET['form'] ?? 0);
        check_admin_referer('cfl_export_excel_' . $form);

        $this->stream_excel($this->get_entries_for_export($form), 'coco_form_entries');
    }

    public function export_pdf_html(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        
        $form = (int)($_GET['form'] ?? 0);
        check_admin_referer('cfl_export_pdf_html_' . $form);

        $entries = $this->get_entries_for_export($form);

        header('Content-Type: text/html; charset=utf-8');
        
        // Enhanced PDF-friendly HTML
        echo '<!doctype html><html><head><meta charset="utf-8">';
        echo '<title>Coco Form Entries - ' . date('Y-m-d') . '</title>';
        echo '<style>
            @media print {
                body { margin: 0; }
                table { page-break-inside: auto; }
                tr { page-break-inside: avoid; page-break-after: auto; }
            }
            body { 
                font-family: Arial, Helvetica, sans-serif; 
                margin: 24px; 
                font-size: 11pt;
            }
            h1 { 
                margin: 0 0 20px; 
                color: #1a1a1a;
                font-size: 24pt;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin-bottom: 40px;
            }
            th, td { 
                border: 1px solid #666; 
                padding: 8px; 
                text-align: left;
                vertical-align: top;
            }
            th { 
                background: #f0f0f0; 
                font-weight: bold;
            }
            .footer {
                margin-top: 20px;
                font-size: 9pt;
                color: #666;
            }
        </style>';
        echo '</head><body>';
        echo '<h1>Coco Form Entries</h1>';
        echo '<p>Generated: ' . date('F j, Y g:i A') . '</p>';
        
        echo '<table><thead><tr>';
        echo '<th>Entry ID</th><th>Form ID</th><th>Date</th><th>IP</th><th>Field</th><th>Value</th>';
        echo '</tr></thead><tbody>';
        
        foreach ($entries as $entry) {
            foreach ($entry['fields'] as $k => $v) {
                $value = is_array($v) ? implode(', ', $v) : $v;
                echo '<tr>';
                echo '<td>' . esc_html((string)$entry['id']) . '</td>';
                echo '<td>' . esc_html((string)$entry['form_id']) . '</td>';
                echo '<td>' . esc_html($entry['date']) . '</td>';
                echo '<td>' . esc_html($entry['ip']) . '</td>';
                echo '<td><strong>' . esc_html($k) . '</strong></td>';
                echo '<td>' . nl2br(esc_html($value)) . '</td>';
                echo '</tr>';
            }
        }
        
        echo '</tbody></table>';
        echo '<div class="footer">Generated by Coco Form Lite</div>';
        echo '<script>window.print();</script>';
        echo '</body></html>';
        exit;
    }

    /* =======================
     *   BULK EXPORT HANDLERS
     * ======================= */

    private function bulk_export_pdf(array $entry_ids): void {
        header('Content-Type: text/html; charset=utf-8');
        
        echo '<!doctype html><html><head><meta charset="utf-8">';
        echo '<title>Coco Form Entries (Selected) - ' . date('Y-m-d') . '</title>';
        echo '<style>
            @media print {
                body { margin: 0; }
                table { page-break-inside: auto; }
                tr { page-break-inside: avoid; page-break-after: auto; }
            }
            body { 
                font-family: Arial, Helvetica, sans-serif; 
                margin: 24px; 
                font-size: 11pt;
            }
            h1 { 
                margin: 0 0 20px; 
                color: #1a1a1a;
                font-size: 24pt;
            }
            table { 
                width: 100%; 
                border-collapse: collapse; 
            }
            th, td { 
                border: 1px solid #666; 
                padding: 8px; 
                text-align: left;
                vertical-align: top;
            }
            th { 
                background: #f0f0f0; 
                font-weight: bold;
            }
        </style>';
        echo '</head><body>';
        echo '<h1>Coco Form Entries (Selected)</h1>';
        echo '<p>Generated: ' . date('F j, Y g:i A') . '</p>';
        
        echo '<table><thead><tr>';
        echo '<th>ID</th><th>Form</th><th>Date</th><th>IP</th><th>Field</th><th>Value</th>';
        echo '</tr></thead><tbody>';

        foreach ($entry_ids as $id) {
            $entry = $this->get_entry_data($id);
            if (!$entry) continue;

            foreach ($entry['fields'] as $k => $v) {
                $value = is_array($v) ? implode(', ', $v) : $v;
                echo '<tr>';
                echo '<td>' . esc_html((string)$entry['id']) . '</td>';
                echo '<td>' . esc_html((string)$entry['form_id']) . '</td>';
                echo '<td>' . esc_html($entry['date']) . '</td>';
                echo '<td>' . esc_html($entry['ip']) . '</td>';
                echo '<td><strong>' . esc_html($k) . '</strong></td>';
                echo '<td>' . nl2br(esc_html($value)) . '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '<script>window.print();</script></body></html>';
        exit;
    }

    /** @param int[] $entry_ids */
    private function change(string $action, array $entry_ids, string $back): never {
        $done = $mailed = $failed = $waiting = 0;

        foreach ($entry_ids as $id) {
            if (get_post_type($id) !== 'coco_form_entry') {
                continue;
            }
            $status = get_post_status($id);

            switch ($action) {
                case 'notspam':
                    $result  = SpamFolder::release($id);
                    $done   += $result !== 'missing' ? 1 : 0;
                    $mailed += $result === 'sent' ? 1 : 0;
                    $waiting += in_array($result, ['unknown', 'busy'], true) ? 1 : 0;
                    $failed += $result === 'failed' ? 1 : 0;
                    break;
                case 'resend':
                    // «Not known» may have arrived: only from a page that said so next to the button.
                    $looked  = ($_POST['seen'] ?? '') === 'unknown' || Submit::mail_state($id) === 'failed';
                    $result  = $status === 'private' && $looked ? (new Submit())->send_stored($id) : 'missing';
                    $done   += $result === 'sent' ? 1 : 0;
                    $failed += $result === 'failed' ? 1 : 0;
                    break;
                case 'spam':
                    $done += SpamFolder::mark($id) ? 1 : 0;
                    break;
                case 'trash':
                    $done += $status !== 'trash' && wp_trash_post($id) ? 1 : 0;
                    break;
                case 'restore':
                    // Back to the folder it came from; WordPress alone would make it a draft, which no folder shows.
                    add_filter('wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3);
                    $done += $status === 'trash' && wp_untrash_post($id) ? 1 : 0;
                    remove_filter('wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10);
                    break;
                case 'delete':
                    $done += wp_delete_post($id, true) ? 1 : 0;
                    break;
            }
        }

        $skipped = count($entry_ids) - $done - ($action === 'resend' ? $failed : 0);

        wp_safe_redirect(add_query_arg(array_filter([
            'cfl_did' => $action,
            'cfl_n'   => $done,
            'cfl_m'   => $mailed,
            'cfl_x'   => $failed,
            'cfl_k'   => $skipped,
            'cfl_w'   => $waiting,
        ]), $back));
        exit;
    }

    /* =======================
     *   HELPER FUNCTIONS
     * ======================= */

    private const EXPORT_COLUMNS = ['Entry ID', 'Form ID', 'Date', 'IP', 'Field', 'Value'];

    /** @param iterable<array<string,mixed>> $entries */
    private function stream_csv(iterable $entries, string $name): never {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '_' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // without this mark Excel shows «PÃ«rshÃ«ndetje»

        // The last argument: PHP's own backslash rule breaks a cell that holds \" for every other program.
        fputcsv($out, self::EXPORT_COLUMNS, ',', '"', '');
        foreach ($entries as $entry) {
            foreach ($entry['fields'] as $k => $v) {
                fputcsv($out, $this->csv_safe_row([
                    $entry['id'],
                    $entry['form_id'],
                    $entry['date'],
                    $entry['ip'],
                    $k,
                    is_array($v) ? implode(', ', $v) : $v,
                ]), ',', '"', '');
            }
        }

        fclose($out);
        exit;
    }

    /** Excel XML format (opens in Excel/LibreOffice). @param iterable<array<string,mixed>> $entries */
    private function stream_excel(iterable $entries, string $name): never {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $name . '_' . date('Y-m-d') . '.xls"');

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?mso-application progid="Excel.Sheet"?>' . "\n";
        // Both names of the one namespace: the attributes below are written with the ss: prefix.
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
        echo '<Worksheet ss:Name="Form Entries"><Table>';

        echo '<Row>';
        foreach (self::EXPORT_COLUMNS as $header) {
            echo '<Cell><Data ss:Type="String">' . esc_xml($header) . '</Data></Cell>';
        }
        echo '</Row>';

        foreach ($entries as $entry) {
            foreach ($entry['fields'] as $k => $v) {
                echo '<Row>';
                echo '<Cell><Data ss:Type="Number">' . (int) $entry['id'] . '</Data></Cell>';
                echo '<Cell><Data ss:Type="Number">' . (int) $entry['form_id'] . '</Data></Cell>';
                foreach ([$entry['date'], $entry['ip'], $k, is_array($v) ? implode(', ', $v) : $v] as $text) {
                    echo '<Cell><Data ss:Type="String">' . self::xml_text((string) $text) . '</Data></Cell>';
                }
                echo '</Row>';
            }
        }

        echo '</Table></Worksheet></Workbook>';
        exit;
    }

    /** One control character a visitor pasted makes the whole file unreadable: XML does not allow them, even escaped. */
    private static function xml_text(string $text): string {
        return esc_xml((string) preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', wp_check_invalid_utf8($text, true)));
    }

    /** @param int[] $ids @return \Generator<array<string,mixed>> */
    private function selected_entries(array $ids): \Generator {
        foreach ($ids as $id) {
            $entry = $this->get_entry_data($id);
            if ($entry !== null) {
                yield $entry;
            }
        }
    }

    /**
     * Neutralise CSV formula injection. Excel / LibreOffice / Numbers treat a cell that starts
     * with =, +, -, @, tab, or carriage return as a formula — a malicious form submission can
     * therefore execute when an admin opens the exported file. Prefixing with an apostrophe
     * forces text mode. See OWASP "Formula Injection" / CWE-1236.
     */
    private function csv_safe(mixed $value): string {
        // A «<» is stored as &lt; (sanitize_text_field); the screens and the mail show it right, a CSV cell would not.
        $s = wp_specialchars_decode(is_scalar($value) ? (string) $value : '', ENT_QUOTES);
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    private function csv_safe_row(array $row): array {
        return array_map([$this, 'csv_safe'], $row);
    }

    /**
     * Stream export rows in pages.
     *
     * This was `posts_per_page => -1` building one array of every entry with
     * full post objects and meta attached — fine at 200 entries, a fatal
     * "allowed memory size exhausted" somewhere past ~20k. A generator lets the
     * three export handlers keep their `foreach` untouched while only one page
     * is ever resident.
     *
     * @param int   $form Restrict to one form, or 0 for all.
     * @param int[] $ids  Restrict to specific entries (bulk export).
     * @return \Generator<array<string,mixed>>
     */
    private function get_entries_for_export(int $form = 0, array $ids = []): \Generator {
        $paged = 1;
        $per   = 200;

        do {
            $args = [
                'post_type'              => 'coco_form_entry',
                'post_status'            => ['private', 'publish'],
                'posts_per_page'         => $per,
                'paged'                  => $paged,
                'orderby'                => 'ID',
                'order'                  => 'ASC',
                'no_found_rows'          => true,
                'update_post_term_cache' => false,
                'ignore_sticky_posts'    => true,
            ];

            if ($ids !== []) {
                $args['post__in']       = $ids;
                $args['posts_per_page'] = count($ids);
            } elseif ($form > 0) {
                $args['meta_query'] = [[
                    'key'     => '_cfl_form_id',
                    'value'   => $form,
                    'compare' => '=',
                ]];
            }

            $q = new \WP_Query($args);

            foreach ($q->posts as $post) {
                $entry = $this->get_entry_data((int) $post->ID);
                if ($entry !== null) {
                    yield $entry;
                }
            }

            // Meta for a whole page piles up in the object cache; drop it before
            // pulling the next one.
            foreach ($q->posts as $post) {
                wp_cache_delete((int) $post->ID, 'post_meta');
            }

            $fetched = count($q->posts);
            $paged++;
        } while ($ids === [] && $fetched === $per);
    }

    private function get_entry_data(int $id): ?array {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'coco_form_entry') {
            return null;
        }

        return [
            'id' => $id,
            'form_id' => (int) get_post_meta($id, '_cfl_form_id', true),
            'date' => get_the_date('Y-m-d H:i', $id),
            'ip' => (string) get_post_meta($id, '_cfl_sender_ip', true),
            'fields' => (array) get_post_meta($id, '_cfl_fields', true),
        ];
    }
}