<?php
// includes/FreeText.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * What a visitor wrote in their own words: not the choices and consent texts of the form, and not the short answers that
 * only say who they are. The one place that decides it, for the AI check, for «the same text again» and for the
 * suggested words.
 *
 * A short answer is private unless its field is known as part of the message. The other way round, a list of all names
 * for «name», would have to know every language: «Emri», «Vorname» and «Ad Soyad» would go out.
 */
final class FreeText
{
    /** Fields that belong to the message however short the answer is (name or question, in the plain form of Phrases). */
    private const MESSAGE = '/(?:^|[^a-z])(?:subject|message|comment|question|enquiry|inquiry|topic|request|subjekt|tema|mesazh|koment|pyetj|kerkes|oggetto|messaggio|domanda|richiesta|argomento|objet|sujet|demande|commentaire|betreff|nachricht|anfrage|thema|kommentar|asunto|mensaje|consulta|pregunta|comentario)/';

    /** Never sent, however long: an address has many words, and so has a full name. */
    private const PRIVATE = '/(?:^|[^a-z])(?:(?:name|emri|nome|nom|nombre)(?![a-z])|mbiemri|cognome|prenom|vorname|nachname|apellido|address|adres|street|rrug|indirizzo|residenza|rue|strass?e|anschrift|direccion|calle|domicil|iban|account|passport|pasaport|birth|datelindje|nascita|naissance|geburt|nacimiento)/';

    private const WORDS = 6; // from here on it is a sentence, not a name

    /**
     * @param array<string|int,mixed>           $fields
     * @param array<string,array<string,mixed>> $spec   The form's fields; one that is not in it counts as a text input.
     * @return array<string|int,string>
     */
    public static function of(array $fields, array $spec): array
    {
        $out = [];
        foreach ($fields as $name => $value) {
            $value = is_string($value) ? trim($value) : '';
            if ($value !== '' && self::is_free((string) $name, $spec[$name] ?? [], $value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $rules */
    private static function is_free(string $name, array $rules, string $value): bool
    {
        $type = (string) ($rules['type'] ?? 'text');
        $label = trim(wp_strip_all_tags((string) ($rules['label'] ?? '')));
        if ($type === 'textarea') { // «Address» is an address; «Your message and address» is a message
            return !preg_match(self::PRIVATE, Phrases::plain($name)) && (count(preg_split('/\s+/u', $label) ?: []) > 2 || !preg_match(self::PRIVATE, Phrases::plain($label)));
        }
        if ($type !== 'text' && $type !== 'search') {
            return false;
        }

        $asked = Phrases::plain($name . ' ' . $label);

        return !Settings::is_person_name_field($name) && !preg_match(self::PRIVATE, $asked)
            && (preg_match(self::MESSAGE, $asked) || Settings::count_links($value) > 0 || preg_match_all('/[\p{L}\p{N}]+/u', Phrases::whole($value)) >= self::WORDS);
    }

    /** The fields of the form an entry came from. @return array<string,array<string,mixed>> */
    public static function spec(int $form_id): array
    {
        return Validator::spec_for($form_id, (string) get_post_meta($form_id, '_cfl_form_html', true));
    }
}
