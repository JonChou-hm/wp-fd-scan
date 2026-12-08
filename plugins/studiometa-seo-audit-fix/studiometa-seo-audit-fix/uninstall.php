<?php
/**
 * Uninstall.
 *
 * Runs only on delete, never on deactivate. A customer deactivating the plugin
 * to test a theme conflict must not lose their license or their rollback
 * history.
 *
 * Options are removed by a prefix sweep rather than a hand-maintained list —
 * the list is what goes stale, and a leftover option is the kind of thing a
 * reviewer finds and a developer does not.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Tell the backend, without waiting.
 *
 * Fired non-blocking: this runs while WordPress is deleting plugin files, and
 * anything slower than writing the request is time the admin spends looking at
 * a spinner. If it never arrives, the site row lapses on its own.
 */
$smseo_key   = get_option( 'smseo_license_key', '' );
$smseo_token = get_option( 'smseo_internal_token', '' );

if ( $smseo_key && $smseo_token ) {
	wp_remote_post(
		'https://seo-api.studiometa.io/v1/plugin/license/uninstall',
		array(
			'timeout'  => 0.01,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'license_key'    => $smseo_key,
					'internal_token' => $smseo_token,
					'site_url'       => home_url(),
				)
			),
		)
	);
}

global $wpdb;

/**
 * Sweep options and transients by prefix.
 *
 * The LIKE patterns escape the underscore, because in SQL LIKE an unescaped _
 * matches any single character — so 'smseo_%' would also match 'smseoX...'
 * from another plugin. Unlikely, and the kind of bug that is unfindable when
 * it does happen.
 */
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
$smseo_option_names = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options}
	  WHERE option_name LIKE 'smseo\_%'
	     OR option_name LIKE '\_transient\_smseo\_%'
	     OR option_name LIKE '\_transient\_timeout\_smseo\_%'"
);

foreach ( $smseo_option_names as $smseo_option_name ) {
	delete_option( $smseo_option_name );
}

// Custom tables. dbDelta created them; nothing else will remove them.
foreach ( array( 'applied', 'queue', 'gate_cache' ) as $smseo_table_suffix ) {
	$smseo_table = $wpdb->prefix . 'smseo_' . $smseo_table_suffix;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- creating/dropping the plugin's own tables; state that must be read fresh; the plugin's own table
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $smseo_table ) );
}

// Scheduled events.
wp_clear_scheduled_hook( 'smseo_scheduled_audit' );
wp_clear_scheduled_hook( 'smseo_process_pending' );
wp_clear_scheduled_hook( 'smseo_warm_quota' );
wp_unschedule_hook( 'smseo_pages_removed' );

/**
 * Multisite.
 *
 * Each site has its own options and its own tables. Sweeping only the current
 * one leaves every other site in the network with orphaned rows, which is the
 * usual multisite uninstall bug.
 */
if ( is_multisite() ) {
	$smseo_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $smseo_site_ids as $smseo_site_id ) {
		if ( (int) $smseo_site_id === get_current_blog_id() ) {
			continue;
		}
		switch_to_blog( $smseo_site_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		$smseo_names = $wpdb->get_col(
			"SELECT option_name FROM {$wpdb->options}
			  WHERE option_name LIKE 'smseo\_%'
			     OR option_name LIKE '\_transient\_smseo\_%'
			     OR option_name LIKE '\_transient\_timeout\_smseo\_%'"
		);
		foreach ( $smseo_names as $smseo_name ) {
			delete_option( $smseo_name );
		}
		foreach ( array( 'applied', 'queue', 'gate_cache' ) as $smseo_suffix ) {
			$smseo_t = $wpdb->prefix . 'smseo_' . $smseo_suffix;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- creating/dropping the plugin's own tables; state that must be read fresh; the plugin's own table
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $smseo_t ) );
		}
		wp_clear_scheduled_hook( 'smseo_scheduled_audit' );
		wp_clear_scheduled_hook( 'smseo_process_pending' );
		wp_clear_scheduled_hook( 'smseo_warm_quota' );
wp_unschedule_hook( 'smseo_pages_removed' );

		restore_current_blog();
	}
}
