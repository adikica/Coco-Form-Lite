<?php
// includes/Mails.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * How the two emails of a form look: the one to the site's owner, and the reply to the visitor (off until switched on).
 *
 * Looks: «letter» reads as if a person wrote it, «card» has a head in the form's colour, «custom» is the form's own HTML.
 * An owner's mail without a look is the template of before 1.7.0 (templates/mail-template.html or the theme's copy).
 *
 * The reply goes to an address nobody has checked: whoever fills in a stranger's address makes this site write to them.
 * So it is sent only for a message that passed every check, once per message, once an hour per form and address, at most
 * 30 an hour; and nothing of what the visitor wrote is in it except a name that looks like one.
 */
final class Mails
{
    public const LOOKS = ['letter', 'card', 'custom'];

    /** Field of the editor => post meta. */
    public const META = [
        'mail_look'     => '_cfl_mail_look',
        'mail_html'     => '_cfl_mail_html',
        'reply_on'      => '_cfl_reply_on',
        'reply_look'    => '_cfl_reply_look',
        'reply_subject' => '_cfl_reply_subject',
        'reply_text'    => '_cfl_reply_text',
        'reply_html'    => '_cfl_reply_html',
    ];

    private const PER_HOUR = 30;

    /** The words of a question for a name. One that is in none of these lists makes it another question: «Project name». */
    private const NAME_FULL    = ['first', 'given', 'full', 'fname', 'firstname', 'fullname', 'forename', 'vor', 'vorname', 'vornamen', 'emri', 'emer', 'nome', 'nominativo', 'prenom', 'prenoms', 'nombre', 'nombres'];
    private const NAME         = ['name', 'names', 'nom'];
    private const NAME_LAST    = ['surname', 'lastname', 'lname', 'mbiemri', 'mbiemer', 'cognome', 'nachname', 'familienname', 'zuname', 'apellido', 'apellidos'];
    private const NAME_LAST_OF = ['last', 'family', 'famille', 'familjes', 'sur'];
    private const NAME_AROUND  = ['your', 'yours', 'what', 'is', 'the', 'of', 'and', 'please', 'enter', 'write', 'here', 'dhe', 'juaj', 'tuaj', 'plote', 'il', 'lo', 'suo', 'tuo', 'vostro', 'completo', 'complet', 'complete', 'et', 'votre', 'de', 'la', 'su', 'sus', 'tu', 'und', 'ihr', 'ihre', 'vollstandiger', 'required', 'optional', 'pflichtfeld', 'erforderlich', 'obbligatorio', 'facoltativo', 'obligatoire', 'facultatif', 'obligatorio', 'opcional', 'detyrueshme', 'opsionale', 'contact', 'customer', 'client', 'guest', 'form', 'field', 'input', 'text', 'cfl'];
    private const NOT_A_PERSON = ['company', 'business', 'firm', 'firma', 'kompani', 'kompania', 'kompanise', 'biznesi', 'biznesit', 'azienda', 'ditta', 'societa', 'entreprise', 'societe', 'empresa', 'unternehmen', 'organisation', 'organization'];

    /** One value for storing, from the editor or an imported file. */
    public static function clean(string $key, mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return match ($key) {
            self::META['mail_look']     => in_array($value, self::LOOKS, true) ? $value : '',
            self::META['reply_look']    => in_array($value, self::LOOKS, true) ? $value : 'letter',
            self::META['reply_on']      => $value === '1' ? '1' : '0',
            self::META['reply_subject'] => mb_substr(sanitize_text_field($value), 0, 200),
            self::META['reply_text']    => mb_substr(sanitize_textarea_field($value), 0, 5000),
            default                     => MailEditor::clean_html($value),
        };
    }

    /* ============================================================
     *   TO THE OWNER
     * ============================================================ */

