<?php
/**
 * Plugin Name: GLOW Twilio SMS
 * Description: Sends an SMS (via Twilio) to the seller and the chairperson when a seller submits a brochure order from a seller catalog page (Spring/Summer, Perfect Scents, Season to Sparkle). Settings → GLOW SMS.
 * Version: 1.3.0
 * Author: D&D Web Studio
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'GLOW_TSMS_OPT', 'glow_tsms_settings' );

/* ------------------------------------------------------------------ */
/* Settings                                                            */
/* ------------------------------------------------------------------ */
function glow_tsms_defaults() {
	return array(
		'account_sid'   => '',
		'auth_token'    => '',
		'from_number'   => '',
		'country_code'  => '+1',
		'notify_seller' => 1,
		'notify_chair'  => 1,
		'require_optin' => 1,
		'notify_confirmed'    => 1,
		'notify_placed'       => 1,
		'notify_chair_placed' => 0,
		'confirmed_tpl'    => "GLOW: Your chairperson {chair_name} has confirmed money received for your {catalog} brochure order #{order_id} ({items} items, {total}). It will be placed with Glow soon. Reply STOP to opt out.",
		'placed_tpl'       => "GLOW: Great news {seller_name}! Your {catalog} brochure order #{order_id} ({items} items, {total}) has been placed with Glow by {chair_name}. Your candles will be delivered to your group. Reply STOP to opt out.",
		'chair_placed_tpl' => "GLOW: Brochure order #{order_id} for seller {seller_name} ({items} items, {total}) has been placed. Glow order #{wc_order_id}. Reply STOP to opt out.",
		'seller_tpl'    => "GLOW: Thanks {seller_name}! Your {catalog} brochure order #{order_id} ({items} items, {total}) was sent to your chairperson {chair_name}. Track it on your dashboard: {seller_dashboard}",
		'chair_tpl'     => "GLOW: New brochure order from seller {seller_name} ({group}) - {catalog}, {items} items, {total}. Review it under Seller Brochure Orders: {chair_dashboard}",
	);
}
function glow_tsms_get() {
	$o = get_option( GLOW_TSMS_OPT, array() );
	return wp_parse_args( is_array( $o ) ? $o : array(), glow_tsms_defaults() );
}

add_action( 'admin_menu', function () {
	add_options_page( 'GLOW SMS (Twilio)', 'GLOW SMS', 'manage_options', 'glow-tsms', 'glow_tsms_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'glow_tsms', GLOW_TSMS_OPT, array( 'sanitize_callback' => function ( $in ) {
		$old = glow_tsms_get();
		$out = array();
		$out['account_sid']   = sanitize_text_field( $in['account_sid'] ?? '' );
		$tok                  = trim( (string) ( $in['auth_token'] ?? '' ) );
		$out['auth_token']    = '' === $tok ? $old['auth_token'] : $tok; // leave blank to keep the saved token
		$from                 = trim( (string) ( $in['from_number'] ?? '' ) );
		$out['from_number']   = 0 === stripos( $from, 'MG' ) ? preg_replace( '/[^A-Za-z0-9]/', '', $from ) : preg_replace( '/[^0-9+]/', '', $from );
		$out['country_code']  = preg_replace( '/[^0-9+]/', '', (string) ( $in['country_code'] ?? '+1' ) );
		$out['notify_seller'] = empty( $in['notify_seller'] ) ? 0 : 1;
		$out['notify_chair']  = empty( $in['notify_chair'] ) ? 0 : 1;
		$out['require_optin'] = empty( $in['require_optin'] ) ? 0 : 1;
		$out['notify_confirmed']    = empty( $in['notify_confirmed'] ) ? 0 : 1;
		$out['notify_placed']       = empty( $in['notify_placed'] ) ? 0 : 1;
		$out['notify_chair_placed'] = empty( $in['notify_chair_placed'] ) ? 0 : 1;
		$out['confirmed_tpl']    = sanitize_textarea_field( $in['confirmed_tpl'] ?? '' );
		$out['placed_tpl']       = sanitize_textarea_field( $in['placed_tpl'] ?? '' );
		$out['chair_placed_tpl'] = sanitize_textarea_field( $in['chair_placed_tpl'] ?? '' );
		$out['seller_tpl']    = sanitize_textarea_field( $in['seller_tpl'] ?? '' );
		$out['chair_tpl']     = sanitize_textarea_field( $in['chair_tpl'] ?? '' );
		return $out;
	} ) );
} );

