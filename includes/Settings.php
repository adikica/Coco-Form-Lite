<?php
// includes/Settings.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * Single typed accessor for the plugin option blob.
 *
 * Before this existed, `max_file_size` and `allowed_file_types` had a full
 * settings UI that nothing ever read — Submit.php used hardcoded constants — so
 * changing them silently did nothing. Defaults now live in exactly one place
 * and every consumer goes through here.
 */
final class Settings
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            // reCAPTCHA v3
            'recaptcha_site_key'      => '',
            'recaptcha_secret'        => '',
            'recaptcha_threshold'     => '0.5',

            // Spam
            'forbidden_words'         => '',
            'forbidden_whole_words'   => '0', // a site that updates keeps «anywhere»; a fresh install starts with '1'
            'max_links'               => '', // '' = no limit; a number = links allowed in one submission
            'block_bot_names'         => '0',
            'block_disposable_emails' => '0',
            'rate_limit_enabled'      => '1',
            'rate_limit_per_minute'   => '3',
            'rate_limit_per_hour'     => '15',
            'spam_digest'             => '1',  // a mail a day at most, and only when something was held
            'spam_retention_days'     => '30', // the Spam folder empties itself; 0 keeps it

            // AI: the last check, see AiCheck. Off until a service is chosen
            'ai_provider'             => '',
            'ai_key'                  => '',
            'ai_model'                => '',     // '' = the standard one of AiClient::PROVIDERS
            'ai_mode'                 => 'note', // note: only written on the entry; hold: a clear «spam» goes to the Spam folder
            'ai_business'             => '',     // one line about the business, for the AI
            'ai_daily_max'            => '300',
            'ai_mail'                 => '',     // who hears that the service refuses; '' = the site's admin address

            // Uploads
            'max_file_size'           => '5',
            'allowed_file_types'      => 'jpg,jpeg,png,gif,webp,pdf,doc,docx,txt',
            'protect_uploads'         => '1',

            // Validation
            'strict_fields'           => '0',

            // Sending
            'plain_post_only'         => '0',

            // Appearance
            'form_styles'             => '',  // none | minimal | modern; '' = not chosen yet, see Settings::styles()
            'load_default_css'        => '0', // before 1.5.0: on / off. Kept in step, for a site that goes back
            'style_accent'            => '#1f5fbf',
            'style_radius'            => '8',
            'style_box'               => '',  // '' = the style's own, none, or a colour. The rest of the look: see Look
            'style_ink'               => '',
            'style_font'              => '',
            'style_size'              => '',
            'style_space'             => 'normal',
            'style_labels'            => 'top',
            'style_fields'            => 'box',
            'inline_errors'           => '0', // a theme that updates keeps the browser's own bubbles; fresh installs start with '1'

            // Privacy / retention
            'trust_proxy'             => '0',
            'anonymize_ip'            => '0',
            'retention_days'          => '0',
            'delete_data_on_uninstall'=> '0',
        ];
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = get_option(OPT_SETTINGS, []);
            self::$cache = array_merge(self::defaults(), is_array($stored) ? $stored : []);
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $fallback = ''): mixed
    {
        return self::all()[$key] ?? $fallback;
    }

    public static function str(string $key, string $fallback = ''): string
    {
        $value = self::get($key, $fallback);
        return is_scalar($value) ? (string) $value : $fallback;
    }

    public static function int(string $key, int $fallback = 0): int
    {
        $value = self::get($key, $fallback);
        return is_numeric($value) ? (int) $value : $fallback;
    }

    public static function float(string $key, float $fallback = 0.0): float
    {
        $value = self::get($key, $fallback);
        return is_numeric($value) ? (float) $value : $fallback;
    }

    public static function bool(string $key): bool
    {
        return self::str($key) === '1';
    }

    /**
     * How much of a form's look comes from the plugin: 'none' (the theme does it all), 'minimal' or 'modern'. A site
     * from before 1.5.0 that had the bundled stylesheet on gets 'minimal', the one closest to it.
     */
    public static function styles(): string
    {
        $chosen = self::str('form_styles');

        return in_array($chosen, ['none', 'minimal', 'modern'], true) ? $chosen : (self::bool('load_default_css') ? 'minimal' : 'none');
    }

    /** Max upload size in bytes, clamped to what PHP will actually accept. */
    public static function max_upload_bytes(): int
    {
        $configured = max(1, min(50, self::int('max_file_size', 5))) * MB_IN_BYTES;
        $server     = (int) wp_max_upload_size();
        return $server > 0 ? min($configured, $server) : $configured;
    }

    /** @return string[] Lower-cased extensions with no dots or blanks. */
    public static function allowed_extensions(): array
    {
        $raw = self::str('allowed_file_types', 'jpg,jpeg,png,gif,webp,pdf,doc,docx,txt');
        $list = array_filter(array_map(
            static fn(string $ext): string => strtolower(ltrim(trim($ext), '.')),
            explode(',', $raw)
        ));

        // Never allow anything the web server might execute, whatever the admin typed.
        $blocked = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phar',
                    'pl', 'py', 'jsp', 'asp', 'aspx', 'cgi', 'sh', 'bash', 'exe', 'com',
                    'bat', 'cmd', 'htaccess', 'htm', 'html', 'shtml', 'svg', 'js'];

        return array_values(array_diff(array_unique($list), $blocked));
    }

    /**
     * The recommended starter list for «Forbidden words»: multi-word spam phrases that are safe as substrings
     * (the check is a case-insensitive substring match). One phrase per line in includes/recommended-forbidden-words.txt.
     *
     * @return string[]
     */
    public static function recommended_forbidden_words(): array
    {
        static $words = null;
        if ($words === null) {
            $path  = __DIR__ . '/recommended-forbidden-words.txt';
            $lines = is_file($path) && is_readable($path) ? preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) : [];
            $words = array_values(array_filter(array_map('trim', is_array($lines) ? $lines : []), static fn(string $w): bool => $w !== ''));
        }
        return $words;
    }

    /**
     * The owner's list with the missing phrases appended (case-insensitive compare). The owner's own lines keep
     * their order and spelling; running it twice changes nothing.
     *
     * @param string[] $add
     */
    public static function merge_words(string $existing, array $add): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $existing) ?: []), static fn(string $w): bool => $w !== ''));
        $seen  = [];
        foreach ($lines as $line) {
            $seen[Phrases::plain($line)] = true;
        }
        foreach ($add as $word) {
            $word = trim($word);
            if ($word !== '' && !isset($seen[Phrases::plain($word)])) {
                $lines[]                    = $word;
                $seen[Phrases::plain($word)] = true;
            }
        }
        return implode("\n", $lines);
    }

    /** How many recommended phrases the owner's list does not hold yet (same comparison as merge_words). */
    public static function missing_recommended(string $existing): int
    {
        return count(self::missing_recommended_words($existing));
    }

    /** @return string[] */
    public static function missing_recommended_words(string $existing): array
    {
        $have = [];
        foreach (preg_split('/\r\n|\r|\n/', $existing) ?: [] as $line) {
            $have[Phrases::plain($line)] = true;
        }
        return array_values(array_filter(self::recommended_forbidden_words(), static fn(string $w): bool => !isset($have[Phrases::plain($w)])));
    }

    /**
     * The first «Forbidden words» line found inside one field's text, or null: see Phrases::find().
     *
     * @param array<string|int,mixed> $fields
     */
    public static function find_forbidden(array $fields, string $list): ?string
    {
        return Phrases::find($fields, $list, self::bool('forbidden_whole_words'));
    }

    /**
     * How many links a visitor's text holds: a word with a scheme (https://, http://, ftp://), a word starting with
     * www., or a domain followed by a path (smallpdf.com/file…, the form spammers use to dodge an https check).
     * Email addresses are not links, and a bare word with a dot (ASP.NET, file.pdf, e.g., 1.3.4) is not counted,
     * so ordinary text is never refused. A domain's ending must be lowercase (.com/; a phone's capital first letter,
     * Smallpdf.com/x, still counts): «St.Albert/Edmonton», «Mr.Smith/Mrs.Smith» or «ASP.NET/Core» is prose, not a
     * link. An all-capitals SMALLPDF.COM/X is not counted: a gap taken for fewer false refusals. Word by word, with the pattern anchored
     * at the word's start, so a long hostile word costs one linear scan.
     */
    public static function count_links(string $text): int
    {
        $count = 0;
        foreach (preg_split('/\s+/u', Phrases::whole($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (stripos($word, '://') !== false) {
                $count += (int) preg_match_all('~(?:https?|ftp)://~i', $word); // a,b joined without a space: two
                continue;
            }
            if (str_contains(substr($word, 0, strcspn($word, '/?#')), '@')) {
                continue; // an email address (or mailto:); an @ further on (youtube.com/@x, ?e=a@b.ca) is a link's
            }
            if (preg_match('~^[("\'<\[]*(?:(?i:www\.)|(?:[A-Za-z0-9-]+\.)+[a-z]{2,24}/)~', $word)) {
                $count++;
            }
        }
        return $count;
    }

    /** A person-name field by its name: name, first_name, lastname, fname, lname, surname, your-name, full_name… */
    public static function is_person_name_field(string $key): bool
    {
        return (bool) preg_match('/^(?:your[_-]?)?(?:first|last|full|given|family|sur|f|l)?[_-]?name$/i', $key);
    }

    /**
     * The spam-tool signature in person-name fields, or '' when there is none:
     *  - 'pattern': a name word made of a capital, six or more lowercase letters and two capitals at the end
     *               (KevinexhabNH, PhillipdexKN), which spam tools append to a first name. Six, so a company in a
     *               single «name» field (OpenAI, SmartHR, DentalHQ) passes;
     *  - 'short':   a one-letter name, with or without a dot, or dots only (R / C.; owner 2026-12-16: no real name
     *               is one character). Han, Hangul and kana are exempt: 李 or 김 is a whole surname. The visitor is
     *               told to enter the full name and keeps the rest of the text.
     * Not judged: one value in first and last name (Mohamed Mohamed, Ali Ali are real people; Antigravity review
     * 2026-12-16), or where a name comes from (Ogochukwu Chukwuma passes). An empty optional name field passes.
     *
     * @param array<string,mixed> $fields
     * @param array<string,array<string,mixed>> $spec
     */
    public static function bot_name_problem(array $fields, array $spec): string
    {
        foreach ($fields as $key => $value) {
            if (!is_string($value) || !self::is_person_name_field((string) $key)) {
                continue;
            }
            $type = $spec[$key]['type'] ?? 'text';
            if ($type !== 'text') {
                continue;
            }
            $value = trim(Phrases::whole($value));
            $core  = rtrim($value, '.');
            if ($value !== '' && mb_strlen($core) <= 1 && !preg_match('/[\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}]/u', $core)) {
                return 'short';
            }
            foreach (preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if (preg_match('/^\p{Lu}\p{Ll}{6,}\p{Lu}{2}$/u', $word)) {
                    return 'pattern';
                }
            }
        }
        return '';
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** @param array<string,mixed> $values */
    public static function save(array $values): void
    {
        $clean = array_merge(self::all(), $values);
        update_option(OPT_SETTINGS, $clean);
        self::$cache = null;
    }
}
