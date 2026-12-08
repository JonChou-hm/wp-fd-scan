<?php
/**
 * Uninstall handler for Kinedio Personal Shopper for WooCommerce.
 *
 * Hybrid cleanup strategy:
 *   - Always remove sensitive data and runtime caches (Anthropic API key,
 *     secrets format marker, taxonomy snapshot, rate-limit buckets).
 *   - Remove every other kinedio_* option only when the site owner opted in
 *     via the "Delete settings on uninstall" setting.
 *
 * Runs on a clean PHP process: only WordPress core APIs are available, the
 * plugin classes are not bootstrapped.
 *
 * @package Kinedio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove all kinedio_* data from the current site.
 *
 * @return void
 */
function kinedio_uninstall_cleanup_current_site() {
	global $wpdb;

	$always_remove = array(
		'kinedio_anthropic_api_key',
		'kinedio_secrets_option_format',
		'kinedio_floating_lazy_load',
		'kinedio_diagnostics_enabled',
		'kinedio_diagnostics_retention_days',
		'kinedio_diagnostics_max_rows',
		'kinedio_turn_logging',
	);

	$remove_all = (bool) get_option( 'kinedio_uninstall_remove_all_data', false );

	// Always: drop the Anthropic API key and the secrets format marker.
	foreach ( $always_remove as $opt ) {
		delete_option( $opt );
	}

	// Always: drop the taxonomy snapshot transient (re-built on demand).
	delete_transient( 'kinedio_taxonomy_snapshot_v2' );

	// Always: drop the rate-limit buckets (suffix is per user/IP, dynamic),
	// turn-progress rows (short TTL), and per-product variation-dimension caches (rebuilt on demand).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE '\_transient\_kinedio\_rl\_%'
			   OR option_name LIKE '\_transient\_timeout\_kinedio\_rl\_%'
			   OR option_name LIKE '\_transient\_kinedio\_tp\_%'
			   OR option_name LIKE '\_transient\_timeout\_kinedio\_tp\_%'
			   OR option_name LIKE '\_transient\_kinedio\_var\_dims\_%'
			   OR option_name LIKE '\_transient\_timeout\_kinedio\_var\_dims\_%'"
	);

	// Always: drop the diagnostics table (plugin-owned data, no personal data stored) and its schema marker.
	$diagnostics_table = $wpdb->prefix . 'kinedio_turns';
	// Table name is composed only from $wpdb->prefix and a hard-coded suffix (no user input); SQL identifiers cannot be bound via prepare().
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$diagnostics_table}" );
	delete_option( 'kinedio_diagnostics_db_version' );

	// Always: clear the diagnostics purge cron event.
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'kinedio_diagnostics_purge' );
	}

	if ( $remove_all ) {
		// Opt-in: remove every remaining kinedio_* option (settings, persona, colors, ...).
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
				WHERE option_name LIKE 'kinedio\_%'
				   OR option_name LIKE '\_transient\_kinedio\_%'
				   OR option_name LIKE '\_transient\_timeout\_kinedio\_%'"
		);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

	// Direct DELETE queries bypass persistent object caches; flush so removed options/transients
	// cannot linger in Redis/Memcached after uninstall.
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
}

if ( is_multisite() ) {
	$kinedio_site_ids = function_exists( 'get_sites' )
		? get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		)
		: array();
	foreach ( $kinedio_site_ids as $kinedio_site_id ) {
		switch_to_blog( (int) $kinedio_site_id );
		kinedio_uninstall_cleanup_current_site();
		restore_current_blog();
	}
} else {
	kinedio_uninstall_cleanup_current_site();
}
