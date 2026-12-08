<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $current_user,$wppmfunction;
$task_id     = isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : '' ;
$proj_id = isset($_POST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_POST['proj_id']))) : '';
$project_id = isset($_POST['project_id']) ? absint(sanitize_text_field(wp_unslash($_POST['project_id']))) : '' ;

if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('clone_task',$task_id))) {
 exit;
}
$task_name     = $wppmfunction->get_task_fields($task_id,'task_name');
ob_start();

?>
<form id="frm_edit_clone_task_name" class="wppm-cln" onsubmit="return false;">
    <div class="wppm-cln-hero">
      <span class="wppm-cln-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg></span>
      <span class="wppm-cln-hero-text">
        <span class="wppm-cln-hero-title"><?php esc_html_e('Duplicate this task','taskbuilder'); ?></span>
        <span class="wppm-cln-hero-sub"><?php
          /* translators: %s: task id */
          echo esc_html( sprintf( __('A new task is created from #%s.','taskbuilder'), $task_id ) );
        ?></span>
      </span>
    </div>
    <div class="form-group wppm-cln-field">
      <label for="task_name"><?php esc_html_e('New task name','taskbuilder'); ?></label>
      <input type="text" id="task_name"class="form-control" name="task_name" value="<?php echo esc_attr($task_name); ?>" autocomplete="off"/>
    </div>
    <div class="wppm-cln-copies">
      <span class="wppm-cln-copies-label"><?php esc_html_e('Copied to the new task','taskbuilder'); ?></span>
      <ul class="wppm-cln-chips">
        <li><?php esc_html_e('Description','taskbuilder'); ?></li>
        <li><?php esc_html_e('Project','taskbuilder'); ?></li>
        <li><?php esc_html_e('Dates','taskbuilder'); ?></li>
        <li><?php esc_html_e('Status & priority','taskbuilder'); ?></li>
        <li><?php esc_html_e('Assignees','taskbuilder'); ?></li>
        <li><?php esc_html_e('Checklists','taskbuilder'); ?></li>
        <li><?php esc_html_e('Comments & attachments','taskbuilder'); ?></li>
        <?php
        // Subtasks are cloned too (with their own checklists and comments), unless this is itself a subtask.
        $wppm_cln_task     = $wppmfunction->get_task($task_id);
        $wppm_cln_parent   = !empty($wppm_cln_task['parent_task_id']) ? $wppm_cln_task['parent_task_id'] : 0;
        $wppm_cln_subtasks = empty($wppm_cln_parent) ? count( (array) $wppmfunction->get_subtasks($task_id) ) : 0;
        if ( $wppm_cln_subtasks > 0 ) { ?>
          <li><?php
            /* translators: %d: number of subtasks */
            echo esc_html( sprintf( _n('%d subtask','%d subtasks',$wppm_cln_subtasks,'taskbuilder'), $wppm_cln_subtasks ) );
          ?></li>
        <?php } ?>
      </ul>
    </div>
    <input type="hidden" name="action" value="wppm_set_clone_task" />
    <input type="hidden" name="task_id" value="<?php echo esc_attr($task_id) ?>" />
    <input type="hidden" name="project_id" value="<?php echo esc_attr($project_id) ?>" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_set_clone_task'))?>">
</form>
<script>
jQuery(function(){
  var $name = jQuery('#frm_edit_clone_task_name #task_name');
  setTimeout(function(){ $name.trigger('focus').trigger('select'); }, 50);
  // Enter = the Clone button (the form itself never submits).
  $name.on('keydown', function(e){
    if (e.key === 'Enter') {
      e.preventDefault();
      jQuery('.wppm-cln-confirm').first().trigger('click');
    }
  });
});
</script>

<?php

$body = ob_get_clean();

ob_start();

?>
<button type="button" class="btn <?php echo (($proj_id!=0))?'wppm_popup_close':'wppm_task_popup_close'?>" onclick="<?php echo (($proj_id!=0))?'wppm_modal_close();':'wppm_task_modal_close();'?>"><?php esc_html_e('Cancel','taskbuilder');?></button>
<button type="button" class="btn <?php echo ($proj_id!=0)?'wppm_popup_action':'wppm_task_popup_action'?> wppm-cln-confirm" onclick="wppm_set_clone_task(<?php echo esc_attr($proj_id)?>,<?php echo esc_attr($project_id)?>)"><?php esc_html_e('Clone Task','taskbuilder');?></button>
<?php

$footer = ob_get_clean();

$response = array(
    'body'      => $body,
    'footer'    => $footer
);

echo wp_json_encode($response);
?>