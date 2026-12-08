<?php
/**
 * Plugin Name:       Aussie Verified Badge
 * Description:       Show customers you're a verified Australian business. Register free and connect this site under Settings → Aussie Verified. No code needed.
 * Version:           1.2.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Aussie Verified
 * Author URI:        https://aussieverified.com.au
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aussie-verified
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AUSSIE_VERIFIED_VERSION = '1.2.4';
const AUSSIE_VERIFIED_OPTION  = 'aussie_verified_settings';
/** Last badge details fetched from Aussie Verified, so the badge shows even if visitors can't reach us. */
const AUSSIE_VERIFIED_CACHE = 'aussie_verified_badge_cache';
/** Refresh the cached details every 6 hours; stop using them after 3 days. */
const AUSSIE_VERIFIED_REFRESH = 6 * HOUR_IN_SECONDS;
const AUSSIE_VERIFIED_MAX_AGE = 3 * DAY_IN_SECONDS;

/* ---------- Settings ---------- */

/** Saved settings, with defaults. */
function aussie_verified_settings() {
	$saved = get_option( AUSSIE_VERIFIED_OPTION, array() );
	return wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'avid'      => '',
			'site'      => '',
			'placement' => 'footer',
		)
	);
}

/** Our address (no trailing slash). Fixed, so the badge can't be pointed at another service. */
function aussie_verified_base() {
	return 'https://aussieverified.com.au';
}

/** "xqwd34ed" or "XQWD-34ED" → "XQWD-34ED"; empty string if it isn't an AVID. */
function aussie_verified_clean_avid( $value ) {
	$raw = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ) );
	if ( ! preg_match( '/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/', $raw ) ) {
		return '';
	}
	return substr( $raw, 0, 4 ) . '-' . substr( $raw, 4 );
}

/** This website's site code from the dashboard: 32 letters and numbers; empty string if it isn't one. */
function aussie_verified_clean_site( $value ) {
	$raw = strtolower( preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ) );
	return preg_match( '/^[a-f0-9]{32}$/', $raw ) ? $raw : '';
}

/** True once this site has an AVID and its site code. */
function aussie_verified_is_connected() {
	$s = aussie_verified_settings();
	return '' !== aussie_verified_clean_avid( $s['avid'] ) && '' !== aussie_verified_clean_site( $s['site'] );
}

/** This site's hostname, e.g. smithplumbing.com.au. */
function aussie_verified_host() {
	return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/** The plugin's settings page. */
function aussie_verified_page_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'aussie-verified' ), $args ), admin_url( 'options-general.php' ) );
}

/* ---------- On the site: verification tag and badge ---------- */

