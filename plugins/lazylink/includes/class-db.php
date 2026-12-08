<?php
/**
 * LazyLink – database schema creation and upgrades.
 *
 * dbDelta() diffs the CREATE TABLE statements against the live schema and
 * only applies the missing pieces, so re-running this on an existing install
 * (e.g. plugin update from 1.x) safely adds the new columns/tables without
 * touching existing data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file creates/queries LazyLink's own custom tables directly via $wpdb —
// there is no WordPress object-cache equivalent for arbitrary custom tables
// the way there is for posts/options, and schema changes are unavoidable here
// (this IS the schema-creation file). Table names are always the fixed,
// internally-built `{$wpdb->prefix}lazylink_*` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

function lazylink_create_tables() {
	global $wpdb;
	$charset_collate = $wpdb->get_charset_collate();
	$links_table      = $wpdb->prefix . 'lazylink_links';
	$clicks_table     = $wpdb->prefix . 'lazylink_clicks';
	$daily_table      = $wpdb->prefix . 'lazylink_clicks_daily';
	$categories_table = $wpdb->prefix . 'lazylink_categories';

	$sql = "CREATE TABLE {$links_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(255) NOT NULL DEFAULT '',
		slug varchar(200) NOT NULL DEFAULT '',
		destination_url text NOT NULL,
		category varchar(100) NOT NULL DEFAULT '',
		link_type varchar(20) NOT NULL DEFAULT 'redirect',
		rel varchar(255) DEFAULT NULL,
		target varchar(20) DEFAULT NULL,
		total_clicks bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY slug (slug)
	) {$charset_collate};

	CREATE TABLE {$clicks_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		link_id bigint(20) unsigned NOT NULL,
		clicked_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		referring_post_id bigint(20) unsigned DEFAULT NULL,
		referring_url text DEFAULT NULL,
		PRIMARY KEY (id),
		KEY link_id (link_id),
		KEY clicked_at (clicked_at)
	) {$charset_collate};

	CREATE TABLE {$daily_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		link_id bigint(20) unsigned NOT NULL,
		date date NOT NULL,
		count bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY link_date (link_id, date),
		KEY date (date)
	) {$charset_collate};

	CREATE TABLE {$categories_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(100) NOT NULL DEFAULT '',
		slug varchar(100) NOT NULL DEFAULT '',
		link_type varchar(20) NOT NULL DEFAULT 'redirect',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY slug (slug)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	update_option( 'lazylink_db_version', LAZYLINK_VERSION );
}

/**
 * Runs on every 'plugins_loaded' (cheap no-op once up to date) so that
 * upgrading the plugin zip in place — without a deactivate/reactivate
 * cycle — still picks up schema changes.
 */
function lazylink_maybe_upgrade_db() {
	if ( get_option( 'lazylink_db_version' ) !== LAZYLINK_VERSION ) {
		lazylink_create_tables();
	}

	// One-time backfill for sites upgrading from a version before
	// total_clicks/lazylink_clicks_daily existed. Those columns/table start
	// empty, so without this, months of history in the still-intact raw
	// lazylink_clicks table would be invisible in stats — and eventually
	// pruned by the retention cron without ever being counted. Guarded by
	// its own flag (not the schema version) so it only ever runs once,
	// and is a harmless no-op on a fresh install with no raw click rows.
	if ( ! get_option( 'lazylink_v2_stats_backfilled' ) ) {
		lazylink_backfill_v2_stats();
		update_option( 'lazylink_v2_stats_backfilled', '1' );
	}
}

function lazylink_backfill_v2_stats() {
	global $wpdb;
	$clicks_table = $wpdb->prefix . 'lazylink_clicks';
	$daily_table  = $wpdb->prefix . 'lazylink_clicks_daily';
	$links_table  = $wpdb->prefix . 'lazylink_links';

	$wpdb->query(
		"INSERT INTO {$daily_table} (link_id, date, count)
		 SELECT link_id, DATE(clicked_at), COUNT(*) FROM {$clicks_table}
		 GROUP BY link_id, DATE(clicked_at)
		 ON DUPLICATE KEY UPDATE count = count + VALUES(count)"
	);

	$wpdb->query(
		"UPDATE {$links_table} l
		 SET l.total_clicks = l.total_clicks + (
			 SELECT COUNT(*) FROM {$clicks_table} c WHERE c.link_id = l.id
		 )"
	);
}
