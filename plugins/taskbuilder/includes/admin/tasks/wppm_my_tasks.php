<?php
/**
 * My Tasks page (admin.php?page=wppm-my-tasks): the current user's personal workload.
 * Only tasks assigned to the current user. The list itself is loaded over AJAX
 * (wppm_get_my_tasks.php) so tabs, filters, search and paging stay fast.
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb, $wppmfunction, $current_user;
$cu_id = absint( $current_user->ID );

// Filter options, limited to what actually appears in this user's tasks.
$mine = $wpdb->prepare( 'FIND_IN_SET(%d, Task.users) > 0 AND (Task.is_archived = 0 OR Task.is_archived IS NULL)', $cu_id );
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $mine is prepared above.
$wppm_mt_projects = $wpdb->get_results(
  "SELECT DISTINCT proj.id, proj.project_name
    FROM {$wpdb->prefix}wppm_task AS Task
    INNER JOIN {$wpdb->prefix}wppm_project AS proj ON proj.id = Task.project
    WHERE $mine AND (proj.is_archived = 0 OR proj.is_archived IS NULL)
    ORDER BY proj.project_name ASC"
);
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $mine is prepared above.
$wppm_mt_creator_ids = $wpdb->get_col( "SELECT DISTINCT Task.created_by FROM {$wpdb->prefix}wppm_task AS Task WHERE $mine AND Task.created_by > 0" );
$wppm_mt_creators = array();
if ( $wppm_mt_creator_ids ) {
  $wppm_mt_creators = get_users( array(
    'include' => array_map( 'absint', $wppm_mt_creator_ids ),
    'orderby' => 'display_name',
    'order'   => 'ASC',
    'fields'  => array( 'ID', 'display_name' ),
  ) );
}
$wppm_mt_statuses   = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}wppm_task_statuses ORDER BY load_order ASC" );
$wppm_mt_priorities = $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}wppm_task_priorities ORDER BY load_order ASC" );

$wppm_mt_tabs = array(
  'all'       => array( __( 'All', 'taskbuilder' ), 'dashicons-list-view', 'indigo' ),
  'today'     => array( __( 'Today', 'taskbuilder' ), 'dashicons-star-empty', 'amber' ),
  'upcoming'  => array( __( 'Upcoming', 'taskbuilder' ), 'dashicons-calendar-alt', 'sky' ),
  'overdue'   => array( __( 'Overdue', 'taskbuilder' ), 'dashicons-warning', 'red' ),
  'completed' => array( __( 'Completed', 'taskbuilder' ), 'dashicons-yes-alt', 'green' ),
);
// Column headers: label => sort key (wppm_get_my_tasks.php)
$wppm_mt_cols = array(
  'name'     => __( 'Task', 'taskbuilder' ),
  'project'  => __( 'Project', 'taskbuilder' ),
  'status'   => __( 'Status', 'taskbuilder' ),
  'priority' => __( 'Priority', 'taskbuilder' ),
  'due'      => __( 'Due date', 'taskbuilder' ),
);
$wppm_mt_hour = (int) wp_date( 'G' );
if ( $wppm_mt_hour < 12 ) {
  $wppm_mt_greeting = __( 'Good morning', 'taskbuilder' );
} elseif ( $wppm_mt_hour < 18 ) {
  $wppm_mt_greeting = __( 'Good afternoon', 'taskbuilder' );
} else {
  $wppm_mt_greeting = __( 'Good evening', 'taskbuilder' );
}

// wp-admin header bar only; the [wppm_my_tasks] shortcode reuses this template on the frontend.
if ( is_admin() ) echo wp_kses_post( ! empty( $wppmfunction->wppm_load_setting_header_html() ) ? $wppmfunction->wppm_load_setting_header_html() : '' );
?>
<div class="wppm-mt" id="wppm-my-tasks" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wppm_my_tasks' ) ); ?>">

  <header class="wppm-mt-head">
    <div class="wppm-mt-head-text">
      <h1 class="wppm-mt-title"><?php esc_html_e( 'My Tasks', 'taskbuilder' ); ?></h1>
      <p class="wppm-mt-subtitle" id="wppm_mt_greeting">
        <?php
        /* translators: 1: greeting, 2: user's display name */
        echo esc_html( sprintf( __( '%1$s, %2$s. Here is everything assigned to you.', 'taskbuilder' ), $wppm_mt_greeting, $current_user->display_name ) );
        ?>
      </p>
      <script>
      // Re-pick the greeting by the viewer's own clock (browser timezone); the server-rendered text is the fallback.
      (function(){
        var el = document.getElementById('wppm_mt_greeting');
        if (!el) { return; }
        var h = new Date().getHours();
        var greeting = h < 12 ? <?php echo wp_json_encode( __( 'Good morning', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>
          : ( h < 18 ? <?php echo wp_json_encode( __( 'Good afternoon', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>
          : <?php echo wp_json_encode( __( 'Good evening', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?> );
        /* translators: 1: greeting, 2: user's display name */
        var text = <?php echo wp_json_encode( __( '%1$s, %2$s. Here is everything assigned to you.', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
        var name = <?php echo wp_json_encode( $current_user->display_name, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
        el.textContent = text.replace( '%1$s', function(){ return greeting; } ).replace( '%2$s', function(){ return name; } );
      })();
      </script>
    </div>
    <span class="wppm-mt-date"><span class="dashicons dashicons-calendar"></span><?php echo esc_html( date_i18n( 'l, F j' ) ); ?></span>
  </header>

  <!-- Summary cards: click one to open that tab -->
  <div class="wppm-mt-stats" role="list">
    <button type="button" class="wppm-mt-stat is-indigo" data-mt-tab="all" role="listitem">
      <span class="wppm-mt-stat-icon tone-indigo"><span class="dashicons dashicons-list-view"></span></span>
      <span class="wppm-mt-stat-body"><span class="wppm-mt-stat-num" data-mt-count="all">&ndash;</span><span class="wppm-mt-stat-label"><?php esc_html_e( 'Total', 'taskbuilder' ); ?></span></span>
    </button>
    <button type="button" class="wppm-mt-stat is-amber" data-mt-tab="today" role="listitem">
      <span class="wppm-mt-stat-icon tone-amber"><span class="dashicons dashicons-star-filled"></span></span>
      <span class="wppm-mt-stat-body"><span class="wppm-mt-stat-num" data-mt-count="today">&ndash;</span><span class="wppm-mt-stat-label"><?php esc_html_e( 'Due today', 'taskbuilder' ); ?></span></span>
    </button>
    <button type="button" class="wppm-mt-stat is-red" data-mt-tab="overdue" role="listitem">
      <span class="wppm-mt-stat-icon tone-red"><span class="dashicons dashicons-warning"></span></span>
      <span class="wppm-mt-stat-body"><span class="wppm-mt-stat-num" data-mt-count="overdue">&ndash;</span><span class="wppm-mt-stat-label"><?php esc_html_e( 'Overdue', 'taskbuilder' ); ?></span></span>
    </button>
    <button type="button" class="wppm-mt-stat is-sky" data-mt-tab="upcoming" role="listitem">
      <span class="wppm-mt-stat-icon tone-sky"><span class="dashicons dashicons-calendar-alt"></span></span>
      <span class="wppm-mt-stat-body"><span class="wppm-mt-stat-num" data-mt-count="upcoming">&ndash;</span><span class="wppm-mt-stat-label"><?php esc_html_e( 'Upcoming', 'taskbuilder' ); ?></span></span>
    </button>
    <button type="button" class="wppm-mt-stat is-green" data-mt-tab="completed" role="listitem">
      <span class="wppm-mt-stat-icon tone-green"><span class="dashicons dashicons-yes-alt"></span></span>
      <span class="wppm-mt-stat-body"><span class="wppm-mt-stat-num" data-mt-count="completed">&ndash;</span><span class="wppm-mt-stat-label"><?php esc_html_e( 'Completed', 'taskbuilder' ); ?></span></span>
    </button>
  </div>

  <div class="wppm-mt-card">
    <!-- Tabs -->
    <nav class="wppm-mt-tabs" role="tablist" aria-label="<?php esc_attr_e( 'My Tasks', 'taskbuilder' ); ?>">
      <?php foreach ( $wppm_mt_tabs as $key => $tab ) : ?>
        <button type="button" role="tab" class="wppm-mt-tab is-<?php echo esc_attr( $tab[2] ); ?><?php echo $key === 'all' ? ' is-active' : ''; ?>" data-mt-tab="<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo $key === 'all' ? 'true' : 'false'; ?>">
          <span class="dashicons <?php echo esc_attr( $tab[1] ); ?>"></span><?php echo esc_html( $tab[0] ); ?>
          <span class="wppm-mt-tab-count<?php echo $key === 'overdue' ? ' tone-red' : ''; ?>" data-mt-count="<?php echo esc_attr( $key ); ?>">0</span>
        </button>
      <?php endforeach; ?>
    </nav>

    <!-- Search + filters -->
    <div class="wppm-mt-toolbar">
      <label class="wppm-mt-search">
        <span class="dashicons dashicons-search" aria-hidden="true"></span>
        <input type="search" data-mt-filter="search" placeholder="<?php esc_attr_e( 'Search tasks or projects...', 'taskbuilder' ); ?>" aria-label="<?php esc_attr_e( 'Search tasks', 'taskbuilder' ); ?>">
      </label>
      <button type="button" class="wppm-mt-btn-ghost wppm-mt-filter-toggle" data-mt-toggle-filters aria-expanded="false">
        <span class="dashicons dashicons-filter"></span><?php esc_html_e( 'Filters', 'taskbuilder' ); ?><span class="wppm-mt-filter-badge" data-mt-filter-count hidden>0</span>
      </button>
      <label class="wppm-mt-sort">
        <span><?php esc_html_e( 'Sort', 'taskbuilder' ); ?></span>
        <select data-mt-filter="sort">
          <option value="due"><?php esc_html_e( 'Due date', 'taskbuilder' ); ?></option>
          <option value="priority"><?php esc_html_e( 'Priority', 'taskbuilder' ); ?></option>
          <option value="newest"><?php esc_html_e( 'Newest', 'taskbuilder' ); ?></option>
          <option value="name"><?php esc_html_e( 'Task name', 'taskbuilder' ); ?></option>
          <option value="project"><?php esc_html_e( 'Project', 'taskbuilder' ); ?></option>
          <option value="status"><?php esc_html_e( 'Status', 'taskbuilder' ); ?></option>
        </select>
      </label>
    </div>
    <div class="wppm-mt-filters" data-mt-filters hidden>
      <label>
        <span><?php esc_html_e( 'Project', 'taskbuilder' ); ?></span>
        <select data-mt-filter="project">
          <option value=""><?php esc_html_e( 'All projects', 'taskbuilder' ); ?></option>
          <?php foreach ( $wppm_mt_projects as $p ) : ?>
            <option value="<?php echo esc_attr( $p->id ); ?>"><?php echo esc_html( $p->project_name ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span><?php esc_html_e( 'Status', 'taskbuilder' ); ?></span>
        <select data-mt-filter="status">
          <option value=""><?php esc_html_e( 'Any status', 'taskbuilder' ); ?></option>
          <?php foreach ( $wppm_mt_statuses as $s ) : ?>
            <option value="<?php echo esc_attr( $s->id ); ?>"><?php echo esc_html( $s->name ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span><?php esc_html_e( 'Priority', 'taskbuilder' ); ?></span>
        <select data-mt-filter="priority">
          <option value=""><?php esc_html_e( 'Any priority', 'taskbuilder' ); ?></option>
          <?php foreach ( $wppm_mt_priorities as $pr ) : ?>
            <option value="<?php echo esc_attr( $pr->id ); ?>"><?php echo esc_html( $pr->name ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span><?php esc_html_e( 'Created by', 'taskbuilder' ); ?></span>
        <select data-mt-filter="created_by">
          <option value=""><?php esc_html_e( 'Anyone', 'taskbuilder' ); ?></option>
          <?php foreach ( $wppm_mt_creators as $u ) : ?>
            <option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( (int) $u->ID === $cu_id ? __( 'Me', 'taskbuilder' ) : $u->display_name ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span><?php esc_html_e( 'Due from', 'taskbuilder' ); ?></span>
        <input type="date" data-mt-filter="due_from">
      </label>
      <label>
        <span><?php esc_html_e( 'Due to', 'taskbuilder' ); ?></span>
        <input type="date" data-mt-filter="due_to">
      </label>
      <button type="button" class="wppm-mt-btn-ghost" data-mt-clear><?php esc_html_e( 'Clear all', 'taskbuilder' ); ?></button>
    </div>

    <!-- List: one grid template for header + rows, so the columns always line up -->
    <div class="wppm-mt-list">
      <!-- Shown while tasks are selected -->
      <div class="wppm-mt-selbar" data-mt-selbar hidden>
        <span class="wppm-mt-selbar-count" data-mt-selcount></span>
        <button type="button" class="wppm-mt-btn-ghost is-primary" data-mt-complete data-nonce="<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_change_task_status' ) ); ?>"><span class="dashicons dashicons-yes"></span><?php esc_html_e( 'Mark as completed', 'taskbuilder' ); ?></button>
        <button type="button" class="wppm-mt-btn-ghost" data-mt-unselect><?php esc_html_e( 'Clear selection', 'taskbuilder' ); ?></button>
      </div>
      <div class="wppm-mt-table" role="table" aria-label="<?php esc_attr_e( 'My Tasks', 'taskbuilder' ); ?>">
        <div class="wppm-mt-list-head" role="row">
          <span class="wppm-mt-sel" role="columnheader"><input type="checkbox" class="wppm-mt-checkbox" data-mt-select-all aria-label="<?php esc_attr_e( 'Select all tasks on this page', 'taskbuilder' ); ?>"></span>
          <?php foreach ( $wppm_mt_cols as $key => $label ) : ?>
            <span role="columnheader"><button type="button" class="wppm-mt-sort-btn" data-mt-sort="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button></span>
          <?php endforeach; ?>
          <span aria-hidden="true"></span>
        </div>
        <div class="wppm-mt-rows" data-mt-rows aria-live="polite">
          <?php for ( $i = 0; $i < 5; $i++ ) : ?>
            <div class="wppm-mt-row is-skeleton"><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div>
          <?php endfor; ?>
        </div>
      </div>
    </div>

    <footer class="wppm-mt-pager" data-mt-pager hidden>
      <span class="wppm-mt-pager-info" data-mt-range></span>
      <span class="wppm-mt-pager-nav">
        <button type="button" class="wppm-mt-page-btn" data-mt-page="prev" aria-label="<?php esc_attr_e( 'Previous page', 'taskbuilder' ); ?>"><span class="dashicons dashicons-arrow-left-alt2"></span></button>
        <span class="wppm-mt-pages" data-mt-pages></span>
        <button type="button" class="wppm-mt-page-btn" data-mt-page="next" aria-label="<?php esc_attr_e( 'Next page', 'taskbuilder' ); ?>"><span class="dashicons dashicons-arrow-right-alt2"></span></button>
      </span>
      <label class="wppm-mt-per-page">
        <span><?php esc_html_e( 'Rows per page', 'taskbuilder' ); ?></span>
        <select data-mt-filter="per_page">
          <?php foreach ( array( 10, 20, 50, 100 ) as $n ) : ?>
            <option value="<?php echo esc_attr( $n ); ?>"<?php selected( $n, 20 ); ?>><?php echo esc_html( $n ); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </footer>
  </div>
</div>
