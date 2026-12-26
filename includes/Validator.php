<?php
// includes/Validator.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Server-side mirror of the form's HTML5 constraints.
 *
 * The renderer deliberately leaves native validation on, but HTML5 constraints
 * are advisory — anyone can POST straight to admin-ajax.php with an empty body.
 * This reads the admin-authored form HTML, derives the real field contract from
 * it, and enforces that contract on the server, so "required" actually means
 * required and a `<select>` cannot be used to smuggle arbitrary text into the
 * notification email.
 */
final class Validator
{
    /** Hard ceilings applied to every field regardless of markup. */
    private const ABSOLUTE_MAX_FIELDS = 100;
    private const ABSOLUTE_MAX_LENGTH = 10000;

    /** Field names the form machinery owns; never treated as user data. */
    public const RESERVED = [
        'action', '_wpnonce', 'form_id', 'recaptcha_token', 'g-recaptcha-response',
        '_cfl_started', '_cfl_ts', '_cfl_user_agent', '_wp_http_referer',
        '_cfl_sid', 'cfl_post', 'cfl_form', 'cfl_slot', 'cfl_return', // submit id + the plain-POST fallback (FallbackPost)
    ];

    /**
     * Parse the admin-authored form HTML into a field spec.
     *
     * @return array<string,array{type:string,required:bool,label:string,minlength:int,maxlength:int,options:string[],multiple:bool}>
     */
    public static function spec_for(int $form_id, string $form_html): array
    {
        $cache_key = 'cfl_spec_' . $form_id . '_' . substr(md5($form_html), 0, 12);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }

        $spec = self::parse($form_html);
        set_transient($cache_key, $spec, DAY_IN_SECONDS);

