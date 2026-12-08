<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;


if ( check_ajax_referer( 'wppm_delete_checklist', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$checklist_id = isset($_POST) && isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : '';
if (!$checklist_id) {exit;}
$checklist_id = esc_sql($checklist_id);
$checklist_id = isset($_POST) && isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : '';
$proj_id = isset($_POST) && isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '';
$task_id = isset($_POST) && isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '';
$wppm_checklist = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist where id=%d", $checklist_id));

$user_role = $wpdb->get_var($wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users where proj_id = %d AND user_id = %d", $proj_id, $current_user->ID));

if(!($wppm_checklist->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('delete_checklist',$task_id))){
  exit;
}
$wpdb->delete($wpdb->prefix.'wppm_checklist_items', array( 'checklist_id' => "$checklist_id"));
$wpdb->delete($wpdb->prefix.'wppm_checklist', array( 'id' => "$checklist_id"));

