<?php
/**
 * Plugin Name: GLOW Flash API
 * Description: REST API for the GLOW Flash mobile app (login, fundraisers, sellers, dashboards, app checkout). Additive only: it reads and writes the same user and order data the website already uses and does not change any website page.
 * Version: 1.3.0
 * Author: GLOW Flash app team
 * Requires PHP: 7.4
 *
 * 2026-12-08  v1.0.0  First version.
 * 2026-12-08  v1.0.1  Product list endpoint; allow the app's token header from browsers (CORS).
 * 2026-12-08  v1.0.2  Seller list for a fundraiser, so a shopper can pick who they are buying from.
 * 2026-12-08  v1.1.0  Seller photo and store message; change password from the app.
 * 2026-12-09  v1.2.0  Donation of an amount with no product ($5 to $2,000). The group share applies to it.
 *
 * Everything in this file is prefixed glow_flash_ / GLOW_FLASH_ so it cannot clash with
 * the Fundraiser Module, Glow Fundraiser Core or GLOW Dashboard Fixes plugins.
 *
 * Data model (same keys the website uses):
 *   Fundraiser = WP user, role "fundraiser". User ID is the 6-digit Fundraiser ID.
 *   Seller     = WP user, role "seller", user meta user_registration_seller_fundraiser = Fundraiser ID.
 *   Order      = WooCommerce order with meta fundraiser_field, wc_seller_field, wc_order_type.
 *   App orders additionally carry order_source = app and _glow_flash_app = 1, and never a rep.
 */

if (!defined('ABSPATH')) { exit; }

define('GLOW_FLASH_VERSION', '1.3.0');
define('GLOW_FLASH_NS', 'glow-flash/v1');
if (!defined('GLOW_FLASH_GROUP_SHARE'))   { define('GLOW_FLASH_GROUP_SHARE', 0.40); }   // 2026-12-08: flat 40% on app fundraisers
if (!defined('GLOW_FLASH_SHIPPING_FLAT')) { define('GLOW_FLASH_SHIPPING_FLAT', 11.95); }
if (!defined('GLOW_FLASH_FREE_SHIP_AT'))  { define('GLOW_FLASH_FREE_SHIP_AT', 99); }
define('GLOW_FLASH_TOKEN_DAYS', 60);

/* ---------------------------------------------------------------- helpers */

function glow_flash_err($code, $msg, $status = 400) { return new WP_Error('glow_flash_' . $code, $msg, array('status' => $status)); }

function glow_flash_ip() {
    $xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) : array();
    $ip  = $xff ? trim($xff[0]) : (isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/** Simple counter. Returns true when $key has been hit more than $max times in $seconds. */
function glow_flash_limited($key, $max, $seconds) {
    $t = 'glow_flash_rl_' . md5($key);
    $n = (int) get_transient($t);
    if ($n >= $max) { return true; }
    set_transient($t, $n + 1, $seconds);
    return false;
}

function glow_flash_role($user) {
    $roles = (array) $user->roles;
    if (in_array('fundraiser', $roles, true)) { return 'director'; }
    if (in_array('seller', $roles, true)) { return 'seller'; }
    return '';
}

function glow_flash_name($user) {
    $n = trim($user->first_name . ' ' . $user->last_name);
    return $n !== '' ? $n : $user->display_name;
}

/** Returns the fundraiser WP_User for a 6-digit ID, or null. */
function glow_flash_fundraiser_user($id) {
    $id = (string) $id;
    if (!preg_match('/^\d{6}$/', $id)) { return null; }
    $u = get_user_by('id', (int) $id);
    return ($u && in_array('fundraiser', (array) $u->roles, true)) ? $u : null;
}

function glow_flash_date($ymd) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $ymd, 0, 10), wp_timezone());
    return $d ?: null;
}

/** Fundraiser facts read from the same user meta the website writes. */
function glow_flash_fundraiser_facts($u) {
    $m = function ($k) use ($u) { return trim((string) get_user_meta($u->ID, $k, true)); };
    $group = $m('user_registration_name_of_school_business');
    if ($group === '') { $group = $m('user_registration_input_company'); }
    if ($group === '') { $group = $u->display_name; }
    $title = $m('glow_flash_title');
    $start = glow_flash_date($m('user_registration_start_date'));
    $end   = glow_flash_date($m('user_registration_end_date'));
    $now   = new DateTimeImmutable('now', wp_timezone());
    $closed = $m('user_action_status') === '2';
    $days = ($start && $end) ? (int) $start->diff($end)->days + 1 : 0; // inclusive
    $left = 0;
    if ($end && !$closed) { $endOfDay = $end->setTime(23, 59, 59); $left = $endOfDay > $now ? (int) ceil(($endOfDay->getTimestamp() - $now->getTimestamp()) / DAY_IN_SECONDS) : 0; }
    // 2026-12-17 v1.3.0: orders are taken only during the sale (start date 00:00 to end date 23:59:59, site time). No early opening.
    $state = 'open';
    if ($closed || ($end && $now > $end->setTime(23, 59, 59))) { $state = 'ended'; }
    elseif ($start && $now < $start) { $state = 'before'; }
    return array(
        'id' => (string) $u->ID, 'name' => $title !== '' ? $title : $group, 'group' => $group, 'director' => glow_flash_name($u),
        'start' => $start ? $start->format('M j') : '', 'end' => $end ? $end->format('M j') : '',
        'startDate' => $start ? $start->format('Y-m-d') : '', 'endDate' => $end ? $end->format('Y-m-d') : '',
        'days' => $days, 'daysLeft' => $left, 'goal' => (float) $m('user_registration_fr_goal'),
        'closed' => $closed, 'open' => $state === 'open', 'state' => $state,
        'isApp' => $m('glow_flash_app') === '1',
    );
}

function glow_flash_count_statuses() {
    // 2026-12-08: same statuses the website dashboards count.
    $want = array('processing', 'completed', 'on-hold', 'waiting-call', 'processing-call');
    $have = array_keys(wc_get_order_statuses());
    $out = array();
    foreach ($want as $s) { if (in_array('wc-' . $s, $have, true)) { $out[] = 'wc-' . $s; } }
    return $out;
}

