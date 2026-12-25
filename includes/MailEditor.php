<?php
// includes/MailEditor.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/** The emails of a form on its edit screen: choosing a look, the reply to the visitor, and what both look like. See Mails. */
final class MailEditor
{
    public const PREVIEW_ACTION = 'cfl_mail_preview';

    public function hooks(): void
    {
        add_action('wp_ajax_' . self::PREVIEW_ACTION, [$this, 'handle_preview']);
    }

    /** @param callable(string):string $meta */
    public static function owner_controls(callable $meta, bool $new): void
    {
        $look = $meta(Mails::META['mail_look']);
        $look = in_array($look, Mails::LOOKS, true) ? $look : ($new ? 'card' : '');
        self::looks('mail_look', $look, __('How the email looks', 'coco-form-lite'), $new && $look !== '' ? [] : ['' => [__('As before', 'coco-form-lite'), __('The email this plugin has always sent. A theme can replace it.', 'coco-form-lite')]]);
        self::own_html('mail_html', $meta(Mails::META['mail_html']), '%%form_fields%% %%name%% %%subject%% %%site_name%% %%site_url%% %%entry_url%% %%date%% %%visitor_ip%%');
        self::preview_button('mail');
    }

    /** @param callable(string):string $meta */
    public static function reply_controls(callable $meta): void
    {
        $look = $meta(Mails::META['reply_look']);
        echo '<div class="cfl-mail-reply"><div class="cfl-row"><span class="cfl-label">' . esc_html__('Email to the visitor', 'coco-form-lite') . '</span><div><input type="hidden" name="reply_shown" value="1"><label><input type="checkbox" id="reply_on" name="reply_on" value="1" ' . checked('1', $meta(Mails::META['reply_on']), false) . '> ' . esc_html__('Tell them by email that their message arrived', 'coco-form-lite') . '</label>'
            . '<p class="description">' . esc_html__('To the address they wrote in the email field. Not for messages in the Spam folder, and at most once an hour to the same address, so nobody can use your form to bother others.', 'coco-form-lite') . '</p></div></div>';
        echo '<div class="cfl-mail-reply-more">';
        self::looks('reply_look', in_array($look, Mails::LOOKS, true) ? $look : 'letter', __('How it looks', 'coco-form-lite'), []);
        echo '<div class="cfl-row"><label class="cfl-label" for="reply_subject">' . esc_html__('Subject', 'coco-form-lite') . '</label><div><input type="text" id="reply_subject" name="reply_subject" value="' . esc_attr($meta(Mails::META['reply_subject'])) . '" placeholder="' . esc_attr(Mails::for_visitors([Mails::class, 'reply_subject'])) . '" class="regular-text" maxlength="200"></div></div>';
        echo '<div class="cfl-row"><label class="cfl-label" for="reply_text">' . esc_html__('Text', 'coco-form-lite') . '</label><div><textarea id="reply_text" name="reply_text" rows="7" class="large-text" placeholder="' . esc_attr(Mails::for_visitors([Mails::class, 'reply_text'])) . '" aria-describedby="reply_text-help">' . esc_textarea($meta(Mails::META['reply_text'])) . '</textarea>'
            . '<p class="description" id="reply_text-help">' . esc_html__('Empty: this standard text, in the site\'s language. %%name%% becomes their name. If they answer, it goes to the first address under «Send messages to», so they see that address.', 'coco-form-lite') . '</p></div></div>';
        self::own_html('reply_html', $meta(Mails::META['reply_html']), '%%text%% %%name%% %%subject%% %%site_name%% %%site_url%% %%date%%');
        self::preview_button('reply');
        echo '</div></div>';
    }