/** The verification tag in <head>, so connecting verifies this website without touching code. */
function aussie_verified_meta_tag() {
	$s    = aussie_verified_settings();
	$site = aussie_verified_clean_site( $s['site'] );
	if ( '' !== $site ) {
		echo '<meta name="aussieverified-verification" content="' . esc_attr( $site ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'aussie_verified_meta_tag', 1 );

/** Cached badge details, if they're recent enough to vouch for the business. */
function aussie_verified_cached_badge() {
	$cache = get_option( AUSSIE_VERIFIED_CACHE );
	$s     = aussie_verified_settings();
	if ( ! is_array( $cache ) || empty( $cache['data'] ) || empty( $cache['at'] ) ) {
		return null;
	}
	if ( ( isset( $cache['avid'] ) ? $cache['avid'] : '' ) !== aussie_verified_clean_avid( $s['avid'] ) ) {
		return null;
	}
	if ( time() - (int) $cache['at'] > AUSSIE_VERIFIED_MAX_AGE ) {
		return null;
	}
	return $cache;
}

/** Fetches the badge details from Aussie Verified and keeps them. Runs in the background (WP-Cron). */
function aussie_verified_refresh_badge( $force = false ) {
	$s    = aussie_verified_settings();
	$avid = aussie_verified_clean_avid( $s['avid'] );
	if ( '' === $avid ) {
		delete_option( AUSSIE_VERIFIED_CACHE );
		return;
	}
	$cache = get_option( AUSSIE_VERIFIED_CACHE );
	if ( ! $force && is_array( $cache ) && isset( $cache['avid'] ) && $cache['avid'] === $avid && time() - (int) $cache['at'] < AUSSIE_VERIFIED_REFRESH ) {
		return;
	}
	$url      = aussie_verified_base() . '/api/badge/' . rawurlencode( $avid ) . '?site=' . rawurlencode( aussie_verified_host() );
	$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
	$code     = wp_remote_retrieve_response_code( $response );
	if ( 404 === $code ) {
		// Not verified (yet), or the AVID is wrong: stop vouching.
		delete_option( AUSSIE_VERIFIED_CACHE );
		return;
	}
	if ( 200 !== $code ) {
		return; // We couldn't be reached: keep the last answer until it's too old.
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( is_array( $data ) ) {
		update_option(
			AUSSIE_VERIFIED_CACHE,
			array(
				'avid' => $avid,
				'data' => $data,
				'at'   => time(),
			),
			false
		);
	}
}
add_action( 'aussie_verified_refresh', 'aussie_verified_refresh_badge' );

/** Keeps the background refresh scheduled. */
function aussie_verified_schedule() {
	if ( ! wp_next_scheduled( 'aussie_verified_refresh' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', 'aussie_verified_refresh' );
	}
}
add_action( 'init', 'aussie_verified_schedule' );

function aussie_verified_deactivate() {
	wp_clear_scheduled_hook( 'aussie_verified_refresh' );
}
register_deactivation_hook( __FILE__, 'aussie_verified_deactivate' );

/**
 * The badge: an image that shows anywhere, which badge.js (bundled with the plugin) turns into the
 * full badge with its card. It carries the cached details, so it shows even if visitors can't reach
 * Aussie Verified. If the image can't load, badge.js says it couldn't check, never "verified".
 * Print it through wp_kses() with aussie_verified_badge_tags().
 *
 * @param bool $floating True when the badge floats in a corner.
 */
function aussie_verified_badge_html( $floating = false ) {
	$s    = aussie_verified_settings();
	$avid = aussie_verified_clean_avid( $s['avid'] );
	if ( '' === $avid ) {
		return '';
	}
	$base  = aussie_verified_base();
	$site  = aussie_verified_clean_site( $s['site'] );
	$cache = aussie_verified_cached_badge();
	$extra = $floating ? ' data-av-float="1"' : '';
	if ( '' !== $site ) {
		$extra .= ' data-site="' . esc_attr( $site ) . '"';
	}
	$extra .= ' data-av-origin="' . esc_url( $base ) . '"';
	$extra .= ' data-av-fallback="' . esc_attr__( 'Aussie Verified · couldn’t check this badge right now', 'aussie-verified' ) . '"';
	if ( $cache ) {
		$extra .= ' data-av-data="' . esc_attr( wp_json_encode( $cache['data'] ) ) . '" data-av-at="' . esc_attr( (string) (int) $cache['at'] ) . '"';
	}
	return sprintf(
		'<a class="aussieverified-badge" data-avid="%1$s"%5$s href="%2$s"><img src="%3$s" alt="%4$s" width="312" height="82" style="border:0"></a>',
		esc_attr( $avid ),
		esc_url( $base . '/v/' . $avid ),
		esc_url( $base . '/api/badge/' . $avid . '/image' ),
		esc_attr__( 'Aussie Verified badge', 'aussie-verified' ),
		$extra
	);
}

/** The only tags and attributes the badge may contain, for wp_kses(). */
function aussie_verified_badge_tags() {
	return array(
		'a'   => array(
			'class'            => true,
			'href'             => true,
			'data-avid'        => true,
			'data-site'        => true,
			'data-av-float'    => true,
			'data-av-origin'   => true,
			'data-av-fallback' => true,
			'data-av-data'     => true,
			'data-av-at'       => true,
		),
		'img' => array(
			'src'    => true,
			'alt'    => true,
			'width'  => true,
			'height' => true,
			'style'  => true,
		),
	);
}

/** Loads the bundled badge.js once, only on pages that show the badge. */
function aussie_verified_enqueue_script() {
	wp_enqueue_script( 'aussie-verified-badge', plugins_url( 'assets/badge.js', __FILE__ ), array(), AUSSIE_VERIFIED_VERSION, array( 'in_footer' => true, 'strategy' => 'async' ) );
}

/** [aussie_verified] shortcode: place the badge anywhere, e.g. in your footer with a Shortcode block. */
function aussie_verified_shortcode() {
	$html = aussie_verified_badge_html();
	if ( '' !== $html ) {
		aussie_verified_enqueue_script();
	}
	return wp_kses( $html, aussie_verified_badge_tags() );
}
add_shortcode( 'aussie_verified', 'aussie_verified_shortcode' );

/** Where the badge can go: centred at the bottom of every page, floating in a corner, or by shortcode. */
const AUSSIE_VERIFIED_PLACEMENTS = array( 'footer', 'corner-right', 'corner-left', 'shortcode' );

/** Styles for the "bottom of every page" and floating corner placements. */
function aussie_verified_enqueue_style() {
	$s = aussie_verified_settings();
	if ( '' === aussie_verified_clean_avid( $s['avid'] ) ) {
		return;
	}
	if ( 'footer' === $s['placement'] ) {
		$css = '.aussieverified-footer{display:flex;justify-content:center;padding:24px 16px}';
	} elseif ( in_array( $s['placement'], array( 'corner-right', 'corner-left' ), true ) ) {
		// Fixed to a bottom corner, clear of the phone's home bar. A little smaller on phones, so it
		// covers less of the page. The badge's card opens upwards, inside the screen.
		$side = 'corner-left' === $s['placement'] ? 'left' : 'right';
		$css  = '.aussieverified-corner{position:fixed;bottom:max(16px,env(safe-area-inset-bottom));' . $side . ':16px;z-index:99990;line-height:0;transform-origin:bottom ' . $side . '}'
			. '@media (max-width:600px){.aussieverified-corner{transform:scale(.8);' . $side . ':10px;bottom:max(10px,env(safe-area-inset-bottom))}}'
			. '@media print{.aussieverified-corner{display:none}}';
	} else {
		return;
	}
	wp_register_style( 'aussie-verified-badge', false, array(), AUSSIE_VERIFIED_VERSION );
	wp_enqueue_style( 'aussie-verified-badge' );
	wp_add_inline_style( 'aussie-verified-badge', $css );
}
add_action( 'wp_enqueue_scripts', 'aussie_verified_enqueue_style' );

/** "Bottom of every page" and the two floating corners. */
function aussie_verified_footer() {
	$s = aussie_verified_settings();
	if ( ! in_array( $s['placement'], array( 'footer', 'corner-right', 'corner-left' ), true ) || is_admin() ) {
		return;
	}
	$floating = 'footer' !== $s['placement'];
	$html     = aussie_verified_badge_html( $floating );
	if ( '' === $html ) {
		return;
	}
	aussie_verified_enqueue_script();
	printf(
		'<div class="%1$s">%2$s</div>',
		esc_attr( $floating ? 'aussieverified-corner' : 'aussieverified-footer' ),
		wp_kses( $html, aussie_verified_badge_tags() )
	);
}
add_action( 'wp_footer', 'aussie_verified_footer', 5 );

/* ---------- Talking to Aussie Verified (settings page only) ---------- */

/** This website's status: business name, whether it and the business are verified, plan. Null if unknown. */
function aussie_verified_status( $fresh = false ) {
	$s    = aussie_verified_settings();
	$site = aussie_verified_clean_site( $s['site'] );
	if ( '' === $site ) {
		return null;
	}
	$key    = 'aussie_verified_status_' . $site;
	$cached = $fresh ? false : get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$response = wp_remote_get( aussie_verified_base() . '/api/connect/status?code=' . rawurlencode( $site ), array( 'timeout' => 8 ) );
	$code     = wp_remote_retrieve_response_code( $response );
	if ( 404 === $code ) {
		$status = array( 'missing' => true );
	} elseif ( 200 === $code ) {
		$status = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $status ) ) {
			return null;
		}
	} else {
		return null;
	}
	set_transient( $key, $status, MINUTE_IN_SECONDS );
	return $status;
}

/** Asks Aussie Verified to check this website now (it looks for the verification tag). */
function aussie_verified_request_check() {
	$s    = aussie_verified_settings();
	$site = aussie_verified_clean_site( $s['site'] );
	if ( '' === $site ) {
		return null;
	}
	$response = wp_remote_post(
		aussie_verified_base() . '/api/connect/check',
		array(
			'timeout' => 20,
			'body'    => array( 'code' => $site ),
		)
	);
	delete_transient( 'aussie_verified_status_' . $site );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	return is_array( $data ) && isset( $data['result'] ) ? $data['result'] : null;
}

/** A one-time value for this connect attempt; the reply must carry it back. */
function aussie_verified_new_state() {
	$state = wp_generate_password( 32, false, false );
	update_user_meta(
		get_current_user_id(),
		'aussie_verified_state',
		array(
			'state'   => $state,
			'expires' => time() + HOUR_IN_SECONDS,
		)
	);
	return $state;
}

/** Link to connect this site on Aussie Verified: register free, or log in. */
function aussie_verified_connect_url( $mode, $state ) {
	return add_query_arg(
		array(
			'mode'   => $mode,
			'site'   => rawurlencode( aussie_verified_host() ),
			'return' => rawurlencode( aussie_verified_page_url() ),
			'state'  => rawurlencode( $state ),
		),
		aussie_verified_base() . '/connect/wordpress'
	);
}

/* ---------- Admin: actions ---------- */

/** Handles the reply from Aussie Verified, and the Check, Disconnect and notice buttons. */
function aussie_verified_admin_actions() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the reply is checked against the one-time state instead.
	if ( isset( $_GET['page'], $_GET['av_state'] ) && 'aussie-verified' === $_GET['page'] ) {
		$saved = get_user_meta( get_current_user_id(), 'aussie_verified_state', true );
		$state = sanitize_text_field( wp_unslash( $_GET['av_state'] ) );
		$avid  = aussie_verified_clean_avid( isset( $_GET['av_avid'] ) ? sanitize_text_field( wp_unslash( $_GET['av_avid'] ) ) : '' );
		$site  = aussie_verified_clean_site( isset( $_GET['av_site'] ) ? sanitize_text_field( wp_unslash( $_GET['av_site'] ) ) : '' );
		$ok    = is_array( $saved ) && ! empty( $saved['state'] ) && time() < (int) $saved['expires'] && hash_equals( $saved['state'], $state );
		delete_user_meta( get_current_user_id(), 'aussie_verified_state' );
		if ( ! $ok || '' === $avid || '' === $site ) {
			wp_safe_redirect( aussie_verified_page_url( array( 'av_msg' => 'expired' ) ) );
			exit;
		}
		$s         = aussie_verified_settings();
		$s['avid'] = $avid;
		$s['site'] = $site;
		update_option( AUSSIE_VERIFIED_OPTION, $s );
		$result = aussie_verified_request_check();
		aussie_verified_refresh_badge( true );
		wp_safe_redirect( aussie_verified_page_url( array( 'av_msg' => 'verified' === $result ? 'connected' : 'connected_pending' ) ) );
		exit;
	}
	if ( isset( $_GET['av_dismiss'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'aussie_verified_dismiss' ) ) {
		update_user_meta( get_current_user_id(), 'aussie_verified_notice_dismissed', 1 );
		wp_safe_redirect( remove_query_arg( array( 'av_dismiss', '_wpnonce' ) ) );
		exit;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
add_action( 'admin_init', 'aussie_verified_admin_actions' );

/** "Check again" and "Disconnect" buttons on the settings page. */
function aussie_verified_post_check() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you can’t do that.', 'aussie-verified' ) );
	}
	check_admin_referer( 'aussie_verified_check' );
	$result = aussie_verified_request_check();
	aussie_verified_refresh_badge( true );
	$msg = 'verified' === $result ? 'checked_ok' : ( 'too_soon' === $result ? 'too_soon' : ( 'unreachable' === $result ? 'unreachable' : ( null === $result ? 'offline' : 'not_found' ) ) );
	wp_safe_redirect( aussie_verified_page_url( array( 'av_msg' => $msg ) ) );
	exit;
}
add_action( 'admin_post_aussie_verified_check', 'aussie_verified_post_check' );

function aussie_verified_post_disconnect() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you can’t do that.', 'aussie-verified' ) );
	}
	check_admin_referer( 'aussie_verified_disconnect' );
	$s         = aussie_verified_settings();
	$s['avid'] = '';
	$s['site'] = '';
	update_option( AUSSIE_VERIFIED_OPTION, $s );
	delete_option( AUSSIE_VERIFIED_CACHE );
	wp_safe_redirect( aussie_verified_page_url( array( 'av_msg' => 'disconnected' ) ) );
	exit;
}
add_action( 'admin_post_aussie_verified_disconnect', 'aussie_verified_post_disconnect' );

