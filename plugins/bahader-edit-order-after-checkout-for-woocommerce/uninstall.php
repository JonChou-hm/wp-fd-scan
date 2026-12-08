<?php
/**
 * Remove plugin options on uninstall. Order notes and order meta are kept as history.
 *
 * @package Bahader_Edit_Order
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bahader_oe_options = array(
	'bahader_oe_enabled',
	'bahader_oe_window_minutes',
	'bahader_oe_allow_address',
	'bahader_oe_allow_cancel',
	'bahader_oe_cancel_mode',
	'bahader_oe_hold',
	'bahader_oe_email_link',
);

foreach ( $bahader_oe_options as $bahader_oe_option ) {
	delete_option( $bahader_oe_option );
}

if ( class_exists( 'ActionScheduler' ) && method_exists( ActionScheduler::store(), 'cancel_actions_by_hook' ) ) {
	ActionScheduler::store()->cancel_actions_by_hook( 'bahader_oe_release_order' );
}
