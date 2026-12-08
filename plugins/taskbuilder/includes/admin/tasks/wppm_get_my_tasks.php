<?php
/**
 * AJAX: My Tasks list (admin.php?page=wppm-my-tasks).
 *
 * Only tasks the current user is ASSIGNED to (Task.users), across all projects.
 * Not tasks they merely created, not other tasks in their projects.
 * Archived tasks and tasks of archived projects are left out.
 *
 * Returns JSON: counts (per tab, with the current filters), rows HTML, pagination.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $current_user, $wppmfunction;
check_ajax_referer( 'wppm_my_tasks', '_ajax_nonce' );
$cu_id = absint( $current_user->ID );
if ( ! $cu_id ) {
  wp_send_json_error( null, 401 );
}

$wppm_mt_completed = 4; // "Completed" task status id, as everywhere else in Taskbuilder.
$wppm_mt_per_page  = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
$wppm_mt_per_page  = in_array( $wppm_mt_per_page, array( 10, 20, 50, 100 ), true ) ? $wppm_mt_per_page : 20;
$today             = wp_date( 'Y-m-d' );
$tomorrow          = wp_date( 'Y-m-d', strtotime( '+1 day', current_time( 'timestamp' ) ) );

// ---------- Input ----------
$tab        = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'all';
$tab        = in_array( $tab, array( 'all', 'today', 'upcoming', 'overdue', 'completed' ), true ) ? $tab : 'all';
$search     = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
$f_project  = isset( $_POST['project'] ) ? absint( $_POST['project'] ) : 0;
$f_status   = isset( $_POST['status'] ) ? absint( $_POST['status'] ) : 0;
$f_priority = isset( $_POST['priority'] ) ? absint( $_POST['priority'] ) : 0;
$f_creator  = isset( $_POST['created_by'] ) ? absint( $_POST['created_by'] ) : 0;
$f_from     = isset( $_POST['due_from'] ) ? sanitize_text_field( wp_unslash( $_POST['due_from'] ) ) : '';
$f_to       = isset( $_POST['due_to'] ) ? sanitize_text_field( wp_unslash( $_POST['due_to'] ) ) : '';
$sort       = isset( $_POST['sort'] ) ? sanitize_key( wp_unslash( $_POST['sort'] ) ) : 'due';
$page_no    = isset( $_POST['page_no'] ) ? max( 1, absint( $_POST['page_no'] ) ) : 1;

// ---------- WHERE (shared by counts and list) ----------
$has_due = "(Task.end_date IS NOT NULL AND Task.end_date > '1000-01-01')";
$where   = array(
  $wpdb->prepare( 'FIND_IN_SET(%d, Task.users) > 0', $cu_id ),
  '(Task.is_archived = 0 OR Task.is_archived IS NULL)',
  '(proj.id IS NULL OR proj.is_archived = 0 OR proj.is_archived IS NULL)',
);
if ( $f_project ) {
  $where[] = $wpdb->prepare( 'Task.project = %d', $f_project );
}
if ( $f_status ) {
  $where[] = $wpdb->prepare( 'Task.status = %d', $f_status );
}
if ( $f_priority ) {
  $where[] = $wpdb->prepare( 'Task.priority = %d', $f_priority );
}
if ( $f_creator ) {
  $where[] = $wpdb->prepare( 'Task.created_by = %d', $f_creator );
}
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f_from ) ) {
  $where[] = $wpdb->prepare( "$has_due AND DATE(Task.end_date) >= %s", $f_from );
}
if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $f_to ) ) {
  $where[] = $wpdb->prepare( "$has_due AND DATE(Task.end_date) <= %s", $f_to );
}
if ( $search !== '' ) {
  $like = '%' . $wpdb->esc_like( $search ) . '%';
  $where[] = $wpdb->prepare(
    '(Task.task_name LIKE %s OR proj.project_name LIKE %s OR Task.id = %d)',
    $like,
    $like,
    absint( ltrim( $search, '#' ) )
  );
}
$where_sql = implode( ' AND ', $where );
$from_sql  = "FROM {$wpdb->prefix}wppm_task AS Task
  LEFT JOIN {$wpdb->prefix}wppm_project AS proj ON proj.id = Task.project";

// Tab conditions
$tab_sql = array(
  'all'       => '1=1',
  'today'     => $wpdb->prepare( "Task.status != %d AND $has_due AND DATE(Task.end_date) = %s", $wppm_mt_completed, $today ),
  'upcoming'  => $wpdb->prepare( "Task.status != %d AND $has_due AND DATE(Task.end_date) > %s", $wppm_mt_completed, $today ),
  'overdue'   => $wpdb->prepare( "Task.status != %d AND $has_due AND DATE(Task.end_date) < %s", $wppm_mt_completed, $today ),
  'completed' => $wpdb->prepare( 'Task.status = %d', $wppm_mt_completed ),
);

// ---------- Counts: one query for every tab ----------
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- every part is prepared above.
$counts_row = $wpdb->get_row(
  "SELECT COUNT(*) AS c_all,
    SUM(CASE WHEN {$tab_sql['today']} THEN 1 ELSE 0 END) AS c_today,
    SUM(CASE WHEN {$tab_sql['upcoming']} THEN 1 ELSE 0 END) AS c_upcoming,
    SUM(CASE WHEN {$tab_sql['overdue']} THEN 1 ELSE 0 END) AS c_overdue,
    SUM(CASE WHEN {$tab_sql['completed']} THEN 1 ELSE 0 END) AS c_completed
  $from_sql WHERE $where_sql"
);
$counts = array(
  'all'       => (int) ( $counts_row->c_all ?? 0 ),
  'today'     => (int) ( $counts_row->c_today ?? 0 ),
  'upcoming'  => (int) ( $counts_row->c_upcoming ?? 0 ),
  'overdue'   => (int) ( $counts_row->c_overdue ?? 0 ),
  'completed' => (int) ( $counts_row->c_completed ?? 0 ),
);
$total = $counts[ $tab ];
$pages = max( 1, (int) ceil( $total / $wppm_mt_per_page ) );
$page_no = min( $page_no, $pages );

// ---------- List ----------
// Direction from the column headers; each sort's natural order is "asc" (newest: latest first).
$dir     = ( isset( $_POST['dir'] ) && sanitize_key( wp_unslash( $_POST['dir'] ) ) === 'desc' ) ? 'DESC' : 'ASC';
$rev     = ( $dir === 'DESC' ) ? 'DESC' : 'ASC';
$order_sql = array(
  // Open tasks first, then by due date (no due date last).
  'due'      => "CASE WHEN Task.status = $wppm_mt_completed THEN 1 ELSE 0 END, CASE WHEN $has_due THEN 0 ELSE 1 END, Task.end_date $rev, Task.id DESC",
  'newest'   => 'Task.id ' . ( $dir === 'DESC' ? 'ASC' : 'DESC' ),
  'priority' => "CASE WHEN prio.id IS NULL THEN 1 ELSE 0 END, prio.load_order $rev, CASE WHEN $has_due THEN 0 ELSE 1 END, Task.end_date ASC",
  'name'     => "Task.task_name $rev, Task.id DESC",
  'project'  => "CASE WHEN proj.project_name IS NULL THEN 1 ELSE 0 END, proj.project_name $rev, Task.end_date ASC",
  'status'   => "CASE WHEN stat.id IS NULL THEN 1 ELSE 0 END, stat.load_order $rev, Task.end_date ASC",
);
if ( ! isset( $order_sql[ $sort ] ) ) {
  $sort = 'due';
}
// Completed tab: most recently due first reads better than oldest first.
$order = ( $tab === 'completed' && $sort === 'due' ) ? 'Task.end_date ' . ( $dir === 'DESC' ? 'ASC' : 'DESC' ) . ', Task.id DESC' : $order_sql[ $sort ];
$offset = ( $page_no - 1 ) * $wppm_mt_per_page;
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- every part is prepared above.
$tasks = $wpdb->get_results(
  "SELECT Task.id, Task.task_name, Task.project, Task.status, Task.priority, Task.start_date, Task.end_date,
      Task.created_by, Task.parent_task_id, proj.project_name
    $from_sql
    LEFT JOIN {$wpdb->prefix}wppm_task_priorities AS prio ON prio.id = Task.priority
    LEFT JOIN {$wpdb->prefix}wppm_task_statuses AS stat ON stat.id = Task.status
    WHERE $where_sql AND {$tab_sql[ $tab ]}
    ORDER BY $order
    LIMIT $offset, $wppm_mt_per_page"
);

$statuses   = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_task_statuses", OBJECT_K );
$priorities = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_task_priorities", OBJECT_K );

// Parent task names for subtasks on this page (one query).
$parent_names = array();
$parent_ids   = array_unique( array_filter( array_map( function ( $t ) { return absint( $t->parent_task_id ); }, $tasks ) ) );
if ( $parent_ids ) {
  $parent_names = $wpdb->get_results( "SELECT id, task_name FROM {$wpdb->prefix}wppm_task WHERE id IN (" . implode( ',', $parent_ids ) . ')', OBJECT_K );
}

// Same palette + hash as the project/task lists, so a project keeps its color everywhere.
$palette = array( '#eef2ff|#4f46e5', '#fce7f3|#db2777', '#dcfce7|#16a34a', '#fef3c7|#d97706', '#e0f2fe|#0284c7', '#f3e8ff|#9333ea', '#ffe4e6|#e11d48', '#e2e8f0|#475569' );

ob_start();
if ( empty( $tasks ) ) {
  $empty = array(
    'all'       => array( 'dashicons-yes-alt', __( 'No tasks assigned to you', 'taskbuilder' ), __( 'When someone assigns you a task, it will show up here.', 'taskbuilder' ) ),
    'today'     => array( 'dashicons-coffee', __( 'Nothing due today', 'taskbuilder' ), __( 'Enjoy the breathing room, or get ahead on upcoming work.', 'taskbuilder' ) ),
    'upcoming'  => array( 'dashicons-calendar-alt', __( 'No upcoming tasks', 'taskbuilder' ), __( 'Tasks with a future due date will appear here.', 'taskbuilder' ) ),
    'overdue'   => array( 'dashicons-awards', __( 'You are all caught up', 'taskbuilder' ), __( 'No overdue tasks. Nice work!', 'taskbuilder' ) ),
    'completed' => array( 'dashicons-flag', __( 'No completed tasks yet', 'taskbuilder' ), __( 'Tasks you finish will be listed here.', 'taskbuilder' ) ),
  );
  $filtered = ( $search !== '' || $f_project || $f_status || $f_priority || $f_creator || $f_from || $f_to );
  list( $icon, $title, $text ) = $filtered
    ? array( 'dashicons-search', __( 'No tasks match your filters', 'taskbuilder' ), __( 'Try a different search or clear the filters.', 'taskbuilder' ) )
    : $empty[ $tab ];
  ?>
  <div class="wppm-mt-empty">
    <span class="wppm-mt-empty-icon"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></span>
    <h3><?php echo esc_html( $title ); ?></h3>
    <p><?php echo esc_html( $text ); ?></p>
    <?php if ( $filtered ) : ?>
      <button type="button" class="wppm-mt-btn-ghost" data-mt-clear><?php esc_html_e( 'Clear filters', 'taskbuilder' ); ?></button>
    <?php endif; ?>
  </div>
  <?php
} else {
  // Rows open the frontend Tasks page when the list is shown on the frontend ([wppm_my_tasks])
  // and that page is set; wp-admin keeps the admin task screen.
  $wppm_mt_page_settings = get_option( 'wppm-page-settings' );
  $wppm_mt_front_tasks   = WPPM_Functions::wppm_is_frontend_request() && ! empty( $wppm_mt_page_settings['task-url-page'] );
  foreach ( $tasks as $task ) {
    $tid     = absint( $task->id );
    $status  = $statuses[ $task->status ] ?? null;
    $prio    = ! empty( $task->priority ) ? ( $priorities[ $task->priority ] ?? null ) : null;
    $is_done = ( (int) $task->status === $wppm_mt_completed );
    $url     = $wppm_mt_front_tasks ? $wppmfunction->get_task_url( $tid, 1 ) : admin_url( 'admin.php?page=wppm-tasks&task_id=' . $tid );

    // Due date: short date + a human hint (Today / Tomorrow / N days overdue / in N days).
    $due_html = '<span class="wppm-mt-muted">' . esc_html__( 'No due date', 'taskbuilder' ) . '</span>';
    $due_cls  = '';
    if ( ! empty( $task->end_date ) && $task->end_date > '1000-01-01' ) {
      $due_day  = substr( $task->end_date, 0, 10 );
      $due_ts   = strtotime( $due_day );
      $fmt      = ( substr( $due_day, 0, 4 ) === substr( $today, 0, 4 ) ) ? 'M j' : 'M j, Y';
      $days     = (int) round( ( $due_ts - strtotime( $today ) ) / DAY_IN_SECONDS );
      if ( $is_done ) {
        $hint = '';
        $due_cls = 'is-done';
      } elseif ( $days === 0 ) {
        $hint = __( 'Today', 'taskbuilder' );
        $due_cls = 'is-today';
      } elseif ( $days === 1 ) {
        $hint = __( 'Tomorrow', 'taskbuilder' );
        $due_cls = 'is-soon';
      } elseif ( $days < 0 ) {
        /* translators: %d: number of days */
        $hint = sprintf( _n( '%d day overdue', '%d days overdue', abs( $days ), 'taskbuilder' ), abs( $days ) );
        $due_cls = 'is-overdue';
      } else {
        /* translators: %d: number of days */
        $hint = sprintf( _n( 'in %d day', 'in %d days', $days, 'taskbuilder' ), $days );
        $due_cls = $days <= 3 ? 'is-soon' : '';
      }
      $due_html = '<span class="wppm-mt-due-date"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>' . esc_html( date_i18n( $fmt, $due_ts ) ) . '</span>'
        . ( $hint !== '' ? '<span class="wppm-mt-due-hint">' . esc_html( $hint ) . '</span>' : '' );
    }

    $proj_name = $task->project_name;
    if ( $proj_name ) {
      list( $av_bg, $av_fg ) = explode( '|', $palette[ abs( crc32( $proj_name . absint( $task->project ) ) ) % count( $palette ) ] );
      $av_letter = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( trim( $proj_name ), 0, 1 ) ) : strtoupper( substr( trim( $proj_name ), 0, 1 ) );
    }
    ?>
    <?php /* The task-name link stretches over the whole row (CSS), so the row opens the task and
             middle-click still works; the checkbox sits above that link. */ ?>
    <div class="wppm-mt-row<?php echo $is_done ? ' is-done' : ''; ?><?php echo $due_cls === 'is-overdue' ? ' is-overdue' : ''; ?>" role="row" data-task-id="<?php echo esc_attr( $tid ); ?>">
      <span class="wppm-mt-cell wppm-mt-sel">
        <input type="checkbox" class="wppm-mt-checkbox" data-mt-select value="<?php echo esc_attr( $tid ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: task name */ __( 'Select %s', 'taskbuilder' ), $task->task_name ) ); ?>">
      </span>
      <span class="wppm-mt-cell wppm-mt-task">
        <span class="wppm-mt-task-text">
          <a class="wppm-mt-task-name wppm-mt-row-link" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $task->task_name ); ?></a>
          <span class="wppm-mt-task-meta">
            <span>#<?php echo esc_html( $tid ); ?></span>
            <?php if ( $proj_name ) : ?>
              <span class="wppm-mt-meta-proj"><?php echo esc_html( $proj_name ); ?></span>
            <?php endif; ?>
            <?php if ( ! empty( $task->parent_task_id ) && isset( $parent_names[ $task->parent_task_id ] ) ) : ?>
              <span class="wppm-mt-sub" title="<?php esc_attr_e( 'Subtask of', 'taskbuilder' ); ?>"><span class="dashicons dashicons-editor-break"></span><?php echo esc_html( $parent_names[ $task->parent_task_id ]->task_name ); ?></span>
            <?php endif; ?>
          </span>
        </span>
      </span>
      <span class="wppm-mt-cell wppm-mt-project" data-label="<?php esc_attr_e( 'Project', 'taskbuilder' ); ?>">
        <?php if ( $proj_name ) : ?>
          <span class="wppm-mt-proj-avatar" style="background-color:<?php echo esc_attr( $av_bg ); ?>;color:<?php echo esc_attr( $av_fg ); ?>"><?php echo esc_html( $av_letter ); ?></span>
          <span class="wppm-mt-proj-name"><?php echo esc_html( $proj_name ); ?></span>
        <?php else : ?>
          <span class="wppm-mt-muted">&mdash;</span>
        <?php endif; ?>
      </span>
      <span class="wppm-mt-cell wppm-mt-status" data-label="<?php esc_attr_e( 'Status', 'taskbuilder' ); ?>">
        <?php if ( $status ) : ?>
          <span class="wppm-mt-pill" style="background-color:<?php echo esc_attr( $status->bg_color ); ?>;color:<?php echo esc_attr( $status->color ); ?>"><span class="wppm-mt-dot"></span><?php echo esc_html( $status->name ); ?></span>
        <?php else : ?>
          <span class="wppm-mt-muted">&mdash;</span>
        <?php endif; ?>
      </span>
      <span class="wppm-mt-cell wppm-mt-priority" data-label="<?php esc_attr_e( 'Priority', 'taskbuilder' ); ?>">
        <?php if ( $prio ) : ?>
          <span class="wppm-mt-pill" style="background-color:<?php echo esc_attr( $prio->bg_color ); ?>;color:<?php echo esc_attr( $prio->color ); ?>"><span class="dashicons dashicons-flag"></span><?php echo esc_html( $prio->name ); ?></span>
        <?php else : ?>
          <span class="wppm-mt-muted">&mdash;</span>
        <?php endif; ?>
      </span>
      <span class="wppm-mt-cell wppm-mt-due <?php echo esc_attr( $due_cls ); ?>" data-label="<?php esc_attr_e( 'Due', 'taskbuilder' ); ?>"><?php echo $due_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></span>
      <span class="wppm-mt-cell wppm-mt-go" aria-hidden="true"><span class="dashicons dashicons-arrow-right-alt2"></span></span>
    </div>
    <?php
  }
}
$rows_html = ob_get_clean();

wp_send_json_success( array(
  'counts'  => $counts,
  'html'    => $rows_html,
  'total'   => $total,
  'page_no' => $page_no,
  'pages'   => $pages,
  'from'    => $total ? $offset + 1 : 0,
  'to'      => $offset + count( $tasks ),
) );
