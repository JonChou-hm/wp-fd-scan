<?php
/**
 * Uninstall: remove every table, option, user meta, transient and cron job.
 *
 * @package PasskeyGate
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The same passkeys are shared with the shop edition (folder "passkey-gate"); keep them while it is installed.
$passkey_gate_other = ( 'passkey-gate' === basename( __DIR__ ) ) ? 'hari2014-passkey-gate/hari2014-passkey-gate.php' : 'passkey-gate/passkey-gate.php';
if ( file_exists( WP_PLUGIN_DIR . '/' . $passkey_gate_other ) ) {
	return;
}

/**
 * Remove data for the current site.
 *
 * @return void
 */
function passkey_gate_uninstall_site() {
	global $wpdb;
	// phpcs:disable WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}passkey_gate_credentials" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}passkey_gate_log" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_passkey\\_gate\\_%' OR option_name LIKE '\\_transient\\_timeout\\_passkey\\_gate\\_%'" );
	// phpcs:enable
	foreach ( array( 'passkey_gate_settings', 'passkey_gate_db_version', 'passkey_gate_log_db_version', 'passkey_gate_flush' ) as $opt ) {
		delete_option( $opt );
	}
	wp_clear_scheduled_hook( 'passkey_gate_log_cleanup' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $passkey_gate_site ) {
		switch_to_blog( $passkey_gate_site );
		passkey_gate_uninstall_site();
		restore_current_blog();
	}
} else {
	passkey_gate_uninstall_site();
}

// User meta is network-wide.
delete_metadata( 'user', 0, 'passkey_gate_user_handle', '', true );
delete_metadata( 'user', 0, 'passkey_gate_nag_dismissed', '', true );
flush_rewrite_rules();