function glow_tsms_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$o = glow_tsms_get();
	/* test send */
	$test_msg = '';
	if ( isset( $_POST['glow_tsms_test'] ) && check_admin_referer( 'glow_tsms_test' ) ) {
		$to  = sanitize_text_field( wp_unslash( $_POST['test_to'] ?? '' ) );
		$res = glow_tsms_send( $to, 'GLOW test message from ' . get_bloginfo( 'name' ) . ' — Twilio SMS is working.' );
		$test_msg = $res['ok'] ? '<div class="notice notice-success"><p>Test SMS sent to ' . esc_html( $res['to'] ) . ' (SID ' . esc_html( $res['sid'] ) . ').</p></div>'
			: '<div class="notice notice-error"><p>Twilio error: ' . esc_html( $res['error'] ) . '</p></div>';
	}
	$log = get_option( 'glow_tsms_log', array() );
	?>
	<div class="wrap">
		<h1>GLOW SMS (Twilio)</h1>
		<p>When a seller submits a brochure order from a seller catalog page, an SMS goes to the seller and to the chairperson.</p>
		<?php echo $test_msg; // phpcs:ignore ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'glow_tsms' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Twilio Account SID</th><td><input type="text" class="regular-text code" name="<?php echo GLOW_TSMS_OPT; ?>[account_sid]" value="<?php echo esc_attr( $o['account_sid'] ); ?>" placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"></td></tr>
				<tr><th scope="row">Twilio Auth Token</th><td><input type="password" class="regular-text code" name="<?php echo GLOW_TSMS_OPT; ?>[auth_token]" value="" placeholder="<?php echo $o['auth_token'] ? '•••••••• (saved — leave blank to keep)' : 'paste auth token'; ?>" autocomplete="new-password"></td></tr>
				<tr><th scope="row">From number</th><td><input type="text" class="regular-text code" name="<?php echo GLOW_TSMS_OPT; ?>[from_number]" value="<?php echo esc_attr( $o['from_number'] ); ?>" placeholder="+12145550123"><p class="description">Your Twilio phone number in E.164 format (+1…). Or a Messaging Service SID (MG…).</p></td></tr>
				<tr><th scope="row">Default country code</th><td><input type="text" class="small-text code" name="<?php echo GLOW_TSMS_OPT; ?>[country_code]" value="<?php echo esc_attr( $o['country_code'] ); ?>"><p class="description">Added to 10-digit numbers saved without a country code.</p></td></tr>
				<tr><th scope="row">Send to</th><td>
					<label><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[notify_seller]" value="1" <?php checked( $o['notify_seller'], 1 ); ?>> Seller (confirmation)</label><br>
					<label><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[notify_chair]" value="1" <?php checked( $o['notify_chair'], 1 ); ?>> Chairperson (new order alert)</label>
				</td></tr>
				<tr><th scope="row">Consent</th><td>
					<label><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[require_optin]" value="1" <?php checked( $o['require_optin'], 1 ); ?>> Only text people who opted in (SMS consent checkbox on registration, or "Yes, text me" on their dashboard)</label>
					<p class="description">Required for US A2P 10DLC compliance. Opted-in users: <?php echo (int) count( get_users( array( 'meta_key' => 'glow_sms_optin', 'meta_value' => '1', 'fields' => 'ID', 'number' => -1 ) ) ); ?></p>
				</td></tr>
				<tr><th scope="row">Seller message</th><td><textarea class="large-text" rows="3" name="<?php echo GLOW_TSMS_OPT; ?>[seller_tpl]"><?php echo esc_textarea( $o['seller_tpl'] ); ?></textarea></td></tr>
				<tr><th scope="row">Chairperson message</th><td><textarea class="large-text" rows="3" name="<?php echo GLOW_TSMS_OPT; ?>[chair_tpl]"><?php echo esc_textarea( $o['chair_tpl'] ); ?></textarea>
					<p class="description">Placeholders: {seller_name} {chair_name} {group} {catalog} {items} {total} {order_id} {wc_order_id} {seller_dashboard} {chair_dashboard}</p></td></tr>
				<tr><th scope="row" colspan="2" style="padding-bottom:0"><h2 style="margin:0">Chairperson approval steps</h2></th></tr>
				<tr><th scope="row">Money received confirmed</th><td>
					<label><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[notify_confirmed]" value="1" <?php checked( $o['notify_confirmed'], 1 ); ?>> Text the seller when the chairperson ticks "Money received"</label>
					<textarea class="large-text" rows="3" name="<?php echo GLOW_TSMS_OPT; ?>[confirmed_tpl]"><?php echo esc_textarea( $o['confirmed_tpl'] ); ?></textarea></td></tr>
				<tr><th scope="row">Order placed with Glow</th><td>
					<label><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[notify_placed]" value="1" <?php checked( $o['notify_placed'], 1 ); ?>> Text the seller when the chairperson checks out (order placed)</label>
					<textarea class="large-text" rows="3" name="<?php echo GLOW_TSMS_OPT; ?>[placed_tpl]"><?php echo esc_textarea( $o['placed_tpl'] ); ?></textarea>
					<label style="display:block;margin-top:8px"><input type="checkbox" name="<?php echo GLOW_TSMS_OPT; ?>[notify_chair_placed]" value="1" <?php checked( $o['notify_chair_placed'], 1 ); ?>> Also text the chairperson a confirmation</label>
					<textarea class="large-text" rows="2" name="<?php echo GLOW_TSMS_OPT; ?>[chair_placed_tpl]"><?php echo esc_textarea( $o['chair_placed_tpl'] ); ?></textarea></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<hr>
		<h2>Send a test SMS</h2>
		<form method="post">
			<?php wp_nonce_field( 'glow_tsms_test' ); ?>
			<input type="text" name="test_to" class="regular-text code" placeholder="+12145550123" required>
			<button class="button button-secondary" name="glow_tsms_test" value="1">Send test</button>
		</form>
		<hr>
		<h2>Last 20 sends</h2>
		<?php if ( ! $log ) : ?><p>No SMS sent yet.</p><?php else : ?>
		<table class="widefat striped" style="max-width:900px"><thead><tr><th>Time</th><th>Order</th><th>Who</th><th>To</th><th>Result</th></tr></thead><tbody>
		<?php foreach ( array_reverse( $log ) as $l ) : ?>
			<tr><td><?php echo esc_html( $l['t'] ); ?></td><td>#<?php echo esc_html( $l['order'] ); ?></td><td><?php echo esc_html( $l['who'] ); ?></td><td><?php echo esc_html( $l['to'] ); ?></td><td><?php echo $l['ok'] ? '<span style="color:#0a7">sent</span>' : '<span style="color:#c00">' . esc_html( $l['err'] ) . '</span>'; ?></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */
function glow_tsms_norm_phone( $raw ) {
	$o = glow_tsms_get();
	$p = preg_replace( '/[^0-9+]/', '', (string) $raw );
	if ( '' === $p ) { return ''; }
	if ( '+' === $p[0] ) { return $p; }
	$p = ltrim( $p, '0' );
	if ( 10 === strlen( $p ) ) { return $o['country_code'] . $p; }
	if ( 11 === strlen( $p ) && '1' === $p[0] ) { return '+' . $p; }
	return '+' . $p;
}

/** First non-empty phone from a list of user meta keys. */
function glow_tsms_user_phone( $uid, $keys ) {
	foreach ( $keys as $k ) {
		$v = get_user_meta( $uid, $k, true );
		if ( is_string( $v ) && preg_replace( '/\D/', '', $v ) !== '' ) { return glow_tsms_norm_phone( $v ); }
	}
	return '';
}

function glow_tsms_log( $entry ) {
	$log   = get_option( 'glow_tsms_log', array() );
	$log[] = $entry;
	update_option( 'glow_tsms_log', array_slice( $log, -20 ), false );
}

