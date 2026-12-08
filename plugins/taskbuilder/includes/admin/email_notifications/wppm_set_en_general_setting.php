<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user, $wppmfunction;
if ( check_ajax_referer( 'wppm_set_en_general_settings', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}
if (!($current_user->ID && $current_user->has_cap('wppm_admin') || $current_user->has_cap('manage_options'))) {
	exit;
}

// From Name
$from_name = isset($_POST) && isset($_POST['wppm_en_from_name']) ? sanitize_text_field(wp_unslash($_POST['wppm_en_from_name'])) : '';
update_option('wppm_en_from_name',$from_name);

// From Email
$from_email = isset($_POST) && isset($_POST['wppm_en_from_email']) ? sanitize_text_field(wp_unslash($_POST['wppm_en_from_email'])) : '';
update_option('wppm_en_from_email',$from_email);

// Block emails
$ignore_emails = isset($_POST) && isset($_POST['wppm_en_ignore_emails']) ? explode("\n", (wp_unslash($_POST['wppm_en_ignore_emails']))) : array();
$ignore_emails = $wppmfunction->sanitize_array($ignore_emails);
update_option('wppm_en_ignore_emails',$ignore_emails);

do_action('wppm_set_en_gerneral_settings'); do_action('wppm_after_settings_updated', 'email_general');

echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Settings saved.', 'taskbuilder' ),
) );
wp_die();
