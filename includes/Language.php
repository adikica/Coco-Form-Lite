<?php
// includes/Language.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * What the plugin says to visitors, in the language of the page.
 *
 * In this order: the owner's own words (Settings → Texts), a normal WordPress translation (.po/.mo, Loco Translate), the
 * language file that comes with the plugin or the theme, English. A language file serves all its countries: fr.php is
 * used for fr_FR, fr_CA and fr_BE. A theme adds or replaces one in its folder coco-form-lite/languages/.
 */
final class Language
{
    public const OPTION = 'coco_form_lite_texts';

    /** @var array<string,array<string,mixed>|null> Language code => its file. */
    private static array $files = [];

    /** @var array<string,array<string,string>>|null */
    private static ?array $own = null;

    public static function hooks(): void
    {
        add_filter('gettext_coco-form-lite', [self::class, 'translate'], 10, 2);
        add_filter('ngettext_coco-form-lite', [self::class, 'translate_number'], 10, 4);
        add_action('switch_blog', static function (): void { self::$own = null; self::$files = []; });
    }

    /**
     * @param mixed $translation
     * @param mixed $text The English text in the code.
     */
    public static function translate($translation, $text): string
    {
        $text   = (string) $text;
        $locale = determine_locale();
        $own    = self::own($locale)[$text] ?? '';
        if ($own !== '' && self::fits($text, $own)) {
            return $own;
        }
        if ((string) $translation !== $text) {
            return (string) $translation;
        }
        $file = (string) (self::file(self::code($locale))['texts'][$text] ?? '');

        return $file !== '' && self::fits($text, $file) ? $file : $text;
    }

    /**
     * «1 link», «3 links». A language file has the two English sentences; a language with more forms than two needs a
     * normal translation (.po/.mo), which counts before the file.
     *
     * @param mixed $translation
     * @param mixed $single
     * @param mixed $plural
     * @param mixed $number
     */
    public static function translate_number($translation, $single, $plural, $number): string
    {
        return self::translate($translation, (int) $number === 1 ? $single : $plural);
    }

    /** fr_CA → fr */
    public static function code(string $locale): string
    {
        return strtolower((string) strtok($locale, '_-'));
    }

    /**
     * Whether a translation holds the same placeholders as the text. One missing or too many stops PHP when the sentence
     * is put together, in the middle of a visitor's message.
     */
    public static function fits(string $text, string $translation): bool
    {
        $marks = static function (string $in): array {
            preg_match_all('/%(?:\d+\$)?[a-zA-Z%]/', $in, $found);
            sort($found[0]);
            return $found[0];
        };

        return $marks($text) === $marks($translation) && substr_count($translation, '%') === substr_count($text, '%');
    }

    /** @return array<string,mixed> name, send, lists, texts. Empty when there is no file for this language. */
    public static function file(string $code): array
    {
        if (!preg_match('/^[a-z]{2,3}$/', $code)) {
            return [];
        }
        if (!array_key_exists($code, self::$files)) {
            $data = [];
            foreach (self::folders() as $folder) { // the theme's comes last and wins, line by line
                $path = $folder . $code . '.php';
                $more = is_file($path) ? include $path : null;
                if (is_array($more)) {
                    $more['texts'] = array_filter((array) ($more['texts'] ?? []), 'is_string') + ($data['texts'] ?? []);
                    $data          = $more + $data;
                }
            }
            self::$files[$code] = $data; // a callback that translates something itself comes back here
            /** Change or add a language from code: the array of a language file, and its code (fr). */
            self::$files[$code] = (array) apply_filters('cfl_language', $data, $code);
        }

        return self::$files[$code];
    }

    /** @return string[] */
    private static function folders(): array
    {
        return array_unique([
            plugin_dir_path(__DIR__) . 'languages/visitors/',
            get_template_directory() . '/coco-form-lite/languages/',
            get_stylesheet_directory() . '/coco-form-lite/languages/',
        ]);
    }

    /** @return string[] Codes that have a file, for the ready lists. */
    private static function codes(): array
    {
        $codes = [];
        foreach (self::folders() as $folder) {
            foreach (glob($folder . '*.php') ?: [] as $path) {
                $codes[] = basename($path, '.php');
            }
        }
        $codes[] = self::code(get_locale());

        return array_values(array_unique($codes));
    }

