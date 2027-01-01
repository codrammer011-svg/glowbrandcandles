<?php
/**
 * Plugin Name: Glow Brochure Profit Policy
 * Description: Shared 150-item threshold for all brochure collections.
 */
defined('ABSPATH') || exit;
define('GLOW_BROCHURE_PROFIT_MIN_ITEMS', 150);

function glow_brochure_profit_rate($total_items) {
    return (int) $total_items >= GLOW_BROCHURE_PROFIT_MIN_ITEMS ? 50 : 40;
}

/** Count every product line, rather than the last line of a mixed brochure order. */
function glow_brochure_order_quantity($order) {
    if (!is_object($order) || !method_exists($order, 'get_items')) {
        $id = is_object($order) && isset($order->ID) ? $order->ID : $order;
        $order = function_exists('wc_get_order') && is_numeric($id) ? wc_get_order($id) : false;
    }
    if (!$order) {
        return 0;
    }
    $quantity = 0;
    foreach ($order->get_items('line_item') as $item) {
        $quantity += max(0, (int) $item->get_quantity());
    }
    return $quantity;
}

/**
 * An add-on brochure order keeps the profit rate of the group's earlier brochure
 * order: once a live brochure order earned 50%, later ones do too. Cancelled and
 * unpaid orders do not count.
 */
function glow_brochure_earned_50_before($fundraiser_id) {
    if (!$fundraiser_id || !function_exists('wc_get_orders')) {
        return false;
    }
    $statuses = array_diff(array_keys(wc_get_order_statuses()), array('wc-cancelled', 'wc-failed', 'wc-pending', 'wc-refunded', 'wc-checkout-draft'));
    return (bool) wc_get_orders(array(
        'customer_id' => (int) $fundraiser_id,
        'status'      => $statuses,
        'meta_key'    => 'new_catalog_order_50_percent',
        'meta_value'  => 'Yes',
        'limit'       => 1,
        'return'      => 'ids',
    ));
}
