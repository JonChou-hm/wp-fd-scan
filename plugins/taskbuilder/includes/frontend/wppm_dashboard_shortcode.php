<?php
/**
 * [wppm_dashboard] — frontend Dashboard (e.g. /dashboard/).
 *
 * Project statistics, My Tasks (open tasks assigned to the current user), Recent Projects and
 * quick links. Server-rendered; links go to the frontend Projects / Tasks pages chosen in
 * Settings > Page Settings (WPPM_Functions::get_project_url() / get_task_url()).
 * Visibility follows the admin dashboard: admins see every project, other users the projects
 * they belong to or created, plus public projects.
 * Logged-out visitors get the plugin's sign-in form.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction, $current_user;

wp_enqueue_style( 'wppm-bootstrap-css' );
wp_enqueue_style( 'wppm-admin-css' );
wp_enqueue_style( 'wppm-frontend-dashboard-css' );
wp_enqueue_script( 'jquery' );

// ---------- Logged out: same sign-in form as the Projects / Tasks shortcodes ----------
if ( ! is_user_logged_in() ) {
  wp_enqueue_script( 'wppm-public' );
  ?>
  <div class="wppm_bootstrap wppm-fd wppm-fd-signin">
    <div id="wppm_project_container"></div>
  </div>
  <?php
  add_action( 'wp_footer', function () { ?>
    <script>jQuery(function(){ if (typeof wppm_sign_in === 'function') { wppm_sign_in(); } });</script>
  <?php }, 99 );
  return;
}

$cu       = absint( $current_user->ID );
$cap      = get_user_meta( $cu, 'wppm_capability', true );
$is_admin = ( $current_user->has_cap( 'manage_options' ) || $cap === 'wppm_admin' ) ? 1 : 0;
$today    = wp_date( 'Y-m-d' );
$has_due  = "(Task.end_date IS NOT NULL AND Task.end_date > '1000-01-01')";
$pages    = get_option( 'wppm-page-settings' );
$proj_page = ! empty( $pages['project-url-page'] ) ? absint( $pages['project-url-page'] ) : 0;
$task_page = ! empty( $pages['task-url-page'] ) ? absint( $pages['task-url-page'] ) : 0;

// Links: the frontend page when one is set, else the admin screen for users who can open it.
$can_admin = current_user_can( 'read' ) && ( $is_admin || $cap === 'wppm_manager' || current_user_can( 'edit_posts' ) );
$project_link = function ( $id ) use ( $wppmfunction, $proj_page, $can_admin ) {
  if ( $proj_page ) { return $wppmfunction->get_project_url( $id, 1 ); }
  return $can_admin ? admin_url( 'admin.php?page=wppm-projects&id=' . absint( $id ) ) : '';
};
$task_link = function ( $id ) use ( $wppmfunction, $task_page, $can_admin ) {
  if ( $task_page ) { return $wppmfunction->get_task_url( $id, 1 ); }
  return $can_admin ? admin_url( 'admin.php?page=wppm-tasks&task_id=' . absint( $id ) ) : '';
};

// ---------- Projects the user can see ----------
$proj_where = $wpdb->prepare(
  "(p.is_archived = 0 OR p.is_archived IS NULL)
   AND ( %d = 1 OR FIND_IN_SET(%d, p.users) > 0 OR p.created_by = %d OR pm.meta_value = '1' )",
  $is_admin, $cu, $cu
);
$proj_from = "FROM {$wpdb->prefix}wppm_project p
  LEFT JOIN {$wpdb->prefix}wppm_project_meta pm ON pm.project_id = p.id AND pm.meta_key = 'public_project'";
$proj_where = apply_filters( 'wppm_frontend_dashboard_projects_where', $proj_where, $cu );

// Projects by status (for the statistics card)
$by_status = $wpdb->get_results(
  "SELECT s.id, s.name, s.color, s.bg_color, COUNT(DISTINCT p.id) AS total
   FROM {$wpdb->prefix}wppm_project_statuses s
   LEFT JOIN (SELECT DISTINCT p.id, p.status $proj_from WHERE $proj_where) p ON p.status = s.id
   GROUP BY s.id ORDER BY s.load_order ASC"
);
$projects_total  = 0;
$projects_active = 0;
foreach ( (array) $by_status as $row ) {
  $projects_total += (int) $row->total;
  if ( (int) $row->id !== 4 ) { $projects_active += (int) $row->total; }
}

// ---------- My tasks: open tasks assigned to the user (same rule as the My Tasks page) ----------
$my_where = $wpdb->prepare(
  "FIND_IN_SET(%d, Task.users) > 0
   AND (Task.is_archived = 0 OR Task.is_archived IS NULL)
   AND (mp.id IS NULL OR mp.is_archived = 0 OR mp.is_archived IS NULL)",
  $cu
);
$my_from = "FROM {$wpdb->prefix}wppm_task Task
  LEFT JOIN {$wpdb->prefix}wppm_project mp ON mp.id = Task.project";
$my_counts = $wpdb->get_row( $wpdb->prepare(
  "SELECT
     SUM(CASE WHEN Task.status != 4 THEN 1 ELSE 0 END) AS open_tasks,
     SUM(CASE WHEN Task.status != 4 AND $has_due AND DATE(Task.end_date) = %s THEN 1 ELSE 0 END) AS due_today,
     SUM(CASE WHEN Task.status != 4 AND $has_due AND DATE(Task.end_date) < %s THEN 1 ELSE 0 END) AS overdue,
     SUM(CASE WHEN Task.status = 4 THEN 1 ELSE 0 END) AS completed
   $my_from WHERE $my_where",
  $today, $today
) );
$my_tasks = $wpdb->get_results(
  "SELECT Task.id, Task.task_name, Task.end_date, Task.status, Task.project,
          mp.project_name, st.name AS status_name, st.color AS status_color, st.bg_color AS status_bg
   $my_from
   LEFT JOIN {$wpdb->prefix}wppm_task_statuses st ON st.id = Task.status
   WHERE $my_where AND Task.status != 4
   ORDER BY CASE WHEN $has_due THEN 0 ELSE 1 END, Task.end_date ASC, Task.id DESC
   LIMIT " . (int) apply_filters( 'wppm_frontend_dashboard_my_tasks_limit', 6 )
);

// ---------- Recent projects with progress ----------
$recent = $wpdb->get_results(
  "SELECT DISTINCT p.id, p.project_name, p.status, p.end_date, p.date_created,
          ps.name AS status_name, ps.color AS status_color, ps.bg_color AS status_bg,
          (SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task t WHERE t.project = p.id AND (t.parent_task_id = 0 OR t.parent_task_id IS NULL) AND t.is_archived = 0) AS task_total,
          (SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task t WHERE t.project = p.id AND (t.parent_task_id = 0 OR t.parent_task_id IS NULL) AND t.is_archived = 0 AND t.status = 4) AS task_done
   $proj_from
   LEFT JOIN {$wpdb->prefix}wppm_project_statuses ps ON ps.id = p.status
   WHERE $proj_where
   ORDER BY p.id DESC
   LIMIT " . (int) apply_filters( 'wppm_frontend_dashboard_recent_projects_limit', 5 )
);

// ---------- Quick links ----------
$quick_links = array();
if ( $proj_page ) {
  $quick_links[] = array( 'url' => get_permalink( $proj_page ), 'icon' => 'dashicons-portfolio', 'label' => __( 'Projects', 'taskbuilder' ), 'hint' => __( 'Browse and open projects', 'taskbuilder' ) );
}
if ( $task_page ) {
  $quick_links[] = array( 'url' => get_permalink( $task_page ), 'icon' => 'dashicons-list-view', 'label' => __( 'Tasks', 'taskbuilder' ), 'hint' => __( 'Find and update tasks', 'taskbuilder' ) );
}
// My Tasks: the frontend My Tasks page when set (everyone), else wp-admin > My Tasks (admin users only)
$my_tasks_page = ! empty( $pages['my-tasks-url-page'] ) && get_post_status( $pages['my-tasks-url-page'] ) === 'publish' ? absint( $pages['my-tasks-url-page'] ) : 0;
$my_tasks_url  = $my_tasks_page ? get_permalink( $my_tasks_page ) : ( $can_admin ? admin_url( 'admin.php?page=wppm-my-tasks' ) : '' );
if ( $my_tasks_url ) {
  $quick_links[] = array( 'url' => $my_tasks_url, 'icon' => 'dashicons-yes-alt', 'label' => __( 'My Tasks', 'taskbuilder' ), 'hint' => __( 'Everything assigned to you', 'taskbuilder' ) );
}
if ( $can_admin ) {
  $quick_links[] = array( 'url' => admin_url( 'admin.php?page=wppm-dashboard' ), 'icon' => 'dashicons-dashboard', 'label' => __( 'Admin dashboard', 'taskbuilder' ), 'hint' => __( 'Workload, charts and settings', 'taskbuilder' ) );
}
$quick_links = apply_filters( 'wppm_frontend_dashboard_quick_links', $quick_links, $cu );

$hour     = (int) wp_date( 'G' );
$greeting = $hour < 12 ? __( 'Good morning', 'taskbuilder' ) : ( $hour < 17 ? __( 'Good afternoon', 'taskbuilder' ) : __( 'Good evening', 'taskbuilder' ) );
$due_label = function ( $raw, $done = false ) use ( $today ) {
  if ( empty( $raw ) || strpos( (string) $raw, '0000-00-00' ) === 0 ) {
    return '<span class="wppm-fd-muted">&mdash;</span>';
  }
  $ts    = strtotime( $raw );
  $shown = wp_date( wp_date( 'Y', $ts ) === wp_date( 'Y' ) ? 'M j' : 'M j, Y', $ts );
  $day   = substr( $raw, 0, 10 );
  if ( ! $done && $day < $today ) {
    return '<span class="wppm-fd-due is-overdue" title="' . esc_attr__( 'Overdue', 'taskbuilder' ) . '">' . esc_html( $shown ) . '</span>';
  }
  if ( ! $done && $day === $today ) {
    return '<span class="wppm-fd-due is-today">' . esc_html__( 'Today', 'taskbuilder' ) . '</span>';
  }
  return '<span class="wppm-fd-due">' . esc_html( $shown ) . '</span>';
};
// Stat tiles link to the matching list: Projects page, My Tasks tabs (All / Today / Overdue).
$my_tasks_tab = function ( $tab ) use ( $my_tasks_url ) { return $my_tasks_url ? add_query_arg( 'tab', $tab, $my_tasks_url ) : ''; };
$stats = array(
  array( 'value' => $projects_active, 'label' => __( 'Active projects', 'taskbuilder' ), 'icon' => 'dashicons-portfolio', 'tone' => 'indigo', 'url' => $proj_page ? get_permalink( $proj_page ) : '' ),
  array( 'value' => (int) ( $my_counts->open_tasks ?? 0 ), 'label' => __( 'My open tasks', 'taskbuilder' ), 'icon' => 'dashicons-list-view', 'tone' => 'sky', 'url' => $my_tasks_tab( 'all' ) ),
  array( 'value' => (int) ( $my_counts->due_today ?? 0 ), 'label' => __( 'Due today', 'taskbuilder' ), 'icon' => 'dashicons-calendar-alt', 'tone' => 'amber', 'url' => $my_tasks_tab( 'today' ) ),
  array( 'value' => (int) ( $my_counts->overdue ?? 0 ), 'label' => __( 'Overdue', 'taskbuilder' ), 'icon' => 'dashicons-clock', 'tone' => 'rose', 'url' => $my_tasks_tab( 'overdue' ) ),
);
?>
<div class="wppm-fd-wrap"><div class="wppm-fd" id="wppm_frontend_dashboard">
  <header class="wppm-fd-header">
    <span class="wppm-fd-date"><?php echo esc_html( wp_date( 'l, j F Y' ) ); ?></span>
    <h2 class="wppm-fd-title"><?php echo esc_html( $greeting . ', ' . $current_user->display_name ); ?></h2>
    <p class="wppm-fd-subtitle"><?php esc_html_e( 'Here is what is happening across your projects today.', 'taskbuilder' ); ?></p>
  </header>

  <?php if ( ! empty( $quick_links ) ) : ?>
  <nav class="wppm-fd-quick" aria-label="<?php esc_attr_e( 'Quick links', 'taskbuilder' ); ?>">
    <?php foreach ( $quick_links as $i => $ql ) : ?>
      <a class="wppm-fd-quick-item<?php echo 0 === $i ? ' is-primary' : ''; ?>" href="<?php echo esc_url( $ql['url'] ); ?>">
        <span class="wppm-fd-quick-icon dashicons <?php echo esc_attr( $ql['icon'] ); ?>" aria-hidden="true"></span>
        <span class="wppm-fd-quick-text">
          <span class="wppm-fd-quick-label"><?php echo esc_html( $ql['label'] ); ?></span>
          <?php if ( ! empty( $ql['hint'] ) ) : ?><span class="wppm-fd-quick-hint"><?php echo esc_html( $ql['hint'] ); ?></span><?php endif; ?>
        </span>
        <span class="wppm-fd-quick-go dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
      </a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <section class="wppm-fd-stats" aria-label="<?php esc_attr_e( 'Statistics', 'taskbuilder' ); ?>">
    <?php foreach ( $stats as $st ) :
      $tag = ! empty( $st['url'] ) ? 'a' : 'div'; ?>
      <<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput -- 'a' or 'div' ?> class="wppm-fd-stat is-<?php echo esc_attr( $st['tone'] ); ?><?php echo ( 'rose' === $st['tone'] && $st['value'] > 0 ) ? ' has-alert' : ''; ?><?php echo 'a' === $tag ? ' is-link' : ''; ?>"<?php if ( 'a' === $tag ) : ?> href="<?php echo esc_url( $st['url'] ); ?>"<?php endif; ?>>
        <span class="wppm-fd-stat-icon dashicons <?php echo esc_attr( $st['icon'] ); ?>" aria-hidden="true"></span>
        <span class="wppm-fd-stat-body">
          <span class="wppm-fd-stat-value"><?php echo esc_html( number_format_i18n( $st['value'] ) ); ?></span>
          <span class="wppm-fd-stat-label"><?php echo esc_html( $st['label'] ); ?></span>
        </span>
        <?php if ( 'a' === $tag ) : ?><span class="wppm-fd-stat-go dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span><?php endif; ?>
      </<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput -- 'a' or 'div' ?>>
    <?php endforeach; ?>
  </section>

  <div class="wppm-fd-grid">
    <section class="wppm-fd-card wppm-fd-mytasks">
      <div class="wppm-fd-card-head">
        <h3><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'My Tasks', 'taskbuilder' ); ?></h3>
        <?php $my_tasks_all = $my_tasks_url ? add_query_arg( 'tab', 'all', $my_tasks_url ) : ( $task_page ? get_permalink( $task_page ) : '' ); ?>
        <?php if ( $my_tasks_all ) : ?><a class="wppm-fd-viewall" href="<?php echo esc_url( $my_tasks_all ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View all', 'taskbuilder' ); ?></a><?php endif; ?>
      </div>
      <?php if ( empty( $my_tasks ) ) : ?>
        <p class="wppm-fd-empty"><span class="dashicons dashicons-smiley" aria-hidden="true"></span><?php esc_html_e( 'No open tasks assigned to you.', 'taskbuilder' ); ?></p>
      <?php else : ?>
        <ul class="wppm-fd-list">
          <?php foreach ( $my_tasks as $t ) : $url = $task_link( $t->id ); ?>
            <li class="wppm-fd-row" style="--fd-accent:<?php echo esc_attr( $t->status_bg ? $t->status_bg : '#cbd5e1' ); ?>">
              <span class="wppm-fd-row-main">
                <?php if ( $url ) : ?><a class="wppm-fd-row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $t->task_name ); ?></a>
                <?php else : ?><span class="wppm-fd-row-title"><?php echo esc_html( $t->task_name ); ?></span><?php endif; ?>
                <span class="wppm-fd-row-sub"><?php echo esc_html( $t->project_name ? $t->project_name : '' ); ?></span>
              </span>
              <span class="wppm-fd-badge" style="background-color:<?php echo esc_attr( $t->status_bg ? $t->status_bg : '#f1f5f9' ); ?>;color:<?php echo esc_attr( $t->status_color ? $t->status_color : '#334155' ); ?>"><?php echo esc_html( $t->status_name ? $t->status_name : __( 'No status', 'taskbuilder' ) ); ?></span>
              <?php echo $due_label( $t->end_date ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $due_label ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="wppm-fd-card wppm-fd-projstats">
      <div class="wppm-fd-card-head">
        <h3><span class="dashicons dashicons-chart-bar" aria-hidden="true"></span><?php esc_html_e( 'Project statistics', 'taskbuilder' ); ?></h3>
        <span class="wppm-fd-count"><?php
          /* translators: %d: number of projects */
          echo esc_html( sprintf( _n( '%d project', '%d projects', $projects_total, 'taskbuilder' ), $projects_total ) );
        ?></span>
      </div>
      <?php if ( $projects_total > 0 ) : ?>
        <div class="wppm-fd-bar" role="img" aria-label="<?php esc_attr_e( 'Projects by status', 'taskbuilder' ); ?>">
          <?php foreach ( $by_status as $row ) : if ( (int) $row->total < 1 ) { continue; } ?>
            <span style="flex:<?php echo (int) $row->total; ?> 1 0;background-color:<?php echo esc_attr( $row->bg_color ); ?>" title="<?php echo esc_attr( $row->name . ': ' . $row->total ); ?>"></span>
          <?php endforeach; ?>
        </div>
        <ul class="wppm-fd-legend">
          <?php foreach ( $by_status as $row ) : ?>
            <li><span class="wppm-fd-dot" style="background-color:<?php echo esc_attr( $row->bg_color ); ?>"></span><span class="wppm-fd-legend-name"><?php echo esc_html( $row->name ); ?></span><span class="wppm-fd-legend-num"><?php echo esc_html( number_format_i18n( (int) $row->total ) ); ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php else : ?>
        <p class="wppm-fd-empty"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php esc_html_e( 'No projects yet.', 'taskbuilder' ); ?></p>
      <?php endif; ?>
    </section>
  </div>

  <section class="wppm-fd-card wppm-fd-recent">
    <div class="wppm-fd-card-head">
      <h3><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php esc_html_e( 'Recent Projects', 'taskbuilder' ); ?></h3>
      <?php if ( $proj_page ) : ?><a class="wppm-fd-viewall" href="<?php echo esc_url( get_permalink( $proj_page ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View all', 'taskbuilder' ); ?></a><?php endif; ?>
    </div>
    <?php if ( empty( $recent ) ) : ?>
      <p class="wppm-fd-empty"><span class="dashicons dashicons-portfolio" aria-hidden="true"></span><?php esc_html_e( 'No projects yet.', 'taskbuilder' ); ?></p>
    <?php else : ?>
      <ul class="wppm-fd-projects">
        <?php foreach ( $recent as $p ) :
          $url     = $project_link( $p->id );
          $total   = (int) $p->task_total;
          $percent = $total > 0 ? (int) round( (int) $p->task_done / $total * 100 ) : 0;
          ?>
          <li class="wppm-fd-project">
            <span class="wppm-fd-project-main">
              <?php if ( $url ) : ?><a class="wppm-fd-row-title" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $p->project_name ); ?></a>
              <?php else : ?><span class="wppm-fd-row-title"><?php echo esc_html( $p->project_name ); ?></span><?php endif; ?>
              <span class="wppm-fd-row-sub"><?php
                /* translators: 1: completed tasks, 2: all tasks */
                echo esc_html( sprintf( __( '%1$d of %2$d tasks done', 'taskbuilder' ), (int) $p->task_done, $total ) );
              ?></span>
            </span>
            <span class="wppm-fd-progress" title="<?php echo esc_attr( $percent . '%' ); ?>"><span style="width:<?php echo (int) $percent; ?>%"></span></span>
            <span class="wppm-fd-percent"><?php echo esc_html( $percent ); ?>%</span>
            <span class="wppm-fd-badge" style="background-color:<?php echo esc_attr( $p->status_bg ? $p->status_bg : '#f1f5f9' ); ?>;color:<?php echo esc_attr( $p->status_color ? $p->status_color : '#334155' ); ?>"><?php echo esc_html( $p->status_name ? $p->status_name : __( 'No status', 'taskbuilder' ) ); ?></span>
            <?php echo $due_label( $p->end_date, (int) $p->status === 4 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $due_label ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div></div>
