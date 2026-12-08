<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$item_id =  isset($_POST['item_id']) ? absint(sanitize_text_field(wp_unslash($_POST['item_id']))) : '' ;
$checklist_id =  isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : '' ;
$item_label = isset($_POST['wppm_edit_checklist_item']) ? sanitize_text_field(wp_unslash($_POST['wppm_edit_checklist_item'])) : "" ;
if(!($wppmfunction->has_permission('add_checklist',$task_id) || $current_user->has_cap('manage_options'))) {exit;}
if ( check_ajax_referer( 'wppm_set_checklist_item_name', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$wpdb->update( 
    $wpdb->prefix.'wppm_checklist_items', 
    array( 
    'item_name' => esc_sql($item_label) 
    ), 
    array( 
    'id' => esc_sql($item_id)
    ) 
);