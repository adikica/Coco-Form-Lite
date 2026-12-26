<?php
// includes/Uploads.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * File-upload intake and delivery.
 *
 * What changed versus the previous inline implementation in Submit.php:
 *  - Type checking was extension-only (`pathinfo($_FILES['x']['name'])`), which
 *    trusts a string the client controls. Everything now goes through
 *    wp_handle_upload(), so core's wp_check_filetype_and_ext() inspects the
 *    actual bytes and renames/rejects mismatches.
 *  - The size and type limits in the settings screen were never read; the
 *    hardcoded 5 MB / fixed extension list won. Both are honoured now.
 *  - Files landed in a guessable path (…/coco-forms/{form_id}/{original-name}),
 *    so anyone could enumerate other people's uploads. Each submission now gets
 *    its own random directory, and with `protect_uploads` on they are not
 *    web-readable at all — the notification email links to an authenticated
 *    admin endpoint instead.
 *  - `foreach ($_FILES as $file)` fataled on `name="docs[]"` because every
 *    member becomes an array. Multi-file inputs are normalised first.
 */
final class Uploads
{
    private string $target_dir = '';

    public function hooks(): void
    {
        add_action('admin_post_cfl_file', [$this, 'serve_file']);
    }

    /* ============================================================
     *   INTAKE
     * ============================================================ */