/* ---------- Admin: notice after activation ---------- */

/** One notice on the Plugins and Dashboard screens until the site is connected. Dismissible. */
function aussie_verified_admin_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || aussie_verified_is_connected() || get_user_meta( get_current_user_id(), 'aussie_verified_notice_dismissed', true ) ) {
		return;
	}
	$dismiss = wp_nonce_url( add_query_arg( 'av_dismiss', '1' ), 'aussie_verified_dismiss' );
	?>
	<div class="notice" style="border-left-color:#0B5D3B;display:flex;align-items:center;gap:12px;padding:10px 12px">
		<p style="margin:0;flex:1">
			<strong><?php esc_html_e( 'Aussie Verified is installed.', 'aussie-verified' ); ?></strong>
			<?php
			/* translators: %s: this website's address */
			echo esc_html( sprintf( __( 'Register your business free to show your verified badge on %s.', 'aussie-verified' ), aussie_verified_host() ) );
			?>
		</p>
		<a class="button button-primary" href="<?php echo esc_url( aussie_verified_page_url() ); ?>"><?php esc_html_e( 'Get started', 'aussie-verified' ); ?></a>
		<a href="<?php echo esc_url( $dismiss ); ?>" style="text-decoration:none"><?php esc_html_e( 'Dismiss', 'aussie-verified' ); ?></a>
	</div>
	<?php
}
add_action( 'admin_notices', 'aussie_verified_admin_notice' );

