<?php
/*
Plugin Name: GPicasa
Plugin URI: http://facebook.com/gombos.lorand
Description: Include photos from picasa public albums
Version: 1.0
Author: Gombos Lorand
Author URI: http://facebook.com/gombos.lorand
*/

define( 'GP_VERSION', '1.0.0' );
define( 'GP_PLUGIN_DIR', WP_PLUGIN_DIR . '/' . dirname( plugin_basename( __FILE__ ) ) );
define( 'GP_PLUGIN_URL', WP_PLUGIN_URL . '/' . dirname( plugin_basename( __FILE__ ) ) );

/* Required Files */
require_once('functions/function.inc.php');
require_once('classes/class.admin.php');
/* Instantiate the admin class class */
$admin = new GP_Admin();

/* Wordpress Activate/Deactivate */
register_activation_hook( __FILE__, array( $admin, 'gp_activate' ) );
register_deactivation_hook( __FILE__, array( $admin, 'gp_deactivate' ) );

/* Required action filters */
add_action( 'admin_menu', array( $admin, 'gp_admin_menu' ) );
add_action( 'media_buttons', array( $admin, 'gp_media_button'), 20 );

add_action( 'media_upload_'.md5('gpicasa'), 'gp_media_upload' );

function gp_media_upload() {
	
	// we do not need default script for media_upload
	wp_deregister_script('swfupload-all');
	wp_deregister_script('swfupload-handlers');
	wp_deregister_script('image-edit');
	wp_deregister_script('set-post-thumbnail' );
	wp_deregister_script('imgareaselect');
	
	wp_iframe('gp_iframe');
}

function gp_iframe() {
  global $wpdb, $wp_query, $wp_locale, $type, $tab, $post_mime_types;
  //media_upload_header();
  include GP_PLUGIN_DIR.'/pages/gallery.php';
}