<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storzen — Uninstall handler.
 *
 * Fired when the plugin is deleted from WordPress admin (Plugins → Delete).
 * Removes ALL options created by Storzen so no orphaned data is left in the
 * wp_options table. Deactivation does NOT run this file; only a full delete does.
 *
 * WordPress.org review requirement:
 *   "The plugin must clean up after itself. If the plugin creates options,
 *    posts, or custom tables, these must be removed on uninstall."
 *
 * What is removed:
 *  • All pk_storzen_* option keys  (admin panel / widget toggle settings)
 *  • All storzen_* option keys     (module settings)
 *  • Storzen user-meta keys        (review-notice dismiss flag, dark-mode pref)
 *  • Storzen scheduled cron events (copurchase matrix rebuild)
 *
 * What is NOT removed (intentional):
 *  • User wishlist data stored in user_meta (user-generated content — their data)
 *  • WooCommerce orders / products — Storzen never owns these
 *  • License key — removed separately on license deactivation (if Pro)
 *
 * @package storzen
 * @since   1.2.0
 */

// WordPress uninstall guard — must be present.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// ── Remove all Storzen options ────────────────────────────────────────────────

/**
 * Option keys registered by the admin panel (pk_storzen_* prefix).
 * Keep this list in sync with the tab keys used in inc/admin-panel.php.
 */
$storzen_panel_options = array(
	// Widget tab option keys (stored by the framework as pk_storzen_widgets_*)
	'pk_storzen_widgets_shop',
	'pk_storzen_widgets_shop_details',
	'pk_storzen_widgets_cart',
	'pk_storzen_widgets_checkout',
	'pk_storzen_widgets_thankyou',
	'pk_storzen_widgets_my_account',
	'pk_storzen_widgets_landing',

	// Module settings saved by the modules panel
	'pk_storzen_modules',
	'pk_storzen_modules_settings',

	// Global / misc panel keys
	'pk_storzen_global',
	'pk_storzen_settings',
	'pk_storzen_license',
);

foreach ( $storzen_panel_options as $storzen_key ) {
	delete_option( $storzen_key );
}

// Remove any scheduled event left behind by older versions.
wp_clear_scheduled_hook( 'storzen_license_check' );

// ── Remove storzen_* prefixed options (module settings) ──────────────────────

global $wpdb;

// Fetch and delete all options whose name starts with 'storzen_'.
// Use $wpdb->prepare() with esc_like() so the LIKE pattern is properly escaped.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall routine: no caching needed; this runs once on plugin deletion.
$storzen_option_names = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'storzen_' ) . '%'
	)
);

if ( ! empty( $storzen_option_names ) ) {
	foreach ( $storzen_option_names as $storzen_option_name ) {
		delete_option( sanitize_key( $storzen_option_name ) );
	}
}

// ── Remove user meta ──────────────────────────────────────────────────────────

/**
 * Meta keys stored per-user.
 * We delete in bulk using $wpdb to avoid loading every user.
 *
 * Keys:
 *   _storzen_review_notice_dismissed  — "don't show again" flag for the review CTA
 *   _storzen_dark_mode                — admin dark mode user preference
 */
$storzen_user_meta_keys = array(
	'_storzen_review_notice_dismissed',
	'_storzen_dark_mode',
	'tgmpa_dismissed_notice_storzen', // Dismissed-notice flag from versions that bundled TGM Plugin Activation.
);

foreach ( $storzen_user_meta_keys as $storzen_meta_key ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => $storzen_meta_key ), array( '%s' ) );
}

// ── Clear scheduled cron events ───────────────────────────────────────────────

$storzen_cron_hooks = array(
	'storzen_rebuild_recommendations', // Co-purchase matrix rebuild (v2.0+)
	'storzen_weekly_cleanup',
);

foreach ( $storzen_cron_hooks as $storzen_hook ) {
	$storzen_timestamp = wp_next_scheduled( $storzen_hook );
	if ( $storzen_timestamp ) {
		wp_unschedule_event( $storzen_timestamp, $storzen_hook );
	}
	wp_clear_scheduled_hook( $storzen_hook );
}

// ── Back in Stock: drop subscriber table + clean cron ────────────────────────

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'storzen_bis_subscribers' );

delete_option( 'storzen_bis_db_ver' );

wp_clear_scheduled_hook( 'storzen_bis_send_notifications' );

// ── Multisite: repeat for every blog ─────────────────────────────────────────

if ( is_multisite() ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$storzen_blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );

	foreach ( $storzen_blog_ids as $storzen_blog_id ) {
		switch_to_blog( (int) $storzen_blog_id );

		foreach ( $storzen_panel_options as $storzen_key ) {
			delete_option( $storzen_key );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$storzen_site_option_names = $wpdb->get_col(
			$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( 'storzen_' ) . '%'
				)
		);
		foreach ( $storzen_site_option_names as $storzen_site_option_name ) {
			delete_option( sanitize_key( $storzen_site_option_name ) );
		}

		// BIS table for this blog.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'storzen_bis_subscribers' );
		delete_option( 'storzen_bis_db_ver' );
		wp_clear_scheduled_hook( 'storzen_bis_send_notifications' );

		restore_current_blog();
	}
}
