<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$proj_id  = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$comment_id  = isset($_POST['comment_id']) ? absint(sanitize_text_field(wp_unslash($_POST['comment_id']))) : 0 ;
$task_comment = $wppmfunction->get_task_comment($comment_id);
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_comment_permission('delete_task_thread',$task_id,$comment_id))) {exit;}
ob_start();
?>
<form id="frm_delete_task_thread" class="wppm-thr wppm-thr-delete">
    <div class="form-group wppm-bdp">
        <span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <p class="wppm-bdp-question"><?php echo esc_html_e('Are you sure to delete this thread?','taskbuilder');?></p>
        <p class="wppm-bdp-note"><?php esc_html_e('The comment and its attachments will be permanently removed. This cannot be undone.','taskbuilder'); ?></p>
    </div>
    <?php
    $wppm_thr_comment = $task_comment;
    $wppm_thr_excerpt = true;
    include WPPM_ABSPATH.'includes/admin/wppm_thread_meta.php';
    ?>
    <input type="hidden" name="action" value="wppm_set_delete_thread" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_delete_thread' ) ); ?>">
    <input type="hidden" name="task_id" value="<?php echo (esc_attr($task_id))?>" />
    <input type="hidden" name="comment_id" value="<?php echo (esc_attr($comment_id))?>" />  
</form>
<?php 
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn <?php echo ($proj_id!=0)?'wppm_modal_close':'wppm_task_modal_close'?>" onclick="<?php echo ($proj_id!=0)?'wppm_modal_close();':'wppm_task_modal_close();'?>"><?php echo esc_html_e('Close','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!=0)?'wppm_popup_action':'wppm_task_popup_action'?>" onclick="wppm_set_delete_thread(<?php echo (esc_js($task_id)); ?>,<?php echo esc_js($proj_id); ?>);"><?php echo esc_html_e('Confirm','taskbuilder');?></button>
<?php
$footer = ob_get_clean();
$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode($output);
?>