    /** @param array<string,array{0:string,1:string}> $first Cards before the three looks. */
    private static function looks(string $name, string $now, string $legend, array $first): void
    {
        echo '<fieldset class="cfl-choice cfl-mail-looks"><legend>' . esc_html($legend) . '</legend>';
        foreach ($first + [
            'letter' => [__('Letter', 'coco-form-lite'), __('Plain and personal, as if you wrote it yourself.', 'coco-form-lite')],
            'card'   => [__('Card', 'coco-form-lite'), __('With your icon and name on the form\'s colour.', 'coco-form-lite')],
            'custom' => [__('Own HTML', 'coco-form-lite'), __('For a designer: the whole email is yours.', 'coco-form-lite')],
        ] as $value => [$label, $help]) {
            printf(
                '<label class="cfl-choice-card cfl-mail-%2$s"><input type="radio" name="%1$s" value="%3$s" %4$s><span class="cfl-choice-art" aria-hidden="true"></span><strong>%5$s</strong><span>%6$s</span></label>',
                esc_attr($name),
                esc_attr($value === '' ? 'old' : $value),
                esc_attr($value),
                checked($now, $value, false),
                esc_html($label),
                esc_html($help)
            );
        }
        echo '</fieldset>';
    }

    private static function own_html(string $name, string $value, string $marks): void
    {
        echo '<div class="cfl-row cfl-mail-own"><label class="cfl-label" for="' . esc_attr($name) . '">' . esc_html__('HTML of the email', 'coco-form-lite') . '</label><div><textarea id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" rows="12" class="large-text code" spellcheck="false" aria-describedby="' . esc_attr($name) . '-help">' . esc_textarea($value) . '</textarea>'
            . '<p class="description" id="' . esc_attr($name) . '-help">' . esc_html__('These marks are filled in:', 'coco-form-lite') . ' <code>' . esc_html($marks) . '</code></p></div></div>';
    }

    private static function preview_button(string $kind): void
    {
        echo '<div class="cfl-row"><span class="cfl-label"></span><div><button type="button" class="button cfl-mail-show" data-kind="' . esc_attr($kind) . '" aria-expanded="false">' . esc_html__('Show the email', 'coco-form-lite') . '</button>'
            . '<div class="cfl-mail-preview" hidden><p class="cfl-mail-subject" role="status"></p><iframe title="' . esc_attr__('Preview of the email', 'coco-form-lite') . '" sandbox=""></iframe></div></div></div>';
    }

    /**
     * @param array<string,mixed> $in Unslashed request.
     * @param callable(string,mixed):mixed $put
     */
    public static function save(int $post_id, array $in, callable $put): void
    {
        foreach (Mails::META as $name => $key) {
            if (isset($in[str_starts_with($name, 'mail_') ? 'mail_look' : 'reply_shown'])) { // on the screen
                $put($key, Mails::clean($key, $in[$name] ?? ''));
            }
        }
    }

    /** Who may write any HTML in WordPress may here too; for others the tags of a post. */
    public static function clean_html(string $html): string
    {
        return mb_substr(current_user_can('unfiltered_html') ? Phrases::whole($html) : wp_kses_post($html), 0, 100000);
    }

    /** The email as it would be with what is on the screen now, and example answers. */
    public function handle_preview(): void
    {
        check_ajax_referer(self::PREVIEW_ACTION);
        $id = (int) ($_POST['form_id'] ?? 0);
        if (!current_user_can('edit_post', $id) || get_post_type($id) !== 'coco_form') {
            wp_send_json_error(null, 403);
        }

        $in     = wp_unslash($_POST);
        $str    = static fn(string $key): string => is_string($in[$key] ?? null) ? $in[$key] : '';
        $submit = new Submit();
        $fields = Submit::example_fields($id, 'ana@example.com');
        if ($str('kind') === 'reply') {
            [$subject, $html] = Mails::reply_mail($id, $fields, ['look' => $str('look'), 'html' => self::clean_html($str('html')), 'subject' => sanitize_text_field($str('subject')), 'text' => sanitize_textarea_field($str('text'))]);
        } else {
            [$subject, $html] = $submit->preview_mail($id, $fields, ['look' => $str('look'), 'html' => self::clean_html($str('html'))]);
        }
        wp_send_json_success(['subject' => $subject, 'html' => $html]);
    }
}
