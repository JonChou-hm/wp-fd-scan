<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;
$id = isset($_POST) && isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : "0";
$page = isset($_POST) && isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
$task_list_view = get_option('wppm_default_task_list_view');
$project_id = isset($_POST) && isset($_POST['project_id']) ? intval(sanitize_text_field($_POST['project_id'])) : "0";
$wppm_default_task_date = get_option('wppm_default_task_date');
$wppm_task_time = get_option('wppm_task_time');
$appearance_settings = get_option("wppm-ap-individual-task");
$wppm_tinymce_visibility_open_task = get_option('wppm_tinymce_visibility_open_task');
$settings = get_option("wppm-ap-modal");
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$wppm_date_setting = get_option('wppm_date_setting');
$wppm_task_hide_comment_section = get_option('wppm_task_hide_comment_section');
$wppm_deafault_time_duration_task = get_option('wppm_display_time_duration_task');
$url_auth = false;
$auth_id = $wppmfunction->wppm_get_auth_code($id);
$auth_id = sanitize_text_field($auth_id);
// url authentication.
$auth_code = isset( $_POST['auth-code'] ) ? sanitize_text_field( wp_unslash($_POST['auth-code'] ) ) : ''; // phpcs:ignore
if ( ! $auth_code ) {
  $auth_code = isset( $_POST['auth_code'] ) ? sanitize_text_field( wp_unslash($_POST['auth_code'] ) ) : ''; // phpcs:ignore
}