function glow_flash_orders($meta_key, $meta_value) {
    return wc_get_orders(array(
        'limit' => -1, 'type' => 'shop_order', 'status' => glow_flash_count_statuses(),
        'meta_key' => $meta_key, 'meta_value' => (string) $meta_value, 'orderby' => 'date', 'order' => 'DESC',
    ));
}

/** Sales that count for the group: product subtotal minus discounts, plus an app donation. No shipping or tax. */
function glow_flash_gross($order) { return max(0, (float) $order->get_subtotal() - (float) $order->get_total_discount()) + glow_flash_donation_amount($order); }
// 2026-12-09 v1.2.0: a donation made in the app with no product. Stored as an order fee and in this meta.
function glow_flash_donation_amount($order) { return max(0, round((float) $order->get_meta('glow_flash_donation_amount'), 2)); }

function glow_flash_order_json($order, $seller_names = array()) {
    $type = (string) $order->get_meta('wc_order_type');
    $st = $order->get_status();
    if ($type === 'ship-to-school' && $st !== 'completed') { $status = 'Ship to group'; }
    elseif ($st === 'completed') { $status = 'Shipped'; }
    else { $status = 'New'; }
    $items = array();
    foreach ($order->get_items() as $it) {
        $qty = max(1, (int) $it->get_quantity());
        $p = $it->get_product();
        $items[] = array('name' => $it->get_name(), 'sub' => $p && $p->get_sku() ? 'Item ' . $p->get_sku() : '', 'qty' => $qty, 'price' => round((float) $it->get_subtotal() / $qty, 2));
    }
    $gift = glow_flash_donation_amount($order);
    if ($gift > 0) { $items[] = array('name' => 'Glow Give gift', 'sub' => 'No product. Nothing ships.', 'qty' => 1, 'price' => $gift); }
    $sid = (string) $order->get_meta('wc_seller_field');
    $created = $order->get_date_created();
    $out = array(
        'id' => (string) $order->get_id(),
        'customer' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
        'seller' => isset($seller_names[$sid]) ? $seller_names[$sid] : '',
        'when' => $created ? wp_date('M j', $created->getTimestamp()) : '',
        'subtotal' => round(glow_flash_gross($order), 2), 'shipping' => round((float) $order->get_shipping_total(), 2), 'total' => round((float) $order->get_total(), 2),
        'status' => $status, 'items' => $items, 'source' => $order->get_meta('order_source') === 'app' ? 'app' : 'website',
    );
    $track = (string) $order->get_meta('_tracking_number');
    if ($track !== '') { $out['tracking'] = $track; }
    return $out;
}

/** One pass over a fundraiser's orders: totals, per-seller ranking, last 7 days. */
function glow_flash_fundraiser_stats($fu) {
    $facts = glow_flash_fundraiser_facts($fu);
    $orders = glow_flash_orders('fundraiser_field', $fu->ID);
    $sellers = array();
    foreach (get_users(array('meta_key' => 'user_registration_seller_fundraiser', 'meta_value' => (string) $fu->ID, 'number' => 2000)) as $s) {
        $goal = (float) get_user_meta($s->ID, 'user_registration_seller_goal', true);
        $sellers[(string) $s->ID] = array('id' => (int) $s->ID, 'rank' => 0, 'name' => glow_flash_name($s), 'items' => 0, 'orders' => 0, 'sales' => 0.0, 'goal' => $goal, 'photo' => glow_flash_photo($s->ID));
    }
    $tz = wp_timezone(); $today = new DateTimeImmutable('today', $tz); $week = array();
    for ($i = 6; $i >= 0; $i--) { $d = $today->modify("-$i days"); $week[$d->format('Y-m-d')] = array('d' => substr($d->format('D'), 0, 1), 'v' => 0.0); }
    $raised = 0.0; $count = 0;
    foreach ($orders as $o) {
        $g = glow_flash_gross($o);
        if ($g <= 0) { continue; } // skips the $0 kit order the website creates at registration
        $raised += $g; $count++;
        $sid = (string) $o->get_meta('wc_seller_field');
        if (isset($sellers[$sid])) {
            $sellers[$sid]['sales'] += $g; $sellers[$sid]['orders']++;
            foreach ($o->get_items() as $it) { $sellers[$sid]['items'] += (int) $it->get_quantity(); }
        }
        $c = $o->get_date_created();
        if ($c) { $k = wp_date('Y-m-d', $c->getTimestamp()); if (isset($week[$k])) { $week[$k]['v'] += $g; } }
    }
    $list = array_values($sellers);
    usort($list, function ($a, $b) { return $b['sales'] <=> $a['sales'] ?: strcasecmp($a['name'], $b['name']); });
    foreach ($list as $i => &$s) { $s['rank'] = $i + 1; $s['sales'] = round($s['sales'], 2); } unset($s);
    foreach ($week as &$w) { $w['v'] = round($w['v'], 2); } unset($w);
    $facts['raised'] = round($raised, 2); $facts['orders'] = $count; $facts['sellers'] = count($list); $facts['week'] = array_values($week);
    return array('fundraiser' => $facts, 'sellers' => $list, 'orders' => $orders);
}

// 2026-12-08 v1.1.0: seller photo (URL in user meta glow_flash_photo) and store message (glow_flash_message).
function glow_flash_photo($user_id) { $u = (string) get_user_meta($user_id, 'glow_flash_photo', true); return $u !== '' ? esc_url_raw($u) : ''; }
function glow_flash_message($user_id) { return (string) get_user_meta($user_id, 'glow_flash_message', true); }

/* ------------------------------------------------------------------ tokens */

function glow_flash_issue_token($user_id) {
    $raw = wp_generate_password(48, false, false);
    $tokens = get_user_meta($user_id, 'glow_flash_tokens', true);
    $tokens = is_array($tokens) ? $tokens : array();
    $now = time();
    foreach ($tokens as $h => $exp) { if ($exp < $now) { unset($tokens[$h]); } }
    if (count($tokens) >= 10) { asort($tokens); $tokens = array_slice($tokens, -9, null, true); }
    $tokens[hash('sha256', $raw)] = $now + GLOW_FLASH_TOKEN_DAYS * DAY_IN_SECONDS; // only the hash is stored
    update_user_meta($user_id, 'glow_flash_tokens', $tokens);
    return $user_id . '.' . $raw;
}

