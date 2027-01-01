<?php
defined('ABSPATH') || exit;

/**
 * Once a fundraiser's first brochure order is in, its online store closes too,
 * not only Ship to Group. The chairperson can still place add-on brochure orders.
 * The flag is set by woo_processing_call_order() in legacy/theme-functions.php.
 */
function glow_fc_store_closed_by_brochure($fund_id) {
    return 'Yes' === get_user_meta(absint($fund_id), 'wc_first_catlog_order', true);
}

define('GLOW_FC_STORE_CLOSED_MESSAGE', "This fundraiser's online store is closed because the group's brochure order has been placed.");

add_action('woocommerce_checkout_process', function () {
    if ('Yes' !== ($_POST['wc_checkbox_field'] ?? '')
        || in_array('fundraiser', (array) wp_get_current_user()->roles, true)
        || 1 == ($_POST['installment_fee'] ?? 0)) { // Ship to Group has its own "closed" notice.
        return;
    }
    $fund_id = absint($_POST['fundraiser_field'] ?? 0);
    $fundraiser = $fund_id ? get_userdata($fund_id) : false;
    if (!$fundraiser || !in_array('fundraiser', (array) $fundraiser->roles, true)
        || '2' === (string) get_user_meta($fund_id, 'user_action_status', true)) { // legacy says "inactive"
        return;
    }
    if (glow_fc_store_closed_by_brochure($fund_id) && !wc_has_notice(GLOW_FC_STORE_CLOSED_MESSAGE, 'error')) {
        wc_add_notice(GLOW_FC_STORE_CLOSED_MESSAGE, 'error');
    }
}, 20);