    /**
     * @return array<int,array<string,mixed>>|\WP_Error
     */
    public function handle(int $form_id, array $files): array|\WP_Error
    {
        $normalised = $this->normalize($files);
        if ($normalised === []) {
            return [];
        }

        // admin-ajax.php loads wp-admin/includes/file.php for us, but say so
        // explicitly so this still works if the endpoint ever moves to REST.
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $max_bytes  = Settings::max_upload_bytes();
        $extensions = Settings::allowed_extensions();

        if ($extensions === []) {
            return new \WP_Error('uploads_disabled', __('File uploads are not enabled for this site.', 'coco-form-lite'));
        }

        // Map extension => mime from core's table, so wp_handle_upload can do a
        // real content check instead of trusting the submitted filename.
        $mimes = [];
        foreach (wp_get_mime_types() as $pattern => $mime) {
            foreach (explode('|', $pattern) as $ext) {
                if (in_array($ext, $extensions, true)) {
                    $mimes[$pattern] = $mime;
                    break;
                }
            }
        }
        if ($mimes === []) {
            return new \WP_Error('uploads_disabled', __('None of the allowed file types are recognised by WordPress.', 'coco-form-lite'));
        }

        Security::harden_upload_dir();

        // One unguessable directory per submission.
        $this->target_dir = Security::upload_basedir() . '/' . $form_id . '/' . wp_generate_password(24, false, false);
        if (!wp_mkdir_p($this->target_dir)) {
            return new \WP_Error('upload_dir', __('Could not prepare the upload folder.', 'coco-form-lite'));
        }
        Security::guard_subdir($this->target_dir);

        $stored = [];
        add_filter('upload_dir', [$this, 'filter_upload_dir']);

        try {
            foreach ($normalised as $file) {
                if ((int) $file['error'] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                    return $this->cleanup($stored, new \WP_Error('upload_error', $this->error_message((int) $file['error'], $max_bytes)));
                }

                if ((int) $file['size'] > $max_bytes) {
                    return $this->cleanup($stored, new \WP_Error('file_too_large', sprintf(
                        /* translators: %s: human readable file size, e.g. "5 MB" */
                        __('Each file must be %s or smaller.', 'coco-form-lite'),
                        size_format($max_bytes)
                    )));
                }

                $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $extensions, true)) {
                    return $this->cleanup($stored, new \WP_Error('invalid_file_type', sprintf(
                        /* translators: %s: comma separated extension list */
                        __('That file type is not allowed. Accepted types: %s.', 'coco-form-lite'),
                        implode(', ', $extensions)
                    )));
                }

                $result = wp_handle_upload($file, [
                    'test_form' => false,
                    'mimes'     => $mimes,
                    'unique_filename_callback' => null,
                ]);

                if (!is_array($result) || isset($result['error'])) {
                    $message = is_array($result) && isset($result['error'])
                        ? (string) $result['error']
                        : __('File upload failed. Please try again.', 'coco-form-lite');
                    return $this->cleanup($stored, new \WP_Error('upload_failed', $message));
                }

                $stored[] = [
                    'field'    => (string) $file['cfl_field'],
                    'name'     => basename((string) $result['file']),
                    'original' => sanitize_file_name((string) $file['name']),
                    'size'     => (int) $file['size'],
                    'type'     => (string) $result['type'],
                    'path'     => (string) $result['file'],
                    'dir'      => basename($this->target_dir),
                    'url'      => (string) $result['url'],
                ];
            }
        } finally {
            remove_filter('upload_dir', [$this, 'filter_upload_dir']);
        }

        if ($stored === []) {
            @rmdir($this->target_dir);
        }

        return $stored;
    }

    /** Redirect wp_handle_upload into this submission's directory. */
    public function filter_upload_dir(array $dirs): array
    {
        $relative = str_replace(trailingslashit((string) $dirs['basedir']), '', $this->target_dir);

        $dirs['path']   = $this->target_dir;
        $dirs['url']    = trailingslashit((string) $dirs['baseurl']) . $relative;
        $dirs['subdir'] = '/' . $relative;

        return $dirs;
    }

    /**
     * Flatten `$_FILES` so `name="docs[]"` (where every member is an array) and
     * `name="cv"` (where every member is a scalar) look the same downstream.
     *
     * @return array<int,array<string,mixed>>
     */
    private function normalize(array $files): array
    {
        $out = [];

        foreach ($files as $field => $file) {
            if (!is_array($file) || !isset($file['name'])) {
                continue;
            }

            $field = sanitize_key((string) $field);

            if (is_array($file['name'])) {
                foreach (array_keys($file['name']) as $i) {
                    $out[] = [
                        'cfl_field' => $field,
                        'name'      => (string) ($file['name'][$i] ?? ''),
                        'type'      => (string) ($file['type'][$i] ?? ''),
                        'tmp_name'  => (string) ($file['tmp_name'][$i] ?? ''),
                        'error'     => (int) ($file['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                        'size'      => (int) ($file['size'][$i] ?? 0),
                    ];
                }
                continue;
            }

            $out[] = [
                'cfl_field' => $field,
                'name'      => (string) $file['name'],
                'type'      => (string) ($file['type'] ?? ''),
                'tmp_name'  => (string) ($file['tmp_name'] ?? ''),
                'error'     => (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
                'size'      => (int) ($file['size'] ?? 0),
            ];
        }

        return $out;
    }

    /** Remove already-stored files when a later file in the same batch fails. */
    private function cleanup(array $stored, \WP_Error $error): \WP_Error
    {
        foreach ($stored as $file) {
            if (!empty($file['path']) && is_file($file['path'])) {
                @unlink($file['path']);
            }
        }
        if ($this->target_dir !== '' && is_dir($this->target_dir)) {
            @unlink($this->target_dir . '/index.php');
            @rmdir($this->target_dir);
        }

        return $error;
    }

    private function error_message(int $code, int $max_bytes): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf(
                /* translators: %s: human readable file size */
                __('That file is too large. The limit is %s.', 'coco-form-lite'),
                size_format($max_bytes)
            ),
            UPLOAD_ERR_PARTIAL => __('The upload was interrupted. Please try again.', 'coco-form-lite'),
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => __('The server could not save the file. Please contact the site owner.', 'coco-form-lite'),
            default => __('File upload failed. Please try again.', 'coco-form-lite'),
        };
    }

    /* ============================================================
     *   DELIVERY
     * ============================================================ */

    /**
     * Link used in the notification email and the entry screen.
     *
     * With `protect_uploads` on, the uploads folder denies direct HTTP access,
     * so the link points at an authenticated endpoint. No nonce: this is a
     * side-effect-free read, and a nonce baked into an email expires in a day.
     * The capability check is what protects it.
     */
    public static function file_link(int $entry_id, int $index, array $file): string
    {
        if (!Settings::bool('protect_uploads')) {
            return (string) ($file['url'] ?? '');
        }

        return add_query_arg(
            ['action' => 'cfl_file', 'entry' => $entry_id, 'idx' => $index],
            admin_url('admin-post.php')
        );
    }

    public function serve_file(): void
    {
        if (!is_user_logged_in()) {
            auth_redirect();
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to view this file.', 'coco-form-lite'), 403);
        }

        $entry_id = isset($_GET['entry']) ? (int) $_GET['entry'] : 0;
        $index    = isset($_GET['idx']) ? (int) $_GET['idx'] : -1;

        if ($entry_id <= 0 || $index < 0 || get_post_type($entry_id) !== 'coco_form_entry') {
            wp_die(esc_html__('File not found.', 'coco-form-lite'), 404);
        }

        $files = get_post_meta($entry_id, '_cfl_uploaded_files', true);
        $file  = is_array($files) ? ($files[$index] ?? null) : null;

        if (!is_array($file) || empty($file['path'])) {
            wp_die(esc_html__('File not found.', 'coco-form-lite'), 404);
        }

        // The stored path came from us, but re-anchor it anyway so a tampered
        // meta row cannot walk out of the uploads tree.
        $path = (string) $file['path'];
        $base = wp_normalize_path(Security::upload_basedir());
        $real = $path !== '' ? realpath($path) : false;

        if ($real === false || !str_starts_with(wp_normalize_path($real), $base)) {
            wp_die(esc_html__('File not found.', 'coco-form-lite'), 404);
        }

        $name = (string) ($file['original'] ?? basename($real));
        $type = (string) ($file['type'] ?? 'application/octet-stream');

        // Drop any buffering first: a large attachment must stream, not be
        // assembled in memory behind an output buffer.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: ' . $type);
        header('Content-Length: ' . (string) filesize($real));
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($name) . '"');
        header('X-Content-Type-Options: nosniff');

        readfile($real);
        exit;
    }

    /* ============================================================
     *   CLEANUP
     * ============================================================ */

    /** Delete the files belonging to an entry, plus its now-empty directory. */
    public static function delete_for_entry(int $entry_id): void
    {
        $files = get_post_meta($entry_id, '_cfl_uploaded_files', true);
        if (is_array($files)) {
            self::delete_files($files);
        }
    }

    /** @param array<int,array<string,mixed>> $files What handle() returned. */
    public static function delete_files(array $files): void
    {
        $base = wp_normalize_path(Security::upload_basedir());
        $dirs = [];

        foreach ($files as $file) {
            $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
            if ($path === '') {
                continue;
            }
            $real = realpath($path);
            if ($real === false || !str_starts_with(wp_normalize_path($real), $base)) {
                continue; // Refuse to unlink anything outside our own tree.
            }
            @unlink($real);
            $dirs[dirname($real)] = true;
        }

        foreach (array_keys($dirs) as $dir) {
            if (!str_starts_with(wp_normalize_path($dir), $base)) {
                continue;
            }
            @unlink($dir . '/index.php');
            @rmdir($dir); // No-op if anything is left inside.
        }
    }
}
