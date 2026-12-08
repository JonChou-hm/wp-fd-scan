<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
if ( check_ajax_referer( 'wppm_update_checklist_order', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
if(!($wppmfunction->has_permission('add_checklist',$task_id) || $current_user->has_cap('manage_options'))) {exit;}
$order = isset($_POST) && isset($_POST['order']) ? $wppmfunction->sanitize_array($_POST['order']) : array();
$table = $wpdb->prefix . "wppm_checklist_items";
$position = 1;
foreach ($order as $id) {
    $wpdb->update(
        $table,
        ['load_order' => $position],
        ['id' => intval($id)]
    );
    $position++;
}

echo wp_json_encode( array(
		'sucess_status' => 1,
		'messege'        => esc_html__( 'Order saved.', 'taskbuilder' ),
) );
wp_die();