/** Resolves the X-Glow-Token header to a WP_User, or null. */
function glow_flash_token_user(WP_REST_Request $req) {
    $t = (string) $req->get_header('x_glow_token');
    if (!preg_match('/^(\d+)\.([A-Za-z0-9]{48})$/', $t, $m)) { return null; }
    $tokens = get_user_meta((int) $m[1], 'glow_flash_tokens', true);
    $h = hash('sha256', $m[2]);
    if (!is_array($tokens) || !isset($tokens[$h]) || $tokens[$h] < time()) { return null; }
    $u = get_user_by('id', (int) $m[1]);
    return ($u && glow_flash_role($u) !== '') ? $u : null;
}

function glow_flash_require_login(WP_REST_Request $req) {
    return glow_flash_token_user($req) ? true : glow_flash_err('login', 'Please log in again.', 401);
}

function glow_flash_user_json($u) {
    $role = glow_flash_role($u);
    $fid = $role === 'director' ? (string) $u->ID : (string) get_user_meta($u->ID, 'user_registration_seller_fundraiser', true);
    return array('id' => (int) $u->ID, 'name' => glow_flash_name($u), 'email' => $u->user_email, 'role' => $role, 'fundraiserId' => $fid,
        'photo' => glow_flash_photo($u->ID), 'message' => glow_flash_message($u->ID));
}

function glow_flash_session($u) { return array('token' => glow_flash_issue_token($u->ID), 'user' => glow_flash_user_json($u)); }

/* ------------------------------------------------------------------ routes */

