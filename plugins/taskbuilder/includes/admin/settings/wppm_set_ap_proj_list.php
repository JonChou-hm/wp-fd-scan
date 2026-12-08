<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;

if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'wppm_admin' ) ) {
    wp_send_json_error( 'Unauthorized', 403 );
}

if ( check_ajax_referer( 'wppm_set_ap_proj_list', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}

$fields = array(
    'list-header-button-background-color',
    'list-header-button-hover-color',
    'list-header-button-text-color',
    'list-header-background-color',
    'list-header-text-color',
    'list-item-odd-background-color',
    'list-item-odd-text-color',
    'list-item-even-background-color',
    'list-item-even-text-color',
    'list-item-hover-background-color',
    'list-item-hover-text-color',
);

$clean = array();

foreach ( $fields as $field ) {
    if ( empty( $_POST[ $field ] ) ) {
        wp_send_json_error( 'Bad request', 400 );
    }

    $value = sanitize_hex_color( wp_unslash( $_POST[ $field ] ) );

    if ( empty( $value ) ) {
        wp_send_json_error( 'Invalid color value', 400 );
    }

    $clean[ $field ] = $value;
}

update_option( 'wppm-ap-project-list', $clean );
// Saved by an admin: from now on these colors render exactly as stored
// (see WPPM_Functions::wppm_apply_modern_list_header()).
update_option( 'wppm-ap-project-list-saved', 1 );

do_action('wppm_set_ap_proj_list_settings'); do_action('wppm_after_settings_updated', 'appearance_project_list');
echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();