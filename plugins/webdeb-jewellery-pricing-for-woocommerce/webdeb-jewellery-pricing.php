<?php
/**
 * Plugin Name:          WebDeb Jewellery Pricing for WooCommerce
 * Plugin URI:           https://ajp.webdebsolutions.com/
 * Description:          Live jewellery pricing for WooCommerce — metal rate × purity × weight, making charges and GST, with a clear price breakup for customers.
 * Version:              3.2.1
 * Author:               WebDeb Solutions
 * Author URI:           https://webdebsolutions.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          webdeb-jewellery-pricing-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      9.9
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

// Guard against two copies of the plugin being active at the same time.
if ( defined( 'WDJP_VERSION' ) ) { return; }

define( 'WDJP_VERSION',         '3.2.1' );
define( 'WDJP_PLUGIN_FILE',     __FILE__ );
define( 'WDJP_PLUGIN_DIR',      plugin_dir_path( __FILE__ ) );
define( 'WDJP_PLUGIN_URL',      plugin_dir_url( __FILE__ ) );
define( 'WDJP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WDJP_SLUG',            'webdeb-jewellery-pricing-for-woocommerce' );

defined( 'WDJP_PRO_URL' )     || define( 'WDJP_PRO_URL', 'https://ajp.webdebsolutions.com/' );
defined( 'WDJP_DOCS_URL' )    || define( 'WDJP_DOCS_URL', 'https://ajp.webdebsolutions.com/#faq' );
defined( 'WDJP_SUPPORT_URL' ) || define( 'WDJP_SUPPORT_URL', 'mailto:support@webdebsolutions.com' );

require_once WDJP_PLUGIN_DIR . 'includes/functions.php';

/* ── WooCommerce feature compatibility (HPOS + Cart/Checkout blocks) ─────── */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WDJP_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WDJP_PLUGIN_FILE, true );
	}
} );

/* ── WooCommerce missing notice ─────────────────────────────────────────── */
add_action( 'admin_notices', function () {
	if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) { return; }
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'WebDeb Jewellery Pricing:', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</strong> '
		. esc_html__( 'WooCommerce must be installed and active.', 'webdeb-jewellery-pricing-for-woocommerce' )
		. '</p></div>';
} );

/* ── Bootstrap ──────────────────────────────────────────────────────────── */
add_action( 'plugins_loaded', 'wdjp_bootstrap', 20 );
function wdjp_bootstrap(): void {
	if ( ! class_exists( 'WooCommerce' ) ) { return; }

	foreach ( [
		'class-ajp-metal-manager',
		'class-ajp-stone-manager',
		'class-ajp-price-calculator',
		'class-ajp-tools',
		'class-ajp-product-fields',
		'class-ajp-frontend-table',
		'class-ajp-woocommerce-hooks',
		'class-ajp-admin-settings',
	] as $file ) {
		require_once WDJP_PLUGIN_DIR . 'includes/' . $file . '.php';
	}

	new WDJP_Tools();
	new WDJP_Product_Fields();
	new WDJP_Frontend_Table();
	new WDJP_WooCommerce_Hooks();
	new WDJP_Admin_Settings();

	wdjp_maybe_upgrade();

	/**
	 * Fires when WebDeb Jewellery Pricing is fully loaded. Add-ons hook here.
	 */
	do_action( 'wdjp_loaded' );
}

/* ── Activation / deactivation ──────────────────────────────────────────── */
register_activation_hook( __FILE__, 'wdjp_activate' );
function wdjp_activate(): void {
	wdjp_migrate_legacy_data();
	$t = (string) time();

	if ( ! get_option( 'wdjp_metals' ) ) {
		update_option( 'wdjp_metals', [
			[ 'id' => "metal_{$t}_1", 'name' => 'Gold', 'rate' => 6000, 'gst' => 3, 'updated' => time() ],
		] );
	}
	if ( ! get_option( 'wdjp_karat_purities' ) ) {
		update_option( 'wdjp_karat_purities', [ '18KT' => 75, '22KT' => 91.6 ] );
	}
	if ( ! get_option( 'wdjp_gst_slabs' ) ) {
		update_option( 'wdjp_gst_slabs', [ 3, 5, 12, 18 ] );
	}
	if ( ! get_option( 'wdjp_table_style' ) ) {
		update_option( 'wdjp_table_style', wdjp_default_table_style() );
	}
	if ( ! get_option( 'wdjp_settings' ) ) {
		update_option( 'wdjp_settings', wdjp_default_settings() );
	}
	set_transient( 'wdjp_activation_redirect', 1, 60 );
}

register_deactivation_hook( __FILE__, 'wdjp_deactivate' );
function wdjp_deactivate(): void {
	wp_clear_scheduled_hook( 'wdjp_recalc_batch' );
}

/* ── One-time upgrade routine ───────────────────────────────────────────── */
function wdjp_maybe_upgrade(): void {
	wdjp_migrate_legacy_data();

	$db_version = (string) get_option( 'wdjp_db_version', '' );
	if ( $db_version === WDJP_VERSION ) { return; }

	$settings = (array) get_option( 'wdjp_settings', [] );
	update_option( 'wdjp_settings', array_merge( wdjp_default_settings(), $settings ) );

	$metals = (array) get_option( 'wdjp_metals', [] );
	$dirty  = false;
	foreach ( $metals as &$m ) {
		if ( is_array( $m ) && empty( $m['updated'] ) ) { $m['updated'] = time(); $dirty = true; }
	}
	unset( $m );
	if ( $dirty ) { update_option( 'wdjp_metals', $metals, false ); }

	update_option( 'wdjp_db_version', WDJP_VERSION );

	if ( $db_version !== '' && class_exists( 'WDJP_Tools' ) ) {
		WDJP_Tools::schedule_recalc( 60 );
	}
}

/* ── Migration from the earlier "ajp_" data names (plugin versions before 3.2) ─ */
function wdjp_migrate_legacy_data(): void {
	if ( get_option( 'wdjp_legacy_migrated' ) ) { return; }
	update_option( 'wdjp_legacy_migrated', 1, false );

	if ( false === get_option( 'ajp_metals', false ) ) { return; } // nothing to migrate

	foreach ( [ 'metals', 'karat_purities', 'stones', 'gst_slabs', 'table_style', 'settings', 'rate_history', 'rates_version', 'last_recalc' ] as $name ) {
		$old = get_option( 'ajp_' . $name, null );
		if ( null !== $old ) {
			update_option( 'wdjp_' . $name, $old );
		}
	}

	global $wpdb;
	$keys = [ 'enabled', 'metal_id', 'karat', 'metal_weight', 'wastage_enabled', 'wastage_percent', 'stones', 'making_charge_type', 'making_charge_value', 'gst_percent', 'gst_slab' ];
	foreach ( $keys as $key ) {
		// One-time rename of this plugin's own product meta keys; no caching layer applies to a bulk rename.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->postmeta, [ 'meta_key' => '_wdjp_' . $key ], [ 'meta_key' => '_ajp_' . $key ] );
	}
	wp_cache_flush();
}
