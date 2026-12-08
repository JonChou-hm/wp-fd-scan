<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_ids  = isset($_POST['task_ids']) ? $wppmfunction->sanitize_array($_POST['task_ids']) : '' ;
$priorities = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_priorities");
ob_start();
?>
<form id="frm_get_bulk_task_change_priority" method="post">
	<?php
	// Shared SaaS picker (same as bulk Change Status); it keeps a hidden native
	// <select name="wppm_task_priority">, so the saved data is unchanged.
	$wppm_cs_statuses = $priorities;
	$wppm_cs_name     = 'wppm_task_priority';
	$wppm_cs_label    = __('Task Priority','taskbuilder');
	$wppm_cs_current  = '';
	/* translators: %d: number of selected tasks */
	$wppm_cs_note     = sprintf( _n('This priority will be applied to %d selected task.','This priority will be applied to %d selected tasks.', count( (array) $task_ids ),'taskbuilder'), count( (array) $task_ids ) );
	$wppm_cs_search_placeholder = __('Search priority...','taskbuilder');
	$wppm_cs_empty_text         = __('No matching priority','taskbuilder');
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
        do_action('wppm_after_edit_bulk_change_task_priority',$task_ids); ?>
        <input type="hidden" name="action" value="wppm_set_bulk_change_task_priority" />
        <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_change_task_priority' ) ); ?>">
        <input type="hidden" id="wppm_task_ids" name="task_ids" value="<?php echo esc_attr( implode( ',', $task_ids ) ); ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_task_popup_close" onclick="wppm_task_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_task_popup_action" onclick="wppm_set_bulk_change_task_priority();"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);