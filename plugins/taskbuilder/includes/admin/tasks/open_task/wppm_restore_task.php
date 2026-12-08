<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
global $current_user, $wppmfunction ,$wpdb;
$task_id  = isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : 0 ;
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task_id))) {exit;}
$values=array(
    'is_archived'=>0 // was 'is_archieved' (no such column), so restore did nothing
);
$wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>esc_sql($task_id)));
do_action('wppm_after_task_archive_changed', $task_id, 0);
do_action('wppm_task_updated', $task_id, 'is_archived', 0);