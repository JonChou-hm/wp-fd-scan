<?php
/**
 * Plugin Name: ZeroCookie.NET™ Privacy Compliance
 * Description: Privacy intelligence, monitoring, and ZeroCookie Shield for WordPress.
 * Version: 2.0.0
 * Author: ZeroCookie.NET
 * Author URI: https://zerocookie.net
 * License: GPLv2 or later
 * Text Domain: zerocookie-privacy-compliance
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'ZEROCOOKIEPC_OPT_NAME' ) ) {
	define( 'ZEROCOOKIEPC_OPT_NAME', 'zerocookiepc_plugin_options' );
}

if ( ! defined( 'ZEROCOOKIEPC_OPT_GROUP' ) ) {
	define( 'ZEROCOOKIEPC_OPT_GROUP', 'zerocookiepc_plugin_options_group' );
}

if ( ! defined( 'ZEROCOOKIEPC_PLUGIN_FILE' ) ) {
	define( 'ZEROCOOKIEPC_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'ZEROCOOKIEPC_PLUGIN_DIR' ) ) {
	define( 'ZEROCOOKIEPC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'ZEROCOOKIEPC_PLUGIN_URL' ) ) {
	define( 'ZEROCOOKIEPC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/*
|--------------------------------------------------------------------------
| ZeroCookie Service Endpoints
|--------------------------------------------------------------------------
|
| Production service addresses are the distributed defaults.
|
| ZeroCookie-owned sandbox/test WordPress installations may override an
| individual service by setting the corresponding WordPress option. If an
| override is absent or empty, the production endpoint below is used.
|
*/

function zerocookiepc_get_api_base_url() {
	$production = 'https://ahcbxray91.execute-api.us-west-2.amazonaws.com/prod';
	$override   = trim( (string) get_option( 'zerocookiepc_api_base_url', '' ) );

	return rtrim( $override ? $override : $production, '/' );
}

function zerocookiepc_get_scan_api_base_url() {
	$production = 'https://qksfg43k4g.execute-api.us-west-2.amazonaws.com';
	$override   = trim( (string) get_option( 'zerocookiepc_scan_api_base_url', '' ) );

	return rtrim( $override ? $override : $production, '/' );
}

function zerocookiepc_get_intelligence_api_base_url() {
	$production = 'https://mdr8zqz2eg.execute-api.us-west-2.amazonaws.com';
	$override   = trim( (string) get_option( 'zerocookiepc_intelligence_api_base_url', '' ) );

	return rtrim( $override ? $override : $production, '/' );
}

/*
 * Backward-compatible constants for existing plugin components.
 *
 * Values are resolved from the optional WordPress override first and fall
 * back to the production service address when no override is configured.
 */

if ( ! defined( 'ZEROCOOKIEPC_API_BASE_URL' ) ) {
	define(
		'ZEROCOOKIEPC_API_BASE_URL',
		zerocookiepc_get_api_base_url()
	);
}

if ( ! defined( 'ZEROCOOKIEPC_SCAN_API_BASE_URL' ) ) {
	define(
		'ZEROCOOKIEPC_SCAN_API_BASE_URL',
		zerocookiepc_get_scan_api_base_url()
	);
}

/*
|--------------------------------------------------------------------------
| Plugin Components
|--------------------------------------------------------------------------
*/

require_once ZEROCOOKIEPC_PLUGIN_DIR . 'includes/zerocookie-helpers.php';
require_once ZEROCOOKIEPC_PLUGIN_DIR . 'class-checkout-routes.php';
require_once ZEROCOOKIEPC_PLUGIN_DIR . 'class-admin-notices.php';
require_once ZEROCOOKIEPC_PLUGIN_DIR . 'class-stripe-checkout.php';
require_once ZEROCOOKIEPC_PLUGIN_DIR . 'zerocookie-admin.php';
require_once ZEROCOOKIEPC_PLUGIN_DIR . 'zerocookie-shield.php';

/*
|--------------------------------------------------------------------------
| Stripe Checkout Redirect
|--------------------------------------------------------------------------
*/

add_filter(
	'allowed_redirect_hosts',
	'zerocookiepc_allow_stripe_redirect_host'
);

function zerocookiepc_allow_stripe_redirect_host( $hosts ) {
	$hosts[] = 'checkout.stripe.com';

	return array_unique( $hosts );
}

/*
|--------------------------------------------------------------------------
| Plugin Services
|--------------------------------------------------------------------------
*/

add_action(
	'plugins_loaded',
	function() {
		$routes = new ZeroCookiePC_Checkout_Routes();
		$routes->init();

		$notices = new ZeroCookiePC_Admin_Notices();
		$notices->init();

		$stripe_checkout = new ZeroCookiePC_Stripe_Checkout(
			zerocookiepc_get_api_base_url()
		);

		$stripe_checkout->init();
	}
);

/*
|--------------------------------------------------------------------------
| Plugin Defaults
|--------------------------------------------------------------------------
*/

