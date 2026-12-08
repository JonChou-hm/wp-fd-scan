<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$project_id  = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : '' ;
$project_data = $wppmfunction->get_project($project_id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('change_project_status',$project_id) || ($project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager') || $wppm_current_user_capability=='wppm_admin')) {exit;}
$statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_statuses");
$status_id   	= $project_data['status'];
ob_start();
?>
<form id="frm_get_project_change_status" method="post">
	<?php
	$wppm_cs_statuses = $statuses;
	$wppm_cs_name     = 'wppm_project_status';
	$wppm_cs_label    = __('Project Status','taskbuilder');
	$wppm_cs_current  = $status_id;
	$wppm_cs_note     = __('Pick the stage this project is in now.','taskbuilder');
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
	?>
	<?php do_action('wppm_after_edit_change_project_status',$project_id);?>
  <input type="hidden" name="action" value="wppm_set_change_project_status" />
  <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_project_status' ) ); ?>">
  <input type="hidden" id="wppm_project_id" name="project_id" value="<?php echo (esc_attr($project_id)); ?>" />
	

</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_change_project_status(<?php echo esc_js($project_id)?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);
