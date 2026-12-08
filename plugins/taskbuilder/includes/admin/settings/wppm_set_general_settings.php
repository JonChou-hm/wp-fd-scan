<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
}
if ( check_ajax_referer( 'wppm_set_general_settings', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$wppm_task_list_view = isset($_POST) && isset(($_POST['wppm_task_list_view'])) ? sanitize_text_field(wp_unslash($_POST['wppm_task_list_view'])) : '';
update_option('wppm_default_task_list_view',$wppm_task_list_view);
$wppm_display_time_duration_project = isset($_POST) && isset(($_POST['wppm_display_time_duration_project'])) ? sanitize_text_field(wp_unslash($_POST['wppm_display_time_duration_project'])) : '0';
update_option('wppm_display_time_duration_project',$wppm_display_time_duration_project);
$wppm_display_time_duration_task = isset($_POST) && isset(($_POST['wppm_display_time_duration_task'])) ? sanitize_text_field(wp_unslash($_POST['wppm_display_time_duration_task'])) : '0';
update_option('wppm_display_time_duration_task',$wppm_display_time_duration_task);
$wppm_project_time = isset($_POST) && isset(($_POST['wppm_project_time'])) ? sanitize_text_field(wp_unslash($_POST['wppm_project_time'])) : '1';
update_option('wppm_project_time',$wppm_project_time);
$wppm_default_project_date = isset($_POST) && isset(($_POST['wppm_default_project_date'])) ? sanitize_text_field(wp_unslash($_POST['wppm_default_project_date'])) : '1';
update_option('wppm_default_project_date',$wppm_default_project_date);
$wppm_default_task_date = isset($_POST) && isset(($_POST['wppm_default_task_date'])) ? sanitize_text_field(wp_unslash($_POST['wppm_default_task_date'])) : '1';
update_option('wppm_default_task_date',$wppm_default_task_date);
$wppm_edit_tasks_permission = isset($_POST) && isset(($_POST['wppm_edit_tasks_permission'])) ? sanitize_text_field(wp_unslash($_POST['wppm_edit_tasks_permission'])) : '0';
update_option('wppm_default_edit_tasks_permission',$wppm_edit_tasks_permission);
$wppm_task_time = isset($_POST) && isset(($_POST['wppm_task_time'])) ? sanitize_text_field(wp_unslash($_POST['wppm_task_time'])) : '1';
update_option('wppm_task_time',$wppm_task_time);
$wppm_proj_status = isset($_POST) && isset(($_POST['wppm_default_proj_status'])) ? sanitize_text_field(wp_unslash($_POST['wppm_default_proj_status'])) : '1';
update_option('wppm_default_project_status',$wppm_proj_status);
$wppm_task_status = isset($_POST) && isset(($_POST['wppm_default_task_status'])) ? sanitize_text_field(wp_unslash($_POST['wppm_default_task_status'])) : '1';
update_option('wppm_default_task_status',$wppm_task_status);
$wppm_tinymce_visibility_open_project = isset($_POST) && isset(($_POST['wppm_tinymce_visibility_open_project'])) ? sanitize_text_field(wp_unslash($_POST['wppm_tinymce_visibility_open_project'])) : '1';
update_option('wppm_tinymce_visibility_open_project',$wppm_tinymce_visibility_open_project);
$wppm_tinymce_visibility_open_task = isset($_POST) && isset(($_POST['wppm_tinymce_visibility_open_task'])) ? sanitize_text_field(wp_unslash($_POST['wppm_tinymce_visibility_open_task'])) : '1';
update_option('wppm_tinymce_visibility_open_task',$wppm_tinymce_visibility_open_task);
$wppm_date_setting = isset($_POST) && isset(($_POST['wppm_date_setting'])) ? sanitize_text_field(wp_unslash($_POST['wppm_date_setting'])) : 'Y-m-d H:i:s';
update_option('wppm_date_setting',$wppm_date_setting);
$wppm_hide_completed_status_proj = isset($_POST) && isset(($_POST['wppm_hide_completed_status_proj'])) ? sanitize_text_field(wp_unslash($_POST['wppm_hide_completed_status_proj'])) : '1';
update_option('wppm_hide_completed_status_proj',$wppm_hide_completed_status_proj);
$wppm_hide_completed_status_task = isset($_POST) && isset(($_POST['wppm_hide_completed_status_task'])) ? sanitize_text_field(wp_unslash($_POST['wppm_hide_completed_status_task'])) : '1';
update_option('wppm_hide_completed_status_task',$wppm_hide_completed_status_task);
$wppm_proj_hide_comment_section = isset($_POST) && isset(($_POST['wppm_proj_comment_section'])) ? sanitize_text_field(wp_unslash($_POST['wppm_proj_comment_section'])) : '1';
update_option('wppm_proj_hide_comment_section',$wppm_proj_hide_comment_section);
$wppm_task_hide_comment_section = isset($_POST) && isset(($_POST['wppm_task_comment_section'])) ? sanitize_text_field(wp_unslash($_POST['wppm_task_comment_section'])) : '1';
update_option('wppm_task_hide_comment_section',$wppm_task_hide_comment_section);
$wppm_global_mention_comment_notification = isset($_POST) && isset(($_POST['wppm_default_global_mention_comment_notification'])) ? sanitize_text_field(wp_unslash($_POST['wppm_default_global_mention_comment_notification'])) : '1';
update_option('wppm_default_global_mention_comment_notification',$wppm_global_mention_comment_notification);
$wppm_separate_task_per_assignee = isset($_POST) && isset(($_POST['wppm_separate_task_per_assignee'])) && sanitize_text_field(wp_unslash($_POST['wppm_separate_task_per_assignee'])) == '1' ? '1' : '0';
update_option('wppm_separate_task_per_assignee',$wppm_separate_task_per_assignee);
do_action('wppm_set_general_settings'); do_action('wppm_after_settings_updated', 'general');

echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();