        return $spec;
    }

    /** @return array<string,array<string,mixed>> */
    private static function parse(string $html): array
    {
        $spec = [];

        if (trim($html) === '' || !class_exists(\DOMDocument::class)) {
            return $spec;
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // Wrap so a fragment parses, and force UTF-8 so accented labels survive.
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="cfl-root">' . $html . '</div>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath  = new \DOMXPath($doc);
        $labels = self::collect_labels($xpath);

        foreach ($xpath->query('//input | //select | //textarea') ?: [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            $name = trim($node->getAttribute('name'));
            if ($name === '' || in_array($name, self::RESERVED, true)) {
                continue;
            }

            $multiple = str_ends_with($name, '[]') || $node->hasAttribute('multiple');
            $name     = preg_replace('/\[\]$/', '', $name) ?? $name;

            $tag  = strtolower($node->nodeName);
            $type = $tag === 'input' ? strtolower($node->getAttribute('type') ?: 'text') : $tag;

            if ($type === 'submit' || $type === 'button' || $type === 'reset' || $type === 'image') {
                continue;
            }

            // A radio group repeats the same name; merge rather than overwrite,
            // so the accumulated option list stays complete.
            $existing = $spec[$name] ?? null;

            $maxlength = (int) $node->getAttribute('maxlength');
            if ($maxlength <= 0 || $maxlength > self::ABSOLUTE_MAX_LENGTH) {
                $maxlength = self::ABSOLUTE_MAX_LENGTH;
            }

            $options = $existing['options'] ?? [];
            if ($tag === 'select') {
                foreach ($node->getElementsByTagName('option') as $option) {
                    // A bare <option>Sales</option> submits its text content.
                    $options[] = $option->hasAttribute('value')
                        ? $option->getAttribute('value')
                        : trim($option->textContent);
                }
            } elseif ($type === 'radio' || $type === 'checkbox') {
                $options[] = $node->hasAttribute('value') ? $node->getAttribute('value') : 'on';
            }

            $spec[$name] = [
                'type'      => $existing['type'] ?? $type,
                'required'  => ($existing['required'] ?? false) || $node->hasAttribute('required'),
                'label'     => $existing['label'] ?? ($labels[$node->getAttribute('id')] ?? self::humanize($name)),
                'minlength' => $existing['minlength'] ?? max(0, min($maxlength, (int) $node->getAttribute('minlength'))),
                'maxlength' => $existing['maxlength'] ?? $maxlength,
                'min'       => $node->getAttribute('min') !== '' ? (float) $node->getAttribute('min') : null,
                'max'       => $node->getAttribute('max') !== '' ? (float) $node->getAttribute('max') : null,
                'options'   => array_values(array_unique($options)),
                'multiple'  => ($existing['multiple'] ?? false) || $multiple,
            ];
        }

        return $spec;
    }

    /** @return array<string,string> input id => label text */
    private static function collect_labels(\DOMXPath $xpath): array
    {
        $labels = [];
        foreach ($xpath->query('//label[@for]') ?: [] as $label) {
            if ($label instanceof \DOMElement) {
                $labels[$label->getAttribute('for')] = trim(preg_replace('/\s+/', ' ', $label->textContent) ?? '');
            }
        }
        return $labels;
    }

    public static function humanize(string $name): string
    {
        $name  = preg_replace('/_field$|_input$/', '', $name) ?? $name;
        $label = ucwords(strtolower(str_replace(['_', '-'], ' ', $name)));

        foreach (['Url' => 'URL', 'Id' => 'ID', 'Ip' => 'IP', 'Api' => 'API', 'Vat' => 'VAT'] as $from => $to) {
            $label = preg_replace('/\b' . $from . '\b/', $to, $label) ?? $label;
        }

        return $label;
    }

    /**
     * Validate submitted values against the spec.
     *
     * @param array<string,string|string[]> $fields Already unslashed + sanitized values; a multi-choice field may
     *                                              still be the list of choices the visitor ticked.
     * @param array<string,array<string,mixed>> $spec
     * @return array{fields:array<string,string>,error:?\WP_Error} Every value as one line («Rome, Tirana»).
     */
    public static function validate(array $fields, array $spec, bool $strict): array
    {
        if (count($fields) > self::ABSOLUTE_MAX_FIELDS) {
            return ['fields' => [], 'error' => new \WP_Error(
                'too_many_fields',
                __('That submission contained too many fields.', 'coco-form-lite')
            )];
        }

        // No spec (empty or unparseable form HTML) — fall back to the raw values
        // rather than rejecting everything.
        if (!$spec) {
            return ['fields' => array_map([self::class, 'one_line'], $fields), 'error' => null];
        }

        $clean = [];

        foreach ($spec as $name => $rules) {
            $present = array_key_exists($name, $fields);
            $value   = $present ? $fields[$name] : '';
            $value   = is_array($value) ? array_map('strval', $value) : (string) $value;
            $scalar  = self::one_line($value);

            if ($rules['required'] && trim($scalar) === '') {
                return ['fields' => [], 'error' => new \WP_Error(
                    'required_missing',
                    sprintf(
                        /* translators: %s: field label */
                        __('Please fill in the “%s” field.', 'coco-form-lite'),
                        $rules['label']
                    )
                )];
            }

            if (trim($scalar) === '') {
                continue; // Optional and empty — nothing to check or send.
            }

            $error = self::check_value($scalar, $rules, is_array($value) ? $value : null);
            if ($error instanceof \WP_Error) {
                return ['fields' => [], 'error' => $error];
            }

            $clean[$name] = $scalar;
        }

        // Values the form never declared. Strict mode drops them (an attacker
        // cannot then pad the notification email with their own content);
        // permissive mode keeps them so JS-injected fields keep working.
        foreach ($fields as $name => $value) {
            if (isset($clean[$name]) || isset($spec[$name])) {
                continue;
            }
            if (!$strict) {
                $clean[$name] = self::one_line($value);
            }
        }

        return ['fields' => $clean, 'error' => null];
    }

    /** How a multi-choice answer is stored, mailed and exported. */
    private static function one_line(mixed $value): string
    {
        return is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
    }

    /** @param string[]|null $choices The ticked choices one by one, when the field was sent as a list. */
    private static function check_value(string $value, array $rules, ?array $choices = null): ?\WP_Error
    {
        $label = $rules['label'];

        // Count as the browser does, or it lets a text pass that is refused here: a line break is one character (it
        // arrives as two), and for the minimum an emoji is two.
        $text = str_replace("\r\n", "\n", trim($value));
        $min  = (int) ($rules['minlength'] ?? 0);
        if ($min > 0 && $choices === null && strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2 < $min) {
            return new \WP_Error('too_short', sprintf(
                /* translators: 1: field label, 2: minimum character count */
                __('Please write a little more in “%1$s” (at least %2$d characters).', 'coco-form-lite'),
                $label,
                $min
            ));
        }

        if (mb_strlen($text) > (int) $rules['maxlength']) {
            return new \WP_Error('too_long', sprintf(
                /* translators: 1: field label, 2: maximum character count */
                __('“%1$s” is too long (maximum %2$d characters).', 'coco-form-lite'),
                $label,
                (int) $rules['maxlength']
            ));
        }

        switch ($rules['type']) {
            case 'email':
                if (!is_email($value)) {
                    return new \WP_Error('bad_email', sprintf(
                        /* translators: %s: field label */
                        __('“%s” must be a valid email address.', 'coco-form-lite'),
                        $label
                    ));
                }
                break;

            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $value)) {
                    return new \WP_Error('bad_url', sprintf(
                        /* translators: %s: field label */
                        __('“%s” must be a valid URL.', 'coco-form-lite'),
                        $label
                    ));
                }
                break;

            case 'number':
            case 'range':
                if (!is_numeric($value)) {
                    return new \WP_Error('bad_number', sprintf(
                        /* translators: %s: field label */
                        __('“%s” must be a number.', 'coco-form-lite'),
                        $label
                    ));
                }
                $number = (float) $value;
                if ($rules['min'] !== null && $number < $rules['min']) {
                    return new \WP_Error('below_min', sprintf(
                        /* translators: 1: field label, 2: minimum value */
                        __('“%1$s” must be at least %2$s.', 'coco-form-lite'),
                        $label,
                        $rules['min']
                    ));
                }
                if ($rules['max'] !== null && $number > $rules['max']) {
                    return new \WP_Error('above_max', sprintf(
                        /* translators: 1: field label, 2: maximum value */
                        __('“%1$s” must be %2$s or less.', 'coco-form-lite'),
                        $label,
                        $rules['max']
                    ));
                }
                break;

            case 'tel':
                if (!preg_match('/^[0-9 +().\/\-]{4,32}$/', $value)) {
                    return new \WP_Error('bad_tel', sprintf(
                        /* translators: %s: field label */
                        __('“%s” must be a valid phone number.', 'coco-form-lite'),
                        $label
                    ));
                }
                break;

            case 'select':
            case 'radio':
                // A closed value set on the client must be a closed value set on
                // the server too, or the dropdown becomes a free-text channel.
                if ($rules['options'] && !self::in_options($value, $rules['options'], (bool) $rules['multiple'], $choices)) {
                    return new \WP_Error('bad_choice', sprintf(
                        /* translators: %s: field label */
                        __('“%s” has an invalid selection.', 'coco-form-lite'),
                        $label
                    ));
                }
                break;

            case 'checkbox':
                if ($rules['options'] && !self::in_options($value, $rules['options'], true, $choices)) {
                    return new \WP_Error('bad_choice', sprintf(
                        /* translators: %s: field label */
                        __('“%s” has an invalid selection.', 'coco-form-lite'),
                        $label
                    ));
                }
                break;
        }

        return null;
    }

    /**
     * Every ticked choice must be one the form offers. The choices are checked one by one as they were sent: cutting
     * the joined line at its commas refused every option that holds a comma itself («Tirana, Albania»). Only a value
     * that arrived already joined (a theme's own script) is still cut, when it is not an option as a whole.
     *
     * @param string[]      $options
     * @param string[]|null $choices
     */
    private static function in_options(string $value, array $options, bool $multiple, ?array $choices = null): bool
    {
        $candidates = $multiple && $choices !== null ? $choices : [$value];
        if ($multiple && $choices === null && !self::in_options($value, $options, false)) {
            $candidates = explode(',', $value);
        }

        foreach ($candidates as $candidate) {
            if (trim($candidate) === '') {
                continue;
            }
            // Compare loosely on whitespace: wp_kses and the browser both
            // normalise option text differently than the author typed it.
            $found = false;
            foreach ($options as $option) {
                if (self::normalize($candidate) === self::normalize((string) $option)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }
        }

        return true;
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $value) ?? $value));
    }
}
