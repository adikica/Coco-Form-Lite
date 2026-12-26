<?php
// includes/Look.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * How a form looks: a style level and a few values. Settings → Look holds them for the whole site; a form may differ in
 * any of them (`_cfl_look` keeps only what differs, so the rest goes on following Settings).
 *
 * The stylesheets read the values as CSS variables. The site's stand once on :root, a form's own ones on its box. So
 * two forms with different looks still share one stylesheet.
 */
final class Look
{
    public const META = '_cfl_look';

    /** Value => the key it has in the plugin's settings. */
    private const KEYS = [
        'style'  => 'form_styles',
        'accent' => 'style_accent',
        'box'    => 'style_box',
        'ink'    => 'style_ink',
        'radius' => 'style_radius',
        'font'   => 'style_font',
        'size'   => 'style_size',
        'space'  => 'style_space',
        'labels' => 'style_labels',
        'fields' => 'style_fields',
    ];

    private const SPACES = ['compact' => '.7', 'normal' => '1', 'airy' => '1.35'];
    private const SIZES  = ['' => '', 'small' => '.9375rem', 'normal' => '1rem', 'large' => '1.125rem'];
    private const FONTS  = [
        'system' => 'system-ui, sans-serif',
        'serif'  => 'ui-serif, Georgia, serif',
        'mono'   => 'ui-monospace, Consolas, monospace',
    ];

    /** A longer question does not fit inside a field or on its border: it stays above. */
    private const LONG_LABEL = 30;

    /* ============================================================
     *   READING
     * ============================================================ */

    /** @return array<string,string> */
    public static function site(): array
    {
        $in = [];
        foreach (self::KEYS as $name => $key) {
            $in[$name] = Settings::str($key);
        }
        $in['style'] = Settings::styles();

        return self::clean($in);
    }

    /**
     * @param mixed $own The form's `_cfl_look`.
     * @return array<string,string> The site's look with the form's own values over it.
     */
    public static function form(mixed $own): array
    {
        $site = self::site();

        return is_array($own) ? self::clean(array_intersect_key(array_filter($own, 'is_string'), $site) + $site) : $site;
    }

    /**
     * @param array<string,mixed> $in Anything, also an imported file's values.
     * @return array<string,string> Every value present and valid.
     */
    public static function clean(array $in): array
    {
        $str = static fn(string $key): string => is_scalar($in[$key] ?? null) ? trim((string) $in[$key]) : '';
        $one = static fn(string $key, array $allowed, string $else): string => in_array($str($key), $allowed, true) ? $str($key) : $else;

        return [
            'style'  => $one('style', ['none', 'minimal', 'modern'], 'none'),
            'accent' => self::hex($str('accent')) ?: '#1f5fbf',
            'box'    => $str('box') === 'none' ? 'none' : self::hex($str('box')),
            'ink'    => self::hex($str('ink')),
            'radius' => (string) max(0, min(24, (int) ($str('radius') === '' ? 8 : $str('radius')))),
            'font'   => self::font($str('font')),
            'size'   => $one('size', array_keys(self::SIZES), ''),
            'space'  => $one('space', array_keys(self::SPACES), 'normal'),
            'labels' => $one('labels', ['top', 'inside', 'notch', 'border'], 'top'),
            'fields' => $one('fields', ['box', 'line', 'soft'], 'box'),
        ];
    }

    private static function hex(string $value): string
    {
        $hex = strtolower((string) sanitize_hex_color($value));

        return strlen($hex) === 4 ? '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3] : $hex;
    }

    /** '' (the page's), a key of FONTS, «theme:slug» (a font of the theme) or «own:Name» (one the site loads itself). */
    private static function font(string $value): string
    {
        if ($value === '' || isset(self::FONTS[$value])) {
            return $value;
        }
        if (str_starts_with($value, 'theme:')) {
            $slug = sanitize_title(substr($value, 6));
            return $slug !== '' ? 'theme:' . $slug : '';
        }
        // Letters, digits, spaces and hyphens only: the name goes into CSS.
        $name = trim(mb_substr((string) preg_replace('/[^\p{L}\p{N} \-]/u', '', str_starts_with($value, 'own:') ? substr($value, 4) : $value), 0, 60));

        return $name !== '' && str_starts_with($value, 'own:') ? 'own:' . $name : '';
    }

    /* ============================================================
     *   WRITING
     * ============================================================ */

