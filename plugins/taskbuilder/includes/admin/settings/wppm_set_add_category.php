<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wpdb;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}

if ( check_ajax_referer( 'wppm_set_add_category', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$cat_name = isset($_POST) && isset($_POST['cat_name']) ? sanitize_text_field(wp_unslash($_POST['cat_name'])) : '';
if (!$cat_name) {exit;}
$load_order = $wpdb->get_var("select max(load_order) from {$wpdb->prefix}wppm_project_categories");
$load_order = isset($load_order) ? $load_order: "";
$values=array(
	'name'=>($cat_name),
	'load_order'=> isset($load_order) ? (++$load_order) :""
);
$wpdb->insert($wpdb->prefix.'wppm_project_categories',$values);
do_action('wppm_after_add_category', $wpdb->insert_id, $cat_name); do_action('wppm_after_settings_updated', 'categories');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Category added successfully.', 'taskbuilder' ),
	) );
wp_die();

