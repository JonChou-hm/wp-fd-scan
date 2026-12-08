<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;
if (!($current_user->ID && $current_user->has_cap('wppm_admin') || $current_user->has_cap('manage_options'))) {
	exit;
}
$wppm_default_task_list_view = get_option('wppm_default_task_list_view');
$wppm_default_project_date = get_option('wppm_default_project_date');
$wppm_default_task_date = get_option('wppm_default_task_date');
$wppm_project_time = get_option('wppm_project_time');
$wppm_task_time = get_option('wppm_task_time');
$wppm_ap_settings = get_option("wppm-ap-settings");
$wppm_edit_tasks_permission = get_option('wppm_default_edit_tasks_permission');
$wppm_date_setting = get_option('wppm_date_setting');
$project_statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_statuses");
$task_statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses");
$default_proj_status = get_option('wppm_default_project_status');
$default_task_status = get_option('wppm_default_task_status');
$wppm_tinymce_visibility_open_task = get_option('wppm_tinymce_visibility_open_task');
$wppm_tinymce_visibility_open_project = get_option('wppm_tinymce_visibility_open_project');
$wppm_hide_completed_status_proj = get_option('wppm_hide_completed_status_proj');
$wppm_hide_completed_status_task = get_option('wppm_hide_completed_status_task');
$wppm_proj_hide_comment_section = get_option('wppm_proj_hide_comment_section');
$wppm_task_hide_comment_section = get_option('wppm_task_hide_comment_section');
$wppm_deafault_time_duration_project = get_option('wppm_display_time_duration_project');
$wppm_deafault_time_duration_task = get_option('wppm_display_time_duration_task');
$wppm_default_global_mention_comment_notification = get_option('wppm_default_global_mention_comment_notification');
$wppm_separate_task_per_assignee = get_option('wppm_separate_task_per_assignee', '0');
?>
<form id="wppm_frm_general_settings" method="post" action="javascript:wppm_set_general_settings();">
    <div class="wppm-help-container">
      <a href="https://taskbuilder.net/docs/general-setting/" target="_blank"><?php echo esc_attr__( 'Click here', 'taskbuilder' )?></a> <?php echo esc_attr__( 'to see the documentation!', 'taskbuilder' )?>
    </div>
    <span>
      <label><?php echo esc_html_e('Task List View','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('This selected view get applied on task list table','taskbuilder');?></p>
    <input type="radio" name="wppm_task_list_view" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_default_task_list_view))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('List View','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_task_list_view" value="0" <?php echo ((esc_attr($wppm_default_task_list_view))==0)?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Kanban View','taskbuilder');?></span>
    <hr>
    <span>
      <label><?php echo esc_html_e('Show project duration instead of start and end dates in the project list.','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide time duration of project.','taskbuilder');?></p>
    <input type="radio" name="wppm_display_time_duration_project" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_deafault_time_duration_project))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_display_time_duration_project" value="0" <?php echo ((esc_attr($wppm_deafault_time_duration_project))==0)?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <hr>
     <span>
      <label><?php echo esc_html_e('Show task duration instead of start and end dates in the task list.','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide time duration of task.','taskbuilder');?></p>
    <input type="radio" name="wppm_display_time_duration_task" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_deafault_time_duration_task))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_display_time_duration_task" value="0" <?php echo ((esc_attr($wppm_deafault_time_duration_task))==0)?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <hr>
    <span>
      <label><?php echo esc_html_e('Time in project start date and end date','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide time in start and end date of project.','taskbuilder');?></p>
    <select class="form-control" name="wppm_project_time" id="wppm_project_time">
      <option value="1" <?php selected( $wppm_project_time, '1' ); ?>>
        <?php esc_html_e( 'Show', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_project_time, '0' ); ?>>
        <?php esc_html_e( 'Hide', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Time in task start date and end date','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide time in start and end date of task.','taskbuilder');?></p>
    <select class="form-control" name="wppm_task_time" id="wppm_task_time">
      <option value="1" <?php selected( $wppm_task_time, '1' ); ?>>
        <?php esc_html_e( 'Show', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_task_time, '0' ); ?>>
        <?php esc_html_e( 'Hide', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Project start date and end date','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide start date and end date of project.','taskbuilder');?></p>
    <input type="radio" name="wppm_default_project_date" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_default_project_date))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_default_project_date" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_default_project_date))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Task start date and end date','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide start date and end date of task.','taskbuilder');?></p>
    <input type="radio" name="wppm_default_task_date" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_default_task_date))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_default_task_date" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_default_task_date))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default date format','taskbuilder');?></label>
    </span><br>
    <select class="form-control" name="wppm_date_setting" id="wppm_date_setting">
      <?php
      $date_formats = array( 'Y-m-d H:i:s','d-m-Y H:i:s','m-d-Y H:i:s','Y-m-d','d-m-Y','m-d-Y' );
      foreach ( $date_formats as $format ) :
      ?><option value="<?php echo esc_attr( $format ); ?>"
            <?php selected( $wppm_date_setting, $format ); ?>>
            <?php echo esc_html( $format ); ?>
        </option>
      <?php endforeach; ?>
    </select>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Allow co-workers to edit tasks','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default enable/disable permission for co-workers to edit tasks.','taskbuilder');?></p>
    <select class="form-control" name="wppm_edit_tasks_permission" id="wppm_edit_tasks_permission">
      <option value="1" <?php selected( $wppm_edit_tasks_permission, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_edit_tasks_permission, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default project status','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Selected status will get applied to project after creating it.','taskbuilder');?></p>
    <select class="form-control" name="wppm_default_proj_status" id="wppm_default_proj_status">
      <?php foreach ( $project_statuses as $status ) : ?>
		  <option value="<?php echo esc_attr( $status->id ); ?>"
        <?php selected( $default_proj_status, $status->id ); ?>>
        <?php echo esc_html( $status->name ); ?>
		  </option>
	    <?php endforeach; ?>
    </select>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default task status','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Selected status will get applied to task after creating it.','taskbuilder');?></p>
    <select class="form-control" name="wppm_default_task_status" id="wppm_default_task_status">
      <?php foreach ($task_statuses as $status) :
        ?>
        <option <?php echo esc_attr($default_task_status)==esc_attr($status->id) ?'selected="selected"':''?> value="<?php echo esc_attr($status->id)?>"><?php echo (esc_attr($status->name))?></option>
      <?php endforeach;?>
    </select>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Create separate task for each assigned user','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('If enabled, creating a task with multiple assigned users creates a separate copy of the task for each user.','taskbuilder');?></p>
    <select class="form-control" name="wppm_separate_task_per_assignee" id="wppm_separate_task_per_assignee">
      <option value="1" <?php selected( $wppm_separate_task_per_assignee, '1' ); ?>>
        <?php esc_html_e( 'Enable', 'taskbuilder' ); ?>
      </option>
      <option value="0" <?php selected( $wppm_separate_task_per_assignee, '0' ); ?>>
        <?php esc_html_e( 'Disable', 'taskbuilder' ); ?>
      </option>
    </select>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default Show TinyMCE editor in open project ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide TinyMCE editor in open project.','taskbuilder');?></p>
    <input type="radio" name="wppm_tinymce_visibility_open_project" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_tinymce_visibility_open_project))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_tinymce_visibility_open_project" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_tinymce_visibility_open_project))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default Show TinyMCE editor in open task ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide TinyMCE editor in open task.','taskbuilder');?></p>
    <input type="radio" name="wppm_tinymce_visibility_open_task" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_tinymce_visibility_open_task))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_tinymce_visibility_open_task" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_tinymce_visibility_open_task))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default Show/hide completed status\'s projects from project list ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide completed status\'s projects from project list.','taskbuilder');?></p>
    <input type="radio" name="wppm_hide_completed_status_proj" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_hide_completed_status_proj))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_hide_completed_status_proj" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_hide_completed_status_proj))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
    <label><?php echo esc_html_e('Default Show/hide completed status\'s tasks from task list ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide completed status\'s tasks from task list.','taskbuilder');?></p>
    <input type="radio" name="wppm_hide_completed_status_task" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_hide_completed_status_task))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_hide_completed_status_task" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_hide_completed_status_task))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>  
      <label><?php echo esc_html_e('Default show comment section in open project ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide comment section in open project.','taskbuilder');?></p>
    <input type="radio" name="wppm_proj_comment_section" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_proj_hide_comment_section))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_proj_comment_section" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_proj_hide_comment_section))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default show comment section in open task ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Default show/hide comment section in open task.','taskbuilder');?></p>
    <input type="radio" name="wppm_task_comment_section" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_task_hide_comment_section))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_task_comment_section" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_task_hide_comment_section))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <span>
      <label><?php echo esc_html_e('Default Mention Notifications ','taskbuilder');?></label>
    </span><br>
    <p class="help-block"><?php echo esc_html_e('Choose whether mention notifications are shown by default.','taskbuilder');?></p>
    <input type="radio" name="wppm_default_global_mention_comment_notification" style="margin-top: 0px;" value="1" <?php echo ((esc_attr($wppm_default_global_mention_comment_notification))==1) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Show','taskbuilder');?></span>
    <br>
    <input type="radio" name="wppm_default_global_mention_comment_notification" style="margin-top: 0px;" value="0" <?php echo ((esc_attr($wppm_default_global_mention_comment_notification))==0) ?'checked="checked"':'';?>>
    <span style="padding-left: 10px;"><?php echo esc_html_e('Hide','taskbuilder');?></span>
    <br>
    <hr>
    <button type="submit" class="wppm-submit-btn" style="background-color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-bg-color'])?>!important;color:<?php echo esc_attr($wppm_ap_settings['save-changes-button-text-color'])?>!important;"><?php echo esc_html_e('Save Changes','taskbuilder');?></button>
    <span class="wppm_submit_wait" style="display:none;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/loading_buffer.svg'); ?>" alt="edit"></span>  
    <input type="hidden" name="action" value="wppm_set_general_settings" />
    <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_general_settings' ) ); ?>">
</form>