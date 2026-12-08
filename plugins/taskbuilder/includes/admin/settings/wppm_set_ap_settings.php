<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;

if (!($current_user->ID && $current_user->has_cap('manage_options') || ($current_user->ID && $current_user->has_cap('wppm_admin')))) {
	exit;
}

if ( check_ajax_referer( 'wppm_set_ap_settings', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}

$tab_background_color = isset( $_POST['tab-background-color'] ) ? sanitize_text_field( wp_unslash( $_POST['tab-background-color'] ) ) : '';
if ( ! $tab_background_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$tab_text_color = isset( $_POST['tab-text-color'] ) ? sanitize_text_field( wp_unslash( $_POST['tab-text-color'] ) ) : '';
if ( ! $tab_text_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$add_new_button_bg_color = isset( $_POST['add-new-button-bg-color'] ) ? sanitize_text_field( wp_unslash( $_POST['add-new-button-bg-color'] ) ) : '';
if ( ! $add_new_button_bg_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$add_new_button_text_color = isset( $_POST['add-new-button-text-color'] ) ? sanitize_text_field( wp_unslash( $_POST['add-new-button-text-color'] ) ) : '';
if ( ! $add_new_button_text_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$add_new_button_hover_color = isset( $_POST['add-new-button-hover-color'] ) ? sanitize_text_field( wp_unslash( $_POST['add-new-button-hover-color'] ) ) : '';
if ( ! $add_new_button_hover_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$save_changes_button_bg_color = isset( $_POST['save-changes-button-bg-color'] ) ? sanitize_text_field( wp_unslash( $_POST['save-changes-button-bg-color'] ) ) : '';
if ( ! $save_changes_button_bg_color ) {
    wp_send_json_error( 'Bad request', 400 );
}

$save_changes_button_text_color = isset( $_POST['save-changes-button-text-color'] ) ? sanitize_text_field( wp_unslash( $_POST['save-changes-button-text-color'] ) ) : '';
if ( ! $save_changes_button_text_color ) {
    wp_send_json_error( 'Bad request', 400 );
}
// update_option() compares with the current value; read the stored one, not the
// modern colors WPPM_Functions::wppm_modern_ap_settings() may show instead.
remove_filter( 'option_wppm-ap-settings', array( 'WPPM_Functions', 'wppm_modern_ap_settings' ) );
update_option(
    'wppm-ap-settings',
    array(
        'tab-background-color'  => $tab_background_color,
        'tab-text-color' => $tab_text_color ,
        'add-new-button-bg-color'=>$add_new_button_bg_color,
        'add-new-button-text-color'=>$add_new_button_text_color,
        'add-new-button-hover-color'=>$add_new_button_hover_color,
        'save-changes-button-bg-color'=>$save_changes_button_bg_color,
        'save-changes-button-text-color'=>$save_changes_button_text_color
    )
);
// Saved by an admin: from now on these colors render exactly as stored
// (see WPPM_Functions::wppm_modern_ap_settings()).
update_option( 'wppm-ap-settings-saved', 1 );
do_action('wppm_set_ap_settings'); do_action('wppm_after_settings_updated', 'appearance');

echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();