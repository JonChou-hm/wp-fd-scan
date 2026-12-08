<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
if ( check_ajax_referer( 'wppm_set_checklist_name', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_id        = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : 0 ;
$checklist_id   = isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : 0 ;
$proj_id        = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : 0 ;
$checklist_name = isset($_POST['wppm_edit_checklist_name']) ? sanitize_text_field(wp_unslash($_POST['wppm_edit_checklist_name'])) : '' ;
if ( $checklist_name === '' ) {exit;}
$wppm_checklist = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist WHERE id=%d AND task_id=%d", $checklist_id, $task_id));
if ( empty( $wppm_checklist ) ) {exit;}
$user_role = $wpdb->get_var($wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users where proj_id = %d AND user_id = %d", $proj_id, $current_user->ID));
if(!($wppm_checklist->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('edit_checklist',$task_id))){
  exit;
}
$wpdb->update(
    $wpdb->prefix.'wppm_checklist',
    array( 'checklist_name' => mb_substr( $checklist_name, 0, 200 ) ),
    array( 'id' => $checklist_id ),
    array( '%s' ),
    array( '%d' )
);
do_action( 'wppm_after_checklist_name_changed', $checklist_id, $task_id, $checklist_name );