    /**
     * @param array<string|int,mixed> $fields
     * @param array{subject:string,files:string,ip:string,entry:string} $about files: ready HTML
     * @param array<string,string>|null $with Look and HTML not saved yet (the preview).
     * @return string|null null: the form has no look of its own
     */
    public static function owner(int $form_id, array $fields, array $about, ?array $with = null): ?string
    {
        $look = $with['look'] ?? (string) get_post_meta($form_id, self::META['mail_look'], true);
        $html = $with['html'] ?? (string) get_post_meta($form_id, self::META['mail_html'], true);
        if (!in_array($look, self::LOOKS, true) || ($look === 'custom' && trim($html) === '')) {
            return null;
        }

        $spec = FreeText::spec($form_id);
        $rows = [];
        $long = '';
        foreach ($fields as $name => $value) {
            $value = trim(is_array($value) ? implode(', ', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : ''));
            if ($value === '' || in_array($name, Validator::RESERVED, true)) {
                continue;
            }
            $label = trim(wp_strip_all_tags((string) ($spec[$name]['label'] ?? '')), " \t\n*:") ?: Validator::humanize((string) $name);
            $rows[] = [$label, nl2br(esc_html($value)), ($spec[$name]['type'] ?? '') === 'textarea'];
            $long   = $long ?: (($spec[$name]['type'] ?? '') === 'textarea' ? $value : '');
        }

        /* translators: %s: form title */
        $intro = sprintf(__('New message from the form «%s»', 'coco-form-lite'), get_the_title($form_id));
        $foot  = array_filter([
            $about['entry'] !== '' ? '<a href="' . esc_url($about['entry']) . '" style="color:inherit;">' . esc_html__('Open it in WordPress', 'coco-form-lite') . '</a>' : '',
            esc_html((string) wp_date(get_option('date_format') . ' ' . get_option('time_format'))),
            $about['ip'] !== '' ? esc_html('IP ' . $about['ip']) : '',
        ]);

        return self::build($look, $html, [
            'subject' => $about['subject'],
            'peek'    => $long !== '' ? $long : implode(', ', array_map(static fn(array $row): string => wp_strip_all_tags($row[1]), $rows)),
            'intro'   => '<p style="margin:0 0 20px;font-weight:bold;">' . esc_html($intro) . '</p>',
            'rows'    => $rows,
            'files'   => $about['files'],
            'foot'    => implode(' &middot; ', $foot),
            'ip'      => $about['ip'],
            'entry'   => $about['entry'],
            'name'    => self::first_name($fields, $spec),
            'text'    => '',
            'accent'  => self::accent($form_id),
        ]);
    }

    /* ============================================================
     *   TO THE VISITOR
     * ============================================================ */

    /** After the message went to the owner. Never throws: a reply that fails must not change what the visitor reads. */
    public static function reply(int $form_id, int $entry_id, array $fields, string $from): void
    {
        // An old message sent again after days: «we received your message» would only puzzle them.
        if (get_post_meta($form_id, self::META['reply_on'], true) !== '1' || $entry_id <= 0 || time() - (int) get_post_time('U', true, $entry_id) > 3 * DAY_IN_SECONDS) {
            return;
        }

        $to = self::visitor_address($form_id, $fields);
        // Noted before: if sending dies half way, «Send again» must not write to the visitor twice.
        if ($to === '' || get_post_meta($entry_id, '_cfl_replied', true) !== '' || !add_post_meta($entry_id, '_cfl_replied', '0', true)) {
            return;
        }
        if (!self::may_write_to($form_id, $to)) {
            delete_post_meta($entry_id, '_cfl_replied');
            return;
        }
        update_post_meta($entry_id, '_cfl_replied', self::send_reply($form_id, $fields, $to, $from) ? '1' : 'failed');
    }

    /** @param array<string|int,mixed> $fields */
    public static function send_reply(int $form_id, array $fields, string $to, string $from): bool
    {
        [$subject, $html] = self::reply_mail($form_id, $fields);
        $submit  = new Submit();
        $headers = $submit->build_headers($from, [], [], $submit->get_email_config($form_id, $fields)['to'][0] ?? null);
        array_push($headers, 'Auto-Submitted: auto-replied', 'X-Auto-Response-Suppress: All'); // two robots must not answer each other

        try {
            return (bool) wp_mail($to, $subject, $html, $headers);
        } catch (\Throwable) { // some SMTP plugins throw
            return false;
        }
    }

