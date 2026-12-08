<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;

if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
}
if ( check_ajax_referer( 'wppm_reset_ap_settings', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}
remove_filter( 'option_wppm-ap-settings', array( 'WPPM_Functions', 'wppm_modern_ap_settings' ) );
update_option( 'wppm-ap-settings', WPPM_Functions::wppm_modern_ap_settings_defaults() );
wp_die();
?>