<?php
/**
 * Plugin Name:          LS-WebStudio Product Optimizer for WooCommerce
 * Description:          Free product checkup for WooCommerce. Finds missing prices, missing images, thin descriptions, short titles, and images without alt text, and suggests fixes based only on data already in your store. Runs on your own server and never changes anything without your approval.
 * Version:              1.2.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               LS-WebStudio
 * Author URI:           https://ls-webstudio.co.il/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          ls-webstudio-product-optimizer
 * WC requires at least: 8.0
 * WC tested up to:      11.1
 *
 * @package AddPlug_CRO
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plugin version. */
define( 'ADDPLUG_CRO_VERSION', '1.2.0' );

/** Absolute path to the plugin directory, with trailing slash. */
define( 'ADDPLUG_CRO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/** URL to the plugin directory, with trailing slash. */
define( 'ADDPLUG_CRO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/** Main plugin file. */
define( 'ADDPLUG_CRO_PLUGIN_FILE', __FILE__ );

/** Name of the custom suggestions table (without $wpdb prefix). */
define( 'ADDPLUG_CRO_TABLE', 'addplug_suggestions' );

/** Name of the weekly WP-Cron hook. WordPress has a built in 'weekly' interval. */
define( 'ADDPLUG_CRO_CRON_HOOK', 'addplug_cro_weekly_analyze' );

/** Text domain, also the plugin's slug on WordPress.org. */
define( 'ADDPLUG_CRO_SLUG', 'ls-webstudio-product-optimizer' );

/**
 * Check whether WooCommerce is active, including network activation.
 *
 * @return bool
 */
function addplug_cro_is_woocommerce_active() {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- 'active_plugins' is WordPress core's own filter, not a custom hook we're defining.
	if ( in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) ), true ) ) {
		return true;
	}

	if ( is_multisite() ) {
		$plugins = get_site_option( 'active_sitewide_plugins', array() );
		if ( isset( $plugins['woocommerce/woocommerce.php'] ) ) {
			return true;
		}
	}

	return class_exists( 'WooCommerce' );
}

/**
 * Admin notice shown when WooCommerce is missing or inactive.
 */
function addplug_cro_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p><?php esc_html_e( 'LS-WebStudio Optimizer needs WooCommerce to be installed and active.', 'ls-webstudio-product-optimizer' ); ?></p>
	</div>
	<?php
}

/**
 * Bootstrap the plugin: include files and hook everything up.
 * Runs only once we know WooCommerce is active.
 */
function addplug_cro_bootstrap() {
	require_once ADDPLUG_CRO_PLUGIN_DIR . 'includes/class-data-collector.php';
	require_once ADDPLUG_CRO_PLUGIN_DIR . 'includes/class-analyzer.php';
	require_once ADDPLUG_CRO_PLUGIN_DIR . 'includes/class-scheduler.php';
	require_once ADDPLUG_CRO_PLUGIN_DIR . 'includes/class-admin-page.php';

	AddPlug_CRO_Scheduler::instance();
	AddPlug_CRO_Admin_Page::instance();
}

/**
 * Plugin init: bail gracefully with an admin notice if WooCommerce is missing.
 */
function addplug_cro_init() {
	if ( ! addplug_cro_is_woocommerce_active() ) {
		add_action( 'admin_notices', 'addplug_cro_woocommerce_missing_notice' );
		return;
	}

	addplug_cro_bootstrap();
}
add_action( 'plugins_loaded', 'addplug_cro_init' );

/**
 * Declare compatibility with WooCommerce features. The plugin never reads or
 * writes orders, so it is safe with High Performance Order Storage (custom
 * order tables), and it adds nothing to the cart or checkout, so it is safe
 * with the Cart and Checkout blocks.
 */
function addplug_cro_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ADDPLUG_CRO_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ADDPLUG_CRO_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'addplug_cro_declare_wc_compatibility' );

/**
 * Create or update the custom suggestions table. dbDelta() compares this
 * definition with the live table, so calling it again on an existing install
 * is safe and only applies what changed.
 */
function addplug_cro_install_table() {
	global $wpdb;

	$table_name      = $wpdb->prefix . ADDPLUG_CRO_TABLE;
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table_name} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		product_id BIGINT UNSIGNED NOT NULL,
		type VARCHAR(50) NOT NULL,
		title TEXT NOT NULL,
		reasoning TEXT NULL,
		current_value LONGTEXT NULL,
		proposed_value LONGTEXT NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'pending',
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY product_id (product_id),
		KEY status (status)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Activation hook: create the custom suggestions table and schedule the
 * weekly cron event. Runs even if WooCommerce is not yet detected as active
 * (for example during network activation), since the table is harmless on
 * its own and the analysis cron simply finds no products to work with yet.
 *
 * The database version option is deliberately not set here, so the upgrade
 * routine below still runs once on the next request.
 */
