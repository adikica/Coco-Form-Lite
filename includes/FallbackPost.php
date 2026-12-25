<?php
// includes/FallbackPost.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Sending a form WITHOUT AJAX.
 *
 * Some sites sit behind a CDN or WAF (Cloudflare bot rules, a managed challenge, a host's ModSecurity) that answers a
 * script's POST to admin-ajax.php with a block page. A normal browser POST of the page itself is not treated that way,
 * so when the AJAX answer is not ours the browser script submits the same form natively to the page's own URL. A
 * visitor with no script at all can send it this way too, when the form has its own submit button and reCAPTCHA is
 * off (a reCAPTCHA token needs the script). This class is the front-end door for that POST:
 *
 *   POST <page url>  cfl_post=1, cfl_form=<id>, cfl_return=<page url>, _cfl_sid, every field, _cfl_ts, the honeypot,
 *                    recaptcha_token
 *     -> cross-site check (the browser's Origin / Sec-Fetch-Site), then Submit::process() without the nonce
 *     -> accepted: redirect (303) to the form's own redirect page, else back to the page with ?cfl_sent=<id>#cfl-form-<id>
 *     -> refused: the page renders again with the reason above the form and the visitor's text put back
 *
 * Nothing about the visitor is put in a URL. The status lives in the query only as the form id.
 */
final class FallbackPost
{
    public const MARK         = 'cfl_post';
    public const FIELD_FORM   = 'cfl_form';
    public const FIELD_SLOT   = 'cfl_slot';
    public const FIELD_RETURN = 'cfl_return';
    public const QUERY_SENT   = 'cfl_sent';
    public const QUERY_SLOT   = 'cfl_slot';
    public const QUERY_WARN   = 'cfl_w';

    /** Longest value put back in a field after a refusal. */
    private const MAX_PREFILL = 5000;

    /**
     * A page can show the same form more than once (a section and a pop-up). The slot is the copy's place in render
     * order (1, 2, …), posted with the form, so the answer comes back to the copy the visitor used and no other.
     *
     * @var array{form:int,slot:int,message:string,code:string,values:array<string,string|string[]>}|null
     */
    private static ?array $refused = null;

    public function hooks(Submit $submit): void
    {
        // wp_loaded: every init hook has run (post types, a site's cfl_* filters), and the request is not parsed yet.
        add_action('wp_loaded', function () use ($submit): void {
            $this->maybe_handle($submit);
        });
        add_action('template_redirect', [$this, 'no_cache']);
        add_filter('wp_robots', [$this, 'robots']); // priority 10: Coco SEO's filter (20) keeps a noindex it finds
    }

    /** Whether the plain-POST path is on (a site can turn it off with the filter). */
    public static function enabled(int $form_id): bool
    {
        return (bool) apply_filters('cfl_plain_post_fallback', true, $form_id);
    }

    /**
     * Whether forms skip AJAX and always send as a plain POST: for a site whose admin-ajax.php visitors cannot reach
     * (e.g. an access rule on /wp-admin/*), where the AJAX attempt only adds a failed request, a
     * console error and a delay before the fallback. Needs the plain-POST path itself, so it is off whenever that is.
     */
    public static function only(int $form_id): bool
    {
        return self::enabled($form_id)
            && (bool) apply_filters('cfl_plain_post_only', Settings::bool('plain_post_only'), $form_id);
    }

    /* ============================================================
     *   THE POST
     * ============================================================ */

    private function maybe_handle(Submit $submit): void
    {
        // The form arrived as a GET: a theme stripped its method="post" (a pop-up script on one site did) or an old
        // cached script sent it. Never processed (a GET is a link anyone can be made to follow); the visitor's text is
        // in the address, so send the browser straight back to the clean page, out of its address bar and history.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET[self::MARK], $_GET[self::FIELD_FORM]) && !wp_doing_ajax() && !is_admin()) {
            nocache_headers();
            wp_safe_redirect(self::return_target((string) wp_unslash($_GET[self::FIELD_RETURN] ?? '')), 303);
            exit;
        }

        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !isset($_POST[self::MARK])
            || wp_doing_ajax()
            || is_admin()
        ) {
            return;
        }

        $form_id = isset($_POST[self::FIELD_FORM]) ? (int) $_POST[self::FIELD_FORM] : 0;
        $slot    = max(1, (int) ($_POST[self::FIELD_SLOT] ?? 1));
        $post    = $_POST;
        $files   = $_FILES ?? [];
        self::consume_post();

        if (!self::enabled($form_id)) {
            return; // switched off: the page renders as a plain view, nothing is stored or sent
        }

        $post['form_id'] = $form_id;
        if (trim((string) ($post['_cfl_user_agent'] ?? '')) === '') {
            $post['_cfl_user_agent'] = wp_slash((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        }

        try {
            $cross = Security::cross_site_problem($_SERVER, Security::allowed_hosts($form_id));
            if ($cross !== '') {
                throw new SubmitRejected('cross_site', __('This form can only be sent from this website. Please open the page again and send it from there.', 'coco-form-lite'));
            }
            $payload = $submit->process($post, $files, false);
        } catch (SubmitRejected $e) {
            self::$refused = [
                'form'    => $form_id,
                'slot'    => $slot,
                'message' => $e->getMessage(),
                'code'    => $e->reason,
                'values'  => self::values_to_put_back(wp_unslash($post), $form_id),
            ];
            nocache_headers();
            return; // the page renders; the shortcode shows the reason and the text
        }

        nocache_headers();
        wp_safe_redirect(self::success_target($payload, $form_id, $slot, (string) wp_unslash($post[self::FIELD_RETURN] ?? '')), 303);
        exit;
    }

    /**
     * Where an accepted plain POST goes: the form's own redirect page, else back to the copy of the form that was
     * used, with the status in the query (form id, the copy when not the first, the mail warning) and the copy's anchor.
     *
     * @param array<string,mixed> $payload Submit::process()'s answer.
     */
    public static function success_target(array $payload, int $form_id, int $slot, string $return): string
    {
        $redirect = (string) ($payload['redirect'] ?? '');
        if ($redirect !== '') {
            return $redirect;
        }

        return add_query_arg(
            array_filter([
                self::QUERY_SENT => $form_id,
                self::QUERY_SLOT => $slot > 1 ? $slot : null,
                self::QUERY_WARN => isset($payload['warning']) ? 1 : null,
            ]),
            self::return_target($return)
        ) . '#' . self::anchor($form_id, $slot);
    }

    /**
     * WordPress reads its public query vars from $_POST as well as $_GET (WP::parse_request), so a field named
     * «name», «title», «s», «p» or «page» would turn the page that renders after this POST into a 404 or another
     * post. The POST has been read; take it out of the request before WordPress parses it.
     */
    private static function consume_post(): void
    {
        $_REQUEST = array_diff_key($_REQUEST, $_POST) + array_intersect_key($_GET, $_POST);
        $_POST    = [];
    }

    /**
     * Where the visitor goes back to: the page the form was on, but only on this site (the value travels in the
     * form, so it is untrusted). Anything else is the home page.
     */
    public static function return_target(string $url): string
    {
        $fallback = home_url('/');
        $url      = explode('#', esc_url_raw($url), 2)[0];
        $url      = $url === '' ? '' : remove_query_arg([self::QUERY_SENT, self::QUERY_SLOT, self::QUERY_WARN], $url);

        return $url === '' ? $fallback : (string) wp_validate_redirect($url, $fallback);
    }

    /** The URL of the page being rendered, for the hidden return field (the script replaces it with the exact URL). */
    public static function current_url(): string
    {
        if (function_exists('is_singular') && is_singular()) {
            $permalink = get_permalink((int) get_queried_object_id());
            if (is_string($permalink) && $permalink !== '') {
                return $permalink;
            }
        }

        global $wp;
        $path = isset($wp) && is_object($wp) ? (string) ($wp->request ?? '') : '';

        return home_url($path === '' ? '/' : '/' . $path . '/');
    }

    /** The id of a form copy's wrapper, so the page after a plain POST opens at the copy that was used. */
    public static function anchor(int $form_id, int $slot = 1): string
    {
        return 'cfl-form-' . $form_id . ($slot > 1 ? '-' . $slot : '');
    }

    /* ============================================================
     *   WHAT THE SHORTCODE SHOWS
     * ============================================================ */

    /** @return array{form:int,slot:int,message:string,code:string,values:array<string,string|string[]>}|null */
    public static function refusal_for(int $form_id, int $slot = 1): ?array
    {
        return self::$refused !== null && self::$refused['form'] === $form_id && self::$refused['slot'] === $slot
            ? self::$refused
            : null;
    }

    /**
     * '' (nothing to show), 'sent', or 'warning' (stored, but the notification mail failed) for the form copy the
     * query names. A refusal in this request wins: a second send from a «sent» URL that is refused shows only that.
     */
    public static function sent_state(int $form_id, int $slot = 1): string
    {
        if (
            $form_id <= 0
            || self::$refused !== null
            || !isset($_GET[self::QUERY_SENT])
            || (int) $_GET[self::QUERY_SENT] !== $form_id
            || max(1, (int) ($_GET[self::QUERY_SLOT] ?? 1)) !== $slot
        ) {
            return '';
        }

        return isset($_GET[self::QUERY_WARN]) ? 'warning' : 'sent';
    }

    /**
     * The visitor's own text, cleaned the way a stored field is, so the form can be filled in again after a refusal.
     * Never the signed timestamp, the honeypot, the captcha token, the nonce, the submit id or the plumbing fields.
     *
     * @param array<string,mixed> $raw Unslashed.
     * @return array<string,string|string[]>
     */
    private static function values_to_put_back(array $raw, int $form_id): array
    {
        $skip   = array_merge(Validator::RESERVED, [Security::honeypot_name($form_id)]);
        $values = [];

        foreach ($raw as $key => $value) {
            $name = preg_replace('/\[\]$/', '', sanitize_text_field((string) $key)) ?? '';
            if ($name === '' || in_array($name, $skip, true)) {
                continue;
            }
            if (is_array($value)) {
                $values[$name] = array_values(array_map(
                    static fn($item): string => mb_substr(sanitize_textarea_field((string) $item), 0, self::MAX_PREFILL),
                    array_filter($value, 'is_scalar')
                ));
            } elseif (is_scalar($value)) {
                $values[$name] = mb_substr(sanitize_textarea_field((string) $value), 0, self::MAX_PREFILL);
            }
        }

        return $values;
    }

    /* ============================================================
     *   HEADERS
     * ============================================================ */

    /** A page that says «sent» belongs to one visit: never cached, never indexed. */
    public function no_cache(): void
    {
        if (isset($_GET[self::QUERY_SENT])) {
            nocache_headers();
        }
    }

    /**
     * The «sent» view of a page is a duplicate of the page itself: noindex, links still followed.
     *
     * @param array<string,mixed> $robots
     * @return array<string,mixed>
     */
    public function robots(array $robots): array
    {
        if (isset($_GET[self::QUERY_SENT])) {
            $robots['noindex'] = true;
            unset($robots['index']);
        }

        return $robots;
    }
}
