<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_ids  = isset($_POST['task_ids']) ? $wppmfunction->sanitize_array($_POST['task_ids']) : '' ;
$statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses");
ob_start();
?>
<form id="frm_get_bulk_task_change_status" method="post">
	<?php
	$wppm_cs_statuses = $statuses;
	$wppm_cs_name     = 'wppm_task_status';
	$wppm_cs_label    = __('Task Status','taskbuilder');
	$wppm_cs_current  = '';
	/* translators: %d: number of selected tasks */
	$wppm_cs_note     = sprintf( _n('This status will be applied to %d selected task.','This status will be applied to %d selected tasks.', count( (array) $task_ids ),'taskbuilder'), count( (array) $task_ids ) );
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
        do_action('wppm_after_edit_bulk_change_task_status',$task_ids); ?>
        <input type="hidden" name="action" value="wppm_set_bulk_change_task_status" />
        <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_change_task_status' ) ); ?>">
        <input type="hidden" id="wppm_task_ids" name="task_ids" value="<?php echo esc_attr( implode( ',', $task_ids ) ); ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_task_popup_close" onclick="wppm_task_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_task_popup_action" onclick="wppm_set_bulk_change_task_status();"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);