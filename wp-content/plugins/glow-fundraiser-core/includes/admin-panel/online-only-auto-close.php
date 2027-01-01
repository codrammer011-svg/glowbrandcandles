<?php
/**
 * Online-only fundraisers close themselves 7 days after their end date: the
 * fundraiser is closed out like a manual close out, Glow gets a notification and
 * the chairperson gets the final report. Brochure fundraisers are left to the
 * brochure order and the 30-day job in create_merge_order_by_cron_job.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GLOW_ONLINE_ONLY_CLOSE_DAYS', 7 );
// Groups that ended before the new site went live were never closed; leave them
// to a manual close out rather than emailing chairpersons about old campaigns.
define( 'GLOW_ONLINE_ONLY_CLOSE_FROM', '2026-10-01' );

function glow_is_online_only_fundraiser( $user_id ) {
	$pref = trim( (string) get_user_meta( $user_id, 'user_registration_fundraiser_preference', true ) );
	if ( '' === $pref ) { // older sign-ups answered "Do you want an online only fundraiser?"
		return 'Yes' === get_user_meta( $user_id, 'user_registration_online_fundraiser_field', true );
	}
	return 0 === stripos( $pref, 'Virtual Fundraiser' ) || 0 === stripos( $pref, 'Online Fundraising Store Only' );
}

add_action( 'glow_fundraiser_auto_close', 'glow_online_only_auto_close' );
function glow_online_only_auto_close() {
	$tz    = new DateTimeZone( 'America/Chicago' );
	$today = new DateTime( 'today', $tz );
	$from  = new DateTime( GLOW_ONLINE_ONLY_CLOSE_FROM, $tz );

	$users = get_users( array( 'role' => 'fundraiser', 'fields' => 'ID' ) );
	foreach ( $users as $id ) {
		if ( '2' === (string) get_user_meta( $id, 'user_action_status', true )
			|| get_user_meta( $id, 'glow_online_only_auto_closed', true )
			|| ! glow_is_online_only_fundraiser( $id ) ) {
			continue;
		}
		$ed  = trim( (string) get_user_meta( $id, 'user_registration_end_date', true ) );
		$end = '' === $ed ? false : date_create( $ed, $tz ); // date_create('') would be today
		if ( ! $end || $end < $from ) {
			continue;
		}
		$end->setTime( 0, 0 )->modify( '+' . GLOW_ONLINE_ONLY_CLOSE_DAYS . ' days' );
		if ( $today >= $end ) {
			glow_online_only_close_out( (int) $id );
		}
	}
}

function glow_online_only_close_out( $id ) {
	// Marked first, so a failed email can never close the group twice.
	update_user_meta( $id, 'glow_online_only_auto_closed', current_time( 'mysql' ) );

	$now     = ( new DateTime( 'now', new DateTimeZone( 'America/Chicago' ) ) )->format( 'Y-m-d H:i:s a' );
	$post_id = wp_insert_post( array( 'post_title' => 'Close Out #' . $id, 'post_type' => 'close_out', 'post_status' => 'publish', 'post_author' => $id ), true );
	if ( is_wp_error( $post_id ) ) {
		return;
	}
	$rep = get_user_by( 'email', (string) get_user_meta( $id, 'user_registration_referral_email', true ) );
	if ( $rep ) {
		update_post_meta( $post_id, 'close out_by_rep_id', $rep->ID );
	}
	update_post_meta( $post_id, 'close out_fundraiser_id', $id );
	update_post_meta( $post_id, 'close out_fundraiser_date', $now );
	update_user_meta( $id, 'user_close_out_value', 1 );
	update_user_meta( $id, 'user_close_out_date_inactive', $now );
	update_user_meta( $id, 'user_action_status', 2 );

	glow_online_only_send_emails( $id );
}

function glow_online_only_send_emails( $id ) {
	$user = get_userdata( $id );
	if ( ! $user ) {
		return;
	}
	$org  = (string) get_user_meta( $id, 'user_registration_name_of_school_business', true );
	$name = trim( $user->first_name . ' ' . $user->last_name );
	$sd   = (string) get_user_meta( $id, 'user_registration_start_date', true );
	$ed   = (string) get_user_meta( $id, 'user_registration_end_date', true );
	$d    = function_exists( 'glow_rr_data' ) ? glow_rr_data( $id ) : array( 'online_orders' => 0, 'online_sales' => 0, 'online_profit' => 0 );
	$m    = function ( $v ) { return '$' . number_format( (float) $v, 2 ); };
	$rows = array(
		'Fundraiser ID' => '#' . $id,
		'Organization'  => $org,
		'Chairperson'   => $name . ' (' . $user->user_email . ')',
		'Dates'         => $sd . ' to ' . $ed,
		'Online orders' => (int) $d['online_orders'],
		'Online sales'  => $m( $d['online_sales'] ),
		'Group profit'  => $m( $d['online_profit'] ),
	);
	$headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . GLOW_FROM_EMAIL );

	wp_mail(
		'candace@glowscentedcandles.com',
		'Auto Closed Online Fundraiser #' . $id,
		glow_online_only_email_html( 'Online Fundraiser Auto Closed #' . $id, '<p>This online-only fundraiser ended on ' . esc_html( $ed ) . ' and was closed automatically ' . GLOW_ONLINE_ONLY_CLOSE_DAYS . ' days later.</p>', $rows ),
		$headers
	);

	unset( $rows['Chairperson'] );
	$report = home_url( '/fundraiser-dashboard/fundraiser-reports/' );
	wp_mail(
		$user->user_email,
		'Your Fundraiser Final Report',
		glow_online_only_email_html(
			'Your Fundraiser Final Report',
			'<p>Hi ' . esc_html( $user->first_name ) . ',</p><p>Your online fundraiser has closed. Thank you for fundraising with Glow! Here is your final report:</p>',
			$rows,
			'<p>You can see every order on your <a href="' . esc_url( $report ) . '">Sales &amp; Reports</a> page.</p>'
		),
		array_merge( $headers, function_exists( 'glow_fundraiser_rep_cc_headers' ) ? glow_fundraiser_rep_cc_headers( $id ) : array() )
	);
}

function glow_online_only_email_html( $title, $intro, $rows, $outro = '' ) {
	$cell  = 'padding:8px 12px;border-bottom:1px solid #e0dede;font:14px Arial,sans-serif;';
	$table = '';
	foreach ( $rows as $label => $value ) {
		$table .= '<tr><td style="' . $cell . 'color:#666;">' . esc_html( $label ) . '</td><td style="' . $cell . 'font-weight:bold;">' . esc_html( (string) $value ) . '</td></tr>';
	}
	return '<div style="background:#f2f2f2;padding:40px 0;"><table cellpadding="0" cellspacing="0" align="center" width="700" style="background:#fff;">'
		. '<tr><td style="padding:30px;background:#333;color:#fff;font:300 28px Arial,sans-serif;">' . esc_html( $title ) . '</td></tr>'
		. '<tr><td style="padding:30px;font:15px/1.5 Arial,sans-serif;color:#1b0f0e;">' . $intro
		. '<table cellpadding="0" cellspacing="0" width="100%" style="margin:16px 0;">' . $table . '</table>' . $outro . '</td></tr></table></div>';
}
