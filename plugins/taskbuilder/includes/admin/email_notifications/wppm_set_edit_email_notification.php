<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $current_user, $wppmfunction;
if ( check_ajax_referer( 'wppm_set_edit_email_notification', '_ajax_nonce', false ) != 1 ) {
    wp_send_json_error( 'Unauthorised request!', 401 );
}

if ( ! current_user_can('wppm_admin') && ! current_user_can('manage_options') ) {
    wp_send_json_error( 'Permission denied', 403 );
}
$wppm_email_notificatins = get_option('wppm_email_notification');
$term_id = isset($_POST['id'])
    ? absint( wp_unslash( $_POST['id'] ) )
    : 0;
$term_id = isset($_POST) && isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : 0;
if(!$term_id) die();
$type = isset($_POST) && isset($_POST['wppm_en_type']) ? sanitize_text_field(wp_unslash($_POST['wppm_en_type'])) : '';
$subject = isset($_POST) && isset($_POST['wppm_en_subject']) ? sanitize_text_field(wp_unslash($_POST['wppm_en_subject'])) : '';
$allowed_tags = array( 'br' => array(), 'abbr' => array('title' => array(),), 'p' => array(), 'strong' => array(), 'a' => array('href' => array(), 'title' => array(),'target'=> array(), 'rel'=>array()),'em' =>array(),'span' =>array(), 'blockquote'=>array('cite'  => array(),),'div' => array('class' => array(),'title' => array(),'style' => array(),),'ul'=>array(),'li'=>array(),'ol'=>array(),'img' => array( 'alt'=> array(),'class' => array(),'height' => array(),'src'=> array(),'width'=> array(),));
$body = '';

if ( !empty( $_POST['wppm_en_body'] ) ) {
    $body = wp_kses_post(
        wp_unslash( $_POST['wppm_en_body'] )
    );
}
$recipients = isset($_POST) && isset($_POST['wppm_en_recipients']) ? $wppmfunction->sanitize_array($_POST['wppm_en_recipients']) : array();
foreach($wppm_email_notificatins as $key=>$val){
	if($key==$term_id){
		$val['type'] = $type;
		$val['subject'] = $subject;
		$val['body'] = $body;
		$val['recipients'] = $recipients;
		$wppm_email_notificatins[$key] = $val;
		update_option('wppm_email_notification',$wppm_email_notificatins);
	}
}

do_action('wppm_set_edit_email_notification',$term_id); do_action('wppm_after_settings_updated', 'email_notification');
echo wp_json_encode( array(
    'sucess_status' => 1,
    'messege'        => esc_html__( 'Email Notification updated successfully.', 'taskbuilder' ),
) );
wp_die();