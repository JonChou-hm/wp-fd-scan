<?php
/**
 * Runs when the plugin is deleted from WordPress: tell MultiVendo the store
 * left (it then removes the marketplace and stops billing) and forget the
 * connection.
 *
 * @package MultiVendo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'MULTIVENDO_API_URL' ) ) {
	define( 'MULTIVENDO_API_URL', 'https://woo-api.multivendo.com' );
}

require_once __DIR__ . '/includes/class-multivendo-connection.php';

MultiVendo_Connection::notify( 'uninstalled', true );
MultiVendo_Connection::forget();
delete_option( 'multivendo_settings' );
