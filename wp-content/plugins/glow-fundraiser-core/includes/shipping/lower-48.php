<?php
/**
 * GLOW ships to the lower 48 states and DC only: no Alaska, Hawaii, overseas military
 * (APO/FPO), US territories or Canada.
 *
 * Checkout already drops those states (custom_us_states in legacy/theme-functions.php)
 * and the shipping zone only covers the 48 + DC. This file covers:
 *  - cart and checkout: a notice saying where GLOW ships, and checkout refuses an
 *    address outside the US or in AK / HI / territories / APO (also by ZIP code, since
 *    express pay and a mistyped state can still carry one through)
 *  - fundraiser registration / Join Us (User Registration forms): state dropdown
 *  - the fundraiser "Edit info" page: state dropdown (uses glow_lower48_state_names())
 *  - kit orders: glow_create_fundraiser_shipping_order() skips blocked addresses
 *  - any order with a blocked address is kept out of ShipStation and flagged by email.
 */

defined('ABSPATH') || exit;

/** Full names of the states GLOW ships to (lower 48 + District of Columbia). */
function glow_lower48_state_names() {
    $all = include WC()->plugin_path() . '/i18n/states.php';
    return array_values(array_diff_key($all['US'], array_flip(array('AK', 'HI', 'AA', 'AE', 'AP'))));
}

/**
 * Whether an address is outside the shipping area. Only known out-of-area values count:
 * an empty or unrecognised state is left alone, since older orders store full names.
 */
function glow_is_blocked_ship_address($country, $state, $postcode = '') {
    $country = strtoupper(trim((string) $country));
    if ('' !== $country && 'US' !== $country) {
        return true;
    }
    if (glow_is_blocked_ship_postcode($postcode)) {
        return true;
    }
    $state = strtolower(trim((string) $state));
    if ('' === $state) {
        return false;
    }
    $codes = array('ak', 'hi', 'aa', 'ae', 'ap', 'gu', 'pr', 'vi', 'as', 'mp', 'um', 'mh', 'pw', 'fm');
    if (in_array($state, $codes, true)) {
        return true;
    }
    return (bool) preg_match('/^(alaska|hawaii|armed forces|guam|puerto rico|(us |u\.s\. )?virgin islands|american samoa|northern mariana|marshall islands|palau|micronesia|alberta|british columbia|manitoba|new brunswick|newfoundland|northwest territories|nova scotia|nunavut|ontario|prince edward island|quebec|saskatchewan|yukon)/', $state);
}

/**
 * Whether a US ZIP code is outside the shipping area, by its first three digits:
 * Alaska 995-999, Hawaii 967-968, Pacific territories 969, Puerto Rico / Virgin Islands
 * 006-009, and military APO/FPO 090-098 (AE), 340 (AA), 962-966 (AP).
 */
function glow_is_blocked_ship_postcode($postcode) {
    if (!preg_match('/^\s*(\d{3})\d{2}(\s*-?\s*\d{4})?\s*$/', (string) $postcode, $m)) {
        return false;
    }
    $p = (int) $m[1];
    return $p >= 995 || ($p >= 962 && $p <= 969) || ($p >= 6 && $p <= 9) || ($p >= 90 && $p <= 98) || 340 === $p;
}

/** Shown on the cart and checkout pages so customers know before they order. */
function glow_ship_area_notice() {
    wc_print_notice('We ship to the lower 48 states and Washington, DC only. We do not ship to Alaska, Hawaii, US territories, APO/FPO addresses or anywhere outside the United States, and we cannot accept orders for those addresses.', 'notice');
}
add_action('woocommerce_before_cart', 'glow_ship_area_notice', 5);
add_action('woocommerce_before_checkout_form', 'glow_ship_area_notice', 5);

/** Refuse checkout when the billing or shipping address is outside the shipping area. */
add_action('woocommerce_after_checkout_validation', function ($data, $errors) {
    $types = array('billing');
    if (!empty($data['ship_to_different_address'])) {
        $types[] = 'shipping';
    }
    foreach ($types as $type) {
        $country = strtoupper(trim((string) ($data[$type . '_country'] ?? '')));
        $state   = $data[$type . '_state'] ?? '';
        $zip     = $data[$type . '_postcode'] ?? '';
        if ('' !== $country && 'US' !== $country) {
            $errors->add('glow_outside_us', 'We do not ship outside the United States, so we cannot accept orders with an address outside the US.');
            return;
        }
        if (glow_is_blocked_ship_address($country, $state, $zip)) {
            $errors->add('glow_outside_ship_area', 'We do not ship to Alaska, Hawaii, US territories or APO/FPO addresses, so we cannot accept orders for this address. We ship to the lower 48 states and Washington, DC only.');
            return;
        }
    }
}, 10, 2);

/** User Registration state dropdowns (fundraiser registration, Join Us): lower 48 + DC only. */
add_filter('user_registration_form_field_args', function ($args) {
    if (empty($args['options']) || !is_array($args['options']) || 'select' !== ($args['type'] ?? '')) {
        return $args;
    }
    $options = $args['options'];
    if (!in_array('Texas', $options, true) || !in_array('Alaska', $options, true)) {
        return $args; // not a US state list
    }
    // Keys are the submitted values ("Texas" => "Texas"), so keep them as they are.
    $keep = glow_lower48_state_names();
    $args['options'] = array_filter($options, function ($o) use ($keep) {
        return in_array($o, $keep, true) || 0 === stripos((string) $o, 'Please select') || '' === trim((string) $o);
    });
    return $args;
});

/** Never send an order with an out-of-area address to ShipStation; flag it once instead. */
add_filter('woocommerce_shipstation_export_order', function ($export, $order_id) {
    if (!$export) {
        return $export;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return $export;
    }
    $ship    = (bool) $order->get_shipping_address_1();
    $country = $ship ? $order->get_shipping_country() : $order->get_billing_country();
    $state   = $ship ? $order->get_shipping_state() : $order->get_billing_state();
    $zip     = $ship ? $order->get_shipping_postcode() : $order->get_billing_postcode();
    if (!glow_is_blocked_ship_address($country, $state, $zip)) {
        return $export;
    }
    if (!$order->get_meta('_glow_outside_ship_area')) {
        $where = trim($state . ' ' . $zip . ' ' . $country);
        $order->update_meta_data('_glow_outside_ship_area', $where);
        $order->save_meta_data();
        $order->add_order_note(sprintf('Not sent to ShipStation: the address is outside the shipping area (%s). GLOW ships to the lower 48 states and DC only.', $where));
        wp_mail(
            get_option('admin_email'),
            sprintf('[GLOW] Order #%d not sent to ShipStation: address outside shipping area', $order->get_id()),
            sprintf("Order #%d has an address in %s, which is outside the shipping area (lower 48 states and DC only), so it was not sent to ShipStation.\n\n%s", $order->get_id(), $where, admin_url('post.php?post=' . $order->get_id() . '&action=edit'))
        );
    }
    return false;
}, 20, 2);
