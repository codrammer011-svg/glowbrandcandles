<?php
/**
 * Tracking email body, used in place of WooCommerce's customer-note templates.
 * Loaded by tracking-note-email.php with the same variables.
 */

defined('ABSPATH') || exit;

$glow_ship  = glow_tracking_note_parse($customer_note);
$glow_first = $order->get_billing_first_name();
$glow_hi    = $glow_first !== '' ? 'Hi ' . $glow_first . ',' : 'Hi,';
$glow_part  = $glow_ship['quantity'] > 0 && $glow_ship['quantity'] < $order->get_item_count();
$glow_intro = $glow_part ? 'Part of your order has shipped.' : 'Your order has shipped.';
$glow_url   = function_exists('glow_tracking_url') ? glow_tracking_url($glow_ship['carrier'], $glow_ship['number']) : '';
$glow_rows  = array(
    'Order number'    => '#' . $order->get_order_number(),
    'Carrier'         => $glow_ship['carrier'],
    'Ship date'       => $glow_ship['date'],
    'Tracking number' => $glow_ship['number'],
);

if ($plain_text) {
    echo esc_html(wp_strip_all_tags($email_heading)) . "\n\n" . esc_html($glow_hi) . "\n\n" . esc_html($glow_intro) . "\n\n";
    foreach ($glow_rows as $glow_label => $glow_value) {
        echo esc_html($glow_label . ': ' . $glow_value) . "\n";
    }
    if ($glow_url) {
        echo "\nTrack your package: " . esc_url_raw($glow_url) . "\n";
    }
    if ($additional_content) {
        echo "\n" . esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n";
    }
    echo "\n" . wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text')));
    return;
}

do_action('woocommerce_email_header', $email_heading, $email); ?>
<p><?php echo esc_html($glow_hi); ?></p>
<p><?php echo esc_html($glow_intro); ?></p>
<p>
<?php foreach ($glow_rows as $glow_label => $glow_value) : ?>
<b><?php echo esc_html($glow_label); ?>:</b> <?php echo esc_html($glow_value); ?><br>
<?php endforeach; ?>
</p>
<?php if ($glow_url) : ?>
<p><a href="<?php echo esc_url($glow_url); ?>" target="_blank">Track your package</a></p>
<?php endif;
if ($additional_content) {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
}
do_action('woocommerce_email_footer', $email);
