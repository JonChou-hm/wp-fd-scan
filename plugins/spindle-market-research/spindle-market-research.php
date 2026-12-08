<?php
/**
 * Plugin Name:       Spindle Market Research Hub
 * Description:       An enterprise-grade financial dashboard and market analysis platform. Seamlessly integrate live NGX market data, TradingView advanced charts, and Chart.js analytics into WordPress. Features include real-time stock screeners, top gainers/losers, dividend tracking, and macroeconomic indicators. Built for financial analysts, brokers, and investment platforms.
 * Plugin URI:        https://github.com/adedayospindles/spindle-market-research
 * Version:           1.8.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Adedayo Agboola & ASA Solutions Limited
 * Author URI:        https://github.com/adedayospindles
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       spindle-market-research
 */


if ( ! defined( 'WPINC' ) ) {
	die; // Halt execution if accessed directly.
}

// Define absolute pathing constants
define( 'CBAH_VERSION', '1.8.5' );
define( 'CBAH_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'CBAH_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

/**
 * Returns a cache-busting version string for a plugin asset.
 *
 * Uses the asset file's own modification time rather than the static
 * CBAH_VERSION constant, so a browser (or any intermediate cache) is
 * guaranteed to fetch the current file the moment its content actually
 * changes on disk — including when CBAH_VERSION itself is deliberately
 * left unchanged across a maintenance-pass style update. Falls back to
 * CBAH_VERSION only if the file cannot be found (e.g. a symlink issue on
 * an unusual hosting setup), so an enqueue can never fail outright.
 *
 * @param string $relative_path Asset path relative to the plugin root,
 *                               e.g. 'admin/js/cbah-acf-admin.js'.
 * @return string Version string to pass as the wp_enqueue_* $ver argument.
 */
function cbah_asset_version( $relative_path ) {
	$full_path = CBAH_PLUGIN_PATH . ltrim( $relative_path, '/' );
	$mtime     = file_exists( $full_path ) ? filemtime( $full_path ) : false;

	return $mtime ? CBAH_VERSION . '.' . $mtime : CBAH_VERSION;
}

/**
 * Determine whether Advanced Custom Fields PRO is active.
 *
 * ACF PRO is optional.
 *
 * @return bool True when the ACF PRO plugin is active.
 */
function cbah_is_acf_pro_active() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	return is_plugin_active( 'advanced-custom-fields-pro/acf.php' ) || ( is_multisite() && is_plugin_active_for_network( 'advanced-custom-fields-pro/acf.php' ) );
}

/**
 * Determine whether the plugin's full ACF PRO data layer is available.
 *
 * Centralizes the two-part dependency check (ACF PRO active AND the
 * get_field() function loaded) used throughout the plugin, so call sites
 * do not each repeat the same pair of conditions.
 *
 * @return bool True when it is safe to call get_field() and related
 *              ACF PRO functions.
 */
function cbah_acf_pro_ready() {
	return cbah_is_acf_pro_active() && function_exists( 'get_field' );
}

/**
 * Read the original ACF post-meta storage when ACF PRO is not installed.
 * Public reads remain independent of ACF PRO; the native editor handles writes.
 * The storage remains unchanged so reactivating ACF does not require migration.
 *
 * @param string $field Field name.
 * @param int    $post_id Record ID.
 * @return mixed Field value, repeater rows, or false.
 */
function cbah_get_field( $field, $post_id ) {
	// Legacy Fixed Income is no longer registered as an editable ACF field.
	// Read its original repeater metadata directly even when ACF PRO is enabled.
	if ( cbah_acf_pro_ready() && 'fixed_income' !== $field ) {
		$acf_value = get_field( $field, $post_id );
		if ( false !== $acf_value && null !== $acf_value && array() !== $acf_value ) {
			return $acf_value;
		}
		// Older ACF field-key references can return an empty array even when
		// indexed repeater metadata survives. Fall through to the raw reader.
	}

	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return false;
	}
	// Derive the native repeater map from the same field definitions used by
	// the editor. Hard-coded maps drift when Sector/Macro fields evolve.
	static $repeaters = null;
	if ( null === $repeaters ) {
		$repeaters = array( 'fixed_income' => array( 'fi_type', 'tenor', 'action_link', 'legacy_sync_id' ) );
		$schema_file = CBAH_PLUGIN_PATH . 'includes/cbah-native-schema.php';
		if ( is_readable( $schema_file ) ) {
			$schema = require $schema_file;
			foreach ( $schema as $definitions ) {
				foreach ( $definitions as $definition ) {
					if ( isset( $definition['type'], $definition['name'], $definition['sub_fields'] ) && 'repeater' === $definition['type'] ) {
						$repeaters[ $definition['name'] ] = array_column( $definition['sub_fields'], 'name' );
					}
				}
			}
		}
	}
	if ( ! isset( $repeaters[ $field ] ) ) {
		$value = get_post_meta( $post_id, $field, true );
		return '' === $value ? false : $value;
	}
	$raw_count = get_post_meta( $post_id, $field, true );
	// Preserve support for historical array-valued repeater metadata. Standard
	// ACF repeaters use an integer row count and indexed subfield meta.
	if ( is_array( $raw_count ) ) {
		return array_values( array_filter( $raw_count, 'is_array' ) );
	}
	$count = min( 2000, absint( $raw_count ) );
	$rows = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$row = array();
		foreach ( $repeaters[ $field ] as $subfield ) {
			$row[ $subfield ] = get_post_meta( $post_id, $field . '_' . $i . '_' . $subfield, true );
		}
		$rows[] = $row;
	}
	return $rows;
}

