<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $current_user,$wppmfunction,$wpdb;
if ( check_ajax_referer( 'wppm_set_change_raised_by', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_id = isset($_POST['task_id'])  ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '';
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_raised_by',$task_id))) {exit;}
$user_id = isset($_POST['user_id']) ? absint(sanitize_text_field(wp_unslash($_POST['user_id']))) : 0 ;
$task_data = $wppmfunction->get_task($task_id);
$old_user_id  = $task_data['created_by'];
// The new creator must belong to the task's project (null = task has no project).
$member_ids = $wppmfunction->get_task_project_member_ids($task_id);
if ( $user_id != $old_user_id && ( empty($user_id) || ( $member_ids !== null && ! in_array( $user_id, $member_ids, true ) ) ) ) {
	wp_send_json_error( esc_html__( 'The task creator must be a member of the task\'s project.', 'taskbuilder' ), 400 );
}
$cu_id = esc_sql($current_user->ID);
if ( $user_id != $old_user_id ){
	$wppmfunction->change_raised_by($task_id, $user_id);
	$change_creator_value = array('prev_user'=>"$old_user_id",'new_user'=>"$user_id");
	$change_creator_obj = serialize($change_creator_value);
	$task_id = esc_sql($task_id);
	$log_values = array('task_id'=>"$task_id",'body'=>$change_creator_obj,'attachment_ids'=>"",'create_time'=>wp_date("Y-m-d H:i:s"),'created_by'=>"$cu_id", );
	$wpdb->insert($wpdb->prefix . 'wppm_task_comment',$log_values);
	$log_id = esc_sql($wpdb->insert_id);
	$task_log_values = array('task_id'=>"$task_id",'comment_id'=>"$log_id",'comment_type'=>'change_task_creator');
	$wpdb->insert($wpdb->prefix . 'wppm_task_comment_meta',$task_log_values);
}