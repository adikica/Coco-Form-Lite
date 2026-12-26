<?php
// includes/FormEditor.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * The screen a form is made on: fields with a live preview, where it shows, email, after sending, HTML.
 *
 * The form's HTML (`_cfl_form_html`) stays the one source of truth. The field list (assets/js/form-editor.js) reads it
 * and writes back into it, only when something is changed there, so a form written by hand keeps every class and
 * wrapper it has. Without the script all parts are plain inputs on one page, as before 1.5.0.
 */
final class FormEditor
{
    private const NONCE_FIELD  = 'cfl_form_meta_nonce';
    private const NONCE_ACTION = 'cfl_save_form_meta';
    private const PREVIEW      = 'cfl_preview';
    private const TEST_ACTION  = 'cfl_send_test';

    /** Input name => meta key, for the settings that are one line of text. */
    private const TEXT = [
        'email_subject'   => '_cfl_email_subject',
        'email_from'      => '_cfl_email_from',
        'upper_title'     => '_cfl_upper_title',
        'html_title'      => '_cfl_html_title',
        'html_subtitle'   => '_cfl_html_subtitle',
        'wrapper_class'   => '_cfl_wrapper_class',
        'redirect_to'     => '_cfl_redirect_to',
        'success_message' => '_cfl_success_message',
        'button_label'    => '_cfl_button_label',
        'reply_to'        => '_cfl_reply_to',
        'reply_to_field'  => '_cfl_reply_to_field',
        'open_label'      => '_cfl_open_label',
    ];

