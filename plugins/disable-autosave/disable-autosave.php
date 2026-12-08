<?php
/*
Plugin Name: Disable Autosave
Plugin URI: https://wordpress.org/plugins/disable-autosave
Version: 1.0
Author: Nasour Naghipour
Author URI: http://nasour.net
Description: This plugin disables the auto-save feature in WordPress.
*/

function disable_autosave() {
wp_deregister_script('autosave');
}
add_action( 'wp_print_scripts', 'disable_autosave' );
?>
