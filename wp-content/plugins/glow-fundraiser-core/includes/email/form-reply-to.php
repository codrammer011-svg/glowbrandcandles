<?php
/**
 * Website form emails (Elementor forms: Contact Us, Wholesale, footer...) are sent from
 * the site's own address, and the forms have no Reply-To field picked, so hitting Reply
 * did not go to the visitor and staff had to copy the address out of the message.
 * Set Reply-To to the email the visitor typed into the form.
 *
 * A Reply-To already chosen in the form settings is kept, and a copy that goes to the
 * visitor themselves (the confirmation email) is left alone.
 */

defined('ABSPATH') || exit;

$GLOBALS['glow_form_reply_to'] = '';

/** Remember the visitor's email for the email being built (the headers filter has no record). */
add_filter('elementor_pro/forms/wp_mail_fields', function ($fields, $record) {
    $GLOBALS['glow_form_reply_to'] = '';
    foreach ((array) $record->get('fields') as $field) {
        $email = sanitize_email((string) ($field['value'] ?? ''));
        if ('email' !== ($field['type'] ?? '') || !is_email($email)) {
            continue;
        }
        if (false === stripos((string) ($fields['email_to'] ?? ''), $email)) {
            $GLOBALS['glow_form_reply_to'] = $email;
        }
        break;
    }
    return $fields;
}, 10, 2);

add_filter('elementor_pro/forms/wp_mail_headers', function ($headers) {
    $email = $GLOBALS['glow_form_reply_to'];
    $GLOBALS['glow_form_reply_to'] = '';
    if ('' === $email || !is_string($headers) || preg_match('/^Reply-To:[ \t]*\S/mi', $headers)) {
        return $headers;
    }
    $headers = preg_replace('/^Reply-To:[^\r\n]*(\r?\n)?/mi', '', $headers);
    return $headers . 'Reply-To: ' . $email . "\r\n";
});