add_action('rest_api_init', function () {
    $pub = '__return_true';
    register_rest_route(GLOW_FLASH_NS, '/products', array('methods' => 'GET', 'callback' => 'glow_flash_r_products', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/login', array('methods' => 'POST', 'callback' => 'glow_flash_r_login', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/logout', array('methods' => 'POST', 'callback' => 'glow_flash_r_logout', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/forgot', array('methods' => 'POST', 'callback' => 'glow_flash_r_forgot', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/fundraisers', array('methods' => 'POST', 'callback' => 'glow_flash_r_create_fundraiser', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/fundraisers/(?P<id>\d{6})', array('methods' => 'GET', 'callback' => 'glow_flash_r_fundraiser', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/fundraisers/(?P<id>\d{6})/sellers', array('methods' => 'GET', 'callback' => 'glow_flash_r_fundraiser_sellers', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/sellers', array('methods' => 'POST', 'callback' => 'glow_flash_r_create_seller', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/stores/(?P<id>\d+)', array('methods' => 'GET', 'callback' => 'glow_flash_r_store', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/checkout', array('methods' => 'POST', 'callback' => 'glow_flash_r_checkout', 'permission_callback' => $pub));
    register_rest_route(GLOW_FLASH_NS, '/me', array(
        array('methods' => 'GET', 'callback' => 'glow_flash_r_me', 'permission_callback' => 'glow_flash_require_login'),
        array('methods' => 'POST', 'callback' => 'glow_flash_r_me_update', 'permission_callback' => 'glow_flash_require_login'),
    ));
    register_rest_route(GLOW_FLASH_NS, '/me/photo', array('methods' => 'POST', 'callback' => 'glow_flash_r_me_photo', 'permission_callback' => 'glow_flash_require_login'));
    register_rest_route(GLOW_FLASH_NS, '/me/password', array('methods' => 'POST', 'callback' => 'glow_flash_r_me_password', 'permission_callback' => 'glow_flash_require_login'));
    register_rest_route(GLOW_FLASH_NS, '/orders/(?P<id>\d+)', array('methods' => 'GET', 'callback' => 'glow_flash_r_order', 'permission_callback' => 'glow_flash_require_login'));
});

// 2026-12-08: never let a page cache or CDN store app API responses.
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if (strpos($request->get_route(), '/' . GLOW_FLASH_NS) === 0 && $response instanceof WP_REST_Response) {
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        $response->header('Pragma', 'no-cache');
    }
    return $response;
}, 10, 3);

// 2026-12-08 v1.0.1: the web version of the app calls this API straight from the browser,
// so the browser must be allowed to send the app's token header.
add_filter('rest_allowed_cors_headers', function ($headers) { $headers[] = 'X-Glow-Token'; return $headers; });

/** Compact product list for the app. Rebuilt at most every 15 minutes. */
function glow_flash_r_products() {
    $list = get_transient('glow_flash_products');
    if (!is_array($list)) {
        $list = array();
        foreach (wc_get_products(array('status' => 'publish', 'type' => 'simple', 'stock_status' => 'instock', 'limit' => 1000, 'orderby' => 'menu_order', 'order' => 'ASC')) as $p) {
            $price = (float) $p->get_price();
            if ($price <= 0 || !$p->is_purchasable() || $p->get_catalog_visibility() === 'hidden') { continue; }
            $imgs = array();
            foreach (array_merge(array($p->get_image_id()), $p->get_gallery_image_ids()) as $img_id) {
                $src = $img_id ? wp_get_attachment_image_url($img_id, 'woocommerce_single') : '';
                if ($src) { $imgs[] = $src; }
            }
            $cats = wp_get_post_terms($p->get_id(), 'product_cat', array('fields' => 'names'));
            $desc = wp_strip_all_tags($p->get_short_description() ?: $p->get_description());
            $list[] = array('id' => $p->get_id(), 'name' => html_entity_decode($p->get_name(), ENT_QUOTES, 'UTF-8'), 'sku' => (string) $p->get_sku(), 'price' => $price,
                'images' => $imgs, 'categories' => is_array($cats) ? array_map(function ($c) { return html_entity_decode($c, ENT_QUOTES, 'UTF-8'); }, $cats) : array(),
                'description' => trim(preg_replace('/\s+/', ' ', html_entity_decode($desc, ENT_QUOTES, 'UTF-8'))), 'inStock' => true);
        }
        set_transient('glow_flash_products', $list, 15 * MINUTE_IN_SECONDS);
    }
    return rest_ensure_response($list);
}

function glow_flash_r_login(WP_REST_Request $req) {
    $login = trim((string) $req->get_param('login')); $pass = (string) $req->get_param('password');
    if ($login === '' || $pass === '') { return glow_flash_err('fields', 'Enter your email or login ID and your password.'); }
    if (glow_flash_limited('login|' . strtolower($login), 10, 15 * MINUTE_IN_SECONDS)) { return glow_flash_err('slow', 'Too many attempts. Try again in 15 minutes.', 429); }
    $u = is_email($login) ? get_user_by('email', $login) : get_user_by('login', $login);
    if (!$u || !wp_check_password($pass, $u->user_pass, $u->ID)) { return glow_flash_err('bad_login', 'That email or password is not right.', 401); }
    if (glow_flash_role($u) === '') { return glow_flash_err('role', 'This account is not a seller or fundraiser account.', 403); }
    return rest_ensure_response(glow_flash_session($u));
}

function glow_flash_r_logout(WP_REST_Request $req) {
    $t = (string) $req->get_header('x_glow_token');
    if (preg_match('/^(\d+)\.([A-Za-z0-9]{48})$/', $t, $m)) {
        $tokens = get_user_meta((int) $m[1], 'glow_flash_tokens', true);
        if (is_array($tokens)) { unset($tokens[hash('sha256', $m[2])]); update_user_meta((int) $m[1], 'glow_flash_tokens', $tokens); }
    }
    return rest_ensure_response(array('ok' => true));
}

function glow_flash_r_forgot(WP_REST_Request $req) {
    $login = trim((string) $req->get_param('login'));
    if ($login !== '' && !glow_flash_limited('forgot|' . glow_flash_ip(), 5, HOUR_IN_SECONDS)) {
        $u = is_email($login) ? get_user_by('email', $login) : get_user_by('login', $login);
        if ($u && glow_flash_role($u) !== '') { retrieve_password($u->user_login); } // standard WordPress reset email
    }
    return rest_ensure_response(array('ok' => true)); // same answer whether or not the account exists
}

/** Shared account checks. Returns WP_Error or array(first, last, email, password). */
function glow_flash_account_input(WP_REST_Request $req) {
    $name = trim(sanitize_text_field((string) $req->get_param('name')));
    $email = sanitize_email((string) $req->get_param('email'));
    $pass = (string) $req->get_param('password');
    if (strlen($name) < 2) { return glow_flash_err('name', 'Enter your full name.'); }
    if (!is_email($email)) { return glow_flash_err('email', 'Enter a valid email address.'); }
    if (strlen($pass) < 8) { return glow_flash_err('password', 'Password must be at least 8 characters.'); }
    if (email_exists($email)) { return glow_flash_err('exists', 'An account with this email already exists. Log in instead.', 409); }
    if (glow_flash_limited('signup|' . glow_flash_ip(), 10, HOUR_IN_SECONDS)) { return glow_flash_err('slow', 'Too many sign-ups from this connection. Try again later.', 429); }
    $parts = preg_split('/\s+/', $name, 2);
    return array($parts[0], isset($parts[1]) ? $parts[1] : '', $email, $pass);
}

function glow_flash_unique_login($email) {
    $base = sanitize_user(strtolower(strstr($email, '@', true)), true);
    if ($base === '') { $base = 'glow'; }
    do { $login = $base . wp_rand(1000, 9999); } while (username_exists($login));
    return $login;
}

function glow_flash_r_create_fundraiser(WP_REST_Request $req) {
    if (!get_role('fundraiser')) { return glow_flash_err('setup', 'Fundraisers are not set up on this site.', 500); }
    $group = trim(sanitize_text_field((string) $req->get_param('group')));
    $title = trim(sanitize_text_field((string) $req->get_param('title')));
    $phone = preg_replace('/[^0-9+]/', '', (string) $req->get_param('phone'));
    $goal = (float) $req->get_param('goal'); $days = (int) $req->get_param('days');
    $start = glow_flash_date((string) $req->get_param('start'));
    $today = new DateTimeImmutable('today', wp_timezone());
    if (strlen($group) < 2) { return glow_flash_err('group', 'Enter your group or school name.'); }
    if (!in_array($days, array(4, 7), true)) { return glow_flash_err('days', 'Choose a 4-day or 7-day sale.'); }
    if (!$start || $start < $today->modify('-1 day') || $start > $today->modify('+180 days')) { return glow_flash_err('start', 'Choose a start date from today onward.'); }
    if ($goal < 0 || $goal > 1000000) { return glow_flash_err('goal', 'Enter a goal amount.'); }
    $acct = glow_flash_account_input($req);
    if (is_wp_error($acct)) { return $acct; }
    list($first, $last, $email, $pass) = $acct;

    $uid = wp_insert_user(array('user_login' => glow_flash_unique_login($email), 'user_email' => $email, 'user_pass' => $pass,
        'first_name' => $first, 'last_name' => $last, 'display_name' => trim("$first $last"), 'role' => 'fundraiser'));
    if (is_wp_error($uid)) { return glow_flash_err('create', $uid->get_error_message()); }
    if (!preg_match('/^\d{6}$/', (string) $uid)) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($uid); return glow_flash_err('id', 'Could not issue a 6-digit Fundraiser ID. Please contact GLOW.', 500); }

    $end = $start->modify('+' . ($days - 1) . ' days');
    $meta = array(
        'user_registration_name_of_school_business' => $group,
        'user_registration_start_date' => $start->format('Y-m-d'), 'user_registration_end_date' => $end->format('Y-m-d'),
        'user_registration_fr_goal' => (string) $goal,
        // 2026-12-08: app fundraisers have no brochures, no kit order and no rep.
        'user_registration_fundraiser_preference' => 'Virtual Fundraiser - No Brochures.',
        'user_registration_input_box_phone' => $phone, 'billing_phone' => $phone,
        'user_action_status' => '1',
        'glow_flash_app' => '1', 'glow_flash_title' => $title, 'glow_flash_days' => (string) $days,
    );
    $addr = $req->get_param('address');
    if (is_array($addr) && !empty($addr['line1'])) {
        $a = array_map('sanitize_text_field', array_map('strval', $addr));
        $meta += array('user_registration_street_address' => $a['line1'], 'user_registration_City2' => isset($a['city']) ? $a['city'] : '',
            'user_registration_select_state' => isset($a['state']) ? $a['state'] : '', 'user_registration_input_box_zip' => isset($a['zip']) ? $a['zip'] : '');
        foreach (array('shipping', 'billing') as $p) {
            $meta += array($p . '_first_name' => $first, $p . '_last_name' => $last, $p . '_company' => $group, $p . '_address_1' => $a['line1'],
                $p . '_city' => $meta['user_registration_City2'], $p . '_state' => $meta['user_registration_select_state'], $p . '_postcode' => $meta['user_registration_input_box_zip'], $p . '_country' => 'US');
        }
    }
    foreach ($meta as $k => $v) { update_user_meta($uid, $k, $v); }
    $u = get_user_by('id', $uid);
    wp_mail($email, 'Your GLOW Flash fundraiser is ready', "Hi $first,\n\nYour fundraiser for $group is set up.\n\nFundraiser ID: $uid\nSale dates: " . $start->format('M j') . ' to ' . $end->format('M j, Y') . "\n\nShare the Fundraiser ID with your sellers. They join in the GLOW Flash app with that ID.\n\nGLOW Scented Candles");
    do_action('glow_flash_fundraiser_created', $uid);
    return rest_ensure_response(glow_flash_session($u));
}

function glow_flash_r_fundraiser(WP_REST_Request $req) {
    $fu = glow_flash_fundraiser_user($req['id']);
    if (!$fu) { return glow_flash_err('not_found', 'We cannot find that Fundraiser ID. Check the 6 digits and try again.', 404); }
    $f = glow_flash_fundraiser_facts($fu);
    unset($f['director']);
    return rest_ensure_response($f);
}

// 2026-12-08 v1.0.2: the sellers of one fundraiser, for the app's "Find your group" screen.
// Public, so it gives only the seller ID and a short name (first name + last initial).
function glow_flash_r_fundraiser_sellers(WP_REST_Request $req) {
    $fu = glow_flash_fundraiser_user($req['id']);
    if (!$fu) { return glow_flash_err('not_found', 'We cannot find that Fundraiser ID. Check the 6 digits and try again.', 404); }
    $out = array();
    foreach (get_users(array('meta_key' => 'user_registration_seller_fundraiser', 'meta_value' => (string) $fu->ID, 'number' => 2000)) as $s) {
        $parts = preg_split('/\s+/', trim(glow_flash_name($s)));
        $short = $parts[0] . (count($parts) > 1 ? ' ' . strtoupper(substr(end($parts), 0, 1)) . '.' : '');
        $out[] = array('id' => (int) $s->ID, 'name' => $short, 'photo' => glow_flash_photo($s->ID));
    }
    usort($out, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    return rest_ensure_response($out);
}

function glow_flash_r_create_seller(WP_REST_Request $req) {
    if (!get_role('seller')) { return glow_flash_err('setup', 'Sellers are not set up on this site.', 500); }
    $fu = glow_flash_fundraiser_user((string) $req->get_param('fundraiserId'));
    if (!$fu) { return glow_flash_err('not_found', 'We cannot find that Fundraiser ID. Check the 6 digits and try again.', 404); }
    if (get_user_meta($fu->ID, 'user_action_status', true) === '2') { return glow_flash_err('closed', 'This fundraiser has ended.', 409); }
    $goal = max(0, min(100000, (float) $req->get_param('goal')));
    $acct = glow_flash_account_input($req);
    if (is_wp_error($acct)) { return $acct; }
    list($first, $last, $email, $pass) = $acct;
    $uid = wp_insert_user(array('user_login' => glow_flash_unique_login($email), 'user_email' => $email, 'user_pass' => $pass,
        'first_name' => $first, 'last_name' => $last, 'display_name' => trim("$first $last"), 'role' => 'seller'));
    if (is_wp_error($uid)) { return glow_flash_err('create', $uid->get_error_message()); }
    // Same keys a website seller registration writes.
    $fid = (string) $fu->ID;
    foreach (array('user_registration_seller_fundraiser' => $fid, 'seller_fundraiser' => $fid, 'fundraiser_id' => $fid,
        'user_registration_seller_goal' => (string) $goal, 'seller_goal' => (string) $goal,
        'user_status' => '1', 'user_action_status' => '1', 'glow_flash_app' => '1') as $k => $v) { update_user_meta($uid, $k, $v); }
    do_action('glow_flash_seller_created', $uid, $fu->ID);
    return rest_ensure_response(glow_flash_session(get_user_by('id', $uid)));
}

/** Seller user + their fundraiser, or WP_Error. */
function glow_flash_seller_context($seller_id) {
    $s = get_user_by('id', (int) $seller_id);
    if (!$s || !in_array('seller', (array) $s->roles, true)) { return glow_flash_err('not_found', 'We cannot find this seller store.', 404); }
    $fu = glow_flash_fundraiser_user((string) get_user_meta($s->ID, 'user_registration_seller_fundraiser', true));
    if (!$fu) { return glow_flash_err('not_found', 'This seller is not part of a fundraiser.', 404); }
    return array($s, $fu);
}

function glow_flash_r_store(WP_REST_Request $req) {
    $ctx = glow_flash_seller_context($req['id']);
    if (is_wp_error($ctx)) { return $ctx; }
    list($s, $fu) = $ctx;
    $f = glow_flash_fundraiser_facts($fu);
    $raised = 0.0;
    foreach (glow_flash_orders('wc_seller_field', $s->ID) as $o) { if ((string) $o->get_meta('fundraiser_field') === (string) $fu->ID) { $raised += glow_flash_gross($o); } }
    return rest_ensure_response(array('sellerId' => (int) $s->ID, 'sellerName' => glow_flash_name($s), 'fundraiserId' => $f['id'], 'group' => $f['group'],
        'raised' => round($raised, 2), 'goal' => (float) get_user_meta($s->ID, 'user_registration_seller_goal', true), 'start' => $f['start'], 'end' => $f['end'], 'open' => $f['open'], 'state' => $f['state'],
        'photo' => glow_flash_photo($s->ID), 'message' => glow_flash_message($s->ID)));
}

function glow_flash_r_me(WP_REST_Request $req) {
    $u = glow_flash_token_user($req);
    $user = glow_flash_user_json($u);
    $fu = glow_flash_fundraiser_user($user['fundraiserId']);
    if (!$fu) { return glow_flash_err('no_fundraiser', 'Your account is not linked to a fundraiser yet.', 409); }
    $st = glow_flash_fundraiser_stats($fu);
    $names = array(); $me = null;
    foreach ($st['sellers'] as $s) { $names[(string) $s['id']] = $s['name']; if ($s['id'] === (int) $u->ID) { $me = $s; } }
    $orders = array();
    foreach ($st['orders'] as $o) {
        if (glow_flash_gross($o) <= 0) { continue; }
        if ($user['role'] === 'seller' && (string) $o->get_meta('wc_seller_field') !== (string) $u->ID) { continue; }
        $orders[] = glow_flash_order_json($o, $names);
        if (count($orders) >= 200) { break; }
    }
    return rest_ensure_response(array('user' => $user, 'fundraiser' => $st['fundraiser'], 'sellers' => $st['sellers'], 'orders' => $orders, 'me' => $me));
}

function glow_flash_r_me_update(WP_REST_Request $req) {
    $u = glow_flash_token_user($req);
    if ($req->get_param('goal') !== null) {
        $goal = (string) max(0, min(1000000, (float) $req->get_param('goal')));
        if (glow_flash_role($u) === 'seller') { update_user_meta($u->ID, 'user_registration_seller_goal', $goal); update_user_meta($u->ID, 'seller_goal', $goal); }
        else { update_user_meta($u->ID, 'user_registration_fr_goal', $goal); }
    }
    // 2026-12-08 v1.1.0: short message shown at the top of the seller's store. Plain text only.
    if ($req->get_param('message') !== null) {
        $msg = trim(preg_replace('/\s+/', ' ', sanitize_textarea_field((string) $req->get_param('message'))));
        update_user_meta($u->ID, 'glow_flash_message', function_exists('mb_substr') ? mb_substr($msg, 0, 200) : substr($msg, 0, 200));
    }
    return rest_ensure_response(array('ok' => true, 'user' => glow_flash_user_json($u)));
}

// 2026-12-08 v1.1.0: profile photo. The app sends a base64 JPEG/PNG/WebP. It is checked, then re-drawn
// by WordPress as a 400x400 JPEG (so nothing but pixels is kept) and saved in uploads/glow-flash/.
// Send photo = "" to remove it.
function glow_flash_r_me_photo(WP_REST_Request $req) {
    $u = glow_flash_token_user($req);
    if (glow_flash_limited('photo|' . $u->ID, 20, HOUR_IN_SECONDS)) { return glow_flash_err('slow', 'Too many photo changes. Try again later.', 429); }
    $dir = wp_upload_dir();
    if (!empty($dir['error'])) { return glow_flash_err('upload', 'Photos cannot be saved right now.', 500); }
    $folder = trailingslashit($dir['basedir']) . 'glow-flash'; $base = trailingslashit($dir['baseurl']) . 'glow-flash/';
    $old = glow_flash_photo($u->ID);
    $remove_old = function () use ($old, $folder, $base) {
        if ($old !== '' && strpos($old, $base) === 0) { $f = $folder . '/' . basename($old); if (is_file($f)) { @unlink($f); } }
    };
    $b64 = (string) $req->get_param('photo');
    if ($b64 === '') { $remove_old(); delete_user_meta($u->ID, 'glow_flash_photo'); return rest_ensure_response(array('ok' => true, 'photo' => '')); }
    $b64 = preg_replace('#^data:image/[a-z]+;base64,#i', '', $b64);
    if (strlen($b64) > 6 * 1024 * 1024) { return glow_flash_err('big', 'That photo is too large. Choose a smaller one.', 413); }
    $bin = base64_decode($b64, true);
    $info = $bin ? @getimagesizefromstring($bin) : false;
    if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP), true) || $info[0] > 6000 || $info[1] > 6000) {
        return glow_flash_err('image', 'Choose a JPG or PNG photo.', 400);
    }
    if (!wp_mkdir_p($folder)) { return glow_flash_err('upload', 'Photos cannot be saved right now.', 500); }
    $tmp = tempnam(get_temp_dir(), 'gfp');
    if (!$tmp) { return glow_flash_err('upload', 'Photos cannot be saved right now.', 500); }
    file_put_contents($tmp, $bin);
    $ed = wp_get_image_editor($tmp);
    if (is_wp_error($ed)) { @unlink($tmp); return glow_flash_err('image', 'That photo could not be read. Try another one.', 400); }
    $ed->resize(400, 400, true); $ed->set_quality(82);
    $name = $u->ID . '-' . strtolower(wp_generate_password(10, false, false)) . '.jpg';
    $saved = $ed->save($folder . '/' . $name, 'image/jpeg');
    @unlink($tmp);
    if (is_wp_error($saved)) { return glow_flash_err('upload', 'Photos cannot be saved right now.', 500); }
    $remove_old();
    $url = $base . basename($saved['path']);
    update_user_meta($u->ID, 'glow_flash_photo', $url);
    return rest_ensure_response(array('ok' => true, 'photo' => $url));
}

// 2026-12-08 v1.1.0: change password. Needs the current password. Other devices are logged out of the app.
function glow_flash_r_me_password(WP_REST_Request $req) {
    $u = glow_flash_token_user($req);
    if (glow_flash_limited('password|' . $u->ID, 8, HOUR_IN_SECONDS)) { return glow_flash_err('slow', 'Too many attempts. Try again in an hour.', 429); }
    $cur = (string) $req->get_param('currentPassword'); $new = (string) $req->get_param('newPassword');
    if (!wp_check_password($cur, $u->user_pass, $u->ID)) { return glow_flash_err('bad_login', 'Your current password is not right.', 403); }
    if (strlen($new) < 8) { return glow_flash_err('password', 'Use at least 8 characters for the new password.'); }
    wp_set_password($new, $u->ID);
    delete_user_meta($u->ID, 'glow_flash_tokens'); // every old app login ends
    return rest_ensure_response(glow_flash_session(get_user_by('id', $u->ID)));
}

function glow_flash_r_order(WP_REST_Request $req) {
    $u = glow_flash_token_user($req);
    $o = wc_get_order((int) $req['id']);
    $mine = $o && $o->get_type() === 'shop_order' && (glow_flash_role($u) === 'director'
        ? (string) $o->get_meta('fundraiser_field') === (string) $u->ID
        : (string) $o->get_meta('wc_seller_field') === (string) $u->ID);
    if (!$mine) { return glow_flash_err('not_found', 'We cannot find this order.', 404); } // same answer for "not yours"
    $sid = (string) $o->get_meta('wc_seller_field'); $s = ctype_digit($sid) ? get_user_by('id', (int) $sid) : null;
    return rest_ensure_response(glow_flash_order_json($o, $s ? array($sid => glow_flash_name($s)) : array()));
}

/* ---------------------------------------------------------------- checkout */

function glow_flash_app_urls() {
    // Places the customer may be sent back to after paying. Extend with the glow_flash_app_urls filter.
    return (array) apply_filters('glow_flash_app_urls', array('https://glow-flash-demo.vercel.app', 'glowflash://'));
}

function glow_flash_r_checkout(WP_REST_Request $req) {
    if (glow_flash_limited('checkout|' . glow_flash_ip(), 30, HOUR_IN_SECONDS)) { return glow_flash_err('slow', 'Too many orders from this connection. Try again later.', 429); }
    $ctx = glow_flash_seller_context((int) $req->get_param('sellerId'));
    if (is_wp_error($ctx)) { return $ctx; }
    list($seller, $fu) = $ctx;
    $facts = glow_flash_fundraiser_facts($fu);
    if (!$facts['open']) { return glow_flash_err('closed', $facts['state'] === 'before' ? 'This sale starts ' . $facts['start'] . '. Orders open then.' : 'This sale has ended.', 409); }

    $donation = (bool) $req->get_param('donation');
    // 2026-12-17 v1.3.0: no group delivery. Every product order ships to the address the customer gives.
    $delivery = 'home';
    $gift = $req->get_param('gift'); $gift = is_array($gift) ? $gift : array();
    $gift_to = trim(sanitize_text_field(isset($gift['to']) ? (string) $gift['to'] : ''));
    $gift_note = function_exists('mb_substr') ? mb_substr(trim(sanitize_textarea_field(isset($gift['note']) ? (string) $gift['note'] : '')), 0, 200) : substr(trim(sanitize_textarea_field(isset($gift['note']) ? (string) $gift['note'] : '')), 0, 200);
    $is_gift = !$donation && strlen($gift_to) >= 2;
    $name = trim(sanitize_text_field((string) $req->get_param('name')));
    $email = sanitize_email((string) $req->get_param('email'));
    $phone = preg_replace('/[^0-9+]/', '', (string) $req->get_param('phone'));
    if (strlen($name) < 2 || !is_email($email)) { return glow_flash_err('contact', 'Enter your name and a valid email.'); }
    $parts = preg_split('/\s+/', $name, 2);
    $bill = array('first_name' => $parts[0], 'last_name' => isset($parts[1]) ? $parts[1] : '', 'email' => $email, 'phone' => $phone, 'country' => 'US');

    // 2026-12-09 v1.2.0: a donation can be a plain amount with no product.
    $amount = $donation ? round((float) $req->get_param('amount'), 2) : 0;
    $lines = $req->get_param('lines');
    if ($amount > 0) {
        if ($amount < 5 || $amount > 2000) { return glow_flash_err('amount', 'Choose a gift between $5 and $2,000.'); }
        $delivery = 'none';
        $lines = array();
    } elseif (!is_array($lines) || !$lines || count($lines) > 60) { return glow_flash_err('cart', 'Your cart is empty.'); }
    $picked = array();
    foreach ($lines as $l) {
        $p = wc_get_product(isset($l['id']) ? (int) $l['id'] : 0); $qty = isset($l['qty']) ? (int) $l['qty'] : 0;
        if (!$p || $p->get_status() !== 'publish' || !$p->is_purchasable() || !$p->is_in_stock() || !$p->is_type('simple')) { return glow_flash_err('product', 'One of the items is no longer available. Please review your cart.', 409); }
        if ($qty < 1 || $qty > 99) { return glow_flash_err('qty', 'Choose a quantity between 1 and 99.'); }
        $picked[] = array($p, $qty);
    }

    if ($delivery === 'home') {
        $a = $req->get_param('address'); $a = is_array($a) ? array_map('sanitize_text_field', array_map('strval', $a)) : array();
        if (empty($a['line1']) || empty($a['city']) || empty($a['state']) || empty($a['zip']) || !preg_match('/^\d{5}(-\d{4})?$/', $a['zip'])) { return glow_flash_err('address', 'Enter your full shipping address and ZIP code.'); }
        $ship = array('first_name' => $bill['first_name'], 'last_name' => $bill['last_name'], 'address_1' => $a['line1'], 'city' => $a['city'], 'state' => strtoupper($a['state']), 'postcode' => $a['zip'], 'country' => 'US');
        if ($is_gift) { $to = preg_split('/\s+/', $gift_to, 2); $ship['first_name'] = $to[0]; $ship['last_name'] = isset($to[1]) ? $to[1] : ''; }
    } else {
        // Glow Give (nothing ships): the billing address falls back to the group's address on file.
        $g = function ($k) use ($fu) { return (string) get_user_meta($fu->ID, $k, true); };
        $ship = array('first_name' => $fu->first_name, 'last_name' => $fu->last_name, 'company' => $facts['group'],
            'address_1' => $g('shipping_address_1') ?: $g('user_registration_street_address'), 'city' => $g('shipping_city') ?: $g('user_registration_City2'),
            'state' => $g('shipping_state') ?: $g('user_registration_select_state'), 'postcode' => $g('shipping_postcode') ?: $g('user_registration_input_box_zip'), 'country' => 'US');
    }

    try {
        $order = wc_create_order(array('status' => 'pending', 'customer_id' => 0, 'created_via' => 'glow-flash-app'));
        if (is_wp_error($order)) { return glow_flash_err('order', 'Could not create the order. Please try again.', 500); }
        foreach ($picked as $pq) { $order->add_product($pq[0], $pq[1]); }
        $order->set_address($bill + array_diff_key($ship, array('company' => 1)), 'billing');
        if ($amount > 0) {
            $fee = new WC_Order_Item_Fee();
            $fee->set_name('Glow Give gift for the group (no product)'); $fee->set_amount($amount); $fee->set_total($amount); $fee->set_tax_status('none');
            $order->add_item($fee);
            $order->update_meta_data('glow_flash_donation_amount', (string) $amount);
        } else { $order->set_address($ship, 'shipping'); }
        $subtotal = 0.0; foreach ($order->get_items() as $it) { $subtotal += (float) $it->get_subtotal(); }
        $rate = new WC_Order_Item_Shipping();
        if ($subtotal >= GLOW_FLASH_FREE_SHIP_AT) { $rate->set_method_title('Free shipping'); $rate->set_method_id('free_shipping'); $rate->set_total(0); }
        else { $rate->set_method_title('Flat rate'); $rate->set_method_id('flat_rate'); $rate->set_total(GLOW_FLASH_SHIPPING_FLAT); }
        if ($amount <= 0) { $order->add_item($rate); } // nothing ships for a donation of an amount

        // Same meta keys the website checkout writes, so both dashboards count this order.
        $order->update_meta_data('wc_checkbox_field', 'Yes');
        $order->update_meta_data('fundraiser_field', (string) $fu->ID);
        $order->update_meta_data('wc_seller_field', (string) $seller->ID);
        $order->update_meta_data('wc_order_type', 'Online');
        // App markers. No representative is ever attached to an app order.
        $order->update_meta_data('order_source', 'app');
        $order->update_meta_data('_glow_flash_app', '1');
        if ($donation) { $order->update_meta_data('glow_flash_donation', 'yes'); }
        if ($is_gift) {
            $order->update_meta_data('glow_flash_gift', 'yes');
            $order->update_meta_data('glow_flash_gift_to', $gift_to);
            $order->update_meta_data('glow_flash_gift_note', $gift_note);
        }
        $back = (string) $req->get_param('returnUrl');
        foreach (glow_flash_app_urls() as $ok) { if ($back !== '' && strpos($back, $ok) === 0) { $order->update_meta_data('_glow_flash_return', esc_url_raw($back, array('https', 'glowflash'))); break; } }
        $order->calculate_totals(true);
        $order->save();
        $order->add_order_note('GLOW Flash app order for seller ' . glow_flash_name($seller) . ' (#' . $seller->ID . '), fundraiser #' . $fu->ID . '.' . ($amount > 0 ? ' GLOW GIVE gift of ' . wc_format_decimal($amount, 2) . ': no product, nothing ships.' : '') . ($is_gift ? ' GIFT ORDER for ' . $gift_to . ': ship to the recipient, no prices on the packing slip.' . ($gift_note !== '' ? ' Gift note: "' . $gift_note . '"' : '') : ''));
    } catch (Exception $e) {
        return glow_flash_err('order', 'Could not create the order. Please try again.', 500);
    }
    return rest_ensure_response(array('orderId' => (string) $order->get_id(), 'total' => round((float) $order->get_total(), 2), 'payUrl' => $order->get_checkout_payment_url()));
}

// After payment, send app customers back to the app's thank-you screen.
add_filter('woocommerce_get_checkout_order_received_url', function ($url, $order) {
    $back = $order ? (string) $order->get_meta('_glow_flash_return') : '';
    if ($back === '') { return $url; }
    return add_query_arg(array('order' => $order->get_id(), 'total' => wc_format_decimal($order->get_total(), 2), 'paid' => 1), $back);
}, 20, 2);
add_filter('allowed_redirect_hosts', function ($hosts) {
    foreach (glow_flash_app_urls() as $u) { $h = wp_parse_url($u, PHP_URL_HOST); if ($h) { $hosts[] = $h; } }
    return $hosts;
});

/* ------------------------------------------------------------------- admin */

// WooCommerce > GLOW Flash App: app fundraisers and app orders, separate from website and rep orders.
add_action('admin_menu', function () {
    add_submenu_page('woocommerce', 'GLOW Flash App', 'GLOW Flash App', 'manage_woocommerce', 'glow-flash-app', 'glow_flash_admin_page');
}, 99);

function glow_flash_admin_page() {
    if (!current_user_can('manage_woocommerce')) { return; }
    $users = get_users(array('role' => 'fundraiser', 'meta_key' => 'glow_flash_app', 'meta_value' => '1', 'orderby' => 'ID', 'order' => 'DESC', 'number' => 200));
    echo '<div class="wrap"><h1>GLOW Flash App</h1><p>Fundraisers created in the app. Sales are product sales (no shipping or tax). Group payout is ' . esc_html(GLOW_FLASH_GROUP_SHARE * 100) . '%. No rep commission applies.</p>';
    echo '<p><a class="button" href="' . esc_url(admin_url('edit.php?post_type=shop_order&glow_flash_app=1')) . '">View all app orders</a></p>';
    echo '<table class="widefat striped"><thead><tr><th>Fundraiser ID</th><th>Group</th><th>Director</th><th>Dates</th><th>Sellers</th><th>Orders</th><th>Sales</th><th>Payout to group</th></tr></thead><tbody>';
    if (!$users) { echo '<tr><td colspan="8">No app fundraisers yet.</td></tr>'; }
    foreach ($users as $u) {
        $st = glow_flash_fundraiser_stats($u); $f = $st['fundraiser'];
        printf('<tr><td>%s</td><td>%s</td><td>%s<br><a href="mailto:%s">%s</a></td><td>%s &ndash; %s%s</td><td>%d</td><td>%d</td><td>%s</td><td><strong>%s</strong></td></tr>',
            esc_html($f['id']), esc_html($f['group']), esc_html($f['director']), esc_attr($u->user_email), esc_html($u->user_email),
            esc_html($f['start']), esc_html($f['end']), $f['closed'] ? ' (closed)' : '', $f['sellers'], $f['orders'],
            wp_kses_post(wc_price($f['raised'])), wp_kses_post(wc_price($f['raised'] * GLOW_FLASH_GROUP_SHARE)));
    }
    echo '</tbody></table></div>';
}

// Orders list filter (?glow_flash_app=1) for the classic orders screen.
add_action('pre_get_posts', function ($q) {
    if (!is_admin() || !$q->is_main_query() || $q->get('post_type') !== 'shop_order' || empty($_GET['glow_flash_app'])) { return; }
    $mq = (array) $q->get('meta_query'); $mq[] = array('key' => '_glow_flash_app', 'value' => '1'); $q->set('meta_query', $mq);
});
