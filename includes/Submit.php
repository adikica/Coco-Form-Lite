<?php
// includes/Submit.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class Submit {
    private const MAX_FILE_SIZE = 5242880; // 5MB
    private const ALLOWED_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt'];
    private const DUPLICATE_WINDOW = 300; // 5 minutes
    
    public function hooks(): void {
        add_action('wp_ajax_cfl_submit',        [$this, 'handle']);
        add_action('wp_ajax_nopriv_cfl_submit', [$this, 'handle']);
    }

    public function handle(): void {
        $form_id = isset($_POST['form_id']) ? (int) $_POST['form_id'] : 0;

        if ($form_id <= 0 || get_post_type($form_id) !== 'coco_form') {
            wp_send_json_error(['message' => 'Invalid form.']);
        }

        if (!wp_verify_nonce((string)($_POST['_wpnonce'] ?? ''), 'cfl_submit_' . $form_id)) {
            wp_send_json_error(['message' => 'Security check failed.']);
        }

        if ((string) get_post_meta($form_id, '_cfl_is_active', true) !== '1') {
            wp_send_json_error(['message' => 'Form is inactive.']);
        }

        // Global settings with defaults
        $opts = get_option(\CocoFormLite\OPT_SETTINGS, []);
        $opts = array_merge([
            'recaptcha_secret' => '',
            'forbidden_words' => '',
            'block_disposable_emails' => '0',
        ], $opts);
        
        $forbidden = array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', (string)$opts['forbidden_words']) ?: [])
        );

        // Honeypot timing (10s)
        $started = isset($_POST['_cfl_started']) ? (int) $_POST['_cfl_started'] : 0;
        $nowMs   = (int) round(microtime(true) * 1000);
        if ($started > 0 && ($nowMs - $started) < 10000) {
            wp_send_json_error(['message' => 'Submission too fast. Please try again.']);
        }

        // reCAPTCHA
        $secret = (string)($opts['recaptcha_secret'] ?? '');
        $token  = (string)($_POST['recaptcha_token'] ?? '');
        if ($secret && $token && !$this->verify_recaptcha($secret, $token)) {
            wp_send_json_error(['message' => 'reCAPTCHA failed.']);
        }

        // Extract & sanitize fields (strip meta keys)
        $raw = $_POST;
        unset($raw['action'],$raw['_wpnonce'],$raw['form_id'],$raw['recaptcha_token'],$raw['_cfl_started'],$raw['_cfl_user_agent']);
        $fields = [];
        foreach ($raw as $k => $v) {
            if (is_array($v)) {
                $v = implode(', ', array_map('sanitize_text_field', $v));
            } else {
                $v = sanitize_text_field((string)$v);
            }
            $fields[(string)$k] = $v;
        }

        // NEW: Disposable email check
        if (!empty($opts['block_disposable_emails']) && $opts['block_disposable_emails'] === '1') {
            foreach ($fields as $k => $v) {
                if (filter_var($v, FILTER_VALIDATE_EMAIL) && $this->is_disposable_email($v)) {
                    wp_send_json_error(['message' => 'Temporary email addresses are not allowed.']);
                }
            }
        }

        // Forbidden words
        if ($forbidden) {
            foreach ($fields as $v) {
                $lv = mb_strtolower((string)$v);
                foreach ($forbidden as $w) {
                    if ($w !== '' && str_contains($lv, mb_strtolower($w))) {
                        wp_send_json_error(['message' => 'Your message contains disallowed content.']);
                    }
                }
            }
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';

        // NEW: Duplicate submission detection
        if ($this->is_duplicate_submission($form_id, $fields, $ip)) {
            wp_send_json_error(['message' => 'Duplicate submission detected. Please wait before submitting again.']);
        }

        // NEW: Hook before submit
        do_action('cfl_before_submit', $form_id, $fields);

        // NEW: Handle file uploads
        $uploaded_files = $this->handle_file_uploads($form_id);
        if (is_wp_error($uploaded_files)) {
            wp_send_json_error(['message' => $uploaded_files->get_error_message()]);
        }

        // Email config
        $to = (string) get_post_meta($form_id, '_cfl_email_to', true);
        if ($to === '') { $to = (string) get_option('admin_email'); }

        $subject = (string) get_post_meta($form_id, '_cfl_email_subject', true);
        if ($subject === '') { $subject = 'New submission: ' . get_the_title($form_id); }

        $from = (string) get_post_meta($form_id, '_cfl_email_from', true);
        if ($from === '') {
            $host = parse_url(home_url(), PHP_URL_HOST) ?: 'example.com';
            $from = 'wordpress@' . $host;
        }

        // Reply-To support
        $replyToStatic = (string) get_post_meta($form_id, '_cfl_reply_to', true);
        $replyToField  = (string) get_post_meta($form_id, '_cfl_reply_to_field', true);
        $replyTo = null;
        if ($replyToField !== '' && isset($fields[$replyToField])) {
            $maybe = sanitize_email((string) $fields[$replyToField]);
            if ($maybe && !preg_match('/[\r\n]/', $maybe) && strlen($maybe) <= 254 && is_email($maybe)) {
                $replyTo = $maybe;
            }
        }
        if (!$replyTo && $replyToStatic !== '') {
            $maybe = sanitize_email($replyToStatic);
            if ($maybe && !preg_match('/[\r\n]/', $maybe) && strlen($maybe) <= 254 && is_email($maybe)) {
                $replyTo = $maybe;
            }
        }

        // Legacy additional headers
        $headersX = (string) get_post_meta($form_id, '_cfl_additional_headers', true);

        // Structured CC/BCC
        $cc_meta  = get_post_meta($form_id, '_cfl_email_cc', true);
        $bcc_meta = get_post_meta($form_id, '_cfl_email_bcc', true);
        $cc  = is_array($cc_meta)  ? array_values(array_filter(array_map('sanitize_email', $cc_meta)))  : [];
        $bcc = is_array($bcc_meta) ? array_values(array_filter(array_map('sanitize_email', $bcc_meta))) : [];

        $parsedHeaders = ['cc'=>[], 'bcc'=>[], 'invalid'=>[]];
        if (!$cc && !$bcc && trim($headersX) !== '') {
            $parsedHeaders = $this->parse_additional_headers($headersX);
            $cc  = $parsedHeaders['cc']  ?? [];
            $bcc = $parsedHeaders['bcc'] ?? [];
        }

        $redir = (string) get_post_meta($form_id, '_cfl_redirect_to', true);
        if ($redir === '') { $redir = home_url('/'); }

        // Email body (HTML) with file attachments info
        $html = '<ul style="margin:0;padding-left:1.25rem;">';
        foreach ($fields as $k => $v) {
            $html .= '<li><strong>' . esc_html($k) . ':</strong> ' . esc_html($v) . '</li>';
        }
     if (!empty($uploaded_files)) {
    // true = show inline image preview below each linked image (can set to false if you don’t want previews)
    $html .= $this->build_uploaded_files_html($uploaded_files, true);
}
        $html .= '</ul>';

        // Template loading
        $template = $this->load_email_template();
        $body = strtr($template, [
            '%%subject%%'     => esc_html($subject),
            '%%form_fields%%' => $html,
            '%%site_url%%'    => esc_url(home_url('/')),
            '%%visitor_ip%%'  => esc_html($ip),
        ]);

        // NEW: Filter for email body customization
        $body = apply_filters('cfl_email_body', $body, $form_id, $fields);

        // Build headers
        $headers = $this->build_headers($from, $cc, $bcc, $replyTo);

        // Normalize To
        $to_list = $this->normalize_email_list($to);

        // NEW: Prepare attachments (if enabled in form settings)
        $attachments = [];
        $attach_files = get_post_meta($form_id, '_cfl_attach_uploads', true) === '1';
        if ($attach_files && !empty($uploaded_files)) {
            $attachments = array_column($uploaded_files, 'path');
        }

        // Send email
        $sent = wp_mail($to_list, $subject, $body, $headers, $attachments);

        // Store entry
        $entry_id = wp_insert_post([
            'post_type'   => 'coco_form_entry',
            'post_status' => 'private',
            'post_title'  => sprintf('Entry for #%d - %s', $form_id, current_time('mysql')),
        ], true);

        if (!is_wp_error($entry_id)) {
            add_post_meta($entry_id, '_cfl_form_id',   $form_id);
            add_post_meta($entry_id, '_cfl_fields',    $fields);
            add_post_meta($entry_id, '_cfl_sender_ip', $ip);
            add_post_meta($entry_id, '_cfl_sent',      (bool) $sent);
            add_post_meta($entry_id, '_cfl_email_to_used',  $to_list);
            
            // NEW: Store uploaded files metadata
            if (!empty($uploaded_files)) {
                add_post_meta($entry_id, '_cfl_uploaded_files', $uploaded_files);
            }
            
            if ($cc)  add_post_meta($entry_id, '_cfl_email_cc_used',  $cc);
            if ($bcc) add_post_meta($entry_id, '_cfl_email_bcc_used', $bcc);
            if ($replyTo) add_post_meta($entry_id, '_cfl_reply_to_used', $replyTo);
            if (!empty($parsedHeaders['invalid'])) {
                add_post_meta($entry_id, '_cfl_email_headers_invalid', $parsedHeaders['invalid']);
            }

            // NEW: Hook after submit
            do_action('cfl_after_submit', $form_id, $entry_id, $sent);
        }

        if ($sent) {
            wp_send_json_success(['redirect' => $redir]);
        } else {
            wp_send_json_error(['message' => 'Could not send email.']);
        }
    }

    /* ========================
     *   FILE UPLOAD HANDLING
     * ======================== */

    private function handle_file_uploads(int $form_id): array|\WP_Error {
        if (empty($_FILES)) {
            return [];
        }

        $upload_dir = wp_upload_dir();
        $cfl_dir = $upload_dir['basedir'] . '/coco-forms/' . $form_id;
        
        if (!file_exists($cfl_dir)) {
            wp_mkdir_p($cfl_dir);
            // Security: Add index.php to prevent directory listing
            file_put_contents($cfl_dir . '/index.php', '<?php // Silence is golden');
        }

        $uploaded_files = [];

        foreach ($_FILES as $field_name => $file) {
            if ($file['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($file['error'] !== UPLOAD_ERR_OK) {
                return new \WP_Error('upload_error', 'File upload failed. Please try again.');
            }

            // Validate file size
            if ($file['size'] > self::MAX_FILE_SIZE) {
                return new \WP_Error('file_too_large', sprintf('File size exceeds %s limit.', size_format(self::MAX_FILE_SIZE)));
            }

            // Validate file extension
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_TYPES, true)) {
                return new \WP_Error('invalid_file_type', 'File type not allowed. Allowed types: ' . implode(', ', self::ALLOWED_TYPES));
            }

            // Generate unique filename
            $filename = wp_unique_filename($cfl_dir, sanitize_file_name($file['name']));
            $filepath = $cfl_dir . '/' . $filename;

            // Move uploaded file
            if (!move_uploaded_file($file['tmp_name'], $filepath)) {
                return new \WP_Error('move_failed', 'Failed to save uploaded file.');
            }

            $uploaded_files[] = [
                'field'    => $field_name,
                'name'     => $filename,
                'original' => $file['name'],
                'size'     => $file['size'],
                'type'     => $file['type'],
                'path'     => $filepath,
                'url'      => $upload_dir['baseurl'] . '/coco-forms/' . $form_id . '/' . $filename,
            ];
        }

        return $uploaded_files;
    }

    /* =============================
     *   SPAM PREVENTION (ENHANCED)
     * ============================= */

    private function is_duplicate_submission(int $form_id, array $fields, string $ip): bool {
        $hash = md5(serialize($fields) . $ip);
        $transient_key = 'cfl_sub_' . $form_id . '_' . substr($hash, 0, 16);
        
        if (get_transient($transient_key)) {
            return true;
        }

        set_transient($transient_key, 1, self::DUPLICATE_WINDOW);
        return false;
    }

