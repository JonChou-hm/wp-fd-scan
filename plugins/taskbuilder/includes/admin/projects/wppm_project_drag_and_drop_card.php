<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $wpdb,$current_user, $wppmfunction;
if ( check_ajax_referer( 'wppm_project_drag_and_drop_card', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
$wppm_card = isset($_POST['el']) ? sanitize_text_field(wp_unslash($_POST['el'])) : '';
$target_container = isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';
if (!$wppm_card || !$target_container) {
	wp_die();
}
$card_prefix = 'wppm_proj_draggable_card_';
$container_prefix = 'wppm_proj_card_body_container_';
if ( strpos($wppm_card, $card_prefix) !== 0 || strpos($target_container, $container_prefix) !== 0 ) {
	wp_die();
}
$proj_id = absint( substr($wppm_card, strlen($card_prefix)) );
$status_id = absint( substr($target_container, strlen($container_prefix)) );
if ( !$proj_id || !$status_id ) {
	wp_die();
}
$project_data = $wppmfunction->get_project($proj_id);
if ( empty($project_data) ) {
	wp_send_json_error( 'Project not found', 404 );
}
$status_exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wppm_project_statuses WHERE id = %d", $status_id ) );
if ( ! $status_exists ) {
	wp_send_json_error( 'Invalid status', 400 );
}
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$can_change_status = ( ($current_user->ID && $current_user->has_cap('manage_options'))
	|| $wppm_current_user_capability=='wppm_admin'
	|| ($project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager')
	|| $wppmfunction->has_project_permission('change_project_status',$proj_id) );
if ( $can_change_status ) {
	$old_status_id = $project_data['status'];
	if ( $status_id && $status_id != $old_status_id ) {
		$wppmfunction->change_project_status( $proj_id, $status_id );
	}
	echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Success.', 'taskbuilder' ),
	) );
	wp_die();
} else {
	echo wp_json_encode( array(
		'sucess_status' => 0,
		'messege'        => esc_html__( 'You do not have permission to change this project status.', 'taskbuilder' ),
	) );
	wp_die();
}
