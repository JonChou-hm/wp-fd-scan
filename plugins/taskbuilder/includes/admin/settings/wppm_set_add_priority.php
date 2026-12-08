<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}

if ( check_ajax_referer( 'wppm_set_add_priority', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}

$priority_name = isset($_POST) && isset($_POST['priority_name']) ? sanitize_text_field(wp_unslash($_POST['priority_name'])) : '';
if (!$priority_name) {exit;}
$priority_color = isset($_POST) && isset($_POST['priority_color']) ? sanitize_text_field(wp_unslash($_POST['priority_color'])) : '';
if (!$priority_color) {exit;}
$priority_bg_color = isset($_POST) && isset($_POST['priority_bg_color']) ? sanitize_text_field(wp_unslash($_POST['priority_bg_color'])) : '';
if (!$priority_bg_color) {exit;}
if ($priority_color==$priority_bg_color) {
  echo '{ "sucess_status":"0","messege":"'.esc_html__('Status color and background color should not be same.','taskbuilder').'" }';
  die();
}
$load_order = $wpdb->get_var("select max(load_order) from {$wpdb->prefix}wppm_task_priorities");
$values=array(
  'name'=>($priority_name),
  'color'=>($priority_color),
  'bg_color'=>($priority_bg_color),
  'load_order'=> absint(++$load_order)
);
$wpdb->insert($wpdb->prefix.'wppm_task_priorities',$values);
do_action('wppm_after_add_priority', $wpdb->insert_id, $values); do_action('wppm_after_settings_updated', 'priorities');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Priority added successfully.', 'taskbuilder' ),
	) );
wp_die();