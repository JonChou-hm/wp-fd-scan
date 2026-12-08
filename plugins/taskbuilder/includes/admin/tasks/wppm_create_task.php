<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;

// Task name
$name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
if($name) $args['name'] = $name;

// Description
$task_description = '';
if ( !empty( $_POST['wppm_task_description'] ) ) {
    $task_description = wp_kses_post(
        wp_unslash( $_POST['wppm_task_description'] )
    );
}
if($task_description) $args['wppm_task_description'] = $task_description;

//project
$wppm_task_project = isset($_POST['wppm_task_project'])
    ? absint( wp_unslash( $_POST['wppm_task_project'] ) )
    : 0;
if($wppm_task_project) $args['wppm_task_project'] = $wppm_task_project;

//Task start date
$text = isset($_POST['wppm_task_start_date']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_start_date'])) : '';
if($text) $args['wppm_task_start_date'] = wp_date("Y-m-d H:i:s" ,strtotime($text));

//Task end date
$text2 = isset($_POST['wppm_task_end_date']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_end_date'])) : '';
if($text2) $args['wppm_task_end_date'] = wp_date("Y-m-d H:i:s" ,strtotime($text2));

// Priority
$task_priority = isset($_POST['wppm_create_task_priority']) ? intval(sanitize_text_field(wp_unslash($_POST['wppm_create_task_priority']))) : '';
if($task_priority) $args['wppm_create_task_priority'] = $task_priority;

//Assign user
$arrVal = array();
if ( isset( $_POST['user_names'] ) && is_array( $_POST['user_names'] ) ) {
    $arrVal = array_map(
        'absint',
        wp_unslash( $_POST['user_names'] )
    );
    $arrVal = array_unique( $arrVal );
}
if($arrVal) $args['user_names'] = $wppmfunction->sanitize_array($arrVal);

// Status (set when the form was opened from a Kanban column "+"); otherwise the default status is used.
$wppm_task_status = isset($_POST['wppm_task_status']) ? absint(wp_unslash($_POST['wppm_task_status'])) : 0;
if($wppm_task_status && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", $wppm_task_status ) )){
    $args['status'] = $wppm_task_status;
}

$args = apply_filters( 'wppm_before_create_task_args', $args);

// Create separate task for each assigned user if enabled in settings
if ( get_option('wppm_separate_task_per_assignee') == '1' && !empty($args['user_names']) && count($args['user_names']) > 1 ) {
    foreach ( $args['user_names'] as $user_id ) {
        $user_args = $args;
        $user_args['user_names'] = array( $user_id );
        $task_id = WPPM_Functions::create_task($user_args);
        do_action('wppm_after_task_created', $task_id);
    }
} else {
    $task_id = WPPM_Functions::create_task($args);
    do_action('wppm_after_task_created', $task_id);
}