    /**
     * @param array<string|int,mixed> $fields
     * @param array<string,string>|null $with Values not saved yet (the preview): look, html, subject, text.
     * @return array{0:string,1:string} subject, HTML
     */
    public static function reply_mail(int $form_id, array $fields, ?array $with = null): array
    {
        return self::for_visitors(static fn(): array => self::reply_parts($form_id, $fields, $with));
    }

    /**
     * In wp-admin WordPress speaks the language of whoever is logged in. What a visitor gets because somebody pressed
     * «Not spam» there is in the site's. A visitor's own message comes through admin-ajax.php, wp-admin as well: only the
     * language of a profile gives way, not one that a language plugin has set for their page.
     *
     * @template T
     * @param callable():T $do
     * @return T
     */
    public static function for_visitors(callable $do): mixed
    {
        $site = get_locale();
        $now  = determine_locale();
        if (!is_admin() || $now === $site || $now !== get_user_locale()) {
            return $do();
        }

        $switched = switch_to_locale($site);
        $say      = static fn(): string => $site; // WordPress refuses a language whose files it does not have; we have ours
        if (!$switched) {
            add_filter('determine_locale', $say, 99);
        }
        try {
            return $do();
        } finally {
            $switched ? restore_previous_locale() : remove_filter('determine_locale', $say, 99);
        }
    }

    /** @return array{0:string,1:string} */
    private static function reply_parts(int $form_id, array $fields, ?array $with): array
    {
        $get  = static fn(string $key): string => $with[$key] ?? (string) get_post_meta($form_id, self::META['reply_' . $key], true);
        $name = self::first_name($fields, FreeText::spec($form_id));
        $look = in_array($get('look'), self::LOOKS, true) ? $get('look') : 'letter';
        $html = $get('html');
        if ($look === 'custom' && trim($html) === '') {
            $look = 'letter';
        }

        $text = trim($get('text')) !== '' ? $get('text') : self::reply_text();
        $text = self::name_in($text, $name);
        $subject = trim($get('subject')) !== '' ? trim($get('subject')) : self::reply_subject();
        $subject = str_replace(["\r", "\n"], ' ', self::name_in($subject, $name));

        return [$subject, self::build($look, $html, [
            'subject' => $subject,
            'peek'    => $text,
            'intro'   => '',
            'rows'    => [],
            'files'   => '',
            'foot'    => '',
            'ip'      => '',
            'entry'   => '',
            'name'    => $name,
            'text'    => $text,
            'accent'  => self::accent($form_id),
        ])];
    }

    /** The plugin's own words, in the language of the page; for wp-admin see for_visitors(). */
    public static function reply_subject(): string
    {
        return __('We received your message', 'coco-form-lite');
    }

