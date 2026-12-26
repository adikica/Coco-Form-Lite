<?php
// languages/visitors/it.php — Italiano. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'Italiano',
    'send'  => 'Invia',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Contatto' => ['Nome e cognome *', 'Email *', 'Telefono', 'Messaggio *'],
        'Preventivo' => ['Nome e cognome *', 'Email *', 'Telefono *', 'Di cosa ha bisogno? *', 'Città', 'Messaggio', 'Allega una foto o un disegno'],
        'Prenotazione' => ['Nome e cognome *', 'Email *', 'Telefono *', 'Data *', 'Orario', 'Numero di persone *', 'Note'],
        'Richiamatemi' => ['Nome *', 'Telefono *', 'Quando chiamare: Mattina, Pomeriggio, Sera'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Controlli i campi segnalati.',
        'Please fill in the “%s” field.' => 'Compili il campo «%s».',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Scriva qualcosa in più in «%1$s» (almeno %2$d caratteri).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '«%1$s» è troppo lungo (massimo %2$d caratteri).',
        '“%s” must be a valid email address.' => '«%s» deve essere un indirizzo email valido.',
        '“%s” must be a valid URL.' => '«%s» deve essere un indirizzo web valido.',
        '“%s” must be a number.' => '«%s» deve essere un numero.',
        '“%1$s” must be at least %2$s.' => '«%1$s» deve essere almeno %2$s.',
        '“%1$s” must be %2$s or less.' => '«%1$s» deve essere al massimo %2$s.',
        '“%s” must be a valid phone number.' => '«%s» deve essere un numero di telefono valido.',
        '“%s” has an invalid selection.' => 'La scelta in «%s» non è valida.',
        'Please enter your full name.' => 'Scriva il suo nome completo.',
        'Please check the name you entered.' => 'Controlli il nome inserito.',
        'Please use a permanent email address.' => 'Usi un indirizzo email permanente.',
        'Please remove the links from your message.' =>
            'Tolga i link dal suo messaggio.',
        'Please use at most %d link in your message.' =>
            'Usi al massimo %d link nel suo messaggio.',
        'Please use at most %d links in your message.' =>
            'Usi al massimo %d link nel suo messaggio.',
        'Your message contains content we cannot accept.' =>
            'Il suo messaggio contiene qualcosa che non possiamo accettare.',
        'Send' => 'Invia',
        'Sending…' => 'Invio in corso…',
        'Contact us' => 'Contattaci',
        'Close' => 'Chiudi',
        'Leave this field empty' => 'Lasci vuoto questo campo',
        'Thank you — your message has been sent.' => 'Grazie, il suo messaggio è stato inviato.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Il suo messaggio è stato ricevuto, ma non è stato possibile inviare l\'email di notifica.',
        'Submission failed. Please try again.' => 'Invio non riuscito. Riprovi.',
        'Network error. Please check your connection and try again.' =>
            'Errore di rete. Controlli la connessione e riprovi.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Non è stato possibile salvare né inviare il suo messaggio. Riprovi tra qualche minuto.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'Abbiamo già ricevuto questo messaggio. Attenda qualche minuto prima di inviarlo di nuovo.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Il suo messaggio è già in fase di invio. Attenda un momento e controlli prima di inviarlo di nuovo.',
        'That was too quick — please take a moment and submit again.' =>
            'È stato troppo veloce. Attenda un momento e invii di nuovo.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Troppi invii dalla sua connessione. Attenda qualche minuto e riprovi.',
        'Your session expired. Please reload the page and try again.' =>
            'La sessione è scaduta. Ricarichi la pagina e riprovi.',
        'This form expired. Please reload the page and try again.' =>
            'Questo modulo è scaduto. Ricarichi la pagina e riprovi.',
        'This form is not accepting submissions right now.' =>
            'Questo modulo al momento non accetta messaggi.',
        'This form is no longer available.' => 'Questo modulo non è più disponibile.',
        'Security check failed. Please reload the page and try again.' =>
            'Il controllo di sicurezza non è riuscito. Ricarichi la pagina e riprovi.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'La protezione antispam non si è caricata. Ricarichi la pagina e riprovi.',
        'Spam protection check failed. Please try again.' =>
            'Il controllo antispam non è riuscito. Riprovi.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'Il controllo antispam non è riuscito. Ricarichi la pagina e riprovi.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Il suo invio sembra automatico. Ricarichi la pagina e riprovi.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'Questo modulo si può inviare solo da questo sito. Riapra la pagina e lo invii da lì.',
        'Each file must be %s or smaller.' => 'Ogni file può essere al massimo di %s.',
        'That file is too large. The limit is %s.' => 'Questo file è troppo grande. Il limite è %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'Questo tipo di file non è ammesso. Tipi ammessi: %s.',
        'File upload failed. Please try again.' => 'Caricamento del file non riuscito. Riprovi.',
        'The upload was interrupted. Please try again.' =>
            'Il caricamento si è interrotto. Riprovi.',
        'File uploads are not enabled for this site.' =>
            'Questo sito non accetta file.',
        'We received your message' => 'Abbiamo ricevuto il suo messaggio',
        'Hello' => 'Buongiorno',
        'Thank you for your message. We have received it and will answer you soon.' => 'Grazie per il suo messaggio. Lo abbiamo ricevuto e le risponderemo presto.',
    ],
];
