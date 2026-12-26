<?php
// languages/visitors/sq.php — Shqip. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'Shqip',
    'send'  => 'Dërgo',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Kontakt' => ['Emri dhe mbiemri *', 'Email *', 'Telefoni', 'Mesazhi *'],
        'Ofertë' => ['Emri dhe mbiemri *', 'Email *', 'Telefoni *', 'Çfarë ju nevojitet? *', 'Qyteti', 'Mesazhi', 'Bashkëngjitni një foto ose një vizatim'],
        'Rezervim' => ['Emri dhe mbiemri *', 'Email *', 'Telefoni *', 'Data *', 'Ora', 'Numri i personave *', 'Shënime'],
        'Më telefononi' => ['Emri *', 'Telefoni *', 'Kur t\'ju telefonojmë: Paradite, Pasdite, Në mbrëmje'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Ju lutemi kontrolloni fushat e shënuara.',
        'Please fill in the “%s” field.' => 'Ju lutemi plotësoni fushën «%s».',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Ju lutemi shkruani pak më shumë te «%1$s» (të paktën %2$d shkronja).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '«%1$s» është shumë e gjatë (më së shumti %2$d shkronja).',
        '“%s” must be a valid email address.' => '«%s» duhet të jetë një adresë email-i e vlefshme.',
        '“%s” must be a valid URL.' => '«%s» duhet të jetë një adresë interneti e vlefshme.',
        '“%s” must be a number.' => '«%s» duhet të jetë një numër.',
        '“%1$s” must be at least %2$s.' => '«%1$s» duhet të jetë të paktën %2$s.',
        '“%1$s” must be %2$s or less.' => '«%1$s» duhet të jetë më së shumti %2$s.',
        '“%s” must be a valid phone number.' => '«%s» duhet të jetë një numër telefoni i vlefshëm.',
        '“%s” has an invalid selection.' => 'Zgjedhja te «%s» nuk është e vlefshme.',
        'Please enter your full name.' => 'Ju lutemi shkruani emrin tuaj të plotë.',
        'Please check the name you entered.' => 'Ju lutemi kontrolloni emrin që shkruat.',
        'Please use a permanent email address.' => 'Ju lutemi përdorni një adresë email-i të përhershme.',
        'Please remove the links from your message.' =>
            'Ju lutemi hiqni lidhjet (linqet) nga mesazhi juaj.',
        'Please use at most %d link in your message.' =>
            'Ju lutemi përdorni më së shumti %d lidhje (link) në mesazhin tuaj.',
        'Please use at most %d links in your message.' =>
            'Ju lutemi përdorni më së shumti %d lidhje (linqe) në mesazhin tuaj.',
        'Your message contains content we cannot accept.' =>
            'Mesazhi juaj ka përmbajtje që nuk mund ta pranojmë.',
        'Send' => 'Dërgo',
        'Sending…' => 'Po dërgohet…',
        'Contact us' => 'Na kontaktoni',
        'Close' => 'Mbyll',
        'Leave this field empty' => 'Lëreni bosh këtë fushë',
        'Thank you — your message has been sent.' => 'Faleminderit, mesazhi juaj u dërgua.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Mesazhi juaj u mor, por email-i i njoftimit nuk mund të dërgohej.',
        'Submission failed. Please try again.' => 'Dërgimi dështoi. Ju lutemi provoni përsëri.',
        'Network error. Please check your connection and try again.' =>
            'Gabim në rrjet. Ju lutemi kontrolloni lidhjen dhe provoni përsëri.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Mesazhi juaj nuk mund të ruhej apo të dërgohej. Ju lutemi provoni përsëri pas pak minutash.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'E kemi marrë tashmë këtë mesazh. Ju lutemi prisni pak minuta para se ta dërgoni përsëri.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Mesazhi juaj po dërgohet. Ju lutemi prisni një çast dhe kontrolloni para se ta dërgoni përsëri.',
        'That was too quick — please take a moment and submit again.' =>
            'Ishte shumë shpejt. Ju lutemi prisni një çast dhe dërgojeni përsëri.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Shumë dërgime nga lidhja juaj. Ju lutemi prisni pak minuta dhe provoni përsëri.',
        'Your session expired. Please reload the page and try again.' =>
            'Sesioni juaj skadoi. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'This form expired. Please reload the page and try again.' =>
            'Ky formular skadoi. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'This form is not accepting submissions right now.' =>
            'Ky formular nuk pranon mesazhe për momentin.',
        'This form is no longer available.' => 'Ky formular nuk është më i disponueshëm.',
        'Security check failed. Please reload the page and try again.' =>
            'Kontrolli i sigurisë dështoi. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'Mbrojtja nga spam-i nuk u ngarkua. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'Spam protection check failed. Please try again.' =>
            'Kontrolli kundër spam-it dështoi. Ju lutemi provoni përsëri.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'Kontrolli kundër spam-it dështoi. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Dërgimi juaj duket automatik. Ju lutemi ringarkoni faqen dhe provoni përsëri.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'Ky formular mund të dërgohet vetëm nga kjo faqe interneti. Ju lutemi hapeni përsëri faqen dhe dërgojeni që andej.',
        'Each file must be %s or smaller.' => 'Çdo skedar mund të jetë më së shumti %s.',
        'That file is too large. The limit is %s.' => 'Ky skedar është shumë i madh. Kufiri është %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'Ky lloj skedari nuk lejohet. Llojet e lejuara: %s.',
        'File upload failed. Please try again.' => 'Ngarkimi i skedarit dështoi. Ju lutemi provoni përsëri.',
        'The upload was interrupted. Please try again.' =>
            'Ngarkimi u ndërpre. Ju lutemi provoni përsëri.',
        'File uploads are not enabled for this site.' =>
            'Kjo faqe interneti nuk pranon skedarë.',
        'We received your message' => 'E morëm mesazhin tuaj',
        'Hello' => 'Përshëndetje',
        'Thank you for your message. We have received it and will answer you soon.' => 'Faleminderit për mesazhin. E morëm dhe do t\'ju përgjigjemi së shpejti.',
    ],
];
