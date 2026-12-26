<?php
// languages/visitors/de.php — Deutsch. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'Deutsch',
    'send'  => 'Senden',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Kontakt' => ['Vor- und Nachname *', 'E-Mail *', 'Telefon', 'Nachricht *'],
        'Angebot' => ['Vor- und Nachname *', 'E-Mail *', 'Telefon *', 'Was brauchen Sie? *', 'Ort', 'Nachricht', 'Foto oder Zeichnung hochladen'],
        'Reservierung' => ['Vor- und Nachname *', 'E-Mail *', 'Telefon *', 'Datum *', 'Uhrzeit', 'Anzahl der Personen *', 'Anmerkung'],
        'Rückruf' => ['Name *', 'Telefon *', 'Wann dürfen wir anrufen: Vormittag, Nachmittag, Abend'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Bitte prüfen Sie die markierten Felder.',
        'Please fill in the “%s” field.' => 'Bitte füllen Sie das Feld „%s“ aus.',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Bitte schreiben Sie etwas mehr in „%1$s“ (mindestens %2$d Zeichen).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '„%1$s“ ist zu lang (höchstens %2$d Zeichen).',
        '“%s” must be a valid email address.' => '„%s“ muss eine gültige E-Mail-Adresse sein.',
        '“%s” must be a valid URL.' => '„%s“ muss eine gültige Webadresse sein.',
        '“%s” must be a number.' => '„%s“ muss eine Zahl sein.',
        '“%1$s” must be at least %2$s.' => '„%1$s“ muss mindestens %2$s sein.',
        '“%1$s” must be %2$s or less.' => '„%1$s“ darf höchstens %2$s sein.',
        '“%s” must be a valid phone number.' => '„%s“ muss eine gültige Telefonnummer sein.',
        '“%s” has an invalid selection.' => 'Die Auswahl in „%s“ ist ungültig.',
        'Please enter your full name.' => 'Bitte geben Sie Ihren vollständigen Namen ein.',
        'Please check the name you entered.' => 'Bitte prüfen Sie den eingegebenen Namen.',
        'Please use a permanent email address.' => 'Bitte verwenden Sie eine dauerhafte E-Mail-Adresse.',
        'Please remove the links from your message.' =>
            'Bitte entfernen Sie die Links aus Ihrer Nachricht.',
        'Please use at most %d link in your message.' =>
            'Bitte verwenden Sie höchstens %d Link in Ihrer Nachricht.',
        'Please use at most %d links in your message.' =>
            'Bitte verwenden Sie höchstens %d Links in Ihrer Nachricht.',
        'Your message contains content we cannot accept.' =>
            'Ihre Nachricht enthält Inhalte, die wir nicht annehmen können.',
        'Send' => 'Senden',
        'Sending…' => 'Wird gesendet…',
        'Contact us' => 'Kontakt aufnehmen',
        'Close' => 'Schließen',
        'Leave this field empty' => 'Lassen Sie dieses Feld leer',
        'Thank you — your message has been sent.' => 'Vielen Dank, Ihre Nachricht wurde gesendet.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Ihre Nachricht ist angekommen, aber die Benachrichtigung per E-Mail konnte nicht zugestellt werden.',
        'Submission failed. Please try again.' => 'Das Senden ist fehlgeschlagen. Bitte versuchen Sie es erneut.',
        'Network error. Please check your connection and try again.' =>
            'Netzwerkfehler. Bitte prüfen Sie Ihre Verbindung und versuchen Sie es erneut.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Ihre Nachricht konnte weder gespeichert noch gesendet werden. Bitte versuchen Sie es in ein paar Minuten erneut.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'Diese Nachricht haben wir bereits erhalten. Bitte warten Sie ein paar Minuten, bevor Sie sie erneut senden.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Ihre Nachricht wird bereits gesendet. Bitte warten Sie einen Moment, bevor Sie sie erneut senden.',
        'That was too quick — please take a moment and submit again.' =>
            'Das ging zu schnell. Bitte warten Sie einen Moment und senden Sie erneut.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Zu viele Sendungen von Ihrem Anschluss. Bitte warten Sie ein paar Minuten und versuchen Sie es erneut.',
        'Your session expired. Please reload the page and try again.' =>
            'Ihre Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'This form expired. Please reload the page and try again.' =>
            'Dieses Formular ist abgelaufen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'This form is not accepting submissions right now.' =>
            'Dieses Formular nimmt derzeit keine Nachrichten an.',
        'This form is no longer available.' => 'Dieses Formular ist nicht mehr verfügbar.',
        'Security check failed. Please reload the page and try again.' =>
            'Die Sicherheitsprüfung ist fehlgeschlagen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'Der Spamschutz wurde nicht geladen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'Spam protection check failed. Please try again.' =>
            'Die Spamprüfung ist fehlgeschlagen. Bitte versuchen Sie es erneut.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'Die Spamprüfung ist fehlgeschlagen. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Ihre Sendung sieht automatisch erzeugt aus. Bitte laden Sie die Seite neu und versuchen Sie es erneut.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'Dieses Formular kann nur von dieser Website gesendet werden. Bitte öffnen Sie die Seite erneut und senden Sie es von dort.',
        'Each file must be %s or smaller.' => 'Jede Datei darf höchstens %s groß sein.',
        'That file is too large. The limit is %s.' => 'Diese Datei ist zu groß. Die Grenze liegt bei %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'Dieser Dateityp ist nicht erlaubt. Erlaubt sind: %s.',
        'File upload failed. Please try again.' => 'Die Datei konnte nicht hochgeladen werden. Bitte versuchen Sie es erneut.',
        'The upload was interrupted. Please try again.' =>
            'Das Hochladen wurde unterbrochen. Bitte versuchen Sie es erneut.',
        'File uploads are not enabled for this site.' =>
            'Diese Website nimmt keine Dateien an.',
        'We received your message' => 'Wir haben Ihre Nachricht erhalten',
        'Hello' => 'Guten Tag',
        'Thank you for your message. We have received it and will answer you soon.' => 'Vielen Dank für Ihre Nachricht. Wir haben sie erhalten und antworten Ihnen bald.',
    ],
];
