<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$current_user;
// Fresh install (no projects at all) and this user can create one: show the clean
// Welcome screen instead of a dashboard full of zeros. Once a project exists, the
// normal dashboard and its Getting Started checklist take over.
$wppm_show_welcome = WPPM_Functions::wppm_current_user_can_create_project()
  && ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_project" );
if ( apply_filters( 'wppm_show_welcome_dashboard', $wppm_show_welcome ) ) {
  include WPPM_ABSPATH . 'includes/admin/wppm_dashboard_welcome.php';
  return;
}
$current_user_id = get_current_user_id();
$wppm_project_time = get_option('wppm_project_time');
$wppm_task_time = get_option('wppm_task_time');
$wppm_task_statuses = $wpdb->get_results("SELECT id,name,bg_color FROM {$wpdb->prefix}wppm_task_statuses");
$wppm_project_statuses = $wpdb->get_results("SELECT id,name,bg_color FROM {$wpdb->prefix}wppm_project_statuses");
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$is_admin = ( $wppm_current_user_capability === 'wppm_admin' || current_user_can('manage_options') ) ? 1 : 0;
$query = $wpdb->prepare(
    "SELECT COUNT(DISTINCT p.id)
     FROM {$wpdb->prefix}wppm_project p
     LEFT JOIN {$wpdb->prefix}wppm_project_users pu
     ON p.id = pu.proj_id
     LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
     ON p.id = pm.project_id AND pm.meta_key = 'public_project'
     WHERE (
        FIND_IN_SET(%d, p.users)
        OR p.created_by = %d
        OR %d = 1 
        OR pm.meta_value = '1'
     )
     AND (p.is_archived = 0 OR p.is_archived IS NULL)
     AND p.status != %d",
    $current_user_id,
    $current_user_id,
    $is_admin,
    4
);
$active_projects = $wpdb->get_var($query);
// My Tasks (tile + table): open tasks ASSIGNED to the current user, with the same rule as the
// My Tasks page (wppm_get_my_tasks.php): subtasks included, archived tasks and tasks of archived
// projects left out. Tasks they only created are not "theirs".
$wppm_db_my_where = "FIND_IN_SET(%d, Task.users) > 0
     AND Task.status != %d
     AND (Task.is_archived = 0 OR Task.is_archived IS NULL)
     AND (mp.id IS NULL OR mp.is_archived = 0 OR mp.is_archived IS NULL)";