if ( $auth_code && $auth_id == $auth_code ) {
  $url_auth = true;
}
if (!(($current_user->ID && $current_user->has_cap('manage_options')) || ($wppmfunction->has_permission('view_task',$id)) || ($url_auth==true))) {  ?>
  <div style="text-align:center;padding:20px 0;">
    <h6><?php esc_attr_e( 'Unauthorized access!', 'taskbuilder' ); ?></h6>
    <a href="<?php echo esc_url( admin_url('admin.php?page=wppm-tasks') ); ?>" class="btn btn-success btn-sm"><?php esc_html_e( 'Go to Task List', 'taskbuilder' ); ?></a>
  </div>
  <?php
  wp_die();
}
$proj_id = isset($_POST) && isset($_POST['proj_id']) ? intval(sanitize_text_field(wp_unslash($_POST['proj_id']))) : 0;
$current_date = wp_date('Y-m-d');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$cu_id = absint($current_user->ID);
if(!empty($id)){
  $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task where id=%d",$id));
  $project_data = $wppmfunction->get_project($task->project);
  $task_comment = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_comment where task_id=%d ORDER BY create_time DESC",$id));
  $orderby_proj_sql = (sanitize_sql_orderby( "create_time DESC" ));
  $task_comment = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_comment where task_id=%d ORDER BY ". $orderby_proj_sql,$id));
  $task_proj = isset($task->project) ? absint($task->project) :"";
  $task_id = isset($task->id) ? absint($task->id):"";
}
$user_role = $wpdb->get_var( $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users where proj_id = %d AND user_id = %d",$task_proj,$cu_id));
if(!empty($task_proj)){
  $project_name = $wpdb->get_var( $wpdb->prepare("SELECT project_name FROM {$wpdb->prefix}wppm_project where id= %d",$task_proj));
}
$wppm_checklist=$wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist where task_id=%d",$task_id));
if(!empty($task->status)){
  $task_status_var = absint($task->status);
  $task_status = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_statuses where id=%d",$task_status_var));
}
if(!empty($task->priority)){
  $task_priority_var = absint($task->priority);
  $task_priority = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_priorities where id=%d",$task_priority_var));
}
if(!empty($task->users)){
  $users = explode(",",$task->users);
} 

if(!empty($task->description)){
  $task_description = !empty($task->description) ? wp_kses_post(wpautop($task->description)) : '';
}

if($wppm_task_time == 1){
  $tsDate = new DateTime($task->start_date);
  $teDate = new DateTime($task->end_date);
  if($task->start_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $task_start_date = '0000-00-00 00:00:00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $task_start_date = '00-00-0000 00:00:00';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $task_start_date = '00-00-0000 00:00:00';
    }else{
      $task_start_date = '0000-00-00 00:00:00';
    }
  }if($task->end_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $task_end_date = '0000-00-00 00:00:00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $task_end_date = '00-00-0000 00:00:00';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $task_end_date = '00-00-0000 00:00:00';
    }else{
      $task_end_date = '0000-00-00 00:00:00';
    }
  }if($task->start_date!='0000-00-00 00:00:00'){
    if(!empty($wppm_date_setting)){
      $task_start_date = $tsDate->format($wppm_date_setting);
    }else{
      $task_start_date = isset($task->start_date)? $task->start_date:"";
    }
  }
  if($task->end_date!='0000-00-00 00:00:00'){
    if(!empty($wppm_date_setting)){
      $task_end_date = $teDate->format($wppm_date_setting);
    }else{
      $task_end_date = isset($task->end_date) ? $task->end_date: "" ;
    }
  }
} elseif($wppm_task_time == 0){
    $tsDate = isset($task->start_date) ? new DateTime($task->start_date): "";
    $teDate = isset($task->end_date) ? new DateTime($task->end_date):"";
    $task_start_date = !empty($tsDate) ? $tsDate->format( $wppm_date_setting):"";
    $task_end_date =  !empty($teDate) ? $teDate->format( $wppm_date_setting):"";
    if($task->start_date=='0000-00-00 00:00:00'){
      if($wppm_date_setting=='Y-m-d H:i:s'){
        $task_start_date = '0000-00-00';
      }elseif($wppm_date_setting=='d-m-Y H:i:s'){
        $task_start_date = '00-00-0000';
      }elseif($wppm_date_setting=='m-d-Y H:i:s'){
        $task_start_date = '00-00-0000';
      }else{
        $task_start_date = '0000-00-00';
      }
    }
    if($task->end_date=='0000-00-00 00:00:00'){
      if($wppm_date_setting=='Y-m-d H:i:s'){
        $task_end_date = '0000-00-00';
      }elseif($wppm_date_setting=='d-m-Y H:i:s'){
        $task_end_date = '00-00-0000';
      }elseif($wppm_date_setting=='m-d-Y H:i:s'){
        $task_end_date = '00-00-0000';
      }
      else{
        $task_end_date = '0000-00-00';
      }
    }if($task->start_date!='0000-00-00 00:00:00'){
        if($wppm_date_setting=='Y-m-d H:i:s'){
          $task_start_date = $tsDate->format('Y-m-d');
        }elseif($wppm_date_setting=='d-m-Y H:i:s'){
          $task_start_date = $tsDate->format('d-m-Y');
        }elseif($wppm_date_setting=='m-d-Y H:i:s'){
          $task_start_date = $tsDate->format('m-d-Y');
        }else{
          $task_start_date = $tsDate->format('Y-m-d');
        }
    }if($task->end_date!='0000-00-00 00:00:00'){
      if($wppm_date_setting=='Y-m-d H:i:s'){
          $task_end_date = $teDate->format('Y-m-d');
        }elseif($wppm_date_setting=='d-m-Y H:i:s'){
          $task_end_date = $teDate->format('d-m-Y');
        }elseif($wppm_date_setting=='m-d-Y H:i:s'){
          $task_end_date = $teDate->format('m-d-Y');
        }else{
          $task_end_date = $teDate->format('Y-m-d');
        }
    }
}
$flag = false;
$wppm_task_fillter = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task where id=%d",$id));
if(!empty($wppm_task_fillter)){
  foreach($wppm_task_fillter as $key_filter=>$val_filter){
      $val_array = (array) $val_filter;
      $tusers =  $val_array['users'];
      $tusers_arr = explode(',',$tusers);
      $tproject_id = $val_array['project'];
      $tproject_id = absint($tproject_id);
      if(!empty($tusers) && in_array($current_user->ID,$tusers_arr)){
        $project_user_role = $wpdb->get_var( $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d",$tproject_id,$cu_id));
        $project_users = $wpdb->get_var( $wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d",$tproject_id));
        $project_users_arr = explode(',',(string)$project_users);
        if((!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)){
          $flag= true;
          break;
        }
      }
  }
}
$project_creator = $wpdb->get_var( $wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}wppm_project WHERE created_by = %d",$cu_id));
?>
<form id="wppm_open_task" method="post" class="wppm-ot-shell">
  <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
    <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success"> <span class="wppm_alert_text"></span>
  </div>
  <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
    <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"> <span class="wppm_alert_text"></span>
  </div>
  <?php
  // Where "Task List" goes back to: the project's tasks when opened inside a project,
  // otherwise the task list / grid / project kanban the task was opened from.
  if($proj_id==0){
    $task_list_function = '';
    if (($project_id!=0)) {
      $task_list_function = "wppm_back_to_project_tasks( {$project_id})";
    }
    if (empty($project_id) && $task_list_view == 1) {
      $task_list_function = "wppm_get_task_list('', {$project_id})";
    }
    if(empty($task_list_view) && empty($project_id)) {
      $task_list_function = "wppm_view_task_search_filter('', '', {$project_id})";
    }
  } else {
    $task_list_function = "wppm_get_project_tasks(".absint($proj_id).")";
  }
  ?>
  <div class="wppm_headers row wppm-ot-header">
      <div class="col-sm-8 wppm-ot-toolbar">
        <div class="wppm-ot-headline">
        <?php if(!empty($task_list_function)){ ?>
          <span class="wppm-ot-back" id="wppm_ot_back_to_list" role="button" tabindex="0" title="<?php echo esc_attr__('Task List','taskbuilder'); ?>" onclick="<?php echo esc_attr($task_list_function); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><span class="dashicons dashicons-arrow-left-alt2"></span><span><?php echo esc_html_e('Task List','taskbuilder');?></span></span>
        <?php } ?>
        <?php /* One line, like the project header: ‹ Task List / project / Task #id */ ?>
        <div class="wppm-ot-heading wppm-ot-crumbs">
          <?php if(!empty($project_name)){ ?>
            <span class="wppm-ot-crumb-sep" aria-hidden="true">/</span>
            <span class="wppm-ot-crumb" title="<?php echo esc_attr($project_name); ?>"><span class="dashicons dashicons-portfolio"></span><?php echo esc_html($project_name); ?></span>
          <?php } ?>
          <span class="wppm-ot-crumb-sep" aria-hidden="true">/</span>
          <span class="wppm-heading-inline" aria-current="page">
            <?php echo esc_html__('Task','taskbuilder');?> <span class="wppm-ot-crumb-id">#<?php echo esc_html( $task->id ); ?></span>
          </span>
        </div>
        </div>
        <div class="wppm-ot-actions" data-wppm-more="<?php esc_attr_e('More actions','taskbuilder'); ?>" data-wppm-keep="#wppm_add_new_task_btn,#wppm_ai_task_summary_btn"><?php
        // AI summary of this task (Settings -> AI Assistant); hidden when not set up or not allowed.
        if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::summary_button( 'task', (int) $task_id, 'wppm-ai-ot-btn' ); }
        if(($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',$task_id) || ($flag==true) || $project_creator!="") && $task->is_archived!=1){
          $style = "display:inline;";
        }else{
          $style = "display:none;";
        }
        $style = apply_filters('wppm_add_new_task_btn_style_open_task_form',$style);
        if(($wppm_task_fillter && (!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)) || $wppm_current_user_capability == 'wppm_admin'|| $wppm_current_user_capability == 'wppm_manager' ||  $current_user->has_cap('manage_options') || $project_data['created_by']==$current_user->ID){
          $archive_style= "display:inline;";
        }else{
          $archive_style= "display:none;";
        }
        if($proj_id==0) { 
          ?> <span onclick="wppm_add_new_task(<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" class="wppm_add_new_task_btn" id="wppm_add_new_task_btn" style="<?php echo esc_attr($style)?>" title="<?php esc_attr_e( 'Create Task', 'taskbuilder' ); ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span class="wppm-ot-btn-label"><?php esc_html_e('Add New','taskbuilder'); ?></span></span>
        <?php } 
        else{ ?>
            <span class="wppm_add_new_task_btn" id="wppm_add_new_task_btn" title="<?php esc_attr_e( '"Create Task', 'taskbuilder' ); ?>" onclick="wppm_create_project_task(<?php echo esc_attr($proj_id) ?>)" style="<?php echo esc_attr($style) ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span class="wppm-ot-btn-label"><?php esc_html_e('Add New','taskbuilder'); ?></span></span>
        <?php } ?>
        <?php if($proj_id==0) { ?>
                <span class="wppm-task-list-btn" id="wppm_task_list_btn" title="<?php esc_attr_e( 'Task List', 'taskbuilder' ); ?>"onclick="<?php echo esc_attr($task_list_function) ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/></svg></span>
        <?php } 
        else{
          ?>
          <span class="wppm-task-list-btn" id="wppm_task_list_btn" title="<?php esc_attr_e( 'Task List', 'taskbuilder' ); ?>" onclick="wppm_get_project_tasks(<?php echo esc_attr($proj_id) ?>)"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/></svg></span>
        <?php } ?>
        <?php $style = ((($current_user->ID && $current_user->has_cap('manage_options')) || ($wppmfunction->has_permission('delete_task',$id)) || $wppm_current_user_capability == 'wppm_admin'|| $project_data['created_by']==$current_user->ID ) && $user_role != 3) ? "display:inline":"display:none"; ?>
        <?php $clone_style = ((($current_user->ID && $current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin') || ($wppmfunction->has_permission('clone_task',$id)) || $project_data['created_by']==$current_user->ID ) && $task->is_archived!=1 && $user_role != 3) ? "display:inline":"display:none"; ?>
        <?php $ar_css = ($task->is_archived==1) ? "display:none;" : "display:inline"; ?>
        <span class="wppm-dashboard-btn" id="wppm_dashboard_btn" title="<?php esc_attr_e( 'Dashboard', 'taskbuilder' ); ?>" onclick="wppm_get_project_tasks(<?php echo esc_attr($proj_id) ?>)">
          <a href="<?php echo esc_url( WPPM_Functions::wppm_dashboard_url() ); ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg></a>
        </span>
        <span class="wppm-delete_task_btn" id="wppm_delete_task_btn" title="Delete Task" onclick="wppm_get_delete_task(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" style="<?php echo esc_attr($style) ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg></span>
        <span class="wppm-clone_task_btn" id="wppm_clone_task_btn" title="Clone Task" onclick="wppm_clone_task(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id)?>,<?php echo esc_attr($project_id) ?>)" style="<?php echo esc_attr($clone_style) ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg></span>
        <span class="wppm-print_task_btn" id="wppm_print_task_btn" title="Print Task" onclick="wppm_print_task(<?php echo esc_attr($id) ?>)"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="<?php echo esc_attr($ar_css);?>"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/></svg></span>
        <span class="wppm-archieve_task_btn" id="wppm_archieve_task_btn" title="<?php echo ($task->is_archived==1 ) ? 'Restore Task' : 'Archive Task'; ?>" onclick="wppm_get_archive_task(<?php echo esc_attr($id) ?>,<?php echo esc_attr($task->is_archived) ?>,<?php echo esc_attr($project_id) ?>,<?php echo esc_attr($proj_id) ?>,this)" style="<?php echo esc_attr($archive_style) ?>"
          data-name="<?php echo esc_attr($task->task_name); ?>"
          data-title="<?php echo ($task->is_archived==1) ? esc_attr__('Restore Task','taskbuilder') : esc_attr__('Archive Task','taskbuilder'); ?>"
          data-question="<?php echo ($task->is_archived==1) ? esc_attr__('Restore this task?','taskbuilder') : esc_attr__('Archive this task?','taskbuilder'); ?>"
          data-note="<?php echo ($task->is_archived==1) ? esc_attr__('The task returns to the task lists and can be edited again.','taskbuilder') : esc_attr__('The task leaves the task lists (find it under the Archived filter) and is locked for editing. Nothing is deleted, and you can restore it at any time.','taskbuilder'); ?>"
          data-confirm="<?php echo ($task->is_archived==1) ? esc_attr__('Restore','taskbuilder') : esc_attr__('Archive','taskbuilder'); ?>"
          data-cancel="<?php esc_attr_e('Cancel','taskbuilder'); ?>"
          data-wait="<?php esc_attr_e('Please wait ...','taskbuilder'); ?>"><svg class="wppm-ot-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/></svg></span>
        <input type="hidden" name="wppm_archive_task_ajax_nonce" id="wppm_archive_task_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_archive_task_ajax_nonce' ) ); ?>">
        <div class="menu" id="wppmprint_menu" onclick="event.stopPropagation();">
          <a href="#" id="wppm_openPDF" onclick="wppm_open_pdf(<?php echo esc_attr($id) ?>)">🖨️ <?php echo esc_html_e('Open In Browser','taskbuilder');?></a>
          <a href="#" id="wppm_downloadPDF" onclick="wppm_download_pdf(<?php echo esc_attr($id) ?>)">💾 <?php echo esc_html_e('Download PDF','taskbuilder');?></a>
        </div>
        <?php do_action('wppm_individual_task_button',$id);?>
        </div>
        <script>if (typeof wppm_toolbar_more_init === "function") { wppm_toolbar_more_init(); }</script>
        </div>
  </div>
  <div id="wppm_load_individual_task_container" class="row">
    <div class="col-sm-8 wppm_body col-md-9 wppm-ot-main">
      <div class="wppm_task_details_container wppm-ot-card wppm-ot-details">
        <div class="row">
          <div class="col-sm-12">
            <?php
            // Edit levels on the overview:
            //   properties below the title -> direct inline editing (one field at a time)
            //   "Quick Edit"               -> several key fields together (wppm_get_task_quick_edit)
            //   "Edit Task"                -> the full Edit Task Details dialog
            // Each uses the same permission as the endpoint that saves it.
            $wppm_ot_live        = ($task->is_archived != 1 && $user_role != 3);
            $wppm_ot_can_details = $wppm_ot_live && ($current_user->has_cap('manage_options') || $wppmfunction->has_permission('change_task_details',$id));
            $wppm_ot_can_status  = $wppm_ot_live && ($current_user->has_cap('manage_options') || $wppmfunction->has_permission('change_status',$id));
            $wppm_ot_can_users   = $wppm_ot_live && ($current_user->has_cap('manage_options') || $wppmfunction->has_permission('assign_task_users',$id));
            $wppm_ot_can_full    = (($wppmfunction->has_permission('change_task_details',$id) || $current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin') && $task->is_archived!=1);
            ?>
            <div class="wppm-ot-title-row">
              <span class="wppm_task_label"> <?php echo isset($task->task_name) ? esc_html($task->task_name ):"" ?></span>
              <?php if ( $wppm_ot_can_details || $wppm_ot_can_status || $wppm_ot_can_users || $wppm_ot_can_full ) { ?>
                <div class="wppm-ot-title-actions">
                  <?php if ( $wppm_ot_can_details || $wppm_ot_can_status || $wppm_ot_can_users ) { ?>
                    <button type="button" class="wppm-ot-quick-edit" onclick="wppm_task_quick_edit(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>,'<?php echo esc_js(__('Quick Edit','taskbuilder')); ?>')"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e('Quick Edit','taskbuilder'); ?></button>
                  <?php } ?>
                  <?php if ( $wppm_ot_can_full ) { ?>
                    <span id="wppm_individual_edit_task_subject" role="button" tabindex="0" title="<?php esc_attr_e('Edit all task details','taskbuilder'); ?>" onclick="wppm_edit_task_details(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" class="btn btn-sm wppm_action_btn wppm-ot-full-edit"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""><span><?php esc_html_e('Edit Task','taskbuilder'); ?></span></span>
                  <?php } ?>
                </div>
              <?php } ?>
            </div>
            <?php
            // Property bar data.
            $wppm_ot_statuses   = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses ORDER BY load_order ASC");
            $wppm_ot_priorities = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_priorities ORDER BY load_order ASC");
            $wppm_ot_proj_users = !empty($project_data['users']) ? explode(',', $project_data['users']) : array();
            $wppm_ot_assignees  = array();
            foreach ( (array) (isset($users) ? $users : array()) as $wppm_ot_uid ) {
              if ( $wppm_ot_uid && in_array($wppm_ot_uid, $wppm_ot_proj_users) && !in_array((int) $wppm_ot_uid, $wppm_ot_assignees, true) ) {
                $wppm_ot_assignees[] = (int) $wppm_ot_uid;
              }
            }
            $wppm_ot_has_due = !empty($task->end_date) && strpos((string) $task->end_date, '0000-00-00') !== 0;
            $wppm_ot_due_ts  = $wppm_ot_has_due ? strtotime($task->end_date) : 0;
            $wppm_ot_due_txt = $wppm_ot_has_due ? wp_date( (wp_date('Y', $wppm_ot_due_ts) === wp_date('Y')) ? 'M j' : 'M j, Y', $wppm_ot_due_ts ) : '';
            $wppm_ot_overdue = $wppm_ot_has_due && $task->status != 4 && substr($task->end_date, 0, 10) < $current_date;
            ?>
            <div class="wppm-ot-title-meta wppm-ot-props"
              data-task="<?php echo esc_attr($id); ?>"
              data-proj="<?php echo esc_attr($proj_id); ?>"
              data-project="<?php echo esc_attr($project_id); ?>"
              data-task-project="<?php echo esc_attr($task->project); ?>"
              data-nonce-status="<?php echo esc_attr( wp_create_nonce('wppm_set_change_task_status') ); ?>"
              data-nonce-details="<?php echo esc_attr( wp_create_nonce('wppm_set_change_task_details') ); ?>"
              data-nonce-end="<?php echo esc_attr( wp_create_nonce('wppm_set_change_task_end_date') ); ?>">
              <span class="wppm-ot-id">#<?php echo esc_html($task->id); ?></span>

              <!-- Project (move the task; same project list and endpoint as Edit Task Details) -->
              <?php
              $wppm_ot_projects = array();
              if ( $wppm_ot_can_details ) {
                $wppm_ot_proj_order = sanitize_sql_orderby( "project_name" );
                if ( $current_user->has_cap('manage_options') ) {
                  $wppm_ot_projects = $wpdb->get_results("SELECT id, project_name FROM {$wpdb->prefix}wppm_project ORDER BY $wppm_ot_proj_order");
                } else {
                  $wppm_ot_projects = $wpdb->get_results( $wpdb->prepare(
                    "SELECT Proj.id, Proj.project_name
                     FROM {$wpdb->prefix}wppm_project AS Proj
                     LEFT JOIN {$wpdb->prefix}wppm_project_meta AS proj_meta ON Proj.id = proj_meta.project_id
                     WHERE FIND_IN_SET(%d, Proj.users)
                       OR (proj_meta.meta_key = 'public_project' AND proj_meta.meta_value = 1)
                     GROUP BY Proj.id",
                    $current_user->ID
                  ) . " ORDER BY $wppm_ot_proj_order" );
                }
              }
              $wppm_ot_can_move = $wppm_ot_can_details && count( (array) $wppm_ot_projects ) > 1;
              ?>
              <div class="wppm-ot-prop wppm-ot-prop-project">
                <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft" <?php echo $wppm_ot_can_move ? 'aria-haspopup="true" aria-expanded="false" onclick="wppm_ot_prop_menu(this, event)"' : 'disabled'; ?> title="<?php echo esc_attr__('Project','taskbuilder'); ?>">
                  <span class="dashicons dashicons-portfolio"></span><span class="wppm-ot-prop-text"><?php echo !empty($project_name) ? esc_html($project_name) : esc_html__('No project','taskbuilder'); ?></span>
                  <?php if ( $wppm_ot_can_move ) { ?><span class="wppm-ot-prop-caret" aria-hidden="true"></span><?php } ?>
                </button>
                <?php if ( $wppm_ot_can_move ) { ?>
                  <div class="wppm-ot-prop-menu wppm-ot-prop-menu-wide" role="menu">
                    <span class="wppm-ot-prop-menu-title"><?php esc_html_e('Move to project','taskbuilder'); ?></span>
                    <?php if ( count($wppm_ot_projects) > 8 ) { ?>
                      <input type="text" class="wppm-ot-prop-search" placeholder="<?php esc_attr_e('Search projects...','taskbuilder'); ?>" autocomplete="off" oninput="wppm_ot_prop_filter(this)" onclick="event.stopPropagation();">
                    <?php } ?>
                    <?php foreach ( $wppm_ot_projects as $wppm_ot_pj ) {
                      $on = ( (int) $wppm_ot_pj->id === (int) $task->project ); ?>
                      <button type="button" role="menuitemradio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($wppm_ot_pj->id); ?>" data-name="<?php echo esc_attr( strtolower($wppm_ot_pj->project_name) ); ?>" onclick="wppm_ot_set_project(this)">
                        <span class="dashicons dashicons-portfolio wppm-ot-menu-icon"></span><span class="wppm-ot-menu-label"><?php echo esc_html($wppm_ot_pj->project_name); ?></span>
                      </button>
                    <?php } ?>
                    <span class="wppm-ot-prop-menu-empty" hidden><?php esc_html_e('No matching project','taskbuilder'); ?></span>
                    <span class="wppm-ot-prop-menu-note"><?php esc_html_e('Assignees who are not members of the new project are removed.','taskbuilder'); ?></span>
                  </div>
                <?php } ?>
              </div>

              <!-- Status -->
              <div class="wppm-ot-prop wppm-ot-prop-status">
                <button type="button" class="wppm-ot-prop-btn wppm-ot-pill" <?php echo $wppm_ot_can_status ? 'aria-haspopup="true" aria-expanded="false" onclick="wppm_ot_prop_menu(this, event)"' : 'disabled'; ?>
                  title="<?php echo esc_attr__('Status','taskbuilder'); ?>"
                  style="background-color:<?php echo esc_attr(isset($task_status->bg_color) ? $task_status->bg_color : '#f1f5f9'); ?>;color:<?php echo esc_attr(isset($task_status->color) ? $task_status->color : '#334155'); ?>;">
                  <span class="wppm-ot-pill-dot"></span><?php echo !empty($task_status->name) ? esc_html($task_status->name) : esc_html__('No status','taskbuilder'); ?>
                  <?php if ( $wppm_ot_can_status ) { ?><span class="wppm-ot-prop-caret" aria-hidden="true"></span><?php } ?>
                </button>
                <?php if ( $wppm_ot_can_status ) { ?>
                  <div class="wppm-ot-prop-menu" role="menu">
                    <span class="wppm-ot-prop-menu-title"><?php esc_html_e('Change status','taskbuilder'); ?></span>
                    <?php foreach ( (array) $wppm_ot_statuses as $wppm_ot_st ) {
                      $on = isset($task_status->id) && (int) $wppm_ot_st->id === (int) $task_status->id; ?>
                      <button type="button" role="menuitemradio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($wppm_ot_st->id); ?>" onclick="wppm_ot_set_status(this)">
                        <span class="wppm-ot-menu-dot" style="background-color:<?php echo esc_attr($wppm_ot_st->bg_color); ?>"></span><?php echo esc_html($wppm_ot_st->name); ?>
                      </button>
                    <?php } ?>
                  </div>
                <?php } ?>
              </div>

              <!-- Priority -->
              <div class="wppm-ot-prop wppm-ot-prop-priority">
                <button type="button" class="wppm-ot-prop-btn wppm-ot-pill<?php echo empty($task_priority->name) ? ' is-empty' : ''; ?>" <?php echo $wppm_ot_can_details ? 'aria-haspopup="true" aria-expanded="false" onclick="wppm_ot_prop_menu(this, event)"' : 'disabled'; ?>
                  title="<?php echo esc_attr__('Priority','taskbuilder'); ?>"
                  <?php if ( !empty($task_priority->name) ) { ?>style="background-color:<?php echo esc_attr($task_priority->bg_color); ?>;color:<?php echo esc_attr($task_priority->color); ?>;"<?php } ?>>
                  <span class="dashicons dashicons-flag"></span><?php echo !empty($task_priority->name) ? esc_html($task_priority->name) : esc_html__('No priority','taskbuilder'); ?>
                  <?php if ( $wppm_ot_can_details ) { ?><span class="wppm-ot-prop-caret" aria-hidden="true"></span><?php } ?>
                </button>
                <?php if ( $wppm_ot_can_details ) { ?>
                  <div class="wppm-ot-prop-menu" role="menu">
                    <span class="wppm-ot-prop-menu-title"><?php esc_html_e('Change priority','taskbuilder'); ?></span>
                    <button type="button" role="menuitemradio" aria-checked="<?php echo empty($task_priority->id) ? 'true' : 'false'; ?>" data-value="" onclick="wppm_ot_set_priority(this)">
                      <span class="wppm-ot-menu-dot is-none"></span><?php esc_html_e('None','taskbuilder'); ?>
                    </button>
                    <?php foreach ( (array) $wppm_ot_priorities as $wppm_ot_pr ) {
                      $on = isset($task_priority->id) && (int) $wppm_ot_pr->id === (int) $task_priority->id; ?>
                      <button type="button" role="menuitemradio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($wppm_ot_pr->id); ?>" onclick="wppm_ot_set_priority(this)">
                        <span class="wppm-ot-menu-dot" style="background-color:<?php echo esc_attr($wppm_ot_pr->bg_color); ?>"></span><?php echo esc_html($wppm_ot_pr->name); ?>
                      </button>
                    <?php } ?>
                  </div>
                  <!-- Sent back unchanged with a priority change: the details endpoint always rewrites the description. -->
                  <textarea class="wppm-ot-props-description" hidden aria-hidden="true" tabindex="-1"><?php echo esc_textarea( isset($task->description) ? $task->description : '' ); ?></textarea>
                <?php } ?>
              </div>

              <!-- Assignees -->
              <div class="wppm-ot-prop wppm-ot-prop-users">
                <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft" <?php echo $wppm_ot_can_users ? 'onclick="wppm_ot_edit_users(this)"' : 'disabled'; ?> title="<?php echo esc_attr__('Assignees','taskbuilder'); ?>">
                  <?php if ( !empty($wppm_ot_assignees) ) { ?>
                    <span class="wppm-ot-prop-avatars">
                      <?php foreach ( array_slice($wppm_ot_assignees, 0, 3) as $wppm_ot_uid ) {
                        $wppm_ot_ud = get_userdata($wppm_ot_uid);
                        echo get_avatar($wppm_ot_uid, 40, 'mysteryman', $wppm_ot_ud ? $wppm_ot_ud->display_name : '');
                      } ?>
                    </span>
                    <span class="wppm-ot-prop-text"><?php
                      $wppm_ot_first = get_userdata($wppm_ot_assignees[0]);
                      $wppm_ot_more  = count($wppm_ot_assignees) - 1;
                      echo esc_html( $wppm_ot_first ? $wppm_ot_first->display_name : '' );
                      if ( $wppm_ot_more > 0 ) { echo ' <em>+' . esc_html($wppm_ot_more) . '</em>'; }
                    ?></span>
                  <?php } else { ?>
                    <span class="dashicons dashicons-admin-users"></span><span class="wppm-ot-prop-text"><?php esc_html_e('Unassigned','taskbuilder'); ?></span>
                  <?php } ?>
                </button>
              </div>

              <!-- Due date -->
              <div class="wppm-ot-prop wppm-ot-prop-due">
                <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft<?php echo $wppm_ot_overdue ? ' is-overdue' : ''; ?>" <?php echo $wppm_ot_can_details ? '' : 'disabled'; ?>
                  data-value="<?php echo $wppm_ot_has_due ? esc_attr(substr($task->end_date, 0, 16)) : ''; ?>"
                  title="<?php echo $wppm_ot_overdue ? esc_attr__('Overdue','taskbuilder') : esc_attr__('Due date','taskbuilder'); ?>">
                  <span class="dashicons dashicons-calendar-alt"></span><span class="wppm-ot-prop-text"><?php echo $wppm_ot_has_due ? esc_html($wppm_ot_due_txt) : esc_html__('No due date','taskbuilder'); ?></span>
                </button>
                <?php if ( $wppm_ot_can_details ) { ?>
                  <!-- The date picker lives on this hidden input (flatpickr turns its element into
                       type="text"; on a <button> that would make it submit the task form). -->
                  <input type="text" class="wppm-ot-due-input" tabindex="-1" aria-hidden="true" autocomplete="off">
                <?php } ?>
              </div>

              <?php if($task->is_archived==1){ ?>
                <span class="wppm-ot-chip"><span class="dashicons dashicons-archive"></span><?php echo esc_html__('Archived','taskbuilder'); ?></span>
              <?php } ?>
            </div>
              <?php if(!empty($task->parent_task_id)){
                $wppm_parent_task = $wpdb->get_row( $wpdb->prepare("SELECT id, task_name FROM {$wpdb->prefix}wppm_task where id=%d",absint($task->parent_task_id)));
                if(!empty($wppm_parent_task)){
                  $wppm_can_convert_subtask = (($current_user->has_cap('manage_options') || $wppmfunction->has_permission('delete_task',$id)) && $task->is_archived!=1);
                  ?>
                  <div class="wppm_subtask_parent_link">
                    <?php echo esc_html_e('Subtask of','taskbuilder');?>
                    <a href="#" onclick="wppm_open_subtask(<?php echo esc_attr($wppm_parent_task->id) ?>,<?php echo esc_attr($proj_id) ?>);return false;"><?php echo esc_html($wppm_parent_task->task_name); ?></a>
                    <?php if($wppm_can_convert_subtask){ ?>
                      &nbsp;|&nbsp;<a href="#" onclick="wppm_convert_subtask_to_task(<?php echo esc_attr($id) ?>,<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>);return false;"><?php echo esc_html_e('Convert to Task','taskbuilder');?></a>
                      <input type="hidden" name="wppm_convert_subtask_to_task_ajax_nonce" id="wppm_convert_subtask_to_task_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_convert_subtask_to_task' ) ); ?>">
                    <?php } ?>
                  </div>
              <?php }
              } ?>
          </div>
        </div>
        <?php
        // Details: compact label / value tiles (Project, Created, Start / End or Duration, Priority),
        // then Description and the custom fields (add-on, via the hook below) as their own sections.
        // An empty Start / End date stays visible as "Not set" only for users who can edit it
        // (same ids, nonces and date pickers as before).
        $wppm_ot_dates_editable = ( ( $current_user->ID && $current_user->has_cap('manage_options') ) || $wppmfunction->has_permission('change_task_details', $task->id) );
        $wppm_ot_no_date        = function( $raw ) { return empty($raw) || preg_match( '/^0{2,4}-0{2}-0{2,4}/', (string) $raw ); };
        $wppm_ot_has_start      = ! $wppm_ot_no_date( isset($task->start_date) ? $task->start_date : '' );
        ?>
        <div class="wppm-op-section wppm-op-facts-section">
          <dl class="wppm-op-facts">
          <?php if ( ! empty($project_name) ) { ?>
          <div class="wppm-op-fact">
            <span class="wppm-op-fact-icon dashicons dashicons-portfolio" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('Project','taskbuilder');?></dt>
            <dd><span class="wppm_task_details wppm-op-fact-tag"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php echo esc_html( $project_name ); ?></span></dd>
          </div>
          <?php } ?>
          <div class="wppm-op-fact">
            <span class="wppm-op-fact-icon dashicons dashicons-calendar" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('Created','taskbuilder');?></dt>
            <dd><?php
            $tcDate = isset($task->date_created) ? new DateTime($task->date_created): "";
                if($wppm_task_time !=0){
                  if($wppm_date_setting=='Y-m-d H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('Y-m-d H:i:s'):"";
                  } elseif($wppm_date_setting=='d-m-Y H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('d-m-Y H:i:s'):"";
                  } elseif($wppm_date_setting=='m-d-Y H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('m-d-Y H:i:s'):"";
                  } else {
                    $task_create_date = !empty($tcDate) ? $tcDate->format('Y-m-d H:i:s'):"";
                  }
                } elseif($wppm_task_time == 0){
                  if($wppm_date_setting=='Y-m-d H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('Y-m-d'):"";
                  } elseif($wppm_date_setting=='d-m-Y H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('d-m-Y'):"";
                  } elseif($wppm_date_setting=='m-d-Y H:i:s'){
                    $task_create_date = !empty($tcDate) ? $tcDate->format('m-d-Y'):"";
                  } else {
                    $task_create_date = !empty($tcDate) ? $tcDate->format('Y-m-d'):"";
                  }
                } ?>
            <span class="wppm_task_details"><?php echo (isset($task_create_date))? esc_html($task_create_date):"" ?></span></dd>
          </div>
        <?php if($wppm_default_task_date == 1 && $wppm_deafault_time_duration_task==0){ ?>
          <?php if ( $wppm_ot_has_start || $wppm_ot_dates_editable ) { ?>
          <div class="wppm-op-fact">
            <span class="wppm-op-fact-icon dashicons dashicons-calendar-alt" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('Start date','taskbuilder');?></dt>
            <dd><span class="wppm_task_details<?php echo $wppm_ot_dates_editable ? ' is-editable' : ''; ?><?php echo $wppm_ot_has_start ? '' : ' is-empty'; ?>" id="wppm_edit_tstart_date"<?php echo $wppm_ot_dates_editable ? ' role="button" tabindex="0" title="' . esc_attr__('Change start date','taskbuilder') . '"' : ''; ?>><?php echo $wppm_ot_has_start ? esc_html( isset($task_start_date) ? $task_start_date : '' ) : esc_html__('Not set','taskbuilder'); ?></span></dd>
          </div>
          <?php } ?>
          <?php if ( $wppm_ot_has_due || $wppm_ot_dates_editable ) {
            $style = $wppm_ot_overdue ? "color:#FF0000" : "color:#2C3E50"; ?>
          <div class="wppm-op-fact<?php echo $wppm_ot_overdue ? ' is-overdue' : ''; ?>">
            <span class="wppm-op-fact-icon dashicons dashicons-clock" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('End date','taskbuilder');?></dt>
            <dd><span class="wppm_task_details<?php echo $wppm_ot_dates_editable ? ' is-editable' : ''; ?><?php echo $wppm_ot_has_due ? '' : ' is-empty'; ?>" id="wppm_edit_tend_date" style="<?php echo esc_attr($style); ?>"<?php echo $wppm_ot_dates_editable ? ' role="button" tabindex="0" title="' . esc_attr__('Change end date','taskbuilder') . '"' : ''; ?>><?php echo $wppm_ot_has_due ? esc_html( isset($task_end_date) ? $task_end_date : '' ) : esc_html__('Not set','taskbuilder'); ?></span></dd>
          </div>
          <?php } ?>
        <?php }
         if($wppm_deafault_time_duration_task==1){ 
                $wppm_task_duration = $wppmfunction->wppm_get_duration($task->start_date,$task->end_date);
                $tstatus = isset($task->status) ? $task->status :"";
                $style = $wppm_ot_overdue ? "color:#FF1111":"color:#2C3E51";
                if ( isset($wppm_task_duration) && trim( (string) $wppm_task_duration ) !== '' ) { ?>
          <div class="wppm-op-fact<?php echo $wppm_ot_overdue ? ' is-overdue' : ''; ?>">
            <span class="wppm-op-fact-icon dashicons dashicons-clock" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('Duration','taskbuilder');?></dt>
            <dd><span class="wppm_task_details" id="wppm_edit_task_duration" style="<?php echo esc_attr($style); ?>"><?php echo esc_html($wppm_task_duration); ?></span></dd>
          </div>
          <?php }
        }?>
          <?php if ( ! empty($task_priority->name) ) { ?>
          <div class="wppm-op-fact">
            <span class="wppm-op-fact-icon dashicons dashicons-flag" aria-hidden="true"></span>
            <dt class="wppm_task_details_label"><?php echo esc_html__('Priority','taskbuilder');?></dt>
            <dd><span class="wppm_task_details_priority"><span class="wppm_admin_label" style="background-color:<?php echo esc_attr( $task_priority->bg_color ); ?>;color:<?php echo esc_attr( $task_priority->color ); ?>;"><?php echo esc_html( $task_priority->name ); ?></span></span></dd>
          </div>
          <?php } ?>
          </dl>
          <?php if($wppm_default_task_date == 1 && $wppm_deafault_time_duration_task==0){ ?>
            <input type="hidden" name="wppm_edit_tstart_date_ajax_nonce" id="wppm_edit_tstart_date_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_task_start_date' ) ); ?>">
            <input type="hidden" name="wppm_edit_tend_date_ajax_nonce" id="wppm_edit_tend_date_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_task_end_date' ) ); ?>">
          <?php } ?>
        </div>
        <?php
        // Description section only when there is text (or an image) to show.
        $wppm_ot_desc_html = !empty($task_description) ? wp_kses_post(wpautop($task_description)) : '';
        if ( trim( wp_strip_all_tags( $wppm_ot_desc_html ) ) !== '' || strpos( $wppm_ot_desc_html, '<img' ) !== false ) { ?>
        <div class="wppm-op-section wppm-op-desc-section">
          <h3 class="wppm-op-section-title"><span class="dashicons dashicons-media-text" aria-hidden="true"></span><?php echo esc_html__('Description','taskbuilder');?></h3>
          <div class="wppm_task_description"><?php echo $wppm_ot_desc_html; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_kses_post() above ?></div>
        </div>
        <?php } ?>
        <?php do_action('wppm_after_task_details_in_open_task',$task->id, $task->project);?>
      </div>
      <?php if(empty($task->parent_task_id)){
        $wppm_subtasks = $wppmfunction->get_subtasks($task_id);
        $wppm_subtask_progress = $wppmfunction->get_subtask_progress($task_id);
        $wppm_default_task_status = get_option('wppm_default_task_status');
        $wppm_can_add_subtask = (($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',$task_id)) && $task->is_archived!=1 && $user_role != 3);
        ?>
        <div class="wppm_task_subtask_container wppm-ot-card" id="wppm_task_subtask_container">
          <div class="row wppm-ot-card-head">
            <div class="col-sm-8">
              <span class="wppm_checklist_label"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/task_list.svg'); ?>" alt="subtasks"><?php echo esc_html_e('Subtasks','taskbuilder');?></span>
            </div>
            <?php if ( $wppm_can_add_subtask ) { /* same action as the "+ Add subtask" link below (kept, hidden by CSS) */ ?>
            <div class="col-sm-4 wppm-ot-card-head-actions">
              <button type="button" class="wppm-ot-card-add" onclick="wppm_show_add_subtask()"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Add subtask','taskbuilder'); ?></button>
            </div>
            <?php } ?>
          </div>
          <?php if($wppm_subtask_progress['total'] > 0){
            $wppm_subtask_percent = round(($wppm_subtask_progress['completed'] / $wppm_subtask_progress['total']) * 100); ?>
            <div class="wppm_progress_bar_container row">
              <div class="col-sm-4">
                <span class="wppm_progressbar_label" id="wppm_subtask_progress_label"><?php echo esc_html($wppm_subtask_progress['completed'].'/'.$wppm_subtask_progress['total']); ?></span>
              </div>
              <div class="wppm_progress_bar col-sm-8">
                <div id="wppm_subtask_progressbar" class="wppm_checkprogress" role="progressbar" style="width: <?php echo esc_attr($wppm_subtask_percent); ?>%;background:#5ba4cf;" aria-valuemin="0" aria-valuemax="100"></div>
              </div>
            </div>
          <?php } ?>
          <input type="hidden" name="wppm_set_change_task_status_ajax_nonce" id="wppm_subtask_status_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_task_status' ) ); ?>">
          <input type="hidden" name="wppm_add_new_subtask_ajax_nonce" id="wppm_add_new_subtask_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_add_new_subtask' ) ); ?>">
          <input type="hidden" name="wppm_remove_subtask_ajax_nonce" id="wppm_remove_subtask_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_remove_subtask' ) ); ?>">
          <input type="hidden" name="wppm_convert_subtask_to_task_ajax_nonce" id="wppm_convert_subtask_to_task_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_convert_subtask_to_task' ) ); ?>">
          <ul id="wppm_subtask_items_container" class="wppm_checklist_items_container" style="list-style-type: none; padding-left:0px; margin-top:10px; margin-bottom:10px;">
          <?php if(!empty($wppm_subtasks)){
            foreach($wppm_subtasks as $subtask){
              $wppm_subtask_checked = ($subtask['status']==4) ? 'checked="checked"' : '';
              $wppm_subtask_users = !empty($subtask['users']) ? explode(",",$subtask['users']) : array();
              $wppm_subtask_can_change_status = ($current_user->has_cap('manage_options') || $wppmfunction->has_permission('change_status',$subtask['id'])) && $task->is_archived!=1;
              $wppm_subtask_can_delete = ($current_user->has_cap('manage_options') || $wppmfunction->has_permission('delete_task',$subtask['id'])) && $task->is_archived!=1;
              ?>
              <li id="wppm_subtask_<?php echo esc_attr($subtask['id']) ?>" class="row wppm_checklist_item" style="margin-bottom:10px;font: 15px 'Helvetica Neue',Helvetica,Arial,sans-serif;">
                <div class="col-sm-8">
                  <input id="wppm_subtask_checkbox_<?php echo esc_attr($subtask['id']) ?>" type="checkbox" onchange="wppm_toggle_subtask_status(<?php echo esc_attr($subtask['id']) ?>,<?php echo esc_attr($task_id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($wppm_default_task_status) ?>,this.checked)" <?php echo esc_attr($wppm_subtask_checked) ?> <?php echo $wppm_subtask_can_change_status ? '' : 'disabled'; ?> style="margin:5px;">
                  <label style="padding-top: 5px;font-weight: normal;font: 13px 'Helvetica Neue',Helvetica,Arial,sans-serif;cursor:pointer;" onclick="wppm_open_subtask(<?php echo esc_attr($subtask['id']) ?>,<?php echo esc_attr($proj_id) ?>)"><?php echo esc_html($subtask['task_name']); ?></label>
                </div>
                <div class="col-sm-4" style="text-align:right;">
                  <?php $wppm_subtask_avatar_count = 0;
                  $wppm_subtask_total_users = count( array_filter( $wppm_subtask_users ) );
                  foreach($wppm_subtask_users as $wppm_subtask_user_id){
                    if(!$wppm_subtask_user_id) continue;
                    $wppm_subtask_avatar_count++;
                    if($wppm_subtask_avatar_count > 3) break;
                    $wppm_subtask_user_data = get_userdata($wppm_subtask_user_id);
                    $wppm_subtask_user_name = !empty($wppm_subtask_user_data) ? $wppm_subtask_user_data->display_name : '';
                    echo get_avatar($wppm_subtask_user_id, 20, "mysteryman", $wppm_subtask_user_name, array('extra_attr' => 'title="'.esc_attr($wppm_subtask_user_name).'"'));
                  }
                  $wppm_subtask_more_users = $wppm_subtask_total_users - 3;
                  if ( $wppm_subtask_more_users > 0 ) {
                    ?>
                    <span class="wppm_subtask_more_users" title="<?php echo esc_attr( sprintf( _n( '%d more user assigned', '%d more users assigned', $wppm_subtask_more_users, 'taskbuilder' ), $wppm_subtask_more_users ) ); ?>">+<?php echo esc_html( $wppm_subtask_more_users ); ?></span>
                    <?php
                  } ?>
                  <?php if($wppm_subtask_can_delete){ ?>
                    <a href="#" title="<?php echo esc_attr__('Convert to Task','taskbuilder'); ?>" onclick="wppm_convert_subtask_to_task(<?php echo esc_attr($subtask['id']) ?>,<?php echo esc_attr($task_id) ?>,<?php echo esc_attr($proj_id) ?>);return false;" style="font-size:11px;margin-right:8px;"><?php echo esc_html_e('Convert to Task','taskbuilder');?></a>
                    <span onclick="wppm_delete_subtask(<?php echo esc_attr($subtask['id']) ?>,<?php echo esc_attr($task_id) ?>,<?php echo esc_attr($proj_id) ?>)" style="cursor:pointer;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>
                  <?php } ?>
                </div>
              </li>
              <?php
            }
          } ?>
          </ul>
          <?php if ( empty( $wppm_subtasks ) ) { ?>
            <div class="wppm-ot-empty">
              <span class="wppm-ot-empty-icon dashicons dashicons-list-view" aria-hidden="true"></span>
              <span class="wppm-ot-empty-title"><?php esc_html_e('No subtasks yet','taskbuilder'); ?></span>
              <?php if ( $wppm_can_add_subtask ) { ?><span class="wppm-ot-empty-text"><?php esc_html_e('Break this task into smaller steps with Add subtask.','taskbuilder'); ?></span><?php } ?>
            </div>
          <?php } ?>
          <?php if($wppm_can_add_subtask){
            $wppm_all_task_statuses = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses ORDER BY load_order ASC");
            ?>
            <div class="row">
              <div class="col-sm-12" style="padding-top:15px;">
                <a class="wppm_add_checklist" id="wppm_add_subtask_btn" onclick="wppm_show_add_subtask()"><?php echo esc_html_e('+ Add subtask','taskbuilder');?></a>
              </div>
            </div>
            <div class="row">
              <div class="col-sm-12" style="display:none;" id="wppm_add_subtask_label_container">
                <div class="row">
                  <div class="wppm_task_frm_fields col-sm-6">
                    <span class="wppm_form_field_label"><b><?php echo esc_html_e('Subtask Name','taskbuilder');?></b> <span style="color:#ff0000;">*</span></span><br>
                    <input type="text" id="wppm_subtask_label" class="form-control" placeholder="<?php echo esc_attr__('Subtask name','taskbuilder') ?>" name="wppm_subtask_label">
                  </div>
                  <div class="wppm_task_frm_fields col-sm-6">
                    <span class="wppm_form_field_label"><b><?php echo esc_html_e('Status','taskbuilder');?></b></span><br>
                    <select id="wppm_subtask_status" name="wppm_subtask_status" class="form-control">
                      <?php if(!empty($wppm_all_task_statuses)){
                        foreach($wppm_all_task_statuses as $wppm_st){ ?>
                          <option value="<?php echo esc_attr($wppm_st->id) ?>" <?php selected($wppm_st->id, $wppm_default_task_status); ?>><?php echo esc_html($wppm_st->name) ?></option>
                      <?php }
                      } ?>
                    </select>
                  </div>
                </div>
                <div class="row">
                  <div class="wppm_task_frm_fields col-sm-6">
                    <span class="wppm_form_field_label"><b><?php echo esc_html_e('Due date','taskbuilder');?></b></span><br>
                    <input type="text" id="wppm_subtask_due_date" class="form-control" name="wppm_subtask_due_date" value="" autocomplete="off">
                  </div>
                  <div class="wppm_task_frm_fields col-sm-6">
                    <span class="wppm_form_field_label"><b><?php echo esc_html_e('Assignee','taskbuilder');?></b></span><br>
                    <input class="form-control wppm_subtask_assign_users ui-autocomplete-input" name="wppm_subtask_assign_users" type="text" autocomplete="off" placeholder="<?php echo esc_attr__('Search User...','taskbuilder');?>">
                  </div>
                </div>
                <div class="row">
                  <div class="col-sm-12">
                    <ul class="wppm_subtask_filter_display_users_container" style="list-style:none;padding-left:0;"></ul>
                  </div>
                </div>
                <div class="row">
                  <div class="wppm_task_frm_fields col-sm-12">
                    <div class="wppm-ai-desc-head">
                    <span class="wppm_form_field_label"><b><?php echo esc_html_e('Description','taskbuilder');?></b></span>
                    <?php if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::description_button( 'wppm_subtask_description', 'wppm_subtask_label', 0, '', 'task', (int) $task->project ); } ?>
                    </div>
                    <textarea id="wppm_subtask_description" name="wppm_subtask_description" class="form-control" rows="3"></textarea>
                  </div>
                </div>
                <div class="row" style="padding-top:10px;">
                  <div class="col-sm-12">
                    <input type="button" value="<?php echo esc_attr__('Add','taskbuilder') ?>" class="btn btn-success btn-sm" onclick="wppm_add_new_subtask(<?php echo esc_attr($task_id)?>,<?php echo esc_attr($proj_id) ?>)">
                    <button type="button" class="wppm_reset_btn" onclick="wppm_hide_add_subtask()"><?php echo esc_html_e('Cancel','taskbuilder');?></button>
                  </div>
                </div>
              </div>
            </div>
            <script type="text/javascript">
              jQuery(document).ready(function(){
                jQuery('#wppm_subtask_due_date').flatpickr({
                  enableTime: true,
                  dateFormat: "Y-m-d H:i"
                });
                jQuery('.wppm_subtask_assign_users').autocomplete({
                  minLength: 0,
                  appendTo: jQuery('.wppm_subtask_assign_users').parent(),
                  source: function(request, response){
                    jQuery.getJSON(wppm_admin.ajax_url, {
                      action: 'wppm_filter_autocomplete',
                      term: request.term,
                      field: 'task_users_by_project_name',
                      proj_id: <?php echo (int) $task->project; ?>
                    }, function(data){ response(data); });
                  },
                  select: function(event, ui){
                    if(!ui.item.user_id){ return false; }
                    var html_str = '<li class="wppm_filter_display_element" style="list-style:none">'
                        +'<div class="flex-container">'
                          +'<div class="wppm_filter_display_text">'
                            + ui.item.label
                            + '<input type="hidden" name="wppm_subtask_user_names[]" value="'+ui.item.user_id+'">'
                          +'</div>'
                          +'<div class="wppm_filter_display_remove" onclick="wppm_remove_subtask_user(this);"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cross.svg'); ?>" alt="delete"></div>'
                        +'</div>'
                      +'</li>';
                    jQuery('.wppm_subtask_filter_display_users_container').append(html_str);
                    jQuery(this).val('');
                    return false;
                  }
                }).focus(function(){ jQuery(this).autocomplete("search", ""); });
              });
            </script>
          <?php } ?>
        </div>
      <?php } ?>
      <div class="wppm_task_checklist_container wppm-ot-card" id="wppm_task_checklist_container">
        <?php $wppm_ot_can_add_checklist = ( $user_role != 3 && ( $wppmfunction->has_permission('add_checklist',$task->id) || $current_user->has_cap('manage_options') ) && $task->is_archived != 1 ); ?>
        <div class="row wppm-ot-checklists-head wppm-ot-card-head">
          <div class="col-sm-8">
            <span class="wppm_checklist_label"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/checklist.svg'); ?>" alt=""><?php esc_html_e('Checklists','taskbuilder');?></span>
          </div>
          <?php if ( $wppm_ot_can_add_checklist ) { /* same action as the "+Add a checklist" link below (kept, hidden by CSS) */ ?>
          <div class="col-sm-4 wppm-ot-card-head-actions">
            <button type="button" class="wppm-ot-card-add" onclick="wppm_add_checklist()"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e('Add a checklist','taskbuilder'); ?></button>
          </div>
          <?php } ?>
        </div>
        <?php if ( empty( $wppm_checklist ) && $wppm_ot_can_add_checklist ) { ?>
          <div class="wppm-ot-empty">
            <span class="wppm-ot-empty-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
            <span class="wppm-ot-empty-title"><?php esc_html_e('No checklists yet','taskbuilder'); ?></span>
            <span class="wppm-ot-empty-text"><?php esc_html_e('Track the small to-dos of this task with Add a checklist.','taskbuilder'); ?></span>
          </div>
        <?php } ?>
        <div id="wppm_checklist_container">
          <?php 
          if(!empty($wppm_checklist)){
            foreach( $wppm_checklist as $key=>$list){
              ?>
              <div class="row">
                <div class="col-sm-8">
                  <span class="wppm_checklist_label"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/checklist.svg'); ?>" alt="checklist"><?php echo isset($list->checklist_name) ? esc_html($list->checklist_name):"" ?></span>
                </div>
                <?php 
                $check_style = (($list->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('edit_checklist',$task->id)) && $task->is_archived!=1)? "display:inline":"display:none"; ?>
                <?php $disabled = (($list->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('delete_checklist',$task->id)|| ($wppmfunction->has_permission('add_checklist',0))) && $task->is_archived!=1)? "":"disabled"; ?>
                <?php if($wppmfunction->has_permission('add_checklist',$task->id) || $current_user->has_cap('manage_options')){ ?>
                        <div class="col-sm-4" style="text-align:right;<?php echo esc_attr($check_style) ?>">
                          <a class="wppm_edit_checklist" role="button" tabindex="0" title="<?php echo esc_attr__('Edit checklist name','taskbuilder'); ?>" onclick="wppm_edit_checklist(<?php echo esc_attr($list->id);?>,<?php echo esc_attr($task->id);?>,<?php echo esc_attr($proj_id);?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php echo esc_html_e('Edit','taskbuilder');?></a>
                          <input type="hidden" name="wppm_edit_checklist_ajax_nonce" id="wppm_edit_checklist_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_edit_checklist' ) ); ?>">
                          <a class="wppm_delete_checklist" onclick="wppm_delete_checklist(<?php echo esc_attr($list->id);?>,<?php echo esc_attr($task->id);?>,<?php echo esc_attr($proj_id);?>)"><?php echo esc_html_e('Delete Checklist','taskbuilder');?></a>
                          <input type="hidden" name="wppm_delete_checklist_ajax_nonce" id="wppm_delete_checklist_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_delete_checklist' ) ); ?>">
                        </div>
                <?php }?>
              </div> 
              <div class="wppm_progress_bar_container row">
                <div class="col-sm-4">
                    <span class="wppm_progressbar_label" id="wppm_progressbar_label_<?php echo esc_attr($list->id)?>">0%</span>
                </div>
                <div class="wppm_progress_bar col-sm-8">
                  <div id="CheckProgress_<?php echo esc_attr($list->id);?>" class="wppm_checkprogress" role="progressbar" style="width: 0%" aria-valuemin="0" aria-valuemax="100"></div>   
                </div>
              </div>
              <?php
              $list_id = absint($list->id);
              $sql = $wpdb->prepare(
                  "SELECT * 
                  FROM {$wpdb->prefix}wppm_checklist_items 
                  WHERE checklist_id = %d 
                  ORDER BY load_order ASC",
                  $list_id
              );
              // Execute
             $wppm_checklist_items = $wpdb->get_results($sql);
              ?>
              <ul id="wppm_checklist_items_container_<?php echo esc_attr($list->id) ?>" class="wppm_checklist_items_container" style="list-style-type: none; padding-left:0px; margin-top:10px; margin-bottom:10px;">
              <?php
                if(!empty( $wppm_checklist_items)){
                  foreach($wppm_checklist_items as $key=>$val){
                    $checked = $val->checked == 1 ? 'checked="checked"' : '';
                    ?>
                    <li id="wppm_checklist_<?php echo esc_attr($val->id) ?>" data-id="<?php echo esc_attr($val->id); ?>" class="row wppm_checklist_item" style="margin-bottom:10px;font: 15px 'Helvetica Neue',Helvetica,Arial,sans-serif;">
                      <div class="col-sm-8" id="wppm_checklist_item_container_<?php echo esc_attr($val->id) ?>">
                        <span class="wppm_chk_items_drag">☰</span>
                        <input id="wppm_checklist_item_<?php echo esc_attr($val->id) ?>" class="wppm_checklist_item_<?php echo esc_attr($val->checklist_id) ?>" onchange="wppm_checklist_progress(<?php echo esc_attr($val->checklist_id) ?>,<?php echo esc_attr($val->id) ?>,<?php echo esc_attr($task->id) ?>)" type="checkbox" name="wppm_checklist" <?php echo esc_attr($checked) ?> value="<?php echo esc_attr($val->id) ?>" <?php echo esc_attr($disabled) ?> style="margin:5px;"><label style="padding-top: 5px;font-weight: normal;font: 13px 'Helvetica Neue',Helvetica,Arial,sans-serif;"><?php  echo isset($val->item_name) ? esc_html($val->item_name) : "" ?></label>
                        <input type="hidden" name="wppm_checklist_progress_ajax_nonce" id="wppm_checklist_progress_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_checklist_progress' ) ); ?>">
                      </div>
                      <?php if (($list->created_by == $current_user->ID || $current_user->has_cap('manage_options') || $user_role == 1 || $wppmfunction->has_permission('delete_checklist',$task->id)) && $task->is_archived!=1) { ?>
                      <div class="col-sm-4" id="wppm_checklist_action_<?php echo esc_attr($val->id) ?>" style="text-align:right; display:none;cursor:pointer;">
                          <span onclick=wppm_edit_checklist_item(<?php echo esc_attr($val->id) ?>,<?php echo esc_attr($val->checklist_id) ?>,<?php echo esc_attr( $proj_id);?>,<?php echo esc_attr($id) ?>)><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></span>
                          <input type="hidden" name="wppm_edit_checklist_item_ajax_nonce" id="wppm_edit_checklist_item_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_edit_checklist_item' ) ); ?>">
                          <span onclick=wppm_delete_checklist_item(<?php echo esc_attr($val->id) ?>,<?php echo esc_attr($val->checklist_id) ?>,<?php echo esc_attr($proj_id);?>,<?php echo esc_attr($id) ?>)><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>
                          <input type="hidden" name="wppm_delete_checklist_item_ajax_nonce" id="wppm_delete_checklist_item_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_remove_checklist_item' ) ); ?>">
                      </div>
                      <?php } ?>
                    </li>
                    <?php
                  }
                } ?>
              <?php if(($wppmfunction->has_permission('add_checklist',$task->id) || $current_user->has_cap('manage_options')) && $task->is_archived!=1){ ?>
                <div class="row">
                  <div class="col-sm-12 wppm_add_checklist_item_container_<?php echo esc_attr($list->id) ?>" style="padding-top:15px;">
                    <a class="wppm_add_checklist" id="wppm_add_checklist_item_btn_<?php echo esc_attr($list->id) ?>" onclick="wppm_add_checklist_item(<?php echo esc_attr($list->id)?>)"><?php echo esc_html_e('+ Add item','taskbuilder');?></a>
                  </div>
                </div>
              <?php }?>
              <?php if(($wppmfunction->has_permission('add_checklist',$task->id) || $current_user->has_cap('manage_options')) && $task->is_archived!=1){ ?>
                    <div class="row">
                      <div class="col-sm-12" style="display:none;" id="wppm_add_checklist_label_container_<?php echo esc_attr($list->id) ?>">
                        <div class="row" id="wppm_add_new_checklist_item_<?php echo esc_attr($list->id) ?>">
                          <div class="col-sm-12">
                            <input type="text" id="wppm_checklist_item_label_<?php echo esc_attr($list->id) ?>" class="wppm_checklist_item_label_<?php echo esc_attr($list->id) ?>" placeholder="<?php echo esc_attr__('Add an item','taskbuilder') ?>" name="wppm_checklist_item_label" style="font: 13px 'Helvetica Neue',Helvetica,Arial,sans-serif;">
                            <input type="button" value="Add" class="btn btn-success btn-sm wppm_add_new_item_btn_<?php echo esc_attr($list->id); ?>" onclick="wppm_add_new_checklist_item(<?php echo esc_attr($list->id)?>,<?php echo esc_attr($task->id)?>,<?php echo esc_attr($proj_id) ?>)">
                            <input type="hidden" name="wppm_checklist_item_ajax_nonce" id="wppm_checklist_item_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_add_new_checklist_item' ) ); ?>">
                            <span onclick="wppm_remove_add_checklist_container(<?php echo esc_attr($list->id) ?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cancel.svg'); ?>" alt="delete"></span>
                          </div>
                        </div>
                        </br>
                      </div>
                    </div>
              <?php }?>
            <hr class="wppm_checklist_divider">
            </ul>
            <?php
            }
          } ?>
        </div><?php 
        if($user_role != 3){
          if(($wppmfunction->has_permission('add_checklist',$task->id) || $current_user->has_cap('manage_options')) && $task->is_archived!=1){ ?>
            <div id="wppm_add_checklist_container">
              <div class="row">
                <div class="col-sm-12">
                  <span id="wppm_add_checklist" onclick="wppm_add_checklist()"> <?php echo esc_html_e('+Add a checklist','taskbuilder')?> </span>
                </div>
              </div>
              <div class="row" id="wppm_add_new_checklist" style="display:none;">
                <div class="col-sm-12">
                  <input type="text" class="wppm_checklist_label" placeholder="<?php echo esc_attr__('Please insert checklist title','taskbuilder');?>" id="wppm_checklist_label" name="wppm_checklist_label">
                  <input type="button" value="Add" id="wppm_checklist_btn" class="btn btn-success btn-sm" onclick="wppm_add_new_checklist(<?php echo esc_attr($id)?>,<?php echo esc_attr($proj_id) ?>)">
                  <input type="hidden" name="wppm_checklist_ajax_nonce" id="wppm_checklist_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_add_new_checklist' ) ); ?>">
                  <span onclick="wppm_remove_add_checklist()"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cross1.svg'); ?>"></span>
                </div>
              </div>
              </br>
            </div><?php
          } 
        }?>
      </div>
      <div id="wppm_activity_container" class="wppm-ot-card" style="<?php echo ($wppm_task_hide_comment_section==0 || $user_role==3) ? 'display:none;' : 'display:block;' ?>">
        <div class="row">
          <div class="col-sm-12" style="margin-top:5px;">
            <span class="wppm_task_discussion"><?php echo esc_html_e('Comment','taskbuilder')?></span><br>
          </div>
        </div>
        <div class="row">
          <div class="col-sm-12" style="<?php echo ($task->is_archived==1) ? 'display:none;' : 'display:block;' ?>">
            <textarea id="wppm_task_comment" placeholder="<?php echo esc_attr__('Write a comment...','taskbuilder');?>" onclick="wppm_add_task_comment()" name="wppm_task_comment"></textarea>
          </div>
        </div>
        <div class="row" id="wppm_comment_btn" style="<?php echo ($task->is_archived==1) ? 'display:none;' : 'display:block;' ?>">
          <div class="col-sm-6">
            <span id="wppm_attach_file" onclick="wppm_upload_file()"><?php echo esc_html_e('Attach Files','taskbuilder')?></span>
          </div>
          <div class="col-sm-6">
            <button type="button" id="wppm_individual_cancel_comment_btn" onclick="wppm_cancel_comment();" class="wppm-btn-cancel">
              <?php echo esc_html_e('Cancel','taskbuilder')?> 
            </button>
            <button type="button" id="wppm_individual_submit_task_comment_btn" style="background-color:<?php echo esc_attr($appearance_settings['comment-send-btn-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['comment-send-btn-color'])?>!important;" onclick="wppm_submit_task_comment(<?php echo esc_attr($id); ?>,<?php echo esc_attr($proj_id); ?>);" class="wppm-btn">
              <?php echo esc_html_e('SEND','taskbuilder')?> 
            </button>
            <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_submit_task_comment' ) ); ?>">
          </div>
        </div>
        <div class="row" style="<?php echo ($task->is_archived==1) ? 'display:none;' : 'display:block;' ?>">
          <div class="wppm_attachment_container col-sm-12" style="display:none;">
          </div>
        </div>
      </div>
      <div class="wppm_thread_container wppm-ot-thread-list" style="<?php echo ($wppm_task_hide_comment_section==0 || $user_role==3) ? 'display:none;' : 'display:block;' ?>">
        <?php 
            if(!empty($task_comment)){
              foreach($task_comment as $comment){
                $task_comment_meta = $wpdb->get_row( $wpdb->prepare(
                        "SELECT * 
                        FROM {$wpdb->prefix}wppm_task_comment_meta 
                        WHERE task_id = %d 
                          AND comment_id = %d",
                        absint($id),
                        absint($comment->id)
                    )
                );
                $user = get_userdata( $comment->created_by );
                $comment_body = (!empty($comment->body) ? ($comment->body) : '');
                $date = wp_date("Y-m-d H:i:s" ,strtotime($comment->create_time));
                $thread_date = wp_date("d F Y, h:i:s A" ,strtotime($date));
                $attachment_ids = isset($comment->attachment_ids)? $comment->attachment_ids : '';
                if($attachment_ids!=""){
                  $attachments = explode(",",$attachment_ids);
                } else {
                  $attachments = array();
                }
                ?>
                <?php
                // System entries (status/priority/creator/assignee changes) render as a compact timeline row.
                $wppm_ot_is_log = isset($task_comment_meta->comment_type) && in_array($task_comment_meta->comment_type, array('change_task_status','change_task_creator','change_assign_user','change_task_priority','delete_task_comment'), true);
                // Per-type class picks the timeline node's icon / color (CSS only).
                $wppm_ot_log_type = $wppm_ot_is_log ? ' wppm-log-' . sanitize_html_class( $task_comment_meta->comment_type ) : '';
                ?>
                <div class="wppm_thread<?php echo $wppm_ot_is_log ? ' is-log' : ''; ?><?php echo esc_attr( $wppm_ot_log_type ); ?>">
                  <div class="wppm_thread_avatar">
                    <?php echo (get_avatar($comment->created_by, 40));?>
                  </div>
                  <div class="wppm_thread_body">
                    <div class="wppm_thread_user_name">
                      <strong style="color:<?php echo esc_attr($appearance_settings['comment-primary-color']);?>"><?php echo isset($user->display_name) ? esc_html($user->display_name) : '' ?></strong>
                      <span><?php if(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_status')){
                        $comment_log_body = unserialize($comment->body);
                        $prev_status = $comment_log_body['prev_status'];
                        $new_status = $comment_log_body['new_status'];
                        if(isset($prev_status)){
                          $task_prev_status = $wpdb->get_row( $wpdb->prepare(
                            "SELECT * FROM {$wpdb->prefix}wppm_task_statuses where id = %d",
                            absint($prev_status)
                          ));
                        }
                        if(isset($new_status)){
                          $task_new_status = $wpdb->get_row( $wpdb->prepare(
                            "SELECT * FROM {$wpdb->prefix}wppm_task_statuses where id = %d",
                            absint($new_status)
                          ));
                        }
                        printf(
                            esc_html__( 'Changed status from %1$s to %2$s', 'taskbuilder' ),
                            esc_html( $task_prev_status->name ),
                            esc_html( $task_new_status->name )
                        );
                      } if(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_creator')){
                        $comment_log_body = unserialize($comment->body);
                        $prev_user = $comment_log_body['prev_user'];
                        $new_user = $comment_log_body['new_user'];
                        $prev_user_data = get_userdata($prev_user);
                        $new_user_data = get_userdata($new_user);
                        printf(
                            esc_html__( 'Changed creator from %1$s to %2$s', 'taskbuilder' ),
                            esc_html( $prev_user_data->display_name ),
                            esc_html( $new_user_data->display_name )
                        );
                      }
                      if( !empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_assign_user')){
                        esc_html_e("changed the Assignee","taskbuilder");
                      } 
                      if(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_priority')){
                        $comment_log_body = unserialize($comment->body);
                        $prev_prio = $comment_log_body['prev_prio'];
                        $new_prio = $comment_log_body['new_prio'];
                        if(isset($prev_prio)){
                          $prev_prio = absint($prev_prio);
                          $task_prev_prio = $wpdb->get_row( $wpdb->prepare(
                            "SELECT * FROM {$wpdb->prefix}wppm_task_priorities where id = %d",
                            $prev_prio
                          ));
                        }
                        if(isset($new_prio)){
                          $new_prio = absint($new_prio);
                          $task_new_prio = $wpdb->get_row( $wpdb->prepare(
                            "SELECT * FROM {$wpdb->prefix}wppm_task_priorities where id = %d",
                            $new_prio
                          ));
                        }
                        $task_prev_prio_name = !empty($task_prev_prio) ? $task_prev_prio->name: "None";
                        $task_new_prio_name = !empty($task_new_prio) ? $task_new_prio->name: "None";
                        printf(
                            esc_html__( 'Changed priority from %1$s to %2$s', 'taskbuilder' ),
                            esc_html( $task_prev_prio_name ),
                            esc_html( $task_new_prio_name )
                        );
                      }
                      ?>
                      <small class="wppm_comment_date" style="color:<?php echo esc_attr($appearance_settings['comment-date-color']);?>"><i><?php echo isset($thread_date) ? esc_html($thread_date) : '' ?></i></small>
                      <div class="wppm_thread_action">
                        <?php if((((($current_user->has_cap('manage_options')) || ($wppmfunction->has_comment_permission('edit_task_comment',$id,$comment->id))) && ((empty($task_comment_meta->comment_type)) || (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='comment')))) && ($task->is_archived!=1)){ ?>
                          <span title="Edit this thread" onclick="wppm_edit_thread(<?php echo esc_attr($comment->id)?>,<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></span>
                          <span title="Delete this thread" onclick="wppm_delete_thread(<?php echo esc_attr($comment->id) ?>,<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>
                        <?php } ?>
                      </div>
                    </div>
                    <div class="wppm_thread_messege" style="color:<?php echo esc_attr($appearance_settings['comment-secondary-color']);?>">
                      <?php 
                      $allowedtags = array( 'br' => array(), 'abbr' => array('title' => array(),), 'p' => array(), 'strong' => array(), 'a' => array('href' => array(), 'title' => array(), 'target'=> array(), 'rel'=>array()),'em' =>array(),'span' =>array('class'         => true,
                      'data-user-id'  => true,'data-username' => true,), 'blockquote'=>array('cite'  => array(),),'div' => array('class' => array(),'title' => array(),'style' => array(),),'ul'=>array(),'li'=>array(),'ol'=>array(),'img' => array( 'alt'=> array(),'class' => array(),'height' => array(),'src'=> array(),'width'=> array(),));
                      if(!empty($comment_body) && ((empty($task_comment_meta->comment_type)) || (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='comment') || (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='delete_task_comment'))){
                      $comment_body = $wppmfunction->wppm_clean_mentions_html($comment_body);  
                      $comment_body = $wppmfunction->wppm_highlight_user_mentions($comment_body, $current_user->ID);
                        //echo wp_kses(wpautop($comment_body),$allowedtags);
                        //wp_kses($comment, $allowed_tags);
                        echo wp_kses_post(($comment_body));
                      } elseif(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_status')){ ?>
                        <span class="wppm_admin_label" style="margin-right: 10px; background-color:<?php echo isset($task_prev_status->bg_color) ? esc_attr($task_prev_status->bg_color):""; ?>;color:<?php echo isset($task_prev_status->color) ? esc_attr($task_prev_status->color): "" ?>;"><?php echo isset($task_prev_status->name) ? esc_attr($task_prev_status->name) : "" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span class="wppm_admin_label" style="margin-left:10px; background-color:<?php echo isset($task_new_status->bg_color) ? esc_attr($task_new_status->bg_color):""; ?>;color:<?php echo isset($task_new_status->color) ? esc_attr($task_new_status->color): "" ?>;"><?php echo isset($task_new_status->name) ? esc_attr($task_new_status->name) : "" ?></span><?php
                      }elseif(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_creator')){ ?>
                        <span style="margin-right: 10px;"><?php echo isset($prev_user_data->display_name) ? esc_attr($prev_user_data->display_name) : "" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span style="margin-left:10px;"><?php echo isset($new_user_data->display_name) ? esc_attr($new_user_data->display_name) : "" ?></span><?php
                      } elseif(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_assign_user')) { 
                        $comment_log_body = unserialize($comment->body);
                        $prev_assign_user = $comment_log_body['prev_assign_user'];
                        $new_assign_user = $comment_log_body['new_assign_user'];
                        $prev_assign_user_array = array();
                        $new_assign_user_array = array();
                        if(!empty($prev_assign_user)){
                          $prev_assign_user_array = explode(",",$prev_assign_user);
                        }
                        if(!empty($new_assign_user)){
                          $new_assign_user_array = explode(",",$new_assign_user);
                        }
                        $assign_user_name = array();
                        $assign_user_name_str = "";
                        if(!empty($prev_assign_user_array)){
                          foreach($prev_assign_user_array as $val){
                            $assign_user = get_userdata($val);
                            if(!empty($assign_user)){ $assign_user_name[] = $assign_user->display_name; }
                          }
                          $assign_user_name_str = implode(", ",$assign_user_name);
                        }
                        $new_assign_user_name = array();
                        $new_assign_user_name_str = "";
                        if(!empty($new_assign_user_array)){
                          foreach($new_assign_user_array as $val){
                            $new_assign_user = get_userdata($val);
                            if(!empty($new_assign_user)){ $new_assign_user_name[] = $new_assign_user->display_name; }
                          }
                          $new_assign_user_name_str = implode(", ",$new_assign_user_name);
                        }
                        ?>
                        <span style="margin-right: 10px;"><?php echo !empty($assign_user_name) ? esc_attr( $assign_user_name_str) : "None" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span style="margin-left:10px;"><?php echo !empty($new_assign_user_name_str) ? esc_attr($new_assign_user_name_str) : "None" ?></span><?php
                      } elseif(!empty($comment->body) && (isset($task_comment_meta->comment_type) && $task_comment_meta->comment_type=='change_task_priority')){ ?>
                        <span class="wppm_admin_label" style="margin-right: 10px; background-color:<?php echo isset($task_prev_prio->bg_color) ? esc_attr($task_prev_prio->bg_color):""; ?>;color:<?php echo isset($task_prev_prio->color) ? esc_attr($task_prev_prio->color): "" ?>;"><?php echo !empty($task_prev_prio->name) ? esc_attr($task_prev_prio->name) : "None" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span class="wppm_admin_label" style="margin-left:10px; background-color:<?php echo isset($task_new_prio->bg_color) ? esc_attr($task_new_prio->bg_color):""; ?>;color:<?php echo isset($task_new_prio->color) ? esc_attr($task_new_prio->color): "" ?>;"><?php echo !empty($task_new_prio->name) ? esc_attr($task_new_prio->name) : "None" ?></span><?php
                      } ?>
                       
                    </div>
                    <?php 
                    if(!empty($attachments)&& (isset($task_comment_meta->comment_type) && !($task_comment_meta->comment_type=='delete_task_comment'))):?> <br>
                      <strong class="wppm_attachment_title"><?php echo esc_html_e('Attachments','taskbuilder');?>:</strong><br>
                      <table class="wppm_attachment_tbl">
                        <tbody>
                        <?php
                        if(!empty($attachments)){
                          foreach( $attachments as $attachment ):
                            $download_url = site_url('/').'?wppm_attachment='.$attachment.'&tid='.$id.'&tac='.$auth_id;
                            $attachment = absint($attachment);
                            if (empty($attachment)) {
                                continue; // or return, depending on the context
                            }
                            $attach = $wpdb->get_row( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_attachments where id=%d",$attachment));
                            $findStr = ".txt";
                            if(!empty( $attach)){
                              $attachment_name = preg_replace('/' . $findStr . '/', "", $attach->name, 1);
                              $attachment_name = sanitize_file_name($attachment_name);
                            }
                            if((!empty($attachment_name))){
                              ?>
                              <tr class="wppm_attachment_tr">
                                <td>
                                  <a class="wppm_attachment_link" href="<?php echo esc_url($download_url) ?>" target="_blank">
                                  <span class="wppm_attachment_file_name" style="padding: 7px;"><?php echo isset($attach->file_name) ? esc_html($attach->file_name):"";?></span></a>
                                  <?php if((($comment->created_by == $current_user->ID) || ($current_user->has_cap('manage_options')) || ($wppmfunction->has_comment_permission('edit_task_comment',$id,$comment->id))) && ($task->is_archived!=1)){ ?>
                                    <span class="wppm_thread_action_btn" onclick="wppm_thread_attachment_remove(this,<?php echo !empty($attach->id) ? esc_attr($attach->id) : 0; ?>,<?php echo !empty($comment->id) ? esc_attr($comment->id) : 0; ?>,<?php echo !empty($id) ? esc_attr($id) : 0; ?>,<?php echo !empty($proj_id) ? esc_attr($proj_id) : 0;?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cancel.svg'); ?>" alt="cancel"></span>
                                  <?php } ?>
                                </td>
                              </tr>
                              <input type="hidden" name="wppm_ajax_nonce" id="wppm_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_remove_thread_attachment' ) ); ?>">
                            <?php }
                          endforeach;
                        } ?>
                        </tbody>
                      </table>
                    <?php do_action('wppm_after_comment_attachment',$id,$comment->id);?>
                    <?php endif;?>
                  </div>
                </div>
            <?php } 
            } ?>
      </div>
    </div>
    <div class="wppm_individual_task_widget col-sm-4 wppm_sidebar col-md-3 wppm-ot-sidebar">
      <?php
      // Sidebar (compact, like the project overview): Status with a deadline hint, Task Creator,
      // Assignees. Same ids, edit handlers and Appearance > Widget colors as before.
      $wppm_ot_sb_deadline = '';
      $wppm_ot_sb_class    = '';
      if ( (int) $task->status === 4 ) {
        $wppm_ot_sb_deadline = __( 'Completed', 'taskbuilder' );
        $wppm_ot_sb_class    = ' is-done';
      } elseif ( ! empty( $wppm_ot_has_due ) ) {
        $wppm_ot_sb_days = (int) round( ( strtotime( substr( $task->end_date, 0, 10 ) ) - strtotime( $current_date ) ) / DAY_IN_SECONDS );
        if ( $wppm_ot_sb_days < 0 ) {
          /* translators: %d: number of days the task is past its due date */
          $wppm_ot_sb_deadline = sprintf( _n( 'Overdue by %d day', 'Overdue by %d days', abs( $wppm_ot_sb_days ), 'taskbuilder' ), abs( $wppm_ot_sb_days ) );
          $wppm_ot_sb_class    = ' is-overdue';
        } elseif ( $wppm_ot_sb_days === 0 ) {
          $wppm_ot_sb_deadline = __( 'Due today', 'taskbuilder' );
          $wppm_ot_sb_class    = ' is-soon';
        } else {
          /* translators: %d: number of days until the task is due */
          $wppm_ot_sb_deadline = sprintf( _n( 'Due in %d day', 'Due in %d days', $wppm_ot_sb_days, 'taskbuilder' ), $wppm_ot_sb_days );
          $wppm_ot_sb_class    = $wppm_ot_sb_days <= 3 ? ' is-soon' : '';
        }
      }
      ?>
      <div class="row wppm_widget wppm-ot-widget-compact" id="wppm_status_widget">
        <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>">
          <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>"><?php echo esc_html_e('Status','taskbuilder')?></h4>
          <span class="wppm_admin_label" style="background-color:<?php echo (isset($task_status->bg_color))? esc_attr($task_status->bg_color):""?>;color:<?php echo (isset($task_status->color))? esc_attr($task_status->color):""?>;"><?php echo (isset($task_status->name))? esc_html($task_status->name): esc_html__('No status','taskbuilder') ?></span>
            <?php
            if($user_role != 3){
              if((($current_user->has_cap('manage_options') || $wppm_current_user_capability == ('wppm_admin')  || ($flag==true) || ($wppmfunction->has_permission('change_task_status',$id))!="") && ($task->is_archived!=1))){
                ?>
                <span class="wppm_edit_task_details_widget" onclick="wppm_edit_task_status(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Change status','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Change status','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
                <?php
              }
            }
          ?>
        </div>
        <?php if ( $wppm_ot_sb_deadline !== '' ) { ?>
        <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
          <div class="wppm_sidebar_labels wppm-ot-deadline<?php echo esc_attr( $wppm_ot_sb_class ); ?>">
            <span class="dashicons <?php echo $wppm_ot_sb_class === ' is-done' ? 'dashicons-yes-alt' : ( $wppm_ot_sb_class === ' is-overdue' ? 'dashicons-clock' : 'dashicons-calendar-alt' ); ?>" aria-hidden="true"></span>
            <span class="wppm-ot-deadline-text"><?php echo esc_html( $wppm_ot_sb_deadline ); ?></span>
            <?php if ( ! empty( $wppm_ot_has_due ) ) { ?><span class="wppm-ot-deadline-date"><?php echo esc_html( $wppm_ot_due_txt ); ?></span><?php } ?>
          </div>
        </div>
        <?php } ?>
      </div>
      <div class="row wppm_widget" id="wppm_raisedby_widget">
        <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>"> 
          <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>">
          <?php echo esc_html_e('Task Creator','taskbuilder')?></h4>
          <?php if($user_role != 3){
                  if ((($wppmfunction->has_permission('change_raised_by',$id ) || $current_user->has_cap('manage_options')) && ($task->is_archived!=1))) { ?>
                    <span class="wppm_edit_task_details_widget" onclick="wppm_edit_task_creator(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Change task creator','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Change task creator','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
            <?php }
                }?>
        </div>
        <?php
        if(isset($task->created_by)){
          $user_info = get_userdata($task->created_by);
        }else{
          $user_info ="";
        }
        // Profile link only for viewers who may open that profile; add-ons can point it elsewhere.
        $wppm_ot_creator_url = ( !empty($user_info) && current_user_can( 'edit_user', $user_info->ID ) ) ? get_edit_user_link( $user_info->ID ) : '';
        $wppm_ot_creator_url = apply_filters( 'wppm_task_creator_profile_url', $wppm_ot_creator_url, $user_info, $task->id );
        ?>
        <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
          <div class="wppm-ot-person">
              <span class="wppm_task_user_avatar"><?php echo (get_avatar($task->created_by, 64, "mysteryman", !empty($user_info) ? $user_info->display_name : '')); ?></span>
              <span class="wppm-ot-person-text">
                <?php if ( $wppm_ot_creator_url ) { ?>
                  <a class="wppm_task_user_names wppm-ot-person-link" href="<?php echo esc_url( $wppm_ot_creator_url ); ?>" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>;" title="<?php esc_attr_e('View profile','taskbuilder'); ?>"><?php echo esc_html($user_info->display_name); ?></a>
                <?php } else { ?>
                  <span class="wppm_task_user_names" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>;"><?php echo isset($user_info->display_name)?esc_html($user_info->display_name):esc_html__('Unknown user','taskbuilder'); ?></span>
                <?php } ?>
                <?php if ( !empty($task->date_created) ) { ?>
                  <span class="wppm-ot-person-meta"><?php
                    /* translators: %s: task creation date */
                    echo esc_html( sprintf( __('Created %s','taskbuilder'), wp_date( get_option('date_format'), strtotime( $task->date_created ) ) ) );
                  ?></span>
                <?php } ?>
              </span>
          </div>
        </div>
      </div>
      <div class="row wppm_widget" id="wppm_task_users_widget_container">
        <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>"> 
          <?php
          // Assignees shown below (members of the project), counted for the header badge.
          $wppm_ot_assignees = array();
          if ( ! empty($users) && ! empty($project_data['users']) ) {
            $proj_users = explode(',',$project_data['users']);
            foreach ( $users as $user ) {
              if ( in_array( $user, $proj_users ) ) { $wppm_ot_assignees[] = $user; }
            }
          }
          ?>
          <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>;"><?php echo esc_html_e('Assignees','taskbuilder')?><?php if ( ! empty( $wppm_ot_assignees ) ) { ?><span class="wppm-ot-count"><?php echo esc_html( count( $wppm_ot_assignees ) ); ?></span><?php } ?></h4>
          <?php
              if($user_role != 3){
                  if ((($wppmfunction->has_permission('assign_task_users',$id ) || $current_user->has_cap('manage_options')) && ($task->is_archived!=1))) { ?>
                    <span class="wppm_edit_task_details_widget" onclick="wppm_edit_task_users(<?php echo esc_attr($id) ?>,<?php echo esc_attr($proj_id) ?>,<?php echo esc_attr($project_id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Change assignees','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Change assignees','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
            <?php }
              }?>
        </div>
        <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
          <div id="wppm_task_users">
            <?php
            $i=0;
            foreach ( $wppm_ot_assignees as $user ) {
                $user_data = get_userdata($user);
                $i++;
                ?>
                <div class="wppm-ot-person">
                    <span class="wppm_task_user_avatar"><?php echo (get_avatar($user, 64, "mysteryman", !empty($user_data) ? $user_data->display_name : '')); ?></span>
                    <span class="wppm-ot-person-text"><span class="wppm_task_user_names" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>;"><?php echo ((!empty($user_data))? esc_html($user_data->display_name) :"") ?></span></span>
                </div>
                <?php
            }
            if($i==0){ ?>
              <span class="wppm_display_user_none" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>"><?php echo esc_html_e('No one assigned yet','taskbuilder'); ?></span> <?php
            }
            ?>
          </div>
        </div>
      </div>
      <?php do_action('wppm_after_task_widgets',$id,$task_id );?>
    </div>
    <input type="hidden" id="wppm_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_upload_file'))?>">
    <input type="file" id="wppm_attachment_upload" class="hidden" onchange="">
  </div>
</form>
<style>
  .wppm_comment_date i:hover{
    color: <?php echo esc_attr($appearance_settings['comment-date-hover-color'])?>;
  }
  #Layer_1{
    fill:red!important;
  }
</style>
<script>
jQuery( document ).ready( function( jQuery ) {
  const button = document.getElementById('wppm_print_task_btn');
  const box = document.getElementById('wppmprint_menu');

  // Show box on button click
  button.addEventListener('click', (e) => {
    e.stopPropagation(); // prevent document click from firing immediately
    if (box.parentNode && box.parentNode.classList && box.parentNode.classList.contains('wppm-ot-actions')) {
      box.style.left = button.offsetLeft + 'px';
      box.style.top = (button.offsetTop + button.offsetHeight + 6) + 'px';
    }
    box.style.display = 'flex';
  });

  // Prevent hiding when clicking inside box
  box.addEventListener('click', (e) => {
    e.stopPropagation();
  });

  // Hide when clicking outside
  document.addEventListener('click', () => {
    box.style.display = 'none';
  });
  // Property bar: date picker on the due-date chip (no-op when the user can't edit it).
  if (typeof wppm_ot_init_due === 'function') { wppm_ot_init_due(); }
  jQuery('#wppm_task_comment').on('focus', function(){
    // showMentionList('');
  });
<?php
  if ((($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task->id))){ ?>
    jQuery("#wppm_edit_tstart_date").flatpickr({
      enableTime: true,
      dateFormat: "Y-m-d H:i",
      onChange: function(selectedDates, dateStr, instance) {
        var data = {
          action: 'wppm_set_change_task_start_date',
          task_id:<?php echo esc_attr($task->id);?>,
          date:dateStr,
          _ajax_nonce:jQuery('#wppm_edit_tstart_date_ajax_nonce').val()
        };
        jQuery.post(wppm_admin.ajax_url, data, function(response) {
          instance.close();
          wppm_open_task(<?php echo esc_attr($task->id);?>);
        }); 
      },
    });
    jQuery("#wppm_edit_tend_date").flatpickr({
      enableTime: true,
      dateFormat: "Y-m-d H:i",
      onChange: function(selectedDates, dateStr, instance) {
        var data = {
          action: 'wppm_set_change_task_end_date',
          task_id:<?php echo esc_attr($task->id);?>,
          date:dateStr,
          _ajax_nonce:jQuery('#wppm_edit_tend_date_ajax_nonce').val()
        };
        jQuery.post(wppm_admin.ajax_url, data, function(response) {
          instance.close();
          wppm_open_task(<?php echo esc_attr($task->id);?>);
        });
      },
    });
    // Details tiles: the date values are role="button"; Enter / Space opens the picker like a click.
    jQuery('#wppm_edit_tstart_date, #wppm_edit_tend_date').on('keydown', function(e){
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.click(); }
    });
  <?php } ?>
  <?php foreach ($wppm_checklist as $chklist) { ?>
          var $checkboxes = jQuery('.wppm_checklist_item_'+<?php echo esc_attr($chklist->id);?>);
          var $progress = jQuery('#CheckProgress_'+<?php echo esc_attr($chklist->id);?>);
          var total = $checkboxes.length;
          var checked = jQuery('.wppm_checklist_item_'+<?php echo esc_attr($chklist->id);?>).filter(':checked').length;
          var progressWidth = Math.ceil((checked / total) * 100);
          jQuery('#CheckProgress_'+<?php echo esc_attr($chklist->id);?>).css('background','#5ba4cf');
          jQuery('#CheckProgress_'+<?php echo esc_attr($chklist->id);?>).css('width', progressWidth + '%');
          if(progressWidth>0){
            jQuery('#wppm_progressbar_label_'+<?php echo esc_attr($chklist->id);?>).text(progressWidth+'%');
          }
    <?php $wppm_checklist_items = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist_items where checklist_id=%d",$chklist->id));
          foreach ($wppm_checklist_items as $chkitems) { 
          ?>  jQuery( '#wppm_checklist_'+<?php echo esc_attr($chkitems->id);?>).on("mouseover", function () {
                jQuery( '#wppm_checklist_action_'+<?php echo esc_attr($chkitems->id);?>).css("display","inline");
                jQuery( '#wppm_checklist_'+<?php echo esc_attr($chkitems->id);?>).css("background-color","#e7e8ea");
              })
              jQuery( '#wppm_checklist_'+<?php echo esc_attr($chkitems->id);?>).on("mouseout", function () {
                jQuery( '#wppm_checklist_action_'+<?php echo esc_attr($chkitems->id);?>).css("display","none");
                jQuery( '#wppm_checklist_'+<?php echo esc_attr($chkitems->id);?>).css("background-color","#ffffff");
              })
          <?php
          }
    } 
    $bold = (isset($wppm_toolbar_actions['bold']) && $wppm_toolbar_actions['bold']==1)? 'bold' :"";
    $italic = (isset($wppm_toolbar_actions['italic']) && $wppm_toolbar_actions['italic']==1)? 'italic' :"";   
    $underline = (isset($wppm_toolbar_actions['underline']) && $wppm_toolbar_actions['underline']==1)?'underline' :"";   
    $blockquote = (isset($wppm_toolbar_actions['blockquote']) && $wppm_toolbar_actions['blockquote']==1)? 'blockquote' :"";   
    $align = (isset($wppm_toolbar_actions['align']) && $wppm_toolbar_actions['align']==1)?  ' alignleft aligncenter alignright ' :"";   
    $bullist = (isset($wppm_toolbar_actions['bullist']) && $wppm_toolbar_actions['bullist']==1)? 'bullist' :""; 
    $numlist = (isset($wppm_toolbar_actions['numlist']) && $wppm_toolbar_actions['numlist']==1)? 'numlist' :"";     
    $rtl = (isset($wppm_toolbar_actions['rtl']) && $wppm_toolbar_actions['rtl']==1)? 'rtl' :"";     
    $link = (isset($wppm_toolbar_actions['link']) && $wppm_toolbar_actions['link']==1)? 'link' :""; 
    $image = (isset($wppm_toolbar_actions['wppm_insert_editor_img']) && $wppm_toolbar_actions['wppm_insert_editor_img']==1)? 'image' :"";     
    $forecolor = (isset($wppm_toolbar_actions['forecolor']) && $wppm_toolbar_actions['forecolor']==1)? 'forecolor' :""; 
    $backcolor = (isset($wppm_toolbar_actions['backcolor']) && $wppm_toolbar_actions['backcolor']==1)? 'backcolor' :""; 
    $strikethrough = (isset($wppm_toolbar_actions['strikethrough']) && $wppm_toolbar_actions['strikethrough']==1)? 'strikethrough' :"";
    $toolbar = trim("$bold $italic $underline $blockquote | $align | $bullist $numlist | $rtl | $link $image | $forecolor $backcolor $strikethrough");
    if(($wppm_tinymce_visibility_open_task==1)){ ?>
      // "Show TinyMCE editor in open task": open the comment editor on load, exactly as a
      // click on the comment box does (same toolbar, @mentions and Post button).
      if (typeof wppm_add_task_comment === 'function' && jQuery('#wppm_task_comment').length) {
        wppm_add_task_comment();
      }
        <?php } ?>
    });

jQuery(function(jQuery){
    // Checklist Sorting
  jQuery(".wppm_checklist_items_container").sortable({
      handle: ".wppm_chk_items_drag",
      update: function() {
          let order = [];
          jQuery(this).find("li").each(function(){
              order.push(jQuery(this).data("id")); // checklist item id
          });

          // AJAX Save
          jQuery.post(wppm_admin.ajax_url, {
              action: "wppm_update_checklist_order",
              order: order,
              task_id: <?php echo esc_attr($id); ?>,
              _ajax_nonce: '<?php echo esc_attr( wp_create_nonce( 'wppm_update_checklist_order' ) ); ?>'
          }, function(response_str){
              var response = JSON.parse(response_str);
              jQuery('.wppm_submit_wait').hide();
              if (response.sucess_status=='1') {
                jQuery('#wppm_alert_success .wppm_alert_text').text(response.messege);
              }
              jQuery('#wppm_alert_success').slideDown('fast',function(){});
              setTimeout(function(){ jQuery('#wppm_alert_success').slideUp('fast',function(){}); }, 3000);
          });
      }
  });

});

function wppm_cancel_comment(){ <?php
  if(!empty($wppm_rich_text_editor) && ($wppm_rich_text_editor == 1)){
  ?>
    tinyMCE. activeEditor. setContent('');
    tinymce.remove('#wppm_task_comment');
    jQuery('#wppm_comment_btn').hide();
  <?php } else{ 
    ?>
    jQuery('#wppm_task_comment').css("width", "80%");
    jQuery('#wppm_task_comment').css("height", "30px");
    jQuery('#wppm_task_comment').css("color", "#000");
    jQuery('#wppm_task_comment').css("padding", "5px");
    jQuery('#wppm_task_comment').css(" margin-bottom", "15px");
    jQuery('#wppm_task_comment').css("overflow", "hidden");
    jQuery('#wppm_task_comment').css("border", "1 px solid #eee");
    jQuery('#wppm_task_comment').css("color", "#eee");
    jQuery('#wppm_task_comment').css("margin-top", "10px");
    jQuery('#wppm_comment_btn').hide();
  <?php }?>
}

function wppm_add_task_comment(){
  if((wppm_admin.rich_text_editor == 1)){
    tinymce.remove();
    tinymce.init({ 
      selector:'#wppm_task_comment',
      body_id: 'wppm_task_comment',
      directionality : '<?php //echo 'rtl'; ?>',
      menubar: false,
      statusbar: false,
      height : '200',
      width  : '100%',
      plugins: [
          'lists link image directionality paste textcolor'
      ],
      image_advtab: true,
      toolbar:'<?php echo esc_js(  $toolbar  ); ?>',
      branding: false,
      autoresize_bottom_margin: 20,
      browser_spellcheck : true,
      relative_urls : false,
      remove_script_host : false,
      convert_urls : true,
      paste_as_text: true,
      setup: function (editor) {
        wppmMentionSetup(editor);
      }
    });
  } else{
    jQuery('#wppm_task_comment').css("width", "100%");
    jQuery('#wppm_task_comment').css("height", "160px");
    jQuery('#wppm_task_comment').css("color", "#000");
  }
  jQuery('#wppm_comment_btn').show();
}

function wppm_submit_task_comment(id, proj_id){
  jQuery('#wppm_mention_list').remove();
  var dataform = new FormData(jQuery('#wppm_open_task')[0]);
  dataform.append('action','wppm_submit_task_comment');
  let comment_body;
  if(wppm_admin.rich_text_editor == 1){
    const editor = tinyMCE.get('wppm_task_comment');
    // Remove dropdown from TinyMCE iframe
    const dropdown = editor.getDoc().getElementById('wppm_mention_list');
    if (dropdown) {
        dropdown.remove();
    }
    comment_body = editor.getContent().trim();
    //comment_body = tinyMCE.get('wppm_task_comment').getContent().trim();
    // remove mention dropdown if accidentally inserted
    //comment_body = comment_body.replace(/<div[^>]*id="wppm_mention_list"[^>]*>.*?<\/div>/gi, '');
    comment_body = comment_body.replace( /<div class="mention-item"[\s\S]*?<\/div>/g, '');
  } else {
    comment_body = jQuery("#wppm_task_comment").val();
  }
  dataform.append('comment_body', comment_body);
  dataform.append('task_id', id);
  jQuery('#wppm_task_container').html(wppm_admin.loading_html);
  jQuery.ajax({
    url: wppm_admin.ajax_url,
    type: 'POST',
    data: dataform,
    processData: false,
    contentType: false
  })
  .done(function () {
    if (proj_id != 0 && proj_id != "") {
      wppm_open_project_tasks(id, proj_id);
    } else {
      wppm_open_task(id);
    }
  });
}

function wppm_add_checklist_item(checklist_id){
  jQuery('#wppm_add_checklist_label_container_'+checklist_id).show();
  jQuery('#wppm_add_checklist_item_btn_'+checklist_id).hide();
  jQuery('.wppm_add_checklist_label_container_'+checklist_id).show();
  jQuery('.wppm_checklist_item_label_'+checklist_id).css('height', '30px');
  jQuery('.wppm_add_new_item_btn_'+checklist_id).css('margin', '10px');
}

function wppm_add_checklist(){
  jQuery('#wppm_add_checklist').hide();
  jQuery('#wppm_add_new_checklist').show();
}

function wppm_remove_add_checklist_container(checklist_id){
  jQuery('#wppm_add_checklist_label_container_'+checklist_id).hide();
  jQuery('#wppm_add_checklist_item_btn_'+checklist_id).show();
}

function wppm_remove_add_checklist(){
  jQuery('#wppm_add_new_checklist').hide();
  jQuery('#wppm_add_checklist').show();
}

function wppm_upload_file(){
    jQuery('#wppm_attachment_upload').off('change');
    jQuery('#wppm_attachment_upload').on('change', function() {
      var flag = false;
      var file = this.files[0];
      jQuery('#wppm_attachment_upload').val('');
      var allowedExtension = ['exe', 'php','js'];
	    var file_name_split = file.name.split('.');
	    var file_extension = file_name_split[file_name_split.length-1];
      file_extension = file_extension.toLowerCase();	
      if( (jQuery.inArray(file_extension,allowedExtension)  > -1)){
        flag = true;
        alert("<?php echo esc_js(__( 'Attached file type not allowed!', 'taskbuilder' ) ); ?>");

      };
      <?php
      $max_upload = (int)(ini_get('upload_max_filesize')); ?>
      var current_filesize=file.size/1000000;
      if(current_filesize > <?php echo esc_attr($max_upload); ?>){
				flag = true;
				alert("<?php echo esc_js(__('File size exceed allowed limit!','taskbuilder')); ?>");
			}
      if (!flag){
        var html_str = '<div class="wppm_attachment">'+
                          '<div class="progress" style="float: none !important; width: unset !important;">'+
                              '<div class="progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" style="width:0%">'+
                                file.name+
                              '</div>'+
                              '<span class="wppm_attachment_cancel" onclick="wppm_attachment_cancel(this);" style="display:none;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cross_icon.svg'); ?>" alt="delete_icon"></span>'+
                          '</div>'+
                        '</div>';
          jQuery('.wppm_attachment_container').show();
          jQuery('.wppm_attachment_container').append(html_str);
          var attachment = jQuery('.wppm_attachment_container').find('.wppm_attachment').last();
          var data = new FormData();
            data.append('file', file);
            data.append('arr_name', file.name);
            data.append('action', 'wppm_upload_file');
            data.append('nonce', jQuery('#wppm_nonce').val().trim());
            jQuery.ajax({
              type: 'post',
              url: wppm_admin.ajax_url,
              data: data,
              xhr: function(){
                var xhr = new window.XMLHttpRequest();
                xhr.upload.addEventListener("progress", function(evt){
                  if (evt.lengthComputable) {
                    var percentComplete = Math.floor((evt.loaded / evt.total) * 100);
                    jQuery(attachment).find('.progress-bar').css('width',percentComplete+'%');
                  }
                }, false);
                return xhr;
              },
              processData: false,
              contentType: false,
              success: function(response) {
                var return_obj=JSON.parse(response);
                jQuery(attachment).find('.wppm_attachment_cancel').show();
                if( parseInt(return_obj.id) != 0 ){
                  jQuery(attachment).append('<input type="hidden" class="wppm_comment_attachment" name="wppm_comment_attachment[]" value="'+return_obj.id+'">');
                  jQuery(attachment).find('.progress-bar').addClass('progress-bar-success');
                }else {
                  jQuery(attachment).find('.progress-bar').addClass('progress-bar-danger');
                }
              }
            });    
      }
    });
    jQuery('#wppm_attachment_upload').trigger('click');
}

function wppmMentionSetup(editor) {
    let mentionIndex = -1;
        editor.on('keyup', function (e) {
            editor.lastMentionRange = editor.selection.getRng();
            let rng = editor.selection.getRng();
            let node = rng.startContainer;
  
            if (!node || node.nodeType !== 3) return;

            let text = node.textContent;
            let cursorPos = rng.startOffset;
            let textBeforeCursor = text.substring(0, cursorPos);

            let match = textBeforeCursor.match(/@(\w*)$/);
            let dropdown = getMentionDropdown(editor);

            if (match) {
                let query = match[1];
                let rect = rng.getBoundingClientRect();
                if (!rect || rect.top === 0) {
                    rect = editor.selection.getNode().getBoundingClientRect();
                }
                let top = rect.bottom + editor.getWin().scrollY;
                let left = rect.left + editor.getWin().scrollX;
                jQuery.post(wppm_admin.ajax_url, {
                    action: 'wppm_filter_autocomplete',
                    term: query,
                    field : 'task_user_name',
                    task_id:<?php echo esc_attr($task_id) ?>,
                    proj_id:<?php echo esc_attr($proj_id) ?>
                }, function (res) {

                    if (typeof res === "string") res = JSON.parse(res);
                    if (res.success) res = res.data;

                    if (!Array.isArray(res)) return;

                    dropdown.empty();
                    if( res.length === 0 ){
                        dropdown.hide();
                        return;
                    }else{
                      res.forEach(user => {
                          let item = jQuery('<div>')
                          .addClass('mention-item')
                          .attr('data-username', user.label)
                          .attr('data-user-id', user.user_id)
                          .text(user.label)
                          .css({
                              padding: '8px 12px',
                              cursor: 'pointer',
                              fontSize: '14px',
                              color: '#333',
                              background: '#fff',
                              borderBottom: '1px solid #eee'
                          });

                      item.on('mouseenter', function () {
                          jQuery(this).css({
                              background: '#0073aa',
                              color: '#fff'
                          });
                      });
                      item.on('mouseleave', function () {
                          if (!jQuery(this).hasClass('active')) {
                              jQuery(this).css({
                                  background: '#fff',
                                  color: '#333'
                              });
                          }
                      });
                      dropdown.append(item);
                    });
                     let items = dropdown.find('.mention-item');
                      items.removeClass('active').css({
                          background: '#fff',
                          color: '#333'
                      });
                      items.eq(0)
                          .addClass('active')
                          .css({
                              background: '#0073aa',
                              color: '#fff'
                    });
                    mentionIndex = 0;
                    updateActiveItem(items.eq(0), mentionIndex);
                    dropdown.css({
                          position: 'absolute',
                          display: 'none',
                          background: '#fff',
                          border: '1px solid #ddd',
                          borderRadius: '6px',
                          padding: '5px 0',
                          minWidth: '180px',
                          maxHeight: '220px',
                          overflowY: 'auto',
                          boxShadow: '0 4px 10px rgba(0,0,0,.15)',
                          zIndex: 999999999999999
                    }).show();
                }
              });
            } else {
                dropdown.hide();
            }
        });
        editor.on('keydown', function (e) {
          let dropdown = getMentionDropdown(editor);
          let items = dropdown.find('.mention-item');

          if (!dropdown.is(':visible') || !items.length) return;

          // DOWN
          if (e.key === 'ArrowDown') {
              e.preventDefault();
              mentionIndex++;

              if (mentionIndex >= items.length) {
                  mentionIndex = 0;
              }
              updateActiveItem(items, mentionIndex);
              items.removeClass('active').css({
                  background: '#fff',
                  color: '#333'
              });

              items.eq(mentionIndex)
                  .addClass('active')
                  .css({
                      background: '#0073aa',
                      color: '#fff'
                  });  
              }

              // UP
              if (e.key === 'ArrowUp') {
                  e.preventDefault();
                  mentionIndex--;
                  if (mentionIndex < 0) {
                      mentionIndex = items.length - 1;
                  }
                  updateActiveItem(items, mentionIndex);
                  items.removeClass('active').css({
                    background: '#fff',
                    color: '#333'
                  });

              items.eq(mentionIndex)
                  .addClass('active')
                  .css({
                      background: '#0073aa',
                      color: '#fff'
                  });
              }
              // ENTER
              if (e.key === 'Enter') {
                  if (mentionIndex >= 0) {
                      e.preventDefault();
                      items.eq(mentionIndex).trigger('click');
                  }
              }
              // ESC
              if (e.key === 'Escape') {
                  dropdown.hide();
                  mentionIndex = -1;
              }
            });
        editor.on('click', function (e) {
            let target = jQuery(e.target);
            if (target.hasClass('mention-item')) {
                let username = target.data('username');
                let userId = target.data('user-id');

                editor.focus();

                let rng = editor.lastMentionRange || editor.selection.getRng();
                editor.selection.setRng(rng);

                let node = rng.startContainer;
                if (!node || node.nodeType !== 3) return;

                let text = node.textContent;
                let cursorPos = rng.startOffset;

                let lastAtIndex = text.substring(0, cursorPos).lastIndexOf('@');

                if (lastAtIndex !== -1) {

                    let range = editor.selection.getRng();
                    range.setStart(node, lastAtIndex);
                    range.setEnd(node, cursorPos);

                    editor.selection.setRng(range);

                    editor.selection.setContent(
                        '<span class="wppm-mention" contenteditable="false" data-username="' + username + '" data-user-id="' + userId + '">@' + username + '</span>&nbsp;'
                    );
                }
                getMentionDropdown(editor).hide();
            }
        });

        editor.on('blur', function () {
            getMentionDropdown(editor).hide();
        });

        editor.on('init', function () {
            let body = editor.getBody();
            if (!body) return;

            body.addEventListener('mousedown', function (e) {
                if (e.target.classList.contains('mention-item')) {
                    e.preventDefault();
                }
            });
            if (!editor.mentionDropdown) {
                  editor.mentionDropdown = jQuery('<div class="mention-dropdown"></div>');
                  jQuery('body').append(editor.mentionDropdown); // ✅ ONLY HERE
          }
        });
}
</script>
