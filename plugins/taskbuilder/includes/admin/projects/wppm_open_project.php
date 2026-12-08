<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$current_user,$wppmfunction;
$wppm_project_time = get_option('wppm_project_time');
$wppm_default_project_date = get_option('wppm_default_project_date');
$wppm_public_projects_permission = get_option('wppm_public_projects_permission');
$appearance_settings = get_option("wppm-ap-individual-project");
// Untouched default button colors -> modern indigo + button hierarchy; saved colors are kept.
$wppm_op_modern_btns = $wppmfunction->wppm_apply_modern_op_buttons( $appearance_settings );
$wppm_tinymce_visibility_open_project = get_option('wppm_tinymce_visibility_open_project');
$settings = get_option("wppm-ap-modal");
$wppm_rich_text_editor = get_option('wppm_rich_text_editor');
$wppm_toolbar_actions = get_option('wppm_toolbar_actions');
$wppm_date_setting = get_option('wppm_date_setting');
$wppm_proj_hide_comment_section = get_option('wppm_proj_hide_comment_section');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_deafault_time_duration_project = get_option('wppm_display_time_duration_project');
$current_date = wp_date('Y-m-d');
$id = isset($_POST) && isset($_POST['id']) ? absint(sanitize_text_field(wp_unslash($_POST['id']))) : 0;
if (!isset($id)) {exit;}
$wppm_can_create_project = ($current_user->has_cap('manage_options')) || $wppm_current_user_capability == 'wppm_manager'|| $wppm_current_user_capability == 'wppm_admin';
$wppm_can_create_project = apply_filters( 'wppm_can_create_project', $wppm_can_create_project, $current_user->ID, $id );
$auth_id = $wppmfunction->get_project_fields($id,'project_auth_code',true);
$auth_id = sanitize_text_field($auth_id);
$project = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project where id = %d",$id));
$orderby_sql = (sanitize_sql_orderby("create_time DESC"));
// url authentication.
$auth_code = isset( $_POST['auth-code'] ) ? sanitize_text_field( $_POST['auth-code'] ) : ''; // phpcs:ignore
if ( ! $auth_code ) {
  $auth_code = isset( $_POST['auth_code'] ) ? sanitize_text_field( $_POST['auth_code'] ) : ''; // phpcs:ignore
}

if ( $auth_code && $auth_id == $auth_code ) {
  $url_auth = true;
}
$project_comment = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_comment where proj_id = %d ORDER BY $orderby_sql",$id));
if(isset($project->users)){
  $users = explode(",",$project->users);
}else{
  $users = "";
}
$wppm_users_role = get_option('wppm_user_role');
$current_user_role='';
if ( ! empty( $users ) && in_array( $current_user->ID, $users, true ) ) {
    $current_user_role = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT role_id
             FROM {$wpdb->prefix}wppm_project_users
             WHERE proj_id = %d
             AND user_id = %d",
            $id,
            $current_user->ID
        )
    );
}
if(isset($project->status)){
  $projstatus = absint($project->status);
  $project_status = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_statuses where id = %d",$projstatus));
}
if(isset($project->cat_id)){
  $projcat = absint($project->cat_id);
  $project_category = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_categories where id = %d",$projcat));
}
if(!empty($project->description)){
  $project_description = ! empty( $project->description ) ? $project->description : '';
}
if($wppm_project_time == 1){
  $psDate = new DateTime($project->start_date);
  $peDate = new DateTime($project->end_date);
  if($project->start_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $proj_start_date = '0000-00-00 00:00:00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $proj_start_date = '00-00-0000 00:00:00';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $proj_start_date = '00-00-0000 00:00:00';
    }else{
      $proj_start_date = '0000-00-00 00:00:00';
    }
  }if($project->end_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $proj_end_date = '0000-00-00 00:00:00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $proj_end_date = '00-00-0000 00:00:00';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $proj_end_date = '00-00-0000 00:00:00';
    }else{
      $proj_end_date = '0000-00-00 00:00:00';
    }
  }if($project->start_date!='0000-00-00 00:00:00'){
     if(!empty($wppm_date_setting)){
      $proj_start_date = $psDate->format($wppm_date_setting);
    }else{
      $proj_start_date = isset($project->start_date)? $project->start_date:"";
    }
  }
  if($project->end_date!='0000-00-00 00:00:00'){
     if(!empty($wppm_date_setting)){
      $proj_end_date = $peDate->format($wppm_date_setting);
    }else{
      $proj_end_date = isset($project->end_date) ? $project->end_date: "" ;
    }
  }
} elseif($wppm_project_time == 0){
  $psDate = isset($project->start_date) ? new DateTime($project->start_date): "";
  $peDate = isset($project->end_date) ? new DateTime($project->end_date):"";
  $proj_start_date = !empty($psDate) ? $psDate->format( 'Y-m-d'):"";
  $proj_end_date =  !empty($peDate) ? $peDate->format( 'Y-m-d'):"";
  if($project->start_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $proj_start_date = '0000-00-00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $proj_start_date = '00-00-0000';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $proj_start_date = '00-00-0000';
    }else{
      $proj_start_date = '0000-00-00';
    }
  }
  if($project->end_date=='0000-00-00 00:00:00'){
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $proj_end_date = '0000-00-00';
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $proj_end_date = '00-00-0000';
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $proj_end_date = '00-00-0000';
    }else{
      $proj_end_date = '0000-00-00';
    }
  }else{
    if($wppm_date_setting=='Y-m-d H:i:s'){
      $proj_start_date = $psDate->format('Y-m-d');
      $proj_end_date = $peDate->format('Y-m-d');
    }elseif($wppm_date_setting=='d-m-Y H:i:s'){
      $proj_start_date = $psDate->format('d-m-Y');
      $proj_end_date = $peDate->format('d-m-Y');
    }elseif($wppm_date_setting=='m-d-Y H:i:s'){
      $proj_start_date = $psDate->format('m-d-Y');
      $proj_end_date = $peDate->format('m-d-Y');
    }else{
      $proj_start_date = !empty($psDate) ? $psDate->format( 'Y-m-d'):"";
      $proj_end_date =  !empty($peDate) ? $peDate->format( 'Y-m-d'):"";
    }
  }
}

$project_data = $wppmfunction->get_project($id);
$project_users = explode(",",$project_data['users']);
 if(!empty($id)){
    $project_id = esc_sql($id);
    $public_proj_meta = $wpdb->get_var( "SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta where project_id= '$project_id' AND meta_key='public_project'");
}else{
    $public_proj_meta ="";
}

