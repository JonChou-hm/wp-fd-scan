<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $current_user,$wppmfunction;
$id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
$proj_id = isset($_POST['proj_id']) ? sanitize_text_field(wp_unslash($_POST['proj_id'])) : '';
$project_id = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash($_POST['project_id'])) : '';
$task_data = $wppmfunction->get_task($id);
$project_data = $wppmfunction->get_project($proj_id);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if(!(($current_user->ID && $current_user->has_cap('manage_options')) || ($wppmfunction->has_permission('delete_task',$id)) || $wppm_current_user_capability == 'wppm_admin'|| $project_data['created_by']==$current_user->ID )){
    exit;
}
ob_start();
?>
<?php
// What goes with the task (wppm_set_delete_task -> delete_task_and_children).
$wppm_dt_subtasks = !empty($task_data) && empty($task_data['parent_task_id']) ? count( (array) $wppmfunction->get_subtasks($id) ) : 0;
?>
<form id="frm_delete_task" onsubmit="return false;">
    <div class="form-group wppm-bdp wppm-dtask">
        <span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <p class="wppm-bdp-question"><?php echo esc_html_e('Are you sure to delete this task?','taskbuilder');?></p>
        <?php if ( !empty($task_data['task_name']) ) { ?>
            <span class="wppm-dtask-name"><span class="wppm-dtask-id">#<?php echo esc_html($id); ?></span><?php echo esc_html($task_data['task_name']); ?></span>
        <?php } ?>
        <ul class="wppm-dtask-list">
            <?php if ( $wppm_dt_subtasks > 0 ) { ?>
                <li><?php
                    /* translators: %d: number of subtasks */
                    echo esc_html( sprintf( _n('%d subtask','%d subtasks',$wppm_dt_subtasks,'taskbuilder'), $wppm_dt_subtasks ) );
                ?></li>
            <?php } ?>
            <li><?php esc_html_e('Checklists','taskbuilder'); ?></li>
            <li><?php esc_html_e('Comments & attachments','taskbuilder'); ?></li>
        </ul>
        <p class="wppm-bdp-note"><?php esc_html_e('The task and everything above will be permanently deleted. This cannot be undone.','taskbuilder'); ?></p>
    </div>
    <input type="hidden" name="action" value="wppm_set_delete_task" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_delete_task'))?>">
    <input type="hidden" name="task_id" value="<?php echo (esc_attr($id))?>" />
</form>
<?php
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn <?php echo (($proj_id!="0"))?'wppm_popup_close':'wppm_task_popup_close'?>"  onclick="<?php echo (($proj_id!=0))?'wppm_modal_close();':'wppm_task_modal_close();'?>"><?php echo esc_html_e('Cancel','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!="0")?'wppm_popup_action':'wppm_task_popup_action'?>" onclick="wppm_set_delete_task(<?php echo esc_attr($proj_id) ?>, <?php echo esc_attr($project_id) ?>);"><?php echo esc_html_e('Delete','taskbuilder');?></button>
<?php
$footer = ob_get_clean();
$response = array(
    'body'      => $body,
    'footer'    => $footer
);
echo wp_json_encode($response);
