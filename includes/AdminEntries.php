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

        $paged = max(1, (int)($_GET['paged'] ?? 1));
        $per   = max(10, min(100, (int)($_GET['per'] ?? 20)));
        $form  = (int)($_GET['form'] ?? 0);

        $args = [
            'post_type' => 'coco_form_entry',
            'post_status' => ['private', 'trash'],
            'posts_per_page' => $per,
            'paged' => $paged
        ];
        
        if ($form > 0) {
            $args['meta_query'] = [[
                'key' => '_cfl_form_id',
                'value' => $form,
                'compare' => '='
            ]];
        }
        
        $q = new \WP_Query($args);

        echo '<div class="wrap"><h1>Entries</h1>';
        
        // Filter and export forms
        echo '<form method="get" style="margin:12px 0;">';
        echo '<input type="hidden" name="page" value="coco-form-lite-entries" />';
        echo '<label>Form ID: <input type="number" name="form" value="' . esc_attr((string)$form) . '" style="width:120px;"></label> ';
        echo '<label>Per page: <input type="number" name="per" value="' . esc_attr((string)$per) . '" style="width:80px;"></label> ';
        echo '<button class="button">Apply</button> ';
        
        // Export buttons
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
        echo '</form>';

        if ($q->have_posts()) {
            $bulk_action_url = admin_url('admin-post.php');
            echo '<form method="post" action="' . esc_url($bulk_action_url) . '" id="cfl-bulk-form">';
            echo '<input type="hidden" name="action" value="cfl_bulk_action" />';
            echo '<input type="hidden" name="form" value="' . esc_attr((string)$form) . '" />';
            echo '<input type="hidden" name="paged" value="' . esc_attr((string)$paged) . '" />';
            echo '<input type="hidden" name="per" value="' . esc_attr((string)$per) . '" />';
            wp_nonce_field('cfl_bulk_action', 'cfl_bulk_nonce');

            // Bulk actions
            echo '<div class="tablenav top" style="margin-bottom:12px;">';
            echo '<div class="alignleft actions bulkactions">';
            echo '<select name="bulk_action" id="cfl-bulk-action-select">';
            echo '<option value="">Bulk Actions</option>';
            echo '<option value="export_csv">Export Selected (CSV)</option>';
            echo '<option value="export_excel">Export Selected (Excel)</option>';
            echo '<option value="export_pdf">Export Selected (Print/PDF)</option>';
            echo '<option value="trash">Move to Trash</option>';
            echo '<option value="delete">Delete Permanently</option>';
            echo '</select> ';
            echo '<button type="submit" class="button action" id="cfl-bulk-apply">Apply</button>';
            echo '</div></div>';

            // Entries table
            echo '<table class="widefat striped">';
            echo '<thead><tr>';
            echo '<th style="width:40px;"><input type="checkbox" id="cfl-select-all" /></th>';
            echo '<th>ID</th><th>Form</th><th>Date</th><th>IP</th><th>Status</th><th>Fields (preview)</th><th>Actions</th>';
            echo '</tr></thead><tbody>';

            while ($q->have_posts()) {
                $q->the_post();
                $id = get_the_ID();
                $form_id = (int) get_post_meta($id, '_cfl_form_id', true);
                $ip = (string) get_post_meta($id, '_cfl_sender_ip', true);
                $fields = (array) get_post_meta($id, '_cfl_fields', true);
                $status = get_post_status($id);
                
                $preview = [];
                foreach ($fields as $k => $v) {
                    $preview[] = esc_html($k) . ': ' . esc_html(
                        is_array($v) ? implode(', ', $v) : (string)$v
                    );
                    if (count($preview) >= 3) break;
                }

                $view_url = add_query_arg([
                    'page' => 'coco-form-lite-entries',
                    'view' => $id
                ], admin_url('admin.php'));

                echo '<tr>';
                echo '<td><input type="checkbox" name="entry_ids[]" value="' . esc_attr((string)$id) . '" class="cfl-entry-checkbox" /></td>';
                echo '<td><a href="' . esc_url($view_url) . '"><strong>' . esc_html((string)$id) . '</strong></a></td>';
                echo '<td>' . esc_html((string)$form_id) . '</td>';
                echo '<td>' . esc_html(get_the_date('Y-m-d H:i')) . '</td>';
                echo '<td>' . esc_html($ip) . '</td>';
                echo '<td>' . esc_html($status === 'trash' ? 'Trash' : 'Active') . '</td>';
                echo '<td>' . esc_html(implode(' | ', $preview)) . '</td>';
                echo '<td><a href="' . esc_url($view_url) . '" class="button button-small">View Details</a></td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '</form>';

            // Pagination
            $total = (int) $q->found_posts;
            $pages = max(1, (int) ceil($total / $per));
            
            if ($pages > 1) {
                echo '<div class="tablenav"><div class="tablenav-pages">';
                for ($i = 1; $i <= $pages; $i++) {
                    $url = add_query_arg([
                        'page' => 'coco-form-lite-entries',
                        'form' => $form,
                        'per' => $per,
                        'paged' => $i
                    ], admin_url('admin.php'));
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
            echo '<p>No entries found.</p>';
        }

        echo '</div>';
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
        $sent = (bool) get_post_meta($entry_id, '_cfl_sent', true);
        $uploaded_files = get_post_meta($entry_id, '_cfl_uploaded_files', true);
        $uploaded_files = is_array($uploaded_files) ? $uploaded_files : [];
        $to_meta = get_post_meta($entry_id, '_cfl_email_to_used', true);
        $to = is_array($to_meta) ? $to_meta : ($to_meta ? [$to_meta] : []);
        $reply_to = (string) get_post_meta($entry_id, '_cfl_reply_to_used', true);

        echo '<div class="wrap">';
        echo '<h1>Entry Details #' . esc_html((string)$entry_id) . '</h1>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=coco-form-lite-entries')) . '">&larr; Back to Entries</a></p>';

        // Summary card
        echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;">';
        echo '<h2 style="margin-top:0;">Summary</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th>Entry ID:</th><td><strong>' . esc_html((string)$entry_id) . '</strong></td></tr>';
        echo '<tr><th>Form ID:</th><td>' . esc_html((string)$form_id) . ' <a href="' . esc_url(get_edit_post_link($form_id)) . '">Edit Form</a></td></tr>';
        echo '<tr><th>Submitted:</th><td>' . esc_html(get_the_date('F j, Y g:i A', $entry_id)) . '</td></tr>';
        echo '<tr><th>IP Address:</th><td>' . esc_html($ip) . '</td></tr>';
        echo '<tr><th>Email Sent:</th><td>' . ($sent ? '✅ Yes' : '❌ No') . '</td></tr>';
        if ($to) {
            echo '<tr><th>Sent To:</th><td>' . esc_html(implode(', ', $to)) . '</td></tr>';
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

        // Uploaded files card (if any)
        if (!empty($uploaded_files)) {
            echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:20px;margin-bottom:20px;">';
            echo '<h2 style="margin-top:0;">📎 Uploaded Files</h2>';
            echo '<table class="widefat striped"><thead><tr><th>Filename</th><th>Size</th><th>Actions</th></tr></thead><tbody>';
            foreach ($uploaded_files as $file) {
                echo '<tr>';
                echo '<td><strong>' . esc_html($file['name']) . '</strong></td>';
                echo '<td>' . size_format($file['size']) . '</td>';
                echo '<td><a href="' . esc_url($file['url']) . '" class="button button-small" target="_blank">Download</a></td>';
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

        $bulk_action = sanitize_text_field($_POST['bulk_action'] ?? '');
        $entry_ids = array_map('intval', $_POST['entry_ids'] ?? []);
        $form = (int)($_POST['form'] ?? 0);
        $paged = (int)($_POST['paged'] ?? 1);
        $per = (int)($_POST['per'] ?? 20);

        if (empty($entry_ids) || empty($bulk_action)) {
            wp_die('Invalid bulk action request');
        }

        match ($bulk_action) {
            'export_csv' => $this->bulk_export_csv($entry_ids),
            'export_excel' => $this->bulk_export_excel($entry_ids),
            'export_pdf' => $this->bulk_export_pdf($entry_ids),
            'trash' => $this->bulk_trash($entry_ids, $form, $paged, $per),
            'delete' => $this->bulk_delete($entry_ids, $form, $paged, $per),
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

        $entries = $this->get_entries_for_export($form);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="coco_form_entries_' . date('Y-m-d') . '.csv"');
        
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Entry ID', 'Form ID', 'Date', 'IP', 'Field', 'Value']);
        
        foreach ($entries as $entry) {
            foreach ($entry['fields'] as $k => $v) {
                fputcsv($out, [
                    $entry['id'],
                    $entry['form_id'],
                    $entry['date'],
                    $entry['ip'],
                    $k,
                    is_array($v) ? implode(', ', $v) : $v
                ]);
            }
        }
        
        fclose($out);
        exit;
    }

    public function export_excel(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        
        $form = (int)($_GET['form'] ?? 0);
        check_admin_referer('cfl_export_excel_' . $form);

        $entries = $this->get_entries_for_export($form);

        // Excel XML format (opens in Excel/LibreOffice)
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="coco_form_entries_' . date('Y-m-d') . '.xls"');
        
        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet">';
        echo '<Worksheet ss:Name="Form Entries"><Table>';
        
        // Header row
        echo '<Row>';
        foreach (['Entry ID', 'Form ID', 'Date', 'IP', 'Field', 'Value'] as $header) {
            echo '<Cell><Data ss:Type="String">' . esc_html($header) . '</Data></Cell>';
        }
        echo '</Row>';
        
        // Data rows
        foreach ($entries as $entry) {
            foreach ($entry['fields'] as $k => $v) {
                $value = is_array($v) ? implode(', ', $v) : $v;
                echo '<Row>';
                echo '<Cell><Data ss:Type="Number">' . $entry['id'] . '</Data></Cell>';
                echo '<Cell><Data ss:Type="Number">' . $entry['form_id'] . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($entry['date']) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($entry['ip']) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($k) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($value) . '</Data></Cell>';
                echo '</Row>';
            }
        }
        
        echo '</Table></Worksheet></Workbook>';
        exit;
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

    private function bulk_export_csv(array $entry_ids): void {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="coco_form_entries_selected_' . date('Y-m-d') . '.csv"');
        
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Entry ID', 'Form ID', 'Date', 'IP', 'Field', 'Value']);

        foreach ($entry_ids as $id) {
            $entry = $this->get_entry_data($id);
            if (!$entry) continue;

            foreach ($entry['fields'] as $k => $v) {
                fputcsv($out, [
                    $entry['id'],
                    $entry['form_id'],
                    $entry['date'],
                    $entry['ip'],
                    $k,
                    is_array($v) ? implode(', ', $v) : $v
                ]);
            }
        }

        fclose($out);
        exit;
    }

    private function bulk_export_excel(array $entry_ids): void {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="coco_form_entries_selected_' . date('Y-m-d') . '.xls"');
        
        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet">';
        echo '<Worksheet ss:Name="Form Entries"><Table>';
        
        echo '<Row>';
        foreach (['Entry ID', 'Form ID', 'Date', 'IP', 'Field', 'Value'] as $header) {
            echo '<Cell><Data ss:Type="String">' . esc_html($header) . '</Data></Cell>';
        }
        echo '</Row>';
        
        foreach ($entry_ids as $id) {
            $entry = $this->get_entry_data($id);
            if (!$entry) continue;

            foreach ($entry['fields'] as $k => $v) {
                $value = is_array($v) ? implode(', ', $v) : $v;
                echo '<Row>';
                echo '<Cell><Data ss:Type="Number">' . $entry['id'] . '</Data></Cell>';
                echo '<Cell><Data ss:Type="Number">' . $entry['form_id'] . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($entry['date']) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($entry['ip']) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($k) . '</Data></Cell>';
                echo '<Cell><Data ss:Type="String">' . esc_html($value) . '</Data></Cell>';
                echo '</Row>';
            }
        }
        
        echo '</Table></Worksheet></Workbook>';
        exit;
    }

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

    private function bulk_trash(array $entry_ids, int $form, int $paged, int $per): void {
        $count = 0;
        foreach ($entry_ids as $id) {
            $post = get_post($id);
            if ($post && $post->post_type === 'coco_form_entry') {
                wp_trash_post($id);
                $count++;
            }
        }

        $redirect = add_query_arg([
            'page' => 'coco-form-lite-entries',
            'form' => $form,
            'paged' => $paged,
            'per' => $per,
            'trashed' => $count
        ], admin_url('admin.php'));

        wp_safe_redirect($redirect);
        exit;
    }

    private function bulk_delete(array $entry_ids, int $form, int $paged, int $per): void {
        $count = 0;
        foreach ($entry_ids as $id) {
            $post = get_post($id);
            if ($post && $post->post_type === 'coco_form_entry') {
                wp_delete_post($id, true);
                $count++;
            }
        }

        $redirect = add_query_arg([
            'page' => 'coco-form-lite-entries',
            'form' => $form,
            'paged' => $paged,
            'per' => $per,
            'deleted' => $count
        ], admin_url('admin.php'));

        wp_safe_redirect($redirect);
        exit;
    }

    /* =======================
     *   HELPER FUNCTIONS
     * ======================= */

    private function get_entries_for_export(int $form = 0): array {
        $args = [
            'post_type' => 'coco_form_entry',
            'post_status' => 'private',
            'posts_per_page' => -1
        ];
        
        if ($form > 0) {
            $args['meta_query'] = [[
                'key' => '_cfl_form_id',
                'value' => $form,
                'compare' => '='
            ]];
        }
        
        $q = new \WP_Query($args);
        $entries = [];

        while ($q->have_posts()) {
            $q->the_post();
            $entries[] = $this->get_entry_data(get_the_ID());
        }

        wp_reset_postdata();
        return array_filter($entries);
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