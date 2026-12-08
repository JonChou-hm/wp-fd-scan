<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$proj_ids  = isset($_POST['proj_ids']) ? $wppmfunction->sanitize_array($_POST['proj_ids']) : '' ;
$statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_statuses");
ob_start();
?>
<form id="frm_get_bulk_project_change_status" method="post">
	<?php
	$wppm_cs_statuses = $statuses;
	$wppm_cs_name     = 'wppm_project_status';
	$wppm_cs_label    = __('Project Status','taskbuilder');
	$wppm_cs_current  = '';
	/* translators: %d: number of selected projects */
	$wppm_cs_note     = sprintf( _n('This status will be applied to %d selected project.','This status will be applied to %d selected projects.', count( (array) $proj_ids ),'taskbuilder'), count( (array) $proj_ids ) );
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
        do_action('wppm_after_edit_bulk_change_project_status',$proj_ids); ?>
        <input type="hidden" name="action" value="wppm_set_bulk_change_project_status" />
        <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_change_project_status' ) ); ?>">
        <input type="hidden" id="wppm_project_ids" name="proj_ids" value="<?php echo esc_attr( implode( ',', $proj_ids ) ); ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_bulk_change_project_status();"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);