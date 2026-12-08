<?php
/**
 * Plugin Name: Pxel Migration Toolkit for FluentCart
 * Description: Migrates products, customers, orders, coupons and subscriptions from a WooCommerce store into FluentCart. Read-only against WooCommerce — your WooCommerce store stays untouched.
 * Version:     1.1.1
 * Author:      esratpopy
 * Text Domain: pxelcode-migration-toolkit-for-fluentcart
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PXWFCM_VERSION', '1.1.1' );
define( 'PXWFCM_PATH', plugin_dir_path( __FILE__ ) );
define( 'PXWFCM_URL', plugin_dir_url( __FILE__ ) );
define( 'PXWFCM_BATCH_SIZE', apply_filters( 'pxwfcm_batch_size', 20 ) );

/**
 * Autoload / require plugin classes.
 */
require_once PXWFCM_PATH . 'includes/class-pxwfcm-helper.php';
require_once PXWFCM_PATH . 'includes/class-pxwfcm-writer.php';
require_once PXWFCM_PATH . 'includes/class-pxwfcm-preflight.php';
require_once PXWFCM_PATH . 'includes/class-pxwfcm-admin.php';
require_once PXWFCM_PATH . 'includes/class-pxwfcm-ajax.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-migrator-base.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-customer-migrator.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-product-migrator.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-order-migrator.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-coupon-migrator.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-subscription-migrator.php';
require_once PXWFCM_PATH . 'includes/migrators/class-pxwfcm-recount-migrator.php';

/**
 * Activation: create the log + ID-map tables the migrator relies on
 * to stay idempotent (re-running a step updates instead of duplicating).
 */
function pxwfcm_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset_collate = $wpdb->get_charset_collate();

	$map_table = $wpdb->prefix . 'pxwfcm_id_map';
	$sql1      = "CREATE TABLE {$map_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		entity VARCHAR(40) NOT NULL,
		source_id BIGINT UNSIGNED NOT NULL,
		target_id BIGINT UNSIGNED NOT NULL,
		extra VARCHAR(191) NULL,
		created_at DATETIME NULL,
		PRIMARY KEY (id),
		UNIQUE KEY entity_source (entity, source_id)
	) {$charset_collate};";

	$log_table = $wpdb->prefix . 'pxwfcm_log';
	$sql2      = "CREATE TABLE {$log_table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		step VARCHAR(40) NOT NULL,
		level VARCHAR(20) NOT NULL DEFAULT 'info',
		message TEXT NOT NULL,
		created_at DATETIME NULL,
		PRIMARY KEY (id),
		KEY step (step)
	) {$charset_collate};";

	dbDelta( $sql1 );
	dbDelta( $sql2 );
}
register_activation_hook( __FILE__, 'pxwfcm_activate' );

/**
 * Boot.
 */
function pxwfcm_boot() {
	if ( ! pxwfcm_dependencies_ok() ) {
		add_action( 'admin_notices', 'pxwfcm_dependency_notice' );
		return;
	}
	new PXWFCM_Admin();
	new PXWFCM_Ajax();
}
add_action( 'plugins_loaded', 'pxwfcm_boot' );

function pxwfcm_dependencies_ok() {
	$wc_ok = class_exists( 'WooCommerce' );
	$fc_ok = class_exists( 'FluentCart\App\Models\Product' ) || defined( 'FLUENT_CART_VERSION' ) || function_exists( 'FluentCartApi' );
	return $wc_ok && $fc_ok;
}

function pxwfcm_dependency_notice() {
	echo '<div class="notice notice-error"><p><strong>Store Migration Toolkit for FluentCart</strong> requires both WooCommerce and FluentCart to be installed and active.</p></div>';
}
