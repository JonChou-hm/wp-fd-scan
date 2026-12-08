<?php
/**
 * Uninstall: remove everything the plugin stores.
 *
 * WordPress runs this file alone, on "Delete" from the Plugins screen, after
 * the plugin has been deactivated. Nothing of the plugin is loaded here on
 * purpose: the table list below is a copy of LFLISTER_DB::TABLES so this file
 * never boots the plugin to know what to remove.
 *
 * It removes the tables (OAuth tokens included), every lflister_* option,
 * user meta, transients, capabilities, scheduled events, and the product meta
 * that points into the dropped tables. The eBay identity written on WooCommerce
 * orders and products stays, see step 4.
 *
 * On a network every step but the user meta (one table for the whole network)
 * runs on every site: deleted from Network Admin, a sub-site would otherwise
 * keep its tables, OAuth tokens included, and its scheduled events.
 *
 * @package LFLISTER_Plugin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$lflister_uninstall_site = static function () {
	global $wpdb;

	// 1. Tables. Same keys as LFLISTER_DB::TABLES, prefixed like LFLISTER_DB::table().
	$lflister_tables = array(
		'lflister_templates', 'lflister_template_products', 'lflister_listings', 'lflister_import_queue', 'lflister_sync_log',
		'lflister_categories', 'lflister_sites', 'lflister_accounts', 'lflister_category_aspects', 'lflister_category_map',
		'lflister_price_rules', 'lflister_stock_reservations', 'lflister_shipping_services',
		'lflister_schema_version', 'lflister_messages', 'lflister_orders', 'lflister_shipping',
		'lflister_jobs', 'lflister_transactions', 'lflister_stocks_log', 'lflister_api_log',
		'lflister_time_calibration',
	);
	foreach ( $lflister_tables as $lflister_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $lflister_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- fixed names from the list above.
	}

	// 2. Options: every lflister_* row, the _lflister_* mutation locks, and the transients
	//    stored under our prefix (with their timeouts). A LIKE with esc_like
	//    escapes the underscore, so nothing outside our prefix can match.
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is a core table name from $wpdb; every pattern is bound by prepare().
	$lflister_option_patterns = array(
		$wpdb->esc_like( 'lflister_' ) . '%',
		$wpdb->esc_like( '_lflister_' ) . '%',
		$wpdb->esc_like( '_transient_lflister_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_lflister_' ) . '%',
		$wpdb->esc_like( '_site_transient_lflister_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_lflister_' ) . '%',
	);
	foreach ( $lflister_option_patterns as $lflister_pattern ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $lflister_pattern ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall sweep by prefix, prepared; no WordPress API deletes by pattern.
	}
	// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
	// A raw DELETE bypasses the options cache, so drop the aggregate row.
	wp_cache_delete( 'alloptions', 'options' );

	// 3. Capabilities granted by LFLISTER_Capabilities, on every role that carries them.
	$lflister_caps = array(
		'manage_lflister', 'lflister_edit_listings', 'lflister_sync_listings', 'lflister_connect_account',
		'lflister_manage_orders', 'lflister_manage_messages', 'lflister_manage_settings',
	);
	$lflister_roles = wp_roles();
	if ( $lflister_roles instanceof WP_Roles ) {
		foreach ( array_keys( $lflister_roles->roles ) as $lflister_role_name ) {
			$lflister_role = get_role( $lflister_role_name );
			if ( ! $lflister_role ) {
				continue;
			}
			foreach ( $lflister_caps as $lflister_cap ) {
				if ( $lflister_role->has_cap( $lflister_cap ) ) {
					$lflister_role->remove_cap( $lflister_cap );
				}
			}
		}
	}

	// 4. Product meta.
	//    Removed: every _lflister_* key that points into a dropped table or records the
	//    plugin's own progress (template ids, listing status, import phases). A
	//    template id left on a product would, after a reinstall, attach that
	//    product to whichever new template takes the same id.
	//    Kept: the eBay identity of a WooCommerce order or product. It is part of
	//    the merchant's order record (buyer, tracking), and it is what stops a
	//    later import from creating the same order or product a second time.
	//    Orders carry no other key of ours.
	//    delete_metadata() with $delete_all clears the key on every post and
	//    invalidates the meta cache of each one, which a raw DELETE would not.
	$lflister_kept_meta = array(
		'_lflister_ebay_item_id', '_lflister_ebay_variation_key', '_lflister_ebay_order_id', '_lflister_imported_from_ebay',
		'_lflister_account_id', '_lflister_ebay_account_id', '_lflister_ebay_buyer', '_lflister_carrier', '_lflister_tracking',
	);
	$lflister_meta_keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_lflister_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall sweep by prefix, prepared; no WordPress API deletes by pattern.
	foreach ( array_diff( $lflister_meta_keys, $lflister_kept_meta ) as $lflister_meta_key ) {
		delete_metadata( 'post', 0, $lflister_meta_key, '', true );
	}

	// 5. Cron: deactivation already clears the hooks, but a deleted plugin that was
	//    never deactivated cleanly must not leave them behind either.
	//    wp_unschedule_hook() removes every event of the hook whatever its
	//    arguments; the stock retry and the sample import are scheduled with some.
	foreach ( array( 'lflister_cron_sync', 'lflister_template_trash_cron', 'lflister_api_log_cron', 'lflister_token_refresh_cron', 'lflister_cron_inventory_check', 'lflister_retry_stock_push', 'lflister_onboarding_sample_import' ) as $lflister_hook ) {
		wp_unschedule_hook( $lflister_hook );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $lflister_site_id ) {
		switch_to_blog( (int) $lflister_site_id );
		$lflister_uninstall_site();
		restore_current_blog();
	}
	// Site transients live in sitemeta on a network.
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is a core table name from $wpdb; every pattern is bound by prepare().
	foreach ( array( '_site_transient_lflister_', '_site_transient_timeout_lflister_' ) as $lflister_site_prefix ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $lflister_site_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall sweep by prefix, prepared; no WordPress API deletes by pattern.
	}
	// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
} else {
	$lflister_uninstall_site();
}

// 6. User meta: dashboard widgets, saved reports, onboarding state, preferences.
//    One usermeta table for the whole network: swept once, after the sites.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is a core table name from $wpdb; every pattern is bound by prepare().
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'lflister_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall sweep by prefix, prepared; no WordPress API deletes by pattern.
// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
