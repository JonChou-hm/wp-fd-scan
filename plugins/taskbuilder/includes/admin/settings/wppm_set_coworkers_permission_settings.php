<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
}

if ( check_ajax_referer( 'wppm_set_coworkers_permission_settings', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$wppm_create_tasks_coworkers_permission = isset($_POST) && isset(($_POST['wppm_create_tasks_coworkers_permission'])) ? sanitize_text_field(wp_unslash($_POST['wppm_create_tasks_coworkers_permission'])) : '0';
update_option('wppm_allow_coworkers_create_task',$wppm_create_tasks_coworkers_permission);
$wppm_allow_coworkers_add_checklist = isset($_POST) && isset(($_POST['wppm_allow_coworkers_add_checklist'])) ? sanitize_text_field(wp_unslash($_POST['wppm_allow_coworkers_add_checklist'])) : '0';
update_option('wppm_allow_coworkers_add_checklist',$wppm_allow_coworkers_add_checklist);
$wppm_allow_coworkers_change_task_status = isset($_POST) && isset(($_POST['wppm_allow_coworkers_change_task_status'])) ? sanitize_text_field(wp_unslash($_POST['wppm_allow_coworkers_change_task_status'])) : '0';
update_option('wppm_allow_coworkers_change_status',$wppm_allow_coworkers_change_task_status);
$wppm_allow_coworkers_assign_users = isset($_POST) && isset(($_POST['wppm_allow_coworkers_assign_users'])) ? sanitize_text_field(wp_unslash($_POST['wppm_allow_coworkers_assign_users'])) : '0';
update_option('wppm_allow_coworkers_assign_users',$wppm_allow_coworkers_assign_users);
do_action('wppm_set_coworkers_permission_settings'); do_action('wppm_after_settings_updated', 'coworkers_permission');

echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();