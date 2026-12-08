<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
if ( check_ajax_referer( 'wppm_add_new_subtask', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_id = isset($_POST) && isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '';
if (!$task_id) {exit;}

$parent_task = $wppmfunction->get_task($task_id);
if (empty($parent_task)) {exit;}
// Subtasks are only one level deep - adding a subtask under an existing subtask is not allowed.
if (!empty($parent_task['parent_task_id'])) {exit;}

if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('add_new_task',$task_id))) {
  exit;
}

$subtask_name = isset($_POST) && isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '';
if (!$subtask_name) {exit;}

$args = array(
  'name'=>$subtask_name,
  'wppm_task_project'=>$parent_task['project'],
  'parent_task_id'=>$task_id
);

// Description
if ( !empty( $_POST['wppm_subtask_description'] ) ) {
  $args['wppm_task_description'] = wp_kses_post( wp_unslash( $_POST['wppm_subtask_description'] ) );
}

// Status - must be a real status row, otherwise fall back to the default.
$subtask_status = isset($_POST['wppm_subtask_status']) ? absint(sanitize_text_field(wp_unslash($_POST['wppm_subtask_status']))) : 0;
if ($subtask_status) {
  $subtask_status_exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", $subtask_status));
  if ($subtask_status_exists) {
    $args['status'] = $subtask_status;
  }
}

// Due date
$subtask_due_date = isset($_POST['wppm_subtask_due_date']) ? sanitize_text_field(wp_unslash($_POST['wppm_subtask_due_date'])) : '';
if ($subtask_due_date) {
  $args['wppm_task_end_date'] = wp_date("Y-m-d H:i:s", strtotime($subtask_due_date));
}

// Assignees
if ( isset( $_POST['wppm_subtask_user_names'] ) && is_array( $_POST['wppm_subtask_user_names'] ) ) {
  $subtask_users = array_unique( array_map( 'absint', wp_unslash( $_POST['wppm_subtask_user_names'] ) ) );
  $subtask_users = array_filter( $subtask_users );
  if ( $subtask_users ) {
    $args['user_names'] = $subtask_users;
  }
}

$args = apply_filters( 'wppm_before_create_subtask_args', $args, $task_id);
$subtask_id = WPPM_Functions::create_task($args);
do_action('wppm_after_task_created', $subtask_id);
do_action('wppm_after_subtask_created', $subtask_id, $task_id);
