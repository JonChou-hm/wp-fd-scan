<?php
/**
 * Plugin Name:       NXT Affiliate
 * Plugin URI:        https://nxtwebsite.com/wordpress/nxt-affiliate
 * Description:       Affiliate program plugin for WordPress and WooCommerce with registration, referral codes, coupon tracking, commissions, payouts, and affiliate portal.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            NXTWEBSITE
 * Author URI:        https://nxtwebsite.com/
 * Text Domain:       nxt-affiliate
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NXTAF_VERSION', '1.0.1' );
define( 'NXTAF_DB_VERSION', '1.0.0' );
define( 'NXTAF_FILE', __FILE__ );
define( 'NXTAF_BASENAME', plugin_basename( __FILE__ ) );
define( 'NXTAF_PATH', plugin_dir_path( __FILE__ ) );
define( 'NXTAF_URL', plugin_dir_url( __FILE__ ) );

require_once NXTAF_PATH . 'includes/bootstrap/class-nxtaf-autoloader.php';

NXTAF_Autoloader::register();

register_activation_hook( NXTAF_FILE, array( 'NXTAF_Installer', 'activate' ) );
register_deactivation_hook( NXTAF_FILE, array( 'NXTAF_Installer', 'deactivate' ) );

/**
 * Detect whether the Pro add-on is active.
 *
 * This is informational only and does not change Free plugin behavior by itself.
 *
 * @return bool
 */
function nxtaf_is_pro_active() {
	$pro_plugin = 'nxt-affiliate-pro/nxt-affiliate-pro.php';

	$active_plugins = get_option( 'active_plugins', array() );
	$active_plugins = is_array( $active_plugins ) ? $active_plugins : array();

	if ( in_array( $pro_plugin, $active_plugins, true ) ) {
		return true;
	}

	if ( is_multisite() ) {
		$network_active = get_site_option( 'active_sitewide_plugins', array() );
		if ( is_array( $network_active ) && isset( $network_active[ $pro_plugin ] ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Get the plugin singleton instance.
 *
 * @return NXTAF_Plugin
 */
function nxtaf() {
	return NXTAF_Plugin::get_instance();
}

/**
 * Determine whether a named Affiliate feature is currently enabled.
 *
 * @param  string $feature       Feature key.
 * @param  bool   $default_value Default value before filters run.
 * @return bool
 */
function nxtaf_has_feature( $feature, $default_value = false ) {
	$feature = sanitize_key( (string) $feature );
	$allowed = (bool) apply_filters( 'nxtaf_has_feature', (bool) $default_value, $feature );

	// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Legacy public hook kept for backward compatibility with the pro add-on.
	return (bool) apply_filters( 'nxtaf/has_feature', $allowed, $feature );
}

/**
 * Run one runtime-contract query.
 *
 * @param  string $query_key Query key.
 * @param  array  $args      Query arguments.
 * @param  array  $auth      Authentication context.
 * @return array<string, mixed>
 */
function nxtaf_contract_query( $query_key, $args = array(), $auth = array() ) {
	$contract = nxtaf()->get_component( 'services', 'contract' );

	if ( ! $contract instanceof NXTAF_Runtime_Contract ) {
		return NXTAF_Response::error( __( 'The NXT Affiliate runtime contract is unavailable.', 'nxt-affiliate' ) );
	}

	return $contract->query( $query_key, $args, $auth );
}

/**
 * Run one runtime-contract command.
 *
 * @param  string $command Command key.
 * @param  array  $payload Command payload.
 * @param  array  $auth    Authentication context.
 * @return array<string, mixed>
 */
function nxtaf_contract_command( $command, $payload = array(), $auth = array() ) {
	$contract = nxtaf()->get_component( 'services', 'contract' );

	if ( ! $contract instanceof NXTAF_Runtime_Contract ) {
		return NXTAF_Response::error( __( 'The NXT Affiliate runtime contract is unavailable.', 'nxt-affiliate' ) );
	}

	return $contract->command( $command, $payload, $auth );
}

require_once NXTAF_PATH . 'includes/bootstrap/class-nxtaf-integrity.php';

/**
 * Boot the plugin once WordPress is ready.
 *
 * @return void
 */
function nxtaf_bootstrap_plugin() {
	NXTAF_Plugin::get_instance()->run();
}

add_action( 'plugins_loaded', 'nxtaf_bootstrap_plugin' );
