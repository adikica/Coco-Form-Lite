<?php
// includes/Security.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Anti-abuse primitives shared by the renderer and the submit endpoint.
 *
 * Design note: every check here must be *fail-closed*. The previous
 * implementation guarded reCAPTCHA with `if ($secret && $token && !verify())`
 * and the timing check with `if ($started > 0 && ...)`, which meant a bot that
 * simply omitted the field skipped the check entirely. Nothing below is allowed
 * to be disabled by the client — a missing value is a failed check.
 */
final class Security
{
    /** Minimum seconds between form render and submit (humans need at least this). */
    private const MIN_FILL_SECONDS = 3;

    /** Signed timestamps older than this are stale (page cached for too long). */
    private const MAX_FORM_AGE = 12 * HOUR_IN_SECONDS;

    /** The reCAPTCHA v3 action the browser script asks Google for, and the server then requires back. */
    public const CAPTCHA_ACTION = 'coco_form_submit';

    /** How long a finished submission answers a repeat of the same submit id (the plain-POST retry after AJAX). */
    private const RESULT_TTL = HOUR_IN_SECONDS;

    /** A claim on a submit id older than this belongs to a request that died; another may take it over. */
    private const CLAIM_TTL = 10 * MINUTE_IN_SECONDS;

    /**
     * The hosts this site's forms are served from: the home and site URL hosts, plus any a site adds with the
     * `cfl_allowed_hosts` filter (a second domain that serves the same pages). Subdomains of each are accepted too.
     *
     * @return string[]
     */
    public static function allowed_hosts(int $form_id): array
    {
        return array_values(array_filter(array_map('strval', (array) apply_filters('cfl_allowed_hosts', [
            (string) wp_parse_url(home_url(), PHP_URL_HOST),
            (string) wp_parse_url(site_url(), PHP_URL_HOST),
        ], $form_id))));
    }

