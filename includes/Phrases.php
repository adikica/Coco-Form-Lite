<?php
// includes/Phrases.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Finds a «Forbidden words» line in what a visitor wrote.
 *
 * Both sides are brought to one plain form first (see plain()), so a phrase is found with accents or without, in full
 * width letters, with invisible characters in it, or with single letters of another alphabet that look the same.
 */
final class Phrases
{
    /**
     * Cyrillic and Greek letters that look like a Latin one, in lower case. Used only inside a word that also has Latin
     * letters: «саsino» is a disguise, «Москва» and «Αθήνα» are words.
     */
    private const LOOKALIKES = [
        'а' => 'a', 'в' => 'b', 'с' => 'c', 'ԁ' => 'd', 'е' => 'e', 'һ' => 'h', 'і' => 'i', 'ј' => 'j', 'к' => 'k',
        'ӏ' => 'l', 'м' => 'm', 'о' => 'o', 'р' => 'p', 'ԛ' => 'q', 'ѕ' => 's', 'т' => 't', 'у' => 'y', 'ѵ' => 'v',
        'ԝ' => 'w', 'х' => 'x', 'ѐ' => 'e', 'ё' => 'e', 'ї' => 'i',
        'α' => 'a', 'β' => 'b', 'ε' => 'e', 'η' => 'n', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p',
        'σ' => 'o', 'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'ω' => 'w', 'ϲ' => 'c', 'ϳ' => 'j',
    ];

    /** The writing systems that put no space between words: there «whole words» has no meaning. */
    private const UNSPACED = '\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}';

    /**
     * The first line of the list found inside one field, as its owner wrote it, or null. Every field is looked at on
     * its own: a phrase never spans the end of one and the start of the next.
     *
     * @param array<string|int,mixed> $fields
     * @param bool $whole_words Off: a line matches anywhere («cialis» in «specialist»), as before 1.5.0.
     */
    public static function find(array $fields, string $list, bool $whole_words): ?string
    {
        $needles = [];
        foreach (self::lines($list) as $line) {
            $plain = self::plain($line);
            if ($plain !== '') {
                $needles[$plain] ??= $line;
            }
        }
        if ($needles === []) {
            return null;
        }

        foreach ($fields as $value) {
            $text = self::plain(is_array($value) ? implode("\n", array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : ''));
            if ($text === '') {
                continue;
            }
            foreach ($needles as $needle => $line) {
                if (self::stands_in($text, (string) $needle, $whole_words)) { // a line of digits became an integer key
                    return $line;
                }
            }
        }

        return null;
    }

    /** Whether a phrase is in a text; both already in the plain form. */
    public static function stands_in(string $text, string $needle, bool $whole_words): bool
    {
        return str_contains($text, $needle) && (!$whole_words || self::as_words($text, $needle));
    }

    /** @return string[] The lines of a list, trimmed, without the empty ones. */
    public static function lines(string $list): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $list) ?: []), static fn(string $line): bool => $line !== ''));
    }

    /** The text without broken bytes: with one in it, every pattern with /u gives up on the whole text. */
    public static function whole(string $text): string
    {
        $mark = mb_substitute_character();
        mb_substitute_character('none');
        $text = mb_scrub($text, 'UTF-8');
        mb_substitute_character($mark);

        return $text;
    }

    /**
     * One plain form of a text: no invisible characters, compatibility forms folded («ｃａｓｉｎｏ», «𝐜𝐚𝐬𝐢𝐧𝐨»), lower case,
     * look-alike letters of a mixed word made Latin, no accents, white space as single spaces. In this order: an
     * invisible character would hide a word from the later steps, and accents come off last, from Latin letters only.
     */
    public static function plain(string $text): string
    {
        $text = self::whole($text);
        // Format characters (zero width, soft hyphen, text direction), fillers and variation selectors.
        $text = preg_replace('/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{3164}\x{FFA0}\x{FE00}-\x{FE0F}]+/u', '', $text) ?? $text;
        $text = class_exists(\Normalizer::class)
            ? (\Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text)
            : mb_convert_kana($text, 'as', 'UTF-8'); // without PHP's intl: at least the full width letters
        $text = mb_strtolower($text, 'UTF-8');

        if (preg_match('/[\p{Cyrillic}\p{Greek}]/u', $text)) {
            $text = preg_replace_callback(
                '/[\p{L}\p{M}\p{N}]+/u',
                static fn(array $word): string => preg_match('/[a-z]/', $word[0]) ? strtr($word[0], self::LOOKALIKES) : $word[0],
                $text
            ) ?? $text;
        }

        return trim(preg_replace('/\s+/u', ' ', remove_accents($text)) ?? $text);
    }

    /**
     * Whether the phrase stands there as words, not inside a longer one: «seo» is not in «Seoul». A last word of five
     * letters or more may have a short ending («casino» finds «casinos»), or every plural would need its own line.
     */
    private static function as_words(string $text, string $needle): bool
    {
        $edge   = '(?![' . self::UNSPACED . '])[\p{L}\p{N}]';
        $before = preg_match('/^' . $edge . '/u', $needle) ? '(?<![\p{L}\p{N}])' : '';
        $after  = '';
        if (preg_match('/' . $edge . '$/u', $needle)) {
            $after = (preg_match('/\p{L}{5,}$/u', $needle) ? '\p{L}{0,2}' : '') . '(?![\p{L}\p{N}])';
        }

        return preg_match('/' . $before . preg_quote($needle, '/') . $after . '/u', $text) === 1;
    }
}
