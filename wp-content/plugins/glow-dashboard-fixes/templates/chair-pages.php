<?php
/**
 * GLOW Dashboard Fixes – chairperson (fundraiser) pages.
 *
 *  A. Styles the three legacy pages linked from the fundraiser dashboard so they match it:
 *     /edit-fundraiser/ (User Registration edit form), /upload-image-and-description/
 *     (logo + fundraising message) and /fundraiser-reports/ (sales report).
 *  B. Public store pages showed "$0 raised": the legacy templates query orders with
 *     status "published", which is not a WooCommerce status, so nothing was ever counted.
 *  C. "Missing / damaged" → /my-account/view-my-order/ID pointed at an endpoint that no
 *     longer exists (blank page). Provides a claims / replacements form there.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ------------------------------------------------------------------ */
/* Helpers                                                              */
/* ------------------------------------------------------------------ */
function glow_cp_page() {
	if ( ! is_page() ) {
		return '';
	}
	$tpl = basename( (string) get_page_template_slug() );
	if ( 'edit_fundraiser-info.php' === $tpl ) {
		return 'info';
	}
	if ( 'edit_fundraiser-profile.php' === $tpl ) {
		return 'profile';
	}
	if ( 'fundraiser-reports.php' === $tpl ) {
		return 'reports';
	}
	return '';
}

function glow_cp_fid() {
	$fid = isset( $_GET['frid'] ) ? absint( $_GET['frid'] ) : 0;
	if ( ! $fid || ! current_user_can( 'manage_options' ) ) {
		$fid = get_current_user_id();
	}
	return $fid;
}

function glow_cp_dashboard_url( $fid ) {
	$url = home_url( '/fundraiser-dashboard/' );
	if ( current_user_can( 'manage_options' ) && $fid && $fid !== get_current_user_id() ) {
		$url = add_query_arg( 'frid', $fid, $url );
	}
	return $url;
}

/* ------------------------------------------------------------------ */
/* 0. /edit-fundraiser/ needs ?frid=… or it bounces to the home page.   */
/*    The dashboard links to it without one, so chairpersons could never */
/*    open it. Fill in their own id, and keep people out of other       */
/*    chairpersons' forms.                                              */
/* ------------------------------------------------------------------ */
add_action( 'template_redirect', function () {
	if ( 'info' !== glow_cp_page() ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( home_url( $_SERVER['REQUEST_URI'] ) ) );
		exit;
	}
	$me   = get_current_user_id();
	$frid = isset( $_GET['frid'] ) ? absint( $_GET['frid'] ) : 0;
	if ( ! $frid || ( $frid !== $me && ! current_user_can( 'manage_options' ) ) ) {
		wp_safe_redirect( add_query_arg( 'frid', $me, remove_query_arg( 'frid' ) ) );
		exit;
	}
	/* The template writes every field on save, so an empty logo field wiped the
	 * chairperson's logo. Keep the stored logo (and account email) when the field is blank. */
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['submit'] ) ) {
		if ( empty( $_POST['image_url_profile'] ) ) {
			$_POST['image_url_profile'] = (string) get_user_meta( $frid, 'user_registration_image_url_profile', true );
		}
		if ( empty( $_POST['user_email'] ) ) {
			$u = get_userdata( $frid );
			$_POST['user_email'] = $u ? $u->user_email : '';
		}
	}
}, 0 );