    /**
     * Whether $host is one of $hosts or a subdomain of one (the way Google's reCAPTCHA domain list works: a
     * language or staging subdomain sharing the key must not start failing). A leading «www.» is ignored.
     *
     * @param string[] $hosts
     */
    public static function host_allowed(string $host, array $hosts): bool
    {
        $norm = static fn(string $h): string => (string) preg_replace('/^www\./', '', strtolower(trim($h, " \t\n\r\0\x0B.")));
        $host = $norm($host);
        if ($host === '') {
            return false;
        }
        foreach ($hosts as $allowed) {
            $allowed = $norm((string) $allowed);
            if ($allowed !== '' && ($host === $allowed || str_ends_with($host, '.' . $allowed))) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a successful siteverify answer says about WHERE and FOR WHAT the token was made.
     * Google signs both into the answer; accepting a score without reading them lets a token minted for another
     * action on the same key (or on another site that shares the key) pass as a token for this form.
     *
     * @param array<string,mixed> $body  The decoded siteverify JSON.
     * @param string[]            $hosts Hostnames this site is served from (see host_allowed()).
     * @return string '' when fine, else 'action' or 'hostname'.
     */
    public static function captcha_problem(array $body, string $expected_action, array $hosts): string
    {
        // v3 answers always carry a score; for those the action must be there and match. (v2 answers have none.)
        if (isset($body['score'])) {
            $action = isset($body['action']) && is_string($body['action']) ? $body['action'] : '';
            if ($action !== $expected_action) {
                return 'action';
            }
        }

        // Fail closed like every check here: an answer without a hostname, or no allowed host at all, is a mismatch.
        $host = isset($body['hostname']) && is_string($body['hostname']) ? trim($body['hostname']) : '';
        if (!self::host_allowed($host, $hosts)) {
            return 'hostname';
        }

        return '';
    }

    /**
     * The plain-POST path has no nonce (see Submit::process()), so it refuses a browser POST that says it came from
     * another site: Sec-Fetch-Site «cross-site», else a foreign Origin, else (no Origin) a foreign Referer. A page cannot
     * forge these headers in a visitor's browser, and every current browser sends Origin on a form POST.
     *
     * Compatibility, decided: a request with none of them, or with «Origin: null» (a no-referrer policy), passes. That
     * is not proof of the same origin; it is what an old browser or a privacy proxy sends, and the target is a public
     * contact form, where a forged post can only send what anyone may send (every other gate still runs).
     *
     * @param array<string,mixed> $server $_SERVER.
     * @param string[]            $hosts
     * @return string '' when fine, else 'fetch-site', 'origin' or 'referer'.
     */
    public static function cross_site_problem(array $server, array $hosts): string
    {
        if (strtolower(trim((string) ($server['HTTP_SEC_FETCH_SITE'] ?? ''))) === 'cross-site') {
            return 'fetch-site';
        }

        $origin = trim((string) ($server['HTTP_ORIGIN'] ?? ''));
        if ($origin !== '') {
            if (strtolower($origin) === 'null') {
                return '';
            }
            return self::host_allowed((string) wp_parse_url($origin, PHP_URL_HOST), $hosts) ? '' : 'origin';
        }

        $referer = trim((string) ($server['HTTP_REFERER'] ?? ''));
        if ($referer !== '' && !self::host_allowed((string) wp_parse_url($referer, PHP_URL_HOST), $hosts)) {
            return 'referer';
        }

        return '';
    }

    /* ============================================================
     *   ONE SUBMISSION, ONE ENTRY
     *
     *   The browser makes one random id per click of Send and posts it on the
     *   AJAX call and, if that answer never arrives, on the plain-POST retry.
     *   A finished submission is remembered under it, so the retry of a request
     *   that did get through is answered with the same result: never a second
     *   entry, never a second mail, never «we already received that».
     * ============================================================ */

    /** The submit id the browser sent, or '' when it is missing or not one of ours. @param array<string,mixed> $raw Unslashed. */
    public static function submit_id(array $raw): string
    {
        $sid = (string) ($raw['_cfl_sid'] ?? '');

        return preg_match('/^[A-Za-z0-9-]{16,64}$/', $sid) === 1 ? $sid : '';
    }

    /** @return array<string,mixed>|null */
    public static function earlier_result(int $form_id, string $sid): ?array
    {
        if ($sid === '') {
            return null;
        }
        $result = get_transient(self::result_key($form_id, $sid));

        return is_array($result) ? $result : null;
    }

    /** @param array<string,mixed> $payload */
    public static function remember_result(int $form_id, string $sid, array $payload): void
    {
        if ($sid !== '') {
            set_transient(self::result_key($form_id, $sid), $payload, self::RESULT_TTL);
        }
    }

    private static function result_key(int $form_id, string $sid): string
    {
        return 'cfl_done_' . md5($form_id . '|' . $sid);
    }

    /**
     * Claim a submit id before anything is stored or sent, so two requests with it (the AJAX call still running at
     * the origin after a CDN timeout, and its plain-POST retry) cannot both write. An INSERT IGNORE of a row with a
     * unique name is the claim: exactly one request gets affected rows = 1 (add_option() is not atomic: it upserts).
     * The row holds «<time>:<token>»; it is released by compare-and-delete, and a claim older than CLAIM_TTL (its
     * request died) is taken over by compare-and-swap.
     *
     * @return string|null The token to release with; '' when there is no submit id (nothing to claim); null when
     *                     another request holds it.
     */
    public static function claim_submission(int $form_id, string $sid): ?string
    {
        if ($sid === '') {
            return '';
        }

        global $wpdb;
        $name  = self::claim_key($form_id, $sid);
        $now   = time();
        $token = $now . ':' . wp_generate_password(20, false);

        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $name,
            $token
        ));
        if ($inserted === 1) {
            return $token;
        }
        if ($inserted === false) {
            return ''; // the table refused the row: do not block the visitor on it (storage will tell its own story)
        }

        $held = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
        if (is_string($held) && (int) strtok($held, ':') < $now - self::CLAIM_TTL) {
            $taken = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                $token,
                $name,
                $held
            ));
            if ($taken === 1) {
                return $token;
            }
        }

        return null;
    }

    public static function release_submission(int $form_id, string $sid, string $token): void
    {
        if ($sid === '' || $token === '') {
            return;
        }

        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            self::claim_key($form_id, $sid),
            $token
        ));
    }

    private static function claim_key(int $form_id, string $sid): string
    {
        return 'cfl_claim_' . md5($form_id . '|' . $sid);
    }

    /* ============================================================
     *   CLIENT IP
     * ============================================================ */

    /**
     * Resolve the client IP.
     *
     * REMOTE_ADDR is the only value the client cannot forge, so it is the
     * default. Proxy headers are trusted only when the admin explicitly opts in
     * (site sits behind Cloudflare / a load balancer), because otherwise any
     * visitor can defeat rate limiting by rotating X-Forwarded-For.
     */
    public static function client_ip(): string
    {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

        if (Settings::bool('trust_proxy')) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $header) {
                if (empty($_SERVER[$header])) {
                    continue;
                }
                // X-Forwarded-For is a chain: client, proxy1, proxy2. Take the first.
                $candidate = trim(explode(',', (string) $_SERVER[$header])[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '';
    }

    /**
     * Drop the last octet (IPv4) / last 80 bits (IPv6) so stored entries keep
     * coarse geo/abuse signal without holding a personal identifier. GDPR
     * recital 26: anonymised data falls outside the regulation.
     */
    public static function anonymize_ip(string $ip): string
    {
        if ($ip === '') {
            return '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip) ?? '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($ip);
            if ($packed !== false) {
                // Keep the /48 routing prefix, zero the rest.
                return (string) inet_ntop(substr($packed, 0, 6) . str_repeat("\0", 10));
            }
        }
        return '';
    }

    /** The IP as it should be persisted, honouring the privacy setting. */
    public static function storable_ip(): string
    {
        $ip = self::client_ip();
        if ($ip === '') {
            return '';
        }
        return Settings::bool('anonymize_ip') ? self::anonymize_ip($ip) : $ip;
    }

    /* ============================================================
     *   SIGNED RENDER TIMESTAMP  (replaces client-supplied _cfl_started)
     * ============================================================ */

    /**
     * The old timing check read a millisecond timestamp the browser wrote into a
     * hidden input — a bot just sends `Date.now() - 60000`. This issues a
     * server-side timestamp signed with NONCE_SALT so the client can read it but
     * not move it.
     */
    public static function issue_timestamp(int $form_id): string
    {
        $ts = time();
        return $ts . '.' . self::sign_timestamp($ts, $form_id);
    }

    public static function verify_timestamp(string $value, int $form_id): true|\WP_Error
    {
        if (!str_contains($value, '.')) {
            return new \WP_Error('bad_timestamp', __('Security check failed. Please reload the page and try again.', 'coco-form-lite'));
        }

        [$ts_raw, $sig] = explode('.', $value, 2);
        $ts = (int) $ts_raw;

        if ($ts <= 0 || !hash_equals(self::sign_timestamp($ts, $form_id), $sig)) {
            return new \WP_Error('bad_timestamp', __('Security check failed. Please reload the page and try again.', 'coco-form-lite'));
        }

        $age = time() - $ts;
        $min = (int) apply_filters('cfl_min_fill_seconds', self::MIN_FILL_SECONDS, $form_id);

        if ($age < $min) {
            return new \WP_Error('too_fast', __('That was too quick — please take a moment and submit again.', 'coco-form-lite'));
        }
        if ($age > self::MAX_FORM_AGE) {
            return new \WP_Error('stale_form', __('This form expired. Please reload the page and try again.', 'coco-form-lite'));
        }

        return true;
    }

    private static function sign_timestamp(int $ts, int $form_id): string
    {
        return substr(wp_hash($ts . '|' . $form_id . '|cfl_ts', 'nonce'), 0, 32);
    }

    /* ============================================================
     *   HONEYPOT
     * ============================================================ */

    /**
     * Per-form field name, deterministic so it survives full-page caching but
     * not guessable across sites (it is salted with NONCE_SALT). Rendered
     * off-screen with autocomplete off; a real user never fills it, and a bot
     * that fills every input does.
     */
    public static function honeypot_name(int $form_id): string
    {
        return 'cfl_' . substr(wp_hash('honeypot|' . $form_id, 'nonce'), 0, 12);
    }

    public static function check_honeypot(int $form_id, array $post): true|\WP_Error
    {
        $name = self::honeypot_name($form_id);

        // Absent is as suspicious as filled: a scripted POST that never parsed
        // the HTML will not know the field exists.
        if (!array_key_exists($name, $post) || trim((string) $post[$name]) !== '') {
            return new \WP_Error('honeypot', __('Your submission looks automated. Please reload the page and try again.', 'coco-form-lite'));
        }

        return true;
    }

    /* ============================================================
     *   RATE LIMITING
     * ============================================================ */

    /**
     * Sliding-ish window limiter on two horizons. The old code only blocked
     * byte-identical resubmissions, so changing a single character allowed
     * unlimited sends — enough to burn a shared host's mail quota or get the
     * sending domain blacklisted.
     */
    public static function check_rate_limit(int $form_id, string $ip): true|\WP_Error
    {
        if (!Settings::bool('rate_limit_enabled')) {
            return true;
        }
        if ($ip === '') {
            return true; // Nothing to key on; other checks still apply.
        }

        $bucket = substr(md5($ip . '|' . wp_salt()), 0, 20);

        $windows = [
            ['key' => 'cfl_rl_m_' . $bucket, 'ttl' => MINUTE_IN_SECONDS, 'max' => Settings::int('rate_limit_per_minute', 3)],
            ['key' => 'cfl_rl_h_' . $bucket, 'ttl' => HOUR_IN_SECONDS,   'max' => Settings::int('rate_limit_per_hour', 15)],
        ];

        foreach ($windows as $window) {
            if ($window['max'] <= 0) {
                continue;
            }
            $count = (int) get_transient($window['key']);
            if ($count >= $window['max']) {
                return new \WP_Error(
                    'rate_limited',
                    __('Too many submissions from your connection. Please wait a few minutes and try again.', 'coco-form-lite')
                );
            }
        }

        // Only count attempts that got this far, so a blocked bot cannot lock a
        // shared office IP out by hammering the endpoint with garbage.
        foreach ($windows as $window) {
            if ($window['max'] <= 0) {
                continue;
            }
            $count = (int) get_transient($window['key']);
            set_transient($window['key'], $count + 1, $window['ttl']);
        }

        return true;
    }

    /* ============================================================
     *   UPLOAD DIRECTORY HARDENING
     * ============================================================ */

    /** Base directory for all form uploads. */
    public static function upload_basedir(): string
    {
        $uploads = wp_upload_dir();
        return trailingslashit($uploads['basedir']) . 'coco-forms';
    }

    public static function upload_baseurl(): string
    {
        $uploads = wp_upload_dir();
        return trailingslashit($uploads['baseurl']) . 'coco-forms';
    }

    /**
     * Drop guard files into the uploads root. Runs on activation and lazily on
     * the first upload, so a site restored from a backup that lost the dotfiles
     * repairs itself.
     *
     * Two independent layers:
     *  1. No directory listing and no PHP/CGI execution — defence in depth
     *     against the Ninja Forms / Drag-and-Drop-Upload class of RCE, where a
     *     polyglot file lands in uploads and the web server happily runs it.
     *  2. When `protect_uploads` is on, deny direct HTTP access outright;
     *     files are then served through an authenticated admin endpoint.
     */
    public static function harden_upload_dir(): void
    {
        $dir = self::upload_basedir();

        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return;
        }

        $deny_all = Settings::bool('protect_uploads');

        $htaccess = "# Generated by Coco Form Lite — do not edit.\n"
            . "Options -Indexes\n"
            . "<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n"
            . "<IfModule mod_php7.c>\nphp_flag engine off\n</IfModule>\n"
            . "<IfModule mod_php5.c>\nphp_flag engine off\n</IfModule>\n"
            . "RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phps .pl .py .jsp .asp .htm .html .shtml .sh .cgi\n"
            . "RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phps .pl .py .jsp .asp .shtml .sh .cgi\n"
            . "AddType text/plain .php .phtml .php3 .php4 .php5 .php7 .php8 .phps .pl .py .jsp .asp .shtml .sh .cgi\n";

        if ($deny_all) {
            $htaccess .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
        }

        self::write_guard_file($dir . '/.htaccess', $htaccess);

        // IIS equivalent — WAMP users often move to Windows hosting.
        $web_config = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . "<configuration><system.webServer>\n"
            . "  <handlers accessPolicy=\"Read\" />\n"
            . ($deny_all ? "  <security><authorization><deny users=\"*\" /></authorization></security>\n" : '')
            . "</system.webServer></configuration>\n";
        self::write_guard_file($dir . '/web.config', $web_config);

        self::write_guard_file($dir . '/index.php', "<?php\n// Silence is golden.\n");
    }

    /** Guard files inside a per-submission directory. */
    public static function guard_subdir(string $dir): void
    {
        self::write_guard_file($dir . '/index.php', "<?php\n// Silence is golden.\n");
    }

    private static function write_guard_file(string $path, string $contents): void
    {
        if (is_file($path) && (string) @file_get_contents($path) === $contents) {
            return; // Already correct — avoid a write on every upload.
        }
        @file_put_contents($path, $contents, LOCK_EX);
    }
}
