<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
if ( check_ajax_referer( 'wppm_edit_checklist_item', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}

$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$item_id = isset($_POST['item_id']) ? absint(sanitize_text_field(wp_unslash($_POST['item_id']))) : '' ;
$checklist_id = isset($_POST['checklist_id']) ? absint(sanitize_text_field(wp_unslash($_POST['checklist_id']))) : '' ;
$proj_id = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : 0 ;
if(!($wppmfunction->has_permission('add_checklist',$task_id) || $current_user->has_cap('manage_options'))) {exit;}
$task_data = $wppmfunction->get_task($task_id);
$checklist_item_name = $wpdb->get_var( $wpdb->prepare("SELECT item_name FROM {$wpdb->prefix}wppm_checklist_items WHERE id=%d", $item_id));
$checklist_name = $wpdb->get_var( $wpdb->prepare("SELECT checklist_name FROM {$wpdb->prefix}wppm_checklist WHERE id=%d", $checklist_id));
ob_start();
?>
<form id="frm_get_edit_checklist_item" method="post" class="wppm-cli wppm-cli-edit">
    <?php if ( ! empty( $checklist_name ) ) { ?>
    <div class="wppm-cli-context">
      <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
      <span class="wppm-cli-context-label"><?php echo esc_html_e('Checklist','taskbuilder'); ?></span>
      <span class="wppm-cli-context-name"><?php echo esc_html( $checklist_name ); ?></span>
    </div>
    <?php } ?>
    <label class="wppm-cli-label" for="wppm_edit_checklist_item"><?php echo esc_html_e('Item name','taskbuilder'); ?></label>
    <div class="wppm-cli-field">
      <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
      <input type="text" class="wppm_edit_checklist_item form-control" name="wppm_edit_checklist_item" id="wppm_edit_checklist_item" value="<?php echo isset($checklist_item_name) ? esc_attr($checklist_item_name) :"" ?>" placeholder="<?php echo esc_attr__('Enter checklist item name','taskbuilder'); ?>" autocomplete="off">
    </div>
    <?php do_action('wppm_edit_checklist_item',$task_id,$item_id,$checklist_id);?>
    <input type="hidden" name="action" value="wppm_set_checklist_item_name" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_checklist_item_name'))?>">
    <input type="hidden" name="item_id" value="<?php echo esc_attr($item_id) ?>" />
    <input type="hidden" name="checklist_id" value="<?php echo esc_attr($checklist_id) ?>" />
    <input type="hidden" name="task_id" value="<?php echo esc_attr($task_id) ?>" />
    <input type="hidden" name="proj_id" value="<?php echo esc_attr($proj_id) ?>" />
</form>
<?php
$body = ob_get_clean();

ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_close': 'wppm_task_popup_close' ?> " onclick="<?php echo ($proj_id!=0) ? "wppm_modal_close()":"wppm_task_modal_close()"?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!="0") ? 'wppm_popup_action': 'wppm_task_popup_action' ?> " onclick="wppm_set_checklist_item_name(<?php echo esc_attr($item_id)?>,<?php echo esc_attr($checklist_id) ?>,<?php echo esc_attr($task_id) ?>);"><?php echo esc_html_e('Save','taskbuilder');?></button>
<?php
$footer = ob_get_clean();

$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode($output);
?>