/** Send one SMS through Twilio. Returns array(ok, sid|error, to). */
function glow_tsms_send( $to, $body ) {
	$o  = glow_tsms_get();
	$to = glow_tsms_norm_phone( $to );
	if ( ! $o['account_sid'] || ! $o['auth_token'] || ! $o['from_number'] ) { return array( 'ok' => false, 'error' => 'Twilio settings incomplete', 'to' => $to ); }
	if ( ! $to ) { return array( 'ok' => false, 'error' => 'No phone number', 'to' => $to ); }
	$args = array( 'To' => $to, 'Body' => $body );
	if ( 0 === strpos( $o['from_number'], 'MG' ) ) { $args['MessagingServiceSid'] = $o['from_number']; } else { $args['From'] = $o['from_number']; }
	$res = wp_remote_post( 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $o['account_sid'] ) . '/Messages.json', array(
		'timeout' => 15,
		'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $o['account_sid'] . ':' . $o['auth_token'] ) ),
		'body'    => $args,
	) );
	if ( is_wp_error( $res ) ) { return array( 'ok' => false, 'error' => $res->get_error_message(), 'to' => $to ); }
	$code = wp_remote_retrieve_response_code( $res );
	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 200 && $code < 300 && ! empty( $json['sid'] ) ) { return array( 'ok' => true, 'sid' => $json['sid'], 'to' => $to ); }
	return array( 'ok' => false, 'error' => ( $json['message'] ?? ( 'HTTP ' . $code ) ), 'to' => $to );
}

/* ------------------------------------------------------------------ */
/* Trigger: seller submits a brochure order (custom table)             */
/* ------------------------------------------------------------------ */
/** Row + placeholders for a seller brochure order (custom table). */
function glow_tsms_order_ctx( $order_id ) {
	global $wpdb;
	$order_id = absint( $order_id );
	if ( ! $order_id || ! function_exists( 'glow_so_orders_table' ) ) { return null; }
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . glow_so_orders_table() . ' WHERE id = %d', $order_id ) );
	if ( ! $row ) { return null; }
	$fid = (int) $row->fundraiser_id;
	$sid = (int) $row->seller_id;
	$chair_name = trim( get_user_meta( $fid, 'first_name', true ) . ' ' . get_user_meta( $fid, 'last_name', true ) );
	$group      = get_user_meta( $fid, 'user_registration_name_of_school_business', true );
	$catalog    = function_exists( 'glow_so_catalog_label' ) ? glow_so_catalog_label( $row->catalog ) : $row->catalog;
	$seller     = $row->seller_name ? $row->seller_name : trim( get_user_meta( $sid, 'first_name', true ) . ' ' . get_user_meta( $sid, 'last_name', true ) );
	return array( 'row' => $row, 'fid' => $fid, 'sid' => $sid, 'vars' => array(
		'{seller_name}'      => $seller ? $seller : 'Seller',
		'{chair_name}'       => $chair_name ? $chair_name : 'your chairperson',
		'{group}'            => $group ? $group : 'your group',
		'{catalog}'          => $catalog,
		'{items}'            => (int) $row->item_count,
		'{total}'            => '$' . number_format( (float) $row->order_total, 2 ),
		'{order_id}'         => $order_id,
		'{wc_order_id}'      => isset( $row->wc_order_id ) ? (int) $row->wc_order_id : '',
		'{seller_dashboard}' => home_url( '/seller-dashboard/' ),
		'{chair_dashboard}'  => home_url( '/fundraiser-dashboard/' ),
	) );
}
/** Send one stage SMS to a user, once per order+stage. */
function glow_tsms_stage_send( $ctx, $stage, $uid, $who, $tpl, $phone_keys ) {
	$flag = 'glow_tsms_sent_' . $ctx['row']->id . '_' . $stage;
	if ( get_option( $flag ) ) { return; }
	update_option( $flag, time(), false );
	if ( ! glow_tsms_can_text( $uid ) ) {
		glow_tsms_log( array( 't' => current_time( 'mysql' ), 'order' => $ctx['row']->id, 'who' => $who . ' #' . $uid . ' (' . $stage . ')', 'to' => '-', 'ok' => false, 'err' => 'not opted in' ) );
		return;
	}
	$to = glow_tsms_user_phone( $uid, $phone_keys );
	$r  = glow_tsms_send( $to, strtr( $tpl, $ctx['vars'] ) );
	glow_tsms_log( array( 't' => current_time( 'mysql' ), 'order' => $ctx['row']->id, 'who' => $who . ' #' . $uid . ' (' . $stage . ')', 'to' => $to, 'ok' => $r['ok'], 'err' => $r['error'] ?? '' ) );
}
function glow_tsms_seller_keys() { return array( 'billing_phone', 'user_registration_billing_phone', 'phone', 'phone_number', 'user_registration_phone' ); }
function glow_tsms_chair_keys()  { return array( 'chairperson_phone', 'user_registration_input_box_phone', 'phone_number', 'billing_phone' ); }

/* Stage 1: seller submitted the order -> seller confirmation + chairperson alert */
function glow_tsms_notify_order( $order_id ) {
	$o   = glow_tsms_get();
	$ctx = glow_tsms_order_ctx( $order_id );
	if ( ! $ctx ) { return; }
	if ( get_option( 'glow_tsms_sent_' . $ctx['row']->id ) ) { return; } // once per order
	update_option( 'glow_tsms_sent_' . $ctx['row']->id, time(), false );
	if ( $o['notify_seller'] ) { glow_tsms_stage_send( $ctx, 'submitted', $ctx['sid'], 'seller', $o['seller_tpl'], glow_tsms_seller_keys() ); }
	if ( $o['notify_chair'] )  { glow_tsms_stage_send( $ctx, 'submitted-chair', $ctx['fid'], 'chair', $o['chair_tpl'], glow_tsms_chair_keys() ); }
}

/* Stage 2: chairperson ticked "Money received" (status -> confirmed) -> seller */
add_action( 'wp_ajax_glow_money_received', function () {
	$id = absint( $_POST['order_id'] ?? 0 );
	if ( ! $id ) { return; }
	add_action( 'shutdown', function () use ( $id ) {
		$o = glow_tsms_get();
		if ( empty( $o['notify_confirmed'] ) ) { return; }
		$ctx = glow_tsms_order_ctx( $id );
		if ( ! $ctx || empty( $ctx['row']->money_received ) ) { return; } // un-ticked or not saved
		glow_tsms_stage_send( $ctx, 'confirmed', $ctx['sid'], 'seller', $o['confirmed_tpl'], glow_tsms_seller_keys() );
	} );
}, 1 );

