<?php
/**
 * Bulk Actions > Archive / Restore tasks (task list).
 * Same permission as archiving one task (wppm_update_archive_task.php): site admin or
 * has_permission('change_task_details'). Tasks the user may not change are skipped.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $current_user, $wppmfunction, $wpdb;

if ( check_ajax_referer( 'wppm_set_bulk_archive_tasks', '_ajax_nonce', false ) === false ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_ids = isset( $_POST['task_ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['task_ids'] ) ) ) ) ) : array();
if ( ! $task_ids ) {
	wp_send_json_error( 'Missing task ids', 400 );
}
// 1 = archive, 0 = restore to active.
$is_archived = ( isset( $_POST['archive'] ) && absint( $_POST['archive'] ) === 1 ) ? 1 : 0;
$changed = array();
foreach ( $task_ids as $task_id ) {
	if ( $current_user->has_cap('manage_options') || $wppmfunction->has_permission( 'change_task_details', $task_id ) ) {
		$wpdb->update( $wpdb->prefix.'wppm_task', array( 'is_archived' => $is_archived ), array( 'id' => $task_id ) );
		do_action( 'wppm_after_task_archive_changed', $task_id, $is_archived );
		do_action( 'wppm_task_updated', $task_id, 'is_archived', $is_archived );
		$changed[] = $task_id;
	}
}
do_action( 'wppm_after_bulk_archive_tasks', $changed, $is_archived );
wp_send_json_success( array( 'changed' => $changed, 'skipped' => array_values( array_diff( $task_ids, $changed ) ) ) );
