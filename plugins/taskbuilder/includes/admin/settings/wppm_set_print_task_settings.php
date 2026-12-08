<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user, $wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}
if ( check_ajax_referer( 'wppm_set_print_task_settings', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}
$wppm_font_size = isset($_POST) && isset($_POST['wppm_print_body_font_size']) ? absint(sanitize_text_field(wp_unslash($_POST['wppm_print_body_font_size']))) : '10';
$wppm_print_settings = array(
  'wppm_print_body_font_size' => $wppm_font_size
);
update_option('wppm_print_settings',$wppm_print_settings);
do_action('wppm_set_print_task_settings', $wppm_print_settings); do_action('wppm_after_settings_updated', 'print');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Print settings saved.', 'taskbuilder' ),
) );
wp_die();