$query = $wpdb->prepare(
    "SELECT DISTINCT Task.*
     FROM {$wpdb->prefix}wppm_task AS Task
     LEFT JOIN {$wpdb->prefix}wppm_project AS mp ON mp.id = Task.project
     WHERE $wppm_db_my_where
     ORDER BY CASE WHEN Task.end_date IS NOT NULL AND Task.end_date > '1000-01-01' THEN 0 ELSE 1 END, Task.end_date ASC, Task.id DESC
     LIMIT 5",
    $current_user_id,
    4                        // status
);
$tasks = $wpdb->get_results($query);
$query = $wpdb->prepare(
    "SELECT DISTINCT Task.*
     FROM {$wpdb->prefix}wppm_task AS Task
     LEFT JOIN {$wpdb->prefix}wppm_project p 
        ON Task.project = p.id
     LEFT JOIN {$wpdb->prefix}wppm_project_users pu
        ON p.id = pu.proj_id AND pu.user_id = %d
     LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
        ON p.id = pm.project_id AND pm.meta_key = 'public_project'
     WHERE (
        %d = 1
        OR FIND_IN_SET(%d, Task.users)
        OR Task.created_by = %d
        OR p.created_by = %d
        OR (FIND_IN_SET(%d, p.users) AND pu.role_id = %d)
        OR pm.meta_value = '1'
     )
     AND Task.status = %d
     AND Task.active = 1
     AND Task.is_archived = 0
     AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
     AND Task.parent_task_id = 0
     LIMIT 5",

    $current_user_id,  // 1 → pu.user_id
    $is_admin,         // 2
    $current_user_id,  // 3
    $current_user_id,  // 4
    $current_user_id,  // 5
    $current_user_id,  // 6
    2,                 // 7 → role_id
    4                  // 8 → status
);
$completed_tasks = $wpdb->get_results($query);
$query = $wpdb->prepare(
    "SELECT COUNT(DISTINCT Task.id)
     FROM {$wpdb->prefix}wppm_task AS Task
     LEFT JOIN {$wpdb->prefix}wppm_project p 
        ON Task.project = p.id
     LEFT JOIN {$wpdb->prefix}wppm_project_users pu
        ON p.id = pu.proj_id AND pu.user_id = %d
     LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
        ON p.id = pm.project_id AND pm.meta_key = 'public_project'
     WHERE (
        %d = 1
        OR FIND_IN_SET(%d, Task.users)
        OR Task.created_by = %d
        OR p.created_by = %d
        OR (FIND_IN_SET(%d, p.users) AND pu.role_id = %d)
        OR pm.meta_value = '1'
     )
     AND Task.status = %d
     AND Task.active = 1
     AND Task.is_archived = 0
     AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
     AND Task.parent_task_id = 0",

    $current_user_id,  // pu.user_id
    $is_admin,
    $current_user_id,
    $current_user_id,
    $current_user_id,
    $current_user_id,
    2,                 // role_id ✅ FIXED
    4                  // status
);
$completed_task_count = $wpdb->get_var($query);
$query = $wpdb->prepare(
    "SELECT COUNT(DISTINCT Task.id) AS task_count
     FROM {$wpdb->prefix}wppm_task AS Task
     LEFT JOIN {$wpdb->prefix}wppm_project AS mp ON mp.id = Task.project
     WHERE $wppm_db_my_where",
    $current_user_id,
    4                        // status
);
$task_count = $wpdb->get_var($query);
$query = $wpdb->prepare(
    "SELECT DISTINCT Task.*,p.project_name
     FROM {$wpdb->prefix}wppm_task AS Task
     LEFT JOIN {$wpdb->prefix}wppm_project p 
        ON Task.project = p.id
     LEFT JOIN {$wpdb->prefix}wppm_project_users pu
        ON p.id = pu.proj_id AND pu.user_id = %d
     LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
        ON p.id = pm.project_id AND pm.meta_key = 'public_project'
     WHERE (
        %d = 1
        OR FIND_IN_SET(%d, Task.users)
        OR Task.created_by = %d 
        OR p.created_by = %d
        OR (FIND_IN_SET(%d, p.users) AND pu.role_id = %d)
        OR pm.meta_value = '1'
     )
     AND DATE(Task.end_date) = CURDATE()
     AND Task.status != %d
     AND Task.active = 1
     AND Task.is_archived = 0
     AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
     AND Task.parent_task_id = 0
     LIMIT 5",
    $current_user_id,        // for JOIN pu
    $is_admin,
    $current_user_id,
    $current_user_id,
    $current_user_id,
    $current_user_id,
    2,                       // role_id
    4                        // status
);
$todays_tasks = $wpdb->get_results($query);
$status_counts = [];
$task_bg_color = [];
$project_status_counts = [];
$project_bg_color = [];
if(!empty($wppm_task_statuses)){
  foreach($wppm_task_statuses as $key => $status){
      $count = $wpdb->get_var($wpdb->prepare(
           "SELECT DISTINCT COUNT(DISTINCT Task.id) 
          FROM {$wpdb->prefix}wppm_task AS Task
          LEFT JOIN {$wpdb->prefix}wppm_project p 
              ON Task.project = p.id
          LEFT JOIN {$wpdb->prefix}wppm_project_users pu
              ON p.id = pu.proj_id AND pu.user_id = %d
          LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
              ON p.id = pm.project_id AND pm.meta_key = 'public_project'
          WHERE (
              %d = 1
              OR FIND_IN_SET(%d, Task.users)
              OR Task.created_by = %d 
              OR p.created_by = %d
              OR (FIND_IN_SET(%d, p.users) AND pu.role_id = %d)
              OR pm.meta_value = '1'
          )
          AND Task.status = %d
          AND Task.active = 1
          AND Task.is_archived = 0
          AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
          AND Task.parent_task_id = 0
          LIMIT 5",
          $current_user_id,        // for JOIN pu
          $is_admin,
          $current_user_id,
          $current_user_id,
          $current_user_id,
          $current_user_id,
          2,                       // role_id
          $status->id                    // status
       ) 
    );
    $status_counts[$status->name] = $count;
    $task_bg_color[$status->name] = $status->bg_color;
  }
}
if(!empty($wppm_project_statuses)){
  foreach($wppm_project_statuses as $key => $status){
      $count = $wpdb->get_var(
      $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.id)
            FROM {$wpdb->prefix}wppm_project p
            LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
                ON p.id = pm.project_id 
                AND pm.meta_key = 'public_project'
            WHERE (
                FIND_IN_SET(%d, p.users)
                OR p.created_by = %d
                OR %d = 1
                OR pm.meta_value = '1'
            )
            AND (p.is_archived = 0 OR p.is_archived IS NULL)
            AND p.status = %d",
            $current_user_id,
            $current_user_id,
            $is_admin,
            $status->id
        )
      );
      $project_status_counts[$status->name] = $count;
      $project_bg_color[$status->name] = $status->bg_color;
  }
}
$overdue = $wpdb->get_var(
    $wpdb->prepare( 
        "SELECT COUNT(DISTINCT t.id)
         FROM {$wpdb->prefix}wppm_task t
         LEFT JOIN {$wpdb->prefix}wppm_project p 
            ON t.project = p.id
         LEFT JOIN {$wpdb->prefix}wppm_project_users pu
            ON p.id = pu.proj_id 
            AND pu.user_id = %d
         LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
            ON p.id = pm.project_id 
            AND pm.meta_key = 'public_project'
         WHERE 
            t.end_date > '1000-01-01' AND t.end_date < CURDATE()
            AND t.status != 4
            AND t.active = 1
            AND t.is_archived = 0
            AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
            AND t.parent_task_id = 0
            AND (
                %d = 1
                OR FIND_IN_SET(%d, t.users)
                OR t.created_by = %d 
                OR p.created_by = %d
                OR pu.role_id = %d
                OR pm.meta_value = '1'
            )",
        $current_user_id,   // pu.user_id
        $is_admin,
        $current_user_id,
        $current_user_id,
        $current_user_id,
        2                   // role_id
    )
);
$labels = array_keys($status_counts);
$data   = array_values($status_counts);
$task_bg_colors = array_values($task_bg_color);
$project_overdue = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.id)
            FROM {$wpdb->prefix}wppm_project p
            LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
                ON p.id = pm.project_id 
                AND pm.meta_key = 'public_project'
            WHERE (
                FIND_IN_SET(%d, p.users)
                OR p.created_by = %d
                OR %d = 1
                OR pm.meta_value = '1'
            )
            AND (p.is_archived = 0 OR p.is_archived IS NULL)
            AND p.status != %d AND p.end_date > '1000-01-01' AND p.end_date < CURDATE()",
            $current_user_id,
            $current_user_id,
            $is_admin,
            4
      )
);
$project_labels = array_keys($project_status_counts);
$project_data   = array_values($project_status_counts);
$project_bg_colors = array_values($project_bg_color);
$labels[] = 'Overdue';
$data[]   = $overdue;
$task_bg_colors [] = '#e74c3c';
$project_labels[] = 'Overdue';
$project_data[]   = $project_overdue;
$project_bg_colors[] = '#e74c3c';
?>
<?php
// Greeting by site-local time; first name when set, otherwise the display name.
$wppm_db_hour = (int) wp_date('G');
if ($wppm_db_hour < 12) {
  $wppm_db_greeting = __('Good morning', 'taskbuilder');
} elseif ($wppm_db_hour < 17) {
  $wppm_db_greeting = __('Good afternoon', 'taskbuilder');
} else {
  $wppm_db_greeting = __('Good evening', 'taskbuilder');
}
$wppm_db_name = !empty($current_user->first_name) ? $current_user->first_name : $current_user->display_name;
$wppm_db_today = wp_date('Y-m-d');
// Due-date cell: em dash for "no date", red pill when overdue, amber "Today", plain date otherwise.
$wppm_db_due = function ($raw, $shown, $done = false) use ($wppm_db_today) {
  if (empty($raw) || strpos((string) $raw, '0000-00-00') === 0) {
    return '<span class="wppm-db-dash">&mdash;</span>';
  }
  $day = substr((string) $raw, 0, 10);
  if (!$done && $day < $wppm_db_today) {
    return '<span class="wppm-db-due overdue" title="' . esc_attr__('Overdue', 'taskbuilder') . '"><span class="dashicons dashicons-clock"></span>' . esc_html($shown) . '</span>';
  }
  if ($day === $wppm_db_today) {
    return '<span class="wppm-db-due today" title="' . esc_attr($shown) . '">' . esc_html__('Today', 'taskbuilder') . '</span>';
  }
  return '<span class="wppm-db-due">' . esc_html($shown) . '</span>';
};
?>
<div class="wppm-dashboard wppm-db-shell">
  <div class="wppm-db-header">
    <div class="wppm-db-header-text">
      <span class="wppm-db-date"><?php echo esc_html(wp_date('l, j F Y')); ?></span>
      <h1 class="wppm-db-title" id="wppm_db_greeting"><?php echo esc_html($wppm_db_greeting . ', ' . $wppm_db_name); ?></h1>
      <script>
      // Re-pick the greeting by the viewer's own clock (browser timezone); the server-rendered text is the fallback.
      (function(){
        var el = document.getElementById('wppm_db_greeting');
        if (!el) { return; }
        var h = new Date().getHours();
        var greeting = h < 12 ? <?php echo wp_json_encode(__('Good morning', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?>
          : (h < 17 ? <?php echo wp_json_encode(__('Good afternoon', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?>
          : <?php echo wp_json_encode(__('Good evening', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?>);
        el.textContent = greeting + ', ' + <?php echo wp_json_encode($wppm_db_name, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
      })();
      </script>
      <p class="wppm-db-subtitle"><?php echo esc_html__('Here is what is happening across your projects today.', 'taskbuilder'); ?></p>
    </div>
  <?php
  // Quick actions: beside the greeting in the header (wraps under it on narrow screens).
  // Same links; they open in the same tab like the old header buttons.
  // Add New Task stays first: without a usable project its form explains the next step
  // (wppm_add_task_no_project.php). Add New Project only for users who may create projects.
  $wppm_db_qa_list = array(
    array( 'url' => admin_url('admin.php?page=wppm-tasks&action=add'),    'icon' => 'dashicons-plus-alt2', 'label' => __('Add New Task', 'taskbuilder'),    'hint' => __('Create a task in one of your projects', 'taskbuilder'), 'primary' => true ),
  );
  if ( WPPM_Functions::wppm_current_user_can_create_project() ) {
    $wppm_db_qa_list[] = array( 'url' => admin_url('admin.php?page=wppm-projects&action=add'), 'icon' => 'dashicons-portfolio', 'label' => __('Add New Project', 'taskbuilder'), 'hint' => __('Start a new project', 'taskbuilder') );
  }
  $wppm_db_qa_list[] = array( 'url' => admin_url('admin.php?page=wppm-tasks&action=view'),   'icon' => 'dashicons-list-view', 'label' => __('View Tasks', 'taskbuilder'),      'hint' => __('All tasks you can see', 'taskbuilder') );
  $wppm_db_qa_list[] = array( 'url' => admin_url('admin.php?page=wppm-projects&action=view'),'icon' => 'dashicons-category',  'label' => __('View Projects', 'taskbuilder'),   'hint' => __('Browse every project', 'taskbuilder') );
  $wppm_db_quick_actions = apply_filters( 'wppm_dashboard_quick_actions', $wppm_db_qa_list );
  ?>
  <nav class="wppm-db-quick" aria-label="<?php echo esc_attr__('Quick actions', 'taskbuilder'); ?>">
    <?php foreach ( (array) $wppm_db_quick_actions as $wppm_db_qa ) : ?>
      <a class="wppm-db-quick-item<?php echo !empty($wppm_db_qa['primary']) ? ' is-primary' : ''; ?>" href="<?php echo esc_url( $wppm_db_qa['url'] ); ?>">
        <span class="wppm-db-qa-icon dashicons <?php echo esc_attr( $wppm_db_qa['icon'] ); ?>" aria-hidden="true"></span>
        <span class="wppm-db-quick-text">
          <span class="wppm-db-quick-label"><?php echo esc_html( $wppm_db_qa['label'] ); ?></span>
          <?php if ( !empty($wppm_db_qa['hint']) ) { ?><span class="wppm-db-quick-hint"><?php echo esc_html( $wppm_db_qa['hint'] ); ?></span><?php } ?>
        </span>
        <span class="wppm-db-quick-go dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
      </a>
    <?php endforeach; ?>
  </nav>
  </div>
  <?php include WPPM_ABSPATH . 'includes/admin/wppm_dashboard_get_started.php'; // next step for this user (hidden once set up) ?>
  <div class="wppm-dashboard-top">
      <a class="wppm-small-widget wppm-db-stat projects" href="<?php echo esc_url(admin_url('admin.php?page=wppm-projects&wppm_project_filter=active')); ?>">
          <div class="wppm-widget-icon"><span class="dashicons dashicons-portfolio"></span></div>
          <div class="wppm-db-stat-body">
            <h3><?php echo esc_html_e('Active Projects', 'taskbuilder'); ?></h3>
            <span class="wppm-number"><?php echo intval($active_projects); ?></span>
          </div>
          <span class="wppm-db-stat-go dashicons dashicons-arrow-right-alt2"></span>
      </a>
      <a class="wppm-small-widget wppm-db-stat tasks" href="<?php echo esc_url(admin_url('admin.php?page=wppm-my-tasks&tab=all')); ?>">
          <div class="wppm-widget-icon"><span class="dashicons dashicons-list-view"></span></div>
          <div class="wppm-db-stat-body">
            <h3><?php echo esc_html_e('My Tasks', 'taskbuilder'); ?></h3>
            <span class="wppm-number"><?php echo intval($task_count); ?></span>
          </div>
          <span class="wppm-db-stat-go dashicons dashicons-arrow-right-alt2"></span>
      </a>
      <a class="wppm-small-widget wppm-db-stat completed" href="<?php echo esc_url(admin_url('admin.php?page=wppm-tasks&wppm_task_filter=4')); ?>">
          <div class="wppm-widget-icon"><span class="dashicons dashicons-yes-alt"></span></div>
          <div class="wppm-db-stat-body">
            <h3><?php echo esc_html_e('Completed Tasks', 'taskbuilder'); ?></h3>
            <span class="wppm-number"><?php echo intval($completed_task_count); ?></span>
          </div>
          <span class="wppm-db-stat-go dashicons dashicons-arrow-right-alt2"></span>
      </a>
      <a class="wppm-small-widget wppm-db-stat overdue" href="<?php echo esc_url(admin_url('admin.php?page=wppm-tasks&wppm_task_filter=overdue')); ?>">
          <div class="wppm-widget-icon"><span class="dashicons dashicons-clock"></span></div>
          <div class="wppm-db-stat-body">
            <h3><?php echo esc_html_e('Overdue Tasks', 'taskbuilder'); ?></h3>
            <span class="wppm-number"><?php echo intval($overdue); ?></span>
          </div>
          <span class="wppm-db-stat-go dashicons dashicons-arrow-right-alt2"></span>
      </a>
  </div>
  <div class="wppm-divider"></div>
  <div class="wppm-row">
    <div class="wppm-widget">
      <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-calendar"></span><?php echo esc_html_e('Today\'s Tasks', 'taskbuilder'); ?></span><a href="<?php echo esc_url(admin_url('admin.php?page=wppm-tasks&wppm_task_filter=today')); ?>" class="wppm-view-all" target="_blank"><?php echo esc_html_e('View All', 'taskbuilder'); ?></a></h2>
      <form id="wppm_get_my_tasks_frm" name="wppm_get_my_tasks_frm">
        <div class="table-responsive">
          <table id="tbl_todays_tasks" class="table table-striped table-bordered" cellspacing="0" width="100%">
              <thead>
                <tr>
                  <th class="wppm_table_header"><?php echo esc_html_e('Task Name','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Task Status','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Project','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Due date','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Progress','taskbuilder');?> </th>
                </tr>
              </thead>
              <tbody>
                <?php
                if(!empty($todays_tasks)){
                  foreach ($todays_tasks as $task) {
                    $status = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", (int) $task->status ) );
                    $users = array();
                    if($task->users != null){
                      $users = explode(",",$task->users);
                    }
                    if(!empty($task->project)){
                      $project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d",(int) $task->project));
                    }
                    if($wppm_task_time == 1){
                      $task_end_date = $task->end_date;
                    } elseif($wppm_task_time == 0){
                        $teDate = new DateTime($task->end_date);
                        $task_end_date = $teDate->format('Y-m-d');
                    }
                    $priority_color = $wpdb->get_var(
                      $wpdb->prepare(
                          "SELECT bg_color 
                          FROM {$wpdb->prefix}wppm_task_priorities 
                          WHERE id = %d",
                          (int) $task->priority
                      )
                    );
                    // fallback color if not found
                    if(empty($priority_color)){
                        $priority_color = '#cccccc';
                    }
                    ?>
                  <tr onclick="wppm_open_task(<?php echo esc_attr($task->id); ?>)" class="wppm-task-row" data-task="<?php echo esc_attr($task->id); ?>" data-project="<?php echo esc_attr($task->project); ?>">
                    <td>
                        <span class="wppm-priority-dot" style="background: <?php echo esc_attr($priority_color); ?>;"></span>
                        <span class="wppm-db-task"><?php echo esc_html($task->task_name); ?></span>
                    </td>
                    <td>
                      <span class="wppm_td_task_status" style="background-color:<?php echo (isset($status->bg_color))? esc_attr($status->bg_color):"";?>; color: <?php echo (isset($status->color))? esc_attr($status->color):""; ?>"><?php echo (isset($status->name))? esc_html($status->name):"" ?></span>
                    </td>
                    <td>
                      <span class="wppm-db-project"><?php echo esc_html($project->project_name); ?></span>
                    </td>
                    <td>
                      <?php echo $wppm_db_due($task->end_date, isset($task_end_date) ? $task_end_date : '', $task->status == 4); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                    </td>
                    <td>
                        <?php
                        $checklists = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist where task_id = %d",$task->id) );
                        $row = $wpdb->get_row(
                          $wpdb->prepare(
                              "SELECT 
                              COUNT(Items.id) as total,
                              SUM(CASE WHEN Items.checked = 1 THEN 1 ELSE 0 END) as completed
                              FROM {$wpdb->prefix}wppm_checklist_items AS Items
                              LEFT JOIN {$wpdb->prefix}wppm_checklist checklist 
                              ON Items.checklist_id = checklist.id
                              WHERE checklist.task_id = %d",
                              $task->id
                          )
                      );
                      $total = $row->total;
                      $total_checked_items = intval($row->completed);
                      $progress = ($total > 0) ? round(($total_checked_items / $total) * 100) : 0;
                      $color = '#ef4444'; // red
                      if($progress >= 50){
                        $color = '#f59e0b'; // orange
                      }
                      if($progress >= 80){
                        $color = '#22c55e'; // green
                      }
                        ?>
                        <div class="dashboard-progress-wrapper">
                          <div class="dashboard-progress-bar">
                              <div class="dashboard-progress" style="width: <?php echo esc_attr($progress); ?>%; background: <?php echo esc_attr($color); ?>;"></div>
                          </div>
                          <span class="dashboard-progress-text"><?php echo esc_html($progress); ?>%</span>
                        </div>
                    </td>
                  </tr>
                  <?php } 
                }
                ?>
              </tbody>
          </table>
        </div>
      </form>
    </div>
    <div class="wppm-widget">
      <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html__('Upcoming Tasks(Next 7 Days)', 'taskbuilder'); ?></span> <a href="<?php echo esc_url(admin_url('admin.php?page=wppm-tasks&wppm_task_filter=upcoming')); ?>" class="wppm-view-all" target="_blank"><?php echo esc_html__('View All','taskbuilder');?></a></h2>
      <?php 
      $query = $wpdb->prepare(
                "SELECT t.*, p.project_name
                FROM {$wpdb->prefix}wppm_task t
                LEFT JOIN {$wpdb->prefix}wppm_project p 
                ON t.project = p.id
                LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
                ON p.id = pm.project_id 
                AND pm.meta_key = 'public_project'
                WHERE 
                    (
                        FIND_IN_SET(%d, t.users)
                        OR t.created_by = %d
                        OR %d = 1
                        OR pm.meta_value = '1'
                        OR t.project IN (
                            SELECT id FROM {$wpdb->prefix}wppm_project 
                            WHERE created_by = %d 
                              OR FIND_IN_SET(%d, users)
                        )
                    )
                    AND DATE(t.end_date) BETWEEN CURDATE()
                    AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                    AND t.status != 4
                    AND t.active = 1
                    AND t.is_archived = 0
                    AND (p.id IS NULL OR p.is_archived = 0 OR p.is_archived IS NULL)
                    AND t.parent_task_id = 0

                ORDER BY t.end_date ASC
                LIMIT 5",
                $current_user_id,
                $current_user_id,
                $is_admin,
                $current_user_id,
                $current_user_id
            );
        $upcoming_tasks = $wpdb->get_results($query);?>
        <form id="wppm_get_upcoming_tasks_frm" name="wppm_get_upcoming_tasks_frm">
          <div class="table-responsive">
            <table id="tbl_upcoming_tasks" class="table table-striped table-bordered" cellspacing="0" width="100%">
                <thead>
                  <tr>
                    <th class="wppm_table_header"><?php echo esc_html_e('Name','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Status','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Project','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Due date','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Progress','taskbuilder');?> </th>
                  </tr>
                </thead>
                <tbody>
                <?php
                if(!empty($upcoming_tasks)){
                  foreach ($upcoming_tasks as $task) {
                    $status = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", (int) $task->status ) );
                    $users = array();
                    if($task->users != null){
                      $users = explode(",",$task->users);
                    }
                    if(!empty($task->project)){
                      $project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d",(int) $task->project));
                    }
                    if($wppm_task_time == 1){
                      $task_end_date = $task->end_date;
                    } elseif($wppm_task_time == 0){
                        $teDate = new DateTime($task->end_date);
                        $task_end_date = $teDate->format('Y-m-d');
                    }
                    $priority_color = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT bg_color 
                        FROM {$wpdb->prefix}wppm_task_priorities 
                        WHERE id = %d",
                        (int) $task->priority
                    )
                    );
                    // fallback color if not found
                    if(empty($priority_color)){
                        $priority_color = '#cccccc';
                    }
                    ?>
                  <tr onclick="wppm_open_task(<?php echo esc_attr($task->id);?>)" class="wppm-task-row" data-task="<?php echo esc_attr($task->id); ?>" data-project="<?php echo esc_attr($task->project); ?> ">
                    <td>
                        <span class="wppm-priority-dot" style="background: <?php echo esc_attr($priority_color); ?>;"></span>
                        <span class="wppm-db-task"><?php echo esc_html($task->task_name); ?></span>
                    </td>
                      <td>
                        <span class="wppm_td_task_status" style="background-color:<?php echo (isset($status->bg_color))? esc_attr($status->bg_color):"";?>; color: <?php echo (isset($status->color))? esc_attr($status->color):""; ?>"><?php echo (isset($status->name))? esc_html($status->name):"" ?></span>
                      </td>
                      <td>
                        <span class="wppm-db-project"><?php echo esc_html($project->project_name); ?></span>
                      </td>
                      <td>
                        <?php echo $wppm_db_due($task->end_date, isset($task_end_date) ? $task_end_date : '', $task->status == 4); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                      </td>
                      <td>
                        <?php
                        $checklists = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist where task_id = %d",$task->id) );
                       $row = $wpdb->get_row(
                          $wpdb->prepare(
                              "SELECT 
                              COUNT(Items.id) as total,
                              SUM(CASE WHEN Items.checked = 1 THEN 1 ELSE 0 END) as completed
                              FROM {$wpdb->prefix}wppm_checklist_items AS Items
                              LEFT JOIN {$wpdb->prefix}wppm_checklist checklist 
                              ON Items.checklist_id = checklist.id
                              WHERE checklist.task_id = %d",
                              $task->id
                          )
                      );

                      $total = $row->total;
                      $total_checked_items = intval($row->completed);

                      $progress = ($total > 0) ? round(($total_checked_items / $total) * 100) : 0;
                      $color = '#ef4444'; // red
                        if($progress >= 50){
                          $color = '#f59e0b'; // orange
                      }
                        if($progress >= 80){
                          $color = '#22c55e'; // green
                        }
                        ?>
                        <div class="dashboard-progress-wrapper">
                          <div class="dashboard-progress-bar">
                              <div class="dashboard-progress" style="width: <?php echo esc_attr($progress); ?>%; background: <?php echo esc_attr($color); ?>;"></div>
                          </div>
                          <span class="dashboard-progress-text"><?php echo esc_html($progress); ?>%</span>
                        </div>
                    </td>
                    </tr>
            <?php } 
                }
                ?>
              </tbody>
            </table>
          </div>
        </form>
    </div>
  </div>
  <div class="wppm-row">
    <div class="wppm-widget">
      <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-list-view"></span><?php echo esc_html_e('My Tasks','taskbuilder'); ?></span>   <a href="<?php echo esc_url(admin_url('admin.php?page=wppm-my-tasks&tab=all')); ?>" class="wppm-view-all" target="_blank"><?php echo esc_html_e('View All','taskbuilder'); ?></a></h2>
      <form id="wppm_get_my_tasks_frm" name="wppm_get_my_tasks_frm">
        <div class="table-responsive">
          <table id="tbl_my_tasks" class="table table-striped table-bordered" cellspacing="0" width="100%">
              <thead>
                <tr>
                  <th class="wppm_table_header"><?php echo esc_html_e('Task Name','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Task Status','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Project','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Due date','taskbuilder');?> </th>
                  <th class="wppm_table_header"><?php echo esc_html_e('Progress','taskbuilder');?> </th>
                </tr>
              </thead>
              <tbody>
                <?php
                if(!empty($tasks)){
                  foreach ($tasks as $task) {
                    $status = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d", (int) $task->status ) );
                    $users = array();
                    if($task->users != null){
                      $users = explode(",",$task->users);
                    }
                    if(!empty($task->project)){
                      $project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d",(int) $task->project));
                    }
                    if($wppm_task_time == 1){
                      $task_end_date = $task->end_date;
                    } elseif($wppm_task_time == 0){
                        $teDate = new DateTime($task->end_date);
                        $task_end_date = $teDate->format('Y-m-d');
                    }
                    $priority_color = $wpdb->get_var( $wpdb->prepare(
                        "SELECT bg_color 
                        FROM {$wpdb->prefix}wppm_task_priorities 
                        WHERE id = %d",
                        (int) $task->priority 
                      )
                    );
                    // fallback color if not found
                    if(empty($priority_color)){
                        $priority_color = '#cccccc';
                    }
                    ?>
                    <tr class="wppm-task-row" data-task="<?php echo esc_attr($task->id); ?>" data-project="<?php echo esc_attr($task->project); ?>">
                      <td>
                          <span class="wppm-priority-dot" style="background: <?php echo esc_attr($priority_color); ?>;"></span>
                          <span class="wppm-db-task"><?php echo esc_html($task->task_name); ?></span>
                      </td>
                      <td>
                        <span class="wppm_td_task_status" style="background-color:<?php echo (isset($status->bg_color))? esc_attr($status->bg_color):"";?>; color: <?php echo (isset($status->color))? esc_attr($status->color):""; ?>"><?php echo (isset($status->name))? esc_html($status->name):"" ?></span>
                      </td>
                      <td>
                        <span class="wppm-db-project"><?php echo esc_html($project->project_name); ?></span>
                      </td>
                      <td>
                        <?php echo $wppm_db_due($task->end_date, isset($task_end_date) ? $task_end_date : '', $task->status == 4); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                      </td>
                      <td>
                        <?php
                        $checklists = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist where task_id = %d",$task->id) );
                        $row = $wpdb->get_row(
                            $wpdb->prepare(
                                "SELECT 
                                COUNT(Items.id) as total,
                                SUM(CASE WHEN Items.checked = 1 THEN 1 ELSE 0 END) as completed
                                FROM {$wpdb->prefix}wppm_checklist_items AS Items
                                LEFT JOIN {$wpdb->prefix}wppm_checklist checklist 
                                ON Items.checklist_id = checklist.id
                                WHERE checklist.task_id = %d",
                                $task->id
                            )
                        );
                        $total = $row->total;
                        $total_checked_items = intval($row->completed);

                        $progress = ($total > 0) ? round(($total_checked_items / $total) * 100) : 0;
                        $color = '#ef4444'; // red
                          if($progress >= 50){
                            $color = '#f59e0b'; // orange
                        }
                          if($progress >= 80){
                            $color = '#22c55e'; // green
                          }
                          ?>
                          <div class="dashboard-progress-wrapper">
                            <div class="dashboard-progress-bar">
                                <div class="dashboard-progress" style="width: <?php echo esc_attr($progress); ?>%; background: <?php echo esc_attr($color); ?>;"></div>
                            </div>
                            <span class="dashboard-progress-text"><?php echo esc_html($progress); ?>%</span>
                          </div>
                      </td>
                    </tr>
                  <?php } 
                }
                ?>
              </tbody>
          </table>
        </div>
      </form>
    </div>
    <div class="wppm-widget">
      <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-portfolio"></span><?php echo esc_html_e('Active Projects','taskbuilder'); ?></span> <a href="<?php echo esc_url(admin_url('admin.php?page=wppm-projects&wppm_project_filter=active')); ?>" class="wppm-view-all" target="_blank"><?php echo esc_html_e('View All','taskbuilder'); ?></a></h2>
      <?php 
      $query = $wpdb->prepare(
              "SELECT 
              p.id,
              p.project_name AS name,
              ps.name AS status_name,
              ps.bg_color AS status_color,
              ps.color AS status_text_color,
              p.end_date,
              COUNT(t.id) AS total_tasks,
              SUM(CASE WHEN t.status = '4' THEN 1 ELSE 0 END) AS completed_tasks
              FROM {$wpdb->prefix}wppm_project p
              LEFT JOIN {$wpdb->prefix}wppm_project_statuses ps
              ON p.status = ps.id
              LEFT JOIN {$wpdb->prefix}wppm_project_users pu
              ON p.id = pu.proj_id
              LEFT JOIN {$wpdb->prefix}wppm_task t
              ON p.id = t.project AND t.parent_task_id = 0
              LEFT JOIN {$wpdb->prefix}wppm_project_meta pm
              ON p.id = pm.project_id 
              AND pm.meta_key = 'public_project'
              WHERE (FIND_IN_SET(%d, p.users) OR p.created_by = %d OR %d = 1 OR pm.meta_value = 1)
              AND (p.is_archived = 0 OR p.is_archived IS NULL)
              AND p.status != %d
              GROUP BY p.id
              ORDER BY p.end_date ASC
              LIMIT 5",
              $current_user_id,
              $current_user_id,
              $is_admin,
              4
      );
        $projects = $wpdb->get_results($query);
        ?>
        <form id="wppm_get_active_projects_frm" name="wppm_get_active_projects_frm">
          <div class="table-responsive">
            <table id="tbl_active_projects" class="table table-striped table-bordered" cellspacing="0" width="100%">
                <thead>
                  <tr>
                    <th class="wppm_table_header"><?php echo esc_html_e('Name','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Status','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Due date','taskbuilder');?> </th>
                    <th class="wppm_table_header"><?php echo esc_html_e('Progress','taskbuilder');?> </th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  if(!empty($projects)){
                    foreach ($projects as $project) {
                      if($wppm_project_time == 1){
                        $project_end_date = $project->end_date;
                      } elseif($wppm_project_time == 0){
                          $peDate = new DateTime($project->end_date);
                          $project_end_date = $peDate->format('Y-m-d');
                      }
                      ?>
                      <tr onclick= "wppm_open_project(<?php echo esc_attr($project->id) ?>)" class="wppm-project-row" data-project="<?php echo esc_attr($project->id); ?>">
                        <td>
                          <span class="wppm-db-task"><?php echo esc_html($project->name); ?></span>
                        </td>
                        <td>
                          <span class="wppm_td_project_status" style="background-color:<?php echo (isset($project->status_color))? esc_attr($project->status_color):"";?>; color: <?php echo (isset($project->status_text_color))? esc_attr($project->status_text_color):""; ?>"><?php echo (isset($project->status_name))? esc_html($project->status_name):"" ?></span>
                        </td>
                        <td>
                          <?php echo $wppm_db_due($project->end_date, $project_end_date); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                        </td>
                        <td>
                            <?php
                              $total = $project->total_tasks;
                              $completed = $project->completed_tasks;
                              if($total > 0){
                                $proj_progress = round(($completed / $total) * 100);
                              }else{
                                $proj_progress = 0;
                              }
                              $color = '#ef4444'; // red
                                if($proj_progress >= 50){
                                  $color = '#f59e0b'; // orange
                              }
                              if($proj_progress >= 80){
                                $color = '#22c55e'; // green
                              }
                              ?>
                              <div class="dashboard-progress-wrapper">
                                  <div class="dashboard-progress-bar">
                                      <div class="dashboard-progress" style="width:<?php echo esc_attr($proj_progress); ?>%; background: <?php echo esc_attr($color); ?>;"></div>
                                  </div>
                                  <span class="dashboard-progress-text"><?php echo esc_html($proj_progress); ?>%</span>
                              </div>
                          </div>
                        </td>
                      </tr>
                    <?php }
                  }?>
                </tbody>
            </table>
          </div>
        </form>
    </div>
  </div>
  <?php
  // Donut + legend with counts. The center total sums the status slices only; "Overdue" overlaps them.
  $wppm_db_donut = function ($canvas_id, $total_label, $labels, $counts, $colors) {
    $status_total = 0;
    foreach ($labels as $i => $label) {
      if ($label !== 'Overdue') {
        $status_total += (int) $counts[$i];
      }
    }
    ?>
    <div class="wppm-db-donut">
      <div class="wppm-db-chart">
        <canvas id="<?php echo esc_attr($canvas_id); ?>"></canvas>
        <div class="wppm-db-donut-center" aria-hidden="true">
          <span class="wppm-db-donut-total"><?php echo intval($status_total); ?></span>
          <span class="wppm-db-donut-label"><?php echo esc_html($total_label); ?></span>
        </div>
      </div>
      <ul class="wppm-db-legend" id="<?php echo esc_attr($canvas_id); ?>_legend">
        <?php foreach ($labels as $i => $label) { ?>
          <li>
            <button type="button" data-index="<?php echo intval($i); ?>" aria-pressed="true">
              <span class="wppm-db-legend-dot" style="background:<?php echo esc_attr(isset($colors[$i]) ? $colors[$i] : '#cbd5e1'); ?>"></span>
              <span class="wppm-db-legend-name"><?php echo esc_html($label === 'Overdue' ? __('Overdue', 'taskbuilder') : $label); ?></span>
              <span class="wppm-db-legend-count"><?php echo intval($counts[$i]); ?></span>
            </button>
          </li>
        <?php } ?>
      </ul>
    </div>
    <?php
  };
  ?>
  <div class="wppm-row wppm-db-analytics">
    <div class="wppm-widget">
        <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-chart-pie"></span><?php echo esc_html_e('Project Overview', 'taskbuilder'); ?></span></h2>
        <?php $wppm_db_donut('wppm_project_chart', __('Total Projects', 'taskbuilder'), $project_labels, $project_data, $project_bg_colors); ?>
    </div>
    <div class="wppm-widget">
        <h2><span class="wppm-db-wtitle"><span class="dashicons dashicons-chart-pie"></span><?php echo esc_html_e('Task Overview', 'taskbuilder'); ?></span></h2>
        <?php $wppm_db_donut('wppm_task_chart', __('Total Tasks', 'taskbuilder'), $labels, $data, $task_bg_colors); ?>
    </div>
    <div class="wppm-widget wppm-db-workload">
        <h2 id="wppm_db_workload_head"><span class="wppm-db-wtitle"><span class="dashicons dashicons-groups"></span><?php echo esc_html_e('User Workload', 'taskbuilder'); ?></span></h2>
        <?php
// Every member (manager/co-worker) of the active projects the viewer can see, with their
// open top-level task count in those projects (0 when they have none).
$query = $wpdb->prepare( "SELECT u.ID, u.display_name,
        COUNT(DISTINCT t.id) AS total_tasks
        FROM {$wpdb->users} u
        INNER JOIN {$wpdb->prefix}wppm_project_users pu
        ON u.ID = pu.user_id AND pu.role_id != 3
        INNER JOIN {$wpdb->prefix}wppm_project pp
        ON pp.id = pu.proj_id AND pp.is_archived = 0
        LEFT JOIN {$wpdb->prefix}wppm_task t
        ON FIND_IN_SET(u.ID, t.users)
        AND t.project = pu.proj_id
        AND t.status != 4
        AND t.active = 1
        AND t.is_archived = 0
        AND (t.parent_task_id = 0 OR t.parent_task_id IS NULL)
     WHERE
        (
            %d = 1
            OR EXISTS (
                SELECT 1
                FROM {$wpdb->prefix}wppm_project_users current_pu
                LEFT JOIN {$wpdb->prefix}wppm_project p
                ON current_pu.proj_id = p.id
                WHERE current_pu.proj_id = pu.proj_id
                AND ( (current_pu.user_id = %d AND current_pu.role_id != 3) OR p.created_by = %d )
            )
        )
     GROUP BY u.ID
     ORDER BY total_tasks DESC, u.display_name ASC
     ",
    $is_admin,
    $current_user_id,
    $current_user_id
);

$workloads = $wpdb->get_results($query);
    // Get max task count
    $max_tasks = 0;
    if(!empty($workloads)){
      foreach($workloads as $w){
        if($w->total_tasks > $max_tasks){
          $max_tasks = $w->total_tasks;
        }
      }
    }
    ?>
    <?php
    // Top 5 users with open tasks shown by default; "View All" reveals everyone else
    // (including members with no open tasks) in place.
    $wppm_db_wl_limit = 5;
    $wppm_db_wl_shown = 0;
    if(!empty($workloads)){
      foreach($workloads as $w){
        if($w->total_tasks > 0 && $wppm_db_wl_shown < $wppm_db_wl_limit){
          $wppm_db_wl_shown++;
        }
      }
    }
    if(!empty($workloads)){ ?>
      <script>
        (function(){
          var head = document.getElementById('wppm_db_workload_head');
          if (!head) { return; }
          var link = document.createElement('a');
          link.href = '#';
          link.className = 'wppm-view-all';
          link.setAttribute('aria-expanded', 'false');
          link.setAttribute('aria-controls', 'wppm_db_workload_list');
          link.textContent = <?php echo wp_json_encode(__('View All', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
          link.addEventListener('click', function(e){
            e.preventDefault();
            var open = link.getAttribute('aria-expanded') !== 'true';
            document.querySelectorAll('#wppm_db_workload_list .wppm-db-wl-extra').forEach(function(li){ li.hidden = !open; });
            link.setAttribute('aria-expanded', open ? 'true' : 'false');
            link.textContent = open ? <?php echo wp_json_encode(__('Show less', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?> : <?php echo wp_json_encode(__('View All', 'taskbuilder'), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
          });
          head.appendChild(link);
        })();
      </script>
    <?php } ?>
    <ul class="wppm-workload-list" id="wppm_db_workload_list">
    <?php
    if($wppm_db_wl_shown === 0){ ?>
          <li class="wppm-db-empty"><span class="dashicons dashicons-smiley"></span><?php echo esc_html__('No open tasks are assigned right now.', 'taskbuilder'); ?></li>
    <?php }
    if(!empty($workloads)){
      $wppm_db_wl_index = 0;
      foreach($workloads as $workload){
        $wppm_db_wl_index++;
        $percent = 0;
        if($max_tasks > 0){
            $percent = ($workload->total_tasks / $max_tasks) * 100;
        }
        $color = '#4CAF50';
        if($percent > 80){
            $color = '#ff4d4d';
        }elseif($percent > 50){
            $color = '#ffa500';
        }?>
          <li<?php echo ($wppm_db_wl_index > $wppm_db_wl_shown) ? ' class="wppm-db-wl-extra" hidden' : ''; ?>>
              <span class="wppm-db-wl-user"><?php echo get_avatar($workload->ID, 28, 'mysteryman'); ?><span class="wppm-db-wl-name"><?php echo esc_html($workload->display_name); ?></span></span>
              <div class="wppm-workload-bar">
                  <div class="wppm-progress" style="width:<?php echo esc_attr($percent); ?>%; background:<?php echo esc_attr($color); ?>"></div>
              </div>
              <span class="wppm-db-wl-count" title="<?php echo esc_attr__('Open tasks', 'taskbuilder'); ?>"><?php echo esc_html($workload->total_tasks); ?></span>
          </li>
    <?php }
    } ?>
    </ul>
  </div>
  </div>
</div>
</div>
<script type="text/javascript">
  jQuery(document).ready(function() {
    var table = jQuery('#tbl_my_tasks').DataTable({
      "paging":   false,
      "ordering": false,
      "info":     false,
      "searching": false,
      "language": {
          "emptyTable": "<?php echo esc_html_e('No tasks found','taskbuilder'); ?>"
        }
    });
    var table = jQuery('#tbl_todays_tasks').DataTable({
      "paging":   false,
      "ordering": false,
      "info":     false,
      "searching": false,
      "language": {
          "emptyTable": "<?php echo esc_html_e('No tasks found','taskbuilder'); ?>"
        }
    });
    var proj_table = jQuery('#tbl_active_projects').DataTable({
      "paging":   false,
      "ordering": false,
      "info":     false,
      "searching": false,
      "language": {
          "emptyTable": "<?php echo esc_html_e('No Projects found','taskbuilder'); ?>"
        }
    });
    jQuery('div.dataTables_filter input', proj_table.table().container()).focus();	
    var upcoming_tasks_table = jQuery('#tbl_upcoming_tasks').DataTable({
      "paging":   false,
      "ordering": false,
      "info":     false,
      "searching": false,
      "language": {
          "emptyTable": "<?php echo esc_html_e('No Upcoming Tasks found','taskbuilder'); ?>"
        }
    });
    //jQuery('div.dataTables_filter input', upcoming_tasks_table.table().container()).focus();	
    var ctx = document.getElementById('wppm_task_chart').getContext('2d');
    var wppm_task_chart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($labels); ?>,
            datasets: [{
                data:<?php echo json_encode($data); ?>,
                backgroundColor: [
                    <?php 
                      foreach($task_bg_colors as $color){
                        echo "'".esc_attr($color)."',";
                      }
                    ?>
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '66%',
            borderColor: '#ffffff',
            borderWidth: 2,
            hoverOffset: 6,
            plugins: {
                legend: { display: false }
            }
        }
    });
    var ctx = document.getElementById('wppm_project_chart').getContext('2d');
    var wppm_project_chart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($project_labels); ?>,
            datasets: [{
                data: <?php echo json_encode($project_data); ?>,
                backgroundColor: [
                    <?php 
                      foreach($project_bg_colors as $color){
                        echo "'".esc_attr($color)."',";
                      }
                    ?>
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '66%',
            borderColor: '#ffffff',
            borderWidth: 2,
            hoverOffset: 6,
            plugins: {
                legend: { display: false }
            }
        }
    });
    // HTML legends (with counts) replace the built-in ones; clicking a row still hides/shows that slice.
    [[wppm_project_chart, 'wppm_project_chart_legend'], [wppm_task_chart, 'wppm_task_chart_legend']].forEach(function(pair){
      jQuery('#' + pair[1]).on('click', 'button', function(){
        var chart = pair[0], i = parseInt(jQuery(this).data('index'), 10);
        chart.toggleDataVisibility(i);
        chart.update();
        var on = chart.getDataVisibility(i);
        jQuery(this).toggleClass('is-off', !on).attr('aria-pressed', on ? 'true' : 'false');
      });
    });
} );
jQuery(document).on('click','.wppm-task-row',function(){
    var task_id = jQuery(this).data('task');
    var project_id = jQuery(this).data('project');
    event.stopPropagation();
    window.location.href = '<?php echo admin_url("admin.php?page=wppm-tasks"); ?>' + '&task_id=' + task_id;
});
jQuery(document).on('click','.wppm-project-row',function(){
    var project_id = jQuery(this).data('project');
    event.stopPropagation();
    window.location.href = '<?php echo admin_url("admin.php?page=wppm-projects"); ?>' + '&project_id=' + project_id;
});
</script>
<style type="text/css">
  #wpfooter{
    display: none;
  }
</style>