/* Stage 3: chairperson checked out -> the Fundraiser module marks the seller orders "placed" with the WC order id (priority 20); we run after it. */
add_action( 'woocommerce_checkout_update_order_meta', function ( $wc_order_id ) {
	global $wpdb;
	if ( ! function_exists( 'glow_so_orders_table' ) ) { return; }
	$o   = glow_tsms_get();
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . glow_so_orders_table() . " WHERE wc_order_id = %d AND status = 'placed'", $wc_order_id ) );
	foreach ( (array) $ids as $id ) {
		$ctx = glow_tsms_order_ctx( $id );
		if ( ! $ctx ) { continue; }
		if ( $o['notify_placed'] )       { glow_tsms_stage_send( $ctx, 'placed', $ctx['sid'], 'seller', $o['placed_tpl'], glow_tsms_seller_keys() ); }
		if ( $o['notify_chair_placed'] ) { glow_tsms_stage_send( $ctx, 'placed-chair', $ctx['fid'], 'chair', $o['chair_placed_tpl'], glow_tsms_chair_keys() ); }
	}
}, 25 );

/* 1) Action Scheduler job the Fundraiser module queues right after saving the order. */
add_action( 'glow_so_new_order_mail', 'glow_tsms_notify_order', 5, 1 );

/* 2) Fallback: at the end of the seller's submit request, pick up the row just inserted. */
add_action( 'wp_ajax_glow_submit_order', function () {
	add_action( 'shutdown', function () {
		global $wpdb;
		if ( ! function_exists( 'glow_so_orders_table' ) ) { return; }
		$sid = get_current_user_id();
		if ( ! $sid ) { return; }
		$id = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT id FROM ' . glow_so_orders_table() . ' WHERE seller_id = %d AND submitted_at >= %s ORDER BY id DESC LIMIT 1',
			$sid, gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 120 )
		) );
		if ( $id ) { glow_tsms_notify_order( $id ); }
	} );
}, 1 );

