<?php
/**
 * @package Footer Widget Bundle
 * USE: THIS FUNCTION HERE WILL TRIGGER WHEN PLUGIN IS ACTIVATE
 * DESCRIPTION: THIS FUNCTION HERE WILL TRIGGER WHEN PLUGIN IS ACTIVATE
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function fwb_footer_widget_bundle_activation(){

	if(version_compare(get_bloginfo('version'), '5.0.0', '<')){
		wp_die('Please update your wordpress version to activate this plugin.');
	}

}