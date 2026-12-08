<?php
/*
Plugin Name: Map Field for Contact Form 7
description: Woo Customer auto fill fields in cf7
Version: 5.0
Author: Gravity Master
Requires Plugins: contact-form-7
License: GPL2
*/

/* Stop  immediately if accessed directly. */
if ( ! defined( 'ABSPATH' ) ) {
   die();
}

/* All constants should be defined in this file. */
if ( ! defined( 'MFCF_PLUGIN_DIR' ) ) {
   define( 'MFCF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'MFCF_PLUGIN_BASENAME' ) ) {
   define( 'MFCF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'MFCF_PLUGIN_URL' ) ) {
   define( 'MFCF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/* Auto-load all the necessary classes. */
if( ! function_exists( 'MFCF_class_auto_loader' ) ) {
   
   function MFCF_class_auto_loader( $class ) {
      
      $includes = MFCF_PLUGIN_DIR . 'includes/' . $class . '.php';
      
      if( is_file( $includes ) && ! class_exists( $class ) ) {
         include_once( $includes );
         return;
      }
      
   }
}
spl_autoload_register('MFCF_class_auto_loader');

/* Initialize all modules now. */
if (!function_exists('is_plugin_active')) {
    include_once(ABSPATH . 'wp-admin/includes/plugin.php');
}

if ( ( is_plugin_active( 'contact-form-7/wp-contact-form-7.php' ) ) ) {
   new ACMFCF_Backend();
   new ACMFCF_Display();
   new ACMFCF_Frontend();
}

add_filter( 'plugin_action_links_' . MFCF_PLUGIN_BASENAME, 'mfcf_plugin_action_links' );
function mfcf_plugin_action_links( $links ) {
   $support_url = 'https://www.codesmade.com/contact-us/';
   $docs_url    = 'https://www.codesmade.com/create-google-map-place-api-key/';
   $pro_url     = 'https://www.codesmade.com/store/map-field-for-contact-form-7-pro/';

   $support_link = '<a href="' . esc_url( $support_url ) . '" target="_blank" rel="noopener">Support</a>';
   $docs_link    = '<a href="' . esc_url( $docs_url ) . '" target="_blank" rel="noopener">Docs</a>';
   $pro_link     = '<a href="' . esc_url( $pro_url ) . '" target="_blank" rel="noopener">Get Pro Version</a>';

	$settings_url  = admin_url( 'admin.php?page=map-field-for-contact-form-7' );
	$settings_link = '<a href="' . esc_url( $settings_url ) . '">Settings</a>';

	array_unshift( $links, $support_link );
	array_unshift( $links, $docs_link );
   array_unshift( $links, $pro_link );
	array_unshift( $links, $settings_link );

   return $links;
}
