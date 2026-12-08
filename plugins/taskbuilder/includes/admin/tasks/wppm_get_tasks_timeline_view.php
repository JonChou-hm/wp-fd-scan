<?php
/**
 * Gantt / Calendar view of tasks (AJAX: wppm_get_tasks_timeline_view).
 *
 * Two contexts:
 *  - Tasks page ($id = 0): full shell with the Tasks header and the List | Kanban | Gantt | Calendar toggle.
 *  - Inside a project ($id > 0, included by wppm_get_project_tasks_timeline_view.php): toolbar + view only,
 *    the project tabs above switch views.
 *
 * The page renders a small toolbar and a JSON list of tasks; asset/js/admin.js (wppm_tv_init) draws the
 * Gantt chart or month calendar and handles drag-to-reschedule (wppm_set_task_schedule).
 * Same visibility rules as the task list, and the same add-on hooks (BuddyPress groups etc.).
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $current_user, $wppmfunction;

// Gantt (Gantt Chart add-on) and Calendar (Calendar add-on) are Pro views: only an active add-on enables them.
$wppm_tv_gantt_enabled    = wppm_task_view_enabled( 'gantt' );
$wppm_tv_calendar_enabled = wppm_task_view_enabled( 'calendar' );
$wppm_tv_view = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : 'gantt';
if ( ! wppm_task_view_enabled( $wppm_tv_view ) ) {
  $wppm_tv_view = $wppm_tv_gantt_enabled ? 'gantt' : ( $wppm_tv_calendar_enabled ? 'calendar' : '' );
}
if ( $wppm_tv_view === '' ) {
  // Neither add-on is active (e.g. a stale link or a view remembered from before deactivation).
  echo '<div class="wppm-kb-shell wppm-tv-shell"><div class="wppm-tv-empty"><span class="dashicons dashicons-lock" aria-hidden="true"></span><span>';
  if ( current_user_can( 'manage_options' ) ) {
    echo esc_html__( 'Gantt and Calendar views are Pro features.', 'taskbuilder' ) . ' <a href="' . esc_url( wppm_pro_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to unlock', 'taskbuilder' ) . '</a>';
  } else {
    echo esc_html__( 'This view is not available.', 'taskbuilder' );
  }
  echo '</span></div></div>';
  return;
}
if ( ! isset( $id ) ) {
  $id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
}
$id = absint( $id );
$wppm_tv_in_project = ! empty( $id );
$wppm_tv_proj_filter = $wppm_tv_in_project ? $id : ( isset( $_POST['wppm_proj_filter'] ) ? absint( wp_unslash( $_POST['wppm_proj_filter'] ) ) : 0 );
$wppm_tv_search = isset( $_POST['task_search'] ) ? sanitize_text_field( wp_unslash( $_POST['task_search'] ) ) : '';
$wppm_tv_page = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '';
$wppm_tv_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_tv_is_admin = $current_user->has_cap( 'manage_options' ) || $wppm_tv_capability === 'wppm_admin';
$cu_id = absint( $current_user->ID );

// ---------- Query: same visibility as the task list ----------
$wppm_tv_query = "SELECT Task.id, Task.task_name, Task.start_date, Task.end_date, Task.status, Task.priority, Task.project, Task.users, Task.created_by,
    proj.project_name, task_statuses.name AS status_name, task_statuses.bg_color AS status_bg, task_statuses.color AS status_color,
    task_priorities.name AS priority_name, task_priorities.bg_color AS priority_bg, task_priorities.color AS priority_color
  FROM {$wpdb->prefix}wppm_task AS Task
  LEFT JOIN {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
  LEFT JOIN {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
  LEFT JOIN {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
  LEFT JOIN {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
  LEFT JOIN {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id";
$wppm_tv_search_text = $wppm_tv_search !== '' ? '%' . $wpdb->esc_like( $wppm_tv_search ) . '%' : '';
// Add-ons (e.g. BuddyPress) add their joins here, same as on the task list.
$wppm_tv_query = apply_filters( 'wppm_task_list_list_view_query', $wppm_tv_query, $wppm_tv_search_text );

$wppm_tv_filter = "Task.is_archived = 0 AND Task.active = 1 AND (Task.parent_task_id = 0 OR Task.parent_task_id IS NULL) AND (proj.id IS NULL OR proj.is_archived = 0)";
$wppm_tv_where = " WHERE " . $wppm_tv_filter;
if ( ! $wppm_tv_is_admin ) {
  $wppm_tv_where .= $wpdb->prepare(
    " AND (
        FIND_IN_SET(%d, Task.users) > 0
        OR Task.created_by = %d
        OR (proj_users.user_id = %d AND proj_users.role_id = 1 AND FIND_IN_SET(%d, proj.users) > 0)
        OR EXISTS (SELECT 1 FROM {$wpdb->prefix}wppm_project_meta pubm WHERE pubm.project_id = Task.project AND pubm.meta_key = 'public_project' AND pubm.meta_value = 1)
        OR (proj.created_by = %d AND FIND_IN_SET(%d, proj.users) > 0)
      )",
    $cu_id, $cu_id, $cu_id, $cu_id, $cu_id, $cu_id
  );
}
if ( $wppm_tv_proj_filter ) {
  $wppm_tv_where .= $wpdb->prepare( " AND Task.project = %d", $wppm_tv_proj_filter );
}
if ( $wppm_tv_search !== '' ) {
  // Name, project or ID ("12" / "#12"), like the task list search.
  $wppm_tv_id_sql = preg_match( '/^#?\s*(\d+)$/', trim( $wppm_tv_search ), $wppm_tv_id_m ) ? $wpdb->prepare( 'Task.id = %d OR ', $wppm_tv_id_m[1] ) : '';
  $wppm_tv_where .= $wpdb->prepare( " AND ({$wppm_tv_id_sql}Task.task_name LIKE %s OR proj.project_name LIKE %s)", $wppm_tv_search_text, $wppm_tv_search_text );
}
$wppm_tv_where = apply_filters( 'wppm_task_list_query_where', $wppm_tv_where, $wppm_tv_filter, $wppm_tv_search );
$wppm_tv_where = apply_filters( 'wppm_tasks_timeline_query_where', $wppm_tv_where, $wppm_tv_view, $id );
$wppm_tv_limit = (int) apply_filters( 'wppm_tasks_timeline_limit', 500 );
$wppm_tv_rows = $wpdb->get_results( $wppm_tv_query . $wppm_tv_where . " GROUP BY Task.id ORDER BY Task.start_date ASC, Task.end_date ASC, Task.id ASC LIMIT " . max( 1, $wppm_tv_limit ) );

// ---------- Rows -> JSON for the renderer ----------
$wppm_tv_day = function ( $raw ) {
  $raw = (string) $raw;
  if ( $raw === '' || strpos( $raw, '0000-00-00' ) === 0 || substr( $raw, 0, 4 ) < '1000' ) {
    return null;
  }
  $day = substr( $raw, 0, 10 );
  return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ? $day : null;
};
$wppm_tv_tasks = array();
// Gantt + Calendar: checklist totals for the hover popup (and the Gantt progress fill), in one query.
$wppm_tv_checklists = array();
if ( in_array( $wppm_tv_view, array( 'gantt', 'calendar' ), true ) && ! empty( $wppm_tv_rows ) ) {
  $wppm_tv_ids = implode( ',', array_map( 'absint', wp_list_pluck( $wppm_tv_rows, 'id' ) ) );
  $wppm_tv_checklists = $wpdb->get_results(
    "SELECT checklist.task_id, COUNT(Items.id) AS total, SUM(CASE WHEN Items.checked = 1 THEN 1 ELSE 0 END) AS checked
     FROM {$wpdb->prefix}wppm_checklist_items AS Items
     INNER JOIN {$wpdb->prefix}wppm_checklist checklist ON Items.checklist_id = checklist.id
     WHERE checklist.task_id IN ($wppm_tv_ids)
     GROUP BY checklist.task_id",
    OBJECT_K
  );
}
foreach ( (array) $wppm_tv_rows as $row ) {
  $can_edit = $wppm_tv_is_admin || $wppmfunction->has_permission( 'change_task_details', $row->id );
  $wppm_tv_task = array(
    'id'        => (int) $row->id,
    'name'      => $row->task_name,
    'start'     => $wppm_tv_day( $row->start_date ),
    'end'       => $wppm_tv_day( $row->end_date ),
    'status'    => (int) $row->status,
    'statusName'=> (string) $row->status_name,
    'statusBg'  => $row->status_bg ? $row->status_bg : '#94a3b8',
    'statusFg'  => $row->status_color ? $row->status_color : '#ffffff',
    'priorityBg'=> $row->priority_bg ? $row->priority_bg : '',
    'project'   => (int) $row->project,
    'projectName' => (string) $row->project_name,
    'done'      => (int) $row->status === 4,
    'canEdit'   => (bool) $can_edit,
    // Same group label as the Calendar menu page (BuddyPress add-on); empty otherwise.
    'group'     => $wppm_tv_view === 'calendar' ? (string) apply_filters( 'wppm_calendar_event_group_name', '', $row ) : '',
  );
  if ( in_array( $wppm_tv_view, array( 'gantt', 'calendar' ), true ) ) {
    $wppm_tv_counts = isset( $wppm_tv_checklists[ $row->id ] ) ? $wppm_tv_checklists[ $row->id ] : null;
    $wppm_tv_creator = get_userdata( $row->created_by );
    $wppm_tv_assigned = array();
    foreach ( array_filter( array_map( 'absint', explode( ',', (string) $row->users ) ) ) as $wppm_tv_uid ) {
      $wppm_tv_user = get_userdata( $wppm_tv_uid );
      if ( $wppm_tv_user ) { $wppm_tv_assigned[] = $wppm_tv_user->display_name; }
    }
    // Share of checked checklist items; a completed task is 100%.
    $wppm_tv_task['progress'] = (int) $row->status === 4 ? 100 : ( $wppm_tv_counts && $wppm_tv_counts->total > 0 ? (int) ( $wppm_tv_counts->checked / $wppm_tv_counts->total * 100 ) : 0 );
    $wppm_tv_task['creator'] = $wppm_tv_creator ? $wppm_tv_creator->display_name : '';
    $wppm_tv_task['assigned'] = implode( ', ', $wppm_tv_assigned );
    $wppm_tv_task['priorityName'] = (string) $row->priority_name;
    $wppm_tv_task['priorityFg'] = $row->priority_color ? $row->priority_color : '#ffffff';
  }
  $wppm_tv_tasks[] = $wppm_tv_task;
}
$wppm_tv_total = count( $wppm_tv_tasks );

$wppm_tv_config = array(
  'view'        => $wppm_tv_view,
  'projectId'   => $id,
  'inProject'   => $wppm_tv_in_project,
  'groupByProject' => ! $wppm_tv_in_project && ! $wppm_tv_proj_filter,
  'today'       => wp_date( 'Y-m-d' ),
  'weekStart'   => (int) get_option( 'start_of_week', 1 ),
  'nonce'       => wp_create_nonce( 'wppm_set_task_schedule' ),
  'tasks'       => $wppm_tv_tasks,
  'truncated'   => $wppm_tv_total >= $wppm_tv_limit,
  'i18n'        => array(
    'today'       => __( 'Today', 'taskbuilder' ),
    'day'         => __( 'Day', 'taskbuilder' ),
    'week'        => __( 'Week', 'taskbuilder' ),
    'month'       => __( 'Month', 'taskbuilder' ),
    'list'        => __( 'List', 'taskbuilder' ),
    'task'        => __( 'Task', 'taskbuilder' ),
    'noDates'     => __( 'No dates', 'taskbuilder' ),
    'noDatesHint' => __( 'Tasks without a start or due date. Add dates to place them on the timeline.', 'taskbuilder' ),
    'empty'       => __( 'No tasks found', 'taskbuilder' ),
    'more'        => __( '+%d more', 'taskbuilder' ),
    'less'        => __( 'Show less', 'taskbuilder' ),
    'saved'       => __( 'Dates updated', 'taskbuilder' ),
    'saveError'   => __( 'Could not update the dates. Please try again.', 'taskbuilder' ),
    'reload'      => __( 'Please reload the page to load this view.', 'taskbuilder' ),
    'dragHint'    => __( 'Drag to reschedule', 'taskbuilder' ),
    'noProject'   => __( 'No project', 'taskbuilder' ),
    /* translators: 1: first task on the page, 2: last task on the page, 3: total number of tasks */
    'showing'     => __( 'Showing %1$d to %2$d of %3$d Tasks', 'taskbuilder' ),
    'perPage'     => __( 'Per page', 'taskbuilder' ),
    'prevPage'    => __( 'Previous page', 'taskbuilder' ),
    'nextPage'    => __( 'Next page', 'taskbuilder' ),
    'status'      => __( 'Status', 'taskbuilder' ),
    'progress'    => __( 'Progress', 'taskbuilder' ),
    'startDate'   => __( 'Start Date', 'taskbuilder' ),
    'endDate'     => __( 'End Date', 'taskbuilder' ),
    'createdBy'   => __( 'Created by', 'taskbuilder' ),
    'assignedUsers' => __( 'Assigned Users', 'taskbuilder' ),
    'truncated'   => sprintf( __( 'Showing the first %d tasks. Use search or the project filter to narrow the list.', 'taskbuilder' ), $wppm_tv_limit ),
    'weekdays'    => array_values( array_map( function ( $d ) { global $wp_locale; return $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $d ) ); }, range( 0, 6 ) ) ),
    'months'      => array_values( array_map( function ( $m ) { global $wp_locale; return $wp_locale->get_month( $m ); }, range( 1, 12 ) ) ),
    'monthsShort' => array_values( array_map( function ( $m ) { global $wp_locale; return $wp_locale->get_month_abbrev( $wp_locale->get_month( $m ) ); }, range( 1, 12 ) ) ),
  ),
);