/* ------------------------------------------------------------------ */
/* Consent (A2P 10DLC): opt-in checkbox on registration + dashboards   */
/* ------------------------------------------------------------------ */
function glow_tsms_can_text( $uid ) {
	$o = glow_tsms_get();
	if ( empty( $o['require_optin'] ) ) { return true; }
	return '1' === (string) get_user_meta( $uid, 'glow_sms_optin', true );
}
function glow_tsms_disclosure( $lead = 'Yes, text me order updates. By checking this box' ) {
	return $lead . ' you agree to receive SMS messages from GLOW Scented Candles about your fundraiser or seller account (e.g. brochure order confirmations, order status and campaign reminders) at the mobile number provided. Consent is not a condition of purchase. Message frequency varies. Msg &amp; data rates may apply. Reply STOP to cancel, HELP for help. See our <a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '" target="_blank">Privacy Policy</a> and <a href="' . esc_url( home_url( '/terms-conditions/' ) ) . '" target="_blank">Terms</a>.';
}
function glow_tsms_is_reg_page() {
	$uri = (string) $_SERVER['REQUEST_URI'];
	return (bool) preg_match( '#/(seller-registers|fundraiser-register|seller-rebooking|rebook-seller)/#', $uri );
}
/* Registration forms: add the consent checkbox (required) under the phone field; remember consent in a cookie the AJAX submit carries. */
add_action( 'wp_footer', function () {
	if ( ! glow_tsms_is_reg_page() ) { return; }
	?>
	<style>
	.glow-sms-optin{margin:14px 0 6px;padding:12px 14px;border:1px solid #e3e1ee;border-radius:12px;background:#faf9fe;font-size:13.5px;line-height:1.5;color:#3a3752;display:flex;gap:10px;align-items:flex-start}
	.glow-sms-optin input{margin:4px 0 0;flex:0 0 auto;width:18px;height:18px}
	.glow-sms-optin a{color:#ec0f63;text-decoration:underline}
	.glow-sms-optin.is-error{border-color:#e05a86;background:#fff2f6}
	</style>
	<script>
	(function(){
		var forms = document.querySelectorAll('form.register, form.ur-frontend-form, .ur-frontend-form form, form[class*="user-registration"]');
		if (!forms.length) forms = document.querySelectorAll('.ur-frontend-form');
		Array.prototype.forEach.call(forms, function(form){
			if (form.querySelector('.glow-sms-optin')) return;
			var phone = form.querySelector('input[type="tel"], input[name*="phone" i], input[id*="phone" i]');
			var box = document.createElement('label'); box.className = 'glow-sms-optin';
			box.innerHTML = '<input type="checkbox" id="glow_sms_optin" name="glow_sms_optin" value="1"><span><?php echo str_replace( "'", "\\'", glow_tsms_disclosure() ); ?></span>';
			var anchor = phone ? (phone.closest('.ur-field-item, .form-row, .field-item, p, div') || phone) : null;
			if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor.nextSibling);
			else { var btn = form.querySelector('button[type="submit"], input[type="submit"], .ur-submit-button'); if (btn) (btn.closest('.ur-button-container, p, div') || btn).insertAdjacentElement('beforebegin', box); else form.appendChild(box); }
			var cb = box.querySelector('input');
			var setCookie = function(v){ document.cookie = 'glow_sms_optin=' + (v ? '1' : '0') + '; path=/; max-age=86400; SameSite=Lax'; };
			setCookie(false);
			cb.addEventListener('change', function(){ setCookie(cb.checked); box.classList.remove('is-error'); });
		});
	})();
	</script>
	<?php
} );
/* User Registration plugin: save consent when the account is created. */
add_action( 'user_registration_after_register_user_action', function ( $valid_form_data, $form_id, $user_id ) {
	if ( $user_id && ! empty( $_COOKIE['glow_sms_optin'] ) && '1' === $_COOKIE['glow_sms_optin'] ) {
		update_user_meta( $user_id, 'glow_sms_optin', '1' );
		update_user_meta( $user_id, 'glow_sms_optin_at', current_time( 'mysql' ) );
		update_user_meta( $user_id, 'glow_sms_optin_ip', sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}
}, 10, 3 );
add_action( 'user_register', function ( $user_id ) {
	if ( ! empty( $_COOKIE['glow_sms_optin'] ) && '1' === $_COOKIE['glow_sms_optin'] && ! get_user_meta( $user_id, 'glow_sms_optin', true ) ) {
		update_user_meta( $user_id, 'glow_sms_optin', '1' );
		update_user_meta( $user_id, 'glow_sms_optin_at', current_time( 'mysql' ) );
	}
}, 20 );

/* Dashboards: let existing sellers / chairpersons opt in (or out) with one click. */
add_action( 'wp_footer', function () {
	if ( ! is_user_logged_in() ) { return; }
	$uri = (string) $_SERVER['REQUEST_URI'];
	if ( false === strpos( $uri, '/seller-dashboard' ) && false === strpos( $uri, '/fundraiser-dashboard' ) ) { return; }
	$uid = get_current_user_id();
	$on  = '1' === (string) get_user_meta( $uid, 'glow_sms_optin', true );
	$is_sd = false !== strpos( $uri, '/seller-dashboard' );
	?>
	<style>
	.glow-sms-bar{max-width:1240px;margin:0 auto 18px;padding:14px 18px;border-radius:16px;background:#fff;border:1px solid #e8e8f0;box-shadow:0 2px 6px rgba(22,20,50,.05);display:flex;gap:14px;align-items:flex-start;font-family:inherit}
	.glow-sms-bar .ic{width:40px;height:40px;border-radius:50%;background:#ec0f63;color:#fff;display:inline-flex;align-items:center;justify-content:center;flex:0 0 40px;font-size:18px}
	.glow-sms-bar b{display:block;font-size:15px;color:#181735;margin-bottom:2px}
	.glow-sms-bar p{margin:0;font-size:13px;line-height:1.5;color:#6f6c85}
	.glow-sms-bar p a{color:#ec0f63}
	.glow-sms-bar .act{margin-left:auto;flex:0 0 auto;display:flex;flex-direction:column;gap:6px;align-items:flex-end}
	.glow-sms-bar button{border:0;border-radius:999px;padding:10px 18px;font-weight:800;font-size:13px;cursor:pointer;background:#ec0f63;color:#fff}
	.glow-sms-bar button.is-off{background:#f1f0f7;color:#181735}
	.glow-sms-bar.is-on{border-color:#bfe9d6;background:#f2fbf6}
	@media(max-width:700px){.glow-sms-bar{flex-wrap:wrap}.glow-sms-bar .act{margin-left:0;width:100%;align-items:flex-start}}
	</style>
	<script>
	(function(){
		var host = document.querySelector('<?php echo $is_sd ? '.glow-sd-board' : '.glow-fd-board'; ?>') || document.querySelector('main') || document.body;
		var bar = document.createElement('div'); bar.className = 'glow-sms-bar' + (<?php echo $on ? 'true' : 'false'; ?> ? ' is-on' : '');
		var on = <?php echo $on ? 'true' : 'false'; ?>;
		function render(){
			bar.className = 'glow-sms-bar' + (on ? ' is-on' : '');
			bar.innerHTML = '<span class="ic">&#128241;</span><div><b>' + (on ? 'Text alerts are ON' : 'Get text alerts for brochure orders') + '</b><p>' + (on
				? 'We\'ll text you when a brochure order is submitted. Reply STOP to any message to opt out, or turn alerts off here.'
				: '<?php echo str_replace( "'", "\\'", glow_tsms_disclosure( 'By tapping "Yes, text me"' ) ); ?>') + '</p></div><div class="act"><button type="button" class="' + (on ? 'is-off' : '') + '">' + (on ? 'Turn off' : 'Yes, text me') + '</button></div>';
			bar.querySelector('button').addEventListener('click', function(){
				var b = this; b.disabled = true;
				var fd = new FormData(); fd.append('action','glow_tsms_optin'); fd.append('nonce','<?php echo wp_create_nonce( 'glow_tsms_optin' ); ?>'); fd.append('on', on ? '0' : '1');
				fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {method:'POST', credentials:'same-origin', body:fd}).then(function(r){return r.json();}).then(function(j){ if (j && j.success) { on = !on; render(); } else { b.disabled = false; alert((j && j.data && j.data.msg) || 'Could not save'); } }).catch(function(){ b.disabled = false; });
			});
		}
		render();
		host.insertBefore(bar, host.firstChild);
	})();
	</script>
	<?php
}, 30 );
add_action( 'wp_ajax_glow_tsms_optin', function () {
	check_ajax_referer( 'glow_tsms_optin', 'nonce' );
	$uid = get_current_user_id();
	if ( ! $uid ) { wp_send_json_error( array( 'msg' => 'Not logged in' ) ); }
	$on = ! empty( $_POST['on'] ) && '1' === $_POST['on'];
	update_user_meta( $uid, 'glow_sms_optin', $on ? '1' : '0' );
	update_user_meta( $uid, 'glow_sms_optin_at', current_time( 'mysql' ) );
	update_user_meta( $uid, 'glow_sms_optin_ip', sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	wp_send_json_success( array( 'on' => $on ) );
} );

/* ------------------------------------------------------------------ */
/* Policy pages: SMS program disclosures (A2P 10DLC)                   */
/* Rendered right after the policy text widget on /privacy-policy/     */
/* and /terms-conditions/ (Elementor pages 3 and 865).                 */
/* ------------------------------------------------------------------ */
function glow_tsms_policy_html( $which ) {
	$support = 'contact@glowscentedcandles.com';
	if ( 'privacy' === $which ) {
		return '<div class="glow-sms-policy" id="sms-privacy"><h3>SMS / Text Messaging</h3>'
			. '<p>If you provide your mobile phone number and opt in (by checking the SMS consent box on our seller or chairperson registration form, or by choosing "Yes, text me" on your dashboard), GLOW Scented Candles may send you text messages related to your fundraiser or seller account — for example a confirmation when a brochure order is submitted, order status updates, and reminders about your campaign. We do not send marketing text messages unless you separately opt in to them.</p>'
			. '<p><strong>No mobile information will be shared with third parties or affiliates for marketing or promotional purposes.</strong> Mobile phone numbers and SMS opt-in consent are used only to deliver the messages you requested and are shared only with our SMS delivery provider for that purpose. All other categories of personal information described in this policy exclude text-messaging originator opt-in data and consent; this information will not be shared with any third parties.</p>'
			. '<p>Message frequency varies based on your account activity. Message and data rates may apply. You can opt out at any time by replying <strong>STOP</strong> to any message or by turning text alerts off on your dashboard. Reply <strong>HELP</strong> for help, or contact us at <a href="mailto:' . $support . '">' . $support . '</a>.</p></div>';
	}
	return '<div class="glow-sms-policy" id="sms-terms"><h3>SMS Terms &amp; Conditions (GLOW Fundraiser Alerts)</h3>'
		. '<p><strong>Program description:</strong> GLOW Scented Candles offers an SMS program ("GLOW Fundraiser Alerts") for fundraiser chairpersons and sellers. When you opt in you will receive account and order-related text messages such as brochure order confirmations, order status updates and campaign reminders.</p>'
		. '<p><strong>How to opt in:</strong> Check the SMS consent box when you register as a seller or chairperson on glowscentedcandles.com, or select "Yes, text me" on your seller or fundraiser dashboard. Consent is not a condition of purchase.</p>'
		. '<p><strong>Message frequency:</strong> Message frequency varies depending on your account and order activity.</p>'
		. '<p><strong>Cost:</strong> Message and data rates may apply. Check with your mobile carrier for details.</p>'
		. '<p><strong>How to opt out:</strong> Reply <strong>STOP</strong> to any message at any time to cancel. You will receive a one-time confirmation message and no further texts. You can also turn alerts off from your dashboard.</p>'
		. '<p><strong>Help:</strong> Reply <strong>HELP</strong> to any message or email <a href="mailto:' . $support . '">' . $support . '</a>.</p>'
		. '<p><strong>Carriers:</strong> Carriers are not liable for delayed or undelivered messages. Supported carriers include all major US carriers.</p>'
		. '<p><strong>Privacy:</strong> Your mobile information will not be shared with third parties for marketing purposes. See our <a href="' . esc_url( home_url( '/privacy-policy/' ) ) . '">Privacy Policy</a>.</p></div>';
}
add_action( 'elementor/frontend/widget/after_render', function ( $widget ) {
	static $done = false;
	if ( $done || 'text-editor' !== $widget->get_name() ) { return; }
	$pid = get_the_ID();
	if ( 3 === (int) $pid || is_page( 'privacy-policy' ) ) { $done = true; echo glow_tsms_policy_html( 'privacy' ); }
	elseif ( 865 === (int) $pid || is_page( 'terms-conditions' ) ) { $done = true; echo glow_tsms_policy_html( 'terms' ); }
} );
add_action( 'wp_head', function () {
	if ( is_page( array( 'privacy-policy', 'terms-conditions' ) ) ) {
		echo '<style>.glow-sms-policy{margin:26px 0 10px;padding:22px 24px;border-radius:16px;background:#faf9fe;border:1px solid #e8e8f0}.glow-sms-policy h3{margin:0 0 12px;font-size:20px}.glow-sms-policy p{margin:0 0 10px;line-height:1.6}</style>';
	}
} );

/* =====================================================================================
 * [glow_tsms_bc Dec 2026] Chairperson -> sellers text messages
 * Client request (Candace, Dec 2026): the chairperson (director) can text the sellers of
 * their fundraiser: pick one of Glow's preset messages or write their own.
 * Only sellers who opted in to texts (and have a phone number) receive it.
 * Page: /fundraiser-text-sellers/   Presets: Settings -> GLOW SMS Presets
 * ===================================================================================== */
define( 'GLOW_TSMS_BC_PRESETS', 'glow_tsms_bc_presets' );
define( 'GLOW_TSMS_BC_DAILY', 3 );   // sends per fundraiser per 24 hours
define( 'GLOW_TSMS_BC_MAX', 300 );   // characters a chairperson can type

function glow_tsms_bc_default_presets() {
	return array(
		'Our GLOW fundraiser has started! Share your link with family and friends today: {seller_link}',
		'Great start, {first_name}! Keep sharing your link. Every order helps us reach our goal: {seller_link}',
		'Have you hit your goal yet? Check your sales on your seller dashboard: {seller_dashboard}',
		'Only a few days left! Our fundraiser ends {end_date}. One more share can make a big difference: {seller_link}',
		'Thank you for selling for our fundraiser, {first_name}! We could not have done it without you.',
	);
}
function glow_tsms_bc_presets() {
	$p = get_option( GLOW_TSMS_BC_PRESETS, null );
	if ( ! is_array( $p ) || ! $p ) {
		$p = glow_tsms_bc_default_presets();
	}
	return array_values( array_filter( array_map( 'trim', $p ) ) );
}

/** Sellers of a fundraiser: array of [id, name, phone, can]. */
function glow_tsms_bc_sellers( $fid ) {
	$out = array();
	$ids = get_users( array( 'meta_key' => 'user_registration_seller_fundraiser', 'meta_value' => (string) (int) $fid, 'fields' => 'ID', 'number' => -1 ) );
	foreach ( $ids as $uid ) {
		$uid   = (int) $uid;
		$name  = trim( get_user_meta( $uid, 'first_name', true ) . ' ' . get_user_meta( $uid, 'last_name', true ) );
		$phone = glow_tsms_user_phone( $uid, glow_tsms_seller_keys() );
		$out[] = array(
			'id'    => $uid,
			'name'  => '' !== $name ? $name : '#' . $uid,
			'phone' => $phone,
			'can'   => ( '' !== $phone && glow_tsms_can_text( $uid ) ),
		);
	}
	return $out;
}

/** The text one seller receives. */
function glow_tsms_bc_body( $fid, $uid, $message ) {
	$group = trim( (string) get_user_meta( $fid, 'user_registration_name_of_school_business', true ) );
	$end   = (string) get_user_meta( $fid, 'user_registration_end_date', true );
	$end   = $end && strtotime( $end ) ? date_i18n( 'M j', strtotime( $end ) ) : 'soon';
	$first = trim( (string) get_user_meta( $uid, 'first_name', true ) );
	$text  = strtr( $message, array(
		'{first_name}'       => '' !== $first ? $first : 'there',
		'{group}'            => $group,
		'{end_date}'         => $end,
		'{seller_link}'      => home_url( '/seller/' . (int) $uid . '/' ),
		'{seller_dashboard}' => home_url( '/seller-dashboard/' ),
	) );
	return 'GLOW' . ( '' !== $group ? ' - ' . $group : '' ) . ': ' . $text . ' Reply STOP to opt out.';
}

/** Background send of one text (Action Scheduler), so a big group never times out. */
add_action( 'glow_tsms_bc_send_one', function ( $fid, $uid, $message ) {
	if ( ! glow_tsms_can_text( $uid ) ) {
		return;
	}
	$phone = glow_tsms_user_phone( $uid, glow_tsms_seller_keys() );
	$res   = glow_tsms_send( $phone, glow_tsms_bc_body( $fid, $uid, $message ) );
	glow_tsms_log( array( 'time' => current_time( 'mysql' ), 'stage' => 'chair message #' . (int) $fid, 'to' => $res['to'] ?? $phone, 'ok' => ! empty( $res['ok'] ), 'error' => $res['error'] ?? '' ) );
}, 10, 3 );

/* ---- the page ---- */
add_action( 'template_redirect', function () {
	$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
	if ( 'fundraiser-text-sellers' !== $path ) {
		return;
	}
	if ( ! function_exists( 'glow_ct_guard' ) || ! function_exists( 'glow_ct_open' ) ) {
		return;
	}
	$fid      = glow_ct_guard();
	$is_admin = current_user_can( 'manage_options' );
	$sellers  = glow_tsms_bc_sellers( $fid );
	$ready    = array_filter( $sellers, function ( $s ) { return $s['can']; } );
	$presets  = glow_tsms_bc_presets();
	$history  = get_user_meta( $fid, 'glow_tsms_bc_history', true );
	$history  = is_array( $history ) ? $history : array();
	$recent   = array_filter( $history, function ( $h ) { return ( time() - (int) $h['ts'] ) < DAY_IN_SECONDS; } );
	$notice   = ''; $error = ''; $message = '';

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['glow_tsms_bc_nonce'] ) ) {
		$message = trim( sanitize_textarea_field( wp_unslash( $_POST['glow_tsms_bc_message'] ?? '' ) ) );
		$message = preg_replace( '/\s+/', ' ', $message );
		if ( ! wp_verify_nonce( $_POST['glow_tsms_bc_nonce'], 'glow_tsms_bc_' . $fid ) ) {
			$error = 'Your session expired. Please try again.';
		} elseif ( '' === $message ) {
			$error = 'Please pick a message or write your own.';
		} elseif ( mb_strlen( $message ) > GLOW_TSMS_BC_MAX ) {
			$error = 'Please keep the message under ' . GLOW_TSMS_BC_MAX . ' characters.';
		} elseif ( ! $ready ) {
			$error = 'None of your sellers can receive texts yet. Sellers turn texts on from their dashboard ("Yes, text me").';
		} elseif ( ! $is_admin && count( $recent ) >= GLOW_TSMS_BC_DAILY ) {
			$error = 'You can send up to ' . GLOW_TSMS_BC_DAILY . ' texts a day. Please try again tomorrow.';
		} else {
			$queued = 0;
			foreach ( $ready as $s ) {
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action( 'glow_tsms_bc_send_one', array( (int) $fid, (int) $s['id'], $message ), 'glow-sms' );
				} else {
					do_action( 'glow_tsms_bc_send_one', (int) $fid, (int) $s['id'], $message );
				}
				$queued++;
			}
			$history[] = array( 'ts' => time(), 'by' => get_current_user_id(), 'count' => $queued, 'text' => $message );
			update_user_meta( $fid, 'glow_tsms_bc_history', array_slice( $history, -20 ) );
			$notice  = 'Your message is on its way to ' . $queued . ' seller' . ( 1 === $queued ? '' : 's' ) . '.';
			$message = '';
		}
	}

	glow_ct_open( $fid, 'Text Your Sellers', 'Send a text message to the sellers in your fundraiser. Pick one of our ready-made messages or write your own.' );
	$sample = $ready ? reset( $ready ) : ( $sellers ? reset( $sellers ) : array( 'id' => 0 ) );
	?>
	<style>
	.glow-bc-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}@media(max-width:820px){.glow-bc-grid{grid-template-columns:1fr}}
	.glow-bc-preset{display:flex;gap:10px;align-items:flex-start;border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin:0 0 10px;cursor:pointer;font-size:14px;line-height:1.45}
	.glow-bc-preset:hover{border-color:var(--pink)}.glow-bc-preset input{margin-top:3px}
	.glow-bc-ta{width:100%;min-height:130px;border:1px solid var(--line);border-radius:12px;padding:12px;font:inherit;font-size:15px;resize:vertical}
	.glow-bc-meta{display:flex;justify-content:space-between;color:var(--muted);font-size:13px;margin:6px 0 14px}
	.glow-bc-preview{background:#f6f6fb;border-radius:12px;padding:12px 14px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-break:break-word}
	.glow-bc-ok{background:#e9f8f1;color:#0a7a52;border-radius:12px;padding:12px 14px;margin:0 0 16px;font-weight:600}
	.glow-bc-err{background:#fdecef;color:#b4123f;border-radius:12px;padding:12px 14px;margin:0 0 16px;font-weight:600}
	.glow-bc-stat{font-size:14px;margin:0 0 6px}.glow-bc-stat b{font-size:18px}
	</style>
	<?php if ( $notice ) : ?><div class="glow-bc-ok"><?php echo esc_html( $notice ); ?></div><?php endif; ?>
	<?php if ( $error ) : ?><div class="glow-bc-err"><?php echo esc_html( $error ); ?></div><?php endif; ?>
	<div class="glow-bc-grid">
		<div class="glow-ct-card">
			<h3>1. Pick a message</h3>
			<?php foreach ( $presets as $i => $p ) : ?>
				<label class="glow-bc-preset"><input type="radio" name="glow_bc_pick" value="<?php echo esc_attr( $p ); ?>"><span><?php echo esc_html( $p ); ?></span></label>
			<?php endforeach; ?>
			<label class="glow-bc-preset"><input type="radio" name="glow_bc_pick" value=""><span><b>Write my own message</b></span></label>
		</div>
		<div class="glow-ct-card">
			<h3>2. Review and send</h3>
			<p class="glow-bc-stat"><b><?php echo (int) count( $ready ); ?></b> of <?php echo (int) count( $sellers ); ?> sellers can receive texts</p>
			<p class="glow-ct-muted" style="margin:0 0 14px;font-size:13px">Only sellers who turned on text alerts get your message. You can send up to <?php echo (int) GLOW_TSMS_BC_DAILY; ?> texts a day.</p>
			<form method="post" onsubmit="return confirm('Send this text to <?php echo (int) count( $ready ); ?> seller(s)?');">
				<?php wp_nonce_field( 'glow_tsms_bc_' . $fid, 'glow_tsms_bc_nonce' ); ?>
				<textarea class="glow-bc-ta" id="glow-bc-msg" name="glow_tsms_bc_message" maxlength="<?php echo (int) GLOW_TSMS_BC_MAX; ?>" placeholder="Pick a message on the left, or type your own here."><?php echo esc_textarea( $message ); ?></textarea>
				<div class="glow-bc-meta"><span>You can use {first_name}, {seller_link}, {end_date}</span><span id="glow-bc-count">0 / <?php echo (int) GLOW_TSMS_BC_MAX; ?></span></div>
				<p style="margin:0 0 6px;font-weight:600;font-size:14px">What a seller will see:</p>
				<div class="glow-bc-preview" id="glow-bc-preview"></div>
				<p style="margin:16px 0 0"><button type="submit" class="glow-ct-btn is-dark" <?php disabled( ! $ready ); ?>>Send text</button></p>
			</form>
		</div>
	</div>
	<?php if ( $history ) : ?>
		<div class="glow-ct-card"><h3>Sent messages</h3><div class="glow-ct-tw"><table><thead><tr><th>Date</th><th>Sellers</th><th>Message</th></tr></thead><tbody>
		<?php foreach ( array_reverse( $history ) as $h ) : ?>
			<tr><td><?php echo esc_html( date_i18n( 'M j, Y g:i a', (int) $h['ts'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?></td><td><?php echo (int) $h['count']; ?></td><td><?php echo esc_html( $h['text'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table></div></div>
	<?php endif; ?>
	<script>
	(function(){
		var ta=document.getElementById('glow-bc-msg'), pv=document.getElementById('glow-bc-preview'), ct=document.getElementById('glow-bc-count');
		var sample=<?php echo wp_json_encode( array(
			'pre'  => wp_strip_all_tags( glow_tsms_bc_body( $fid, (int) $sample['id'], '%%MSG%%' ) ),
			'map'  => array(
				'{first_name}'       => trim( (string) get_user_meta( (int) $sample['id'], 'first_name', true ) ) ?: 'Alex',
				'{group}'            => (string) get_user_meta( $fid, 'user_registration_name_of_school_business', true ),
				'{end_date}'         => ( ( $e = (string) get_user_meta( $fid, 'user_registration_end_date', true ) ) && strtotime( $e ) ) ? date_i18n( 'M j', strtotime( $e ) ) : 'soon',
				'{seller_link}'      => home_url( '/seller/' . (int) $sample['id'] . '/' ),
				'{seller_dashboard}' => home_url( '/seller-dashboard/' ),
			),
		) ); ?>;
		function draw(){ var t=ta.value.replace(/\s+/g,' ').trim(); ct.textContent=ta.value.length+' / <?php echo (int) GLOW_TSMS_BC_MAX; ?>';
			for(var k in sample.map){ t=t.split(k).join(sample.map[k]); }
			pv.textContent = t ? sample.pre.replace('%%MSG%%', t) : '(your message will show here)'; }
		document.querySelectorAll('input[name=glow_bc_pick]').forEach(function(r){ r.addEventListener('change',function(){ ta.value=r.value; draw(); ta.focus(); }); });
		ta.addEventListener('input',draw); draw();
	})();
	</script>
	<?php
	glow_ct_close();
}, 5 );

/* ---- "Text My Sellers" tile in the chairperson dashboard's Additional Tools ---- */
add_action( 'wp_footer', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'glow_ct_url' ) || ! function_exists( 'glow_ct_fid' ) ) {
		return;
	}
	$path = trim( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
	if ( 'fundraiser-dashboard' !== $path ) {
		return;
	}
	$url = glow_ct_url( '/fundraiser-text-sellers/', glow_ct_fid() );
	?>
	<script id="glow-tsms-bc-tile">
	(function(){ function add(){
		var g=document.querySelector('.glow-fd-tools-grid'); if(!g||g.querySelector('[data-glow-bc]')) return;
		var src=Array.prototype.slice.call(g.querySelectorAll('a')).filter(function(a){ return /Claims/i.test(a.textContent); })[0] || g.querySelector('a'); if(!src) return;
		var a=src.cloneNode(true); a.setAttribute('data-glow-bc','1'); a.href=<?php echo wp_json_encode( $url ); ?>;
		var ic=a.querySelector('span'); var txt=document.createTextNode(' Text My Sellers ');
		Array.prototype.slice.call(a.childNodes).forEach(function(n){ if(n!==ic) a.removeChild(n); });
		if(ic){ ic.innerHTML='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>'; }
		a.appendChild(txt); src.parentNode.insertBefore(a, src.nextSibling);
	} if(document.readyState==='loading'){ document.addEventListener('DOMContentLoaded',function(){ setTimeout(add,50); }); } else { setTimeout(add,50); } })();
	</script>
	<?php
}, 99 );

/* ---- Settings -> GLOW SMS Presets (Glow writes the ready-made messages) ---- */
add_action( 'admin_menu', function () {
	add_options_page( 'GLOW SMS Presets', 'GLOW SMS Presets', 'manage_options', 'glow-tsms-presets', function () {
		if ( isset( $_POST['glow_tsms_bc_presets'] ) && check_admin_referer( 'glow_tsms_bc_presets' ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', wp_unslash( $_POST['glow_tsms_bc_presets'] ) );
			$lines = array_values( array_filter( array_map( function ( $l ) { return trim( sanitize_text_field( $l ) ); }, $lines ) ) );
			update_option( GLOW_TSMS_BC_PRESETS, $lines, false );
			echo '<div class="notice notice-success"><p>Preset messages saved.</p></div>';
		}
		?>
		<div class="wrap"><h1>GLOW SMS Presets</h1>
		<p>Ready-made messages chairpersons can pick on their dashboard (Additional Tools &rarr; Text My Sellers). <b>One message per line.</b><br>
		You can use: <code>{first_name}</code> seller's first name, <code>{seller_link}</code> seller's share link, <code>{seller_dashboard}</code> seller dashboard link, <code>{end_date}</code> fundraiser end date, <code>{group}</code> group name.<br>
		Every text starts with "GLOW - Group name:" and ends with "Reply STOP to opt out." automatically.</p>
		<form method="post"><?php wp_nonce_field( 'glow_tsms_bc_presets' ); ?>
		<textarea name="glow_tsms_bc_presets" rows="12" style="width:100%;max-width:900px;font-size:14px"><?php echo esc_textarea( implode( "\n", glow_tsms_bc_presets() ) ); ?></textarea>
		<?php submit_button( 'Save presets' ); ?></form></div>
		<?php
	} );
} );
/* ===== end [glow_tsms_bc Dec 2026] ===== */