    public function hooks(): void
    {
        add_action('edit_form_after_title', [$this, 'render']);
        add_action('save_post_coco_form', [$this, 'save'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('template_redirect', [$this, 'preview'], -1); // before WordPress prepares its admin bar (0)
        add_action('wp_ajax_' . self::TEST_ACTION, [$this, 'handle_test']);
        add_filter('post_updated_messages', [$this, 'messages']);
    }

    /**
     * «Form saved» after a click on the button, not «Post updated».
     *
     * @param array<string,array<int,string|false>> $messages
     * @return array<string,array<int,string|false>>
     */
    public function messages(array $messages): array
    {
        $saved = __('Form saved.', 'coco-form-lite');
        $messages['coco_form'] = [0 => '', 1 => $saved, 4 => $saved, 6 => __('Form saved. Put it on a page now: see «Where it shows».', 'coco-form-lite'), 7 => $saved, 8 => $saved, 9 => $saved, 10 => __('Draft saved. Visitors do not see this form yet.', 'coco-form-lite')] + ($messages['post'] ?? []);

        return $messages;
    }

    /* ============================================================
     *   THE SCREEN
     * ============================================================ */

    public function enqueue(string $hook): void
    {
        $post = get_post();
        if (($hook !== 'post.php' && $hook !== 'post-new.php') || !$post || $post->post_type !== 'coco_form') {
            return;
        }

        wp_enqueue_media();
        Look::enqueue();
        $base = plugin_dir_url(__DIR__) . 'assets/';
        $dir  = plugin_dir_path(__DIR__) . 'assets/';
        wp_enqueue_style('cfl-form-editor', $base . 'css/form-editor.css', [], (string) filemtime($dir . 'css/form-editor.css'));
        wp_enqueue_script('cfl-form-editor', $base . 'js/form-editor.js', ['cfl-look'], (string) filemtime($dir . 'js/form-editor.js'), ['in_footer' => true]);
        wp_localize_script('cfl-form-editor', 'cflEditor', [
            'formId'     => $post->ID,
            'previewUrl' => add_query_arg([self::PREVIEW => $post->ID, '_wpnonce' => wp_create_nonce(self::PREVIEW . $post->ID)], home_url('/')),
            'mailNonce'  => wp_create_nonce(MailEditor::PREVIEW_ACTION),
            'testNonce'  => wp_create_nonce(self::TEST_ACTION),
            'adminEmail' => (string) get_option('admin_email'),
            'siteHost'   => preg_replace('/^www\./', '', (string) wp_parse_url(home_url(), PHP_URL_HOST)),
            'uploads'    => Settings::allowed_extensions() !== [],
            'ready'      => Language::ready_lists(),
            'language'   => Language::code(get_locale()), // the visitors', not the editor's
        ]);
    }

    public function render(\WP_Post $post): void
    {
        if ($post->post_type !== 'coco_form') {
            return;
        }

        $meta = static fn(string $key): string => is_array($value = get_post_meta($post->ID, $key, true))
            ? implode(', ', array_map('sanitize_email', $value))
            : (string) $value;
        $popup  = $meta('_cfl_display') === 'popup';
        $active = $meta('_cfl_is_active') === '1' || $post->post_status === 'auto-draft' || $meta('_cfl_form_html') === '';

        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);

        echo '<div id="cfl-editor" class="cfl-editor">';
        echo '<ul class="cfl-checks" id="cfl-checks" aria-label="' . esc_attr__('What this form still needs', 'coco-form-lite') . '" hidden></ul>';

        $tabs = [
            'fields' => __('Fields', 'coco-form-lite'),
            'look'   => __('Look', 'coco-form-lite'),
            'show'   => __('Where it shows', 'coco-form-lite'),
            'email'  => __('Email', 'coco-form-lite'),
            'after'  => __('After sending', 'coco-form-lite'),
            'html'   => __('HTML', 'coco-form-lite'),
        ];
        echo '<div class="cfl-tabs" role="tablist" hidden>';
        foreach ($tabs as $key => $label) {
            printf('<button type="button" role="tab" id="cfl-tab-%1$s" aria-controls="cfl-panel-%3$s" data-tab="%1$s">%2$s</button>', esc_attr($key), esc_html($label), esc_attr($key === 'look' ? 'fields' : $key)); // both stand next to the preview
        }
        echo '</div>';

        /* ---- Fields ---- */
        $this->panel_open('fields', $tabs['fields']);
        echo '<div class="cfl-build" hidden><div class="cfl-build-list" data-part="fields">';
        echo '<div id="cfl-start"></div><ol id="cfl-units" class="cfl-units"></ol><div id="cfl-add"></div></div>';
        echo '<div class="cfl-build-list" data-part="look"><p class="description">' . sprintf(
            /* translators: %s: link «Settings → Look» */
            esc_html__('Only for this form. What you do not change here follows %s.', 'coco-form-lite'),
            '<a href="' . esc_url(admin_url('admin.php?page=coco-form-lite-settings#look')) . '">' . esc_html__('Settings → Look', 'coco-form-lite') . '</a>'
        ) . '</p>';
        Look::controls(Look::form(get_post_meta($post->ID, Look::META, true)), Look::site());
        echo '</div><div class="cfl-build-preview"><div class="cfl-preview-bar"><strong>' . esc_html__('Preview', 'coco-form-lite') . '</strong>'
            . '<span role="group" aria-label="' . esc_attr__('Preview width', 'coco-form-lite') . '"><button type="button" class="button button-small" data-width="" aria-pressed="true">' . esc_html__('Wide', 'coco-form-lite') . '</button> '
            . '<button type="button" class="button button-small" data-width="375" aria-pressed="false">' . esc_html__('Phone', 'coco-form-lite') . '</button></span></div>';
        // No scripts and no sending inside: the preview only shows, whatever the HTML holds.
        echo '<iframe id="cfl-preview" title="' . esc_attr__('Preview of the form', 'coco-form-lite') . '" sandbox="allow-same-origin" class="is-loading"></iframe>';
        echo '<p class="description" id="cfl-preview-note">' . esc_html__('With your theme\'s styles. A section of a page can still change colours and widths.', 'coco-form-lite') . '</p></div></div>';
        echo '<noscript><p>' . esc_html__('The field list needs JavaScript. Without it, edit the HTML below.', 'coco-form-lite') . '</p></noscript>';
        $this->panel_close();

        /* ---- Where it shows ---- */
        $this->panel_open('show', $tabs['show']);
        echo '<fieldset class="cfl-choice"><legend>' . esc_html__('How visitors see it', 'coco-form-lite') . '</legend>';
        $this->choice('display', 'page', !$popup, __('In the page', 'coco-form-lite'), __('The form stands in the section where you put it.', 'coco-form-lite'));
        $this->choice('display', 'popup', $popup, __('Pop-up with a button', 'coco-form-lite'), __('The page shows a button; the form opens in a window on top.', 'coco-form-lite'));
        echo '</fieldset>';
        echo '<div class="cfl-popup-only">';
        $this->text('open_label', __('Text on the button that opens it', 'coco-form-lite'), $meta('_cfl_open_label'), '', 'text', __('Contact us', 'coco-form-lite'));
        echo '<p class="cfl-row description">' . sprintf(
            /* translators: %s: the address part, e.g. #cfl-form-12 */
            esc_html__('Any link or menu item to %s opens it too, on a page that has this form.', 'coco-form-lite'),
            '<code>#' . esc_html(FallbackPost::anchor($post->ID)) . '</code>'
        ) . '</p></div>';
        $shortcode = '[coco_form id="' . $post->ID . '"]';
        echo '<div class="cfl-row"><span class="cfl-label">' . esc_html__('Put it on a page', 'coco-form-lite') . '</span><div><code id="cfl-shortcode">' . esc_html($shortcode) . '</code> '
            . '<button type="button" class="button button-small cfl-copy-btn" data-code="' . esc_attr($shortcode) . '">' . esc_html__('Copy', 'coco-form-lite') . '</button>'
            . '<p class="description">' . esc_html__('Paste it into a page, or add the block «Coco Form» in the page editor.', 'coco-form-lite') . '</p></div></div>';
        $this->text('html_title', __('Title above the form', 'coco-form-lite'), $meta('_cfl_html_title'), __('In a pop-up it is the title of the window.', 'coco-form-lite'));
        $this->text('html_subtitle', __('Line below the title', 'coco-form-lite'), $meta('_cfl_html_subtitle'));
        $this->text('upper_title', __('Small line above the title', 'coco-form-lite'), $meta('_cfl_upper_title'));
        echo '<div class="cfl-row"><label class="cfl-label" for="upper_title_icon">' . esc_html__('Icon', 'coco-form-lite') . '</label><div><input type="url" id="upper_title_icon" name="upper_title_icon" value="' . esc_attr($meta('_cfl_upper_title_icon')) . '" class="regular-text"> '
            . '<button type="button" class="button" id="cfl-pick-icon">' . esc_html__('Choose an image', 'coco-form-lite') . '</button></div></div>';
        $this->text('wrapper_class', __('CSS class of the box', 'coco-form-lite'), $meta('_cfl_wrapper_class'), __('For your theme\'s designer.', 'coco-form-lite'));
        $this->panel_close();

        /* ---- Email ---- */
        $this->panel_open('email', $tabs['email']);
        echo '<div class="cfl-row"><span class="cfl-label">' . esc_html__('Status', 'coco-form-lite') . '</span><label><input type="checkbox" id="is_active" name="is_active" value="1" ' . checked($active, true, false) . '> ' . esc_html__('Visitors can see and send this form', 'coco-form-lite') . '</label></div>';
        $this->text('email_to', __('Send messages to', 'coco-form-lite'), $meta('_cfl_email_to'), sprintf(
            /* translators: %s: email address */
            __('Several addresses: with a comma between them. Empty: %s.', 'coco-form-lite'),
            (string) get_option('admin_email')
        ));
        $this->text('email_subject', __('Subject', 'coco-form-lite'), $meta('_cfl_email_subject'), '', 'text', sprintf(
            /* translators: %s: form title */
            __('New submission: %s', 'coco-form-lite'),
            $post->post_title
        ));
        $this->text('reply_to_field', __('Reply goes to the address in the field', 'coco-form-lite'), $meta('_cfl_reply_to_field'), __('The field\'s name, for example email. Empty: the first email field of the form.', 'coco-form-lite'));
        echo '<div class="cfl-row"><span class="cfl-label">' . esc_html__('Files', 'coco-form-lite') . '</span><label><input type="checkbox" name="attach_uploads" value="1" ' . checked('1', $meta('_cfl_attach_uploads'), false) . '> ' . esc_html__('Attach the visitor\'s files to the email', 'coco-form-lite') . '</label></div>';
        if (AiCheck::provider() !== '') {
            echo '<div class="cfl-row"><span class="cfl-label">' . esc_html__('AI check', 'coco-form-lite') . '</span><div><input type="hidden" name="ai_shown" value="1"><label><input type="checkbox" name="ai_check" value="1" ' . checked($meta(AiCheck::META_OFF) !== '1', true, false) . '> ' . esc_html__('Messages of this form are read by the AI service too', 'coco-form-lite') . '</label>'
                . '<p class="description">' . esc_html__('Switch it off for a form that asks for health or other private matters.', 'coco-form-lite') . '</p></div></div>';
        }
        if (current_user_can('manage_options')) { // an editor may change the form, but not send mail from here (handle_test)
            echo '<div class="cfl-row"><label class="cfl-label" for="cfl-test-to">' . esc_html__('Send me a test', 'coco-form-lite') . '</label><div><input type="email" id="cfl-test-to" value="' . esc_attr(wp_get_current_user()->user_email) . '" class="regular-text"> '
                . '<button type="button" class="button" id="cfl-test-send">' . esc_html__('Send the test', 'coco-form-lite') . '</button> <span id="cfl-test-result" role="status" aria-live="polite"></span>'
                . '<p class="description">' . esc_html__('Sends the saved form\'s email with example answers to this address only. Nothing is stored.', 'coco-form-lite') . '</p></div></div>';
        }
        MailEditor::owner_controls($meta, $meta('_cfl_form_html') === '');
        echo '<details class="cfl-more"><summary>' . esc_html__('More about the email', 'coco-form-lite') . '</summary>';
        $this->text('email_cc', __('Copy to (Cc)', 'coco-form-lite'), $meta('_cfl_email_cc'));
        $this->text('email_bcc', __('Hidden copy to (Bcc)', 'coco-form-lite'), $meta('_cfl_email_bcc'));
        $this->text('email_from', __('Sender address', 'coco-form-lite'), $meta('_cfl_email_from'), sprintf(
            /* translators: %s: domain */
            __('Use an address of this site (…@%s) or leave it empty: mail services often refuse other senders.', 'coco-form-lite'),
            preg_replace('/^www\./', '', (string) wp_parse_url(home_url(), PHP_URL_HOST))
        ), 'email');
        $this->text('reply_to', __('Reply goes to a fixed address', 'coco-form-lite'), $meta('_cfl_reply_to'));
        echo '<div class="cfl-row"><label class="cfl-label" for="additional_headers">' . esc_html__('Email headers (old field)', 'coco-form-lite') . '</label><div><textarea id="additional_headers" name="additional_headers" rows="2" class="large-text code">' . esc_textarea($meta('_cfl_additional_headers')) . '</textarea></div></div>';
        echo '</details>';
        $this->panel_close();

        /* ---- After sending ---- */
        $this->panel_open('after', $tabs['after']);
        $this->text('success_message', __('Message the visitor sees', 'coco-form-lite'), $meta('_cfl_success_message'), '', 'text', __('Thank you — your message has been sent.', 'coco-form-lite'));
        $this->text('redirect_to', __('Or open another page', 'coco-form-lite'), $meta('_cfl_redirect_to'), __('Full address, for example of a thank-you page. Empty: the message is shown in place.', 'coco-form-lite'), 'url');
        MailEditor::reply_controls($meta);
        $this->panel_close();

        /* ---- HTML ---- */
        $this->panel_open('html', $tabs['html']);
        echo '<p class="description">' . esc_html__('The same form as HTML, for people who know it. What you change here shows in «Fields», and the other way round. Every input needs its own name.', 'coco-form-lite') . '</p>';
        echo '<label class="screen-reader-text" for="form_html">' . esc_html__('Form HTML', 'coco-form-lite') . '</label>';
        echo '<textarea id="form_html" name="form_html" rows="20" class="large-text code" spellcheck="false">' . esc_textarea($meta('_cfl_form_html')) . '</textarea>';
        echo '<input type="hidden" id="button_label" name="button_label" value="' . esc_attr($meta('_cfl_button_label')) . '">';
        $this->panel_close();

        echo '</div>';
    }

    private function panel_open(string $key, string $title): void
    {
        printf('<section class="cfl-panel" id="cfl-panel-%1$s" data-panel="%1$s" role="tabpanel" aria-labelledby="cfl-tab-%1$s"><h2 class="cfl-panel-title">%2$s</h2>', esc_attr($key), esc_html($title));
    }

    private function panel_close(): void
    {
        echo '</section>';
    }

    private function text(string $name, string $label, string $value, string $help = '', string $type = 'text', string $placeholder = ''): void
    {
        printf(
            '<div class="cfl-row"><label class="cfl-label" for="%1$s">%2$s</label><div><input type="%3$s" id="%1$s" name="%1$s" value="%4$s" placeholder="%5$s" class="regular-text"%6$s>%7$s</div></div>',
            esc_attr($name),
            esc_html($label),
            esc_attr($type),
            esc_attr($value),
            esc_attr($placeholder),
            $help !== '' ? ' aria-describedby="' . esc_attr($name) . '-help"' : '',
            $help !== '' ? '<p class="description" id="' . esc_attr($name) . '-help">' . esc_html($help) . '</p>' : '' // phpcs:ignore WordPress.Security.EscapeOutput -- escaped here.
        );
    }

    private function choice(string $name, string $value, bool $on, string $label, string $help): void
    {
        printf(
            '<label class="cfl-choice-card cfl-choice-%2$s"><input type="radio" name="%1$s" value="%2$s" %3$s><span class="cfl-choice-art" aria-hidden="true"></span><strong>%4$s</strong><span>%5$s</span></label>',
            esc_attr($name),
            esc_attr($value),
            checked($on, true, false),
            esc_html($label),
            esc_html($help)
        );
    }

    /* ============================================================
     *   SAVING
     * ============================================================ */

    public function save(int $post_id, \WP_Post $post): void
    {
        if (!isset($_POST[self::NONCE_FIELD]) || !wp_verify_nonce(sanitize_text_field((string) wp_unslash($_POST[self::NONCE_FIELD])), self::NONCE_ACTION)) {
            return;
        }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $post_id)) {
            return;
        }

