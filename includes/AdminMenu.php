<?php
// includes/AdminMenu.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class AdminMenu {
    public function hooks(): void {
        add_action('admin_menu', [$this, 'register_menu_pages']);
        // The "Add New" submenu creates a draft and redirects. Must happen at admin_init
        // (before the admin <head> renders), not inside the page callback — otherwise
        // wp_safe_redirect fails with "headers already sent".
        add_action('admin_init', [$this, 'maybe_create_new_form']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_cfl_duplicate_form', [$this, 'handle_duplicate_form']);
        add_action('admin_post_cfl_toggle_form_status', [$this, 'handle_toggle_status']);
        add_action('admin_post_cfl_delete_form', [$this, 'handle_delete_form']);
        add_action('admin_post_cfl_export_form_json', [$this, 'handle_export_form_json']); // NEW
        add_action('admin_post_cfl_import_form_json', [$this, 'handle_import_form_json']); // NEW
    }

    /**
     * Triggered at admin_init: if the admin hit the "Add New" submenu, create a draft form
     * and redirect to the standard post editor. Done here because page callbacks fire after
     * the admin head/headers have been sent — redirecting from there breaks with the
     * "Cannot modify header information" warning.
     */
    public function maybe_create_new_form(): void {
        if (!is_admin()) return;
        $page = isset($_GET['page']) ? sanitize_key((string) wp_unslash($_GET['page'])) : '';
        if ($page !== 'coco-form-lite-new') return;
        if (!current_user_can('manage_options')) return;

        $id = wp_insert_post([
            'post_type'   => 'coco_form',
            'post_status' => 'draft',
            'post_title'  => __('New form', 'coco-form-lite'),
        ], true);

        if (is_wp_error($id)) {
            // Fall through to the page callback so the user sees an error instead of a blank page.
            return;
        }

        wp_safe_redirect(get_edit_post_link((int) $id, ''));
        exit;
    }

    public function register_menu_pages(): void {
        add_menu_page(
            'Coco Form Lite',
            'Coco Form Lite',
            'manage_options',
            'coco-form-lite',
            [$this, 'render_forms_list'],
            'dashicons-feedback',
            58
        );
        
        add_submenu_page(
            'coco-form-lite',
            'Add New Form',
            'Add New',
            'manage_options',
            'coco-form-lite-new',
            [$this, 'render_form_editor']
        );
        
        add_submenu_page(
            'coco-form-lite',
            'Entries',
            'Entries',
            'manage_options',
            'coco-form-lite-entries',
            [new AdminEntries(), 'render_entries_page']
        );
        
        add_submenu_page(
            'coco-form-lite',
            'Settings',
            'Settings',
            'manage_options',
            'coco-form-lite-settings',
            [new SettingsPage(), 'render']
        );

        // NEW: Import/Export submenu
        add_submenu_page(
            'coco-form-lite',
            'Import/Export',
            'Import/Export',
            'manage_options',
            'coco-form-lite-import-export',
            [$this, 'render_import_export']
        );
    }

    public function enqueue_admin_assets(string $hook): void {
        if (!str_contains($hook, 'coco-form-lite') && $hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        wp_add_inline_style('wp-admin', $this->get_admin_styles());
        wp_add_inline_script('jquery', $this->get_admin_scripts(), 'after');
    }

    private function get_admin_styles(): string {
        return <<<'CSS'
.cfl-forms-table { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; margin-top: 20px; }
.cfl-forms-table table { margin: 0; border: none; }
.cfl-forms-table th { font-weight: 600; background: #f6f7f7; }
.cfl-status-badge { display: inline-block; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 500; }
.cfl-status-active { background: #d4edda; color: #155724; }
.cfl-status-inactive { background: #f8d7da; color: #721c24; }
.cfl-actions { display: flex; gap: 8px; align-items: center; }
.cfl-action-btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid #c3c4c7; border-radius: 4px; background: #fff; color: #2271b1; text-decoration: none; font-size: 13px; transition: all 0.2s; }
.cfl-action-btn:hover { background: #2271b1; color: #fff; border-color: #2271b1; }
.cfl-action-btn.danger { color: #b32d2e; }
.cfl-action-btn.danger:hover { background: #b32d2e; border-color: #b32d2e; color: #fff; }
.cfl-shortcode-box { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; background: #f0f0f1; border-radius: 4px; font-family: monospace; font-size: 13px; }
.cfl-copy-btn { padding: 4px 8px; background: #2271b1; color: #fff; border: none; border-radius: 3px; cursor: pointer; font-size: 11px; }
.cfl-copy-btn:hover { background: #135e96; }
.cfl-empty-state { text-align: center; padding: 60px 20px; background: #fff; border: 2px dashed #c3c4c7; border-radius: 8px; margin-top: 20px; }
.cfl-empty-state-icon { font-size: 48px; color: #c3c4c7; margin-bottom: 16px; }
.cfl-settings-card { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 20px; margin-bottom: 20px; }
.cfl-settings-card h2 { margin-top: 0; padding-bottom: 12px; border-bottom: 1px solid #c3c4c7; }
.cfl-import-area { border: 2px dashed #c3c4c7; border-radius: 8px; padding: 40px; text-align: center; background: #fafafa; transition: all 0.3s; }
.cfl-import-area:hover { border-color: #2271b1; background: #f0f6fc; }
CSS;
    }

    private function get_admin_scripts(): string {
        return <<<'JS'
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('cfl-copy-btn')) {
        const code = e.target.dataset.code;
        navigator.clipboard.writeText(code).then(() => {
            const original = e.target.textContent;
            e.target.textContent = 'Copied!';
            setTimeout(() => { e.target.textContent = original; }, 2000);
        });
    }
});

document.addEventListener('click', function(e) {
    if (e.target.classList.contains('cfl-delete-btn')) {
        if (!confirm('Are you sure you want to delete this form? This action cannot be undone.')) {
            e.preventDefault();
        }
    }
});

JS;
    }

    public function render_forms_list(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">Coco Form Lite</h1> ';
        echo '<a href="' . esc_url(admin_url('admin.php?page=coco-form-lite-new')) . '" class="page-title-action">Add New</a>';
        echo '<hr class="wp-header-end" />';

        $query = new \WP_Query([
            'post_type' => 'coco_form',
            'post_status' => 'any',
            'posts_per_page' => 50,
            'orderby' => 'modified',
            'order' => 'DESC'
        ]);

        if ($query->have_posts()) {
            echo '<div class="cfl-forms-table">';
            echo '<table class="widefat">';
            echo '<thead><tr>';
            echo '<th style="width: 25%;">Form Name</th>';
            echo '<th style="width: 20%;">Shortcode</th>';
            echo '<th style="width: 10%;">Status</th>';
            echo '<th style="width: 15%;">Email To</th>';
            echo '<th style="width: 15%;">Last Modified</th>';
            echo '<th style="width: 15%;">Actions</th>';
            echo '</tr></thead><tbody>';

            while ($query->have_posts()) {
                $query->the_post();
                $id = (int) get_the_ID();
                $is_active = get_post_meta($id, '_cfl_is_active', true) === '1';
                $email_to = esc_html((string) get_post_meta($id, '_cfl_email_to', true) ?: get_option('admin_email'));
                $shortcode = '[coco_form id="' . $id . '"]';
                
                $edit_url = get_edit_post_link($id);
                $duplicate_url = wp_nonce_url(
                    admin_url('admin-post.php?action=cfl_duplicate_form&form_id=' . $id),
                    'cfl_duplicate_' . $id
                );
                $toggle_url = wp_nonce_url(
                    admin_url('admin-post.php?action=cfl_toggle_form_status&form_id=' . $id),
                    'cfl_toggle_' . $id
                );
                $delete_url = wp_nonce_url(
                    admin_url('admin-post.php?action=cfl_delete_form&form_id=' . $id),
                    'cfl_delete_' . $id
                );
                $export_url = wp_nonce_url(
                    admin_url('admin-post.php?action=cfl_export_form_json&form_id=' . $id),
                    'cfl_export_json_' . $id
                );

                echo '<tr>';
                echo '<td><strong><a href="' . esc_url($edit_url) . '">' . esc_html(get_the_title()) . '</a></strong></td>';
                echo '<td>';
                echo '<div class="cfl-shortcode-box">';
                echo '<code>' . esc_html($shortcode) . '</code>';
                echo '<button type="button" class="cfl-copy-btn" data-code="' . esc_attr($shortcode) . '">Copy</button>';
                echo '</div>';
                echo '</td>';
                echo '<td><span class="cfl-status-badge cfl-status-' . ($is_active ? 'active' : 'inactive') . '">';
                echo $is_active ? 'Active' : 'Inactive';
                echo '</span></td>';
                echo '<td>' . $email_to . '</td>';
                echo '<td>' . esc_html(get_the_modified_date('M j, Y g:i A')) . '</td>';
                echo '<td>';
                echo '<div class="cfl-actions">';
                echo '<a href="' . esc_url($edit_url) . '" class="cfl-action-btn" title="Edit">';
                echo '<span class="dashicons dashicons-edit"></span>';
                echo '</a>';
                echo '<a href="' . esc_url($toggle_url) . '" class="cfl-action-btn" title="' . ($is_active ? 'Deactivate' : 'Activate') . '">';
                echo '<span class="dashicons dashicons-' . ($is_active ? 'hidden' : 'visibility') . '"></span>';
                echo '</a>';
                echo '<a href="' . esc_url($duplicate_url) . '" class="cfl-action-btn" title="Duplicate">';
                echo '<span class="dashicons dashicons-admin-page"></span>';
                echo '</a>';
                echo '<a href="' . esc_url($export_url) . '" class="cfl-action-btn" title="Export JSON">';
                echo '<span class="dashicons dashicons-download"></span>';
                echo '</a>';
                echo '<a href="' . esc_url($delete_url) . '" class="cfl-action-btn danger cfl-delete-btn" title="Delete">';
                echo '<span class="dashicons dashicons-trash"></span>';
                echo '</a>';
                echo '</div>';
                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody></table></div>';
            wp_reset_postdata();
        } else {
            echo '<div class="cfl-empty-state">';
            echo '<div class="cfl-empty-state-icon">📝</div>';
            echo '<h2>No forms yet</h2>';
            echo '<p>Create your first form to start collecting submissions.</p>';
            echo '<a class="button button-primary button-large" href="' . esc_url(admin_url('admin.php?page=coco-form-lite-new')) . '">Create Your First Form</a>';
            echo '</div>';
        }

        echo '</div>';
    }

    public function render_form_editor(): void {
        // The create-and-redirect path runs at admin_init (see maybe_create_new_form). If
        // execution reaches this callback the insert failed — show the user an error.
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>Error</h1>';
        echo '<div class="notice notice-error"><p>Could not create a new form. Please try again, or check the PHP error log.</p></div>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=coco-form-lite')) . '" class="button">&larr; Back to forms</a></p>';
        echo '</div>';
    }

    /* ============================
     *   NEW: IMPORT/EXPORT PAGE
     * ============================ */

    public function render_import_export(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>Import/Export Forms</h1>';

        // Export Section
        echo '<div class="cfl-settings-card">';
        echo '<h2>📤 Export Forms</h2>';
        echo '<p>Export individual forms as JSON files to backup or transfer between sites.</p>';
        
        $forms = get_posts([
            'post_type' => 'coco_form',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC'
        ]);

        if ($forms) {
            echo '<table class="widefat"><thead><tr><th>Form Name</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            foreach ($forms as $form) {
                $is_active = get_post_meta($form->ID, '_cfl_is_active', true) === '1';
                $export_url = wp_nonce_url(
                    admin_url('admin-post.php?action=cfl_export_form_json&form_id=' . $form->ID),
                    'cfl_export_json_' . $form->ID
                );
                
                echo '<tr>';
                echo '<td><strong>' . esc_html($form->post_title) . '</strong></td>';
                echo '<td><span class="cfl-status-badge cfl-status-' . ($is_active ? 'active' : 'inactive') . '">';
                echo $is_active ? 'Active' : 'Inactive';
                echo '</span></td>';
                echo '<td><a href="' . esc_url($export_url) . '" class="button">📥 Download JSON</a></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p>No forms available to export.</p>';
        }
        echo '</div>';

        // Import Section
        echo '<div class="cfl-settings-card">';
        echo '<h2>📥 Import Form</h2>';
        echo '<p>Upload a JSON file exported from another Coco Form Lite installation.</p>';
        
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action" value="cfl_import_form_json" />';
        wp_nonce_field('cfl_import_json', 'cfl_import_nonce');
        
        echo '<div class="cfl-import-area">';
        echo '<p style="font-size:48px;margin:0;">📄</p>';
        echo '<h3 style="margin:12px 0;">Choose a JSON file</h3>';
        echo '<input type="file" name="import_file" accept=".json,application/json" required style="margin:16px 0;" />';
        echo '<p class="description">Only JSON files exported from Coco Form Lite are supported.</p>';
        echo '</div>';
        
        echo '<p class="submit"><button type="submit" class="button button-primary button-large">📤 Import Form</button></p>';
        echo '</form>';
        echo '</div>';

        echo '</div>';
    }

    /* ============================
     *   ACTION HANDLERS
     * ============================ */

    public function handle_duplicate_form(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        $form_id = (int) ($_GET['form_id'] ?? 0);
        
        if (!$form_id || !check_admin_referer('cfl_duplicate_' . $form_id)) {
            wp_die('Invalid request', 400);
        }

        $original = get_post($form_id);
        
        if (!$original || $original->post_type !== 'coco_form') {
            wp_die('Form not found', 404);
        }

        $new_id = wp_insert_post([
            'post_type' => 'coco_form',
            'post_status' => 'draft',
            'post_title' => $original->post_title . ' (Copy)',
            'post_content' => $original->post_content,
        ]);

        if (is_wp_error($new_id)) {
            wp_die('Failed to duplicate form', 500);
        }

        $meta_keys = [
            '_cfl_email_to', '_cfl_email_subject', '_cfl_email_from',
            '_cfl_email_cc', '_cfl_email_bcc', 
            '_cfl_upper_title', '_cfl_upper_title_icon', // NEW
            '_cfl_html_title', '_cfl_html_subtitle', '_cfl_wrapper_class', 
            '_cfl_additional_headers', '_cfl_redirect_to', '_cfl_form_html', 
            '_cfl_success_message', '_cfl_button_label', '_cfl_reply_to', 
            '_cfl_reply_to_field', '_cfl_attach_uploads', '_cfl_display', '_cfl_open_label', Look::META, AiCheck::META_OFF, ...array_values(Mails::META),
        ];

        foreach ($meta_keys as $key) {
            $value = get_post_meta($form_id, $key, true);
            if ($value !== '' && $value !== null) {
                update_post_meta($new_id, $key, wp_slash($value)); // else pattern="\d{4}" loses its backslash
            }
        }

        update_post_meta($new_id, '_cfl_is_active', '0');

        wp_safe_redirect(add_query_arg([
            'post' => $new_id,
            'action' => 'edit',
            'duplicated' => '1'
        ], admin_url('post.php')));
        exit;
    }

    public function handle_toggle_status(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        $form_id = (int) ($_GET['form_id'] ?? 0);
        
        if (!$form_id || !check_admin_referer('cfl_toggle_' . $form_id)) {
            wp_die('Invalid request', 400);
        }

        $current_status = get_post_meta($form_id, '_cfl_is_active', true);
        $new_status = $current_status === '1' ? '0' : '1';
        
        update_post_meta($form_id, '_cfl_is_active', $new_status);

        wp_safe_redirect(add_query_arg([
            'page' => 'coco-form-lite',
            'toggled' => '1',
            'status' => $new_status
        ], admin_url('admin.php')));
        exit;
    }

    public function handle_delete_form(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        $form_id = (int) ($_GET['form_id'] ?? 0);
        
        if (!$form_id || !check_admin_referer('cfl_delete_' . $form_id)) {
            wp_die('Invalid request', 400);
        }

        $result = wp_delete_post($form_id, true);

        if (!$result) {
            wp_die('Failed to delete form', 500);
        }

        wp_safe_redirect(add_query_arg([
            'page' => 'coco-form-lite',
            'deleted' => '1'
        ], admin_url('admin.php')));
        exit;
    }

    /* ============================
     *   NEW: JSON IMPORT/EXPORT
     * ============================ */

    public function handle_export_form_json(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        $form_id = (int) ($_GET['form_id'] ?? 0);
        
        if (!$form_id || !check_admin_referer('cfl_export_json_' . $form_id)) {
            wp_die('Invalid request', 400);
        }

        $post = get_post($form_id);
        
        if (!$post || $post->post_type !== 'coco_form') {
            wp_die('Form not found', 404);
        }

        // Export all form metadata
        $export = [
            'version' => \CocoFormLite\VERSION,
            'export_date' => current_time('c'),
            'form' => [
                'title' => $post->post_title,
                'content' => $post->post_content,
                'meta' => []
            ]
        ];

        $meta_keys = [
            '_cfl_email_to', '_cfl_email_subject', '_cfl_email_from',
            '_cfl_email_cc', '_cfl_email_bcc',
            '_cfl_upper_title', '_cfl_upper_title_icon', '_cfl_html_title',
            '_cfl_html_subtitle', '_cfl_wrapper_class', '_cfl_additional_headers',
            '_cfl_redirect_to', '_cfl_form_html', '_cfl_success_message',
            '_cfl_button_label', '_cfl_is_active', '_cfl_reply_to',
            '_cfl_reply_to_field', '_cfl_attach_uploads', '_cfl_display', '_cfl_open_label', Look::META, AiCheck::META_OFF, ...array_values(Mails::META),
        ];

        foreach ($meta_keys as $key) {
            $value = get_post_meta($form_id, $key, true);
            if ($value !== '' && $value !== null) {
                $export['form']['meta'][$key] = $value;
            }
        }

        $filename = sanitize_file_name($post->post_title) . '-' . date('Y-m-d') . '.json';

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        echo wp_json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function handle_import_form_json(): void {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        if (!isset($_POST['cfl_import_nonce']) || !wp_verify_nonce((string) wp_unslash($_POST['cfl_import_nonce']), 'cfl_import_json')) {
            wp_die('Invalid nonce', 403);
        }

        if (empty($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            wp_die('No file uploaded or upload error', 400);
        }

        // Reject anything that isn't a JSON file by extension + size cap.
        $upload_name = (string) ($_FILES['import_file']['name'] ?? '');
        $upload_ext  = strtolower(pathinfo($upload_name, PATHINFO_EXTENSION));
        if ($upload_ext !== 'json') {
            wp_die('Only .json files are accepted.', 400);
        }
        if ((int) ($_FILES['import_file']['size'] ?? 0) > 1024 * 1024) {
            wp_die('Import file exceeds 1 MB.', 400);
        }

        $file_content = file_get_contents($_FILES['import_file']['tmp_name']);

        if ($file_content === false) {
            wp_die('Failed to read uploaded file', 500);
        }

        $data = json_decode($file_content, true);

        if (!is_array($data) || !isset($data['form']) || !is_array($data['form'])) {
            wp_die('Invalid JSON format. Please upload a valid Coco Form Lite export file.', 400);
        }

        // Create new form
        $new_id = wp_insert_post([
            'post_type' => 'coco_form',
            'post_status' => 'draft',
            'post_title' => sanitize_text_field((string) ($data['form']['title'] ?? 'Imported Form')) . ' (Imported)',
            'post_content' => wp_kses_post((string) ($data['form']['content'] ?? '')),
        ], true);

        if (is_wp_error($new_id)) {
            wp_die('Failed to create form: ' . esc_html($new_id->get_error_message()), 500);
        }

        // Allow-list of meta keys that can be imported — never trust arbitrary keys from a
        // JSON file. An attacker with manage_options could already write to any meta key
        // via the DB, but we still scope the importer to its own surface.
        $allowed_meta_keys = [
            '_cfl_email_to', '_cfl_email_subject', '_cfl_email_from',
            '_cfl_email_cc', '_cfl_email_bcc',
            '_cfl_upper_title', '_cfl_upper_title_icon',
            '_cfl_html_title', '_cfl_html_subtitle', '_cfl_wrapper_class',
            '_cfl_additional_headers', '_cfl_redirect_to', '_cfl_form_html',
            '_cfl_success_message', '_cfl_button_label',
            '_cfl_reply_to', '_cfl_reply_to_field', '_cfl_attach_uploads', '_cfl_display', '_cfl_open_label', Look::META, AiCheck::META_OFF, ...array_values(Mails::META),
        ];

        // Import metadata
        if (!empty($data['form']['meta']) && is_array($data['form']['meta'])) {
            foreach ($data['form']['meta'] as $key => $value) {
                if (!is_string($key) || !in_array($key, $allowed_meta_keys, true)) {
                    continue;
                }
                // Refuse anything that isn't a scalar or a simple array of scalars; this blocks
                // serialized PHP objects (PHP object injection) hidden in the JSON.
                if ($key === Look::META) {
                    $value = is_array($value) ? array_intersect_key(Look::clean($value), $value) : [];
                } elseif (is_array($value)) {
                    $value = array_values(array_filter($value, 'is_scalar'));
                } elseif (!is_scalar($value)) {
                    continue;
                }
                if ($key === '_cfl_form_html' && is_string($value)) {
                    // Force the same allow-list used at save_form_meta time.
                    $value = wp_kses($value, self::allowed_form_html());
                }
                if (in_array($key, Mails::META, true)) {
                    $value = Mails::clean($key, $value);
                }
                // JSON values arrive unslashed; update_metadata() will strip a
                // slash level regardless, so add one back first.
                update_post_meta($new_id, $key, wp_slash($value));
            }
        }

        // Set as inactive by default
        update_post_meta($new_id, '_cfl_is_active', '0');

        wp_safe_redirect(add_query_arg([
            'post' => $new_id,
            'action' => 'edit',
            'imported' => '1'
        ], admin_url('post.php')));
        exit;
    }

    /* ============
     *  HELPERS
     * ============ */

    public static function normalize_email_list(string $input): array {
        if (trim($input) === '') return [];
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $input, $m)) {
            $emails = array_map('sanitize_email', $m[0]);
            $emails = array_values(array_unique(array_filter($emails)));
            return $emails;
        }
        return [];
    }

    /**
     * Tags and attributes permitted inside an author-supplied form body.
     *
     * Deliberately narrow: this markup is echoed unescaped on the front end, so
     * anything that can execute (script, iframe, object, svg, on* handlers,
     * href/src on arbitrary elements) must never appear here — wp_kses strips
     * event attributes for us, but only for tags it knows about.
     *
     * @return array<string,array<string,bool>>
     */
    public static function allowed_form_html(): array {
        $common = ['class' => true, 'id' => true, 'style' => true, 'data-*' => true, 'role' => true, 'title' => true, 'lang' => true, 'dir' => true];
        // One by one: wp_kses() reads a «*» only after data-, so «aria-*» let none of them through.
        $common += array_fill_keys(['aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-required', 'aria-live', 'aria-controls', 'aria-expanded', 'aria-current'], true);
        $cell    = $common + ['colspan' => true, 'rowspan' => true, 'scope' => true];

        return apply_filters('cfl_allowed_form_html', [
            'div'      => $common,
            'span'     => $common,
            'p'        => $common,
            'small'    => $common,
            'strong'   => $common,
            'em'       => $common,
            'b'        => $common,
            'i'        => $common,
            'h2'       => $common,
            'h3'       => $common,
            'h4'       => $common,
            'hr'       => $common,
            'br'       => [],
            'ul'       => $common,
            'ol'       => $common,
            'li'       => $common,
            'table'    => $common,
            'thead'    => $common,
            'tbody'    => $common,
            'tr'       => $common,
            'th'       => $cell,
            'td'       => $cell,
            'fieldset' => $common,
            'legend'   => $common,
            'a'        => $common + ['href' => true, 'target' => true, 'rel' => true],
            'label'    => $common + ['for' => true],
            'input'    => $common + [
                'type' => true, 'name' => true, 'value' => true, 'placeholder' => true,
                'required' => true, 'min' => true, 'max' => true, 'step' => true,
                'pattern' => true, 'checked' => true, 'disabled' => true, 'readonly' => true,
                'autocomplete' => true, 'size' => true, 'maxlength' => true, 'minlength' => true,
                'multiple' => true, 'accept' => true, 'inputmode' => true, 'list' => true,
            ],
            'textarea' => $common + [
                'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true,
                'required' => true, 'maxlength' => true, 'minlength' => true,
                'readonly' => true, 'disabled' => true, 'autocomplete' => true,
            ],
            'select'   => $common + ['name' => true, 'required' => true, 'multiple' => true, 'size' => true, 'disabled' => true, 'autocomplete' => true],
            'option'   => ['value' => true, 'selected' => true, 'disabled' => true, 'label' => true],
            'optgroup' => ['label' => true, 'disabled' => true],
            'datalist' => ['id' => true],
            'button'   => $common + ['type' => true, 'name' => true, 'value' => true, 'disabled' => true],
        ]);
    }

}