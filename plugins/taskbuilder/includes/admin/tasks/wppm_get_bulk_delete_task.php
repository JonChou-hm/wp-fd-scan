<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_ids  = isset($_POST['task_ids']) ? $wppmfunction->sanitize_array($_POST['task_ids']) : '' ;
$wppm_users_role = get_option('wppm_user_role');
ob_start();
?>
<form id="frm_delete_bulk_tasks">
    <div class="form-group wppm-bdp">
        <span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <p class="wppm-bdp-question"><?php echo esc_html_e('Are you sure to delete these tasks?','taskbuilder');?></p>
        <p class="wppm-bdp-note"><?php
            /* translators: %d: number of selected tasks */
            echo esc_html( sprintf( _n('%d selected task, along with its subtasks, checklists, comments and attachments, will be permanently deleted. This cannot be undone.','%d selected tasks, along with their subtasks, checklists, comments and attachments, will be permanently deleted. This cannot be undone.', count( (array) $task_ids ),'taskbuilder'), count( (array) $task_ids ) ) );
        ?></p>
    </div>
    <input type="hidden" name="action" value="wppm_set_delete_bulk_tasks" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_delete_bulk_tasks'))?>">
    <input type="hidden" id="wppm_task_ids" name="task_ids" value="<?php echo esc_attr( implode( ',', $task_ids ) ); ?>" />
</form>
<?php
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_task_popup_close"  onclick="wppm_task_modal_close();"><?php echo esc_html_e('Cancel','taskbuilder');?></button>
<button type="button" class="btn wppm_task_popup_action" onclick="wppm_set_delete_bulk_tasks();"><?php echo esc_html_e('Confirm','taskbuilder');?></button>
<?php
$footer = ob_get_clean();
$response = array(
    'body'      => $body,
    'footer'    => $footer
);
echo wp_json_encode($response);