        $in  = wp_unslash($_POST);
        $str = static fn(string $key): string => is_string($in[$key] ?? null) ? $in[$key] : '';
        $put = static fn(string $key, mixed $value): int|bool => update_post_meta($post_id, $key, wp_slash($value));

        $put('_cfl_is_active', isset($in['is_active']) ? '1' : '0');
        $put('_cfl_attach_uploads', isset($in['attach_uploads']) ? '1' : '0');
        $put('_cfl_display', $str('display') === 'popup' ? 'popup' : 'page');
        if (isset($in['ai_shown'])) { // the switch is on the screen only while a service is chosen
            isset($in['ai_check']) ? delete_post_meta($post_id, AiCheck::META_OFF) : $put(AiCheck::META_OFF, '1');
        }
        if (isset($in['look_style'])) {
            $own = Look::own_from($in);
            $own === [] ? delete_post_meta($post_id, Look::META) : $put(Look::META, $own);
        }

        MailEditor::save($post_id, $in, $put);

        $cc  = AdminMenu::normalize_email_list($str('email_cc'));
        $bcc = AdminMenu::normalize_email_list($str('email_bcc'));
        $put('_cfl_email_to', implode(', ', AdminMenu::normalize_email_list($str('email_to'))));
        $put('_cfl_email_cc', $cc);
        $put('_cfl_email_bcc', $bcc);

