<?php
/**
 * Gantt / Calendar drag-to-reschedule (AJAX: wppm_set_task_schedule).
 * Shifts a task's start and/or due date by whole days, keeping the time of day.
 * Same permission as editing the dates on the task page; saved through change_start_date() /
 * change_end_date(), so the usual wppm_task_updated hooks (activity, notifications, add-ons) run.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction, $current_user;
if ( check_ajax_referer( 'wppm_set_task_schedule', '_ajax_nonce', false ) != 1 ) {
  wp_send_json_error( array( 'message' => 'Unauthorised request!' ), 401 );
}
$task_id = isset( $_POST['task_id'] ) ? absint( wp_unslash( $_POST['task_id'] ) ) : 0;
if ( ! $task_id || ! ( ( $current_user->ID && $current_user->has_cap( 'manage_options' ) ) || $wppmfunction->has_permission( 'change_task_details', $task_id ) ) ) {
  wp_send_json_error( array( 'message' => __( 'You are not allowed to change this task.', 'taskbuilder' ) ), 403 );
}
$task = $wppmfunction->get_task( $task_id );
if ( empty( $task ) || ! empty( $task['is_archived'] ) ) {
  wp_send_json_error( array( 'message' => __( 'This task can not be changed.', 'taskbuilder' ) ), 400 );
}
$start_shift = isset( $_POST['start_shift'] ) ? (int) wp_unslash( $_POST['start_shift'] ) : 0;
$end_shift   = isset( $_POST['end_shift'] ) ? (int) wp_unslash( $_POST['end_shift'] ) : 0;
if ( abs( $start_shift ) > 3650 || abs( $end_shift ) > 3650 ) {
  wp_send_json_error( array( 'message' => __( 'Invalid date.', 'taskbuilder' ) ), 400 );
}
$has_date = function ( $raw ) {
  $raw = (string) $raw;
  return $raw !== '' && strpos( $raw, '0000-00-00' ) !== 0 && substr( $raw, 0, 4 ) >= '1000' && strtotime( $raw ) !== false;
};
$shift = function ( $raw, $days ) {
  $dt = new DateTime( $raw );
  if ( $days ) {
    $dt->modify( ( $days > 0 ? '+' : '' ) . $days . ' days' );
  }
  return $dt->format( 'Y-m-d H:i:s' );
};
$new_start = $has_date( $task['start_date'] ) ? $shift( $task['start_date'], $start_shift ) : null;
$new_end   = $has_date( $task['end_date'] ) ? $shift( $task['end_date'], $end_shift ) : null;
if ( $new_start && $new_end && substr( $new_start, 0, 10 ) > substr( $new_end, 0, 10 ) ) {
  wp_send_json_error( array( 'message' => __( 'The start date can not be after the due date.', 'taskbuilder' ) ), 400 );
}
if ( $new_start && $start_shift && $new_start !== $task['start_date'] ) {
  $wppmfunction->change_start_date( $task_id, $new_start );
}
if ( $new_end && $end_shift && $new_end !== $task['end_date'] ) {
  $wppmfunction->change_end_date( $task_id, $new_end );
}
wp_send_json_success( array(
  'start' => $new_start ? substr( $new_start, 0, 10 ) : null,
  'end'   => $new_end ? substr( $new_end, 0, 10 ) : null,
) );