    public static function reply_text(): string
    {
        return __('Hello', 'coco-form-lite') . " %%name%%,\n\n" . __('Thank you for your message. We have received it and will answer you soon.', 'coco-form-lite') . "\n\n" . wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    private static function name_in(string $text, string $name): string
    {
        if ($name !== '') {
            return str_replace('%%name%%', $name, $text);
        }

        return (string) preg_replace(['/^\h*%%name%%[\h,]*/mu', '/\h*%%name%%/u'], '', $text); // with its gap: «Hello ,»
    }

    /** @param array<string|int,mixed> $fields */
    public static function visitor_address(int $form_id, array $fields): string
    {
        $spec  = FreeText::spec($form_id);
        $named = (string) get_post_meta($form_id, '_cfl_reply_to_field', true);
        foreach ($named !== '' ? [$named] : array_keys($fields) as $name) {
            $value = is_string($fields[$name] ?? null) ? trim($fields[$name]) : '';
            if (($spec[$name]['type'] ?? '') === 'email' && is_email($value) === $value && !preg_match('/[\r\n,;]/', $value)) {
                return $value;
            }
        }

        return '';
    }

    /** Once an hour per address and form, and never more than PER_HOUR from the whole site. */
    private static function may_write_to(int $form_id, string $to): bool
    {
        $key = 'cfl_reply_' . md5($form_id . '|' . strtolower($to));
        if (get_transient($key)) {
            return false;
        }

        $hour  = gmdate('Y-m-d H');
        $count = get_option('coco_form_lite_replies', []);
        $sent  = is_array($count) && ($count['hour'] ?? '') === $hour ? (int) ($count['sent'] ?? 0) : 0;
        if ($sent >= (int) apply_filters('cfl_replies_per_hour', self::PER_HOUR)) {
            return false;
        }
        update_option('coco_form_lite_replies', ['hour' => $hour, 'sent' => $sent + 1], false);
        set_transient($key, 1, HOUR_IN_SECONDS);

        return true;
    }

    /**
     * What the visitor gave as name, when it can only be one: letters, at most 40 and four words. Anything else would be
     * a stranger's words in a mail of this site.
     *
     * @param array<string|int,mixed>           $fields
     * @param array<string,array<string,mixed>> $spec
     */
    private static function first_name(array $fields, array $spec): string
    {
        $found = ['', 0];
        foreach ($fields as $key => $value) {
            if (!is_string($value) || ($spec[$key]['type'] ?? 'text') !== 'text') {
                continue;
            }
            $asks = [self::asks_name((string) ($spec[$key]['label'] ?? '')), self::asks_name((string) $key)];
            if (min($asks) >= 0 && max($asks) > $found[1]) { // «Nom» is the last name where «Prénom» stands beside it
                $found = [$value, max($asks)];
            }
        }
        $value = trim((string) preg_replace('/\s+/u', ' ', $found[0]));

        return mb_strlen($value) <= 40 && preg_match("/^\p{L}[\p{L}\p{M}.'’-]*(?: [\p{L}\p{M}.'’-]+){0,3}$/u", $value) && !preg_match('/\.\p{L}{2,}/u', $value) ? $value : '';
    }

    /** What a label or a field's key asks for: 2 the first or the whole name, 1 «name», 0 nothing we know, -1 not that. */
    private static function asks_name(string $text): int
    {
        $words = array_filter(preg_split('/[^\p{L}]+/u', Phrases::plain(wp_strip_all_tags($text))) ?: [], static fn(string $word): bool => mb_strlen($word) > 1);
        $has   = static fn(array $list): bool => array_intersect($words, $list) !== [];
        if ($has(self::NOT_A_PERSON)) {
            return -1;
        }
        if (!$has([...self::NAME_FULL, ...self::NAME, ...self::NAME_LAST])) {
            return 0;
        }
        if (array_diff($words, self::NAME_FULL, self::NAME, self::NAME_LAST, self::NAME_LAST_OF, self::NAME_AROUND) !== []) {
            return -1;
        }
        if ($has(self::NAME_FULL)) {
            return 2;
        }

        return $has(self::NAME) && !$has(self::NAME_LAST_OF) ? ($has(self::NAME_LAST) ? 2 : 1) : -1;
    }

    /* ============================================================
     *   THE LOOKS
     * ============================================================ */

    /** @param array<string,mixed> $d */
    private static function build(string $look, string $html, array $d): string
    {
        if ($look === 'custom') {
            return strtr($d['name'] === '' ? self::name_in($html, '') : $html, [
                '%%subject%%'     => esc_html($d['subject']),
                '%%text%%'        => nl2br(esc_html($d['text'])),
                '%%name%%'        => esc_html($d['name']),
                '%%form_fields%%' => self::rows($d['rows'], false) . $d['files'],
                '%%site_url%%'    => esc_url(home_url('/')),
                '%%site_name%%'   => esc_html(self::site_name()),
                '%%visitor_ip%%'  => esc_html($d['ip']),
                '%%entry_url%%'   => esc_url($d['entry']),
                '%%date%%'        => esc_html((string) wp_date(get_option('date_format') . ' ' . get_option('time_format'))),
            ]);
        }

        $text = esc_html(trim(str_replace("\r\n", "\n", $d['text'])));
        $text = $text !== '' ? '<p style="margin:0 0 20px;">' . implode('</p><p style="margin:0 0 20px;">', array_map(static fn(string $part): string => str_replace("\n", '<br>', $part), preg_split('/\n\s*\n/', $text) ?: [])) . '</p>' : '';
        $body = $d['intro'] . $text . self::rows($d['rows'], $look === 'card') . $d['files'];
        $foot = $d['foot'] !== '' ? $d['foot'] : '<a href="' . esc_url(home_url('/')) . '" style="color:inherit;">' . esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)) . '</a>';
        $font = 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.6;color:#1f2328;';

