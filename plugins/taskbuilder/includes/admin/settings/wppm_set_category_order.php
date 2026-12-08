<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user, $wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {exit;}
if ( check_ajax_referer( 'wppm_set_category_order', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}
$load_orders = isset($_POST) && isset($_POST['load_orders']) && is_array($_POST['load_orders']) ? $wppmfunction->sanitize_array(wp_unslash($_POST['load_orders'])) : array();
if (is_array($load_orders)) {
    foreach($load_orders as $key=>$val){
      $result = $wpdb->query("UPDATE ".$wpdb->prefix."wppm_project_categories SET load_order=". absint($val)." WHERE id='".absint($key)."'" );
    }
}
do_action('wppm_after_set_category_order', $load_orders); do_action('wppm_after_settings_updated', 'categories');
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Category order saved.', 'taskbuilder' ),
) );
wp_die();