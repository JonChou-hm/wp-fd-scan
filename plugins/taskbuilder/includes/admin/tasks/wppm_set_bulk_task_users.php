<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
if ( check_ajax_referer( 'wppm_set_bulk_task_users', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( 'Unauthorised request!', 401 );
}

$task_ids = isset( $_POST['task_ids'] ) ? array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['task_ids'] ) ) ) ) ) : array();
if ( ! $task_ids ) {
  wp_send_json_error( 'Missing task ids', 400 );
}
$selected_users = ! empty( $_POST['user_names'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $wppmfunction->sanitize_array( $_POST['user_names'] ) ) ) ) ) : array();
$mode = ( isset( $_POST['wppm_assign_mode'] ) && sanitize_text_field( wp_unslash( $_POST['wppm_assign_mode'] ) ) === 'replace' ) ? 'replace' : 'add';
// "Add" with nobody selected changes nothing.
if ( $mode === 'add' && ! $selected_users ) {
  wp_send_json_success( array( 'updated' => array(), 'skipped' => array() ) );
}
$page_setting = get_option( 'wppm-page-settings' );
$view = isset( $page_setting['task-url-page'] ) ? $page_setting['task-url-page'] : '';
$updated = array();
$skipped = array();

foreach ( $task_ids as $task_id ) {
  if ( ! ( ( $current_user->ID && $current_user->has_cap('manage_options') ) || $wppmfunction->has_permission('assign_task_users',$task_id) ) ) {
    $skipped[] = $task_id;
    continue;
  }
  $task_data = $wppmfunction->get_task( $task_id );
  if ( empty( $task_data ) || ! empty( $task_data['is_archived'] ) ) {
    $skipped[] = $task_id;
    continue;
  }
  // Only members of the task's project can be assigned (same rule as the single-task popup).
  $project_users = array_map( 'absint', array_filter( explode( ',', (string) $wpdb->get_var( $wpdb->prepare( "SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d", absint( $task_data['project'] ) ) ) ) ) );
  $new_for_task  = array_values( array_intersect( $selected_users, $project_users ) );
  $prev_users    = array_values( array_filter( array_map( 'absint', explode( ',', (string) $task_data['users'] ) ) ) );
  $final_users   = ( $mode === 'replace' ) ? $new_for_task : array_values( array_unique( array_merge( $prev_users, $new_for_task ) ) );
  $users = implode( ',', $final_users );
  if ( $users == $task_data['users'] ) {
    continue;
  }

  // Previous assignees, read by the "assign users" email notification.
  $wppmfunction->delete_task_meta( $task_id, 'prev_assigned_task_users' );
  foreach ( $prev_users as $ass_user ) {
    $wppmfunction->add_task_meta( $task_id, 'prev_assigned_task_users', $ass_user );
  }
  $wpdb->update( $wpdb->prefix.'wppm_task', array( 'users' => $users ), array( 'id' => absint( $task_id ) ) );

  // Task history log
  $change_assign_user_obj = serialize( array( 'prev_assign_user' => (string) $task_data['users'], 'new_assign_user' => $users ) );
  $wpdb->insert( $wpdb->prefix . 'wppm_task_comment', array( 'task_id' => absint( $task_id ), 'body' => $change_assign_user_obj, 'attachment_ids' => '', 'create_time' => wp_date( "Y-m-d h:i:sa" ), 'created_by' => absint( $current_user->ID ) ) );
  $log_id = absint( $wpdb->insert_id );
  $wpdb->insert( $wpdb->prefix . 'wppm_task_comment_meta', array( 'task_id' => absint( $task_id ), 'comment_id' => $log_id, 'comment_type' => 'change_assign_user' ) );

  // In-app notification for users newly assigned to the task (not the current user).
  $task_url = esc_url( $wppmfunction->get_task_url( $task_id, $view ) );
  foreach ( array_diff( $final_users, $prev_users ) as $uid ) {
    if ( $uid == $current_user->ID ) {
      continue;
    }
    $message = sprintf(
      '%s <a class="wppm_link" href="%s" target="_blank">%s</a>',
      esc_html__( "You were assigned to a task.", "taskbuilder" ),
      $task_url,
      esc_html__( "View Task", "taskbuilder" )
    );
    $wppmfunction->wppm_insert_notification( $uid, $message, $task_url, '0', 'assign_task' );
  }

  do_action( 'wppm_set_task_users', $task_id );
  do_action( 'wppm_task_updated', absint( $task_id ), 'users', $users );
  $updated[] = $task_id;
}
do_action( 'wppm_after_set_bulk_task_users', $task_ids, $selected_users, $mode );
wp_send_json_success( array( 'updated' => $updated, 'skipped' => $skipped ) );
