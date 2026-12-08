<?php
/**
 * Project page header (back link, title, Delete / Visibility) + tabs, shared by
 * the inline Tasks page and the Kanban View.
 *
 * Expects, from the including file:
 *   $id, $project, $appearance_settings (wppm-ap-individual-project),
 *   $wppm_public_projects_permission, $wppm_current_user_capability,
 *   $wppm_op_total (task count for the Tasks tab),
 *   $wppm_op_active_tab ('tasks', 'kanban', 'gantt' or 'calendar').
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wppmfunction;
?>
  <div class="row">
    <div class="col-sm-12 wppm-op-toolbar">
      <nav class="wppm-op-headline wppm-op-crumbs" aria-label="<?php echo esc_attr__('Breadcrumb','taskbuilder'); ?>">
        <span class="wppm-op-back" id="wppm_project_list" role="button" tabindex="0" title="<?php echo esc_attr__('Project List','taskbuilder'); ?>" onclick="wppm_get_project_list()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_get_project_list();}"><span class="dashicons dashicons-arrow-left-alt2"></span><span><?php echo esc_html_e('Project List','taskbuilder');?></span></span>
        <span class="wppm-op-crumb-sep" aria-hidden="true">/</span>
        <span class="wppm-heading-inline wppm-op-crumb-current" aria-current="page" title="<?php echo esc_attr( $project->project_name ); ?>"><?php echo esc_html( $project->project_name ); ?></span>
      </nav>
      <div class="wppm-op-actions<?php echo ! empty( $wppm_op_modern_btns ) ? ' wppm-op-actions--modern' : ''; ?>" data-wppm-more="<?php esc_attr_e('More actions','taskbuilder'); ?>" data-wppm-keep="#wppm_op_add_task_btn,#wppm_op_ai_tasks_btn">
      <?php
      // "Add Task" on the Tasks / Kanban tabs: same rule as has_permission('add_new_task') for this project
      // (admin, Taskbuilder admin, the managing creator, the project lead, or any member when coworkers may create tasks).
      $wppm_op_project_users = array_map('absint', explode(',', (string) $project->users));
      $wppm_op_is_member     = in_array((int) $current_user->ID, $wppm_op_project_users, true);
      $wppm_op_user_role     = $wppm_op_is_member ? $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT role_id FROM {$GLOBALS['wpdb']->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $id, $current_user->ID ) ) : '';
      $wppm_op_can_add_task  = ( $current_user->has_cap('manage_options')
        || $wppm_current_user_capability == 'wppm_admin'
        || ( $project->created_by == $current_user->ID && $wppm_current_user_capability == 'wppm_manager' )
        || ( $wppm_op_is_member && ( $wppm_op_user_role == 1 || get_option('wppm_allow_coworkers_create_task') == 1 ) ) )
        && empty( $project->is_archived );
      if ( $wppm_op_can_add_task ) { ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_op_add_task_btn" role="button" tabindex="0" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;display:inline" onclick="wppm_add_new_task('',<?php echo (int) $id; ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><span><?php echo esc_html_e('Add Task','taskbuilder');?></span></span>
      <?php if ( class_exists( 'WPPM_AI' ) && WPPM_AI::is_ready() ) { // Generate tasks from a goal (Settings -> AI Assistant). ?>
      <span class="wppm-add-new-btn btn-primary wppm-ai-tasks-btn" id="wppm_op_ai_tasks_btn" role="button" tabindex="0" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;display:inline" data-wppm-ai-members="<?php echo esc_attr( wp_json_encode( WPPM_AI::project_members( $project ) ) ); ?>" data-wppm-ai-dates="<?php echo esc_attr( wp_json_encode( WPPM_AI::dialog_dates( $project ) ) ); ?>" onclick="if(typeof wppm_ai_open==='function'){wppm_ai_open(<?php echo (int) $id; ?>,this);}" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span><span><?php echo esc_html_e('AI Tasks','taskbuilder');?></span></span>
      <?php } ?>
      <?php } ?>
      <?php $style =(($current_user->ID && $current_user->has_cap('manage_options')) || ($wppmfunction->has_project_permission('delete_project',$project->id))  || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || ($current_user->ID && $current_user->has_cap('wppm_admin')))? "display:inline":"display:none"; ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_delete_project_btn" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;<?php echo esc_attr($style) ?>" onclick="wppm_delete_project(<?php echo esc_attr($id) ?>)"><span style="margin-right:5px;"><img id="wppm_delete_project_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/delete2.svg'); ?>" alt="delete"></span><span><?php echo esc_html_e('Delete','taskbuilder');?></span></span>
      <?php $visibility_style = (($current_user->ID && ($current_user->has_cap('manage_options') || $current_user->has_cap('wppm_admin') || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager'))) && ($wppm_public_projects_permission==1))? "display:inline":"display:none"; ?>
      <span class="wppm-add-new-btn btn-primary" id="wppm_project_visibility" style="background-color:<?php echo esc_attr($appearance_settings['menu-button-bg-color'])?>;color:<?php echo esc_attr($appearance_settings['menu-button-text-color'])?>;<?php echo esc_attr($visibility_style) ?>" onclick="wppm_get_project_visibility(<?php echo esc_attr($id) ?>)"><span style="margin-right:5px;"><img id ="wppm_task_list_icon" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/wppm_visibility.svg'); ?>" alt="project_visibility"></span><span><?php echo esc_html_e('Project Visibility','taskbuilder');?></span></span>
      </div>
      <script>if (typeof wppm_toolbar_more_init === "function") { wppm_toolbar_more_init(); }</script>
    </div>
  </div>
  <nav class="wppm-op-tabs" aria-label="<?php echo esc_attr__('Project','taskbuilder'); ?>">
    <span class="wppm-op-tab" id="wppm_proj_overview_btn" role="button" tabindex="0" onclick="wppm_open_project(<?php echo esc_attr($id) ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_open_project(<?php echo esc_attr($id) ?>);}"><span class="dashicons dashicons-info-outline"></span><?php echo esc_html_e('Overview','taskbuilder');?></span>
    <?php
    // Tasks | Kanban View | Gantt | Calendar. Gantt / Calendar come with their Pro add-ons; without one,
    // site admins in wp-admin see a locked "Pro" tab, everyone else no tab. The active one is plain text.
    $wppm_op_tabs = array(
      'tasks'  => array( 'icon' => 'dashicons-list-view', 'label' => __('Tasks','taskbuilder'), 'js' => 'wppm_get_project_tasks(' . (int) $id . ')', 'count' => true ),
      'kanban' => array( 'icon' => 'dashicons-columns', 'label' => __('Kanban View','taskbuilder'), 'js' => 'wppm_get_project_tasks_kanban_view(' . (int) $id . ')' ),
    );
    foreach ( wppm_task_pro_views() as $wppm_op_view_key => $wppm_op_view ) {
      if ( wppm_task_view_enabled( $wppm_op_view_key ) ) {
        $wppm_op_tabs[ $wppm_op_view_key ] = array( 'icon' => $wppm_op_view['icon'], 'label' => $wppm_op_view['label'], 'js' => "wppm_get_project_tasks_timeline_view(" . (int) $id . ",'" . $wppm_op_view_key . "')" );
      } elseif ( wppm_task_view_locked( $wppm_op_view_key ) ) {
        $wppm_op_tabs[ $wppm_op_view_key ] = array( 'locked' => true );
      }
    }
    foreach ( $wppm_op_tabs as $wppm_op_tab_key => $wppm_op_tab ) {
      if ( ! empty( $wppm_op_tab['locked'] ) ) {
        echo wppm_locked_task_view_html( $wppm_op_tab_key, 'wppm-op-tab' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
        continue;
      }
      $wppm_op_tab_inner = '<span class="dashicons ' . esc_attr( $wppm_op_tab['icon'] ) . '"></span>' . esc_html( $wppm_op_tab['label'] )
        . ( ! empty( $wppm_op_tab['count'] ) ? '<span class="wppm-op-tab-count">' . esc_html( $wppm_op_total ) . '</span>' : '' );
      if ( $wppm_op_active_tab === $wppm_op_tab_key ) {
        // Clicking the tab you are on reloads that view.
        echo '<span class="wppm-op-tab is-active" aria-current="page" role="button" tabindex="0" title="' . esc_attr__( 'Reload', 'taskbuilder' ) . '" onclick="' . esc_attr( $wppm_op_tab['js'] ) . '" onkeydown="' . esc_attr( "if(event.key==='Enter'||event.key===' '){event.preventDefault();" . $wppm_op_tab['js'] . ";}" ) . '">' . $wppm_op_tab_inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
      } else {
        echo '<span class="wppm-op-tab" role="button" tabindex="0" onclick="' . esc_attr( $wppm_op_tab['js'] ) . '" onkeydown="' . esc_attr( "if(event.key==='Enter'||event.key===' '){event.preventDefault();" . $wppm_op_tab['js'] . ";}" ) . '">' . $wppm_op_tab_inner . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
      }
    }
    ?>
  </nav>
