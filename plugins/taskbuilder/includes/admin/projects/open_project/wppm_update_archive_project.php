<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}
global $current_user, $wppmfunction ,$wpdb;
if ( check_ajax_referer( 'wppm_archive_project_ajax_nonce', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
$project_id  = isset($_POST['project_id']) ? absint(sanitize_text_field(wp_unslash($_POST['project_id']))) : 0 ;
$project_data = $wppmfunction->get_project($project_id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$is_archived = (isset($_POST['is_archived']) && absint(sanitize_text_field(wp_unslash($_POST['is_archived']))) == 1) ? 0 : 1 ;
if( $wppm_current_user_capability == 'wppm_admin' ||  $current_user->has_cap('manage_options') || $project_data['created_by']==$current_user->ID){
    $values=array(
        'is_archived'=>$is_archived
    );
    $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>$project_id));
    // $is_archived: 1 = archived, 0 = restored to active.
    do_action('wppm_after_project_archive_changed', $project_id, $is_archived);
    do_action('wppm_project_updated', $project_id, 'is_archived', $is_archived);
}