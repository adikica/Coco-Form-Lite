<?php
// languages/visitors/es.php — Español. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'Español',
    'send'  => 'Enviar',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Contacto' => ['Nombre y apellidos *', 'Correo electrónico *', 'Teléfono', 'Mensaje *'],
        'Presupuesto' => ['Nombre y apellidos *', 'Correo electrónico *', 'Teléfono *', '¿Qué necesita? *', 'Ciudad', 'Mensaje', 'Adjuntar una foto o un plano'],
        'Reserva' => ['Nombre y apellidos *', 'Correo electrónico *', 'Teléfono *', 'Fecha *', 'Hora', 'Número de personas *', 'Nota'],
        'Llámenme' => ['Nombre *', 'Teléfono *', 'Cuándo llamarle: Mañana, Tarde, Noche'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Revise los campos marcados.',
        'Please fill in the “%s” field.' => 'Rellene el campo «%s».',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Escriba un poco más en «%1$s» (al menos %2$d caracteres).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '«%1$s» es demasiado largo (máximo %2$d caracteres).',
        '“%s” must be a valid email address.' => '«%s» debe ser una dirección de correo válida.',
        '“%s” must be a valid URL.' => '«%s» debe ser una dirección web válida.',
        '“%s” must be a number.' => '«%s» debe ser un número.',
        '“%1$s” must be at least %2$s.' => '«%1$s» debe ser como mínimo %2$s.',
        '“%1$s” must be %2$s or less.' => '«%1$s» debe ser como máximo %2$s.',
        '“%s” must be a valid phone number.' => '«%s» debe ser un número de teléfono válido.',
        '“%s” has an invalid selection.' => 'La opción elegida en «%s» no es válida.',
        'Please enter your full name.' => 'Escriba su nombre completo.',
        'Please check the name you entered.' => 'Revise el nombre que ha escrito.',
        'Please use a permanent email address.' => 'Use una dirección de correo permanente.',
        'Please remove the links from your message.' =>
            'Quite los enlaces de su mensaje.',
        'Please use at most %d link in your message.' =>
            'Use como máximo %d enlace en su mensaje.',
        'Please use at most %d links in your message.' =>
            'Use como máximo %d enlaces en su mensaje.',
        'Your message contains content we cannot accept.' =>
            'Su mensaje contiene algo que no podemos aceptar.',
        'Send' => 'Enviar',
        'Sending…' => 'Enviando…',
        'Contact us' => 'Contáctenos',
        'Close' => 'Cerrar',
        'Leave this field empty' => 'Deje este campo vacío',
        'Thank you — your message has been sent.' => 'Gracias, su mensaje se ha enviado.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Hemos recibido su mensaje, pero no se pudo enviar el correo de aviso.',
        'Submission failed. Please try again.' => 'No se pudo enviar. Inténtelo de nuevo.',
        'Network error. Please check your connection and try again.' =>
            'Error de red. Compruebe su conexión e inténtelo de nuevo.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Su mensaje no se pudo guardar ni enviar. Inténtelo de nuevo en unos minutos.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'Ya hemos recibido ese mensaje. Espere unos minutos antes de enviarlo otra vez.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Su mensaje ya se está enviando. Espere un momento y compruébelo antes de enviarlo otra vez.',
        'That was too quick — please take a moment and submit again.' =>
            'Ha sido demasiado rápido. Espere un momento y envíelo de nuevo.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Demasiados envíos desde su conexión. Espere unos minutos e inténtelo de nuevo.',
        'Your session expired. Please reload the page and try again.' =>
            'Su sesión ha caducado. Recargue la página e inténtelo de nuevo.',
        'This form expired. Please reload the page and try again.' =>
            'Este formulario ha caducado. Recargue la página e inténtelo de nuevo.',
        'This form is not accepting submissions right now.' =>
            'Este formulario no admite envíos en este momento.',
        'This form is no longer available.' => 'Este formulario ya no está disponible.',
        'Security check failed. Please reload the page and try again.' =>
            'La comprobación de seguridad ha fallado. Recargue la página e inténtelo de nuevo.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'La protección contra el spam no se ha cargado. Recargue la página e inténtelo de nuevo.',
        'Spam protection check failed. Please try again.' =>
            'La comprobación contra el spam ha fallado. Inténtelo de nuevo.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'La comprobación contra el spam ha fallado. Recargue la página e inténtelo de nuevo.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Su envío parece automático. Recargue la página e inténtelo de nuevo.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'Este formulario solo se puede enviar desde este sitio. Abra de nuevo la página y envíelo desde allí.',
        'Each file must be %s or smaller.' => 'Cada archivo debe ocupar %s como máximo.',
        'That file is too large. The limit is %s.' => 'Ese archivo es demasiado grande. El límite es %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'Ese tipo de archivo no está permitido. Tipos admitidos: %s.',
        'File upload failed. Please try again.' => 'No se pudo subir el archivo. Inténtelo de nuevo.',
        'The upload was interrupted. Please try again.' =>
            'La subida se ha interrumpido. Inténtelo de nuevo.',
        'File uploads are not enabled for this site.' =>
            'Este sitio no admite archivos.',
        'We received your message' => 'Hemos recibido su mensaje',
        'Hello' => 'Hola',
        'Thank you for your message. We have received it and will answer you soon.' => 'Gracias por su mensaje. Lo hemos recibido y le responderemos pronto.',
    ],
];
