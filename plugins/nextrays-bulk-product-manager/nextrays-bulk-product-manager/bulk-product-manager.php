<?php
/**
 * Plugin Name:       Nextrays Bulk Product Manager
 * Plugin URI:        https://market.nextrays.com/product/bulk-product-manager/
 * Description:       Edit WooCommerce products in a fast spreadsheet-style grid: inline editing, filters, bulk changes to all 10 editable fields, and CSV export. Free version by Nextrays.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Nextrays
 * Author URI:        https://nextrays.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nextrays-bulk-product-manager
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * Nextrays Bulk Product Manager — by Nextrays. Powered by nextrays.com
 *
 * This is the free version for the WordPress.org plugin directory. It is
 * a complete plugin on its own: no feature inside it is locked, disabled
 * or gated — including variation editing for variable products and bulk
 * editing of all 10 editable fields. Bulk Product Manager Pro (sold
 * separately) adds the remaining 12 editable fields, bulk delete,
 * duplication, CSV import, undo and change history, and custom columns.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NXTBPM_VERSION', '1.0.2' );
define( 'NXTBPM_PLUGIN_FILE', __FILE__ );
define( 'NXTBPM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'NXTBPM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'NXTBPM_TEXT_DOMAIN', 'nextrays-bulk-product-manager' );
define( 'NXTBPM_SETTINGS_OPTION', 'nxtbpm_settings' );
define( 'NXTBPM_VERSION_OPTION', 'nxtbpm_version' );

// Load every plugin file.
$nxtbpm_files = array(
	'includes/class-nxtbpm-product-service.php',
	'includes/class-nxtbpm-admin.php',
	'includes/class-nxtbpm-grid.php',
	'includes/class-nxtbpm-bulk.php',
	'includes/class-nxtbpm-csv.php',
	'includes/class-nxtbpm-tabs.php',
	'includes/class-nxtbpm-ajax.php',
);
foreach ( $nxtbpm_files as $nxtbpm_file ) {
	$nxtbpm_path = NXTBPM_PLUGIN_DIR . $nxtbpm_file;
	if ( file_exists( $nxtbpm_path ) ) {
		require_once $nxtbpm_path;
	}
}
unset( $nxtbpm_files, $nxtbpm_file, $nxtbpm_path );

/**
 * Migrate settings from v1.0.0 / v1.0.1, which stored them in the
 * bpm_settings option. Runs on activation and once per version change,
 * only when this version has no settings of its own yet: the old
 * values are copied over as-is (the admin merges them over the
 * defaults on read), and the retired bpm_settings option is then
 * deleted so no stale option is left behind.
 */
function nxtbpm_maybe_migrate_settings() {
	if ( false !== get_option( NXTBPM_SETTINGS_OPTION, false ) ) {
		return;
	}
	$old = get_option( 'bpm_settings', false );
	if ( ! is_array( $old ) || empty( $old ) ) {
		return;
	}
	if ( add_option( NXTBPM_SETTINGS_OPTION, $old ) ) {
		delete_option( 'bpm_settings' );
	}
}

/**
 * Activation: migrate settings from v1.0.0 / v1.0.1, record the
 * version, and flush rewrite rules.
 * (The free version keeps no history table — change history is a Pro
 * feature. If a previous Pro install left a history table behind, it
 * is untouched by activation and only removed by Pro's uninstaller.)
 */
function nxtbpm_activate() {
	nxtbpm_maybe_migrate_settings();
	update_option( NXTBPM_VERSION_OPTION, NXTBPM_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'nxtbpm_activate' );

/**
 * Version-gated migration: covers installs where the activation hook
 * does not run (e.g. the plugin updated from the directory, which
 * replaces files without re-activating). The function itself is a
 * no-op once this version has settings, so this costs one cached
 * option read per request.
 */
function nxtbpm_maybe_migrate_on_load() {
	if ( NXTBPM_VERSION !== get_option( NXTBPM_VERSION_OPTION, false ) ) {
		nxtbpm_maybe_migrate_settings();
		update_option( NXTBPM_VERSION_OPTION, NXTBPM_VERSION );
	}
}
add_action( 'plugins_loaded', 'nxtbpm_maybe_migrate_on_load', 1 );

/**
 * Deactivation: flush rewrite rules.
 */
function nxtbpm_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'nxtbpm_deactivate' );

/**
 * Bootstrap the plugin once all plugins are loaded.
 *
 * Core modules are instantiated here. The bulk engine, CSV, bulk AJAX
 * and tabs modules bootstrap themselves: either they self-instantiate
 * at the bottom of their file, or they expose a static init() method,
 * which is called here when present.
 */
function nxtbpm_init() {
	if ( class_exists( 'NXTBPM_Product_Service' ) && method_exists( 'NXTBPM_Product_Service', 'init' ) ) {
		NXTBPM_Product_Service::init();
	}
	if ( class_exists( 'NXTBPM_Admin' ) ) {
		new NXTBPM_Admin();
	}
	if ( class_exists( 'NXTBPM_Grid' ) ) {
		new NXTBPM_Grid();
	}

	// A2 modules: static init() when provided, otherwise the module
	// file is responsible for its own bootstrapping.
	foreach ( array( 'NXTBPM_Bulk', 'NXTBPM_CSV', 'NXTBPM_Ajax', 'NXTBPM_Tabs' ) as $nxtbpm_class ) {
		if ( class_exists( $nxtbpm_class ) && method_exists( $nxtbpm_class, 'init' ) ) {
			call_user_func( array( $nxtbpm_class, 'init' ) );
		}
	}
}
add_action( 'plugins_loaded', 'nxtbpm_init' );

/**
 * Declare compatibility with WooCommerce HPOS (custom order tables).
 * This plugin only reads/writes products through WC CRUD and never
 * touches orders, so it is fully compatible — the declaration stops
 * WooCommerce showing an "incompatible plugin" notice on HPOS stores.
 */
function nxtbpm_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'nxtbpm_declare_wc_compatibility' );

/**
 * WooCommerce dependency check: show an admin notice when WooCommerce
 * is not active. The plugin never fatals on a missing dependency.
 */
function nxtbpm_check_woocommerce() {
	if ( class_exists( 'WooCommerce' ) ) {
		return;
	}
	add_action(
		'admin_notices',
		function () {
			?>
			<div class="notice notice-error">
				<p>
					<?php
					printf(
						/* translators: %s: plugin name. */
						esc_html__( '%s requires WooCommerce to be installed and active.', 'nextrays-bulk-product-manager' ),
						'<strong>' . esc_html__( 'Nextrays Bulk Product Manager', 'nextrays-bulk-product-manager' ) . '</strong>'
					);
					?>
				</p>
			</div>
			<?php
		}
	);
}
add_action( 'admin_init', 'nxtbpm_check_woocommerce' );
