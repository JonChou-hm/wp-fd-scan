<?php
/**
 * TamRank SEO — Uninstall cleanup
 *
 * Runs when the plugin is deleted via the WordPress admin (not just deactivated).
 * Required for wp.org submission and GDPR/AVG compliance.
 *
 * Two cleanup tiers:
 *   - Always:  transients (caches), scheduled cron hooks (no-op once gone)
 *   - Opt-in:  options, post meta, custom database tables — user data, only
 *              wiped when tam_rank_general_settings['delete_all_data_on_uninstall']
 *              is explicitly enabled. Default is off, so a "Delete plugin"
 *              click preserves license, settings, audit scores, focus
 *              keywords, schema configs and custom tables.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is the TamRank PRO add-on still installed, active or not?
 *
 * PRO ships its own uninstall.php (it reports revoked hosted MCP links to
 * TamRank Cloud before it drops its tables). While PRO is still on disk, its
 * tables, options and cron hooks are PRO's to clean up, not FREE's: dropping
 * them here would wipe a PRO install that stays, and would take away the rows
 * PRO's own uninstall needs (security review 9 October 2026, A7). Matched on
 * the main file name, so a renamed PRO folder still counts.
 *
 * @return bool
 */
function tam_rank_uninstall_pro_present() {
	if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
		return false;
	}
	// uninstall_plugin() lives in this file, so get_plugins() is normally
	// there already. An uninstall must never fatal, so only load what exists.
	if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		return file_exists( WP_PLUGIN_DIR . '/tam-rank-pro/tam-rank-pro.php' );
	}
	foreach ( array_keys( get_plugins() ) as $tam_rank_plugin_file ) {
		if ( 'tam-rank-pro.php' === basename( $tam_rank_plugin_file ) && file_exists( WP_PLUGIN_DIR . '/' . $tam_rank_plugin_file ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Run cleanup for a single site (called once per site on multisite).
 *
 * @param bool $pro_present Whether the PRO add-on is still installed.
 * @return bool Whether this site opted in to deleting all data.
 */
function tam_rank_uninstall_cleanup_site( $pro_present = false ) {
	global $wpdb;

	$general_settings           = get_option( 'tam_rank_general_settings', array() );
	$delete_all_data            = ! empty( $general_settings['delete_all_data_on_uninstall'] );

	// --- Transients (always) ---
	// Transients are caches, not user data. Always safe to drop.
	// Live in wp_options with _transient_ and _transient_timeout_ prefixes.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tam_rank\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tam_rank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core options table; uninstall-context write, caching not applicable
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_tamrank\\_%' OR option_name LIKE '\\_transient\\_timeout\\_tamrank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core options table; uninstall-context write, caching not applicable

	// --- Site transients (multisite, always) ---
	if ( is_multisite() ) {
		$wpdb->query( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE '\\_site\\_transient\\_tam_rank\\_%' OR meta_key LIKE '\\_site\\_transient\\_timeout\\_tam_rank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core sitemeta table; uninstall-context write, caching not applicable
		$wpdb->query( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE '\\_site\\_transient\\_tamrank\\_%' OR meta_key LIKE '\\_site\\_transient\\_timeout\\_tamrank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core sitemeta table; uninstall-context write, caching not applicable
	}

	// --- Stored page sources (always) ---
	// Copies of fetched pages (schema detection, content analysis, link
	// graph): a cache that is fetched again when needed, like the transients
	// above, and with ~600 KB per scanned post the largest thing TamRank
	// stores. Since 1.3.13 in their own table, emptied here; the table itself
	// is dropped with the other tables on the opt-in wipe below. The post
	// meta key is where 1.3.9 to 1.3.12 kept them; the fetch time
	// (_tamrank_rendered_source_at) goes with the copies, or a post would look
	// read without a copy after a reinstall. Only a table that was created can
	// be emptied without a database error.
	if ( get_option( 'tam_rank_rendered_sources_db_version' ) ) {
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}tam_rank_rendered_sources`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- cache removal on plugin uninstall; only a table identifier (wpdb->prefix + hardcoded name) is interpolated, no user values
	}
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( '_tamrank_schema_rendered_source', '_tamrank_rendered_source_at' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core postmeta table; uninstall-context write, caching not applicable
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name IN ( 'tamrank_product_list_scan', 'tamrank_rendered_source_cleanup', 'tamrank_rendered_source_cleanup_at', 'tamrank_rendered_source_compress', 'tamrank_rendered_source_slim', 'tamrank_rendered_source_expired_at', 'tamrank_rendered_source_expire_cursor', 'tamrank_page_fetch_rem' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core options table; uninstall-context write, caching not applicable

	// --- Scheduled cron hooks (always) ---
	// Hooks become no-ops once the plugin is gone, but clearing them keeps the
	// cron table tidy — especially recurring events, which never self-expire.
	// PRO clears its own hooks on deactivation and in its own uninstall.php;
	// FREE only sweeps them when PRO is already gone (see below).
	// wp_unschedule_hook() on an absent hook is a harmless no-op.
	require_once __DIR__ . '/includes/class-tamrank-cron.php';
	$cron_hooks = TamRank_Cron::HOOKS; // FREE: the same list deactivation clears.
	// PRO, defensively, and only when PRO is gone (an older PRO without its own
	// uninstall.php, or one removed by hand). While PRO is installed its hooks
	// stay: PRO keeps running on them, and its own uninstall clears them.
	// Every recurring hook in PRO's own uninstall.php belongs here: those never
	// self-expire. Guarded by docs/uninstall-pro-cron-sweep-harness.php.
	$pro_cron_hooks = array(
		'tamrank_pro_update_check',         // recurring twicedaily (pro update-checker)
		'tam_rank_pagespeed_queue_process', // single-event      (pro pagespeed-queue)
		'tamrank_daily_index_check',        // recurring daily   (pro index-checker)
		'tamrank_change_log_cleanup',       // recurring weekly  (pro change-tracker)
		'tamrank_change_effect_measure',    // recurring daily   (pro change-effect)
		'tamrank_action_store_cleanup',     // recurring weekly  (pro action-store)
		'tamrank_action_sources_sync',      // recurring daily   (pro action-adapter-tasks)
		'tamrank_notification_delivery',    // recurring hourly  (pro notifications)
		'tamrank_workflow_counter_cleanup', // recurring hourly WITH args (pro workflow budget cleanup)
		'tamrank_workflow_scan_retention',  // recurring hourly WITH args (pro workflow scan retention)
		'tamrank_workflow_change_retention', // recurring daily  (pro workflow change retention)
		'tamrank_notify_post_created',      // single-event WITH arg (pro event-dispatcher)
		'tamrank_notify_post_updated',      // single-event WITH arg (pro event-dispatcher)
		'tamrank_notify_post_deleted',      // single-event WITH arg (pro event-dispatcher)
		'tamrank_notify_status_changed',    // single-event WITH arg (pro event-dispatcher)
	);
	if ( ! $pro_present ) {
		$cron_hooks = array_merge( $cron_hooks, $pro_cron_hooks );
	}
	foreach ( $cron_hooks as $hook ) {
		// wp_unschedule_hook() removes ALL instances regardless of args;
		// wp_clear_scheduled_hook() without an $args param would miss the
		// arg-bearing single-events (request_indexing, notify_*).
		wp_unschedule_hook( $hook );
	}

	// --- User data (opt-in only) ---
	// Options (settings, license key, GSC tokens, scan stats), post meta
	// (focus keywords, audit scores, meta titles, schema configs) and custom
	// tables (redirects, topical maps, change log, 404 log, etc.) are all
	// user data. Preserved by default so that "Delete plugin" + reinstall
	// keeps everything intact, matching Yoast/Rank Math behaviour. Wiped
	// only when the user explicitly opts in via the settings toggle.
	if ( $delete_all_data ) {
		// Options: covers every tam_rank_* and tamrank_* option, including
		// future additions, without needing to maintain an explicit list.
		// While PRO is installed, the option families PRO owns (the ones its
		// own uninstall.php deletes) are left to PRO.
		// P8 (1.3.14): a P8 package names its option here; the LIKE below
		// already deletes it.
		// P8a
		// tam_rank_title_templates
		// /P8a
		//
		// P8b
		// /P8b
		//
		// P8c
		// tam_rank_breadcrumb_settings (breadcrumb settings).
		// /P8c
		//
		// P8e
		// tam_rank_crawl_cleanup (crawl cleanup switches).
		// /P8e
		$keep_pro = '';
		if ( $pro_present ) {
			foreach ( tam_rank_uninstall_pro_option_patterns() as $pattern ) {
				$keep_pro .= $wpdb->prepare( ' AND option_name NOT LIKE %s', $pattern );
			}
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE ( option_name LIKE 'tam_rank\\_%' OR option_name LIKE 'tamrank\\_%' ){$keep_pro}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on core options table; uninstall-context write, caching not applicable; $keep_pro is built from $wpdb->prepare() over a hardcoded list

		// Post meta: _tam_rank_*, _tamrank_*, and tamrank_schema_* keys. The
		// _tamrank_* half covers the alt/title autofill markers
		// (_tamrank_alt_autofilled, _tamrank_title_autofilled) and the bulk
		// marker (_tamrank_alt_bulkfilled) as well. Note that this removes the
		// MARKERS, not the alt texts themselves: those are core's own
		// _wp_attachment_image_alt and stay exactly where they are. The WebP
		// records (_tamrank_webp_generated, _tamrank_webp_last_generated,
		// _tamrank_webp_foreign) go the same way. Without the opt-in they stay
		// with the .webp files on disk, so a reinstall still knows which
		// twins TamRank made (tests/uninstall-webp-meta-dbkopie.sh).
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_tam_rank\\_%' OR meta_key LIKE '\\_tamrank\\_%' OR meta_key LIKE 'tamrank_schema_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core postmeta table; uninstall-context write, caching not applicable

		// Term meta: the SEO fields of categories, tags and other taxonomies
		// (_tam_rank_meta_title, _tam_rank_noindex, the robots directives,
		// _tamrank_index_requested_at, _tamrank_migration_backup). Same two
		// prefixes as the post meta above.
		// P8 (1.3.14): post or term meta a P8 package adds is named here;
		// the post meta LIKE above and the term meta LIKE below already
		// delete _tam_rank_* and _tamrank_*.
		// P8a
		// /P8a
		//
		// P8b
		// _tam_rank_exclude_from_sitemap (post and term meta, "not in the
		// sitemap") and its takeover backup _tamrank_sitemap_exclude_backup.
		// /P8b
		//
		// P8c
		// /P8c
		$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_tam_rank\\_%' OR meta_key LIKE '\\_tamrank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core termmeta table; uninstall-context write, caching not applicable

		// User meta is not per site: see tam_rank_uninstall_cleanup_usermeta(),
		// called once from the entry point below.

		// Custom tables. The first 7 are created by FREE; the last 4 are
		// created by the PRO add-on (topical_maps + change_log by the topical
		// authority and change tracker, and the two agent_* tables by the MCP
		// layer). FREE clears those defensively on a full opt-in wipe, but only
		// when PRO is gone (an older PRO without its own uninstall.php, or one
		// removed by hand) — tamrank_agent_tokens holds PAT token secrets. While
		// PRO is installed they are PRO's: its uninstall reports revoked hosted
		// links to TamRank Cloud first and needs these rows for that. DROP TABLE
		// IF EXISTS is a no-op when a table is absent.
		$custom_tables = array(
			$wpdb->prefix . 'tam_rank_404_log',
			$wpdb->prefix . 'tam_rank_redirects',
			$wpdb->prefix . 'tam_rank_redirect_stats',
			$wpdb->prefix . 'tam_rank_redirect_suggestions',
			$wpdb->prefix . 'tam_rank_slug_synonyms',
			$wpdb->prefix . 'tam_rank_signals',        // signal store (URLs and payloads)
			$wpdb->prefix . 'tam_rank_rendered_sources', // stored page sources (emptied above in any case)
		);
		if ( ! $pro_present ) {
			$custom_tables[] = $wpdb->prefix . 'tam_rank_topical_maps';   // PRO: topical authority
			$custom_tables[] = $wpdb->prefix . 'tamrank_change_log';      // PRO: change tracker
			$custom_tables[] = $wpdb->prefix . 'tamrank_agent_tokens';    // PRO: MCP PAT secrets
			$custom_tables[] = $wpdb->prefix . 'tamrank_agent_actions';   // PRO: MCP action log
		}
		foreach ( $custom_tables as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table schema removal on plugin uninstall; only a table identifier (wpdb->prefix + hardcoded name) is interpolated, no user values
		}
	}

	return $delete_all_data;
}

/**
 * Option families the PRO add-on owns: what PRO's own uninstall.php deletes.
 * LIKE patterns, '_' escaped.
 *
 * @return string[]
 */
function tam_rank_uninstall_pro_option_patterns() {
	return array(
		'tamrank\\_pro\\_%',
		'tam\\_rank\\_pro\\_%',
		'tamrank\\_workflow\\_%',
		'tamrank\\_cloud\\_%',
		'tamrank\\_agent\\_%',
		'tamrank\\_action\\_%',
		'tamrank\\_notification\\_%',
		'tamrank\\_maintenance\\_budget\\_%',
		'tamrank\\_recovery\\_budget\\_%',
		'tamrank\\_privacy\\_budget\\_%',
		'tamrank\\_field\\_admission\\_%',
		'tamrank\\_redirect\\_chains\\_%',
		'tamrank\\_signal\\_pickup\\_%',
		'tamrank\\_change\\_outcome\\_replay',
		'tamrank\\_manual\\_action\\_%',
		'tamrank\\_task\\_action\\_%',
	);
}

/**
 * Delete TamRank's user meta.
 *
 * The usermeta table is not per site: on multisite it holds every user of the
 * network. One site's "delete all data" therefore must not wipe it for all
 * (security review 9 October 2026, A7); it goes only when every site opted in.
 */
function tam_rank_uninstall_cleanup_usermeta() {
	global $wpdb;

	// User meta: per-user state (e.g. tam_rank_last_seen_404 — 404 Monitor
	// last-seen timestamp). Prefix-based to cover any future user-meta keys.
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'tam_rank\\_%' OR meta_key LIKE 'tamrank\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct query on core usermeta table; uninstall-context write, caching not applicable
}

// --- Entry point: single-site vs multisite ---
$tam_rank_pro_present = tam_rank_uninstall_pro_present();
if ( is_multisite() ) {
	$tam_rank_site_ids         = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	$tam_rank_all_sites_wipe = ! empty( $tam_rank_site_ids );
	foreach ( $tam_rank_site_ids as $tam_rank_site_id ) {
		switch_to_blog( $tam_rank_site_id );
		if ( ! tam_rank_uninstall_cleanup_site( $tam_rank_pro_present ) ) {
			$tam_rank_all_sites_wipe = false;
		}
		restore_current_blog();
	}
	if ( $tam_rank_all_sites_wipe ) {
		tam_rank_uninstall_cleanup_usermeta();
	}
} elseif ( tam_rank_uninstall_cleanup_site( $tam_rank_pro_present ) ) {
	tam_rank_uninstall_cleanup_usermeta();
}