/* ---------- Admin: settings page ---------- */

/** Saves the form. Fields left out of the form keep their saved values. */
function aussie_verified_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	$s     = aussie_verified_settings();
	if ( isset( $input['placement'] ) ) {
		$s['placement'] = in_array( $input['placement'], AUSSIE_VERIFIED_PLACEMENTS, true ) ? $input['placement'] : 'footer';
	}
	if ( isset( $input['avid'] ) ) {
		$avid = aussie_verified_clean_avid( $input['avid'] );
		if ( '' !== trim( $input['avid'] ) && '' === $avid ) {
			add_settings_error( AUSSIE_VERIFIED_OPTION, 'avid', __( 'That AVID doesn’t look right. It’s 8 letters and numbers, like XQWD-34ED, and is on your Aussie Verified dashboard.', 'aussie-verified' ) );
		}
		$s['avid'] = $avid;
	}
	if ( isset( $input['site'] ) ) {
		$site = aussie_verified_clean_site( $input['site'] );
		if ( '' !== trim( $input['site'] ) && '' === $site ) {
			add_settings_error( AUSSIE_VERIFIED_OPTION, 'site', __( 'That site code doesn’t look right. Copy it from the Badge step on your Aussie Verified dashboard.', 'aussie-verified' ) );
		}
		$s['site'] = $site;
	}
	delete_option( AUSSIE_VERIFIED_CACHE );
	wp_schedule_single_event( time(), 'aussie_verified_refresh' );
	return $s;
}

