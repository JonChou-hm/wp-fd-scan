<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
}
if ( check_ajax_referer( 'wppm_set_page_settings', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$page_settings = apply_filters(
    'wppm_set_page_settings',
    array(
        'task-url-page'            => isset( $_POST['task-url-page'] ) ? intval( $_POST['task-url-page'] ) : 0,
        'project-url-page'         => isset( $_POST['project-url-page'] ) ? intval( $_POST['project-url-page'] ) : 0,
        'dashboard-url-page'       => isset( $_POST['dashboard-url-page'] ) ? intval( $_POST['dashboard-url-page'] ) : 0,
        'my-tasks-url-page'        => isset( $_POST['my-tasks-url-page'] ) ? intval( $_POST['my-tasks-url-page'] ) : 0
    )
);
update_option( 'wppm-page-settings', $page_settings );
do_action('wppm_set_page_settings'); do_action('wppm_after_settings_updated', 'pages');

echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();