        // The first words in the list of mails, and room after them, or the client shows the footer there.
        $peek = mb_substr(trim((string) preg_replace('/\s+/u', ' ', Phrases::whole((string) $d['peek']))), 0, 110);
        $peek = '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">' . esc_html($peek) . str_repeat('&#847;&zwnj;&nbsp;', 40) . '</div>';

        if ($look === 'letter') {
            $inner = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;"><tr><td style="padding:24px 20px;' . $font . '">' . $body
                . '<p style="margin:28px 0 0;padding-top:14px;border-top:1px solid #d8dee4;font-size:13px;color:#59636e;">' . $foot . '</p></td></tr></table>';

            return self::page($d['subject'], '#ffffff', $peek . $inner);
        }

        $on   = self::text_on($d['accent']);
        $head = self::logo() . '<span style="vertical-align:middle;">' . esc_html(self::site_name()) . '</span>';
        $card = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;margin:0 auto;"><tr><td bgcolor="' . $d['accent'] . '" style="padding:20px 28px;background:' . $d['accent'] . ';border-radius:12px 12px 0 0;' . $font . 'font-size:17px;font-weight:bold;color:' . $on . ';">' . $head
            . '</td></tr><tr><td bgcolor="#ffffff" style="padding:28px;background:#ffffff;border-radius:0 0 12px 12px;' . $font . '">' . $body . '</td></tr>'
            . '<tr><td align="center" style="padding:18px 28px;' . $font . 'font-size:13px;color:#59636e;">' . $foot . '</td></tr></table>';

        return self::page($d['subject'], '#eef1f4', $peek . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%"><tr><td align="center" style="padding:28px 12px;">' . $card . '</td></tr></table>');
    }

    /** @param array<int,array{0:string,1:string,2:bool}> $rows label, HTML of the answer, whether it is a long text */
    private static function rows(array $rows, bool $lines): string
    {
        $html = '';
        foreach ($rows as $i => [$label, $value]) {
            $line  = $lines && $i > 0 ? 'border-top:1px solid #e6eaee;' : '';
            $html .= '<tr><td style="padding:' . ($lines ? '12px 0' : '0 0 14px') . ';' . $line . '"><span style="display:block;font-size:13px;color:#59636e;">' . esc_html($label) . '</span><span style="word-break:break-word;">' . $value . '</span></td></tr>';
        }

        return $html === '' ? '' : '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="font:inherit;color:inherit;">' . $html . '</table>';
    }

    private static function page(string $title, string $color, string $body): string
    {
        return '<!DOCTYPE html><html lang="' . esc_attr(str_replace('_', '-', determine_locale())) . '"' . (is_rtl() ? ' dir="rtl"' : '') . '><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>' . esc_html($title) . '</title></head>'
            . '<body bgcolor="' . $color . '" style="margin:0;padding:0;background:' . $color . ';">' . $body . '</body></html>';
    }

    private static function site_name(): string
    {
        return wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES);
    }

    private static function logo(): string
    {
        $icon = get_site_icon_url(64);

        return $icon !== '' ? '<img src="' . esc_url($icon) . '" width="32" height="32" alt="" style="vertical-align:middle;margin-right:12px;border-radius:6px;border:0;">' : '';
    }

    private static function accent(int $form_id): string
    {
        $look  = Look::form(get_post_meta($form_id, Look::META, true)) + Look::site();
        $color = (string) ($look['accent'] ?? '');

        return preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : '#1f5fbf';
    }

    private static function text_on(string $color): string
    {
        $light = 0.0;
        foreach ([[1, .2126], [3, .7152], [5, .0722]] as [$at, $part]) {
            $c = hexdec(substr($color, $at, 2)) / 255;
            $light += $part * ($c <= .04045 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4);
        }

        return $light > .18 ? '#111111' : '#ffffff'; // whichever has the higher contrast
    }
}
