<?php
// includes/Shortcode.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class Shortcode
{
    /** @var array<int,array<string,mixed>> Config for every form rendered this request. */
    private static array $forms_on_page = [];

    private static bool $assets_registered = false;

    /** Style level => stylesheet handle. The first keeps the handle of the stylesheet from before 1.5.0, which a theme may dequeue. */
    private const STYLES = ['minimal' => 'coco-form-lite', 'modern' => 'coco-form-lite-modern'];

    /** @var array<int,int> Pop-ups of each form on this page. */
    private static array $popups = [];

    public function hooks(): void
    {
        add_shortcode('coco_form', [$this, 'render']);

        add_action('wp_enqueue_scripts', [$this, 'register_assets']);

        // Twice: priority 5 lands before the footer scripts print, so the config
        // can ride along as an inline script. Priority 100 catches forms that a
        // page builder rendered after that point, which would otherwise ship
        // markup with no config and a form that does nothing on submit.
        add_action('wp_footer', [$this, 'print_config'], 5);
        add_action('wp_footer', [$this, 'print_config'], 100);

        // Lightweight nonce refresh for full-page-cached sites (see the JS).
        add_action('wp_ajax_cfl_refresh_nonce',        [$this, 'refresh_nonce']);
        add_action('wp_ajax_nopriv_cfl_refresh_nonce', [$this, 'refresh_nonce']);

        // ---- Cache invalidation -------------------------------------
        // The rendered form was cached for 24h with nothing ever deleting the
        // transient, so editing a form had no visible effect until it expired.
        // Every write path that can change the output now flushes it.
        add_action('save_post_coco_form', [self::class, 'flush_cache'], 10, 1);
        add_action('before_delete_post',  [self::class, 'flush_cache'], 10, 1);
        add_action('trashed_post',        [self::class, 'flush_cache'], 10, 1);
        add_action('untrashed_post',      [self::class, 'flush_cache'], 10, 1);

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [self::class, 'flush_cache_on_meta'], 10, 3);
        }
    }

    /* ============================================================
     *   RENDER
     * ============================================================ */

    public function render(array $atts, ?string $content = null): string
    {
        $atts = shortcode_atts(['id' => '', 'display' => '', 'button' => ''], $atts, 'coco_form');
        $id   = (int) $atts['id'];

        if ($id <= 0) {
            return '<!-- coco_form: missing id -->';
        }

        $form_data = $this->form_data($id);
        if ($form_data === null) {
            return '<!-- coco_form: invalid id -->';
        }

        if ($form_data['is_active'] !== '1') {
            // Editors should see why the form vanished; visitors should not.
            return current_user_can('edit_post', $id)
                ? '<p class="cfl-notice">' . esc_html__('This form is currently inactive. Only editors can see this notice.', 'coco-form-lite') . '</p>'
                : '<!-- coco_form: inactive -->';
        }

        $this->register_assets();
        wp_enqueue_script('coco-form-lite');

        self::$forms_on_page[$id] = [
            'formId'         => $id,
            'nonce'          => wp_create_nonce('cfl_submit_' . $id),
            'ajax'           => admin_url('admin-ajax.php'),
            'refreshAction'  => 'cfl_refresh_nonce',
            'siteKey'        => Settings::str('recaptcha_site_key'),
            'captchaAction'  => Security::CAPTCHA_ACTION,
            'fallback'       => FallbackPost::enabled($id), // plain POST when the AJAX answer is blocked
            'plainOnly'      => FallbackPost::only($id),    // no AJAX attempt at all (Settings → Sending)
            'buttonLabel'    => $form_data['button_label'] !== '' ? $form_data['button_label'] : __('Send', 'coco-form-lite'),
            'sendingLabel'   => __('Sending…', 'coco-form-lite'),
            'successMessage' => $form_data['success_message'] !== ''
                ? $form_data['success_message']
                : __('Thank you — your message has been sent.', 'coco-form-lite'),
        ];

        do_action('cfl_before_render', $id, $form_data);

        // Pop-up or in the page: the form's own setting, or what this shortcode says.
        $display = in_array($atts['display'], ['page', 'popup'], true) ? $atts['display'] : $form_data['display'];

        return self::styles(Look::form($form_data['look'] ?? null)['style'], $display === 'popup') . ($display === 'popup'
            ? $this->popup($id, $form_data, trim((string) $atts['button']))
            : $this->markup($id, $form_data));
    }

    /** The form as it looks, for the editor: no hidden fields, no script, titles always present (the editor fills them). */
    public function preview(int $id): string
    {
        $data = $this->form_data($id);
        if ($data === null) {
            return '';
        }
        self::enqueue_all_styles();

        return '<div class="cfl-wrap ' . esc_attr($data['wrapper']) . '">'
            . '<div class="cfl-upper-title"><span class="cfl-upper-title-text">' . esc_html($data['upper_title']) . '</span></div>'
            . '<div class="cfl-title h2 mb-32 oswald fw-500">' . esc_html($data['title']) . '</div><p class="cfl-sub">' . esc_html($data['subtitle']) . '</p>'
            . '<form class="cfl-form">' . $data['form_html'] . '</form></div>';
    }

    /** For a preview, where the style changes while one looks at it. Each stylesheet only touches forms of its own style. */
    public static function enqueue_all_styles(): void
    {
        (new self())->register_assets();
        array_map('wp_enqueue_style', self::STYLES);
    }

    /**
     * A button and the form in a <dialog>. The browser gives it the focus trap, Escape and the way back to the button.
     * Without a script the dialog cannot open, so there the form stands in the page (see the <noscript> style).
     */
    private function popup(int $id, array $form_data, string $label): string
    {
        $look  = Look::attributes(Look::form($form_data['look'] ?? null), true);
        $label = $label !== '' ? $label : ($form_data['open_label'] !== '' ? $form_data['open_label'] : __('Contact us', 'coco-form-lite'));
        $form  = $this->markup($id, $form_data, true);
        $uid   = 'cfl-popup-' . $id . '-' . (self::$popups[$id] = (self::$popups[$id] ?? 0) + 1);
        $name  = $form_data['title'] !== '' ? $form_data['title'] : $label;

        return '<button type="button" class="cfl-open ' . esc_attr($look['class']) . '"' . $look['style'] . ' command="show-modal" commandfor="' . esc_attr($uid) . '" aria-haspopup="dialog">' . esc_html($label) . '</button>'
            . '<dialog class="cfl-popup"' . $look['style'] . ' id="' . esc_attr($uid) . '" data-cfl-popup="' . esc_attr((string) $id) . '" aria-label="' . esc_attr($name) . '" closedby="any">'
            . '<button type="button" class="cfl-close" command="close" commandfor="' . esc_attr($uid) . '" aria-label="' . esc_attr__('Close', 'coco-form-lite') . '"><span aria-hidden="true">&times;</span></button>'
            . $form
            . '</dialog>' . (array_sum(self::$popups) > 1 ? '' : '<noscript><style>.cfl-open,.cfl-popup .cfl-close{display:none!important}dialog.cfl-popup[data-cfl-popup]{display:block;position:static;margin:0;max-width:none;width:auto;max-height:none;opacity:1;translate:none;box-shadow:none}</style></noscript>');
    }

    private function markup(int $id, array $form_data, bool $popup = false): string
    {
        $look       = Look::form($form_data['look'] ?? null);
        $box        = Look::attributes($look, $popup);
        $uid       = 'cfl-' . $id . '-' . wp_rand(1000, 9999);
        $error_id   = $uid . '-error';
        $success_id = $uid . '-success';

        // Which copy of this form this is on the page (a section and a pop-up can show the same form), in render order.
        static $rendered = [];
        $slot = $rendered[$id] = ($rendered[$id] ?? 0) + 1;

        // After a plain POST (FallbackPost): the reason it was refused, or that it was sent, on the copy that was used.
        // Shown by the server, so it reads the same with the script blocked; the script hides both on the next edit.
        $refusal = FallbackPost::refusal_for($id, $slot);
        $sent    = FallbackPost::sent_state($id, $slot);
        $error   = $refusal['message'] ?? '';
        $success = match ($sent) {
            'warning' => Submit::mail_warning(),
            'sent'    => (string) self::$forms_on_page[$id]['successMessage'],
            default   => '',
        };

        // Each copy carries the anchor the page after a plain POST opens at.
        $anchor_attr = ' id="' . esc_attr(FallbackPost::anchor($id, $slot)) . '"';

        ob_start();

        // In a pop-up the window carries the form's own values already.
        echo '<div class="cfl-wrap ' . esc_attr(trim($box['class'] . ' ' . $form_data['wrapper'])) . '"' . ($popup ? '' : $box['style']) . $anchor_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.

        if ($form_data['upper_title'] !== '' || $form_data['upper_title_icon'] !== '') {
            echo '<div class="cfl-upper-title flex gap-8 items-center justify-center">';

            if ($form_data['upper_title_icon'] !== '') {
                // Always an <img>, never inlined SVG bytes: an SVG can carry
                // <script> and event handlers, so inlining a remote one is XSS.
                printf(
                    '<img src="%s" alt="" width="48" height="48" class="cfl-icon" loading="lazy" decoding="async" />',
                    esc_url($form_data['upper_title_icon'])
                );
            }

            if ($form_data['upper_title'] !== '') {
                echo '<span class="cfl-upper-title-text font-open-sans fw-600 text-16 leading-28">'
                    . esc_html($form_data['upper_title']) . '</span>';
            }

            echo '</div>';
        }

        if ($form_data['title'] !== '') {
            echo '<div class="cfl-title h2 mb-32 oswald fw-500">' . esc_html($form_data['title']) . '</div>';
        }

        if ($form_data['subtitle'] !== '') {
            echo '<p class="cfl-sub">' . esc_html($form_data['subtitle']) . '</p>';
        }

        // Shown inline (display:block), as the script shows them: the stylesheet hides both boxes by default.
        printf(
            '<div class="cfl-error" id="%s" role="alert" aria-live="assertive"%s>%s</div>',
            esc_attr($error_id),
            $error === '' ? ' hidden' : ' style="display:block"',
            esc_html($error)
        );
        printf(
            '<div class="cfl-success" id="%s" role="status" aria-live="polite"%s>%s</div>',
            esc_attr($success_id),
            $success === '' ? ' hidden' : ' style="display:block"',
            esc_html($success)
        );

        // The visitor's text after a refusal goes back into the fields from this attribute (the script fills them).
        $prefill = $refusal !== null && $refusal['values'] !== []
            ? ' data-cfl-prefill="' . esc_attr((string) wp_json_encode($refusal['values'])) . '"'
            : '';

        printf(
            '<form class="cfl-form" data-cfl-id="%s" method="post" enctype="multipart/form-data"%s%s>',
            esc_attr((string) $id),
            $error !== '' ? ' aria-describedby="' . esc_attr($error_id) . '"' : '',
            $prefill // phpcs:ignore WordPress.Security.EscapeOutput -- esc_attr above.
        );

        echo $this->hidden_fields($id, $slot); // phpcs:ignore WordPress.Security.EscapeOutput -- built escaped below.
        // phpcs:ignore WordPress.Security.EscapeOutput -- wp_kses'd on save; a later copy only gets id suffixes.
        echo self::own_ids(Look::prepare($form_data['form_html'], $look, $popup), $id, $slot);

        echo '</form>';
        echo '</div>';

        return (string) ob_get_clean();
    }

    /**
     * Server-issued anti-abuse fields.
     *
     * Both replace client-controlled values the old build trusted: the honeypot
     * is a new check, and `_cfl_ts` is a signed server timestamp replacing the
     * browser-written `_cfl_started` millisecond value a bot could simply
     * backdate. Styles are inline so the trap stays hidden even when the
     * optional plugin stylesheet is off.
     */
    private function hidden_fields(int $id, int $slot): string
    {
        $honeypot = Security::honeypot_name($id);

        // Every specifier is positional: mixing %s with %1$s gives the bare ones
        // their own counter, which silently mismatches the arguments.
        return sprintf(
            '<input type="hidden" name="_cfl_ts" value="%1$s" />'
            . '<div aria-hidden="true" style="position:absolute !important;left:-9999px !important;top:auto;width:1px;height:1px;overflow:hidden;">'
            . '<label for="%9$s-hp">%3$s</label>'
            . '<input type="text" id="%9$s-hp" name="%2$s" value="" tabindex="-1" autocomplete="off" />'
            . '</div>'
            // The plain-POST fallback (FallbackPost): set in the markup so it also works with no script at all.
            . '<input type="hidden" name="%4$s" value="1" />'
            . '<input type="hidden" name="%5$s" value="%6$s" />'
            . '<input type="hidden" name="%10$s" value="%11$s" />'
            . '<input type="hidden" name="%7$s" value="%8$s" />',
            esc_attr(Security::issue_timestamp($id)),
            esc_attr($honeypot),
            esc_html__('Leave this field empty', 'coco-form-lite'),
            esc_attr(FallbackPost::MARK),
            esc_attr(FallbackPost::FIELD_FORM),
            esc_attr((string) $id),
            esc_attr(FallbackPost::FIELD_RETURN),
            esc_url(FallbackPost::current_url()),
            esc_attr($honeypot . ($slot > 1 ? '-' . $slot : '')),
            esc_attr(FallbackPost::FIELD_SLOT),
            esc_attr((string) $slot)
        );
    }

    /**
     * The form's HTML with ids nobody else on the page has: a later copy of the form gets its number behind each id
     * (suffix_ids()), and so does another form that uses the same ids, for example «email», with its form number.
     */
    private static function own_ids(string $html, int $id, int $slot): string
    {
        static $taken = [];
        $ids = static fn(string $markup): array => preg_match_all('/\sid\s*=\s*["\']?([^"\'\s>]+)/i', $markup, $found) ? $found[1] : [];

        if ($slot > 1) {
            $html = self::suffix_ids($html, '-' . $slot);
        }
        if (array_intersect($ids($html), $taken) !== []) {
            $html = self::suffix_ids($html, '-f' . $id);
        }
        $taken = [...$taken, ...$ids($html)];

        return $html;
    }

    /**
     * A second copy of a form on one page needs its own element ids: the form HTML is written once, with fixed ids,
     * and a repeated id sends every <label for> and aria reference to the first copy. Every id the form HTML declares
     * gets the suffix, and so does every reference to one (for, list, aria-describedby, -labelledby, -controls,
     * -errormessage). Names are untouched: they are what the server reads.
     */
    public static function suffix_ids(string $html, string $suffix): string
    {
        if (!preg_match_all('/\sid\s*=\s*(["\'])([^"\']+)\1/i', $html, $declared)) {
            return $html;
        }
        $ids = array_fill_keys(array_map('trim', $declared[2]), true);

        return (string) preg_replace_callback(
            '/(\s(?:id|for|list|aria-describedby|aria-labelledby|aria-controls|aria-errormessage)\s*=\s*)(["\'])([^"\']*)\2/i',
            static function (array $attr) use ($ids, $suffix): string {
                $tokens = preg_split('/\s+/', trim($attr[3])) ?: [];
                $tokens = array_map(static fn(string $t): string => isset($ids[$t]) ? $t . $suffix : $t, $tokens);
                return $attr[1] . $attr[2] . implode(' ', $tokens) . $attr[2];
            },
            $html
        );
    }

    /* ============================================================
     *   DATA + CACHE
     * ============================================================ */

    /** @return array<string,string>|null */
    private function form_data(int $id): ?array
    {
        $cache_key = self::cache_key($id);
        $cached    = get_transient($cache_key);

        if (is_array($cached) && isset($cached['form_html'])) {
            return $cached;
        }

        $post = get_post($id);
        if (!$post || $post->post_type !== 'coco_form') {
            return null;
        }

        $data = [
            'upper_title'      => (string) get_post_meta($id, '_cfl_upper_title', true),
            'upper_title_icon' => (string) get_post_meta($id, '_cfl_upper_title_icon', true),
            'title'            => (string) get_post_meta($id, '_cfl_html_title', true),
            'subtitle'         => (string) get_post_meta($id, '_cfl_html_subtitle', true),
            'wrapper'          => (string) get_post_meta($id, '_cfl_wrapper_class', true),
            'form_html'        => (string) get_post_meta($id, '_cfl_form_html', true),
            'success_message'  => (string) get_post_meta($id, '_cfl_success_message', true),
            'button_label'     => (string) get_post_meta($id, '_cfl_button_label', true),
            'is_active'        => (string) get_post_meta($id, '_cfl_is_active', true),
            'display'          => get_post_meta($id, '_cfl_display', true) === 'popup' ? 'popup' : 'page',
            'open_label'       => (string) get_post_meta($id, '_cfl_open_label', true),
            'look'             => get_post_meta($id, Look::META, true),
        ];

        set_transient($cache_key, $data, DAY_IN_SECONDS);

        return $data;
    }

    private static function cache_key(int $id): string
    {
        return 'cfl_form_' . $id . '_v' . VERSION;
    }

    public static function flush_cache(int $post_id): void
    {
        if (get_post_type($post_id) !== 'coco_form') {
            return;
        }
        delete_transient(self::cache_key($post_id));

        // The parsed field contract is keyed off the markup hash, so a stale one
        // is harmless — but clear the current one so the next submit re-reads.
        $html = (string) get_post_meta($post_id, '_cfl_form_html', true);
        delete_transient('cfl_spec_' . $post_id . '_' . substr(md5($html), 0, 12));
    }

    /**
     * Meta writes bypass save_post entirely (status toggle, import, duplicate).
     *
     * The first argument stays untyped on purpose: `added_post_meta` and
     * `updated_post_meta` pass a single meta id (int), but `deleted_post_meta`
     * passes an ARRAY of meta ids. Typing it `int` fatals on every permanent
     * post deletion site-wide, not just on this plugin's own post type.
     *
     * @param int|int[] $meta_id  Meta row id, or ids on delete. Unused.
     * @param int       $post_id
     * @param string    $meta_key
     */
    public static function flush_cache_on_meta($meta_id, $post_id, $meta_key): void
    {
        if (is_string($meta_key) && str_starts_with($meta_key, '_cfl_')) {
            self::flush_cache((int) $post_id);
        }
    }

    /* ============================================================
     *   ASSETS
     * ============================================================ */

    /**
     * The stylesheets this form needs, each one once per page: the same handle for every copy (hero, footer, pop-up),
     * and WordPress prints a handle once. A form met before the page's <head> is written has its styles there. Later,
     * as in most templates, WordPress would print them in the footer and the form would show unstyled first, so then
     * the link comes back from here, to stand right before the first form.
     */
    private static function styles(string $style, bool $popup): string
    {
        $handles = array_merge(isset(self::STYLES[$style]) ? [self::STYLES[$style]] : [], $popup ? ['coco-form-lite-popup'] : []);
        foreach ($handles as $handle) {
            wp_enqueue_style($handle);
        }
        if ($handles === [] || !did_action('wp_head') || doing_action('wp_head')) {
            return '';
        }

        ob_start();
        wp_print_styles($handles); // skips what is on the page already
        return (string) ob_get_clean();
    }

    /** For a piece of a page that no wp_head() stands above (the editor's preview of the block). */
    public static function print_enqueued_styles(): string
    {
        ob_start();
        wp_print_styles(array_values(array_filter([...array_values(self::STYLES), 'coco-form-lite-popup'], static fn(string $handle): bool => wp_style_is($handle))));

        return (string) ob_get_clean();
    }

    /**
     * The small version of a file, made when a release is packed (tools/build.php; no minifier runs on the site, so none
     * can collide with a theme's own). The readable one where there is none, or with SCRIPT_DEBUG on.
     */
    private static function file(string $asset): string
    {
        $small = (string) preg_replace('/\.(css|js)$/', '.min.$1', $asset);

        return (!defined('SCRIPT_DEBUG') || !SCRIPT_DEBUG) && is_file(plugin_dir_path(__DIR__) . 'assets/' . $small) ? $small : $asset;
    }

    public function register_assets(): void
    {
        if (self::$assets_registered) {
            return;
        }
        self::$assets_registered = true;

        $base = plugin_dir_url(__DIR__) . 'assets/';

        wp_register_script('coco-form-lite', $base . self::file('js/coco-form.js'), [], VERSION, true);
        // The site's values once, whichever stylesheets a page needs. No file: only the line of CSS.
        wp_register_style('coco-form-lite-look', false, [], VERSION);
        wp_add_inline_style('coco-form-lite-look', Look::root_css());
        foreach (self::STYLES as $style => $handle) {
            wp_register_style($handle, $base . self::file('css/coco-form-' . $style . '.css'), ['coco-form-lite-look'], VERSION);
        }
        wp_register_style('coco-form-lite-popup', $base . self::file('css/coco-popup.css'), ['coco-form-lite-look'], VERSION);

        // Last, after any «remove query strings» filter (see cache_busted()).
        add_filter('script_loader_src', static fn($src, $handle): string => self::cache_busted((string) $src, (string) $handle, 'js/coco-form.js'), PHP_INT_MAX, 2);
        foreach (self::STYLES as $style => $handle) {
            add_filter('style_loader_src', static fn($src, $its): string => self::cache_busted((string) $src, (string) $its, 'css/coco-form-' . $style . '.css', $handle), PHP_INT_MAX, 2);
        }
        add_filter('style_loader_src', static fn($src, $handle): string => self::cache_busted((string) $src, (string) $handle, 'css/coco-popup.css', 'coco-form-lite-popup'), PHP_INT_MAX, 2);

        wp_localize_script('coco-form-lite', 'cocoFormsL10n', [
            'sending' => __('Sending…', 'coco-form-lite'),
            'generic' => __('Submission failed. Please try again.', 'coco-form-lite'),
            'inlineErrors' => Settings::bool('inline_errors'),
            'fixFields' => __('Please check the marked fields.', 'coco-form-lite'),
            'network' => __('Network error. Please check your connection and try again.', 'coco-form-lite'),
            'mailWarning' => Submit::mail_warning(),
            'close'       => __('Close', 'coco-form-lite'),
        ]);
    }

    /**
     * Some sites strip «?ver=» from asset URLs (a «remove query strings» setting; a query-cache plugin cuts
     * everything from «?ver=» on, at priority 15). The URL then stays the same across plugin updates and a CDN or a
     * browser keeps serving the old script: there 1.3.0's fallback never ran, Cloudflare still had 1.1.0's file. Our
     * own parameter, added last, carries the version and the file's modification time, so every upload is a new URL.
     */
    public static function cache_busted(string $src, string $handle, string $asset, string $ours = 'coco-form-lite'): string
    {
        if ($handle !== $ours || $src === '') {
            return $src;
        }
        $file  = plugin_dir_path(__DIR__) . 'assets/' . self::file($asset);
        $stamp = VERSION . (is_file($file) ? '.' . (string) filemtime($file) : '');

        return add_query_arg('cfl', $stamp, $src);
    }

    /**
     * Per-request config. Printed once — the previous build emitted the same
     * JSON twice, as `window.cocoFormsConfig` and again inside the IIFE.
     */
    public function print_config(): void
    {
        static $printed = [];

        $pending = array_diff_key(self::$forms_on_page, $printed);
        if ($pending === []) {
            return;
        }

        $printed += $pending;
        $json = wp_json_encode($pending);

        // wp_add_inline_script() only reaches the page if the handle has not
        // been printed yet. Once it has, merge into the existing global and
        // re-run init instead.
        if (wp_script_is('coco-form-lite', 'done')) {
            printf(
                '<script id="coco-form-lite-config-late">window.cocoFormsConfig=Object.assign(window.cocoFormsConfig||{},%s);window.CocoForms&&window.CocoForms.init();</script>',
                $json // phpcs:ignore WordPress.Security.EscapeOutput -- wp_json_encode output.
            );
            return;
        }

        wp_add_inline_script('coco-form-lite', 'window.cocoFormsConfig=Object.assign(window.cocoFormsConfig||{},' . $json . ');', 'before');
    }

    /**
     * Hand back a fresh submit nonce.
     *
     * Safe to expose: a nonce is not a secret, and anyone can obtain one by
     * loading the page. It exists so a visitor on a page cached for longer than
     * the 24h nonce lifetime is not told to reload. It deliberately does NOT
     * reissue the signed timestamp — that would hand bots a way to reset the
     * minimum-fill-time check.
     */
    public function refresh_nonce(): void
    {
        $form_id = isset($_POST['form_id']) ? (int) $_POST['form_id'] : 0;

        if ($form_id <= 0 || get_post_type($form_id) !== 'coco_form') {
            wp_send_json_error(['message' => __('Unknown form.', 'coco-form-lite')]);
        }

        wp_send_json_success(['nonce' => wp_create_nonce('cfl_submit_' . $form_id)]);
    }
}
