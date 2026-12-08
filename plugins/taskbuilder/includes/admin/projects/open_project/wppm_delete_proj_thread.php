<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$proj_id  = isset($_POST['proj_id']) ? intval(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '' ;
$projectdata = $wppmfunction->get_project($proj_id);
$comment_id  = isset($_POST['comment_id']) ? intval(sanitize_text_field(wp_unslash($_POST['comment_id']))) : 0 ;
$project_comment = $wppmfunction->get_proj_comment($comment_id);
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_proj_comment_permission('delete_proj_thread',$proj_id,$comment_id) || ($current_user->ID && $current_user->has_cap('wppm_admin')) || ($current_user->has_cap('wppm_manager') && $projectdata['created_by']==$current_user->ID ))) {exit;}
ob_start();
?>
<form id="frm_delete_proj_thread" class="wppm-thr wppm-thr-delete">
    <div class="form-group wppm-bdp">
        <span class="wppm-bdp-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <p class="wppm-bdp-question"><?php echo esc_html_e('Are you sure to delete this thread?','taskbuilder');?></p>
        <p class="wppm-bdp-note"><?php esc_html_e('The comment and its attachments will be permanently removed. This cannot be undone.','taskbuilder'); ?></p>
    </div>
    <?php
    $wppm_thr_comment = $project_comment;
    $wppm_thr_excerpt = true;
    include WPPM_ABSPATH.'includes/admin/wppm_thread_meta.php';
    ?>
    <input type="hidden" name="action" value="wppm_set_delete_proj_thread" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_delete_proj_thread' ) ); ?>">
    <input type="hidden" name="proj_id" value="<?php echo (esc_attr($proj_id))?>" />
    <input type="hidden" name="comment_id" value="<?php echo (esc_attr($comment_id))?>" />  
</form>
<?php 
$body = ob_get_clean();
ob_start();
?>
<button type="button" class="btn wppm_modal_close" onclick="wppm_modal_close()"><?php echo esc_html_e('Cancel','taskbuilder');?></button>
<button type="button" class="btn wppm_popup_action"  onclick="wppm_set_delete_proj_thread(<?php echo esc_attr($proj_id); ?>);"><?php echo esc_html_e('Confirm','taskbuilder');?></button>
<?php
$footer = ob_get_clean();
$output = array(
  'body'   => $body,
  'footer' => $footer
);
echo wp_json_encode($output);
?>