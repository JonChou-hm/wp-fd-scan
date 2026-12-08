<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $wpdb,$current_user, $wppmfunction;
if ( check_ajax_referer( 'wppm_drag_and_drop_card', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
$wppm_card = isset($_POST) && isset($_POST['el']) ? sanitize_text_field(wp_unslash($_POST['el'])) : '';
if (!$wppm_card) {exit;}
$target_task_status = isset($_POST) && isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';
if (!$wppm_card) {exit;}
$wppm_card_id= substr($wppm_card, 20);
if($wppmfunction->has_permission('change_task_status',$wppm_card_id)){
	$wppm_target_task_status = substr($target_task_status,25);
	$task_data = $wppmfunction->get_task($wppm_card_id);
	$task_id = $wppm_card_id;
	$old_status_id = $task_data['status'];
	$status_id = esc_sql($wppm_target_task_status);
	$wppmfunction->change_status( $task_id, $status_id);
	$change_task_value = array('prev_status'=>"$old_status_id",'new_status'=>"$status_id");
	$change_task_obj = serialize($change_task_value);
	$log_values = array('task_id'=>"$task_id",'body'=>$change_task_obj,'attachment_ids'=>"",'create_time'=>wp_date("Y-m-d h:i:sa"),'created_by'=>"$current_user->ID" );
	$wpdb->insert($wpdb->prefix . 'wppm_task_comment',$log_values);
	$log_id = esc_sql($wpdb->insert_id);
	$task_log_values = array('task_id'=>"$task_id",'comment_id'=>"$log_id",'comment_type'=>'change_task_status');
	$wpdb->insert($wpdb->prefix . 'wppm_task_comment_meta',$task_log_values);
	echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Success.', 'taskbuilder' ),
	) );
	wp_die();
}else{
	echo wp_json_encode( array(
		'sucess_status' => 0,
		'messege'        => esc_html__( 'You do not have permission to change this task status.', 'taskbuilder' ),
	) );
	wp_die();
}
