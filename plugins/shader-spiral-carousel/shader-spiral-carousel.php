<?php
/*
Plugin Name: Shader Spiral Carousel
Plugin URI: https://fwdapps.net/p/ssc/
Description: This is the WordPress plugin with a CMS menu for the installation and configuration of the Shader Spiral Carousel.
Author: FWD
Text Domain: shader-spiral-carousel
License:     GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Version: 1.0
Author URI: https://fwdapps.net/
*/

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

include_once "php/FWDSSC.php";
include_once "php/FWDSSCData.php";


// Check if admin,
function fwdssc_check_if_admin(){
	$roles = wp_get_current_user()->roles;
	$role = "administrator";
	return in_array($role, $roles);
}

function fwdssc_admin_init(){
	if (fwdssc_check_if_admin()){
		$role = get_role("administrator");
		$role->add_cap(fwdssc::CAPABILITY);
	}
}


// Initialize plugin.
function fwdssc_init_plugin(){	
	$pap = new FWDSSC();
	$pap->init();
}

add_action("init", "fwdssc_init_plugin");
add_action("admin_init", "fwdssc_admin_init");
add_filter("plugin_action_links_" . plugin_basename(__FILE__), array("fwdssc", "fwdssc_set_action_links"));
?>