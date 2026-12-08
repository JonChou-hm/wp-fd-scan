<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$proj_ids  = isset($_POST['proj_ids']) ? $wppmfunction->sanitize_array($_POST['proj_ids']) : '' ;
$categories = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_categories");
ob_start();
?>
<form id="frm_get_bulk_project_change_category" method="post">
	<?php
	$wppm_cs_statuses = $categories;
	$wppm_cs_name     = 'wppm_project_category';
	$wppm_cs_label    = __('Project Category','taskbuilder');
	$wppm_cs_current  = '';
	/* translators: %d: number of selected projects */
	$wppm_cs_note     = sprintf( _n('This category will be applied to %d selected project.','This category will be applied to %d selected projects.', count( (array) $proj_ids ),'taskbuilder'), count( (array) $proj_ids ) );
	$wppm_cs_search_placeholder = __('Search category...','taskbuilder');
	$wppm_cs_empty_text         = __('No matching category','taskbuilder');
	$wppm_cs_default_color      = '#6366f1';
	include WPPM_ABSPATH.'includes/admin/wppm_status_picker.php';
        do_action('wppm_after_edit_bulk_change_project_category',$proj_ids); ?>
        <input type="hidden" name="action" value="wppm_set_bulk_change_project_category" />
        <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_change_project_category' ) ); ?>">
        <input type="hidden" id="wppm_project_ids" name="proj_ids" value="<?php echo esc_attr( implode( ',', $proj_ids ) ); ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn wppm_popup_close" onclick="wppm_modal_close();"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action" onclick="wppm_set_bulk_change_project_category();"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);

echo wp_json_encode($output);