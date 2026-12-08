<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
if ( check_ajax_referer( 'wppm_edit_checklist', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$task_id      = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : 0 ;
$checklist_id = isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : 0 ;
$proj_id      = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : 0 ;
$wppm_checklist = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist WHERE id=%d AND task_id=%d", $checklist_id, $task_id));
if ( empty( $wppm_checklist ) ) {exit;}
$user_role = $wpdb->get_var($wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users where proj_id = %d AND user_id = %d", $proj_id, $current_user->ID));
// Same rule as the "Delete Checklist" link next to it in the open task view.
if(!($wppm_checklist->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('edit_checklist',$task_id))){
  exit;
}
$item_count = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wppm_checklist_items WHERE checklist_id=%d", $checklist_id));
ob_start();
?>
<form id="frm_get_edit_checklist" method="post" class="wppm-cli wppm-cli-edit" onsubmit="return false;">
    <div class="wppm-cli-context">
      <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
      <span class="wppm-cli-context-label"><?php echo esc_html_e('Items','taskbuilder'); ?></span>
      <span class="wppm-cli-context-name"><?php echo esc_html( $item_count ); ?></span>
    </div>
    <label class="wppm-cli-label" for="wppm_edit_checklist_name"><?php echo esc_html_e('Checklist name','taskbuilder'); ?></label>
    <div class="wppm-cli-field">
      <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
      <input type="text" class="form-control" name="wppm_edit_checklist_name" id="wppm_edit_checklist_name" maxlength="200" value="<?php echo esc_attr( $wppm_checklist->checklist_name ); ?>" placeholder="<?php echo esc_attr__('Enter checklist name','taskbuilder'); ?>" autocomplete="off">
    </div>
    <?php do_action('wppm_edit_checklist',$task_id,$checklist_id);?>
    <input type="hidden" name="action" value="wppm_set_checklist_name" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_checklist_name'))?>">
    <input type="hidden" name="checklist_id" value="<?php echo esc_attr($checklist_id) ?>" />
    <input type="hidden" name="task_id" value="<?php echo esc_attr($task_id) ?>" />
    <input type="hidden" name="proj_id" value="<?php echo esc_attr($proj_id) ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!=0) ? 'wppm_popup_close': 'wppm_task_popup_close' ?>" onclick="<?php echo ($proj_id!=0) ? "wppm_modal_close()":"wppm_task_modal_close()"?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!=0) ? 'wppm_popup_action': 'wppm_task_popup_action' ?>" onclick="wppm_set_checklist_name(<?php echo esc_attr($checklist_id) ?>,<?php echo esc_attr($task_id) ?>,<?php echo esc_attr($proj_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode($output);