function aussie_verified_admin_init() {
	register_setting( 'aussie_verified', AUSSIE_VERIFIED_OPTION, array( 'sanitize_callback' => 'aussie_verified_sanitize' ) );
}
add_action( 'admin_init', 'aussie_verified_admin_init' );

function aussie_verified_admin_menu() {
	add_options_page( __( 'Aussie Verified', 'aussie-verified' ), __( 'Aussie Verified', 'aussie-verified' ), 'manage_options', 'aussie-verified', 'aussie_verified_settings_page' );
}
add_action( 'admin_menu', 'aussie_verified_admin_menu' );

/** A status chip: Verified (green) or Pending (amber). */
function aussie_verified_chip( $verified ) {
	return $verified
		? '<span style="background:#E3F1EA;color:#146B47;font-size:11px;font-weight:700;border-radius:99px;padding:2px 8px;vertical-align:middle">' . esc_html__( 'Verified', 'aussie-verified' ) . '</span>'
		: '<span style="background:#FFF1DC;color:#8A4B00;font-size:11px;font-weight:700;border-radius:99px;padding:2px 8px;vertical-align:middle">' . esc_html__( 'Pending', 'aussie-verified' ) . '</span>';
}

/** The message after connecting or checking, from ?av_msg. */
function aussie_verified_message() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which fixed message to show.
	$msg      = isset( $_GET['av_msg'] ) ? sanitize_key( wp_unslash( $_GET['av_msg'] ) ) : '';
	$host     = aussie_verified_host();
	$messages = array(
		/* translators: %s: this website's address */
		'connected'         => array( 'success', sprintf( __( 'Connected. %s is verified and your badge is live.', 'aussie-verified' ), $host ) ),
		/* translators: %s: this website's address */
		'connected_pending' => array( 'success', sprintf( __( 'Connected. We added the verification tag to %s. If it isn’t verified yet, clear any caching plugin, then click Check again.', 'aussie-verified' ), $host ) ),
		/* translators: %s: this website's address */
		'checked_ok'        => array( 'success', sprintf( __( '%s is verified.', 'aussie-verified' ), $host ) ),
		'not_found'         => array( 'warning', __( 'We couldn’t find the verification tag yet. If you use a caching plugin, clear its cache, then check again.', 'aussie-verified' ) ),
		/* translators: %s: this website's address */
		'unreachable'       => array( 'warning', sprintf( __( 'Aussie Verified couldn’t open %s. Check the site is live and not behind a password, then try again.', 'aussie-verified' ), $host ) ),
		'too_soon'          => array( 'warning', __( 'We’ve just checked. Give it a few seconds, then try again.', 'aussie-verified' ) ),
		'offline'           => array( 'warning', __( 'We couldn’t reach Aussie Verified just now. Please try again shortly.', 'aussie-verified' ) ),
		'expired'           => array( 'warning', __( 'That connection link has expired. Click Connect to try again.', 'aussie-verified' ) ),
		'disconnected'      => array( 'success', __( 'Disconnected. The badge no longer shows on this site.', 'aussie-verified' ) ),
	);
	if ( ! isset( $messages[ $msg ] ) ) {
		return;
	}
	printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
}