// ---------- Tasks page header buttons (same rules as the List / Kanban headers) ----------
$wppm_tv_can_add = false;
if ( ! $wppm_tv_in_project ) {
  $wppm_tv_can_add = $current_user->has_cap( 'manage_options' ) || $wppmfunction->has_permission( 'add_new_task', 0 ) || $wppm_tv_capability === 'wppm_manager';
  $wppm_tv_btn_style = apply_filters( 'wppm_add_new_task_btn_style_grid_view', $wppm_tv_can_add ? 'display:inline;' : 'display:none;' );
  $wppm_tv_btn_style = preg_replace( '/display\s*:\s*inline\s*(;|$)/i', 'display:inline-flex;', (string) $wppm_tv_btn_style );
  $wppm_tv_list_ap = get_option( 'wppm-ap-task-list' );
  $wppmfunction->wppm_apply_modern_list_header( $wppm_tv_list_ap );
  $wppm_tv_list_ap = is_array( $wppm_tv_list_ap ) ? $wppm_tv_list_ap : array();
  $wppm_tv_add_bg    = isset( $wppm_tv_list_ap['list-header-button-background-color'] ) ? $wppm_tv_list_ap['list-header-button-background-color'] : '#4f46e5';
  $wppm_tv_add_text  = isset( $wppm_tv_list_ap['list-header-button-text-color'] ) ? $wppm_tv_list_ap['list-header-button-text-color'] : '#ffffff';
  $wppm_tv_add_hover = isset( $wppm_tv_list_ap['list-header-button-hover-color'] ) ? $wppm_tv_list_ap['list-header-button-hover-color'] : '#4338ca';
  // Projects for the filter dropdown: only those that have a task in this view is too narrow, so list the ones the user can see.
  if ( $wppm_tv_is_admin ) {
    $wppm_tv_projects = $wpdb->get_results( "SELECT id, project_name FROM {$wpdb->prefix}wppm_project WHERE is_archived = 0 ORDER BY project_name ASC" );
  } else {
    $wppm_tv_projects = $wpdb->get_results( $wpdb->prepare(
      "SELECT p.id, p.project_name FROM {$wpdb->prefix}wppm_project p
       WHERE p.is_archived = 0 AND ( FIND_IN_SET(%d, p.users) > 0 OR p.created_by = %d
         OR EXISTS (SELECT 1 FROM {$wpdb->prefix}wppm_project_meta pm WHERE pm.project_id = p.id AND pm.meta_key = 'public_project' AND pm.meta_value = 1) )
       ORDER BY p.project_name ASC",
      $cu_id, $cu_id
    ) );
  }
}
// Calendar: clicking a day opens Add Task with that date, for users who may add tasks here
// (project tab: same rule as its "Add Task" button, set by wppm_project_view_header.php).
$wppm_tv_config['canAdd'] = $wppm_tv_in_project ? ! empty( $wppm_op_can_add_task ) : (bool) $wppm_tv_can_add;
$wppm_tv_uid = 'wppm_tv_' . wp_rand( 1000, 999999 );
?>
<div class="wppm-kb-shell wppm-tv-shell<?php echo $wppm_tv_in_project ? ' wppm-kb-embedded' : ''; ?>">
  <?php if ( ! $wppm_tv_in_project ) { ?>
  <div class="wppm-kb-header" id="wppm_heading_inline">
    <div class="wppm-kb-header-title">
      <div class="wppm-kb-header-title-row">
        <span class="wppm-heading-inline"><?php echo esc_html__( 'Tasks', 'taskbuilder' ); ?></span>
        <span class="wppm-kb-header-count"><?php echo esc_html( $wppm_tv_total ); ?></span>
      </div>
      <span class="wppm-kb-header-subtitle"><?php echo esc_html__( 'Plan, track and deliver your work in one place.', 'taskbuilder' ); ?></span>
    </div>
    <div class="wppm-kb-header-actions">
      <a class="wppm-add-new-btn secondary" style="<?php echo esc_attr( $wppm_tv_btn_style ); ?>" href="<?php echo esc_url( WPPM_Functions::wppm_dashboard_url() ); ?>" title="<?php echo esc_attr__( 'Go to Dashboard', 'taskbuilder' ); ?>">
        <span class="dashicons dashicons-chart-area"></span>
        <span><?php esc_html_e( 'Dashboard', 'taskbuilder' ); ?></span>
      </a>
      <span class="wppm-add-new-btn primary" id="wppm_add_new_task_btn_tv" role="button" tabindex="0" onclick="wppm_add_new_task()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_add_new_task();}" style="background-color:<?php echo esc_attr( $wppm_tv_add_bg ); ?>;border-color:<?php echo esc_attr( $wppm_tv_add_bg ); ?>;color:<?php echo esc_attr( $wppm_tv_add_text ); ?>;<?php echo esc_attr( $wppm_tv_btn_style ); ?>">
        <img class="wppm_add_new_task_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/plus_icon.svg' ); ?>" alt="">
        <span><?php echo esc_html__( 'Add New', 'taskbuilder' ); ?></span>
      </span>
    </div>
  </div>
  <style>.wppm-kb-shell #wppm_add_new_task_btn_tv:hover{background-color:<?php echo esc_attr( $wppm_tv_add_hover ); ?>!important;}</style>
  <?php } ?>
  <div class="wppm-kb-toolbar wppm-tv-toolbar">
    <div class="wppm-kb-toolbar-filters">
      <?php if ( ! $wppm_tv_in_project ) { ?>
      <div class="wppm-kb-view-toggle" role="group" aria-label="<?php echo esc_attr__( 'View', 'taskbuilder' ); ?>">
        <button type="button" class="wppm-kb-view-btn" aria-pressed="false" onclick="wppm_get_task_list(0)"><span class="dashicons dashicons-editor-justify"></span><?php echo esc_html__( 'List', 'taskbuilder' ); ?></button>
        <button type="button" class="wppm-kb-view-btn" aria-pressed="false" onclick="wppm_view_task_search_filter(0,'<?php echo esc_attr( $wppm_tv_page ); ?>',0)"><span class="dashicons dashicons-screenoptions"></span><?php echo esc_html__( 'Kanban', 'taskbuilder' ); ?></button>
        <?php if ( $wppm_tv_gantt_enabled ) { ?>
        <button type="button" class="wppm-kb-view-btn<?php echo $wppm_tv_view === 'gantt' ? ' active' : ''; ?>" aria-pressed="<?php echo $wppm_tv_view === 'gantt' ? 'true' : 'false'; ?>" onclick="wppm_get_tasks_timeline_view('gantt')"><span class="dashicons dashicons-chart-bar"></span><?php echo esc_html__( 'Gantt', 'taskbuilder' ); ?></button>
        <?php } elseif ( wppm_task_view_locked( 'gantt' ) ) { echo wppm_locked_task_view_html( 'gantt', 'wppm-kb-view-btn' ); } // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
        <?php if ( $wppm_tv_calendar_enabled ) { ?>
        <button type="button" class="wppm-kb-view-btn<?php echo $wppm_tv_view === 'calendar' ? ' active' : ''; ?>" aria-pressed="<?php echo $wppm_tv_view === 'calendar' ? 'true' : 'false'; ?>" onclick="wppm_get_tasks_timeline_view('calendar')"><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html__( 'Calendar', 'taskbuilder' ); ?></button>
        <?php } elseif ( wppm_task_view_locked( 'calendar' ) ) { echo wppm_locked_task_view_html( 'calendar', 'wppm-kb-view-btn' ); } // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
      </div>
      <div class="wppm-filter-item wppm-tv-project-filter">
        <label for="wppm_tv_proj_filter"><?php echo esc_html__( 'Project', 'taskbuilder' ); ?></label>
        <select id="wppm_tv_proj_filter" onchange="wppm_get_tasks_timeline_view('<?php echo esc_attr( $wppm_tv_view ); ?>')">
          <option value="0"><?php echo esc_html__( 'All projects', 'taskbuilder' ); ?></option>
          <?php foreach ( (array) $wppm_tv_projects as $wppm_tv_p ) { ?>
          <option value="<?php echo esc_attr( $wppm_tv_p->id ); ?>" <?php selected( $wppm_tv_proj_filter, (int) $wppm_tv_p->id ); ?>><?php echo esc_html( $wppm_tv_p->project_name ); ?></option>
          <?php } ?>
        </select>
      </div>
      <?php } ?>
      <div class="wppm-tv-controls" data-tv-controls="<?php echo esc_attr( $wppm_tv_uid ); ?>"></div>
    </div>
    <div class="wppm-tv-search">
      <span class="dashicons dashicons-search" aria-hidden="true"></span>
      <input type="search" id="wppm_tv_search" value="<?php echo esc_attr( $wppm_tv_search ); ?>" placeholder="<?php echo esc_attr__( 'Search', 'taskbuilder' ); ?>" aria-label="<?php echo esc_attr__( 'Search tasks', 'taskbuilder' ); ?>"
        onkeydown="if(event.key==='Enter'){event.preventDefault();<?php echo $wppm_tv_in_project ? esc_attr( 'wppm_get_project_tasks_timeline_view(' . (int) $id . ",'" . $wppm_tv_view . "')" ) : esc_attr( "wppm_get_tasks_timeline_view('" . $wppm_tv_view . "')" ); ?>;}">
    </div>
  </div>
  <div class="wppm-tv" id="<?php echo esc_attr( $wppm_tv_uid ); ?>" data-view="<?php echo esc_attr( $wppm_tv_view ); ?>"></div>
  <script type="application/json" id="<?php echo esc_attr( $wppm_tv_uid ); ?>_data"><?php echo wp_json_encode( $wppm_tv_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
  <script>
    (function(){
      if (typeof wppm_tv_init === 'function') { wppm_tv_init(<?php echo wp_json_encode( $wppm_tv_uid ); ?>); }
      else { var el = document.getElementById(<?php echo wp_json_encode( $wppm_tv_uid ); ?>); if (el) { el.textContent = <?php echo wp_json_encode( __( 'Please reload the page to load this view.', 'taskbuilder' ) ); ?>; } }
    })();
  </script>
</div>