        // The old headers field repeats Cc and Bcc for a site that goes back to an older version. Take our own lines
        // out first: before 1.5.0 every save added them once more.
        $own  = array_filter([$cc !== [] ? 'Cc: ' . implode(', ', $cc) : '', $bcc !== [] ? 'Bcc: ' . implode(', ', $bcc) : '']);
        $rest = array_filter(Phrases::lines($str('additional_headers')), static fn(string $line): bool => !preg_match('/^b?cc\s*:/i', $line) || ($cc === [] && $bcc === []));
        $put('_cfl_additional_headers', implode("\n", [...$rest, ...$own]));

        foreach (self::TEXT as $name => $key) {
            if (isset($in[$name])) {
                $put($key, sanitize_text_field($str($name)));
            }
        }
        if (isset($in['upper_title_icon'])) {
            $put('_cfl_upper_title_icon', esc_url_raw($str('upper_title_icon')));
        }
        if (isset($in['form_html'])) {
            // The allow-list is shared with the JSON importer. wp_kses() must see the real markup, not escaped quotes.
            $put('_cfl_form_html', wp_kses($str('form_html'), AdminMenu::allowed_form_html()));
        }
    }

    /* ============================================================
     *   PREVIEW
     * ============================================================ */

    /** An empty page with the theme's styles and the form in it. The editor fills in what is not saved yet. */
    public function preview(): void
    {
        $id = (int) ($_GET[self::PREVIEW] ?? 0);
        if ($id <= 0) {
            return;
        }
        if (!current_user_can('edit_post', $id) || get_post_type($id) !== 'coco_form' || !wp_verify_nonce(sanitize_text_field((string) wp_unslash($_GET['_wpnonce'] ?? '')), self::PREVIEW . $id)) {
            wp_die(esc_html__('This preview is not available.', 'coco-form-lite'), '', ['response' => 403]);
        }

        self::preview_page((new Shortcode())->preview($id)); // built before wp_head(): it enqueues the styles
    }

    /** An empty page of the theme with this form in it, for a frame in wp-admin. Call it on template_redirect before 0. */
    public static function preview_page(string $form): never
    {
        show_admin_bar(false);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Frame-Options: SAMEORIGIN');
        status_header(200);

        echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><meta name="viewport" content="width=device-width, initial-scale=1">'; // phpcs:ignore WordPress.Security.EscapeOutput
        wp_head();
        echo '</head><body class="' . esc_attr(implode(' ', get_body_class('cfl-preview-page'))) . '"><main style="padding:24px 16px;">' . $form . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput -- every caller escapes.
        wp_footer();
        echo '</body></html>';
        exit;
    }

    /* ============================================================
     *   TEST EMAIL
     * ============================================================ */

    public function handle_test(): void
    {
        check_ajax_referer(self::TEST_ACTION);
        $id = (int) ($_POST['form_id'] ?? 0);
        $to = sanitize_email((string) wp_unslash($_POST['to'] ?? ''));
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $id) || get_post_type($id) !== 'coco_form') {
            wp_send_json_error(['text' => __('You are not allowed to do this.', 'coco-form-lite')], 403);
        }
        if (!is_email($to)) {
            wp_send_json_error(['text' => __('Please enter an email address.', 'coco-form-lite')]);
        }

        $why = '';
        $see = static function (\WP_Error $error) use (&$why): void { $why = $error->get_error_message(); };
        add_action('wp_mail_failed', $see);
        $submit = new Submit();
        $sent   = $submit->send_test($id, $to);
        if ($sent && get_post_meta($id, Mails::META['reply_on'], true) === '1') { // both, as a visitor's message sends them
            $fields = Submit::example_fields($id, $to);
            $sent   = Mails::send_reply($id, $fields, $to, $submit->get_email_config($id, $fields)['from']);
        }
        remove_action('wp_mail_failed', $see);

        if (!$sent) {
            wp_send_json_error(['text' => __('The server could not send it.', 'coco-form-lite') . ($why !== '' ? ' ' . $why : '')]);
        }
        /* translators: %s: email address */
        wp_send_json_success(['text' => sprintf(__('Handed to the mail server for %s. If it is not there in a few minutes, look in the spam folder, then check the site\'s SMTP settings.', 'coco-form-lite'), $to)]);
    }
}
