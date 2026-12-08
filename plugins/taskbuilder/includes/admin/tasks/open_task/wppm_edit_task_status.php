<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$proj_id = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$current_project_id = isset($_POST['project_id']) ? absint(sanitize_text_field(wp_unslash($_POST['project_id']))) : '' ;
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_status',$task_id))) {exit;}
$task_data = $wppmfunction->get_task($task_id);
$statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses");
$status_id   	= $task_data['status'];
$priority_id 	= $task_data['priority'];
ob_start();
?>
<form id="frm_get_task_change_status" method="post">
	<?php
	$wppm_cs_statuses = $statuses;
	$wppm_cs_name     = 'wppm_status';
	$wppm_cs_label    = __('Task Status','taskbuilder');
	$wppm_cs_current  = $status_id;
	$wppm_cs_note     = __('Pick the stage this task is in now.','taskbuilder');
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
	?>
	<?php do_action('wppm_after_edit_change_task_status',$task_id);?>
  <input type="hidden" name="action" value="wppm_set_change_task_status" />
  <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_task_status' ) ); ?>">
  <input type="hidden" id="wppm_task_id" name="task_id" value="<?php echo (esc_attr($task_id)) ?>" />
	

</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!="0")?'wppm_popup_close':'wppm_task_popup_close'?>" onclick="<?php echo ($proj_id!="0")?'wppm_modal_close();':'wppm_task_modal_close();'?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!="0")?'wppm_popup_action':'wppm_task_popup_action'?>" onclick="wppm_set_change_task_status(<?php echo (esc_js($task_id))?>,<?php echo esc_js($proj_id) ?>,<?php echo esc_js($current_project_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);
