<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}

if ( check_ajax_referer( 'wppm_set_add_task_status', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}

$status_name = isset($_POST) && isset($_POST['status_name']) ? sanitize_text_field(wp_unslash($_POST['status_name'])) : '';
if (!$status_name) {exit;}

$status_color = isset($_POST) && isset($_POST['status_color']) ? sanitize_text_field(wp_unslash($_POST['status_color'])) : '';
if (!$status_color) {exit;}

$status_bg_color = isset($_POST) && isset($_POST['status_bg_color']) ? sanitize_text_field(wp_unslash($_POST['status_bg_color'])) : '';
if (!$status_bg_color) {exit;}

if ($status_color==$status_bg_color) {
  echo '{ "sucess_status":"0","messege":"'.esc_html__('Status color and background color should not be same.','taskbuilder').'" }';
  die();
}
$load_order = $wpdb->get_var("select max(load_order) from {$wpdb->prefix}wppm_task_statuses");
$values=array(
  'name'=>($status_name),
  'color'=>($status_color),
  'bg_color'=>($status_bg_color),
  'load_order'=> absint(++$load_order)
);
$wpdb->insert($wpdb->prefix.'wppm_task_statuses',$values);
do_action('wppm_after_add_task_status', $wpdb->insert_id, $values); do_action('wppm_after_settings_updated', 'task_statuses');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Status added successfully.', 'taskbuilder' ),
) );
wp_die();