    /**
     * What a settings screen sent, for the plugin's settings.
     *
     * @param array<string,mixed> $post Unslashed.
     * @return array<string,string>
     */
    public static function settings_from(array $post): array
    {
        $out = [];
        foreach (self::clean(self::from_fields($post) + self::site()) as $name => $value) {
            $out[self::KEYS[$name]] = $value;
        }

        return $out + ['load_default_css' => $out['form_styles'] === 'none' ? '0' : '1'];
    }

    /**
     * What a form's «Look» tab sent: only the values that differ from Settings.
     *
     * @param array<string,mixed> $post Unslashed.
     * @return array<string,string>
     */
    public static function own_from(array $post): array
    {
        $site = self::site();

        return array_diff_assoc(self::clean(self::from_fields($post) + $site), $site);
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private static function from_fields(array $post): array
    {
        $in = [];
        foreach (array_keys(self::KEYS) as $name) {
            if (isset($post['look_' . $name])) {
                $in[$name] = $post['look_' . $name];
            }
        }
        // A colour input always holds a colour; the choice next to it says whether it counts.
        foreach (['box', 'ink'] as $name) {
            $in[$name] = ($in[$name] ?? '') === 'own' ? ($post['look_' . $name . '_colour'] ?? '') : ($in[$name] ?? '');
        }
        if (($in['font'] ?? '') === 'own') {
            $in['font'] = 'own:' . (is_string($post['look_font_name'] ?? null) ? $post['look_font_name'] : '');
        }

        return $in;
    }

    /* ============================================================
     *   INTO THE PAGE
     * ============================================================ */

    /**
     * @param array<string,string> $look
     * @return array<string,string> CSS variable => value; '' = not set, the stylesheet's own value counts.
     */
    private static function vars(array $look, bool $popup = false): array
    {
        $box = $look['box'];
        $ink = $look['ink'];
        if ($popup && $box === 'none') {
            $box = $ink = ''; // a window always has a background, and letters meant for a section may not show on it
        }
        $back = $box !== '' && $box !== 'none' ? self::light($box) < .3 : null;
        $dark = $back ?? ($ink !== '' ? self::light($ink) > .4 : null);

        return [
            '--cfl-accent' => $look['accent'],
            '--cfl-radius' => $look['radius'] . 'px',
            '--cfl-space'  => $look['space'] === 'normal' ? '' : self::SPACES[$look['space']],
            '--cfl-box'    => $box === 'none' ? 'transparent' : $box,
            // Without a box the page's own letters are right; on a box they are picked to suit it.
            '--cfl-ink'    => $ink !== '' ? $ink : ($box === 'none' ? 'currentColor' : ''),
            '--cfl-scheme' => $dark === null ? '' : ($dark ? 'dark' : 'light'),
            '--cfl-font'   => match (true) {
                $look['font'] === ''                      => '',
                str_starts_with($look['font'], 'theme:')  => 'var(--wp--preset--font-family--' . substr($look['font'], 6) . ')',
                str_starts_with($look['font'], 'own:')    => '"' . substr($look['font'], 4) . '", sans-serif',
                default                                   => self::FONTS[$look['font']],
            },
            '--cfl-size'   => self::SIZES[$look['size']],
        ];
    }

    /** The site's values, for :root. */
    public static function root_css(): string
    {
        return ':root{' . self::css(array_filter(self::vars(self::site()), 'strlen')) . '}';
    }

    /** @param array<string,string> $vars */
    private static function css(array $vars): string
    {
        return implode(';', array_map(static fn(string $name, string $value): string => $name . ':' . $value, array_keys($vars), $vars));
    }

    /**
     * Classes and own values of one element of a form (its box, its pop-up window, the button that opens it).
     *
     * @param array<string,string> $look
     * @return array{class:string,style:string} style: a complete attribute or ''.
     */
    public static function attributes(array $look, bool $popup = false): array
    {
        $own = array_diff_assoc(self::vars($look, $popup), self::vars(self::site()));
        $own = array_map(static fn(string $value): string => $value === '' ? 'initial' : $value, $own); // the site has one, this form has none

        return [
            'class' => 'cfl-' . $look['style'] . ' cfl-labels-' . self::labels($look, $popup) . ' cfl-fields-' . $look['fields'] . ($look['box'] === 'none' && !$popup ? ' cfl-nobox' : ''),
            'style' => $look['style'] === 'none' || $own === [] ? '' : ' style="' . esc_attr(self::css($own)) . '"',
        ];
    }

    /**
     * A label on the border needs a border around the field, and the box's colour to hide the line behind it. Where one
     * of them is missing, the nearest place that works.
     *
     * @param array<string,string> $look
     */
    private static function labels(array $look, bool $popup): string
    {
        if ($look['fields'] === 'box' && ($look['box'] !== 'none' || $popup)) {
            return $look['labels'];
        }

        return ['notch' => 'inside', 'border' => 'top'][$look['labels']] ?? $look['labels'];
    }

    /** How light a colour is, 0 to 1 (WCAG relative luminance). */
    private static function light(string $hex): float
    {
        $part = static function (int $at) use ($hex): float {
            $v = hexdec(substr($hex, $at, 2)) / 255;
            return $v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
        };

        return .2126 * $part(1) + .7152 * $part(3) + .0722 * $part(5);
    }

    /**
     * The form's HTML, ready for labels inside or on the border: an empty placeholder lets the stylesheet see that a
     * field is empty, and a long question is marked to stay above its field.
     *
     * @param array<string,string> $look
     */
    public static function prepare(string $html, array $look, bool $popup = false): string
    {
        if ($look['style'] !== 'modern' || self::labels($look, $popup) === 'top') {
            return $html;
        }

        preg_match_all('/<label\b[^>]*>(.*?)<\/label>/is', $html, $found);
        $texts = array_map(static fn(string $inner): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($inner), ENT_QUOTES, 'UTF-8'))), $found[1]);

        $tags  = new \WP_HTML_Tag_Processor($html);
        $label = -1;
        while ($tags->next_tag()) {
            $tag = $tags->get_tag();
            if ($tag === 'LABEL') {
                if (mb_strlen($texts[++$label] ?? '') > self::LONG_LABEL) {
                    $tags->add_class('cfl-long');
                }
            } elseif (($tag === 'TEXTAREA' || ($tag === 'INPUT' && !in_array(strtolower((string) $tags->get_attribute('type')), ['checkbox', 'radio', 'file', 'hidden', 'submit', 'range', 'color'], true))) && trim((string) $tags->get_attribute('placeholder')) === '') {
                $tags->set_attribute('placeholder', ' ');
            }
        }

        return $tags->get_updated_html();
    }

    /* ============================================================
     *   THE CONTROLS (Settings → Look, and a form's «Look» tab)
     * ============================================================ */

    public static function enqueue(): void
    {
        $base = plugin_dir_url(__DIR__) . 'assets/';
        $dir  = plugin_dir_path(__DIR__) . 'assets/';
        wp_enqueue_style('cfl-look', $base . 'css/look.css', [], (string) filemtime($dir . 'css/look.css'));
        wp_enqueue_script('cfl-look', $base . 'js/look.js', [], (string) filemtime($dir . 'js/look.js'), ['in_footer' => true]);
        wp_localize_script('cfl-look', 'cflLookData', [
            'spaces' => self::SPACES,
            'sizes'  => self::SIZES,
            'fonts'  => self::FONTS,
            'long'   => self::LONG_LABEL,
            'text'   => [
                /* translators: %s: contrast, e.g. 2.4 */
                'button' => __('A light colour: in older browsers the white letters of the button are hard to read (contrast %s, 4.5 is the minimum).', 'coco-form-lite'),
                /* translators: %s: contrast, e.g. 2.4 */
                'ink'    => __('These letters are hard to read on this box (contrast %s, 4.5 is the minimum).', 'coco-form-lite'),
                'border' => __('A label on the border needs fields with a box around them and a box colour for the form (the colour of your section). Until then it stays inside or above the field.', 'coco-form-lite'),
            ],
        ]);
    }

    /**
     * @param array<string,string> $look What the controls show.
     * @param array<string,string>|null $site In a form: the site's look, to mark and undo what differs. Null in Settings.
     */
    public static function controls(array $look, ?array $site = null): void
    {
        echo '<div class="cfl-look-set" id="cfl-look-set"' . ($site !== null ? ' data-site="' . esc_attr((string) wp_json_encode($site)) . '"' : '') . '>';

        self::open('style', __('Style', 'coco-form-lite'), '', $site, true);
        self::cards('style', $look['style'], [
            'none'    => [__('None', 'coco-form-lite'), __('Your theme styles it, no stylesheet is loaded.', 'coco-form-lite')],
            'minimal' => [__('Minimal', 'coco-form-lite'), __('Order and spacing, in your theme\'s letters and colours.', 'coco-form-lite')],
            'modern'  => [__('Modern', 'coco-form-lite'), __('A finished look with the choices below.', 'coco-form-lite')],
        ]);
        self::close();

        self::open('labels', __('Labels', 'coco-form-lite'), __('Where the question starts. It moves when the visitor clicks into the field or points at it. A long question stays above.', 'coco-form-lite'), $site, true, 'modern');
        self::cards('labels', $look['labels'], [
            'top'    => [__('Above', 'coco-form-lite'), __('Always above the field. The easiest to read.', 'coco-form-lite')],
            'inside' => [__('Inside, moves up', 'coco-form-lite'), __('Gets small at the top of the field.', 'coco-form-lite')],
            'notch'  => [__('Inside, moves onto the border', 'coco-form-lite'), __('Ends in the line around the field.', 'coco-form-lite')],
            'border' => [__('On the border', 'coco-form-lite'), __('In the line around the field from the start.', 'coco-form-lite')],
        ]);
        self::close();

        self::open('fields', __('Fields', 'coco-form-lite'), '', $site, false, 'modern');
        self::segments('fields', $look['fields'], ['box' => __('Box', 'coco-form-lite'), 'line' => __('Line', 'coco-form-lite'), 'soft' => __('Soft', 'coco-form-lite')]);
        self::close();

        self::open('accent', __('Button colour', 'coco-form-lite'), __('Also for the marked field and ticks.', 'coco-form-lite'), $site, false, 'modern');
        echo '<input type="color" id="look_accent" name="look_accent" value="' . esc_attr($look['accent']) . '">';
        self::palette('accent');
        self::close();

        self::colour('box', __('Box colour', 'coco-form-lite'), __('Choose «No box» to put the form straight on your section.', 'coco-form-lite'), $look['box'], ['' => __('White (dark on a dark page)', 'coco-form-lite'), 'none' => __('No box', 'coco-form-lite')], '#ffffff', $site);
        self::colour('ink', __('Letter colour', 'coco-form-lite'), '', $look['ink'], ['' => __('Suits the box by itself', 'coco-form-lite')], '#1d2430', $site);

        self::open('radius', __('Round corners', 'coco-form-lite'), '', $site, false, 'minimal modern');
        echo '<input type="range" id="look_radius" name="look_radius" value="' . esc_attr($look['radius']) . '" min="0" max="24" step="1"><output for="look_radius">' . esc_html($look['radius']) . ' px</output>';
        self::close();

        self::open('space', __('Spacing', 'coco-form-lite'), '', $site, false, 'modern');
        self::segments('space', $look['space'], ['compact' => __('Compact', 'coco-form-lite'), 'normal' => __('Normal', 'coco-form-lite'), 'airy' => __('Airy', 'coco-form-lite')]);
        self::close();

        self::open('font', __('Font', 'coco-form-lite'), '', $site, false, 'modern');
        $own   = str_starts_with($look['font'], 'own:');
        $fonts = ['' => __('As on the page', 'coco-form-lite')];
        foreach (self::theme_fonts() as $slug => $name) {
            $fonts['theme:' . $slug] = $name;
        }
        $fonts += ['system' => __('The device\'s own', 'coco-form-lite'), 'serif' => __('With serifs', 'coco-form-lite'), 'mono' => __('Typewriter', 'coco-form-lite'), 'own' => __('Another one…', 'coco-form-lite')];
        if (!$own && !isset($fonts[$look['font']])) {
            $fonts[$look['font']] = substr($look['font'], 6); // a font of the theme before this one
        }
        self::select('font', $own ? 'own' : $look['font'], $fonts);
        echo '<input type="text" id="look_font_name" name="look_font_name" value="' . esc_attr($own ? substr($look['font'], 4) : '') . '" data-when="look_font=own" placeholder="' . esc_attr__('Name of a font your site loads', 'coco-form-lite') . '" aria-label="' . esc_attr__('Name of a font your site loads', 'coco-form-lite') . '">';
        self::close();

        self::open('size', __('Letter size', 'coco-form-lite'), '', $site, false, 'modern');
        self::segments('size', $look['size'], ['' => __('As on the page', 'coco-form-lite'), 'small' => __('Small', 'coco-form-lite'), 'normal' => __('Normal', 'coco-form-lite'), 'large' => __('Large', 'coco-form-lite')]);
        self::close();

        echo '<ul class="cfl-look-notes" id="cfl-look-notes" role="status" hidden></ul></div>';
    }

    /** @param array<string,string>|null $site */
    private static function open(string $name, string $label, string $help, ?array $site, bool $wide = false, string $for = ''): void
    {
        printf(
            '<div class="cfl-look-row%s" data-look-row="%s" data-row%s><div class="cfl-look-text"><b id="look_%s_label">%s</b>%s%s</div><div class="cfl-look-control" role="group" aria-labelledby="look_%4$s_label">',
            $wide ? ' is-wide' : '',
            esc_attr($name),
            $for !== '' ? ' data-for="' . esc_attr($for) . '"' : '',
            esc_attr($name),
            esc_html($label),
            $site !== null ? '<button type="button" class="cfl-look-reset" hidden>' . esc_html__('As in Settings', 'coco-form-lite') . '</button>' : '', // phpcs:ignore WordPress.Security.EscapeOutput -- escaped here.
            $help !== '' ? '<p>' . esc_html($help) . '</p>' : '' // phpcs:ignore WordPress.Security.EscapeOutput -- escaped here.
        );
    }

    private static function close(): void
    {
        echo '</div></div>';
    }

    /** @param array<string,array{0:string,1:string}> $choices */
    private static function cards(string $name, string $now, array $choices): void
    {
        echo '<div class="cfl-look-cards">';
        foreach ($choices as $value => [$label, $help]) {
            echo '<label class="cfl-look-card is-' . esc_attr($value) . '"><input type="radio" name="look_' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . checked($now, $value, false) . '>'
                . '<span class="cfl-look-art" aria-hidden="true"><i></i><i></i><i></i></span><b>' . esc_html($label) . '</b><span>' . esc_html($help) . '</span></label>';
        }
        echo '</div>';
    }

    /** @param array<string,string> $choices */
    private static function segments(string $name, string $now, array $choices): void
    {
        echo '<span class="cfl-look-seg">';
        foreach ($choices as $value => $label) {
            echo '<label><input type="radio" name="look_' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '" ' . checked($now, (string) $value, false) . '><span>' . esc_html($label) . '</span></label>';
        }
        echo '</span>';
    }

    /** @param array<string,string> $choices */
    private static function select(string $name, string $now, array $choices): void
    {
        echo '<select id="look_' . esc_attr($name) . '" name="look_' . esc_attr($name) . '" aria-labelledby="look_' . esc_attr($name) . '_label">';
        foreach ($choices as $value => $label) {
            echo '<option value="' . esc_attr((string) $value) . '" ' . selected($now, (string) $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    /**
     * @param array<string,string> $choices
     * @param array<string,string>|null $site
     */
    private static function colour(string $name, string $label, string $help, string $now, array $choices, string $start, ?array $site): void
    {
        $own = $now !== '' && $now !== 'none';
        self::open($name, $label, $help, $site, false, 'modern');
        self::select($name, $own ? 'own' : $now, $choices + ['own' => __('A colour', 'coco-form-lite')]);
        printf('<input type="color" id="look_%1$s_colour" name="look_%1$s_colour" value="%2$s" data-when="look_%1$s=own" aria-labelledby="look_%1$s_label">', esc_attr($name), esc_attr($own ? $now : $start));
        self::palette($name . '_colour', 'look_' . $name . '=own');
        self::close();
    }

    /** The theme's own colours, one click each. Needs the script, so it is hidden without it. */
    private static function palette(string $field, string $when = ''): void
    {
        $colours = self::theme_colours();
        if ($colours === []) {
            return;
        }
        echo '<span class="cfl-look-palette" data-palette="look_' . esc_attr($field) . '"' . ($when !== '' ? ' data-when="' . esc_attr($when) . '"' : '') . ' role="group" aria-label="' . esc_attr__('Colours of your theme', 'coco-form-lite') . '" hidden>';
        foreach ($colours as $hex => $name) {
            echo '<button type="button" data-colour="' . esc_attr($hex) . '" style="background:' . esc_attr($hex) . '" title="' . esc_attr($name) . '" aria-label="' . esc_attr($name) . '"></button>';
        }
        echo '</span>';
    }

    /** @return array<string,string> Up to eight plain colours of the theme's palette: hex => name. */
    private static function theme_colours(): array
    {
        $out = [];
        foreach ((array) wp_get_global_settings(['color', 'palette', 'theme']) as $colour) {
            $hex = is_array($colour) ? self::hex((string) ($colour['color'] ?? '')) : '';
            if (strlen($hex) === 7) {
                $out[$hex] = (string) ($colour['name'] ?? $hex);
            }
        }

        return array_slice($out, 0, 8, true);
    }

    /** @return array<string,string> slug => name of the fonts the theme or the Font Library puts on every page. */
    private static function theme_fonts(): array
    {
        $out = [];
        foreach ((array) wp_get_global_settings(['typography', 'fontFamilies']) as $origin => $fonts) {
            foreach (in_array($origin, ['theme', 'custom'], true) ? (array) $fonts : [] as $font) {
                $slug = sanitize_title((string) ($font['slug'] ?? ''));
                if ($slug !== '') {
                    $out[$slug] = (string) ($font['name'] ?? $slug);
                }
            }
        }

        return $out;
    }
}
