<?php
/**
 * Removes the plugin's options and scheduled jobs. Order meta (_potatos_*) stays: it is harmless.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$potatos_options = array(
	'potatos_api_key',
	'potatos_address',
	'potatos_sync_enabled',
	'potatos_chat_key',
	'potatos_chat_enabled',
	'potatos_store',
	'potatos_state',
	'potatos_import',
	'potatos_problems',
	'potatos_last_sent',
	'potatos_blocked',
);
foreach ( $potatos_options as $potatos_option ) {
	delete_option( $potatos_option );
}
delete_transient( 'potatos_update_info' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'potatos' );
}