function zerocookiepc_defaults() {
	return array(
		'message' => '<div class="zerocookiepc-headline">PRIVACY FIRST</div>
<p>This website uses <strong>ZeroCookie.NET™</strong> to make website privacy visible.</p>
<p>The ZeroCookie Shield indicates that the site\'s most recent privacy scan found <strong>no issues requiring attention</strong>. ZeroCookie continues to monitor website technologies for changes that can affect privacy.</p>
<p><a class="zerocookiepc-privacy-link" href="%PRIVACY_URL%" target="_blank" rel="noopener noreferrer">View this site\'s Privacy Policy</a></p>
<div class="zerocookiepc-powered">
  <a href="https://zerocookie.net" target="_blank" rel="noopener noreferrer">
    <img class="zerocookiepc-logo" src="%LOGO_PATH%" alt="ZeroCookie.NET™">
    <span class="zerocookiepc-powered-caption">Privacy intelligence by <strong>ZeroCookie.NET™</strong></span>
  </a>
</div>',
		'privacy_url'  => '',
		'overlay_rgba' => 'rgba(5,12,22,0.82)',
	);
}

/*
|--------------------------------------------------------------------------
| Activation / Deactivation
|--------------------------------------------------------------------------
*/

function zerocookiepc_activate_plugin() {
	$existing = get_option(
		ZEROCOOKIEPC_OPT_NAME,
		array()
	);

	$defaults = zerocookiepc_defaults();

	if ( array() === $existing ) {
		add_option(
			ZEROCOOKIEPC_OPT_NAME,
			$defaults
		);
	} else {
		update_option(
			ZEROCOOKIEPC_OPT_NAME,
			array_merge(
				$defaults,
				(array) $existing
			)
		);
	}

	set_transient(
		'zerocookiepc_activation_redirect',
		true,
		30
	);
}

register_activation_hook(
	__FILE__,
	'zerocookiepc_activate_plugin'
);

function zerocookiepc_deactivate_plugin() {
	delete_transient(
		'zerocookiepc_remote_state'
	);
}

register_deactivation_hook(
	__FILE__,
	'zerocookiepc_deactivate_plugin'
);

/*
|--------------------------------------------------------------------------
| Website Identity
|--------------------------------------------------------------------------
*/

function zerocookiepc_get_license_domain() {
	if ( ! empty( $_SERVER['SERVER_NAME'] ) ) {
		$host = sanitize_text_field(
			wp_unslash(
				$_SERVER['SERVER_NAME']
			)
		);
	} else {
		$parsed = wp_parse_url(
			home_url()
		);

		$host = ! empty( $parsed['host'] )
			? $parsed['host']
			: 'localhost';
	}

	$host = strtolower(
		trim(
			(string) $host
		)
	);

	$host = preg_replace(
		'#^https?://#i',
		'',
		$host
	);

	$host = preg_replace(
		'#^www\.#i',
		'',
		$host
	);

	$host = preg_replace(
		'#/+$#',
		'',
		$host
	);

	return $host;
}

/*
|--------------------------------------------------------------------------
| Privacy Policy
|--------------------------------------------------------------------------
*/

function zerocookiepc_privacy_url() {
	$opts = get_option(
		ZEROCOOKIEPC_OPT_NAME,
		zerocookiepc_defaults()
	);

	if ( ! empty( $opts['privacy_url'] ) ) {
		return esc_url(
			$opts['privacy_url']
		);
	}

	if ( function_exists( 'get_privacy_policy_url' ) ) {
		$url = get_privacy_policy_url();

		if ( ! empty( $url ) ) {
			return esc_url( $url );
		}
	}

	$pid = (int) get_option(
		'wp_page_for_privacy_policy'
	);

	if ( $pid > 0 ) {
		$permalink = get_permalink(
			$pid
		);

		if ( ! empty( $permalink ) ) {
			return esc_url(
				$permalink
			);
		}
	}

	return esc_url(
		home_url(
			'/privacy-policy/'
		)
	);
}

/*
|--------------------------------------------------------------------------
| Shield State
|--------------------------------------------------------------------------
*/

function zerocookiepc_scan_status_is_clean( $status ) {
	$status = strtolower(
		trim(
			(string) $status
		)
	);

	return in_array(
		$status,
		array(
			'pass',
			'passing',
			'clean',
		),
		true
	);
}

function zerocookiepc_should_render_shield() {
	return zerocookiepc_scan_status_is_clean(
		zerocookiepc_get_scan_status( true )
	);
}

/*
|--------------------------------------------------------------------------
| Activation Redirect
|--------------------------------------------------------------------------
*/

function zerocookiepc_maybe_redirect_after_activation() {
	if (
		! is_admin() ||
		! current_user_can( 'manage_options' )
	) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['activate-multi'] ) ) {
		return;
	}

	if (
		get_transient(
			'zerocookiepc_activation_redirect'
		)
	) {
		delete_transient(
			'zerocookiepc_activation_redirect'
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (
			isset( $_GET['page'] ) &&
			'zerocookiepc-plugin' ===
				sanitize_text_field(
					wp_unslash(
						$_GET['page']
					)
				)
		) {
			return;
		}

		wp_safe_redirect(
			admin_url(
				'admin.php?page=zerocookiepc-plugin'
			)
		);

		exit;
	}
}

add_action(
	'admin_init',
	'zerocookiepc_maybe_redirect_after_activation'
);