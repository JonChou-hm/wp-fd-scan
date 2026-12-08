<?php
/**
 * Removing the plugin's data, shared by uninstall.php (free version) and Freemius's after_uninstall (Pro, which
 * ships no uninstall.php). Comparisons and products are only removed when the site enabled "Remove everything
 * when the plugin is deleted".
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

/** Removes all plugin data on the current site if the site opted in. */
function devenzi_showroom_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'devenzi_showroom_settings', array() );
	if ( empty( $settings['removeOnUninstall'] ) ) {
		return;
	}

	foreach ( array( 'devenzi_sr_layout', 'devenzi_sr_product' ) as $type ) {
		$ids = get_posts(
			array(
				'post_type'      => $type,
				// "any" would skip trashed posts.
				'post_status'    => array_keys( get_post_stati() ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}

	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'devenzi_showroom_clicks' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- own table name.
	wp_clear_scheduled_hook( 'devenzi_showroom_clicks_cleanup' );
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'devenzi_showroom_earnings' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- own table name.
	wp_clear_scheduled_hook( 'devenzi_showroom_awin_sync' );
	delete_post_meta_by_key( '_devenzi_showroom_link' );
	delete_post_meta_by_key( '_devenzi_showroom_link_offers' );
	delete_post_meta_by_key( '_devenzi_showroom_from' );
	delete_post_meta_by_key( '_devenzi_showroom_from_ref_lasso' );
	delete_post_meta_by_key( '_devenzi_showroom_from_ref_surl' );
	delete_post_meta_by_key( '_devenzi_showroom_opps_ignored' );
	delete_transient( 'devenzi_showroom_migrate_scan' );
	delete_transient( 'devenzi_showroom_migrate_failed' );
	delete_transient( 'devenzi_showroom_amazon_token' );
	delete_transient( 'devenzi_showroom_cron_nudge' );
	delete_transient( 'devenzi_showroom_helfer_signale' );
	delete_transient( 'devenzi_showroom_pages_with' );

	foreach ( array( 'devenzi_showroom_settings', 'devenzi_showroom_seeded', 'devenzi_showroom_styles', 'devenzi_showroom_amazon_api', 'devenzi_showroom_amazon_api_prev', 'devenzi_showroom_db_version', 'devenzi_showroom_click_key', 'devenzi_showroom_clicks_since', 'devenzi_showroom_clicks_cleaned', 'devenzi_showroom_amazon_sync', 'devenzi_showroom_migrated', 'devenzi_showroom_live_lists', 'devenzi_showroom_page_index', 'devenzi_showroom_earn_db_version', 'devenzi_showroom_earn_tags', 'devenzi_showroom_earn_amazon_last', 'devenzi_showroom_earn_ver', 'devenzi_showroom_awin' ) as $option ) {
		delete_option( $option );
	}

	// Short-lived studio locks and cached statistics, which include earnings.
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_devenzi_showroom_live_' ) . '%', $wpdb->esc_like( '_transient_timeout_devenzi_showroom_live_' ) . '%', $wpdb->esc_like( '_transient_devenzi_showroom_stats_' ) . '%', $wpdb->esc_like( '_transient_timeout_devenzi_showroom_stats_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- this plugin's transients.
	foreach ( $names as $option ) {
		delete_option( $option );
	}
}

// Amazon content is always removed: the Associates terms allow caching for 24 hours at most.
function devenzi_showroom_uninstall_amazon_data() {
	global $wpdb;
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'devenzi_showroom_list_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the cached searches of the live lists.
	foreach ( $names as $option ) {
		delete_option( $option );
	}
	delete_post_meta_by_key( '_devenzi_showroom_live' );
}

// Helper data stays while another active plugin ships the helper. Checked on disk because
// a network admin only loads network-wide plugins and WP-CLI may still have this one loaded.
function devenzi_showroom_uninstall_helfer() {
	$own     = dirname( plugin_basename( dirname( __DIR__ ) . '/devenzi-product-boxes.php' ) );
	$plugins = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	foreach ( $plugins as $plugin ) {
		$dir = dirname( (string) $plugin );
		if ( '.' !== $dir && $own !== $dir && file_exists( WP_PLUGIN_DIR . '/' . $dir . '/helfer/helfer.php' ) ) {
			return;
		}
	}
	foreach ( array( 'devenzi_helfer_gelernt', 'devenzi_helfer_offen', 'devenzi_helfer_sperre' ) as $option ) {
		delete_option( $option );
	}
}

// Cron events are always cleared.
function devenzi_showroom_uninstall_cron() {
	wp_clear_scheduled_hook( 'devenzi_showroom_clicks_cleanup' );
	wp_clear_scheduled_hook( 'devenzi_showroom_link_check' );
	wp_clear_scheduled_hook( 'devenzi_showroom_amazon_sync' );
	wp_clear_scheduled_hook( 'devenzi_showroom_amazon_sync_retry' );
	wp_clear_scheduled_hook( 'devenzi_showroom_feeds_retry' );
	wp_clear_scheduled_hook( 'devenzi_showroom_opps_scan' );
	wp_clear_scheduled_hook( 'devenzi_showroom_feeds_tick' );
	wp_clear_scheduled_hook( 'devenzi_showroom_feeds_step' );
	wp_clear_scheduled_hook( 'devenzi_showroom_helfer_linkcheck' );
	wp_clear_scheduled_hook( 'devenzi_showroom_helfer_linkchancen' );
}

// Feeds are always removed since their URLs contain network API keys.
function devenzi_showroom_uninstall_feeds() {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'devenzi_showroom_feed_items' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- own table name.
	foreach ( array( 'devenzi_showroom_feeds', 'devenzi_showroom_feeds_run', 'devenzi_showroom_feeds_links', 'devenzi_showroom_feeds_suggest', 'devenzi_showroom_feeds_ignored', 'devenzi_showroom_feeds_lock', 'devenzi_showroom_feeds_links_lock', 'devenzi_showroom_feeds_data_lock', 'devenzi_showroom_feeds_db_version' ) as $option ) {
		delete_option( $option );
	}
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['basedir'] ) ) {
		$dir = trailingslashit( $up['basedir'] ) . 'afs-feeds';
		foreach ( array_merge( (array) glob( $dir . '/*.dat' ), array( $dir . '/index.php', $dir . '/.htaccess' ) ) as $file ) {
			if ( $file && file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- our own, now empty folder.
		}
	}
}

// Credentials are always removed so no secrets are left in the database.
function devenzi_showroom_uninstall_secrets() {
	delete_option( 'devenzi_showroom_amazon_api' );
	delete_option( 'devenzi_showroom_amazon_api_prev' );
	delete_option( 'devenzi_showroom_awin' );
	delete_transient( 'devenzi_showroom_amazon_token' );
}

// Link opportunities are only a cache and are always removed.
function devenzi_showroom_uninstall_opps() {
	global $wpdb;
	delete_post_meta_by_key( '_devenzi_showroom_opps' );
	delete_option( 'devenzi_showroom_opps' );
	delete_option( 'devenzi_showroom_opps_dirty' );
	delete_option( 'devenzi_showroom_opps_index' );
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_devenzi_showroom_opps_' ) . '%', $wpdb->esc_like( '_transient_timeout_devenzi_showroom_opps_' ) . '%', $wpdb->esc_like( 'devenzi_showroom_opps_lock' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- locks and undo snapshots.
	foreach ( $names as $option ) {
		delete_option( $option );
	}
}

/** Everything above, on every site of a network. */
function devenzi_showroom_cleanup_all() {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site ) {
			switch_to_blog( $site );
			devenzi_showroom_uninstall_cron();
			devenzi_showroom_uninstall_secrets();
			devenzi_showroom_uninstall_amazon_data();
			devenzi_showroom_uninstall_opps();
			devenzi_showroom_uninstall_feeds();
			devenzi_showroom_uninstall_helfer();
			devenzi_showroom_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	devenzi_showroom_uninstall_cron();
	devenzi_showroom_uninstall_secrets();
	devenzi_showroom_uninstall_amazon_data();
	devenzi_showroom_uninstall_opps();
	devenzi_showroom_uninstall_feeds();
	devenzi_showroom_uninstall_helfer();
	devenzi_showroom_uninstall_site();
}
