<?php
// languages/visitors/en.php — English. How to add a language: README.md › Languages.
if (!defined('ABSPATH')) { exit; }

return [
    'name'  => 'English',
    'send'  => 'Send',

    // «Start from a list» in the form editor. * = must be filled in; answers to choose from stand after a colon.
    'lists' => [
        'Contact' => ['Full name *', 'Email *', 'Phone', 'Message *'],
        'Quote' => ['Full name *', 'Email *', 'Phone *', 'What do you need? *', 'City', 'Message', 'Attach a photo or a drawing'],
        'Booking' => ['Full name *', 'Email *', 'Phone *', 'Date *', 'Time', 'Number of people *', 'Note'],
        'Call me back' => ['Name *', 'Phone *', 'Best time to call: Morning, Afternoon, Evening'],
    ],

    // Everything the plugin itself says to a visitor. %s, %1$s and %2$d stand for a name or a number: keep them.
    'texts' => [
        'Please check the marked fields.' => 'Please check the marked fields.',
        'Please fill in the “%s” field.' => 'Please fill in the “%s” field.',
        'Please write a little more in “%1$s” (at least %2$d characters).' =>
            'Please write a little more in “%1$s” (at least %2$d characters).',
        '“%1$s” is too long (maximum %2$d characters).' =>
            '“%1$s” is too long (maximum %2$d characters).',
        '“%s” must be a valid email address.' => '“%s” must be a valid email address.',
        '“%s” must be a valid URL.' => '“%s” must be a valid URL.',
        '“%s” must be a number.' => '“%s” must be a number.',
        '“%1$s” must be at least %2$s.' => '“%1$s” must be at least %2$s.',
        '“%1$s” must be %2$s or less.' => '“%1$s” must be %2$s or less.',
        '“%s” must be a valid phone number.' => '“%s” must be a valid phone number.',
        '“%s” has an invalid selection.' => '“%s” has an invalid selection.',
        'Please enter your full name.' => 'Please enter your full name.',
        'Please check the name you entered.' => 'Please check the name you entered.',
        'Please use a permanent email address.' => 'Please use a permanent email address.',
        'Please remove the links from your message.' =>
            'Please remove the links from your message.',
        'Please use at most %d link in your message.' =>
            'Please use at most %d link in your message.',
        'Please use at most %d links in your message.' =>
            'Please use at most %d links in your message.',
        'Your message contains content we cannot accept.' =>
            'Your message contains content we cannot accept.',
        'Send' => 'Send',
        'Sending…' => 'Sending…',
        'Contact us' => 'Contact us',
        'Close' => 'Close',
        'Leave this field empty' => 'Leave this field empty',
        'Thank you — your message has been sent.' => 'Thank you — your message has been sent.',
        'Your message was received, but the notification email could not be delivered.' =>
            'Your message was received, but the notification email could not be delivered.',
        'Submission failed. Please try again.' => 'Submission failed. Please try again.',
        'Network error. Please check your connection and try again.' =>
            'Network error. Please check your connection and try again.',
        'Your message could not be saved or sent. Please try again in a few minutes.' =>
            'Your message could not be saved or sent. Please try again in a few minutes.',
        'We already received that message. Please wait a few minutes before sending it again.' =>
            'We already received that message. Please wait a few minutes before sending it again.',
        'Your message is already being sent. Please wait a moment and check before sending it again.' =>
            'Your message is already being sent. Please wait a moment and check before sending it again.',
        'That was too quick — please take a moment and submit again.' =>
            'That was too quick — please take a moment and submit again.',
        'Too many submissions from your connection. Please wait a few minutes and try again.' =>
            'Too many submissions from your connection. Please wait a few minutes and try again.',
        'Your session expired. Please reload the page and try again.' =>
            'Your session expired. Please reload the page and try again.',
        'This form expired. Please reload the page and try again.' =>
            'This form expired. Please reload the page and try again.',
        'This form is not accepting submissions right now.' =>
            'This form is not accepting submissions right now.',
        'This form is no longer available.' => 'This form is no longer available.',
        'Security check failed. Please reload the page and try again.' =>
            'Security check failed. Please reload the page and try again.',
        'Spam protection did not load. Please reload the page and try again.' =>
            'Spam protection did not load. Please reload the page and try again.',
        'Spam protection check failed. Please try again.' =>
            'Spam protection check failed. Please try again.',
        'Spam protection check failed. Please reload the page and try again.' =>
            'Spam protection check failed. Please reload the page and try again.',
        'Your submission looks automated. Please reload the page and try again.' =>
            'Your submission looks automated. Please reload the page and try again.',
        'This form can only be sent from this website. Please open the page again and send it from there.' =>
            'This form can only be sent from this website. Please open the page again and send it from there.',
        'Each file must be %s or smaller.' => 'Each file must be %s or smaller.',
        'That file is too large. The limit is %s.' => 'That file is too large. The limit is %s.',
        'That file type is not allowed. Accepted types: %s.' =>
            'That file type is not allowed. Accepted types: %s.',
        'File upload failed. Please try again.' => 'File upload failed. Please try again.',
        'The upload was interrupted. Please try again.' =>
            'The upload was interrupted. Please try again.',
        'File uploads are not enabled for this site.' =>
            'File uploads are not enabled for this site.',
        'We received your message' => 'We received your message',
        'Hello' => 'Hello',
        'Thank you for your message. We have received it and will answer you soon.' => 'Thank you for your message. We have received it and will answer you soon.',
    ],
];
