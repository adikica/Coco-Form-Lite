<?php
// includes/AdminMenu.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class AdminMenu {
    public function hooks(): void {
        add_action('admin_menu', [$this, 'register_menu_pages']);
        add_action('add_meta_boxes', [$this, 'register_meta_boxes']);
        add_action('save_post_coco_form', [$this, 'save_form_meta'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_post_cfl_duplicate_form', [$this, 'handle_duplicate_form']);
        add_action('admin_post_cfl_toggle_form_status', [$this, 'handle_toggle_status']);
        add_action('admin_post_cfl_delete_form', [$this, 'handle_delete_form']);
        add_action('admin_post_cfl_export_form_json', [$this, 'handle_export_form_json']); // NEW
        add_action('admin_post_cfl_import_form_json', [$this, 'handle_import_form_json']); // NEW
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
            [$this, 'render_settings']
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

    public function register_meta_boxes(): void {
        add_meta_box(
            'coco_form_meta',
            'Form Settings',
            [$this, 'metabox_form_settings'],
            'coco_form',
            'normal',
            'high'
        );
    }

    public function enqueue_admin_assets(string $hook): void {
        if (!str_contains($hook, 'coco-form-lite') && $hook !== 'post.php' && $hook !== 'post-new.php') {
            return;
        }

        // Enqueue WordPress media uploader
        if ($hook === 'post.php' || $hook === 'post-new.php') {
            global $post;
            if ($post && $post->post_type === 'coco_form') {
                wp_enqueue_media();
            }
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
.cfl-form-builder-toolbar { background: #f6f7f7; padding: 12px; border: 1px solid #c3c4c7; border-radius: 4px; margin-bottom: 12px; }
.cfl-form-builder-toolbar strong { display: block; margin-bottom: 8px; color: #1d2327; }
.cfl-insert-field-btn { margin-right: 6px; margin-bottom: 6px; }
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

// WordPress Media Uploader for Icon
document.addEventListener('click', function(e) {
    if (e.target.id === 'cfl-upload-icon-btn') {
        e.preventDefault();
        
        if (typeof wp === 'undefined' || !wp.media) {
            alert('WordPress media library not available');
            return;
        }
        
        const frame = wp.media({
            title: 'Select or Upload Icon',
            button: { text: 'Use this icon' },
            library: { type: 'image' },
            multiple: false
        });
        
        frame.on('select', function() {
            const attachment = frame.state().get('selection').first().toJSON();
            const input = document.getElementById('upper_title_icon');
            if (input) {
                input.value = attachment.url;
                input.dispatchEvent(new Event('change'));
                
                // Trigger preview update (form will refresh on save)
                alert('Icon selected! Save the form to see the preview.');
            }
        });
        
        frame.open();
    }
});

function cflInsertField(html) {
    const textarea = document.querySelector('textarea[name="form_html"]');
    if (!textarea) return;
    
    const start = textarea.selectionStart || 0;
    const end = textarea.selectionEnd || 0;
    const before = textarea.value.substring(0, start);
    const after = textarea.value.substring(end);
    
    textarea.value = before + html + after;
    textarea.focus();
    textarea.selectionStart = textarea.selectionEnd = start + html.length;
}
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
        if (!current_user_can('manage_options')) {
            return;
        }

        $id = wp_insert_post([
            'post_type' => 'coco_form',
            'post_status' => 'draft',
            'post_title' => 'New Form — ' . date('M j, Y g:i A')
        ], true);

        if (!is_wp_error($id)) {
            wp_safe_redirect(get_edit_post_link((int) $id, ''));
            exit;
        }

        echo '<div class="wrap">';
        echo '<h1>Error</h1>';
        echo '<div class="notice notice-error"><p>Could not create a new form. Please try again.</p></div>';
        echo '</div>';
    }

    public function render_settings(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option(\CocoFormLite\OPT_SETTINGS, []);
        
        // Set defaults for new options
        $options = array_merge([
            'recaptcha_site_key' => '',
            'recaptcha_secret' => '',
            'forbidden_words' => '',
            'block_disposable_emails' => '0',
            'max_file_size' => '5',
            'allowed_file_types' => 'jpg,jpeg,png,gif,pdf,doc,docx,txt',
        ], $options);

        if (isset($_POST['cfl_settings_nonce']) && wp_verify_nonce((string) $_POST['cfl_settings_nonce'], 'cfl_save_settings')) {
            $options['recaptcha_site_key'] = sanitize_text_field((string) ($_POST['recaptcha_site_key'] ?? ''));
            $options['recaptcha_secret'] = sanitize_text_field((string) ($_POST['recaptcha_secret'] ?? ''));
            $options['forbidden_words'] = wp_kses_post((string) ($_POST['forbidden_words'] ?? ''));
            $options['block_disposable_emails'] = isset($_POST['block_disposable_emails']) ? '1' : '0';
            $options['max_file_size'] = max(1, min(50, (int) ($_POST['max_file_size'] ?? 5)));
            $options['allowed_file_types'] = sanitize_text_field((string) ($_POST['allowed_file_types'] ?? 'jpg,jpeg,png,gif,pdf,doc,docx,txt'));
            
            update_option(\CocoFormLite\OPT_SETTINGS, $options);
            
            echo '<div class="notice notice-success is-dismissible"><p><strong>Settings saved successfully!</strong></p></div>';
        }

        echo '<div class="wrap">';
        echo '<h1>Coco Form Lite — Settings</h1>';
        echo '<form method="post">';
        wp_nonce_field('cfl_save_settings', 'cfl_settings_nonce');

        // reCAPTCHA Card
        echo '<div class="cfl-settings-card">';
        echo '<h2>🔒 reCAPTCHA v3 Protection</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr>';
        echo '<th scope="row"><label for="recaptcha_site_key">Site Key</label></th>';
        echo '<td><input type="text" id="recaptcha_site_key" name="recaptcha_site_key" value="' . esc_attr($options['recaptcha_site_key']) . '" class="regular-text"></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="recaptcha_secret">Secret Key</label></th>';
        echo '<td><input type="text" id="recaptcha_secret" name="recaptcha_secret" value="' . esc_attr($options['recaptcha_secret']) . '" class="regular-text">';
        echo '<p class="description">Get your keys from <a href="https://www.google.com/recaptcha/admin" target="_blank">Google reCAPTCHA Admin</a></p></td>';
        echo '</tr>';
        echo '</tbody></table>';
        echo '</div>';

        // Spam Prevention Card
        echo '<div class="cfl-settings-card">';
        echo '<h2>🛡️ Spam Prevention</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr>';
        echo '<th scope="row"><label for="forbidden_words">Forbidden Words</label></th>';
        echo '<td>';
        echo '<textarea id="forbidden_words" name="forbidden_words" rows="6" class="large-text code">' . esc_textarea($options['forbidden_words']) . '</textarea>';
        echo '<p class="description">One word/phrase per line. Submissions containing these will be rejected.</p>';
        echo '</td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row">Disposable Emails</th>';
        echo '<td>';
        echo '<label><input type="checkbox" name="block_disposable_emails" value="1" ' . checked('1', $options['block_disposable_emails'], false) . '> Block disposable/temporary email addresses</label>';
        echo '<p class="description">Prevents submissions from temporary email services.</p>';
        echo '</td>';
        echo '</tr>';
        echo '</tbody></table>';
        echo '</div>';

        // NEW: File Upload Settings Card
        echo '<div class="cfl-settings-card">';
        echo '<h2>📎 File Upload Settings</h2>';
        echo '<table class="form-table"><tbody>';
        echo '<tr>';
        echo '<th scope="row"><label for="max_file_size">Max File Size (MB)</label></th>';
        echo '<td><input type="number" id="max_file_size" name="max_file_size" value="' . esc_attr((string)$options['max_file_size']) . '" min="1" max="50" class="small-text"> MB';
        echo '<p class="description">Maximum allowed file size per upload (1-50 MB).</p></td>';
        echo '</tr>';
        echo '<tr>';
        echo '<th scope="row"><label for="allowed_file_types">Allowed File Types</label></th>';
        echo '<td><input type="text" id="allowed_file_types" name="allowed_file_types" value="' . esc_attr($options['allowed_file_types']) . '" class="regular-text">';
        echo '<p class="description">Comma-separated file extensions (e.g., jpg,png,pdf,doc,docx)</p></td>';
        echo '</tr>';
        echo '</tbody></table>';
        echo '</div>';

        echo '<p class="submit"><button type="submit" class="button button-primary button-large">Save Changes</button></p>';
        echo '</form>';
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
     *   METABOX: FORM SETTINGS
     * ============================ */

    public function metabox_form_settings(\WP_Post $post): void {
        wp_nonce_field('cfl_save_form_meta', 'cfl_form_meta_nonce');

        $stored_cc  = get_post_meta($post->ID, '_cfl_email_cc', true);
        $stored_bcc = get_post_meta($post->ID, '_cfl_email_bcc', true);
        $cc_str  = is_array($stored_cc)  ? implode(', ', array_map('sanitize_email', $stored_cc))  : (string) $stored_cc;
        $bcc_str = is_array($stored_bcc) ? implode(', ', array_map('sanitize_email', $stored_bcc)) : (string) $stored_bcc;

        $fields = [
            'email_to'         => (string) get_post_meta($post->ID, '_cfl_email_to', true),
            'email_subject'    => (string) get_post_meta($post->ID, '_cfl_email_subject', true),
            'email_from'       => (string) get_post_meta($post->ID, '_cfl_email_from', true),
            'email_cc'         => $cc_str,
            'email_bcc'        => $bcc_str,
            'html_title'       => (string) get_post_meta($post->ID, '_cfl_html_title', true),
            'html_subtitle'    => (string) get_post_meta($post->ID, '_cfl_html_subtitle', true),
            'wrapper_class'    => (string) get_post_meta($post->ID, '_cfl_wrapper_class', true),
            'additional_headers'=> (string) get_post_meta($post->ID, '_cfl_additional_headers', true),
            'redirect_to'      => (string) get_post_meta($post->ID, '_cfl_redirect_to', true),
            'reply_to'        => (string) get_post_meta($post->ID, '_cfl_reply_to', true),
            'reply_to_field'  => (string) get_post_meta($post->ID, '_cfl_reply_to_field', true),
            'is_active'        => (string) get_post_meta($post->ID, '_cfl_is_active', true),
            'attach_uploads'   => (string) get_post_meta($post->ID, '_cfl_attach_uploads', true), // NEW
            'form_html'        => (string) get_post_meta($post->ID, '_cfl_form_html', true),
            'success_message'  => (string) get_post_meta($post->ID, '_cfl_success_message', true),
            'button_label'     => (string) get_post_meta($post->ID, '_cfl_button_label', true),
			'upper_title'        => (string) get_post_meta($post->ID, '_cfl_upper_title', true),
    'upper_title_icon'   => (string) get_post_meta($post->ID, '_cfl_upper_title_icon', true),
        ];

        $button_label = $fields['button_label'] ?: 'Send';

        echo '<table class="form-table"><tbody>';
        
        echo '<tr><th scope="row"><label for="is_active">Form Status</label></th>';
        echo '<td><label><input type="checkbox" id="is_active" name="is_active" value="1" ' . checked('1', $fields['is_active'], false) . '> <strong>Active</strong> (form will accept submissions)</label></td></tr>';
        
        echo '<tr><th scope="row"><label for="email_to">Email To</label></th>';
        echo '<td><input type="text" id="email_to" name="email_to" value="' . esc_attr($fields['email_to']) . '" class="regular-text">';
        echo '<p class="description">Multiple recipients: comma/space/semicolon separated. Supports "Name &lt;email@domain&gt;".</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="email_subject">Email Subject</label></th>';
        echo '<td><input type="text" id="email_subject" name="email_subject" value="' . esc_attr($fields['email_subject']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="email_from">Email From</label></th>';
        echo '<td><input type="email" id="email_from" name="email_from" value="' . esc_attr($fields['email_from']) . '" class="regular-text"></td></tr>';

        echo '<tr><th scope="row"><label for="email_cc">Cc</label></th>';
        echo '<td><input type="text" id="email_cc" name="email_cc" value="' . esc_attr($fields['email_cc']) . '" class="regular-text">';
        echo '<p class="description">Optional. Multiple recipients allowed.</p></td></tr>';

        echo '<tr><th scope="row"><label for="email_bcc">Bcc</label></th>';
        echo '<td><input type="text" id="email_bcc" name="email_bcc" value="' . esc_attr($fields['email_bcc']) . '" class="regular-text">';
        echo '<p class="description">Optional and hidden.</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="reply_to">Reply-To (static)</label></th>';
        echo '<td><input type="text" id="reply_to" name="reply_to" value="' . esc_attr($fields['reply_to']) . '" class="regular-text"></td></tr>';

        echo '<tr><th scope="row"><label for="reply_to_field">Reply-To from field</label></th>';
        echo '<td><input type="text" id="reply_to_field" name="reply_to_field" value="' . esc_attr($fields['reply_to_field']) . '" class="regular-text">';
        echo '<p class="description">Field name containing user email (e.g., <code>email</code>).</p></td></tr>';

        // NEW: File upload setting
        echo '<tr><th scope="row">File Attachments</th>';
        echo '<td><label><input type="checkbox" name="attach_uploads" value="1" ' . checked('1', $fields['attach_uploads'], false) . '> Attach uploaded files to notification email</label>';
        echo '<p class="description">If checked, files uploaded via the form will be attached to the email notification.</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="upper_title">Upper Title</label></th>';
        echo '<td><input type="text" id="upper_title" name="upper_title" value="' . esc_attr($fields['upper_title']) . '" class="regular-text">';
        echo '<p class="description">Optional text displayed above the main form title (e.g., "Contact Us" or "Get Started").</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="upper_title_icon">Upper Title Icon</label></th>';
        echo '<td>';
        echo '<input type="text" id="upper_title_icon" name="upper_title_icon" value="' . esc_attr($fields['upper_title_icon']) . '" class="regular-text" placeholder="https://example.com/icon.svg">';
        echo '<button type="button" class="button" id="cfl-upload-icon-btn" style="margin-left:8px;">Upload Icon</button>';
        if ($fields['upper_title_icon']) {
            $ext = strtolower(pathinfo($fields['upper_title_icon'], PATHINFO_EXTENSION));
            echo '<div style="margin-top:12px;padding:12px;background:#f9f9f9;border:1px solid #ddd;border-radius:4px;">';
            echo '<strong>Preview:</strong><br>';
            if ($ext === 'svg') {
                echo '<img src="' . esc_url($fields['upper_title_icon']) . '" style="max-width:64px;max-height:64px;margin-top:8px;" alt="Icon preview">';
            } else {
                echo '<img src="' . esc_url($fields['upper_title_icon']) . '" style="max-width:64px;max-height:64px;margin-top:8px;" alt="Icon preview">';
            }
            echo '</div>';
        }
        echo '<p class="description">Upload an icon (SVG, PNG, JPG, WebP). SVG recommended for best quality. Max 200KB.</p>';
        echo '</td></tr>';
        
        echo '<tr><th scope="row"><label for="html_title">Form Title (Display)</label></th>';
        echo '<td><input type="text" id="html_title" name="html_title" value="' . esc_attr($fields['html_title']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="html_subtitle">Form Subtitle</label></th>';
        echo '<td><input type="text" id="html_subtitle" name="html_subtitle" value="' . esc_attr($fields['html_subtitle']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="wrapper_class">Wrapper CSS Class</label></th>';
        echo '<td><input type="text" id="wrapper_class" name="wrapper_class" value="' . esc_attr($fields['wrapper_class']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="success_message">Success Message</label></th>';
        echo '<td><input type="text" id="success_message" name="success_message" value="' . esc_attr($fields['success_message']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="button_label">Submit Button Label</label></th>';
        echo '<td><input type="text" id="button_label" name="button_label" value="' . esc_attr($fields['button_label']) . '" class="regular-text"></td></tr>';
        
        echo '<tr><th scope="row"><label for="redirect_to">Redirect URL (Optional)</label></th>';
        echo '<td><input type="url" id="redirect_to" name="redirect_to" value="' . esc_attr($fields['redirect_to']) . '" class="regular-text">';
        echo '<p class="description">Leave empty to show success message inline</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="additional_headers">Additional Email Headers (legacy)</label></th>';
        echo '<td><textarea id="additional_headers" name="additional_headers" rows="3" class="large-text code">' . esc_textarea($fields['additional_headers']) . '</textarea>';
        echo '<p class="description">Legacy field. Use Cc/Bcc inputs above instead.</p></td></tr>';
        
        echo '<tr><th scope="row"><label for="form_html">Form HTML</label></th>';
        echo '<td>';
        echo '<p class="description" style="margin-top:0;"><strong>Important:</strong> Every input must have a unique <code>name</code> attribute.</p>';
        
        // Toolbar
        echo '<div class="cfl-form-builder-toolbar">';
        echo '<strong>Quick Insert Field Templates:</strong>';
        
        // All form field buttons
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;full_name&quot;>Full Name</label>\n  <input id=&quot;full_name&quot; type=&quot;text&quot; name=&quot;full_name&quot; required>\n</div>\n`)">📝 Text Input</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;email&quot;>Email</label>\n  <input id=&quot;email&quot; type=&quot;email&quot; name=&quot;email&quot; required>\n</div>\n`)">✉️ Email</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;phone&quot;>Phone</label>\n  <input id=&quot;phone&quot; type=&quot;tel&quot; name=&quot;phone&quot;>\n</div>\n`)">📞 Phone</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;message&quot;>Message</label>\n  <textarea id=&quot;message&quot; name=&quot;message&quot; rows=&quot;4&quot;></textarea>\n</div>\n`)">💬 Textarea</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;category&quot;>Category</label>\n  <select id=&quot;category&quot; name=&quot;category&quot;>\n    <option value=&quot;&quot;>Select...</option>\n    <option value=&quot;general&quot;>General</option>\n    <option value=&quot;support&quot;>Support</option>\n  </select>\n</div>\n`)">📋 Dropdown</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label><input type=&quot;checkbox&quot; name=&quot;agree&quot; required> I agree</label>\n</div>\n`)">☑️ Checkbox</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<fieldset class=&quot;cfl-field&quot;>\n  <legend>Contact Method</legend>\n  <label><input type=&quot;radio&quot; name=&quot;contact_method&quot; value=&quot;email&quot;> Email</label>\n  <label><input type=&quot;radio&quot; name=&quot;contact_method&quot; value=&quot;phone&quot;> Phone</label>\n</fieldset>\n`)">🔘 Radio Group</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;file_upload&quot;>Upload File</label>\n  <input id=&quot;file_upload&quot; type=&quot;file&quot; name=&quot;file_upload&quot;>\n</div>\n`)">📎 File Upload</button>';
        echo '<button type="button" class="button cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <label for=&quot;date&quot;>Date</label>\n  <input id=&quot;date&quot; type=&quot;date&quot; name=&quot;date&quot;>\n</div>\n`)">📅 Date</button>';
        echo '<button type="button" class="button button-primary cfl-insert-field-btn" onclick="cflInsertField(`<div class=&quot;cfl-field&quot;>\n  <button type=&quot;submit&quot;>' . esc_js($button_label) . '</button>\n</div>\n`)">🚀 Submit Button</button>';
        echo '</div>';

        echo '<textarea id="form_html" name="form_html" rows="16" class="large-text code" style="font-family: monospace;">' . esc_textarea($fields['form_html']) . '</textarea>';
        echo '</td></tr>';
        
        echo '</tbody></table>';
    }

    public function save_form_meta(int $post_id, \WP_Post $post): void {
        if (!isset($_POST['cfl_form_meta_nonce']) || !wp_verify_nonce((string) $_POST['cfl_form_meta_nonce'], 'cfl_save_form_meta')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Checkboxes
        update_post_meta($post_id, '_cfl_is_active', isset($_POST['is_active']) ? '1' : '0');
        update_post_meta($post_id, '_cfl_attach_uploads', isset($_POST['attach_uploads']) ? '1' : '0'); // NEW

        // Email normalization
        $email_to  = (string) ($_POST['email_to']  ?? '');
        $email_cc  = (string) ($_POST['email_cc']  ?? '');
        $email_bcc = (string) ($_POST['email_bcc'] ?? '');

        $norm_to   = $this->normalize_email_list($email_to);
        $norm_cc   = $this->normalize_email_list($email_cc);
        $norm_bcc  = $this->normalize_email_list($email_bcc);

        update_post_meta($post_id, '_cfl_email_to', implode(', ', $norm_to));
        update_post_meta($post_id, '_cfl_email_cc',  $norm_cc);
        update_post_meta($post_id, '_cfl_email_bcc', $norm_bcc);

        // Sync legacy headers
        $legacy = [];
        if (!empty($norm_cc))  { $legacy[] = 'Cc: '  . implode(', ', $norm_cc); }
        if (!empty($norm_bcc)) { $legacy[] = 'Bcc: ' . implode(', ', $norm_bcc); }
        $legacy_str = implode("\n", $legacy);

        $additional_headers_raw = (string) ($_POST['additional_headers'] ?? '');
        $additional_headers_out = trim($additional_headers_raw) !== '' 
            ? trim($additional_headers_raw) . (trim($legacy_str) !== '' ? "\n" . $legacy_str : '')
            : $legacy_str;

        update_post_meta($post_id, '_cfl_additional_headers', $additional_headers_out);

        // Text fields
        $map_text = [
            '_cfl_email_subject'   => 'email_subject',
            '_cfl_email_from'      => 'email_from',
            '_cfl_upper_title'     => 'upper_title',      // NEW
            '_cfl_upper_title_icon'=> 'upper_title_icon', // NEW
            '_cfl_html_title'      => 'html_title',
            '_cfl_html_subtitle'   => 'html_subtitle',
            '_cfl_wrapper_class'   => 'wrapper_class',
            '_cfl_redirect_to'     => 'redirect_to',
            '_cfl_success_message' => 'success_message',
            '_cfl_button_label'    => 'button_label',
            '_cfl_reply_to'        => 'reply_to',        
            '_cfl_reply_to_field'  => 'reply_to_field', 
        ];
        foreach ($map_text as $meta_key => $field_name) {
            if (isset($_POST[$field_name]) && is_string($_POST[$field_name])) {
                // Special handling for icon URL
                if ($field_name === 'upper_title_icon') {
                    $url = esc_url_raw((string) $_POST[$field_name]);
                    update_post_meta($post_id, $meta_key, $url);
                } else {
                    update_post_meta($post_id, $meta_key, sanitize_text_field((string) $_POST[$field_name]));
                }
            }
        }

        // Form HTML (allow list)
        if (isset($_POST['form_html']) && is_string($_POST['form_html'])) {
            $allowed_html = [
                'div'      => ['class' => true, 'id' => true, 'style' => true, 'data-*' => true],
                'span'     => ['class' => true, 'id' => true, 'style' => true],
                'label'    => ['for' => true, 'class' => true, 'id' => true, 'style' => true],
                'input'    => ['type' => true, 'name' => true, 'value' => true, 'placeholder' => true, 'required' => true, 'class' => true, 'id' => true, 'style' => true, 'min' => true, 'max' => true, 'step' => true, 'pattern' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'autocomplete' => true, 'data-*' => true, 'aria-*' => true, 'size' => true, 'maxlength' => true, 'multiple' => true, 'accept' => true],
                'textarea' => ['name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'required' => true, 'class' => true, 'id' => true, 'style' => true, 'maxlength' => true, 'data-*' => true, 'aria-*' => true, 'readonly' => true, 'disabled' => true],
                'select'   => ['name' => true, 'required' => true, 'class' => true, 'id' => true, 'style' => true, 'multiple' => true, 'data-*' => true, 'aria-*' => true],
                'option'   => ['value' => true, 'selected' => true],
                'button'   => ['type' => true, 'name' => true, 'value' => true, 'class' => true, 'id' => true, 'style' => true, 'data-*' => true, 'aria-*' => true],
                'br'       => [],
                'p'        => ['class' => true, 'id' => true, 'style' => true],
                'ul'       => ['class' => true, 'id' => true, 'style' => true],
                'ol'       => ['class' => true, 'id' => true, 'style' => true],
                'li'       => ['class' => true, 'id' => true, 'style' => true],
                'fieldset' => ['class' => true, 'id' => true, 'style' => true],
                'legend'   => ['class' => true, 'id' => true, 'style' => true],
            ];
            $sanitized = wp_kses((string) $_POST['form_html'], $allowed_html);
            update_post_meta($post_id, '_cfl_form_html', $sanitized);
        }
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
            '_cfl_reply_to_field', '_cfl_attach_uploads',
        ];

        foreach ($meta_keys as $key) {
            $value = get_post_meta($form_id, $key, true);
            if ($value !== '' && $value !== null) {
                update_post_meta($new_id, $key, $value);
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
            '_cfl_email_cc', '_cfl_email_bcc', '_cfl_html_title',
            '_cfl_html_subtitle', '_cfl_wrapper_class', '_cfl_additional_headers',
            '_cfl_redirect_to', '_cfl_form_html', '_cfl_success_message',
            '_cfl_button_label', '_cfl_is_active', '_cfl_reply_to',
            '_cfl_reply_to_field', '_cfl_attach_uploads',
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

        if (!isset($_POST['cfl_import_nonce']) || !wp_verify_nonce((string) $_POST['cfl_import_nonce'], 'cfl_import_json')) {
            wp_die('Invalid nonce', 403);
        }

        if (empty($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            wp_die('No file uploaded or upload error', 400);
        }

        $file_content = file_get_contents($_FILES['import_file']['tmp_name']);
        
        if ($file_content === false) {
            wp_die('Failed to read uploaded file', 500);
        }

        $data = json_decode($file_content, true);

        if (!is_array($data) || !isset($data['form'])) {
            wp_die('Invalid JSON format. Please upload a valid Coco Form Lite export file.', 400);
        }

        // Create new form
        $new_id = wp_insert_post([
            'post_type' => 'coco_form',
            'post_status' => 'draft',
            'post_title' => ($data['form']['title'] ?? 'Imported Form') . ' (Imported)',
            'post_content' => $data['form']['content'] ?? '',
        ], true);

        if (is_wp_error($new_id)) {
            wp_die('Failed to create form: ' . $new_id->get_error_message(), 500);
        }

        // Import metadata
        if (!empty($data['form']['meta']) && is_array($data['form']['meta'])) {
            foreach ($data['form']['meta'] as $key => $value) {
                update_post_meta($new_id, $key, $value);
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

    private function normalize_email_list(string $input): array {
        if (trim($input) === '') return [];
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $input, $m)) {
            $emails = array_map('sanitize_email', $m[0]);
            $emails = array_values(array_unique(array_filter($emails)));
            return $emails;
        }
        return [];
    }
}