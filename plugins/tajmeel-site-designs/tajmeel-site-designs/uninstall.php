<?php
/**
 * Uninstall: the settings are deleted only when the site owner ticked "Also delete this plugin's settings".
 * The short cache notes (2 minutes) are always removed.
 *
 * @package Tajmeel
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tajmeel_settings = get_option( 'tajmeel_settings', array() );
if ( is_array( $tajmeel_settings ) && ! empty( $tajmeel_settings['delete_on_uninstall'] ) ) {
	delete_option( 'tajmeel_settings' );
	delete_option( 'tajmeel_activated' );
	delete_metadata( 'user', 0, 'tajmeel_notices', '', true );
}

// Short cache notes: one per admin user who changed the look in the last 2 minutes.
$tajmeel_users = get_users(
	array(
		'capability' => 'manage_options',
		'fields'     => 'ID',
	)
);
foreach ( $tajmeel_users as $tajmeel_user_id ) {
	delete_transient( 'tajmeel_purged_' . absint( $tajmeel_user_id ) );
}
