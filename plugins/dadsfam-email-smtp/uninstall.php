<?php
/**
 * Uninstall cleanup — runs only when the plugin is deleted from the admin.
 *
 * This routine removes ONLY the data this plugin creates, addressed by its
 * exact, known names. It deliberately does NOT sweep the options table by
 * prefix: another component — for example the optional DadsFam SMTP PRO
 * add-on — may store its own data under the same "dfsmtp_" prefix, and each
 * plugin is responsible for cleaning up only what it owns. The PRO add-on
 * ships its own uninstall routine for its own data.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove this plugin's data from the current site.
 *
 * Runs once on a single-site install, and once per site on multisite.
 *
 * @return void
 */
function dfsmtp_uninstall_current_site() {
	global $wpdb;

	// Honour the per-site "keep data on uninstall" preference.
	$dfsmtp_settings = get_option( 'dfsmtp_settings', array() );
	if ( is_array( $dfsmtp_settings ) && ! empty( $dfsmtp_settings['keep_data_on_uninstall'] ) ) {
		return;
	}

	// 1) Options this plugin creates — exact names, no prefix matching.
	$dfsmtp_options = array(
		'dfsmtp_settings',
		'dfsmtp_table_version',
		'dfsmtp_wizard_done',
		// DadsFam AI (2.2.0).
		'dfsmtp_brain',
		'dfsmtp_brain_state',
		'dfsmtp_brain_diary',
		'dfsmtp_brain_pulse',
		// 2.3.0.
		'dfsmtp_brain_kinds',
		'dfsmtp_brain_memory',
		'dfsmtp_brain_inbox',
	);
	foreach ( $dfsmtp_options as $dfsmtp_option ) {
		delete_option( $dfsmtp_option );
	}

	// 2) The scheduled events this plugin registers, one-off ones included.
	foreach ( array( 'dfsmtp_purge_logs', 'dfsmtp_brain_tick', 'dfsmtp_brain_daily', 'dfsmtp_brain_letter' ) as $dfsmtp_hook ) {
		wp_unschedule_hook( $dfsmtp_hook );
	}

	// 3) The plugin's own log table. The name is $wpdb->prefix plus a fixed
	// suffix (never user input), and DROP TABLE cannot take a placeholder for
	// an identifier.
	$dfsmtp_table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing this plugin's own log table on uninstall; identifiers cannot be placeholders.
	$wpdb->query( "DROP TABLE IF EXISTS `{$dfsmtp_table}`" );
}

if ( is_multisite() ) {
	// Clean every site on the network so nothing is left orphaned.
	$dfsmtp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $dfsmtp_site_ids as $dfsmtp_site_id ) {
		switch_to_blog( (int) $dfsmtp_site_id );
		dfsmtp_uninstall_current_site();
		restore_current_blog();
	}
} else {
	dfsmtp_uninstall_current_site();
}

// DadsFam AI's per-user memory (shared by every site on a network): the
// conversation, the ways of asking you taught it, and a hidden notice.
$dfsmtp_keep = get_option( 'dfsmtp_settings', array() );
if ( ! ( is_array( $dfsmtp_keep ) && ! empty( $dfsmtp_keep['keep_data_on_uninstall'] ) ) ) {
	foreach ( array( 'dfsmtp_ask_context', 'dfsmtp_ask_taught', 'dfsmtp_brain_hide_notice' ) as $dfsmtp_meta ) {
		delete_metadata( 'user', 0, $dfsmtp_meta, '', true );
	}
}