/* ------------------------------------------------------------------ */
/* A. Shared look for the legacy chairperson pages                      */
/* ------------------------------------------------------------------ */
add_action( 'wp_head', function () {
	$page = glow_cp_page();
	if ( ! $page ) {
		return;
	}
	?>
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
	<style id="glow-cp-css">
	.glow-cp{--pink:#ec0f63;--ink:#181735;--muted:#6f6c85;--board:#f2f3f9;--line:#e8e8f0;font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:var(--ink);background:var(--board);padding:28px 18px 48px;-webkit-font-smoothing:antialiased}
	.glow-cp *{box-sizing:border-box}
	.glow-cp-wrap{max-width:960px;margin:0 auto}
	.glow-cp-back{display:inline-flex;align-items:center;gap:6px;font-size:14px;font-weight:600;color:#4a3fd0 !important;text-decoration:none !important;margin-bottom:14px}
	.glow-cp h1.glow-cp-title{margin:0 0 4px;font-size:26px;font-weight:800;letter-spacing:.01em;color:var(--ink)}
	.glow-cp-sub{margin:0 0 20px;color:var(--muted);font-size:15px}
	.glow-cp-card{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 2px 6px rgba(22,20,50,.05);padding:26px 28px;margin-bottom:18px}
	.glow-cp-notice{padding:12px 16px;border-radius:12px;font-size:14.5px;margin-bottom:18px;background:#eef4ff;color:#2b3a8f;border:1px solid #cfdcff}
	.glow-cp .glow-cp-btn,.glow-cp button[type=submit],.glow-cp input[type=submit],.glow-cp .ur-submit-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 28px;border-radius:999px;background:var(--pink) !important;color:#fff !important;font-weight:700;font-size:14px;letter-spacing:.03em;text-transform:uppercase;border:0 !important;cursor:pointer;text-decoration:none !important;width:auto !important;line-height:1.2;font-family:inherit}
	.glow-cp button[type=submit]:hover,.glow-cp input[type=submit]:hover{filter:brightness(1.06)}
	.glow-cp .glow-cp-btn.is-ghost{background:#fff !important;color:var(--ink) !important;border:1.5px solid #d9d7e6 !important}
	/* hide the theme's page heading / breadcrumb – we print our own */
	.glow-cp .page-heading,.glow-cp .breadcrumbs,.glow-cp .intro-content,body.page-template-edit_fundraiser-profile .page-heading,body.page-template-edit_fundraiser-info .page-heading,body.page-template-templatesfundraiser-reports-php .page-heading{display:none !important}
	/* --- inputs --- */
	.glow-cp input[type=text],.glow-cp input[type=email],.glow-cp input[type=tel],.glow-cp input[type=number],.glow-cp input[type=date],.glow-cp input[type=url],.glow-cp input[type=password],.glow-cp select,.glow-cp textarea{width:100%;font:inherit;font-size:15px;padding:11px 14px;border:1px solid #d9d7e6 !important;border-radius:10px !important;background:#fff;color:var(--ink);box-shadow:none !important;height:auto !important;line-height:1.4}
	.glow-cp input:focus,.glow-cp select:focus,.glow-cp textarea:focus{outline:none;border-color:var(--pink) !important;box-shadow:0 0 0 3px rgba(236,15,99,.12) !important}
	.glow-cp textarea{min-height:140px;resize:vertical}
	.glow-cp label,.glow-cp .ur-label{display:block;font-size:12.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0;margin:0 0 6px}
	.glow-cp .ur-label abbr,.glow-cp label abbr{color:var(--pink);text-decoration:none;border:0}
	<?php if ( 'info' === $page ) : ?>
	/* --- User Registration edit form --- */
	.glow-cp .ur-frontend-form{border:0 !important;padding:0 !important;margin:0 !important;background:none !important}
	.glow-cp .ur-form-grid{display:grid !important;grid-template-columns:repeat(12,minmax(0,1fr));gap:18px 20px;padding:0 !important}
	.glow-cp .ur-field-item{grid-column:span 12;margin:0 !important;padding:0 !important;width:auto !important}
	.glow-cp .ur-field-item.w-50{grid-column:span 6}
	.glow-cp .ur-field-item.w-33{grid-column:span 4}
	.glow-cp .ur-field-item.w-25{grid-column:span 3}
	.glow-cp .ur-field-item.w-66{grid-column:span 8}
	.glow-cp .ur-field-item.w-75{grid-column:span 9}
	.glow-cp .ur-field-item.field-radio,.glow-cp .ur-field-item.field-checkbox{grid-column:span 12}
	.glow-cp .ur-field-item .form-row{margin:0 !important;padding:0 !important;display:block}
	.glow-cp .ur-field-item ul{list-style:none !important;margin:4px 0 0 !important;padding:0 !important;display:flex;flex-wrap:wrap;gap:10px}
	.glow-cp .ur-field-item ul li{margin:0 !important;list-style:none !important;display:inline-flex;align-items:center;gap:9px;padding:9px 14px !important;border:1px solid #d9d7e6;border-radius:999px;background:#fff;cursor:pointer}
	.glow-cp .ur-field-item ul li:has(input:checked){border-color:var(--pink);background:#fff0f4}
	.glow-cp .ur-field-item ul li label{display:inline;text-transform:none;letter-spacing:0;font-size:14px;font-weight:600;color:var(--ink);margin:0;cursor:pointer}
	.glow-cp .ur-field-item ul li:has(input:checked) label{color:#9b1239}
	.glow-cp .ur-field-item input[type=radio],.glow-cp .ur-field-item input[type=checkbox]{margin:0 !important;width:16px;height:16px;flex:0 0 16px;accent-color:var(--pink);position:static;opacity:1}
	.glow-cp .ur-field-item.field-checkbox > .form-row > .ur-label{display:none}
	.glow-cp .ur-field-item.field-checkbox ul li{border-radius:16px;align-items:flex-start;padding:14px 16px !important;background:#f7f7fb;border-color:#e8e8f0}
	.glow-cp .ur-field-item.field-checkbox ul li input{margin-top:3px !important}
	.glow-cp .ur-field-item.field-checkbox ul li label{font-weight:500;line-height:1.5}
	.glow-cp .ur-field-item .description,.glow-cp .ur-field-item .user-registration-help-tip{font-size:13px;color:var(--muted);text-transform:none;letter-spacing:0;font-weight:400}
	.glow-cp .ur-section-title,.glow-cp .ur-field-item h2,.glow-cp .ur-field-item h3{grid-column:span 12}
	.glow-cp .ur-button-container{grid-column:span 12;margin-top:6px}
	.glow-cp .user-registration-error,.glow-cp .ur-error{font-size:13px;color:#c21646;margin-top:4px;text-transform:none;letter-spacing:0;font-weight:500}
	.glow-cp .ur-submit-button{margin-top:10px}
	.glow-cp .user-registration-message,.glow-cp .user-registration-error.ur-notice{padding:12px 16px;border-radius:12px;margin-bottom:18px;background:#eaf8f1;color:#0d6b50;border:1px solid #c6ecd9;font-size:14.5px;list-style:none}
	.glow-cp .ur-frontend-form .ur-submit-button .ur-front-spinner{margin-left:8px}
	<?php elseif ( 'profile' === $page ) : ?>
	/* --- logo / message page --- */
	.glow-cp .wrap-q{padding:0 !important;margin:0 !important}
	.glow-cp .wrap-q .container{padding:0 !important;max-width:none !important;width:auto !important}
	.glow-cp form.p-form{width:100% !important;max-width:560px !important;margin:0 auto !important;border:0 !important;padding:0 !important;background:none !important;box-shadow:none !important;float:none !important}
	.glow-cp .p-form .browse-button{opacity:1 !important;width:auto !important;height:auto !important;top:auto !important;left:auto !important;right:auto !important;bottom:auto !important;transform:none !important;margin:0 !important}
	.glow-cp .p-form .form-group{text-align:center}
	.glow-cp .p-form .preview{display:flex !important;flex-direction:column;align-items:center;gap:14px;margin:0 0 18px !important;height:auto !important;min-height:0 !important;width:auto !important;max-width:none !important;border:0 !important;padding:0 !important;background:none !important;box-shadow:none !important}
	.glow-cp .p-form .preview-img{width:220px !important;height:220px !important;max-width:100%;border-radius:24px !important;object-fit:cover;border:4px solid #ffd3e0 !important;background:#ffe1e8;display:block;margin:0 !important;position:static !important}
	.glow-cp .p-form .browse-button{position:relative;display:inline-flex;align-items:center;gap:8px;padding:11px 20px;border-radius:999px;background:#fff;border:1.5px solid #d9d7e6;font-weight:700;font-size:13px;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;overflow:hidden;color:var(--ink)}
	.glow-cp .p-form .browse-button::after{content:'Choose a photo / logo'}
	.glow-cp .p-form .browse-button .fa{color:var(--pink)}
	.glow-cp .p-form .browse-input{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
	.glow-cp .p-form small{display:block;font-size:13.5px;color:var(--muted);margin:0 0 18px;line-height:1.5}
	.glow-cp .p-form .form-group{margin:0 0 16px}
	.glow-cp .p-form .Error{display:block;color:#c21646;font-size:13px}
	.glow-cp .p-form #preview p{margin:10px 0 0;color:#0d6b50;font-weight:600}
	.glow-cp .p-form #preview.hide{display:none}
	.glow-cp .p-form #preview.show{display:block;margin-top:12px;padding:12px 16px;border-radius:12px;background:#eaf8f1;color:#0d6b50;border:1px solid #c6ecd9;text-align:center}
	.glow-cp .p-form #preview.show p{margin:0;color:#0d6b50}
	.glow-cp .p-form #preview.show a{color:#0d6b50;font-weight:700;text-decoration:underline}
	.glow-cp-tabs{display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap}
	.glow-cp-tabs a{padding:9px 18px;border-radius:999px;border:1.5px solid #d9d7e6;font-size:13.5px;font-weight:700;color:var(--ink) !important;text-decoration:none !important;background:#fff}
	.glow-cp-tabs a.is-on{background:var(--ink);border-color:var(--ink);color:#fff !important}
	<?php else : ?>
	/* --- reports --- */
	.glow-cp .row,.glow-cp .content{margin:0 !important;padding:0 !important;width:auto !important;max-width:none !important;display:block}
	.glow-cp .fundraiser-dashboard-section.report{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 2px 6px rgba(22,20,50,.05);padding:24px 26px;margin:0 0 18px}
	.glow-cp .fundraiser-dashboard-section.report h3{margin:0 0 14px;font-size:16.5px;font-weight:800;letter-spacing:.02em;text-transform:uppercase;color:var(--ink)}
	.glow-cp .fundraiser-dashboard-section.report h5{margin:0 0 8px;font-size:15px;font-weight:500;color:var(--muted)}
	.glow-cp .fundraiser-dashboard-section.report h5 strong{color:var(--ink);font-weight:800;font-size:17px}
	.glow-cp .total-sale h5{display:inline-block;margin:0 28px 10px 0;padding:14px 18px;border-radius:14px;background:#fff0f4}
	.glow-cp .total-sale h5:nth-of-type(2){background:#ecf9f3}
	.glow-cp .total-sale h5:nth-of-type(3){background:#eef4ff}
	.glow-cp .admin-report{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 16px}
	.glow-cp .details-btn{display:inline-flex;align-items:center;padding:7px 14px;border-radius:999px;background:var(--ink);color:#fff;font-size:12.5px;font-weight:700;letter-spacing:.03em;cursor:pointer;border:0;line-height:1.2}
	.glow-cp .admin-report .details-btn{background:#fff;color:var(--ink);border:1.5px solid #d9d7e6}
	.glow-cp .fundraiser-order-table{overflow-x:auto;margin-top:10px}
	.glow-cp .fundraiser-order-row{display:flex;flex-wrap:wrap;align-items:center;min-width:680px;border-bottom:1px solid #f0eff4;font-size:14.5px}
	.glow-cp .fundraiser-order-row:not(.fr-header):hover{background:#faf9fc}
	.glow-cp .fundraiser-order-row.fr-header{border-bottom:1px solid var(--line)}
	.glow-cp .fundraiser-order-row.fr-header .fr-order-col{font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0;white-space:nowrap}
	.glow-cp .fr-order-col{padding:12px 10px;flex:1 1 0}
	.glow-cp .fr-order-id{flex:0 0 80px;font-weight:700}
	.glow-cp .fr-order-date{flex:0 0 110px;white-space:nowrap}
	.glow-cp .fr-order-customer{flex:1.5 1 0}
	.glow-cp .fr-order-total,.glow-cp .fr-order-rebate{flex:0 0 120px;font-weight:600;white-space:nowrap}
	.glow-cp .fr-order-action{flex:0 0 100px;text-align:right}
	.glow-cp .fundraiser-order-details-table{flex:1 1 100%;width:100%;background:#f7f7fb;border-radius:12px;margin:0 0 12px;padding:6px 10px}
	.glow-cp .fundraiser-order-details-table:not(.show){display:none}
	.glow-cp .fundraiser-order-details-row.fr-footer,.glow-cp .fundraiser-order-details-row:has(.product-total){font-weight:600}
	.glow-cp .fundraiser-order-details-row{display:flex;font-size:13.5px;border-bottom:1px solid #ebeaf2}
	.glow-cp .fundraiser-order-details-row:last-child{border-bottom:0}
	.glow-cp .fundraiser-order-details-row.fr-header .fundraiser-order-details-col{font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0}
	.glow-cp .fundraiser-order-details-col{padding:8px 6px;flex:1 1 0}
	.glow-cp .fundraiser-order-details-col.product-name{flex:3 1 0}
	.glow-cp-print{float:right}
	@media print{.glow-cp-back,.glow-cp-print,.admin-report,.fr-order-action,header,footer,#wpadminbar{display:none !important}.glow-cp{background:#fff;padding:0}.glow-cp .fundraiser-order-details-table{display:block !important}}
	<?php endif; ?>
	@media(max-width:720px){.glow-cp{padding:18px 12px 36px}.glow-cp-card{padding:20px 18px}.glow-cp .ur-field-item.w-50,.glow-cp .ur-field-item.w-33,.glow-cp .ur-field-item.w-25,.glow-cp .ur-field-item.w-66,.glow-cp .ur-field-item.w-75{grid-column:span 12}.glow-cp .total-sale h5{display:block;margin-right:0}}
	</style>
	<?php
} );

add_action( 'wp_footer', function () {
	$page = glow_cp_page();
	if ( ! $page ) {
		return;
	}
	$fid  = glow_cp_fid();
	$back = glow_cp_dashboard_url( $fid );
	$type = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : 'image';
	$titles = array(
		'info'    => array( 'Edit Fundraiser Info', 'Update your group, chairperson and shipping details. Changes show on your dashboard and store right away.' ),
		'profile' => array( 'image' === $type ? 'Add Your Logo or Photo' : 'Your Fundraising Message', 'image' === $type ? 'This picture appears at the top of your fundraiser store and on your sellers&rsquo; pages. Square images (475 &times; 475 px) look best.' : 'Tell supporters what you are raising money for. It shows on your fundraiser store and share messages.' ),
		'reports' => array( 'Sales &amp; Reports', 'Every online and brochure order credited to your fundraiser, with the rebate earned on each.' ),
	);
	$tabs = '';
	if ( 'profile' === $page ) {
		$base = remove_query_arg( 'type' );
		$tabs = '<div class="glow-cp-tabs">'
			. '<a class="' . ( 'image' === $type ? 'is-on' : '' ) . '" href="' . esc_url( add_query_arg( 'type', 'image', $base ) ) . '">Logo / Photo</a>'
			. '<a class="' . ( 'description' === $type ? 'is-on' : '' ) . '" href="' . esc_url( add_query_arg( 'type', 'description', $base ) ) . '">Fundraising Message</a>'
			. '</div>';
	}
	$admin = '';
	if ( current_user_can( 'manage_options' ) && $fid && $fid !== get_current_user_id() ) {
		$u     = get_userdata( $fid );
		$admin = '<div class="glow-cp-notice">Admin view &mdash; fundraiser <b>' . esc_html( $u ? $u->display_name : '' ) . '</b> (#' . (int) $fid . ').</div>';
	}
	$print = 'reports' === $page ? '<a href="#" class="glow-cp-btn is-ghost glow-cp-print" onclick="window.print();return false;">Print report</a>' : '';
	$head  = '<a class="glow-cp-back" href="' . esc_url( $back ) . '">&larr; Back to my dashboard</a>' . $print
		. '<h1 class="glow-cp-title">' . $titles[ $page ][0] . '</h1><p class="glow-cp-sub">' . $titles[ $page ][1] . '</p>' . $tabs . $admin;
	?>
	<script id="glow-cp-js">
	(function(){
		var sel = <?php echo wp_json_encode( 'reports' === $page ? '.page-content' : ( 'profile' === $page ? '.wrap-q' : '.page-content' ) ); ?>;
		var target = document.querySelector(sel);
		if (!target) return;
		var card = <?php echo 'reports' === $page ? 'false' : 'true'; ?>;
		var shell = document.createElement('div'); shell.className = 'glow-cp';
		var wrap = document.createElement('div'); wrap.className = 'glow-cp-wrap';
		shell.appendChild(wrap);
		var head = document.createElement('div'); head.innerHTML = <?php echo wp_json_encode( $head ); ?>;
		while (head.firstChild) wrap.appendChild(head.firstChild);
		target.parentNode.insertBefore(shell, target);
		if (card) { var c = document.createElement('div'); c.className = 'glow-cp-card'; c.appendChild(target); wrap.appendChild(c); }
		else { wrap.appendChild(target); }
		<?php if ( 'profile' === $page ) : ?>
		var ph = document.querySelector('.glow-cp .page-heading'); if (ph) ph.style.display = 'none';
		var img = document.getElementById('img-upload');
		if (img && !img.getAttribute('src')) { img.style.display = 'none'; }
		<?php endif; ?>
		<?php if ( 'info' === $page ) : ?>
		document.querySelectorAll('.glow-cp .ur-submit-button').forEach(function(b){ if (!b.textContent.trim()) b.textContent = 'Save changes'; });
		var imgField = document.querySelector('.glow-cp [name=image_url_profile]');
		if (imgField) { var box = imgField.closest('.ur-field-item') || imgField; box.style.display = 'none'; }
		var em = document.querySelector('.glow-cp [name=user_email]');
		if (em && !em.value) { em.value = <?php $cu = get_userdata( $fid ); echo wp_json_encode( $cu ? $cu->user_email : '' ); ?>; }
		var saved = document.getElementById('flash') || document.getElementById('success_message');
		if (saved && saved.textContent.trim()) { saved.className = 'glow-cp-notice'; saved.style.cssText = 'background:#eaf8f1;color:#0d6b50;border-color:#c6ecd9;padding:12px 16px;font-size:14.5px'; var wrapEl = document.querySelector('.glow-cp-wrap'); var cardEl = document.querySelector('.glow-cp-card'); if (wrapEl && cardEl) wrapEl.insertBefore(saved, cardEl); }
		<?php endif; ?>
	})();
	</script>
	<?php
}, 5 );

/* ------------------------------------------------------------------ */
/* A2. Store welcome popup: a fundraising message longer than one line */
/*     ran over the "Support Now" progress block. Nudge the blocks     */
/*     below it down (popup is 440px tall, OK button had 40px of       */
/*     slack); the script grows the popup for longer messages so the   */
/*     whole message shows.                                             */
/* ------------------------------------------------------------------ */
add_action( 'wp_head', function () {
	if ( ! get_query_var( 'profile' ) && ! get_query_var( 'user' ) && ! get_query_var( 'seller' ) ) {
		return;
	}
	echo '<style id="glow-cp-popup">@media(min-width:768px){'
		. '#brave_popup_12975 #brave_element--N3sYSN7DAn8xy7o0Mnh{top:158px !important}'
		. '#brave_popup_12975 #brave_element--N3sYSN7DAn8xy7o0Mnh .brave_element__text_inner{font-size:14px !important;line-height:1.3 !important}'
		. '#brave_popup_12975 #brave_element--WWW{top:204px !important}'
		. '#brave_popup_12975 .exit-intent-popup-button{top:383px !important}'
		. '}</style>';
} );

add_action( 'wp_footer', function () {
	if ( ! get_query_var( 'profile' ) && ! get_query_var( 'user' ) && ! get_query_var( 'seller' ) ) {
		return;
	}
	?>
	<script id="glow-cp-popup-fit">
	(function () {
		var pop = document.getElementById('brave_popup_12975');
		if (!pop) return;
		var inner = pop.querySelector('.brave_popup__step__inner'), wrap = pop.querySelector('.brave_popupSections__wrap');
		var title = document.getElementById('brave_element--N3sYSN7DAn8xy7o0Mng'), desc = document.getElementById('brave_element--N3sYSN7DAn8xy7o0Mnh'), support = document.getElementById('brave_element--WWW'), ok = pop.querySelector('.exit-intent-popup-button');
		if (!inner || !wrap || !title || !desc || !support || !ok) return;
		var chain = [title, desc, support, ok];
		// Top to bottom: wherever a block (a two-line name, a long message) runs into the next one, push everything below it
		// down by that much, and grow the popup by the same amount.
		function fit() {
			chain.forEach(function (el) { el.style.removeProperty('top'); });
			['height', 'max-height', 'overflow-y', 'margin-top'].forEach(function (p) { inner.style.removeProperty(p); });
			wrap.style.removeProperty('height');
			if (!desc.offsetHeight) return;
			var extra = 0;
			for (var i = 1; i < chain.length; i++) {
				var prev = chain[i - 1], el = chain[i], base = el.offsetTop;
				var overlap = prev.offsetTop + prev.offsetHeight + 6 - (base + extra);
				if (overlap > 0) extra += overlap;
				if (extra) el.style.setProperty('top', (base + extra) + 'px', 'important');
			}
			if (extra <= 0) return;
			var h = inner.offsetHeight + extra, max = window.innerHeight - 40;
			wrap.style.height = h + 'px';
			inner.style.height = 'auto';
			inner.style.maxHeight = max + 'px';
			inner.style.overflowY = 'auto';
			inner.style.marginTop = (-Math.min(h, max) / 2) + 'px';
		}
		fit();
		window.addEventListener('load', fit);
		window.addEventListener('resize', fit);
		if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
	})();
	</script>
	<?php
}, 100 );

/* ------------------------------------------------------------------ */
/* B. Legacy templates query orders with status "published" (invalid)  */
/* ------------------------------------------------------------------ */
add_filter( 'woocommerce_order_query_args', function ( $args ) {
	if ( empty( $args['status'] ) ) {
		return $args;
	}
	$st = (array) $args['status'];
	if ( in_array( 'published', $st, true ) || in_array( 'wc-published', $st, true ) ) {
		$all = array_map( function ( $s ) { return 'wc-' === substr( $s, 0, 3 ) ? substr( $s, 3 ) : $s; }, array_keys( wc_get_order_statuses() ) );
		$args['status'] = $all; // the templates filter completed/processing themselves
	}
	return $args;
} );

/* ------------------------------------------------------------------ */
/* C. Claims / replacements form at /my-account/view-my-order/ID        */
/* ------------------------------------------------------------------ */

/** Full name of a user ID, falling back to the display name. */
function glow_cp_user_name( $uid ) {
	$u = $uid ? get_userdata( (int) $uid ) : false;
	if ( ! $u ) {
		return '';
	}
	$name = trim( $u->first_name . ' ' . $u->last_name );
	return '' !== $name ? $name : $u->display_name;
}

/**
 * Seller of an order line: brochure orders store it per item (_wdm_seller_*),
 * online orders store it on the order (wc_seller_field = user ID or "custom").
 */
function glow_cp_claim_seller( $order, $item ) {
	$name = trim( wp_strip_all_tags( (string) $item->get_meta( '_wdm_seller_display' ) ) );
	if ( '' === $name ) {
		$raw  = trim( (string) $item->get_meta( '_wdm_seller_name' ) );
		$name = is_numeric( $raw ) ? glow_cp_user_name( $raw ) : $raw;
	}
	if ( '' === $name ) {
		$sid  = $order->get_meta( 'wc_seller_field' );
		$name = 'custom' === $sid ? trim( (string) $order->get_meta( 'wc_seller_field_custom' ) ) : ( is_numeric( $sid ) ? glow_cp_user_name( $sid ) : '' );
	}
	/* glow_cp Dec 2026 (client request): a placeholder typed in place of a student ("Catalog", "Brochure", "No seller"...)
	   counts as no seller, so the director must pick the real student on the claim form. */
	return ( '' !== $name && ! glow_cp_is_placeholder_seller( $name ) ) ? $name : 'No seller selected';
}

/** glow_cp Dec 2026: true for names that are not a real student (placeholders typed on brochure orders). */
function glow_cp_is_placeholder_seller( $name ) {
	$n = strtolower( trim( preg_replace( '/\(not registered\)/i', '', (string) $name ) ) );
	$n = trim( preg_replace( '/[^a-z]+/', ' ', $n ) );
	return in_array( $n, array( '', 'catalog', 'catalogue', 'catlog', 'brochure', 'brochure order', 'catalog order', 'no seller', 'noseller', 'no seller selected', 'none', 'n a', 'na', 'unknown', 'custom', 'seller', 'glow' ), true );
}

/**
 * The lines a claim can be made against, as "orderID-itemID" => order, item, seller.
 * A merged Ship to Group order (close out) has no sellers on its lines, so list the
 * students' own orders from ship_orders_ids instead: each carries its seller. Sorted by
 * seller, like the old site's claim page.
 */
function glow_cp_claim_lines( $order ) {
	$ids     = array_filter( array_map( 'absint', explode( ',', (string) $order->get_meta( 'ship_orders_ids' ) ) ) );
	$sources = $ids ? array_filter( array_map( 'wc_get_order', $ids ) ) : array( $order );
	$lines   = array();
	foreach ( $sources as $src ) {
		foreach ( $src->get_items() as $item_id => $item ) {
			$seller = glow_cp_claim_seller( $src, $item );
			$lines[ $src->get_id() . '-' . $item_id ] = array(
				'order'  => $src,
				'item'   => $item,
				'seller' => 'No seller selected' === $seller ? '' : $seller,
			);
		}
	}
	uasort( $lines, function ( $a, $b ) {
		if ( ( '' === $a['seller'] ) !== ( '' === $b['seller'] ) ) {
			return '' === $a['seller'] ? 1 : -1;
		}
		return strcasecmp( $a['seller'], $b['seller'] ) ?: $a['order']->get_id() - $b['order']->get_id();
	} );
	return $lines;
}

/** Names of the fundraiser's registered sellers, for lines that carry no seller. */
function glow_cp_seller_options( $fid ) {
	if ( function_exists( 'glow_spr_sellers' ) ) {
		$names = array_values( glow_spr_sellers( $fid ) );
	} else {
		$names = array();
		foreach ( get_users( array( 'meta_key' => 'user_registration_seller_fundraiser', 'meta_value' => $fid, 'fields' => 'ID', 'number' => -1 ) ) as $sid ) {
			$names[] = glow_cp_user_name( $sid );
		}
	}
	$names = array_unique( array_filter( array_map( 'trim', $names ) ) );
	$names = array_filter( $names, function ( $n ) { return ! glow_cp_is_placeholder_seller( $n ); } ); // glow_cp Dec 2026: no placeholder names in the dropdown
	natcasesort( $names );
	return array_values( $names );
}

/**
 * Create a $0 "Replacement Order" for the claimed items so it imports into ShipStation
 * (the old site did this with a single "Claim Product" line). It holds the claimed items
 * at no charge and ships to the original order's address. Stock is not reduced, and it
 * carries no fundraiser_field, so it never counts toward a group's sales or profit.
 * Returns the new order ID, or 0.
 */
function glow_cp_create_replacement_order( $original, $claimed, $notes ) {
	// A double click or a refresh re-posts the same claim: reuse the order made for it.
	$sig  = array( $original->get_id() );
	foreach ( $claimed as $c ) {
		$sig[] = $c['item']->get_id() . 'x' . $c['qty'];
	}
	$lock = 'glow_replacement_' . md5( implode( '|', $sig ) );
	$done = (int) get_transient( $lock );
	if ( $done && wc_get_order( $done ) ) {
		return $done;
	}

	try {
		$repl = wc_create_order( array( 'customer_id' => $original->get_customer_id(), 'created_via' => 'glow_claim' ) );
		if ( is_wp_error( $repl ) ) {
			return 0;
		}
		$repl->set_address( $original->get_address( 'billing' ), 'billing' );
		$repl->set_address( $original->get_shipping_address_1() ? $original->get_address( 'shipping' ) : $original->get_address( 'billing' ), 'shipping' );

		foreach ( $claimed as $c ) {
			$src  = $c['item'];
			$line = new WC_Order_Item_Product();
			$line->set_props( array(
				'name'         => $src->get_name(),
				'product_id'   => $src->get_product_id(),
				'variation_id' => $src->get_variation_id(),
				'quantity'     => $c['qty'],
				'tax_class'    => $src->get_tax_class(),
				'subtotal'     => 0,
				'total'        => 0,
			) );
			foreach ( $src->get_meta_data() as $meta ) {
				if ( ! in_array( $meta->key, array( '_reduced_stock', '_restock_refunded_items' ), true ) ) {
					$line->add_meta_data( $meta->key, $meta->value );
				}
			}
			$line->add_meta_data( 'Replacement reason', $c['issue'] );
			$line->add_meta_data( 'Seller', $c['seller'] );
			if ( (int) $c['from'] !== $original->get_id() ) {
				$line->add_meta_data( 'Student order', '#' . (int) $c['from'] );
			}
			$repl->add_item( $line );
		}

		$ship = new WC_Order_Item_Shipping();
		$ship->set_props( array( 'method_title' => 'Replacement Order', 'method_id' => 'glow_replacement', 'total' => 0 ) );
		$repl->add_item( $ship );

		$repl->set_payment_method_title( 'No charge (replacement)' );
		$repl->set_customer_note( trim( 'Replacement Order for order #' . $original->get_id() . ' (missing / damaged items, no charge). ' . $notes ) );
		$repl->update_meta_data( 'wc_order_type', 'Replacement' );
		$repl->update_meta_data( '_glow_replacement_for', $original->get_id() );
		$repl->update_meta_data( '_glow_replacement_fundraiser', (int) $original->get_meta( 'fundraiser_field' ) );
		$repl->calculate_totals( false );
		$repl->save();

		// Replacements are not sales: keep stock where it is when the order goes to Processing.
		$repl->get_data_store()->set_stock_reduced( $repl->get_id(), true );
	} catch ( Throwable $e ) {
		$original->add_order_note( 'Could not create the replacement order: ' . $e->getMessage() );
		return 0;
	}

	// The status is saved before the New order email runs, so a failing email (e.g. another
	// plugin choking on an item whose product was deleted) leaves a complete order behind.
	$level = ob_get_level();
	try {
		$repl->set_status( 'processing', 'Replacement Order for order #' . $original->get_id() . ', created from a missing / damaged report. No charge.' );
		$repl->save();
	} catch ( Throwable $e ) {
		while ( ob_get_level() > $level ) {
			ob_end_clean(); // drop the half-rendered email template
		}
		$repl = wc_get_order( $repl->get_id() );
		if ( ! $repl->has_status( 'processing' ) ) {
			$repl->update_status( 'processing' );
		}
		$repl->add_order_note( 'The New order email could not be sent: ' . $e->getMessage() . '. The order itself is complete.' );
	}

	$ids   = (array) $original->get_meta( '_glow_replacement_orders' );
	$ids[] = $repl->get_id();
	$original->update_meta_data( '_glow_replacement_orders', array_values( array_filter( $ids ) ) );
	$original->save_meta_data();
	$original->add_order_note( 'Replacement order #' . $repl->get_id() . ' created at no charge for the reported items.' );
	set_transient( $lock, $repl->get_id(), 10 * MINUTE_IN_SECONDS );
	return $repl->get_id();
}

function glow_cp_is_replacement( $order ) {
	return $order instanceof WC_Order && 'Replacement' === $order->get_meta( 'wc_order_type' );
}

// The customer reported the problem; a "we received your order" email for the $0 order would only confuse them.
add_filter( 'woocommerce_email_enabled_customer_processing_order', function ( $enabled, $order ) {
	return glow_cp_is_replacement( $order ) ? false : $enabled;
}, 20, 2 );

add_filter( 'woocommerce_email_subject_new_order', function ( $subject, $order ) {
	return glow_cp_is_replacement( $order ) ? sprintf( 'Glow Scented Candles - Replacement Order (# %d) for order #%d', $order->get_id(), (int) $order->get_meta( '_glow_replacement_for' ) ) : $subject;
}, 20, 2 );

// Copy the group's rep on the New order email. A replacement has no fundraiser_field and is never
// paid, so custom_new_order_email (which emails the rep for normal orders) never runs for it.
add_filter( 'woocommerce_email_headers', function ( $headers, $email_id, $order ) {
	if ( 'new_order' !== $email_id || ! glow_cp_is_replacement( $order ) || ! function_exists( 'glow_fundraiser_rep_cc_headers' ) ) {
		return $headers;
	}
	foreach ( glow_fundraiser_rep_cc_headers( (int) $order->get_meta( '_glow_replacement_fundraiser' ) ) as $line ) {
		$headers .= $line . "\r\n";
	}
	return $headers;
}, 20, 3 );

add_action( 'template_redirect', function () {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	if ( ! preg_match( '#/my-account/view-my-order/(\d+)/?#', $uri, $m ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( home_url( $uri ) ) );
		exit;
	}
	$order = wc_get_order( (int) $m[1] );
	if ( ! $order ) {
		wp_die( 'Order not found.', 'Order not found', array( 'response' => 404 ) );
	}
	$uid   = get_current_user_id();
	$fid   = (int) $order->get_meta( 'fundraiser_field' );
	// The claim page is for the fundraiser's chairperson (as on the old site) and admins.
	$allow = current_user_can( 'manage_options' ) || ( $fid && $fid === $uid );
	if ( ! $allow ) {
		wp_die( 'You do not have permission to view this order.', 'No permission', array( 'response' => 403 ) );
	}

	$saved       = false;
	$error       = '';
	$claim_lines = glow_cp_claim_lines( $order );
	$seller_opts = glow_cp_seller_options( $fid );
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['glow_claim_nonce'] ) ) {
		if ( ! wp_verify_nonce( $_POST['glow_claim_nonce'], 'glow_claim_' . $order->get_id() ) ) {
			$error = 'Your session expired. Please try again.';
		} else {
			$issues = array( 'missing' => 'Missing', 'broken' => 'Broken / damaged', 'wrong item' => 'Wrong item' );
			$lines   = array();
			$rows    = array();
			$claimed = array();
			$items   = isset( $_POST['claim_qty'] ) ? (array) $_POST['claim_qty'] : array();
			$picked  = isset( $_POST['claim_seller'] ) ? (array) $_POST['claim_seller'] : array();
			$no_seller = array();
			foreach ( $claim_lines as $line_key => $line ) {
				$item = $line['item'];
				$q    = isset( $items[ $line_key ] ) ? absint( $items[ $line_key ] ) : 0;
				if ( $q > 0 ) {
					$key     = isset( $_POST['claim_issue'][ $line_key ] ) ? sanitize_text_field( wp_unslash( $_POST['claim_issue'][ $line_key ] ) ) : 'missing';
					$issue   = isset( $issues[ $key ] ) ? $issues[ $key ] : 'Missing';
					$type    = function_exists( 'glow_product_type_label' ) ? glow_product_type_label( $item ) : '';
					$product = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />' ), ' ', $item->get_name() ) ) ) ) . ( '' !== $type ? ' (' . $type . ')' : '' );
					// Every replaced item must belong to a seller (student), so it is clear it was ordered.
					$seller = $line['seller'];
					if ( '' === $seller ) {
						$pick   = isset( $picked[ $line_key ] ) ? sanitize_text_field( wp_unslash( $picked[ $line_key ] ) ) : '';
						$seller = in_array( $pick, $seller_opts, true ) ? $pick : '';
					}
					if ( '' === $seller ) {
						$no_seller[] = $product;
						continue;
					}
					$from    = $line['order']->get_id() !== $order->get_id() ? ' (order #' . $line['order']->get_id() . ')' : '';
					$q       = min( $q, $item->get_quantity() );
					$lines[] = sprintf( '%d x %s - %s - Seller: %s%s', $q, $product, $issue, $seller, $from );
					$rows[]  = array( $item->get_product_id(), $product, $q, $seller . $from, $issue );
					$claimed[] = array( 'item' => $item, 'qty' => $q, 'issue' => $issue, 'seller' => $seller, 'from' => $line['order']->get_id() );
				}
			}
			$notes = isset( $_POST['claim_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['claim_notes'] ) ) : '';
			if ( $no_seller ) {
				$error = 'Please choose the seller each item was ordered for: ' . implode( ', ', array_unique( $no_seller ) ) . '.';
			} elseif ( ! $lines ) { // glow_cp Dec 2026 (client request): a product must be selected, a note alone is not enough
				$error = 'Please select at least one product and enter the quantity that was missing or damaged.';
			} else {
				$me      = wp_get_current_user();
				$by      = ( glow_cp_user_name( $uid ) ?: $me->display_name ) . ' (' . $me->user_email . ', #' . $uid . ')';
				$fr_name = $fid ? glow_cp_user_name( $fid ) : '';
				$text    = "Missing / damaged report\n" . implode( "\n", $lines ) . ( $notes ? "\nNotes: " . $notes : '' )
					. "\nSubmitted by: " . $by;
				$order->update_meta_data( 'claim_requested', 1 );
				$order->update_meta_data( 'claim_details', $text );
				$order->update_meta_data( 'claim_date', current_time( 'mysql' ) );
				$order->save();
				$order->add_order_note( $text, false, true );
				$replacement_id = $claimed ? glow_cp_create_replacement_order( $order, $claimed, $notes ) : 0;

				// HTML email laid out like the old site's "Order Reconciliation" claim email.
				$ship_name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
				$address   = $order->get_shipping_address_1() ? $order->get_formatted_shipping_address() : $order->get_formatted_billing_address();
				$details   = array(
					'Order ID'         => $order->get_id(),
					'Fundraiser'       => $fid ? trim( $fr_name . ' (#' . $fid . ')' ) : '',
					'Order Date'       => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : '',
					'Shipping Date'    => $order->get_date_completed() ? $order->get_date_completed()->date_i18n( 'Y-m-d' ) : '',
					'Shipping Method'  => $order->get_shipping_method(),
					'Shipping Name'    => '' !== $ship_name ? $ship_name : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					'Shipping Address' => wp_strip_all_tags( preg_replace( '#<br\s*/?>#i', ', ', $address ) ),
					'Customer Phone'   => $order->get_billing_phone(),
					'Payment Method'   => $order->get_payment_method_title(),
					'Transaction ID'   => $order->get_transaction_id(),
					'Total Payment'    => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total() ) ) ),
					'Submitted By'     => $by,
				);
				$td   = 'style="padding:6px 10px;border:1px solid #999;text-align:left"';
				$html = '<h3><u>ORDER DETAILS</u></h3><table style="border-collapse:collapse;width:80%">';
				foreach ( $details as $k => $v ) {
					$html .= '<tr><th ' . $td . '>' . esc_html( $k ) . '</th><td ' . $td . '>' . esc_html( (string) $v ) . '</td></tr>';
				}
				$html .= '</table><hr style="width:80%;margin-left:0"><h3><u>PRODUCT CLAIM DETAILS</u></h3>';
				if ( $rows ) {
					$html .= '<table style="border-collapse:collapse;width:80%"><tr><th ' . $td . '>Product ID</th><th ' . $td . '>Product name</th><th ' . $td . '>Quantity</th><th ' . $td . '>Seller name</th><th ' . $td . '>Problem</th></tr>';
					foreach ( $rows as $r ) {
						$html .= '<tr>';
						foreach ( $r as $cell ) {
							$html .= '<td ' . $td . '>' . esc_html( (string) $cell ) . '</td>';
						}
						$html .= '</tr>';
					}
					$html .= '</table>';
				} else {
					$html .= '<p>No individual items selected &ndash; see notes.</p>';
				}
				if ( $notes ) {
					$html .= '<h3><u>NOTES</u></h3><p>' . nl2br( esc_html( $notes ) ) . '</p>';
				}
				if ( $replacement_id ) {
					$html .= '<h3><u>REPLACEMENT ORDER</u></h3><p><a href="' . esc_url( admin_url( 'post.php?post=' . $replacement_id . '&action=edit' ) ) . '">Replacement order #' . (int) $replacement_id . '</a> was created at no charge for the items above and will import into ShipStation.</p>';
				} elseif ( $claimed ) {
					$html .= '<h3><u>REPLACEMENT ORDER</u></h3><p><b>The replacement order could not be created. Please create it by hand.</b></p>';
				} else {
					$html .= '<h3><u>REPLACEMENT ORDER</u></h3><p>None created: no items were selected.</p>';
				}
				$html .= '<p><a href="' . esc_url( admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ) ) . '">Open order #' . (int) $order->get_id() . ' in admin</a></p>';

				$to = array_unique( array_filter( array( get_option( 'admin_email' ), get_option( 'woocommerce_email_from_address' ) ) ) );
				wp_mail( $to, sprintf( '[GLOW] Missing / damaged report for order #%d%s', $order->get_id(), '' !== $fr_name ? ' - ' . $fr_name : '' ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
				$saved = true;
			}
		}
	}

	$claimed  = (bool) $order->get_meta( 'claim_requested' );
	$details  = (string) $order->get_meta( 'claim_details' );
	$back     = glow_cp_dashboard_url( $fid ? $fid : $uid );
	$shipped  = $order->get_shipping_address_1() ? $order->get_formatted_shipping_address() : $order->get_formatted_billing_address();

	status_header( 200 );
	nocache_headers();
	get_header();
	?>
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
	<style>
	.glow-cl{--pink:#ec0f63;--ink:#181735;--muted:#6f6c85;--line:#e8e8f0;font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:var(--ink);background:#f2f3f9;padding:28px 18px 48px;-webkit-font-smoothing:antialiased}
	.glow-cl *{box-sizing:border-box}.glow-cl-wrap{max-width:860px;margin:0 auto}
	.glow-cl-back{display:inline-flex;gap:6px;font-size:14px;font-weight:600;color:#4a3fd0 !important;text-decoration:none !important;margin-bottom:14px}
	.glow-cl h1{margin:0 0 4px;font-size:26px;font-weight:800}.glow-cl-sub{margin:0 0 20px;color:var(--muted);font-size:15px}
	.glow-cl-card{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 2px 6px rgba(22,20,50,.05);padding:26px 28px;margin-bottom:18px}
	.glow-cl-card h3{margin:0 0 14px;font-size:16.5px;font-weight:800;letter-spacing:.02em;text-transform:uppercase}
	.glow-cl-meta{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;font-size:14.5px}.glow-cl-meta b{display:block;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0;margin-bottom:3px}
	.glow-cl table{width:100%;border-collapse:collapse;font-size:14.5px}.glow-cl th{padding:10px 10px;text-align:left;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0;border-bottom:1px solid var(--line)}
	.glow-cl td{padding:12px 10px;border:0;border-bottom:1px solid #f0eff4;vertical-align:middle;background:transparent}
	.glow-cl th{border-left:0;border-right:0;border-top:0;background:transparent}.glow-cl table,.glow-cl tr{border:0;background:transparent}
	.glow-cl input[type=number],.glow-cl select,.glow-cl textarea{font:inherit;font-size:14.5px;padding:9px 12px;border:1px solid #d9d7e6;border-radius:10px;background:#fff;color:var(--ink)}
	.glow-cl input[type=number]{width:80px}.glow-cl textarea{width:100%;min-height:110px;resize:vertical}
	.glow-cl label{display:block;font-size:12.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#8d8aa0;margin:16px 0 6px}
	.glow-cl-btn{display:inline-flex;align-items:center;padding:12px 28px;border-radius:999px;background:var(--pink);color:#fff !important;font-weight:700;font-size:14px;letter-spacing:.03em;text-transform:uppercase;border:0;cursor:pointer;margin-top:18px;text-decoration:none !important}
	.glow-cl-notice{padding:12px 16px;border-radius:12px;font-size:14.5px;margin-bottom:18px;background:#eaf8f1;color:#0d6b50;border:1px solid #c6ecd9;white-space:pre-line}
	.glow-cl-notice.is-error{background:#fff0f3;color:#9b1239;border-color:#f7c9d6}
	@media(max-width:720px){.glow-cl-meta{grid-template-columns:1fr}.glow-cl-card{padding:20px 18px}}
	</style>
	<div class="glow-cl"><div class="glow-cl-wrap">
	<a class="glow-cl-back" href="<?php echo esc_url( $back ); ?>">&larr; Back to my dashboard</a>
	<h1>Missing or Damaged Items</h1>
	<p class="glow-cl-sub">Order #<?php echo (int) $order->get_id(); ?> &middot; Tell us what arrived missing or damaged and we will arrange replacements.</p>
	<?php if ( $saved ) : ?>
		<div class="glow-cl-notice">Thank you! Your report was sent to the GLOW team<?php echo ! empty( $replacement_id ) ? ' and replacement order #' . (int) $replacement_id . ' was created at no charge' : ''; ?>. We will be in touch at <?php echo esc_html( wp_get_current_user()->user_email ); ?>.</div>
	<?php elseif ( $error ) : ?>
		<div class="glow-cl-notice is-error"><?php echo esc_html( $error ); ?></div>
	<?php elseif ( $claimed ) : ?>
		<div class="glow-cl-notice">A report was already submitted for this order:
<?php echo esc_html( $details ); ?></div>
	<?php endif; ?>

	<div class="glow-cl-card">
		<h3>Order summary</h3>
		<div class="glow-cl-meta">
			<div><b>Placed</b><?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( 'F j, Y' ) : '' ); ?></div>
			<div><b>Status</b><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></div>
			<div><b>Order total</b><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></div>
			<div style="grid-column:1/-1"><b>Shipped to</b><?php echo wp_kses_post( $shipped ); ?></div>
		</div>
	</div>

	<form method="post" class="glow-cl-card">
		<?php wp_nonce_field( 'glow_claim_' . $order->get_id(), 'glow_claim_nonce' ); ?>
		<h3><?php echo $order->get_meta( 'ship_orders_ids' ) ? 'Items ordered by each seller' : 'Items in this order'; ?></h3>
		<p class="glow-cl-sub" style="margin:-6px 0 14px">Replacements are only for items a seller originally ordered. Every item you report needs its seller.</p>
		<?php $keep = ! $saved && '' !== $error; ?>
		<div style="overflow-x:auto"><table>
			<thead><tr><th>Product</th><th>Seller</th><th>Ordered</th><th>Qty affected</th><th>Problem</th></tr></thead>
			<tbody>
			<?php
			$group = null;
			foreach ( $claim_lines as $line_key => $line ) :
				$item = $line['item'];
				$k    = esc_attr( $line_key );
				$head = '' !== $line['seller'] ? 'Seller: ' . $line['seller'] : 'No seller on the order';
				if ( $head !== $group ) :
					$group = $head;
					?>
				<tr><td colspan="5" style="padding-top:18px"><b><?php echo esc_html( $head ); ?></b></td></tr>
				<?php endif; ?>
				<tr>
					<td><?php echo esc_html( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />' ), ' ', $item->get_name() ) ) ) ) ); ?><?php echo function_exists( 'glow_product_type_html' ) ? glow_product_type_html( $item ) : ''; ?><?php if ( $line['order']->get_id() !== $order->get_id() ) : ?><br><small class="glow-cl-sub">Order #<?php echo (int) $line['order']->get_id(); ?></small><?php endif; ?></td>
					<td>
					<?php if ( '' !== $line['seller'] ) : ?>
						<?php echo esc_html( $line['seller'] ); ?>
					<?php else : $was = $keep ? sanitize_text_field( wp_unslash( $_POST['claim_seller'][ $line_key ] ?? '' ) ) : ''; ?>
						<select name="claim_seller[<?php echo $k; ?>]" <?php disabled( $saved ); ?>>
							<option value="">Choose seller&hellip;</option>
							<?php foreach ( $seller_opts as $opt ) : ?><option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $was, $opt ); ?>><?php echo esc_html( $opt ); ?></option><?php endforeach; ?>
						</select>
					<?php endif; ?>
					</td>
					<td><?php echo (int) $item->get_quantity(); ?></td>
					<td><input type="number" name="claim_qty[<?php echo $k; ?>]" min="0" max="<?php echo (int) $item->get_quantity(); ?>" value="<?php echo $keep ? absint( $_POST['claim_qty'][ $line_key ] ?? 0 ) : 0; ?>" <?php disabled( $saved ); ?>></td>
					<td><?php $was_issue = $keep ? sanitize_text_field( wp_unslash( $_POST['claim_issue'][ $line_key ] ?? '' ) ) : ''; ?><select name="claim_issue[<?php echo $k; ?>]" <?php disabled( $saved ); ?>><option value="missing">Missing</option><option value="broken" <?php selected( $was_issue, 'broken' ); ?>>Broken / damaged</option><option value="wrong item" <?php selected( $was_issue, 'wrong item' ); ?>>Wrong item</option></select></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<label for="claim_notes">Anything else we should know?</label>
		<textarea id="claim_notes" name="claim_notes" placeholder="e.g. Box 2 of 3 arrived crushed; 4 Vanilla candles broken." <?php disabled( $saved ); ?>><?php echo $keep ? esc_textarea( wp_unslash( $_POST['claim_notes'] ?? '' ) ) : ''; ?></textarea>
		<?php if ( ! $saved ) : ?><button type="submit" class="glow-cl-btn" id="glow-cl-send">Send report</button><?php endif; ?>
	</form>

	<div class="glow-cl-card">
		<h3>Need an item that was not ordered?</h3>
		<p style="margin:0 0 4px">A replacement can only be for an item the seller originally ordered. If a student needs an item that is not on their order, place an <b>Add On order</b> for them. It is a normal brochure order and is paid for.</p>
		<a class="glow-cl-btn" href="<?php echo esc_url( home_url( '/digital-fall-winter-catalogue/' ) ); ?>">Place an Add On order</a>
		<p style="margin:12px 0 0;font-size:14px">Other brochures: <a href="<?php echo esc_url( home_url( '/digital-fall-winter-catalogue/?new' ) ); ?>">Perfect Scents for Every Season</a> &middot; <a href="<?php echo esc_url( home_url( '/spring-summer-catalogue-mass-order/' ) ); ?>">Spring / Summer</a></p>
	</div>
	</div></div>
	<script>
	/* Theme scripts hijack generic submit-button clicks on this page; submit the form directly. */
	(function(){
		var b = document.getElementById('glow-cl-send');
		if (!b) return;
		b.addEventListener('click', function (e) {
			e.preventDefault(); e.stopImmediatePropagation();
			var f = b.closest('form');
			if (f.reportValidity()) { b.disabled = true; b.textContent = 'Sending…'; HTMLFormElement.prototype.submit.call(f); }
		}, true);
	})();
	</script>
	<?php
	get_footer();
	exit;
}, 1 );