function addplug_cro_activate() {
	addplug_cro_install_table();

	if ( class_exists( 'AddPlug_CRO_Scheduler' ) ) {
		AddPlug_CRO_Scheduler::schedule_event();
	} elseif ( ! wp_next_scheduled( ADDPLUG_CRO_CRON_HOOK ) ) {
		wp_schedule_event( time(), 'weekly', ADDPLUG_CRO_CRON_HOOK );
	}
}
register_activation_hook( ADDPLUG_CRO_PLUGIN_FILE, 'addplug_cro_activate' );

/**
 * One time upgrade routine, run on the first request after the plugin files
 * change. Updates from WordPress.org do not fire the activation hook, so this
 * is where the table is refreshed and old suggestions are replaced.
 */
function addplug_cro_maybe_upgrade() {
	if ( ! addplug_cro_is_woocommerce_active() || ! class_exists( 'AddPlug_CRO_Scheduler' ) ) {
		return;
	}

	$installed = (string) get_option( 'addplug_cro_db_version', '0' );

	if ( ! version_compare( $installed, ADDPLUG_CRO_VERSION, '<' ) ) {
		return;
	}

	global $wpdb;

	$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

	addplug_cro_install_table();

	// Pending rows from older versions use the old wording and rules, so they
	// are removed and rebuilt by an immediate rescan. Applied, dismissed and
	// undone rows stay, so history and Undo keep working.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->delete( $table, array( 'status' => 'pending' ), array( '%s' ) );

	// Version 1.2.0 rebuilt the title and price checks: titles are now only
	// extended with the product's own attributes, and prices are compared
	// within their category. A title or price suggestion dismissed or undone
	// under the old rules should not block the new, more accurate one.
	if ( version_compare( $installed, '1.2.0', '<' ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = %s WHERE type IN ( %s, %s ) AND status IN ( %s, %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'resolved',
				'title_rewrite',
				'price_anomaly',
				'dismissed',
				'undone'
			)
		);
	}

	update_option( 'addplug_cro_db_version', ADDPLUG_CRO_VERSION );

	AddPlug_CRO_Scheduler::schedule_event();
	addplug_cro_queue_scan();
}
add_action( 'plugins_loaded', 'addplug_cro_maybe_upgrade', 20 );

/**
 * Queue a scan on the next request. WordPress ignores a duplicate request
 * made within ten minutes of an identical one, so calling this several
 * times in a row queues a single scan.
 */
function addplug_cro_queue_scan() {
	wp_schedule_single_event( time(), ADDPLUG_CRO_CRON_HOOK );
}

/**
 * Suggestion text is written when a scan runs, in the store's language at
 * that moment. When a translation of this plugin is installed or updated, a
 * scan is queued so the suggestions waiting for review switch to it.
 *
 * @param WP_Upgrader $upgrader   Upgrader instance (unused).
 * @param array       $hook_extra Details about the completed update.
 */
function addplug_cro_rescan_after_translation_update( $upgrader, $hook_extra ) {
	if ( ! is_array( $hook_extra ) || ! isset( $hook_extra['type'], $hook_extra['translations'] ) || 'translation' !== $hook_extra['type'] ) {
		return;
	}

	foreach ( (array) $hook_extra['translations'] as $translation ) {
		if ( is_array( $translation ) && isset( $translation['type'], $translation['slug'] ) && 'plugin' === $translation['type'] && ADDPLUG_CRO_SLUG === $translation['slug'] ) {
			addplug_cro_queue_scan();
			return;
		}
	}
}
add_action( 'upgrader_process_complete', 'addplug_cro_rescan_after_translation_update', 10, 2 );

// When the site language changes, rewrite waiting suggestions in the new language.
add_action( 'add_option_WPLANG', 'addplug_cro_queue_scan', 10, 0 );
add_action( 'update_option_WPLANG', 'addplug_cro_queue_scan', 10, 0 );

/**
 * Deactivation hook: clear the scheduled cron event. The suggestions table
 * and its data are intentionally left in place so re-activating the plugin
 * does not lose suggestion history. Deleting the plugin removes them, see
 * uninstall.php.
 */
function addplug_cro_deactivate() {
	$timestamp = wp_next_scheduled( ADDPLUG_CRO_CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, ADDPLUG_CRO_CRON_HOOK );
	}
	wp_clear_scheduled_hook( ADDPLUG_CRO_CRON_HOOK );
}
register_deactivation_hook( ADDPLUG_CRO_PLUGIN_FILE, 'addplug_cro_deactivate' );
