<?php
// languages/visitors/fr.php — Français. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'Français',
    'send'  => 'Envoyer',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Contact' => ['Nom et prénom *', 'E-mail *', 'Téléphone', 'Message *'],
        'Devis' => ['Nom et prénom *', 'E-mail *', 'Téléphone *', 'De quoi avez-vous besoin ? *', 'Ville', 'Message', 'Joindre une photo ou un plan'],
        'Réservation' => ['Nom et prénom *', 'E-mail *', 'Téléphone *', 'Date *', 'Heure', 'Nombre de personnes *', 'Remarque'],
        'Rappelez-moi' => ['Nom *', 'Téléphone *', 'Quand vous appeler: Matin, Après-midi, Soir'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Contrôlez les champs signalés.',
        'Please fill in the “%s” field.' => 'Remplissez le champ « %s ».',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Écrivez un peu plus dans « %1$s » (au moins %2$d caractères).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '« %1$s » est trop long (%2$d caractères au maximum).',
        '“%s” must be a valid email address.' => '« %s » doit être une adresse e-mail valide.',
        '“%s” must be a valid URL.' => '« %s » doit être une adresse web valide.',
        '“%s” must be a number.' => '« %s » doit être un nombre.',
        '“%1$s” must be at least %2$s.' => '« %1$s » doit être au moins %2$s.',
        '“%1$s” must be %2$s or less.' => '« %1$s » doit être au plus %2$s.',
        '“%s” must be a valid phone number.' => '« %s » doit être un numéro de téléphone valide.',
        '“%s” has an invalid selection.' => 'Le choix fait dans « %s » n\'est pas valide.',
        'Please enter your full name.' => 'Indiquez votre nom complet.',
        'Please check the name you entered.' => 'Vérifiez le nom que vous avez saisi.',
        'Please use a permanent email address.' => 'Utilisez une adresse e-mail permanente.',
        'Please remove the links from your message.' =>
            'Retirez les liens de votre message.',
        'Please use at most %d link in your message.' =>
            'Utilisez au maximum %d lien dans votre message.',
        'Please use at most %d links in your message.' =>
            'Utilisez au maximum %d liens dans votre message.',
        'Your message contains content we cannot accept.' =>
            'Votre message contient un contenu que nous ne pouvons pas accepter.',
        'Send' => 'Envoyer',
        'Sending…' => 'Envoi en cours…',
        'Contact us' => 'Contactez-nous',
        'Close' => 'Fermer',
        'Leave this field empty' => 'Laissez ce champ vide',
        'Thank you — your message has been sent.' => 'Merci, votre message a bien été envoyé.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Votre message a été reçu, mais l\'e-mail de notification n\'a pas pu être envoyé.',
        'Submission failed. Please try again.' => 'L\'envoi a échoué. Réessayez.',
        'Network error. Please check your connection and try again.' =>
            'Erreur de réseau. Vérifiez votre connexion et réessayez.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Votre message n\'a pas pu être enregistré ni envoyé. Réessayez dans quelques minutes.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'Nous avons déjà reçu ce message. Attendez quelques minutes avant de l\'envoyer à nouveau.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Votre message est en cours d\'envoi. Attendez un instant et vérifiez avant de l\'envoyer à nouveau.',
        'That was too quick — please take a moment and submit again.' =>
            'C\'était trop rapide. Attendez un instant, puis renvoyez.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Trop d\'envois depuis votre connexion. Attendez quelques minutes et réessayez.',
        'Your session expired. Please reload the page and try again.' =>
            'Votre session a expiré. Rechargez la page et réessayez.',
        'This form expired. Please reload the page and try again.' =>
            'Ce formulaire a expiré. Rechargez la page et réessayez.',
        'This form is not accepting submissions right now.' =>
            'Ce formulaire n\'accepte pas d\'envois pour le moment.',
        'This form is no longer available.' => 'Ce formulaire n\'est plus disponible.',
        'Security check failed. Please reload the page and try again.' =>
            'Le contrôle de sécurité a échoué. Rechargez la page et réessayez.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'La protection anti-spam ne s\'est pas chargée. Rechargez la page et réessayez.',
        'Spam protection check failed. Please try again.' =>
            'Le contrôle anti-spam a échoué. Réessayez.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'Le contrôle anti-spam a échoué. Rechargez la page et réessayez.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Votre envoi semble automatique. Rechargez la page et réessayez.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'Ce formulaire ne peut être envoyé que depuis ce site. Ouvrez à nouveau la page et envoyez-le de là.',
        'Each file must be %s or smaller.' => 'Chaque fichier doit faire %s au maximum.',
        'That file is too large. The limit is %s.' => 'Ce fichier est trop volumineux. La limite est de %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'Ce type de fichier n\'est pas accepté. Types acceptés : %s.',
        'File upload failed. Please try again.' => 'L\'envoi du fichier a échoué. Réessayez.',
        'The upload was interrupted. Please try again.' =>
            'L\'envoi du fichier a été interrompu. Réessayez.',
        'File uploads are not enabled for this site.' =>
            'Ce site n\'accepte pas de fichiers.',
        'We received your message' => 'Nous avons bien reçu votre message',
        'Hello' => 'Bonjour',
        'Thank you for your message. We have received it and will answer you soon.' => 'Merci pour votre message. Nous l\'avons bien reçu et vous répondrons bientôt.',
    ],
];