/** The AVID and site code fields (for setting up by hand). */
function aussie_verified_manual_fields( $s ) {
	$name = AUSSIE_VERIFIED_OPTION;
	?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="av-avid"><?php esc_html_e( 'Your AVID', 'aussie-verified' ); ?></label></th>
			<td>
				<input id="av-avid" name="<?php echo esc_attr( $name ); ?>[avid]" type="text" class="regular-text" value="<?php echo esc_attr( $s['avid'] ); ?>" placeholder="XQWD-34ED" autocomplete="off">
				<p class="description"><?php esc_html_e( 'Shown on your Aussie Verified dashboard, next to your ABN.', 'aussie-verified' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="av-site"><?php esc_html_e( 'Site code', 'aussie-verified' ); ?></label></th>
			<td>
				<input id="av-site" name="<?php echo esc_attr( $name ); ?>[site]" type="text" class="regular-text code" value="<?php echo esc_attr( $s['site'] ); ?>" autocomplete="off">
				<p class="description"><?php esc_html_e( 'This website’s own code, in the Badge step on your dashboard. It verifies this website, and keeps the badge from vouching for any other site.', 'aussie-verified' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

/** Where the badge goes. */
function aussie_verified_placement_field( $s ) {
	$name = AUSSIE_VERIFIED_OPTION;
	?>
	<fieldset>
		<?php
		$choices = array(
			'footer'       => __( 'Bottom of every page, centred (recommended)', 'aussie-verified' ),
			'corner-right' => __( 'Floating in the bottom-right corner', 'aussie-verified' ),
			'corner-left'  => __( 'Floating in the bottom-left corner', 'aussie-verified' ),
			'shortcode'    => __( 'Only where I add it', 'aussie-verified' ),
		);
		foreach ( $choices as $value => $label ) :
			?>
			<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[placement]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $s['placement'] ); ?>> <?php echo esc_html( $label ); ?></label><br>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Floating keeps the badge in view as visitors scroll. Check it doesn’t cover a chat button or cookie banner in the same corner.', 'aussie-verified' ); ?></p>
		<p class="description"><?php echo wp_kses_post( __( 'To place it yourself, add a <strong>Shortcode</strong> block containing <code>[aussie_verified]</code>, for example in your footer.', 'aussie-verified' ) ); ?></p>
	</fieldset>
	<?php
}

function aussie_verified_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s = aussie_verified_settings();
	echo '<div class="wrap"><h1>' . esc_html__( 'Aussie Verified', 'aussie-verified' ) . '</h1>';
	aussie_verified_message();
	settings_errors( AUSSIE_VERIFIED_OPTION );
	if ( aussie_verified_is_connected() ) {
		aussie_verified_connected_view( $s );
	} else {
		aussie_verified_welcome_view( $s );
	}
	echo '</div>';
}

/** Not connected yet: what it is, and Register / Log in. */
function aussie_verified_welcome_view( $s ) {
	$state = aussie_verified_new_state();
	?>
	<div class="card" style="max-width:640px;padding:20px 24px">
		<h2 style="margin-top:0"><?php esc_html_e( 'Show customers you’re a real Australian business', 'aussie-verified' ); ?></h2>
		<p><?php esc_html_e( 'Aussie Verified checks your ABN, your business email and that you own this website. Then your badge shows on your site, and customers can tap it to see what was checked.', 'aussie-verified' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'Register your business free (about 2 minutes)', 'aussie-verified' ); ?></li>
			<li><?php esc_html_e( 'We verify this website for you through the plugin', 'aussie-verified' ); ?></li>
			<li><?php esc_html_e( 'Your badge appears at the bottom of every page', 'aussie-verified' ); ?></li>
		</ol>
		<p>
			<a class="button button-primary button-hero" href="<?php echo esc_url( aussie_verified_connect_url( 'signup', $state ) ); ?>"><?php esc_html_e( 'Register free and connect', 'aussie-verified' ); ?></a>
			<a class="button button-hero" href="<?php echo esc_url( aussie_verified_connect_url( 'login', $state ) ); ?>"><?php esc_html_e( 'I already have an account', 'aussie-verified' ); ?></a>
		</p>
		<p class="description"><?php esc_html_e( 'Both open aussieverified.com.au and bring you back here.', 'aussie-verified' ); ?></p>
	</div>
	<details style="margin:20px 0">
		<summary style="cursor:pointer"><?php esc_html_e( 'Enter your AVID and site code instead', 'aussie-verified' ); ?></summary>
		<form method="post" action="options.php">
			<?php
			settings_fields( 'aussie_verified' );
			aussie_verified_manual_fields( $s );
			submit_button( __( 'Save', 'aussie-verified' ) );
			?>
		</form>
	</details>
	<?php
}

/** Connected: the business, this website's status, where the badge goes, and Pro. */
function aussie_verified_connected_view( $s ) {
	$status  = aussie_verified_status();
	$host    = aussie_verified_host();
	$missing = is_array( $status ) && ! empty( $status['missing'] );
	?>
	<div class="card" style="max-width:640px;padding:20px 24px">
		<?php if ( $missing ) : ?>
			<h2 style="margin-top:0"><?php esc_html_e( 'This site code isn’t on Aussie Verified any more', 'aussie-verified' ); ?></h2>
			<p><?php esc_html_e( 'The website may have been removed from your business. Disconnect, then connect again.', 'aussie-verified' ); ?></p>
		<?php elseif ( is_array( $status ) ) : ?>
			<h2 style="margin-top:0"><?php echo esc_html( $status['name'] ); ?> <?php echo wp_kses( aussie_verified_chip( ! empty( $status['businessVerified'] ) ), array( 'span' => array( 'style' => true ) ) ); ?></h2>
			<table class="form-table" role="presentation" style="margin-top:0">
				<tr><th scope="row"><?php esc_html_e( 'AVID', 'aussie-verified' ); ?></th><td><?php echo esc_html( $status['avid'] ); ?></td></tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'This website', 'aussie-verified' ); ?></th>
					<td><?php echo esc_html( $status['site'] ); ?> <?php echo wp_kses( aussie_verified_chip( ! empty( $status['siteVerified'] ) ), array( 'span' => array( 'style' => true ) ) ); ?></td>
				</tr>
			</table>
			<?php if ( empty( $status['siteVerified'] ) ) : ?>
				<p>
					<?php
					/* translators: %s: this website's address */
					echo esc_html( sprintf( __( 'The plugin has added the verification tag to %s. If you use a caching plugin, clear its cache, then check again.', 'aussie-verified' ), $host ) );
					?>
				</p>
			<?php elseif ( empty( $status['businessVerified'] ) ) : ?>
				<p><?php esc_html_e( 'This website is verified. Finish the other steps on your dashboard (ABN and business email) and your badge goes live.', 'aussie-verified' ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<h2 style="margin-top:0"><?php esc_html_e( 'Connected', 'aussie-verified' ); ?></h2>
			<p><?php esc_html_e( 'We couldn’t reach Aussie Verified to show your status just now. Your badge keeps working.', 'aussie-verified' ); ?></p>
		<?php endif; ?>
		<div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-top:8px">
			<?php if ( is_array( $status ) && ! $missing && empty( $status['siteVerified'] ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
					<input type="hidden" name="action" value="aussie_verified_check">
					<?php wp_nonce_field( 'aussie_verified_check' ); ?>
					<button class="button button-primary"><?php esc_html_e( 'Check again', 'aussie-verified' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( is_array( $status ) && ! empty( $status['dashboardUrl'] ) ) : ?>
				<a href="<?php echo esc_url( $status['dashboardUrl'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your dashboard ↗', 'aussie-verified' ); ?></a>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
				<input type="hidden" name="action" value="aussie_verified_disconnect">
				<?php wp_nonce_field( 'aussie_verified_disconnect' ); ?>
				<button class="button-link" style="color:#b32d2e"><?php esc_html_e( 'Disconnect', 'aussie-verified' ); ?></button>
			</form>
		</div>
	</div>

	<form method="post" action="options.php" style="max-width:640px">
		<?php settings_fields( 'aussie_verified' ); ?>
		<h2><?php esc_html_e( 'Where the badge goes', 'aussie-verified' ); ?></h2>
		<?php aussie_verified_placement_field( $s ); ?>
		<details style="margin:16px 0">
			<summary style="cursor:pointer"><?php esc_html_e( 'Advanced', 'aussie-verified' ); ?></summary>
			<?php aussie_verified_manual_fields( $s ); ?>
		</details>
		<?php submit_button( __( 'Save', 'aussie-verified' ) ); ?>
	</form>

	<?php if ( is_array( $status ) && ! $missing && 'free' === ( isset( $status['plan'] ) ? $status['plan'] : '' ) && ! empty( $status['businessVerified'] ) ) : ?>
		<div style="max-width:640px;background:#121417;color:#fff;border-radius:8px;padding:20px 24px;margin-top:8px">
			<h2 style="color:#fff;margin-top:0"><?php esc_html_e( 'Stand out with Pro', 'aussie-verified' ); ?>
				<span style="background:#E8B339;color:#121417;font-size:11px;font-weight:800;letter-spacing:.04em;border-radius:6px;padding:2px 8px;margin-left:6px;vertical-align:middle"><?php esc_html_e( 'FOUNDING PRICE', 'aussie-verified' ); ?></span>
			</h2>
			<ul style="list-style:disc;padding-left:18px;color:#C9CDD1">
				<li><?php esc_html_e( 'Your page as a link in bio: deals, links, socials, your photo or logo', 'aussie-verified' ); ?></li>
				<li><?php esc_html_e( 'A checked phone number and a Call button', 'aussie-verified' ); ?></li>
				<li><?php esc_html_e( 'Your own link: aussieverified.com.au/@yourname', 'aussie-verified' ); ?></li>
				<li><?php esc_html_e( 'Your colours on the badge', 'aussie-verified' ); ?></li>
			</ul>
			<a class="button" style="background:#E8B339;border-color:#E8B339;color:#121417;font-weight:600" href="<?php echo esc_url( $status['proUrl'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Go Pro, $49 a year', 'aussie-verified' ); ?></a>
			<span style="color:#C9CFCC;margin-left:8px"><?php esc_html_e( 'or $5 a month', 'aussie-verified' ); ?></span>
		</div>
	<?php endif; ?>
	<?php
}

/** Settings link on the Plugins screen. */
function aussie_verified_action_links( $links ) {
	$label = aussie_verified_is_connected() ? __( 'Settings', 'aussie-verified' ) : __( 'Set up', 'aussie-verified' );
	array_unshift( $links, '<a href="' . esc_url( aussie_verified_page_url() ) . '">' . esc_html( $label ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'aussie_verified_action_links' );
