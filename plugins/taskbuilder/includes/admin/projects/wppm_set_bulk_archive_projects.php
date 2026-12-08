<?php
/**
 * Bulk Actions > Archive / Restore projects (project list).
 * Same permission as archiving one project (wppm_update_archive_project.php): site admin,
 * Taskbuilder admin, or the project's creator. Projects the user may not change are skipped.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user, $wppmfunction, $wpdb;

if ( check_ajax_referer( 'wppm_set_bulk_archive_projects', '_ajax_nonce', false ) === false ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
$proj_ids = isset( $_POST['proj_ids'] ) ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['proj_ids'] ) ) ) ) ) : array();
if ( ! $proj_ids ) {
    wp_send_json_error( 'Missing project ids', 400 );
}
// 1 = archive, 0 = restore to active.
$is_archived = ( isset( $_POST['archive'] ) && absint( $_POST['archive'] ) === 1 ) ? 1 : 0;
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$changed = array();
foreach ( $proj_ids as $project_id ) {
    $project_data = $wppmfunction->get_project( $project_id );
    if ( empty( $project_data ) ) {
        continue;
    }
    if ( $wppm_current_user_capability == 'wppm_admin' || $current_user->has_cap('manage_options') || $project_data['created_by'] == $current_user->ID ) {
        $wpdb->update( $wpdb->prefix.'wppm_project', array( 'is_archived' => $is_archived ), array( 'id' => $project_id ) );
        do_action( 'wppm_after_project_archive_changed', $project_id, $is_archived );
        do_action( 'wppm_project_updated', $project_id, 'is_archived', $is_archived );
        $changed[] = $project_id;
    }
}
do_action( 'wppm_after_bulk_archive_projects', $changed, $is_archived );
wp_send_json_success( array( 'changed' => $changed, 'skipped' => array_values( array_diff( $proj_ids, $changed ) ) ) );
