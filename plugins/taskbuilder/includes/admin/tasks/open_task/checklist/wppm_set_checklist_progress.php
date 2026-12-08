<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
if ( check_ajax_referer( 'wppm_set_checklist_progress', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$checklist_id = isset($_POST) && isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : '';
if (!$checklist_id) {exit;}
$item_id = isset($_POST) && isset($_POST['item_id']) ? absint(sanitize_text_field(wp_unslash($_POST['item_id']))) : '';
$item_id = esc_sql($item_id);
if (!$item_id) {exit;}
$checked_item = isset($_POST) && isset($_POST['checked_item']) ? absint(sanitize_text_field(wp_unslash($_POST['checked_item']))) : '';
$values= array(
    'checked'=>esc_sql($checked_item)
);
$wpdb->update($wpdb->prefix.'wppm_checklist_items',$values,array('id'=>intval("$item_id"))); 
echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Success', 'taskbuilder' ),
) );
wp_die();