    /** @return array<string,array{label:string,send:string,forms:array<string,string>}> For «Start from a list». */
    public static function ready_lists(): array
    {
        $out = [];
        foreach (self::codes() as $code) {
            $file  = self::file($code);
            $forms = [];
            foreach ((array) ($file['lists'] ?? []) as $name => $lines) {
                $forms[(string) $name] = implode("\n", array_filter((array) $lines, 'is_string'));
            }
            if ($forms !== []) {
                $out[$code] = ['label' => (string) ($file['name'] ?? $code), 'send' => (string) ($file['send'] ?? 'Send'), 'forms' => $forms];
            }
        }
        uasort($out, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return $out;
    }

    /* ============================================================
     *   THE OWNER'S OWN WORDS (Settings → Texts)
     * ============================================================ */

    /** @return array<string,string> English text => own words. */
    private static function own(string $locale): array
    {
        if (self::$own === null) {
            $stored    = get_option(self::OPTION, []);
            self::$own = is_array($stored) ? $stored : [];
        }

        return is_array(self::$own[$locale] ?? null) ? self::$own[$locale] : [];
    }

    /** @return string[] The languages of this site: its own first, then the installed ones. */
    public static function locales(): array
    {
        return array_values(array_unique([get_locale(), ...get_available_languages()]));
    }

    /** @return string[] Every sentence a visitor may read, in the order of en.php. */
    private static function texts(): array
    {
        return array_keys((array) (self::file('en')['texts'] ?? []));
    }

    /**
     * @param array<string,mixed> $post Unslashed. own_text[locale][number of the text] => words.
     * @return string[] Texts that were not taken, because a placeholder is missing.
     */
    public static function save(array $post): array
    {
        if (!is_array($post['own_text'] ?? null)) {
            return [];
        }

        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $wrong  = [];
        foreach (self::locales() as $locale) {
            $in = $post['own_text'][$locale] ?? null;
            if (!is_array($in)) {
                continue;
            }
            $mine = [];
            foreach (self::texts() as $text) {
                $words = is_string($in[md5($text)] ?? null) ? sanitize_text_field($in[md5($text)]) : '';
                if ($words === '') {
                    continue;
                }
                if (self::fits($text, $words)) {
                    $mine[$text] = $words;
                } else {
                    $wrong[] = $words;
                    if (isset($stored[$locale][$text])) {
                        $mine[$text] = $stored[$locale][$text];
                    }
                }
            }
            $stored[$locale] = $mine;
        }
        update_option(self::OPTION, array_filter($stored));
        self::$own = null;

        return $wrong;
    }

    public static function controls(): void
    {
        $names = self::names();
        foreach (self::locales() as $i => $locale) {
            $file  = self::file(self::code($locale));
            $own   = self::own($locale);
            $known = isset($file['texts']) || self::code($locale) === 'en';
            echo '<details class="cfl-s-card cfl-texts"' . ($i === 0 ? ' open' : '') . '><summary><h3>' . esc_html($names[$locale] ?? $locale) . '</h3> <span>' . esc_html(
                /* translators: %d: number of texts */
                $own !== [] ? sprintf(__('Your own words: %d', 'coco-form-lite'), count($own)) : ($known ? __('Ready', 'coco-form-lite') : __('Not translated yet: visitors read English', 'coco-form-lite'))
            ) . '</span></summary>';
            foreach (self::texts() as $text) {
                $id    = 'own_text_' . $i . '_' . md5($text);
                $ready = (string) ($file['texts'][$text] ?? $text);
                echo '<div class="cfl-s-row is-text" data-row><label for="' . esc_attr($id) . '">' . esc_html($text) . '</label>'
                    . '<input type="text" id="' . esc_attr($id) . '" name="own_text[' . esc_attr($locale) . '][' . esc_attr(md5($text)) . ']" value="' . esc_attr($own[$text] ?? '') . '" placeholder="' . esc_attr($ready) . '" lang="' . esc_attr(str_replace('_', '-', $locale)) . '"></div>';
            }
            echo '</details>';
        }
    }

    /** @return array<string,string> Locale => the language's own name, without asking wordpress.org. */
    private static function names(): array
    {
        $stored = get_site_transient('available_translations');
        $names  = ['en_US' => 'English'];
        foreach (is_array($stored) ? $stored : [] as $locale => $data) {
            $names[(string) $locale] = (string) ($data['native_name'] ?? $locale);
        }
        foreach (self::locales() as $locale) {
            if (!isset($names[$locale])) {
                $code           = self::code($locale);
                $name           = (string) (self::file($code)['name'] ?? '');
                $names[$locale] = $name !== '' ? $name . ' (' . $locale . ')' : $locale;
            }
        }

        return $names;
    }
}
