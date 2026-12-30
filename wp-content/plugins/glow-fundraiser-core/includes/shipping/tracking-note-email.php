<?php
/**
 * The tracking email ShipStation triggers (WooCommerce "Customer note") shows the order
 * number and tracking details only: no products, prices or addresses.
 *
 * Only the email changes. The order note saved on the order keeps the full text, and
 * notes written by hand in admin still use WooCommerce's normal email.
 */

defined('ABSPATH') || exit;

/**
 * Shipment details from ShipStation's note, or null for any other note.
 *
 * @param string $note "Item (SKU) x 1, Item (SKU) x 2 shipped via UPS on December 9, 2026 with tracking number 1Z..."
 */
function glow_tracking_note_parse($note) {
    if (!preg_match('/^(.+) shipped via (.+?) on (.+?) with tracking number ([^\s.]+)\.?(?: \(Shipstation\)\.?)?$/s', trim((string) $note), $m)) {
        return null;
    }
    preg_match_all('/ x (\d+)(?=, |$)/', $m[1], $quantities);
    return array(
        'carrier'  => $m[2],
        'date'     => $m[3],
        'number'   => $m[4],
        'quantity' => array_sum($quantities[1]), // 0 when the note does not list items.
    );
}

add_filter('wc_get_template', function ($template, $name, $args) {
    if (in_array($name, array('emails/customer-note.php', 'emails/plain/customer-note.php'), true)
        && isset($args['customer_note'], $args['order']) && $args['order'] instanceof WC_Order
        && glow_tracking_note_parse($args['customer_note'])) {
        return __DIR__ . '/tracking-note-email-template.php';
    }
    return $template;
}, 20, 3);