if (!(($current_user->ID && $current_user->has_cap('manage_options')) || in_array($current_user->ID,$project_users) || ((!in_array($current_user->ID,$project_users)) && $public_proj_meta == '1')|| ($project_data['created_by']==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || ($current_user->ID && $current_user->has_cap('wppm_admin')) || ((!empty($auth_code)) && $url_auth==true))) {
  ?>
  <div style="align-item:center;" ><h6><?php esc_attr_e( 'Unauthorized access!', 'taskbuilder' ); ?></h6></div>
  <?php
  wp_die();
}
if( $wppm_current_user_capability == 'wppm_admin' ||  $current_user->has_cap('manage_options') || $project_data['created_by']==$current_user->ID){
    $archive_style= "display:inline;";
}else{
    $archive_style= "display:none;";
}
?>
<?php
// Top-level, non-archived tasks of this project — for the summary strip and the Tasks tab count.
$wppm_op_stats = $wpdb->get_row( $wpdb->prepare(
  "SELECT COUNT(*) AS total,
          SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) AS done,
          SUM(CASE WHEN status != 4 AND end_date != '0000-00-00 00:00:00' AND CAST(end_date AS DATE) < %s THEN 1 ELSE 0 END) AS overdue
   FROM {$wpdb->prefix}wppm_task
   WHERE project = %d AND (parent_task_id = 0 OR parent_task_id IS NULL) AND is_archived = 0",
  $current_date,
  $id
) );
$wppm_op_total   = !empty($wppm_op_stats->total) ? (int) $wppm_op_stats->total : 0;
$wppm_op_done    = !empty($wppm_op_stats->done) ? (int) $wppm_op_stats->done : 0;
$wppm_op_overdue = !empty($wppm_op_stats->overdue) ? (int) $wppm_op_stats->overdue : 0;
$wppm_op_open    = $wppm_op_total - $wppm_op_done;
$wppm_op_percent = $wppm_op_total > 0 ? (int) round($wppm_op_done / $wppm_op_total * 100) : 0;
?>
<form id="wppm_open_project" method="post" class="wppm-op-shell" style="--op-accent:<?php echo esc_attr($appearance_settings['menu-button-bg-color']); ?>;">
  <div class="row">
    <div class="col-sm-12 wppm-op-toolbar">
      <nav class="wppm-op-headline wppm-op-crumbs" aria-label="<?php echo esc_attr__('Breadcrumb','taskbuilder'); ?>">
        <span class="wppm-op-back" id="wppm_project_list" role="button" tabindex="0" title="<?php echo esc_attr__('Project List','taskbuilder'); ?>" onclick="wppm_get_project_list()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_project_list();}"><span class="dashicons dashicons-arrow-left-alt2"></span><span><?php echo esc_html_e('Project List','taskbuilder');?></span></span>
        <span class="wppm-op-crumb-sep" aria-hidden="true">/</span>
        <span class="wppm-heading-inline wppm-op-crumb-current" aria-current="page" title="<?php echo esc_attr( $project->project_name ); ?>"><?php echo esc_html( $project->project_name ); ?></span>
      </nav>
      <div class="wppm-op-actions<?php echo ! empty( $wppm_op_modern_btns ) ? ' wppm-op-actions--modern' : ''; ?>" data-wppm-more="<?php esc_attr_e('More actions','taskbuilder'); ?>" data-wppm-keep="#wppm_add_new_project_btn,#wppm_ai_project_summary_btn">
      <?php // AI status report for this project (Settings -> AI Assistant); hidden when not set up or not allowed.
      if ( class_exists( 'WPPM_AI' ) ) { WPPM_AI::summary_button( 'project', (int) $project->id ); } ?>
      <?php if($wppm_can_create_project){ ?>
              <span class="wppm-add-new-btn btn-primary" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>" id="wppm_add_new_project_btn" onclick="wppm_add_new_project()"><span style="margin-right:5px;"><img id="wppm_add_new_project_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/plus_icon.svg'); ?>" alt="plus_icon"></span><span><?php echo esc_html_e('Add New','taskbuilder');?></span></span>
      <?php } ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_archieve_project_btn" title="<?php echo ($project->is_archived==1 ) ? 'Restore Project' : 'Archive Project'; ?>" onclick="wppm_get_archive_project(<?php echo esc_attr($project->id) ?>,<?php echo esc_attr($project->is_archived) ?>,this)" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;<?php echo esc_attr($archive_style) ?>"
        data-name="<?php echo esc_attr($project->project_name); ?>"
        data-title="<?php echo ($project->is_archived==1) ? esc_attr__('Restore Project','taskbuilder') : esc_attr__('Archive Project','taskbuilder'); ?>"
        data-question="<?php echo ($project->is_archived==1) ? esc_attr__('Restore this project?','taskbuilder') : esc_attr__('Archive this project?','taskbuilder'); ?>"
        data-note="<?php echo ($project->is_archived==1) ? esc_attr__('The project returns to the active project list and its details can be edited again.','taskbuilder') : esc_attr__('The project moves to the archived list and its details are locked for editing. Nothing is deleted, and you can restore it at any time.','taskbuilder'); ?>"
        data-confirm="<?php echo ($project->is_archived==1) ? esc_attr__('Restore','taskbuilder') : esc_attr__('Archive','taskbuilder'); ?>"
        data-cancel="<?php esc_attr_e('Cancel','taskbuilder'); ?>"
        data-wait="<?php esc_attr_e('Please wait ...','taskbuilder'); ?>"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/archive_project.svg'); ?>" alt="archive"><span style="margin-left:5px;"><?php echo ($project->is_archived==1 ) ? esc_html_e('Restore Project','taskbuilder') : esc_html_e('Archive Project','taskbuilder');?></span></span>
      <input type="hidden" name="wppm_archive_project_ajax_nonce" id="wppm_archive_project_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_archive_project_ajax_nonce' ) ); ?>">
       <!-- Dashboard Button -->
      <a class="wppm-add-new-btn btn-primary" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>" href="<?php echo esc_url( WPPM_Functions::wppm_dashboard_url() ); ?>">
        <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/dashboard.svg'); ?>" alt="dashboard_icon">
        <?php esc_html_e('Dashboard','taskbuilder'); ?>
      </a>
      <?php $style = (($current_user->ID && $current_user->has_cap('manage_options')) || ($wppmfunction->has_project_permission('delete_project',$project->id))  || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || ($current_user->ID && $current_user->has_cap('wppm_admin')))? "display:inline":"display:none"; ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_delete_project_btn" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;<?php echo esc_attr($style) ?>" onclick="wppm_delete_project(<?php echo esc_attr($id) ?>)"><span style="margin-right:5px;"><img id="wppm_delete_project_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/delete2.svg'); ?>" alt="delete"></span><span><?php echo esc_html_e('Delete','taskbuilder');?></span></span>
      <?php $visibility_style = (($current_user->ID && ($current_user->has_cap('manage_options') || $current_user->has_cap('wppm_admin') || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager'))) && ($wppm_public_projects_permission==1))? "display:inline":"display:none"; ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_project_visibility" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;<?php echo esc_attr($visibility_style) ?>" onclick="wppm_get_project_visibility(<?php echo esc_attr($id) ?>)"><span style="margin-right:5px;"><img id ="wppm_task_list_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/wppm_visibility.svg'); ?>" alt="project_visibility"></span><span><?php echo esc_html_e('Project Visibility','taskbuilder');?></span></span>
      <?php do_action('wppm_after_open_project_buttons',$project->id); ?>
      <?php foreach ( wppm_get_locked_pro_addons_by_placement('toolbar') as $wppm_addon_key => $wppm_addon ) : ?>
      <a class="wppm-add-new-btn btn-primary wppm-locked-toolbar-btn" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>" href="<?php echo esc_url( wppm_pro_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( sprintf( __( '%s is a Pro feature. Click to upgrade.', 'taskbuilder' ), $wppm_addon['label'] ) ); ?>"><span class="wppm-pro-icon-wrap" style="margin-right:5px;"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/' . $wppm_addon['icon'] ); ?>" alt=""><span class="wppm-pro-badge-corner"><?php echo wppm_pro_badge_svg( 11 ); ?></span></span><span><?php echo esc_html( $wppm_addon['label'] ); ?></span></a>
      <?php endforeach; ?>
      </div>
      <script>if (typeof wppm_toolbar_more_init === "function") { wppm_toolbar_more_init(); }</script>
    </div>
  </div>
  <nav class="wppm-op-tabs" aria-label="<?php echo esc_attr__('Project','taskbuilder'); ?>">
    <span class="wppm-op-tab is-active" aria-current="page" role="button" tabindex="0" title="<?php echo esc_attr__('Reload','taskbuilder'); ?>" onclick="wppm_open_project(<?php echo esc_attr($id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_open_project(<?php echo esc_attr($id) ?>);}"><span class="dashicons dashicons-info-outline"></span><?php echo esc_html_e('Overview','taskbuilder');?></span>
    <span class="wppm-op-tab" id="wppm_project_tasks" role="button" tabindex="0" onclick="wppm_get_project_tasks(<?php echo esc_attr($id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_project_tasks(<?php echo esc_attr($id) ?>);}"><span class="dashicons dashicons-list-view"></span><?php echo esc_html_e('Tasks','taskbuilder');?><span class="wppm-op-tab-count"><?php echo esc_html($wppm_op_total); ?></span></span>
    <span class="wppm-op-tab" id="wppm_project_tasks_kanban_view" role="button" tabindex="0" onclick="wppm_get_project_tasks_kanban_view(<?php echo esc_attr($id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_project_tasks_kanban_view(<?php echo esc_attr($id) ?>);}"><span class="dashicons dashicons-columns"></span><?php echo esc_html_e('Kanban View','taskbuilder');?></span>
    <?php
    // Gantt / Calendar tabs: Pro add-ons (locked "Pro" tab for site admins in wp-admin when missing).
    foreach ( wppm_task_pro_views() as $wppm_op_view_key => $wppm_op_view ) {
      if ( wppm_task_view_enabled( $wppm_op_view_key ) ) {
        $wppm_op_view_js = "wppm_get_project_tasks_timeline_view(" . (int) $id . ",'" . $wppm_op_view_key . "')";
        ?>
    <span class="wppm-op-tab" id="wppm_project_tasks_<?php echo esc_attr( $wppm_op_view_key ); ?>_view" role="button" tabindex="0" onclick="<?php echo esc_attr( $wppm_op_view_js ); ?>" onkeydown="<?php echo esc_attr( "if(event.key==='Enter'||event.key===' '){event.preventDefault();" . $wppm_op_view_js . ";}" ); ?>"><span class="dashicons <?php echo esc_attr( $wppm_op_view['icon'] ); ?>"></span><?php echo esc_html( $wppm_op_view['label'] ); ?></span>
        <?php
      } elseif ( wppm_task_view_locked( $wppm_op_view_key ) ) {
        echo wppm_locked_task_view_html( $wppm_op_view_key, 'wppm-op-tab' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
      }
    }
    ?>
  </nav>
  <?php
  // "Your project is ready!": next step for a project with no tasks yet, for users who can add
  // tasks (same rule as the Add Task button in wppm_project_view_header.php).
  $wppm_op_ready_members = array_map( 'absint', explode( ',', (string) $project->users ) );
  $wppm_op_ready_member  = in_array( (int) $current_user->ID, $wppm_op_ready_members, true );
  $wppm_op_ready_can_add = ( $current_user->has_cap('manage_options')
    || $wppm_current_user_capability == 'wppm_admin'
    || ( $project->created_by == $current_user->ID && $wppm_current_user_capability == 'wppm_manager' )
    || ( $wppm_op_ready_member && ( $current_user_role == 1 || get_option('wppm_allow_coworkers_create_task') == 1 ) ) )
    && empty( $project->is_archived );
  $wppm_op_just_created = ! empty( $_POST['just_created'] ); // phpcs:ignore WordPress.Security.NonceVerification -- display flag only
  if ( $wppm_op_total === 0 && $wppm_op_ready_can_add && apply_filters( 'wppm_show_project_ready', true, $id ) ) {
    $wppm_op_ready_js = 'wppm_get_project_tasks(' . (int) $id . ",'',function(){wppm_add_new_task(''," . (int) $id . ');})';
    ?>
  <section class="wppm-op-ready<?php echo $wppm_op_just_created ? ' is-new' : ''; ?>" aria-labelledby="wppm_op_ready_title">
    <span class="wppm-op-ready-icon dashicons <?php echo $wppm_op_just_created ? 'dashicons-yes-alt' : 'dashicons-list-view'; ?>" aria-hidden="true"></span>
    <div class="wppm-op-ready-body">
      <h2 id="wppm_op_ready_title"><?php echo $wppm_op_just_created ? esc_html__( 'Your project is ready!', 'taskbuilder' ) : esc_html__( 'This project has no tasks yet', 'taskbuilder' ); ?></h2>
      <p><?php esc_html_e( 'Start organizing your work.', 'taskbuilder' ); ?></p>
    </div>
    <button type="button" class="wppm-op-ready-btn" onclick="<?php echo esc_attr( $wppm_op_ready_js ); ?>">
      <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add Your First Task', 'taskbuilder' ); ?>
    </button>
  </section>
  <?php } ?>
  <div id="wppm_load_individual_project_container" class="row">
      <div class="col-sm-8 wppm_body col-md-9 wppm-op-main">
        <div class="row">
          <div class="col-sm-12 wppm-op-details-card" id="wppm_project_details_container">
            <div class="row">
              <div class="col-sm-12">
                <?php
                // Edit levels on the overview (same as the task overview):
                //   property bar -> direct inline editing, "Quick Edit" -> key fields together,
                //   "Edit Project" -> the full Edit Project Details dialog.
                // Each uses the same permission as the endpoint that saves it.
                $wppm_op_is_owner_pm = ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager');
                $wppm_op_live        = ($project_data['is_archived'] != 1);
                $wppm_op_can_full    = (($wppmfunction->has_project_permission('change_project_details',$id)) || ($current_user->has_cap('manage_options') || $current_user->has_cap('wppm_admin') || $wppm_op_is_owner_pm)) && $wppm_op_live;
                $wppm_op_can_details = $wppm_op_live && ($current_user->has_cap('manage_options') || $wppmfunction->has_project_permission('change_project_details',$id) || $wppm_op_is_owner_pm || $wppm_current_user_capability == 'wppm_admin');
                $wppm_op_can_status  = $wppm_op_live && ($current_user->has_cap('manage_options') || $wppmfunction->has_project_permission('change_project_status',$id) || $wppm_op_is_owner_pm || $wppm_current_user_capability == 'wppm_admin');
                $wppm_op_can_users   = $wppm_op_live && ($wppmfunction->has_project_permission('assign_project_users',$id ) || $current_user->has_cap('manage_options') || $wppm_op_is_owner_pm || $wppm_current_user_capability == 'wppm_admin');
                // Avatar: up to two initials of the project name on a color picked from the project id
                // (stable per project).
                $wppm_op_name_words = preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $project->project_name ) ), -1, PREG_SPLIT_NO_EMPTY );
                $wppm_op_initials   = '';
                foreach ( array_slice( (array) $wppm_op_name_words, 0, 2 ) as $wppm_op_word ) {
                  $wppm_op_initials .= function_exists('mb_substr') ? mb_substr( $wppm_op_word, 0, 1 ) : substr( $wppm_op_word, 0, 1 );
                }
                $wppm_op_initials   = $wppm_op_initials !== '' ? ( function_exists('mb_strtoupper') ? mb_strtoupper( $wppm_op_initials ) : strtoupper( $wppm_op_initials ) ) : '#';
                $wppm_op_avatar_tones = array( 'indigo', 'violet', 'sky', 'teal', 'emerald', 'amber', 'rose', 'slate' );
                $wppm_op_avatar_tone  = $wppm_op_avatar_tones[ absint( $project->id ) % count( $wppm_op_avatar_tones ) ];
                // Visibility: changeable from here with the same rule as the toolbar's Project Visibility button.
                $wppm_op_is_public       = ( $public_proj_meta == '1' );
                $wppm_op_can_visibility  = ( $visibility_style === 'display:inline' );
                ?>
                <div class="wppm-op-head">
                <span class="wppm-op-avatar is-<?php echo esc_attr( $wppm_op_avatar_tone ); ?>" aria-hidden="true"><?php echo esc_html( $wppm_op_initials ); ?></span>
                <div class="wppm-op-head-main">
                <div class="wppm-ot-title-row">
                  <span class="wppm_project_label"><?php echo isset($project->project_name) ? esc_html($project->project_name):""; ?></span>
                  <?php if ( $wppm_op_can_details || $wppm_op_can_status || $wppm_op_can_full ) { ?>
                    <div class="wppm-ot-title-actions">
                      <?php if ( $wppm_op_can_details || $wppm_op_can_status ) { ?>
                        <button type="button" class="wppm-ot-quick-edit" onclick="wppm_project_quick_edit(<?php echo esc_attr($id) ?>,'<?php echo esc_js(__('Quick Edit','taskbuilder')); ?>')"><span class="dashicons dashicons-edit" aria-hidden="true"></span><?php esc_html_e('Quick Edit','taskbuilder'); ?></button>
                      <?php } ?>
                      <?php if ( $wppm_op_can_full ) { ?>
                        <span id="wppm_individual_edit_project_subject" role="button" tabindex="0" title="<?php esc_attr_e('Edit all project details','taskbuilder'); ?>" onclick="wppm_edit_proj_details(<?php echo esc_attr($id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" class="btn btn-sm wppm_action_btn wppm-ot-full-edit"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""><span><?php esc_html_e('Edit Project','taskbuilder'); ?></span></span>
                      <?php } ?>
                    </div>
                  <?php } ?>
                </div>
                <?php
                // Property bar data.
                $wppm_op_statuses   = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_statuses ORDER BY load_order ASC");
                $wppm_op_categories = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project_categories ORDER BY load_order ASC");
                $wppm_op_members    = array();
                foreach ( (is_array($users) ? $users : array()) as $wppm_op_uid ) {
                  $wppm_op_uid = absint($wppm_op_uid);
                  if ( $wppm_op_uid && !in_array($wppm_op_uid, $wppm_op_members, true) && get_userdata($wppm_op_uid) ) {
                    $wppm_op_members[] = $wppm_op_uid;
                  }
                }
                $wppm_op_has_due = !empty($project->end_date) && strpos((string) $project->end_date, '0000-00-00') !== 0;
                $wppm_op_due_ts  = $wppm_op_has_due ? strtotime($project->end_date) : 0;
                $wppm_op_due_txt = $wppm_op_has_due ? wp_date( (wp_date('Y', $wppm_op_due_ts) === wp_date('Y')) ? 'M j' : 'M j, Y', $wppm_op_due_ts ) : '';
                $wppm_op_is_overdue = $wppm_op_has_due && $project->status != 4 && substr($project->end_date, 0, 10) < wp_date('Y-m-d');
                ?>
                <div class="wppm-op-title-meta wppm-ot-props wppm-op-props"
                  data-project="<?php echo esc_attr($id); ?>"
                  data-nonce-status="<?php echo esc_attr( wp_create_nonce('wppm_set_change_project_status') ); ?>"
                  data-nonce-details="<?php echo esc_attr( wp_create_nonce('wppm_set_change_project_details') ); ?>"
                  data-nonce-end="<?php echo esc_attr( wp_create_nonce('wppm_set_change_proj_end_date') ); ?>">
                  <span class="wppm-op-id" title="<?php echo esc_attr__('Project ID','taskbuilder'); ?>">#<?php echo esc_html($project->id); ?></span>

                  <!-- Status -->
                  <div class="wppm-ot-prop wppm-ot-prop-status">
                    <button type="button" class="wppm-ot-prop-btn wppm-ot-pill" <?php echo $wppm_op_can_status ? 'aria-haspopup="true" aria-expanded="false" onclick="wppm_ot_prop_menu(this, event)"' : 'disabled'; ?>
                      title="<?php echo esc_attr__('Status','taskbuilder'); ?>"
                      style="background-color:<?php echo esc_attr(isset($project_status->bg_color) ? $project_status->bg_color : '#f1f5f9'); ?>;color:<?php echo esc_attr(isset($project_status->color) ? $project_status->color : '#334155'); ?>;">
                      <span class="wppm-ot-pill-dot"></span><?php echo !empty($project_status->name) ? esc_html($project_status->name) : esc_html__('No status','taskbuilder'); ?>
                      <?php if ( $wppm_op_can_status ) { ?><span class="wppm-ot-prop-caret" aria-hidden="true"></span><?php } ?>
                    </button>
                    <?php if ( $wppm_op_can_status ) { ?>
                      <div class="wppm-ot-prop-menu" role="menu">
                        <span class="wppm-ot-prop-menu-title"><?php esc_html_e('Change status','taskbuilder'); ?></span>
                        <?php foreach ( (array) $wppm_op_statuses as $wppm_op_st ) {
                          $on = isset($project_status->id) && (int) $wppm_op_st->id === (int) $project_status->id; ?>
                          <button type="button" role="menuitemradio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($wppm_op_st->id); ?>" onclick="wppm_op_set_status(this)">
                            <span class="wppm-ot-menu-dot" style="background-color:<?php echo esc_attr($wppm_op_st->bg_color); ?>"></span><?php echo esc_html($wppm_op_st->name); ?>
                          </button>
                        <?php } ?>
                      </div>
                    <?php } ?>
                  </div>

                  <!-- Category -->
                  <div class="wppm-ot-prop wppm-ot-prop-category">
                    <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft" <?php echo $wppm_op_can_details ? 'aria-haspopup="true" aria-expanded="false" onclick="wppm_ot_prop_menu(this, event)"' : 'disabled'; ?> title="<?php echo esc_attr__('Category','taskbuilder'); ?>">
                      <span class="dashicons dashicons-tag"></span><span class="wppm-ot-prop-text"><?php echo !empty($project_category->name) ? esc_html($project_category->name) : esc_html__('No category','taskbuilder'); ?></span>
                      <?php if ( $wppm_op_can_details ) { ?><span class="wppm-ot-prop-caret" aria-hidden="true"></span><?php } ?>
                    </button>
                    <?php if ( $wppm_op_can_details ) { ?>
                      <div class="wppm-ot-prop-menu" role="menu">
                        <span class="wppm-ot-prop-menu-title"><?php esc_html_e('Change category','taskbuilder'); ?></span>
                        <button type="button" role="menuitemradio" aria-checked="<?php echo empty($project_category->id) ? 'true' : 'false'; ?>" data-value="" onclick="wppm_op_set_category(this)">
                          <span class="wppm-ot-menu-dot is-none"></span><?php esc_html_e('None','taskbuilder'); ?>
                        </button>
                        <?php foreach ( (array) $wppm_op_categories as $wppm_op_cat ) {
                          $on = isset($project_category->id) && (int) $wppm_op_cat->id === (int) $project_category->id; ?>
                          <button type="button" role="menuitemradio" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" data-value="<?php echo esc_attr($wppm_op_cat->id); ?>" onclick="wppm_op_set_category(this)">
                            <span class="dashicons dashicons-tag wppm-ot-menu-icon"></span><?php echo esc_html($wppm_op_cat->name); ?>
                          </button>
                        <?php } ?>
                      </div>
                      <!-- Sent back unchanged with a category change: the details endpoint always compares the description. -->
                      <textarea class="wppm-op-props-description" hidden aria-hidden="true" tabindex="-1"><?php echo esc_textarea( isset($project->description) ? $project->description : '' ); ?></textarea>
                    <?php } ?>
                  </div>

                  <!-- Users -->
                  <div class="wppm-ot-prop wppm-ot-prop-users">
                    <?php
                    $wppm_op_member_names = array();
                    foreach ( $wppm_op_members as $wppm_op_uid ) {
                      $wppm_op_ud = get_userdata($wppm_op_uid);
                      if ( $wppm_op_ud ) { $wppm_op_member_names[] = $wppm_op_ud->display_name; }
                    }
                    ?>
                    <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft" <?php echo $wppm_op_can_users ? 'onclick="wppm_get_users(' . esc_attr($id) . ')"' : 'disabled'; ?> title="<?php echo !empty($wppm_op_member_names) ? esc_attr( implode( ', ', $wppm_op_member_names ) ) : esc_attr__('Team members','taskbuilder'); ?>">
                      <?php if ( !empty($wppm_op_members) ) { ?>
                        <span class="wppm-ot-prop-avatars">
                          <?php foreach ( array_slice($wppm_op_members, 0, 3) as $wppm_op_uid ) {
                            $wppm_op_ud = get_userdata($wppm_op_uid);
                            echo get_avatar($wppm_op_uid, 40, 'mysteryman', $wppm_op_ud ? $wppm_op_ud->display_name : '');
                          } ?>
                          <?php if ( count($wppm_op_members) > 3 ) { ?><span class="wppm-op-avatar-more">+<?php echo esc_html( count($wppm_op_members) - 3 ); ?></span><?php } ?>
                        </span>
                        <span class="wppm-ot-prop-text"><?php
                          /* translators: %d: number of project team members */
                          echo esc_html( sprintf( _n('%d member', '%d members', count($wppm_op_members), 'taskbuilder'), count($wppm_op_members) ) );
                        ?></span>
                      <?php } else { ?>
                        <span class="dashicons dashicons-groups"></span><span class="wppm-ot-prop-text"><?php esc_html_e('No members','taskbuilder'); ?></span>
                      <?php } ?>
                    </button>
                  </div>

                  <!-- Due date -->
                  <div class="wppm-ot-prop wppm-ot-prop-due">
                    <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft<?php echo $wppm_op_is_overdue ? ' is-overdue' : ''; ?>" <?php echo $wppm_op_can_details ? '' : 'disabled'; ?>
                      data-value="<?php echo $wppm_op_has_due ? esc_attr(substr($project->end_date, 0, 16)) : ''; ?>"
                      title="<?php echo $wppm_op_is_overdue ? esc_attr__('Overdue','taskbuilder') : esc_attr__('Due date','taskbuilder'); ?>">
                      <span class="dashicons <?php echo $wppm_op_is_overdue ? 'dashicons-clock' : 'dashicons-calendar-alt'; ?>"></span><span class="wppm-ot-prop-text"><?php
                        if ( ! $wppm_op_has_due ) {
                          esc_html_e('No due date','taskbuilder');
                        } elseif ( $wppm_op_is_overdue ) {
                          /* translators: %s: project due date */
                          echo esc_html( sprintf( __('Overdue · %s','taskbuilder'), $wppm_op_due_txt ) );
                        } else {
                          /* translators: %s: project due date */
                          echo esc_html( sprintf( __('Due %s','taskbuilder'), $wppm_op_due_txt ) );
                        }
                      ?></span>
                    </button>
                    <?php if ( $wppm_op_can_details ) { ?>
                      <!-- Date picker input (flatpickr would turn a <button> into a form submit). -->
                      <input type="text" class="wppm-ot-due-input" tabindex="-1" aria-hidden="true" autocomplete="off">
                    <?php } ?>
                  </div>

                  <!-- Visibility (opens the same dialog as the toolbar's Project Visibility button when allowed) -->
                  <div class="wppm-ot-prop wppm-op-prop-visibility">
                    <button type="button" class="wppm-ot-prop-btn wppm-ot-prop-soft<?php echo $wppm_op_is_public ? ' is-public' : ''; ?>" <?php echo $wppm_op_can_visibility ? 'onclick="wppm_get_project_visibility(' . esc_attr($id) . ')"' : 'disabled'; ?>
                      title="<?php echo $wppm_op_is_public ? esc_attr__('Public: visible to everyone who can see public projects','taskbuilder') : esc_attr__('Private: visible to project members only','taskbuilder'); ?>">
                      <span class="dashicons <?php echo $wppm_op_is_public ? 'dashicons-admin-site-alt3' : 'dashicons-lock'; ?>"></span><span class="wppm-ot-prop-text"><?php echo $wppm_op_is_public ? esc_html__('Public','taskbuilder') : esc_html__('Private','taskbuilder'); ?></span>
                    </button>
                  </div>

                  <?php if($project_data['is_archived']==1){ ?>
                    <span class="wppm-op-chip"><span class="dashicons dashicons-archive"></span><?php echo esc_html__('Archived','taskbuilder'); ?></span>
                  <?php } ?>
                </div>
                </div><?php /* .wppm-op-head-main */ ?>
                </div><?php /* .wppm-op-head */ ?>
                <div class="wppm-op-stats">
                  <?php
                  // Each count opens the Tasks tab with the matching filter of its Filter dropdown:
                  // all, open (not completed), 4 (Completed), overdue.
                  $wppm_op_stat_links = array(
                    array( 'filter' => 'all',     'value' => $wppm_op_total,   'label' => __('Tasks','taskbuilder'),     'title' => __('View all tasks','taskbuilder'),
                           /* translators: %d: number of tasks */
                           'aria'   => sprintf( _n( 'View %d task', 'View %d tasks', $wppm_op_total, 'taskbuilder' ), $wppm_op_total ), 'class' => '' ),
                    array( 'filter' => 'open',    'value' => $wppm_op_open,    'label' => __('Open','taskbuilder'),      'title' => __('View open tasks','taskbuilder'),
                           /* translators: %d: number of open tasks */
                           'aria'   => sprintf( _n( 'View %d open task', 'View %d open tasks', $wppm_op_open, 'taskbuilder' ), $wppm_op_open ), 'class' => '' ),
                    array( 'filter' => '4',       'value' => $wppm_op_done,    'label' => __('Completed','taskbuilder'), 'title' => __('View completed tasks','taskbuilder'),
                           /* translators: %d: number of completed tasks */
                           'aria'   => sprintf( _n( 'View %d completed task', 'View %d completed tasks', $wppm_op_done, 'taskbuilder' ), $wppm_op_done ), 'class' => '' ),
                    array( 'filter' => 'overdue', 'value' => $wppm_op_overdue, 'label' => __('Overdue','taskbuilder'),   'title' => __('View overdue tasks','taskbuilder'),
                           /* translators: %d: number of overdue tasks */
                           'aria'   => sprintf( _n( 'View %d overdue task', 'View %d overdue tasks', $wppm_op_overdue, 'taskbuilder' ), $wppm_op_overdue ), 'class' => $wppm_op_overdue > 0 ? ' is-danger' : '' ),
                  );
                  foreach ( $wppm_op_stat_links as $wppm_op_stat_link ) : ?>
                  <button type="button" class="wppm-op-stat wppm-op-stat-link<?php echo esc_attr( $wppm_op_stat_link['class'] ); ?>" onclick="wppm_get_project_tasks(<?php echo esc_attr($id); ?>, '<?php echo esc_js( $wppm_op_stat_link['filter'] ); ?>');"
                    title="<?php echo esc_attr( $wppm_op_stat_link['title'] ); ?>" aria-label="<?php echo esc_attr( $wppm_op_stat_link['aria'] ); ?>">
                    <span class="wppm-op-stat-value"><?php echo esc_html( $wppm_op_stat_link['value'] ); ?></span>
                    <span class="wppm-op-stat-label"><?php echo esc_html( $wppm_op_stat_link['label'] ); ?><span class="wppm-op-stat-arrow" aria-hidden="true"></span></span>
                  </button>
                  <?php endforeach; ?>
                  <div class="wppm-op-stat wppm-op-stat-progress">
                    <span class="wppm-op-stat-value"><?php echo esc_html($wppm_op_percent); ?>%</span>
                    <span class="wppm-op-progress<?php echo $wppm_op_percent >= 100 ? ' complete' : ''; ?>"><span style="width:<?php echo esc_attr($wppm_op_percent); ?>%"></span></span>
                    <span class="wppm-op-stat-label"><?php echo esc_html__('Progress','taskbuilder'); ?></span>
                  </div>
                </div>
              </div>
            </div>
            <?php
            // Details: compact label/value tiles (Created, Start / End or Duration, Category), then
            // Description and the custom fields (add-on, via the hook below) as their own sections.
            // Empty values are left out; an empty Start / End date stays visible as "Not set" when the
            // user can edit it, so it can still be clicked to pick a date (same ids / pickers as before).
            $wppm_op_dates_editable = (($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('change_project_details',$id) || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || $wppm_current_user_capability == 'wppm_admin');
            $wppm_op_no_date        = function( $raw ) { return empty($raw) || strpos( (string) $raw, '0000-00-00' ) === 0; };
            $wppm_op_has_start      = ! $wppm_op_no_date( isset($project->start_date) ? $project->start_date : '' );
            $wppm_op_has_end        = ! $wppm_op_no_date( isset($project->end_date) ? $project->end_date : '' );
            ?>
            <div class="wppm-op-section wppm-op-facts-section">
              <dl class="wppm-op-facts">
              <div class="wppm-op-fact">
                <dt class="wppm_project_details_label"><?php echo esc_html__('Created','taskbuilder');?></dt>
                <dd><?php
                $pcDate = isset($project->date_created) ? new DateTime($project->date_created): "";
                if($wppm_project_time !=0){
                  if($wppm_date_setting=='Y-m-d H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('Y-m-d H:i:s'):"";
                  } elseif($wppm_date_setting=='d-m-Y H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('d-m-Y H:i:s'):"";
                  } elseif($wppm_date_setting=='m-d-Y H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('m-d-Y H:i:s'):"";
                  } else {
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('Y-m-d H:i:s'):"";
                  }
                } elseif($wppm_project_time == 0){
                  if($wppm_date_setting=='Y-m-d H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('Y-m-d'):"";
                  } elseif($wppm_date_setting=='d-m-Y H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('d-m-Y'):"";
                  } elseif($wppm_date_setting=='m-d-Y H:i:s'){
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('m-d-Y'):"";
                  } else {
                    $proj_create_date = !empty($pcDate) ? $pcDate->format('Y-m-d'):"";
                  }
                } ?>
                <span class="wppm_project_details"><?php echo isset($proj_create_date) ? esc_html($proj_create_date):"" ?></span>
                </dd>
              </div>
            <?php if($wppm_default_project_date==1 && $wppm_deafault_time_duration_project==0) { ?>
              <?php if ( $wppm_op_has_start || $wppm_op_dates_editable ) { ?>
              <div class="wppm-op-fact">
                <dt class="wppm_project_details_label"><?php echo esc_html__('Start date','taskbuilder');?></dt>
                <dd>
                  <span class="wppm_project_details<?php echo $wppm_op_dates_editable ? ' is-editable' : ''; ?><?php echo $wppm_op_has_start ? '' : ' is-empty'; ?>" id="wppm_edit_pstart_date"<?php echo $wppm_op_dates_editable ? ' role="button" tabindex="0" title="' . esc_attr__('Change start date','taskbuilder') . '"' : ''; ?>><?php echo $wppm_op_has_start ? esc_html( isset($proj_start_date) ? $proj_start_date : '' ) : esc_html__('Not set','taskbuilder'); ?></span>
                </dd>
              </div>
              <?php } ?>
              <?php if ( $wppm_op_has_end || $wppm_op_dates_editable ) {
                $pstatus = isset($project->status) ? $project->status :"";
                $style = $wppm_op_is_overdue ? "color:#FF0000" : "color:#2C3E50"; /* same rule as the header due-date chip (compares real dates, not the formatted text) */ ?>
              <div class="wppm-op-fact<?php echo $wppm_op_is_overdue ? ' is-overdue' : ''; ?>">
                <dt class="wppm_project_details_label"><?php echo esc_html__('End date','taskbuilder');?></dt>
                <dd>
                  <span class="wppm_project_details<?php echo $wppm_op_dates_editable ? ' is-editable' : ''; ?><?php echo $wppm_op_has_end ? '' : ' is-empty'; ?>" id="wppm_edit_pend_date" style="<?php echo esc_attr($style); ?>"<?php echo $wppm_op_dates_editable ? ' role="button" tabindex="0" title="' . esc_attr__('Change end date','taskbuilder') . '"' : ''; ?>><?php echo $wppm_op_has_end ? esc_html( isset($proj_end_date) ? $proj_end_date : '' ) : esc_html__('Not set','taskbuilder'); ?></span>
                </dd>
              </div>
              <?php } ?>
            <?php } if($wppm_deafault_time_duration_project==1){
                      $wppm_proj_duration = $wppmfunction->wppm_get_duration($project->start_date,$project->end_date);
                      $pstatus = isset($project->status) ? $project->status :"";
                      $style = $wppm_op_is_overdue ? "color:#FF0000" : "color:#2C3E50"; /* same rule as the header due-date chip */
                      if ( isset($wppm_proj_duration) && trim( (string) $wppm_proj_duration ) !== '' ) { ?>
              <div class="wppm-op-fact<?php echo $wppm_op_is_overdue ? ' is-overdue' : ''; ?>">
                <dt class="wppm_project_details_label"><?php echo esc_html__('Duration','taskbuilder');?></dt>
                <dd><span class="wppm_project_details" id="wppm_edit_proj_duration" style="<?php echo esc_attr($style); ?>"><?php echo esc_html($wppm_proj_duration); ?></span></dd>
              </div>
              <?php }
            }?>
            <?php if ( !empty($project_category->name) ) { ?>
              <div class="wppm-op-fact">
                <dt class="wppm_project_details_label"><?php echo esc_html__('Category','taskbuilder');?></dt>
                <dd><span class="wppm_project_details wppm-op-fact-tag"><span class="dashicons dashicons-tag" aria-hidden="true"></span><?php echo esc_html($project_category->name); ?></span></dd>
              </div>
            <?php } ?>
              </dl>
              <?php if($wppm_default_project_date==1 && $wppm_deafault_time_duration_project==0) { ?>
                <input type="hidden" name="wppm_edit_pstart_date_ajax_nonce" id="wppm_edit_pstart_date_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_proj_start_date' ) ); ?>">
                <input type="hidden" name="wppm_edit_pend_date_ajax_nonce" id="wppm_edit_pend_date_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_proj_end_date' ) ); ?>">
              <?php } ?>
            </div>
            <?php
            $allowedtags = array( 'br' => array(), 'abbr' => array('title' => array(),), 'p' => array(), 'strong' => array(), 'a' => array('href' => array(), 'title' => array(),'target'=> array(), 'rel'=>array()),'em' =>array(),'span' =>array(), 'blockquote'=>array('cite'  => array(),),'div' => array('class' => array(),'title' => array(),'style' => array(),),'ul'=>array(),'li'=>array(),'ol'=>array(),'img' => array( 'alt'=> array(),'class' => array(),'height' => array(),'src'=> array(),'width'=> array(),));
            // Description section only when there is text (or an image) to show.
            $wppm_op_desc_html = !empty($project_description) ? wp_kses(wpautop($project_description),$allowedtags) : '';
            if ( trim( wp_strip_all_tags( $wppm_op_desc_html ) ) !== '' || strpos( $wppm_op_desc_html, '<img' ) !== false ) { ?>
            <div class="wppm-op-section wppm-op-desc-section">
              <h3 class="wppm-op-section-title"><?php echo esc_html__('Description','taskbuilder');?></h3>
              <div class="wppm_project_description"><?php echo $wppm_op_desc_html; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_kses() above ?></div>
            </div>
            <?php } ?>
            <?php do_action('wppm_after_project_details_in_open_project',$project->id);?>
          </div>
        </div>
        <?php
        // ---------- Recent tasks: up to 5 of this project's top-level, non-archived tasks ----------
        // Most relevant first: open tasks by due date (overdue first, no due date last), then the most
        // recently completed. Same visibility as the project's Tasks tab: admins, public projects,
        // project managers and the project creator see every task; other members see the tasks they
        // are assigned to or created.
        $wppm_rt_limit = (int) apply_filters( 'wppm_project_overview_recent_tasks_limit', 5, $id );
        $wppm_rt_cu    = absint( $current_user->ID );
        $wppm_rt_role  = $wpdb->get_var( $wpdb->prepare( "SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $id, $wppm_rt_cu ) );
        $wppm_rt_in_project = in_array( (string) $wppm_rt_cu, array_map( 'strval', (array) $users ), true );
        $wppm_rt_sees_all = $current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'
          || $public_proj_meta == '1'
          || ( $wppm_rt_in_project && (int) $wppm_rt_role === 1 )
          || ( $wppm_rt_in_project && (int) $project->created_by === $wppm_rt_cu );
        $wppm_rt_where = $wpdb->prepare( "Task.project = %d AND (Task.parent_task_id = 0 OR Task.parent_task_id IS NULL) AND Task.is_archived = 0", $id );
        if ( ! $wppm_rt_sees_all ) {
          $wppm_rt_where .= $wpdb->prepare( " AND (FIND_IN_SET(%d, Task.users) > 0 OR Task.created_by = %d)", $wppm_rt_cu, $wppm_rt_cu );
        }
        $wppm_rt_where = apply_filters( 'wppm_project_overview_recent_tasks_where', $wppm_rt_where, $id );
        $wppm_rt_tasks = $wpdb->get_results(
          "SELECT Task.id, Task.task_name, Task.users, Task.status, Task.end_date,
                  st.name AS status_name, st.color AS status_color, st.bg_color AS status_bg
           FROM {$wpdb->prefix}wppm_task Task
           LEFT JOIN {$wpdb->prefix}wppm_task_statuses st ON st.id = Task.status
           WHERE {$wppm_rt_where}
           ORDER BY (Task.status = 4) ASC,
                    CASE WHEN Task.status = 4 THEN 0 WHEN Task.end_date IS NULL OR Task.end_date <= '1000-01-01' THEN 1 ELSE 0 END ASC,
                    CASE WHEN Task.status = 4 THEN NULL ELSE Task.end_date END ASC,
                    Task.id DESC
           LIMIT " . max( 1, $wppm_rt_limit )
        );
        $wppm_rt_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task Task WHERE {$wppm_rt_where}" );
        $wppm_rt_today = wp_date('Y-m-d');
        ?>
        <div class="wppm-op-recent-card" id="wppm_op_recent_tasks">
          <div class="wppm-op-recent-head">
            <h3 class="wppm-op-recent-title"><?php esc_html_e('Recent Tasks','taskbuilder'); ?>
              <?php if ( $wppm_rt_total > 0 ) { ?><span class="wppm-op-recent-count"><?php
                /* translators: 1: tasks shown, 2: all tasks */
                echo esc_html( sprintf( __('%1$d of %2$d','taskbuilder'), count($wppm_rt_tasks), $wppm_rt_total ) );
              ?></span><?php } ?>
            </h3>
            <?php if ( $wppm_rt_total > 0 ) { ?>
              <button type="button" class="wppm-op-recent-all" onclick="wppm_get_project_tasks(<?php echo esc_attr($id); ?>, 'all');"><?php esc_html_e('View All Tasks','taskbuilder'); ?><span class="wppm-op-stat-arrow" aria-hidden="true"></span></button>
            <?php } ?>
          </div>
          <?php if ( empty($wppm_rt_tasks) ) { ?>
            <p class="wppm-op-recent-empty"><?php esc_html_e('No tasks in this project yet.','taskbuilder'); ?></p>
          <?php } else { ?>
          <div class="wppm-op-recent-scroll">
          <table class="wppm-op-recent-table">
            <thead>
              <tr>
                <th scope="col"><?php esc_html_e('Task','taskbuilder'); ?></th>
                <th scope="col"><?php esc_html_e('Assignee','taskbuilder'); ?></th>
                <th scope="col"><?php esc_html_e('Status','taskbuilder'); ?></th>
                <th scope="col"><?php esc_html_e('Due date','taskbuilder'); ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ( $wppm_rt_tasks as $wppm_rt ) {
                $wppm_rt_users = array_values( array_filter( array_map( 'absint', explode( ',', (string) $wppm_rt->users ) ) ) );
                $wppm_rt_first = !empty($wppm_rt_users) ? get_userdata( $wppm_rt_users[0] ) : false;
                $wppm_rt_has_due = !empty($wppm_rt->end_date) && strpos( (string) $wppm_rt->end_date, '0000-00-00' ) !== 0;
                $wppm_rt_due_ts  = $wppm_rt_has_due ? strtotime( $wppm_rt->end_date ) : 0;
                $wppm_rt_overdue = $wppm_rt_has_due && (int) $wppm_rt->status !== 4 && substr( $wppm_rt->end_date, 0, 10 ) < $wppm_rt_today;
                ?>
                <tr class="wppm-op-rt-row<?php echo $wppm_rt_overdue ? ' is-overdue' : ''; ?><?php echo (int) $wppm_rt->status === 4 ? ' is-done' : ''; ?>" style="--rt-accent:<?php echo esc_attr( $wppm_rt->status_bg ? $wppm_rt->status_bg : '#cbd5e1' ); ?>;">
                  <td class="wppm-op-rt-task">
                    <button type="button" class="wppm-op-rt-link" onclick="wppm_op_open_recent_task(<?php echo esc_attr($wppm_rt->id); ?>, <?php echo esc_attr($id); ?>);"><?php echo esc_html( $wppm_rt->task_name ); ?></button>
                  </td>
                  <td class="wppm-op-rt-assignee">
                    <?php if ( $wppm_rt_first ) { ?>
                      <span class="wppm-op-rt-person" title="<?php echo esc_attr( implode( ', ', array_filter( array_map( function( $u ){ $d = get_userdata( $u ); return $d ? $d->display_name : ''; }, $wppm_rt_users ) ) ) ); ?>">
                        <?php echo get_avatar( $wppm_rt_first->ID, 48, 'mysteryman', $wppm_rt_first->display_name ); ?>
                        <span class="wppm-op-rt-name"><?php echo esc_html( $wppm_rt_first->display_name ); ?></span>
                        <?php if ( count($wppm_rt_users) > 1 ) { ?><span class="wppm-op-rt-more">+<?php echo esc_html( count($wppm_rt_users) - 1 ); ?></span><?php } ?>
                      </span>
                    <?php } else { ?>
                      <span class="wppm-op-rt-none"><?php esc_html_e('Unassigned','taskbuilder'); ?></span>
                    <?php } ?>
                  </td>
                  <td class="wppm-op-rt-status">
                    <span class="wppm-op-rt-badge" style="background-color:<?php echo esc_attr( $wppm_rt->status_bg ? $wppm_rt->status_bg : '#f1f5f9' ); ?>;color:<?php echo esc_attr( $wppm_rt->status_color ? $wppm_rt->status_color : '#334155' ); ?>;"><?php echo esc_html( $wppm_rt->status_name ? $wppm_rt->status_name : __('No status','taskbuilder') ); ?></span>
                  </td>
                  <td class="wppm-op-rt-due<?php echo $wppm_rt_overdue ? ' is-overdue' : ''; ?>">
                    <?php if ( $wppm_rt_has_due ) { ?>
                      <time datetime="<?php echo esc_attr( substr( $wppm_rt->end_date, 0, 10 ) ); ?>" title="<?php echo $wppm_rt_overdue ? esc_attr__('Overdue','taskbuilder') : ''; ?>"><?php echo esc_html( wp_date( ( wp_date('Y', $wppm_rt_due_ts) === wp_date('Y') ) ? 'M j' : 'M j, Y', $wppm_rt_due_ts ) ); ?></time>
                    <?php } else { ?>
                      <span class="wppm-op-rt-none">&mdash;</span>
                    <?php } ?>
                  </td>
                </tr>
              <?php } ?>
            </tbody>
          </table>
          </div>
          <?php } ?>
        </div>
        <div id="wppm_proj_discussion_container" class="wppm-op-comment-card" style="<?php echo ($wppm_proj_hide_comment_section==0 || $current_user_role==3|| $project_data['is_archived']==1) ? 'display:none;' : 'display:block;' ?>">
            <div class="row">
              <div class="col-sm-12" style="margin-top:5px;">
                <span class="wppm_proj_discussion"><?php echo esc_html_e('Comment','taskbuilder')?></span><br>
              </div>
            </div>
            <div class="row">
              <div class="col-sm-12">
                <textarea id="wppm_proj_comment" placeholder="<?php echo esc_attr__('Write a comment...','taskbuilder');?>" onclick="wppm_add_proj_comment()" name="wppm_proj_comment"></textarea>
              </div>
            </div>
            <div class="row" id="wppm_proj_comment_btn">
              <div class="col-sm-6">
                <span id="wppm_proj_attach_file" onclick="wppm_upload_proj_comment_file()"><?php echo esc_html_e('Attach Files','taskbuilder')?></span>
              </div>
              <div class="col-sm-6">
                <button type="button" id="wppm_individual_cancel_proj_comment_btn" onclick="wppm_cancel_proj_comment();" class="wppm-btn-cancel">
                  <?php echo esc_html_e('Cancel','taskbuilder')?> 
                </button>
                <button type="button" id="wppm_individual_submit_proj_comment_btn" style="background-color:<?php echo esc_attr($appearance_settings['comment-send-btn-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['comment-send-btn-color'])?>!important;" onclick="wppm_submit_proj_comment(<?php echo esc_attr($id); ?>);" class="wppm-btn">
                  <?php echo esc_html_e('SEND','taskbuilder')?> 
                </button>
              </div>
              <input type="hidden" name="_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_submit_proj_comment' ) ); ?>">
            </div>
            <div class="row">
              <div class="wppm_proj_attachment_container col-sm-12" style="display:none;">
              </div>
            </div>
        </div>
        <div class="wppm_thread_container wppm-op-thread-list" style="<?php echo ($wppm_proj_hide_comment_section==0 || $current_user_role==3 || $project_data['is_archived']==1) ? 'display:none;' : 'display:block;' ?>">
        <?php 
          if(!empty($project_comment)){
            foreach($project_comment as $comment){
              $proj_comment_meta = $wpdb->get_row( "SELECT * FROM {$wpdb->prefix}wppm_project_comment_meta where proj_id='".esc_sql($id)."' AND comment_id='".esc_sql($comment->id)."'");
              $user = get_userdata( $comment->created_by );
              $comment_body = !empty($comment->body) ? wp_kses_post(wpautop($comment->body)) : '';
              $date = wp_date("Y-m-d H:i:s" ,strtotime($comment->create_time));
              $thread_date = wp_date("d F Y, h:i:s A" ,strtotime($date));
              $attachment_ids = isset($comment->attachment_ids)? $comment->attachment_ids : '';
              if($attachment_ids!=""){
                $attachments = explode(",",$attachment_ids);
              } else {
                $attachments = array();
              }
              ?>
              <?php $wppm_op_is_log = isset($proj_comment_meta->comment_type) && in_array($proj_comment_meta->comment_type, array('change_proj_status','change_proj_creator','change_assign_user','change_proj_cat','delete_proj_comment'), true);
              // Per-type class picks the timeline node's icon / color (CSS only).
              $wppm_op_log_type = $wppm_op_is_log ? ' wppm-log-' . sanitize_html_class( $proj_comment_meta->comment_type ) : ''; ?>
              <div class="wppm_proj_thread<?php echo $wppm_op_is_log ? ' is-log' : ''; ?><?php echo esc_attr( $wppm_op_log_type ); ?>">
                <div class="wppm_thread_avatar">
                  <?php echo (get_avatar($comment->created_by, 40));?>
                </div>
                <div class="wppm_thread_body">
                  <div class="wppm_thread_user_name">
                    <strong style="color:<?php echo esc_attr($appearance_settings['comment-primary-color']);?>"><?php echo esc_html($user->display_name) ?></strong> 
                    <span><?php if(!empty($comment->body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_status')){
                      $comment_log_body = unserialize($comment->body);
                      $prev_status = $comment_log_body['prev_status'];
                      $new_status = $comment_log_body['new_status'];
                      if(isset($prev_status)){
                        $prev_status = absint($prev_status);
                        $project_prev_status = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_statuses where id = %d",$prev_status));
                      }
                      if(isset($new_status)){
                        $new_status = absint($new_status);
                        $project_new_status = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_statuses where id= %d",$new_status));
                      }
                      echo esc_html( sprintf(__( 'Changed status from %1$s to %2$s', 'taskbuilder' ),$project_prev_status->name,$project_new_status->name));
                    }
                    if(!empty($comment->body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_creator')){
                      $comment_log_body = unserialize($comment->body);
                      $prev_user = $comment_log_body['prev_user'];
                      $new_user = $comment_log_body['new_user'];
                      $prev_user_data = get_userdata($prev_user);
                      $new_user_data = get_userdata($new_user);
                      echo sprintf( esc_html__( 'Changed creator from %1$s to %2$s', 'taskbuilder' ), esc_html( $prev_user_data->display_name ), esc_html( $new_user_data->display_name ));
                      }
                      if(!empty($comment->body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_assign_user')){
                            esc_html_e("Changed the Assignee","taskbuilder");
                      }
                      if(!empty($comment->body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_cat')){
                        $comment_log_body = unserialize($comment->body);
                        $prev_cat = $comment_log_body['prev_cat'];
                        $new_cat = $comment_log_body['new_cat'];
                        if(!empty($prev_cat)){
                          $prev_cat = absint($prev_cat);
                          $project_prev_cat = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_categories where id= %d",$prev_cat));
                        }
                        if(!empty($new_cat)){
                          $new_cat = absint($new_cat);
                          $project_new_cat = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_categories where id=%d",$new_cat));
                        }
                        $proj_prev_cat_name = !empty($project_prev_cat) ? $project_prev_cat->name: "None";
                        $proj_new_cat_name = !empty($project_new_cat) ? $project_new_cat->name: "None";
                        echo sprintf( esc_html__( 'Changed category from %1$s to %2$s', 'taskbuilder' ), esc_html( $proj_prev_cat_name ), esc_html( $proj_new_cat_name ));
                      }
                    ?></span>
                    <small class="wppm_comment_date" style="color:<?php echo esc_attr($appearance_settings['comment-date-color']);?>"><i><?php echo esc_html($thread_date) ?></i></small>
                    <div class="wppm_thread_action">
                      <?php if(( (($current_user->has_cap('manage_options')) || ($wppmfunction->has_proj_comment_permission('edit_proj_comment',$id,$comment->id))) && ((empty($proj_comment_meta->comment_type))|| (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='comment')))){ ?>
                        <span title="Edit this thread" onclick="wppm_edit_proj_thread(<?php echo esc_attr($comment->id)?>,<?php echo esc_attr($id) ?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit1.svg'); ?>" alt="edit"></span>
                        <span title="Delete this thread" onclick="wppm_delete_proj_thread(<?php echo esc_attr($comment->id) ?>,<?php echo esc_attr($id) ?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt="delete"></span>
                      <?php } ?>
                    </div>
                  </div>
                  <div class="wppm_thread_messege" style="color:<?php echo esc_attr($appearance_settings['comment-secondary-color']);?>">
                    <?php 
                    $allowedtags = array( 'br' => array(), 'abbr' => array('title' => array(),), 'p' => array(), 'strong' => array(), 'a' => array('href' => array(), 'title' => array(), 'target'=> array(), 'rel'=>array()),'em' =>array(),'span' =>array(), 'blockquote'=>array('cite'  => array(),),'div' => array('class' => array(),'title' => array(),'style' => array(),),'ul'=>array(),'li'=>array(),'ol'=>array(),'img' => array( 'alt'=> array(),'class' => array(),'height' => array(),'src'=> array(),'width'=> array(),));
                    if(!empty($comment_body) && ((empty($proj_comment_meta->comment_type)) || (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='comment') || $proj_comment_meta->comment_type=='delete_proj_comment')){
                      echo wp_kses(wpautop($comment_body),$allowedtags) ;
                    } elseif(!empty($comment_body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_status')){ ?>
                      <span class="wppm_admin_label" style="margin-right: 10px; background-color:<?php echo isset($project_prev_status->bg_color) ? esc_attr($project_prev_status->bg_color):""; ?>;color:<?php echo isset($project_prev_status->color) ? esc_attr($project_prev_status->color): "" ?>;"><?php echo isset($project_prev_status->name) ? esc_attr($project_prev_status->name) : "" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span class="wppm_admin_label" style="margin-left:10px; background-color:<?php echo isset($project_new_status->bg_color) ? esc_attr($project_new_status->bg_color):""; ?>;color:<?php echo isset($project_new_status->color) ? esc_attr($project_new_status->color): "" ?>;"><?php echo isset($project_new_status->name) ? esc_attr($project_new_status->name) : "" ?></span><?php
                    } elseif(!empty($comment_body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_creator')) { ?>
                      <span style="margin-right: 10px;"><?php echo isset($prev_user_data->display_name) ? esc_attr($prev_user_data->display_name) : "" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span style="margin-left:10px;"><?php echo isset($new_user_data->display_name) ? esc_attr($new_user_data->display_name) : "" ?></span><?php
                    } elseif(!empty($comment_body) && (isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_assign_user')) { 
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
                      <span style="margin-right: 10px;"><?php echo !empty($assign_user_name) ? esc_attr( $assign_user_name_str) : " None" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span style="margin-left:10px;"><?php echo !empty($new_assign_user_name_str) ? esc_attr($new_assign_user_name_str) : "None" ?></span><?php
                    }elseif(isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='change_proj_cat'){ ?>
                      <span style="margin-right: 10px;"><?php echo !empty($project_prev_cat->name) ? esc_attr($project_prev_cat->name) : " None" ?></span> <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/arrow-right.svg'); ?>" alt="arrow_right"> <span style="margin-left:10px;"><?php echo !empty($project_new_cat->name) ? esc_attr($project_new_cat->name) : "None" ?></span><?php
                    } ?>

                  </div>
                  <?php 
                  if(!empty($attachments) && !(isset($proj_comment_meta->comment_type) && $proj_comment_meta->comment_type=='delete_proj_comment')):?> <br>
                    <strong class="wppm_attachment_title"><?php echo esc_html_e('Attachments','taskbuilder');?>:</strong><br>
                    <table class="wppm_attachment_tbl">
                      <tbody>
                      <?php
                      if(!empty($attachments)){
                        foreach( $attachments as $attachment ):
                          $download_url = site_url('/').'?wppm_attachment='.$attachment.'&pid='.$id.'&pac='.$auth_id;
                          $attachment = absint($attachment);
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
                                <?php if((($comment->created_by == $current_user->ID) || ($current_user->has_cap('manage_options')) || ($wppmfunction->has_proj_comment_permission('edit_proj_comment',$id,$comment->id)))){ ?>
                                  <span class="wppm_thread_action_btn" onclick="wppm_proj_thread_attachment_remove(this,<?php echo isset($attach->id)? esc_attr($attach->id):''; ?>,<?php echo isset($comment->id)? esc_attr($comment->id):''; ?>,<?php echo isset($comment->proj_id) ? esc_attr($comment->proj_id):'';?>)"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/cancel.svg'); ?>" alt="cancel"></span>
                                <?php } ?>
                              </td>
                            </tr>
                          <?php }
                        endforeach;
                      } ?>
                      </tbody>
                    </table>
                    <input type="hidden" name="wppm_proj_thread_attachment_remove_ajax_nonce" id="wppm_proj_thread_attachment_remove" value="<?php echo esc_attr( wp_create_nonce( 'wppm_remove_proj_thread_attachment' ) ); ?>">
                  <?php do_action('wppm_after_project_comment_attachment',$id,$comment->id);?>
                  <?php endif;?>
                </div>
              </div>
          <?php } 
          } ?>
        </div>
      </div>
      <div class="wppm_individual_project_widget col-sm-4 wppm_sidebar col-md-3 wppm-op-sidebar">
        <?php
        // Sidebar (compact): Status with a deadline hint, Project Creator, Project Team.
        // Same ids, edit handlers and Appearance > Widget colors as before.
        $wppm_op_sb_deadline = '';
        $wppm_op_sb_deadline_class = '';
        if ( $wppm_op_has_due && $project->status != 4 ) {
          $wppm_op_sb_days = (int) round( ( strtotime( substr( $project->end_date, 0, 10 ) ) - strtotime( wp_date('Y-m-d') ) ) / DAY_IN_SECONDS );
          if ( $wppm_op_sb_days < 0 ) {
            /* translators: %d: number of days the project is past its due date */
            $wppm_op_sb_deadline = sprintf( _n( 'Overdue by %d day', 'Overdue by %d days', abs($wppm_op_sb_days), 'taskbuilder' ), abs($wppm_op_sb_days) );
            $wppm_op_sb_deadline_class = ' is-overdue';
          } elseif ( $wppm_op_sb_days === 0 ) {
            $wppm_op_sb_deadline = __( 'Due today', 'taskbuilder' );
            $wppm_op_sb_deadline_class = ' is-soon';
          } else {
            /* translators: %d: number of days until the project's due date */
            $wppm_op_sb_deadline = sprintf( _n( 'Due in %d day', 'Due in %d days', $wppm_op_sb_days, 'taskbuilder' ), $wppm_op_sb_days );
            $wppm_op_sb_deadline_class = $wppm_op_sb_days <= 3 ? ' is-soon' : '';
          }
        } elseif ( $project->status == 4 ) {
          $wppm_op_sb_deadline = __( 'Completed', 'taskbuilder' );
          $wppm_op_sb_deadline_class = ' is-done';
        }
        ?>
        <div class="row wppm_widget wppm-op-widget-compact" id="wppm_project_status_widget">
            <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>">
              <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>"><?php echo esc_html_e('Status','taskbuilder')?></h4>
              <span class="wppm_admin_label" style="background-color:<?php echo isset($project_status->bg_color) ? esc_attr($project_status->bg_color):""; ?>;color:<?php echo isset($project_status->color) ? esc_attr($project_status->color): "" ?>;"><?php echo isset($project_status->name) ? esc_html($project_status->name) : esc_html__('No status','taskbuilder'); ?></span>
                <?php $style = (($wppmfunction->has_project_permission('change_project_status',$id) || $current_user->has_cap('manage_options') || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') ||  $wppm_current_user_capability == 'wppm_admin') && $project_data['is_archived']!=1)? "display:flex":"display:none"; ?>
                <span class="wppm_edit_project_details_widget" style="<?php echo esc_attr($style) ?>" onclick="wppm_edit_project_status(<?php echo esc_attr($id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Change status','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Change status','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
            </div>
            <?php if ( $wppm_op_sb_deadline !== '' ) { ?>
            <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
              <div class="wppm_sidebar_labels wppm-op-deadline<?php echo esc_attr( $wppm_op_sb_deadline_class ); ?>" style="color:<?php echo esc_attr($appearance_settings['widget-body-label-color'])?>">
                <span class="dashicons <?php echo $wppm_op_sb_deadline_class === ' is-done' ? 'dashicons-yes-alt' : ( $wppm_op_sb_deadline_class === ' is-overdue' ? 'dashicons-clock' : 'dashicons-calendar-alt' ); ?>" aria-hidden="true"></span>
                <span class="wppm-op-deadline-text"><?php echo esc_html( $wppm_op_sb_deadline ); ?></span>
                <?php if ( $wppm_op_has_due ) { ?><span class="wppm-op-deadline-date"><?php echo esc_html( $wppm_op_due_txt ); ?></span><?php } ?>
              </div>
            </div>
            <?php } ?>
          </div>
        <div class="row wppm_widget" id="wppm_project_raisedby_widget">
          <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>">
            <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>"><?php echo esc_html_e('Project Creator','taskbuilder')?></h4>
            <?php if (($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'|| ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager')) && $project_data['is_archived']!=1) { ?>
                    <span class="wppm_edit_project_details_widget" onclick="wppm_edit_project_creator(<?php echo esc_attr($id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Change project creator','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Change project creator','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
            <?php } ?>
          </div>
          <?php
          if(isset($project->created_by)){
            $user_info = get_userdata($project->created_by);
          }else{
            $user_info = "";
          }
          // Profile link only for viewers who may open that profile (WordPress user edit screen);
          // add-ons (e.g. BuddyPress) can point it elsewhere.
          $wppm_op_creator_url = ( !empty($user_info) && current_user_can( 'edit_user', $user_info->ID ) ) ? get_edit_user_link( $user_info->ID ) : '';
          $wppm_op_creator_url = apply_filters( 'wppm_project_creator_profile_url', $wppm_op_creator_url, $user_info, $project->id );
          ?>
          <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
            <div id="wppm_project_creator">
              <div class="wppm-op-person">
                  <span class="wppm_project_user_avatar"><?php echo isset($project->created_by)? (get_avatar($project->created_by, 64, "mysteryman", !empty($user_info) ? $user_info->display_name : '')):""; ?></span>
                  <span class="wppm-op-person-text">
                    <?php if ( $wppm_op_creator_url ) { ?>
                      <a class="wppm_project_user_names wppm-op-person-link" href="<?php echo esc_url( $wppm_op_creator_url ); ?>" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>" title="<?php esc_attr_e('View profile','taskbuilder'); ?>"><?php echo (!empty($user_info)) ? esc_html($user_info->display_name) : "";?></a>
                    <?php } else { ?>
                      <span class="wppm_project_user_names" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>"><?php echo (!empty($user_info)) ? esc_html($user_info->display_name) : esc_html__('Unknown user','taskbuilder');?></span>
                    <?php } ?>
                    <?php if ( !empty($proj_create_date) ) { ?>
                      <span class="wppm-op-person-meta"><?php
                        /* translators: %s: project creation date */
                        echo esc_html( sprintf( __('Created %s','taskbuilder'), wp_date( get_option('date_format'), strtotime( $project->date_created ) ) ) );
                      ?></span>
                    <?php } ?>
                  </span>
              </div>
            </div>
          </div>
        </div>
        <div class="row wppm_widget" id="wppm_project_users_widget_container">
          <div class="wppm-widget-header" style="background-color:<?php echo esc_attr($appearance_settings['widget-header-bg-color'])?>">
            <h4 class="widget_header" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>"><?php echo esc_html_e('Project Team','taskbuilder')?><?php if ( !empty($wppm_op_members) ) { ?><span class="wppm-op-count"><?php echo esc_html( count($wppm_op_members) ); ?></span><?php } ?></h4>
            <?php if (($wppmfunction->has_project_permission('assign_project_users',$id ) || $current_user->has_cap('manage_options') ||  ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || $wppm_current_user_capability == 'wppm_admin') && $project_data['is_archived']!=1) { ?>
                      <span class="wppm_edit_project_details_widget" onclick="wppm_get_users(<?php echo esc_attr($id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Manage team','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Manage team','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/edit_01.svg'); ?>" alt=""></span>
            <?php } ?>
          </div>
          <div class="wppm-widget-body" style="background-color:<?php echo esc_attr($appearance_settings['widget-body-bg-color'])?>">
            <div id="wppm_project_users">
              <?php
              // First 5 members, then a "+N more" toggle that shows the rest in place.
              $wppm_op_team_shown = 5;
              $wppm_op_team_index = 0;
              if(!empty($users) && !(empty(array_filter($users)))){
                  foreach($users as $user) {
                    $user_data = get_userdata($user);
                    $user = absint($user);
                    if ( empty($user_data) ) { continue; }
                    $project_user = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d",$id,$user));
                    $wppm_op_team_index++;
                    ?>
                    <div class="wppm-op-person<?php echo $wppm_op_team_index > $wppm_op_team_shown ? ' is-extra' : ''; ?>"<?php echo $wppm_op_team_index > $wppm_op_team_shown ? ' hidden' : ''; ?>>
                      <span class="wppm_project_user_avatar"><?php echo (get_avatar($user, 64, "mysteryman", $user_data->display_name)); ?></span>
                      <span class="wppm-op-person-text">
                      <span class="wppm_project_user_names" style="color:<?php echo esc_attr($appearance_settings['widget-header-text-color'])?>"><?php echo esc_html($user_data->display_name); ?></span>
                      <?php
                      if(!empty($wppm_users_role)){
                        foreach($wppm_users_role as $key=>$role){
                          if(!empty($role)){
                            foreach($role as $k=>$val){
                              if( !empty($project_user) && $key == $project_user->role_id){ ?>
                                <span class="wppm_project_user_role" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>"><?php echo esc_html($role['label']); ?></span><?php
                                break;
                              }
                            }
                          }
                        }
                      }
                      ?>
                      </span>
                    </div>
                  <?php
                  }
                  if ( $wppm_op_team_index > $wppm_op_team_shown ) {
                    $wppm_op_team_more = $wppm_op_team_index - $wppm_op_team_shown; ?>
                    <button type="button" class="wppm-op-team-more" aria-expanded="false"
                      data-less="<?php esc_attr_e('Show less','taskbuilder'); ?>"
                      data-more="<?php echo esc_attr( sprintf( /* translators: %d: number of hidden team members */ __('+%d more','taskbuilder'), $wppm_op_team_more ) ); ?>"
                      onclick="var x=this.getAttribute('aria-expanded')!=='true';jQuery(this).siblings('.is-extra').prop('hidden',!x);this.setAttribute('aria-expanded',x?'true':'false');this.textContent=this.getAttribute(x?'data-less':'data-more');"><?php echo esc_html( sprintf( /* translators: %d: number of hidden team members */ __('+%d more','taskbuilder'), $wppm_op_team_more ) ); ?></button>
                  <?php }
              }
              if ( $wppm_op_team_index === 0 ) {
                ?><span class="wppm_project_users_not_assign_label" style="color:<?php echo esc_attr($appearance_settings['widget-body-text-color'])?>"><?php echo esc_html_e('No team members yet','taskbuilder'); ?></span><?php
              }
              ?>
            </div>
          </div>
        </div>
        <?php do_action('wppm_after_project_widget',$project->id);?>
      </div>
      <div id="wppm_alert_success" class="alert alert-success wppm_alert" style="display:none;" role="alert">
        <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/success.svg'); ?>" alt="success"><span class="wppm_alert_text"></span>
      </div>
      <div id="wppm_alert_error" class="alert alert-danger wppm_alert" style="display:none;" role="alert">
        <img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/warning-triangle.svg'); ?>" alt="warning-triangle"><span class="wppm_alert_text"></span>
      </div>
      <input type="hidden" id="wppm_proj_nonce" value="<?php echo esc_attr(wp_create_nonce('wppm_upload_proj_attach_file'))?>">
      <input type="file" id="wppm_proj_attachment_upload" class="hidden" onchange="">
  </div>
</form>
<style>
  .wppm_comment_date i:hover{
    color: <?php echo esc_attr($appearance_settings['comment-date-hover-color'])?>;
  }
  #wppm_open_project .wppm-add-new-btn:hover{
    background-color: <?php echo esc_attr($appearance_settings['menu-button-hover-color'])?>!important;
  }
</style>
<script>
  jQuery( document ).ready( function( jQuery ) {
    // Property bar: date picker on the due-date chip (no-op when the user can't edit it).
    if (typeof wppm_op_init_due === 'function') { wppm_op_init_due(); }
    <?php
    if ((($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_project_permission('change_project_details',$id) || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || $wppm_current_user_capability == 'wppm_admin')) { ?>
      jQuery("#wppm_edit_pstart_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i",
        onChange: function(selectedDates, dateStr, instance) {
          var data = {
            action: 'wppm_set_change_proj_start_date',
            proj_id:<?php echo esc_attr($project->id);?>,
            date:dateStr,
            _ajax_nonce:jQuery('#wppm_edit_pstart_date_ajax_nonce').val()
          };
          jQuery.post(wppm_admin.ajax_url, data, function(response) {
            instance.close();
            wppm_open_project(<?php echo esc_attr($project->id);?>);
          }); 
        },
      });
      jQuery("#wppm_edit_pend_date").flatpickr({
        enableTime: true,
        dateFormat: "Y-m-d H:i",
        onChange: function(selectedDates, dateStr, instance) {
          var data = {
            action: 'wppm_set_change_proj_end_date',
            proj_id:<?php echo esc_attr($project->id);?>,
            date:dateStr,
            _ajax_nonce:jQuery('#wppm_edit_pend_date_ajax_nonce').val()
          };
          jQuery.post(wppm_admin.ajax_url, data, function(response) {
            instance.close();
            wppm_open_project(<?php echo esc_attr($project->id);?>);
          });
        },
      });
      // Details tiles: the date values are role="button"; Enter / Space opens the picker like a click.
      jQuery('#wppm_edit_pstart_date, #wppm_edit_pend_date').on('keydown', function(e){
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); this.click(); }
      });
    <?php } 
    if((!empty($wppm_rich_text_editor)) && ($wppm_rich_text_editor == 1)){ 
      $bold = (isset($wppm_toolbar_actions['bold']) && $wppm_toolbar_actions['bold']==1)? 'bold' :"";
      $italic = (isset($wppm_toolbar_actions['italic']) && $wppm_toolbar_actions['italic']==1)? 'italic' :"";   
      $underline = (isset($wppm_toolbar_actions['underline']) && $wppm_toolbar_actions['underline']==1)?'underline' :"";   
      $blockquote = (isset($wppm_toolbar_actions['blockquote']) && $wppm_toolbar_actions['blockquote']==1)? 'blockquote' :"";   
      $align = (isset($wppm_toolbar_actions['align']) && $wppm_toolbar_actions['align']==1)?  ' alignleft aligncenter alignright ' :"";   
      $bullist = (isset($wppm_toolbar_actions['bullist']) && $wppm_toolbar_actions['bullist']==1)? $bullist = 'bullist' :""; 
      $numlist = (isset($wppm_toolbar_actions['numlist']) && $wppm_toolbar_actions['numlist']==1)? $numlist = 'numlist' :"";     
      $rtl = (isset($wppm_toolbar_actions['rtl']) && $wppm_toolbar_actions['rtl']==1)? $rtl = 'rtl' :"";     
      $link = (isset($wppm_toolbar_actions['link']) && $wppm_toolbar_actions['link']==1)? $link = 'link' :""; 
      $image = (isset($wppm_toolbar_actions['wppm_insert_editor_img']) && $wppm_toolbar_actions['wppm_insert_editor_img']==1)? $image = 'image' :"";     
      $forecolor = (isset($wppm_toolbar_actions['forecolor']) && $wppm_toolbar_actions['forecolor']==1)? $forecolor = 'forecolor' :""; 
      $backcolor = (isset($wppm_toolbar_actions['backcolor']) && $wppm_toolbar_actions['backcolor']==1)? $backcolor = 'backcolor' :""; 
      $strikethrough = (isset($wppm_toolbar_actions['strikethrough']) && $wppm_toolbar_actions['strikethrough']==1)? $strikethrough = 'strikethrough' :""; 
      $toolbar = trim("$bold $italic $underline $blockquote | $align | $bullist $numlist | $rtl | $link $image | $forecolor $backcolor $strikethrough");?>

      tinymce.remove();
      tinymce.init({ 
        selector:'#wppm_proj_description',
        body_id: 'wppm_proj_description',
        directionality : '<?php //echo 'rtl'; ?>',
        menubar: false,
        statusbar: false,
        height : '200',
        plugins: [
            'lists link image directionality textcolor'
        ],
        image_advtab: true,
        toolbar: '<?php echo esc_js(  $toolbar  ); ?>',        
        branding: false,
        autoresize_bottom_margin: 20,
        browser_spellcheck : true,
        relative_urls : false,
        remove_script_host : false,
        convert_urls : true,
        setup: function (editor) {
        }
      }); <?php
    } 
    if($wppm_tinymce_visibility_open_project==1){
      if(!empty($wppm_rich_text_editor) && ($wppm_rich_text_editor == 1)){
        ?> 
        tinymce.remove();
        tinymce.init({ 
          selector:'#wppm_proj_comment',
          body_id: 'wppm_proj_comment',
          directionality : '<?php //echo 'rtl'; ?>',
          menubar: false,
          statusbar: false,
          height : '200',
          width  : '100%',
          plugins: [
              'lists link image directionality paste textcolor'
          ],
          image_advtab: true,
          toolbar: '<?php echo esc_js(  $toolbar  ); ?>',
          branding: false,
          autoresize_bottom_margin: 20,
          browser_spellcheck : true,
          relative_urls : false,
          remove_script_host : false,
          convert_urls : true,
          paste_as_text: true,
          setup: function (editor) {
          }
        });
      <?php } ?>
      jQuery('#wppm_proj_comment_btn').show();
  <?php } ?>
  });

function wppm_add_proj_comment(){
  <?php
  if(!empty($wppm_rich_text_editor) && ($wppm_rich_text_editor == 1)){
  ?> 
  tinymce.remove();
  tinymce.init({ 
    selector:'#wppm_proj_comment',
    body_id: 'wppm_proj_comment',
    directionality : '<?php //echo 'rtl'; ?>',
    menubar: false,
    statusbar: false,
    height : '200',
    width  : '100%',
    plugins: [
        'lists link image directionality paste textcolor'
    ],
    image_advtab: true,
    toolbar: '<?php echo esc_js(  $toolbar  ); ?>',
    branding: false,
    autoresize_bottom_margin: 20,
    browser_spellcheck : true,
    relative_urls : false,
    remove_script_host : false,
    convert_urls : true,
    paste_as_text: true,
    setup: function (editor) {
    }
  });
  <?php } else{ ?>
    jQuery('#wppm_proj_comment').css("width", "100%");
    jQuery('#wppm_proj_comment').css("height", "160px");
    jQuery('#wppm_proj_comment').css("color", "#000");
  <?php }?>
  jQuery('#wppm_proj_comment_btn').show();
}

function wppm_cancel_proj_comment(){ <?php
  if(!empty($wppm_rich_text_editor) && ($wppm_rich_text_editor == 1)){
  ?>
    tinyMCE. activeEditor. setContent('');
    tinymce.remove('#wppm_proj_comment');
    jQuery('#wppm_proj_comment_btn').hide();
  <?php } else{ 
    ?>
    jQuery('#wppm_proj_comment').css("width", "80%");
    jQuery('#wppm_proj_comment').css("height", "30px");
    jQuery('#wppm_proj_comment').css("color", "#000");
    jQuery('#wppm_proj_comment').css("padding", "5px");
    jQuery('#wppm_proj_comment').css(" margin-bottom", "15px");
    jQuery('#wppm_proj_comment').css("overflow", "hidden");
    jQuery('#wppm_proj_comment').css("border", "1 px solid #eee");
    jQuery('#wppm_proj_comment').css("color", "#eee");
    jQuery('#wppm_proj_comment').css("margin-top", "10px");
    jQuery('#wppm_proj_comment_btn').hide();
  <?php }?>
}

function wppm_submit_proj_comment(proj_id){
  var dataform = new FormData(jQuery('#wppm_open_project')[0]);
  dataform.append('action','wppm_submit_proj_comment');
  <?php
  if(!empty($wppm_rich_text_editor) && ($wppm_rich_text_editor == 1)){ ?> 
    var comment_body = tinyMCE.get('wppm_proj_comment').getContent().trim();
  <?php } else{ ?>
    var comment_body = jQuery("#wppm_proj_comment").val().trim();
  <?php }?>
  dataform.append('comment_body',comment_body);
  dataform.append('proj_id',proj_id);
  jQuery('#wppm_load_individual_project_container').html(wppm_admin.loading_html);
  jQuery.ajax({
    url: wppm_admin.ajax_url,
    type: 'POST',
    data: dataform,
    processData: false,
    contentType: false
  })
  .done(function (response_str) {
      wppm_open_project(proj_id);
  });
}

function wppm_upload_proj_comment_file(){
    jQuery('#wppm_proj_attachment_upload').off('change');
    jQuery('#wppm_proj_attachment_upload').on('change', function() {
      var flag = false;
      var file = this.files[0];
      jQuery('#wppm_proj_attachment_upload').val('');
      var allowedExtension = ['exe', 'php','js'];
	    var file_name_split = file.name.split('.');
	    var file_extension = file_name_split[file_name_split.length-1];
      file_extension = file_extension.toLowerCase();	
      if( (jQuery.inArray(file_extension,allowedExtension)  > -1)){
        flag = true;
        alert("<?php echo esc_js(__('Attached file type not allowed!','taskbuilder'))?>");
      };
      <?php
      $max_upload = (int)(ini_get('upload_max_filesize')); ?>
      var current_filesize=file.size/1000000;
      if(current_filesize > <?php echo esc_attr($max_upload); ?>){
				flag = true;
				alert("<?php echo esc_js(__('File size exceed allowed limit!','taskbuilder'))?>");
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
          jQuery('.wppm_proj_attachment_container').show();
          jQuery('.wppm_proj_attachment_container').append(html_str);
          var attachment = jQuery('.wppm_proj_attachment_container').find('.wppm_attachment').last();
          var data = new FormData();
            data.append('file', file);
            data.append('arr_name', file.name);
            data.append('action', 'wppm_upload_proj_attach_file');
            data.append('nonce', jQuery('#wppm_proj_nonce').val().trim());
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
                  jQuery(attachment).append('<input type="hidden" class="wppm_proj_comment_attachment" name="wppm_proj_comment_attachment[]" value="'+return_obj.id+'">');
                  jQuery(attachment).find('.progress-bar').addClass('progress-bar-success');
                }else {
                  jQuery(attachment).find('.progress-bar').addClass('progress-bar-danger');
                }
              }
            });    
      }
    });
    jQuery('#wppm_proj_attachment_upload').trigger('click');
}
</script>