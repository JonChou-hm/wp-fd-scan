<?php
/**
 * Uninstall handler.
 *
 * @package Revenuza\RevenueAutomation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( function () {
	$revenuza_plugin_dir = plugin_dir_path( __FILE__ );

	require_once $revenuza_plugin_dir . 'includes/Autoloader.php';

	Revenuza\RevenueAutomation\Autoloader::register();

	$revenuza_delete_data = get_option( 'revenuza_delete_data_on_uninstall', null );
	if ( null === $revenuza_delete_data ) {
		$revenuza_delete_data = get_option( 'wwa_delete_data_on_uninstall', 'no' );
	}

	if ( 'yes' !== $revenuza_delete_data ) {
		return;
	}

	Revenuza\RevenueAutomation\Database\Migration::drop_tables();

	$revenuza_option_names = Revenuza\RevenueAutomation\Support\Helpers::option_names();
	$revenuza_option_names = array_merge(
		$revenuza_option_names,
		Revenuza\RevenueAutomation\API\WhatsAppAuth::get_option_names(),
		array(
			'revenuza_plugin_version',
			'revenuza_db_version',
			'wwa_plugin_version',
			'wwa_db_version',
			'wwa_delete_data_on_uninstall',
		)
	);

	foreach ( $revenuza_option_names as $revenuza_option_name ) {
		delete_option( $revenuza_option_name );
	}
} )();
