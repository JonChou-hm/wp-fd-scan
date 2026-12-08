<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
global $current_user, $wppmfunction ,$wpdb;
if ( check_ajax_referer( 'wppm_archive_task_ajax_nonce', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_id  = isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : 0 ;
$is_archived = (isset($_POST['is_archived']) && absint(sanitize_text_field(wp_unslash($_POST['is_archived']))) == 1) ? 0 : 1 ;
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task_id))) {exit;}
$values=array(
    'is_archived'=>esc_sql($is_archived)
);
$wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>esc_sql($task_id)));
// $is_archived: 1 = archived, 0 = restored to active.
do_action('wppm_after_task_archive_changed', $task_id, $is_archived);
do_action('wppm_task_updated', $task_id, 'is_archived', $is_archived);