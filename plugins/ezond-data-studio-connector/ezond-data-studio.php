<?php
/*
Plugin Name: Data Studio by Ezond
Plugin URI: https://ezond.com/google-data-studio-wordpress-plugin/
Description: Embed Dashboard from Google Data Studio to Wordpress admin panel
Version: 1.1
Author: Ezond LTD
Author URI: https://ezond.com
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.en.html
*/

defined( 'WPINC' ) || die( 'Access restricted' );

require_once __DIR__ . '/src/class-ezond-data-studio-system-requirements.php';
require_once __DIR__ . '/src/class-ezond-data-studio-bootloader.php';

function ezond_data_studio_352c07242f30854f552a3ad308d210a2_init() {

	if ( false === \EZond_Data_Studio_System_Requirements::check() ) {
		add_action( 'admin_notices', array( '\EZond_Data_Studio_System_Requirements', 'display_error' ) );

		return;
	}

	register_uninstall_hook( __FILE__, [ 'EZond\DataStudio\Bootloader', 'uninstall' ] );

	$ezond_data_studio_bootloader = new EZond\DataStudio\Bootloader( __FILE__ );
	$ezond_data_studio_bootloader->run();
}

ezond_data_studio_352c07242f30854f552a3ad308d210a2_init(); // Fire it