/** ACF PRO remains optional; native WordPress editors are provided when it is absent. */
// Load Class Architecture
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-admin-dashboard-data.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-admin-dashboard.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-legacy-urls.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-currency-pairs.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-post-types.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-acf-fields.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-list-renderer.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-list-rest-controller.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-list-tabs.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-public-assets.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-market-analytics.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-live-metrics.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-public-widgets.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-public-view.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-settings.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-native-field-sanitizer.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-native-strings.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-native-field-renderer.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-native-editor.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-migration.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-shortcodes-admin.php';
require_once CBAH_PLUGIN_PATH . 'includes/class-cbah-demo-content.php';

/**
 * Handle structural rewrite flush procedures upon activation windows
 */
register_activation_hook( __FILE__, function() {
	$cpts = new CBAH_Post_Types();
	$cpts->register_structures();
	flush_rewrite_rules();
	update_option( 'cbah_plugin_version', CBAH_VERSION );
});

/**
 * Run lightweight upgrade tasks that are not triggered by plugin activation.
 * WordPress does not run activation hooks during a normal plugin update, so
 * version-gated upgrade work belongs on a regular runtime hook.
 *
 * @return void
 */
function cbah_maybe_run_upgrade_tasks() {
	$installed_version = get_option( 'cbah_plugin_version', '' );

	if ( version_compare( $installed_version, CBAH_VERSION, '>=' ) ) {
		return;
	}

	// Custom post types/rewrite structures may have changed between releases.
	// admin_init runs after init, so the current structures are already
	// registered when the rewrite rules are flushed.
	flush_rewrite_rules();
	update_option( 'cbah_plugin_version', CBAH_VERSION );
}
add_action( 'admin_init', 'cbah_maybe_run_upgrade_tasks' );

/**
 * Initialize Modular Objects
 */
function cbah_run_spindle_market_research_hub() {
	new CBAH_Settings();
	// 1. Core Post Types Engine
	$post_types = new CBAH_Post_Types();
	add_action( 'init', array( $post_types, 'register_structures' ) );
	new CBAH_Legacy_Urls();
	new CBAH_Admin_Dashboard();

	// Programmatic ACF Pro Meta Definitions Engine
	$acf_fields = new CBAH_ACF_Fields();
	new CBAH_Native_Editor();
	new CBAH_Migration();
	new CBAH_Shortcodes_Admin();
	new CBAH_Demo_Content();
	add_action( 'acf/init', array( $acf_fields, 'register_local_field_groups' ) );

	// One-time, additive migration of legacy Fixed Income repeater rows into
	// individual cbah_fixed_income posts. Runs after 'init' has registered
	// the post type and fields, and is a no-op once already migrated.
	// Old unbounded admin-init migration is intentionally disabled; see CBAH_Migration.
	// Backfill stable row-to-instrument links for sites that already completed
	// the original migration before legacy synchronization was added.
	// Old unbounded deduplication/backfill is intentionally disabled to protect data.

	// Frontend Output Engine (Shortcodes, Assets, Script Injectors)
	$list_tabs   = new CBAH_List_Tabs();
	$public_view = new CBAH_Public_View( $list_tabs );

	// The dashboard renderer is responsible for enqueueing its own frontend
	// assets. This keeps the plugin modular and prevents the dashboard JS/CSS
	// from being loaded globally on unrelated pages.

	add_shortcode( 'market_research_dashboard', array( $public_view, 'render_dashboard' ) );
	add_shortcode( 'market_research_home_snapshot', array( $public_view, 'render_homepage_snapshot' ) );
	add_shortcode( 'market_research_price_ticker', array( $public_view, 'render_market_ticker' ) );

	// Live metrics are served through the WordPress REST API.
	// The legacy AJAX action remains registered only for backward compatibility;
	// its handler is cached and throttled, and the frontend no longer polls it.
	add_action( 'wp_ajax_cbah_get_live_metrics', array( $public_view, 'handle_ajax_data_request' ) );
	add_action( 'wp_ajax_nopriv_cbah_get_live_metrics', array( $public_view, 'handle_ajax_data_request' ) );
}
cbah_run_spindle_market_research_hub();