private function is_disposable_email(string $email): bool {
    $domain = strtolower(substr(strrchr($email, '@'), 1));

    static $disposables = null;
    if ($disposables === null) {
        $file = plugin_dir_path(__FILE__) . 'disposable-domains.json';
        $disposables = file_exists($file)
            ? json_decode(file_get_contents($file), true) ?? []
            : [];
    }

    return in_array($domain, $disposables, true);
}

    /* =========================
     *   HEADER & EMAIL HELPERS
     * ========================= */

    private function build_headers(string $from, array $cc, array $bcc, ?string $replyTo = null): array {
        $headers   = ['Content-Type: text/html; charset=UTF-8'];

        $fromEmail = sanitize_email($from);
        if ($fromEmail && !preg_match('/[\r\n]/', $fromEmail)) {
            $headers[] = 'From: ' . $fromEmail;
        }

        if ($replyTo && !preg_match('/[\r\n]/', $replyTo) && is_email($replyTo)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }

        foreach ($cc as $c) {
            $c = sanitize_email($c);
            if ($c) { $headers[] = 'Cc: ' . $c; }
        }
        foreach ($bcc as $b) {
            $b = sanitize_email($b);
            if ($b) { $headers[] = 'Bcc: ' . $b; }
        }

        return $headers;
    }

    private function normalize_email_list(string $input): array {
        if (trim($input) === '') return [];
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $input, $m)) {
            $emails = array_map('sanitize_email', $m[0]);
            $emails = array_values(array_unique(array_filter($emails)));
            return $emails;
        }
        return [];
    }

    private function parse_additional_headers(string $headers): array {
        $result = ['cc' => [], 'bcc' => [], 'invalid' => []];
        if (trim($headers) === '') return $result;

        $lines = preg_split('/\r\n|\r|\n/', $headers) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (preg_match('/^(Cc|Bcc)\s*:/i', $line)) {
                [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
                $type   = strtolower(trim($name));
                $value  = trim($value);
                $emails = $this->extract_emails($value);
                if (in_array($type, ['cc','bcc'], true) && $emails) {
                    $result[$type] = array_merge($result[$type], $emails);
                } else {
                    $result['invalid'][] = $line;
                }
                continue;
            }

            $this->parse_inline_headers($line, $result);
        }

        $result['cc']      = array_values(array_unique($result['cc']));
        $result['bcc']     = array_values(array_unique($result['bcc']));
        $result['invalid'] = array_values(array_unique($result['invalid']));
        return $result;
    }

    private function extract_emails(string $str): array {
        $emails = [];
        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $str, $m)) {
            $emails = array_map('sanitize_email', array_filter(array_unique($m[0])));
        }
        return $emails;
    }

    private function parse_inline_headers(string $line, array &$result): void {
        if (preg_match_all('/\b(Cc|Bcc)\s*:\s*([^;]+?)(?=\s+\b(?:Cc|Bcc)\s*:|$)/i', $line, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $type   = strtolower($m[1]);
                $value  = trim($m[2]);
                $emails = $this->extract_emails($value);
                if ($emails) {
                    $result[$type] = array_merge($result[$type], $emails);
                } else {
                    $result['invalid'][] = $value;
                }
            }
        } else {
            $result['invalid'][] = $line;
        }
    }

    private function verify_recaptcha(string $secret, string $token): bool {
        $resp = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
            'timeout' => 8,
            'body'    => [
                'secret'   => $secret,
                'response' => $token,
                'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
            ],
        ]);

        if (is_wp_error($resp)) return false;

        $code = wp_remote_retrieve_response_code($resp);
        if ($code !== 200) return false;

        $json = json_decode((string) wp_remote_retrieve_body($resp), true);
        if (!is_array($json)) return false;

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('CFL reCAPTCHA verify: ' . wp_remote_retrieve_body($resp));
        }

        if (!empty($json['success'])) {
            if (isset($json['score'])) {
                return (float) $json['score'] >= 0.5;
            }
            return true;
        }

        return false;
    }

    private function load_email_template(): string {
        $template = '';
        $try = [
            trailingslashit(plugin_dir_path(__DIR__)) . 'assets/mail-template.html',
            trailingslashit(dirname(__DIR__)) . 'mail-template.html',
        ];
        foreach ($try as $tplPath) {
            if (is_readable($tplPath)) { 
                $template = (string) file_get_contents($tplPath); 
                break; 
            }
        }
        if ($template === '') {
            $template = '<h2>%%subject%%</h2><p>A visitor submitted your form.</p>%%form_fields%%<p>IP: %%visitor_ip%%</p>';
        }
        return $template;
    }
	
	
	/** Build HTML list of uploaded files with clickable links (and optional inline image preview) */
private function build_uploaded_files_html(array $uploaded_files, bool $inlinePreview = true): string {
    if (empty($uploaded_files)) return '';
    $out = '<li><strong>Uploaded Files:</strong><ul>';
    foreach ($uploaded_files as $file) {
        $url  = esc_url((string)($file['url'] ?? ''));
        $name = esc_html((string)($file['original'] ?? $file['name'] ?? 'file'));
        $size = esc_html(size_format((int)($file['size'] ?? 0)));
        $out .= '<li><a href="' . $url . '" target="_blank" rel="noopener nofollow">Click to view</a> — ' . $name . ' (' . $size . ')</li>';

        // Optional inline image preview (remote image; many clients block by default)
        if ($inlinePreview) {
            $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','gif','webp'], true)) {
                // Keep it small to avoid giant emails
                $out .= '<li style="list-style:none;margin:8px 0 0 0;"><img src="' . $url . '" alt="' . $name . '" style="max-width:280px;width:100%;height:auto;border:1px solid #eee;border-radius:6px"/></li>';
            }
        }
    }
    $out .= '</ul></li>';
    return $out;
}

}