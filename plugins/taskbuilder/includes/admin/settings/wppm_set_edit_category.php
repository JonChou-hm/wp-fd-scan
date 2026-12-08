<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}

if ( check_ajax_referer( 'wppm_set_edit_category', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$cat_id = isset($_POST) && isset($_POST['cat_id']) ? absint(sanitize_text_field(wp_unslash($_POST['cat_id']))) : 0;
$cat_id = absint($cat_id);
if (!$cat_id) {exit;}

$cat_name = isset($_POST) && isset($_POST['cat_name']) ? sanitize_text_field(wp_unslash($_POST['cat_name'])) : '';
if (!$cat_name) {exit;}

$values= array(
  'name'=>esc_sql($cat_name)
);
$wpdb->update($wpdb->prefix.'wppm_project_categories',$values,array('id'=>("$cat_id"))); 
do_action('wppm_after_edit_category', $cat_id, $cat_name); do_action('wppm_after_settings_updated', 'categories');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Success', 'taskbuilder' ),
) );
wp_die();
?>