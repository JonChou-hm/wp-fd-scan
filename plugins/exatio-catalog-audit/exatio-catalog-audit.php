<?php
/**
 * Plugin Name: Exatio Catalog Audit
 * Plugin URI: https://exatio.com.pl/exatio-catalog-audit-pro/
 * Description: Audit-first quality scanner for WooCommerce catalogs.
 * Version: 0.1.0
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * WC requires at least: 7.9
 * WC tested up to: 10.7.0
 * Author: Exatio
 * Author URI: https://exatio.com.pl
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: exatio-catalog-audit
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EXATIO_CATALOG_AUDIT_VERSION', '0.1.0' );
define( 'EXATIO_CATALOG_AUDIT_DB_VERSION', '1.1.0' );
define( 'EXATIO_CATALOG_AUDIT_SLUG', 'exatio-catalog-audit' );
define( 'EXATIO_CATALOG_AUDIT_FILE', __FILE__ );
define( 'EXATIO_CATALOG_AUDIT_BASENAME', plugin_basename( __FILE__ ) );
define( 'EXATIO_CATALOG_AUDIT_PATH', plugin_dir_path( __FILE__ ) );
define( 'EXATIO_CATALOG_AUDIT_URL', plugin_dir_url( __FILE__ ) );
define( 'EXATIO_CATALOG_AUDIT_PLUGIN_URI', 'https://exatio.com.pl/exatio-catalog-audit/' );
define( 'EXATIO_CATALOG_AUDIT_RUNS_TABLE', 'exatio_ca_runs' );
define( 'EXATIO_CATALOG_AUDIT_ISSUES_TABLE', 'exatio_ca_issues' );
define( 'EXATIO_CATALOG_AUDIT_ISSUE_ITEMS_TABLE', 'exatio_ca_issue_items' );
define( 'EXATIO_CATALOG_AUDIT_DB_VERSION_OPTION', 'exatio_catalog_audit_db_version' );
define( 'EXATIO_CATALOG_AUDIT_ACTIVE_RUN_OPTION', 'exatio_catalog_audit_active_run_id' );
define( 'EXATIO_CATALOG_AUDIT_SETTINGS_OPTION', 'exatio_catalog_audit_settings' );
define( 'EXATIO_CATALOG_AUDIT_DEFAULT_BATCH_SIZE', 200 );

require_once EXATIO_CATALOG_AUDIT_PATH . 'includes/class-exatio-catalog-audit.php';

register_activation_hook( __FILE__, array( 'Exatio_Catalog_Audit', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Exatio_Catalog_Audit', 'deactivate' ) );

/**
 * Declares WooCommerce feature compatibility.
 */
function exatio_catalog_audit_declare_wc_compatibility() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
}
add_action( 'before_woocommerce_init', 'exatio_catalog_audit_declare_wc_compatibility' );

/**
 * Boots plugin scaffolding.
 */
function exatio_catalog_audit_bootstrap() {
	$plugin = new Exatio_Catalog_Audit();
	$plugin->run();
}
add_action( 'plugins_loaded', 'exatio_catalog_audit_bootstrap' );
