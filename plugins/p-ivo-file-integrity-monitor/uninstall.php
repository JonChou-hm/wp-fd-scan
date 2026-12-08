<?php
// WordPress includes this file directly (in isolation, without the main
// plugin file) when the plugin is deleted from wp-admin — never on a plain
// deactivate. This guard is required so the file can't be hit directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Scheduled events never outlive the plugin, whether or not its data is kept:
// remove every event this plugin owns (all hooks named "pivofim_..."),
// including the single events that carry a scan or the baseline build forward.
foreach ( (array) _get_cron_array() as $pivofim_scheduled ) {
	foreach ( array_keys( (array) $pivofim_scheduled ) as $pivofim_hook ) {
		if ( 0 === strpos( $pivofim_hook, 'pivofim_' ) ) {
			wp_unschedule_hook( $pivofim_hook );
		}
	}
}

$pivofim_settings = get_option( 'pivofim_settings', array() );

// Data removal is opt-in via the "Data deletion" setting (default off),
// so an accidental delete-and-reinstall doesn't silently wipe the baseline
// and change history.
if ( empty( $pivofim_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pivofim_events' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pivofim_files' ) );

$pivofim_options = array(
	'pivofim_settings',
	'pivofim_db_version',
	'pivofim_baseline_ready',
	'pivofim_scan_offset',
	'pivofim_scan_cycle',
	'pivofim_last_notification_at',
	'pivofim_last_scan_started_at',
);

foreach ( $pivofim_options as $pivofim_option_name ) {
	delete_option( $pivofim_option_name );
}

delete_transient( 'pivofim_scan_lock' );
delete_transient( 'pivofim_scan_heartbeat' );

// Anything else stored under this plugin's own prefix -- options, plus
// transients whose keys aren't a fixed string (they can carry a version or
// locale suffix) -- is swept by prefix. esc_like() escapes the underscore, so
// the pattern only ever matches names that literally start with "pivofim_".
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'pivofim_' ) . '%',
		$wpdb->esc_like( '_transient_pivofim_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_pivofim_' ) . '%'
	)
);

// Per-user state (dismissed admin notice).
delete_metadata( 'user', 0, 'pivofim_notice_dismissed_up_to', '', true );
