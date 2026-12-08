<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

delete_option( 'wpsc_settings' );
delete_option( 'wpsc_version' );
delete_option( 'wpsc_fresh' );
delete_option( 'wpsc_arr' );
delete_option( 'wpsc_pro_terms' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_wpsc_mode','_wpsc_roles','_wpsc_password','_wpsc_message','_wpsc_copy_off','_wpsc_products','_wpsc_from','_wpsc_until','_wpsc_passwords')" );
