<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$current_view = 'kanban';
// Columns follow the order set in Settings > Project Statuses (drag to reorder); id breaks ties.
$wppm_kanban_statuses = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_project_statuses ORDER BY load_order ASC, id ASC" );
$appearance_settings = get_option("wppm-ap-project-list");
$wppm_date_setting = get_option('wppm_date_setting');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$search_tag = isset($_POST['project_search']) ? sanitize_text_field($_POST['project_search']) : '';
$filter_by = isset($_POST['wppm_project_filter']) ? sanitize_text_field($_POST['wppm_project_filter']) : "all";
$is_archieved = !empty($_POST['is_archieved']) ? 1 : 0;
$current_date = wp_date('Y-m-d');
$cu_id = esc_sql($current_user->ID);
$is_admin = ( $wppm_current_user_capability === 'wppm_admin' || current_user_can('manage_options') ) ? 1 : 0;

// Reuse the same persisted filter cookie the list view writes, ignoring its sort/order/per_page fields.
$pl_filters_cookie = isset( $_COOKIE['wppm_proj_filters'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wppm_proj_filters'] ) ) : '';
$pl_filters_arr = array();
if(!empty($pl_filters_cookie)){
  $decoded = json_decode($pl_filters_cookie, true);
  if(is_array($decoded)){
    $pl_filters_arr = $decoded;
  }
}
$search_tag = isset($_POST['project_search']) ? sanitize_text_field($_POST['project_search']) : ( isset($pl_filters_arr['search']) ? sanitize_text_field($pl_filters_arr['search']) : '' );
$filter_by = isset($_POST['wppm_project_filter']) ? sanitize_text_field($_POST['wppm_project_filter']) : ( isset($pl_filters_arr['filter']) ? sanitize_text_field($pl_filters_arr['filter']) : 'all' );

// Same advanced filter (created by / assigned / category / date range) the list view supports.
if ( isset( $_POST['filters'] ) ) {
  if ( is_string( $_POST['filters'] ) ) {
    $advanced_filter = json_decode( stripslashes( sanitize_text_field( wp_unslash( $_POST['filters'] ) ) ), true );
  } elseif ( is_array( $_POST['filters'] ) ) {
    $raw_filters = wp_unslash( $_POST['filters'] );
    $advanced_filter = array(
      'created_by' => array_map( 'absint', (array) ( $raw_filters['created_by'] ?? array() ) ),
      'assigned'   => array_map( 'absint', (array) ( $raw_filters['assigned'] ?? array() ) ),
      'category'   => array_map( 'absint', (array) ( $raw_filters['category'] ?? array() ) ),
      'start_date' => sanitize_text_field( $raw_filters['start_date'] ?? '' ),
      'end_date'   => sanitize_text_field( $raw_filters['end_date'] ?? '' ),
    );
  } else {
    $advanced_filter = array();
  }
} elseif ( ! empty( $_COOKIE['tb_proj_list_filters'] ) ) {
  $advanced_filter = json_decode( stripslashes( sanitize_text_field( wp_unslash( $_COOKIE['tb_proj_list_filters'] ) ) ), true );
} else {
  $advanced_filter = array();
}
if ( ! is_array( $advanced_filter ) ) {
  $advanced_filter = array();
}

// Pagination: cards per column per page (shares the list view's "Per page" choice).
$wppm_kb_allowed_per_page = array(10,20,50,100);
$wppm_kb_per_page = isset($_POST['per_page']) ? intval(sanitize_text_field(wp_unslash($_POST['per_page']))) : ( isset($pl_filters_arr['per_page']) ? intval($pl_filters_arr['per_page']) : 20 );
if(!in_array($wppm_kb_per_page, $wppm_kb_allowed_per_page, true)){
  $wppm_kb_per_page = 20;
}
$wppm_kb_page_no = isset($_POST['page_no']) ? max(0, intval(sanitize_text_field(wp_unslash($_POST['page_no'])))) : 0;

$filters = array(
  'sort_by' => isset($pl_filters_arr['sort_by']) ? $pl_filters_arr['sort_by'] : 'project_name',
  'order' => isset($pl_filters_arr['order']) ? $pl_filters_arr['order'] : 'ASC',
  'search'=>$search_tag,
  'filter'=>$filter_by,
  'per_page'=>$wppm_kb_per_page
);
setcookie('wppm_proj_filters',wp_json_encode( $filters ),time() + 3600);

// A specific status filter (1-4) restricts which column(s) are shown, since columns already segment by status.
$wppm_kanban_only_status = in_array($filter_by, array('1','2','3','4'), true) ? intval($filter_by) : 0;

$wppm_kanban_where = "1=1";
if($filter_by == 'unassigned'){
  $wppm_kanban_where = "Project.users=''";
} elseif($filter_by == 'mine'){
  $wppm_kanban_where = "(FIND_IN_SET('$current_user->ID',Project.users)>0)";
} elseif($filter_by == 'overdue'){
  $wppm_kanban_where = "Project.status!='4' AND (CAST(Project.end_date AS DATE)) < '$current_date' AND Project.end_date NOT IN ('0000-00-00','0000-00-00 00:00:00')";
} elseif($filter_by == 'active'){
  // Same as the "Active Projects" stat card: everything not completed and not archived.
  $wppm_kanban_where = "Project.status!='4' AND Project.is_archived = 0";
} elseif($wppm_kanban_only_status){
  $wppm_kanban_where = "Project.status='".esc_sql($wppm_kanban_only_status)."'";
}

// Settings > General "Default Show/hide completed status's projects": like the list view,
// every filter that does not ask for a status on purpose (All, Mine, Unassigned, ...) leaves
// completed projects (and so the Completed column) out when set to Hide.
$wppm_kb_hide_completed = ( ! in_array( (string) $filter_by, array('1','2','3','4'), true ) && get_option('wppm_hide_completed_status_proj') == 0 );
if($wppm_kb_hide_completed){
  $wppm_kanban_where .= " AND Project.status != '4'";
}

// Same "hide these statuses from the frontend" setting the list view honors.
$wppm_kb_is_frontend = ( isset($_POST['is_frontend']) && sanitize_text_field($_POST['is_frontend']) == 1 ) ? 1 : 0;
$wppm_hide_proj_statuses_from_frontend = get_option('wppm_hide_proj_statuses_from_frontend');
$wppm_hide_proj_statuses_from_frontend = !empty($wppm_hide_proj_statuses_from_frontend) ? explode(",", $wppm_hide_proj_statuses_from_frontend) : array();
if($wppm_kb_is_frontend && !empty($wppm_hide_proj_statuses_from_frontend)){
  foreach($wppm_hide_proj_statuses_from_frontend as $wppm_kb_hidden_status){
    $wppm_kanban_where .= " AND Project.status != '".esc_sql($wppm_kb_hidden_status)."'";
  }
}

$wppm_kb_advanced_conditions = array();
if ( ! empty( $advanced_filter['created_by'] ) ) {
  $wppm_kb_created_by_ids = array_map( 'intval', (array) $advanced_filter['created_by'] );
  $wppm_kb_advanced_conditions[] = "Project.created_by IN (" . implode( ',', $wppm_kb_created_by_ids ) . ")";
}
if ( ! empty( $advanced_filter['assigned'] ) ) {
  $wppm_kb_assigned_ids = array_map( 'intval', (array) $advanced_filter['assigned'] );
  $wppm_kb_assigned_sql = array();
  foreach ( $wppm_kb_assigned_ids as $wppm_kb_assigned_id ) {
    $wppm_kb_assigned_sql[] = "FIND_IN_SET('$wppm_kb_assigned_id', Project.users)";
  }
  $wppm_kb_advanced_conditions[] = "(" . implode( ' OR ', $wppm_kb_assigned_sql ) . ")";
}
if ( ! empty( $advanced_filter['category'] ) ) {
  $wppm_kb_filter_category_ids = array_map( 'intval', (array) $advanced_filter['category'] );
  $wppm_kb_advanced_conditions[] = "Project.cat_id IN (" . implode( ',', $wppm_kb_filter_category_ids ) . ")";
}
if ( ! empty( $advanced_filter['start_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $advanced_filter['start_date'] ) ) {
  $wppm_kb_advanced_conditions[] = $wpdb->prepare( "(CAST(Project.start_date AS DATE)) >= %s", $advanced_filter['start_date'] );
}
if ( ! empty( $advanced_filter['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $advanced_filter['end_date'] ) ) {
  $wppm_kb_advanced_conditions[] = $wpdb->prepare( "(CAST(Project.end_date AS DATE)) <= %s", $advanced_filter['end_date'] );
}
if ( ! empty( $wppm_kb_advanced_conditions ) ) {
  $wppm_kanban_where .= " AND " . implode( " AND ", $wppm_kb_advanced_conditions );
}

if($is_admin){
  $where = " WHERE $wppm_kanban_where AND Project.is_archived = ".( $is_archieved ? 1 : 0 );
} else {
  $where = $wpdb->prepare(
      " WHERE $wppm_kanban_where AND Project.is_archived = %d AND (
          FIND_IN_SET(%d, Project.users) > 0
          OR Project.created_by = %d
          OR EXISTS (
              SELECT 1 FROM {$wpdb->prefix}wppm_project_meta pm
              WHERE pm.project_id = Project.id AND pm.meta_key = 'public_project' AND pm.meta_value = 1
          )
      )",
      $is_archieved ? 1 : 0,
      $current_user->ID,
      $cu_id
  );
}
if(!empty($search_tag)){
  $search_tag_text = '%' . $wpdb->esc_like($search_tag) . '%';
  // Search by ID too: "12" or "#12" also matches the project with that ID.
  $wppm_search_id_sql = preg_match( '/^#?\s*(\d+)$/', trim( (string) $search_tag ), $wppm_search_id_m ) ? $wpdb->prepare( 'Project.id = %d OR ', $wppm_search_id_m[1] ) : '';
  $where .= $wpdb->prepare(" AND ({$wppm_search_id_sql}Project.project_name LIKE %s)", $search_tag_text);
}
$where = apply_filters('wppm_project_kanban_query_where', $where, $wppm_kanban_where, $search_tag);
$query = "SELECT Project.* FROM {$wpdb->prefix}wppm_project AS Project" . $where . " GROUP BY Project.id ORDER BY Project.project_name ASC";
$query = apply_filters('wppm_project_kanban_query', $query);
$wppm_kanban_projects = $wpdb->get_results($query);

$wppm_kanban_by_status = array();
if(!empty($wppm_kanban_projects)){
  foreach($wppm_kanban_projects as $kp){
    $wppm_kanban_by_status[$kp->status][] = $kp;
  }
}

// Page through every column together: page N shows cards N*per_page.. of each column,
// and the number of pages comes from the longest visible column.
$wppm_kb_column_totals = array();
$wppm_kb_max_column = 0;
foreach($wppm_kanban_statuses as $wppm_kb_status){
  if($wppm_kanban_only_status && (int)$wppm_kb_status->id !== $wppm_kanban_only_status){ continue; }
  if($wppm_kb_hide_completed && (int)$wppm_kb_status->id === 4){ continue; }
  if($wppm_kb_is_frontend && in_array((string)$wppm_kb_status->id, $wppm_hide_proj_statuses_from_frontend, true)){ continue; }
  $wppm_kb_column_totals[$wppm_kb_status->id] = isset($wppm_kanban_by_status[$wppm_kb_status->id]) ? count($wppm_kanban_by_status[$wppm_kb_status->id]) : 0;
  $wppm_kb_max_column = max($wppm_kb_max_column, $wppm_kb_column_totals[$wppm_kb_status->id]);
}
$wppm_kb_total_pages = (int) ceil($wppm_kb_max_column / $wppm_kb_per_page);
if($wppm_kb_total_pages > 0 && $wppm_kb_page_no > $wppm_kb_total_pages - 1){
  $wppm_kb_page_no = $wppm_kb_total_pages - 1;
}
$wppm_kb_current_page = $wppm_kb_page_no + 1;
$wppm_kb_visible_projects = array();
foreach($wppm_kanban_by_status as $wppm_kb_status_id => $wppm_kb_status_projects){
  $wppm_kanban_by_status[$wppm_kb_status_id] = array_slice($wppm_kb_status_projects, $wppm_kb_page_no * $wppm_kb_per_page, $wppm_kb_per_page);
  $wppm_kb_visible_projects = array_merge($wppm_kb_visible_projects, $wppm_kanban_by_status[$wppm_kb_status_id]);
}
// Page numbers to show: first, last, and two either side of the current page.
$wppm_kb_pages_window = array();
for($wppm_kb_p = 1; $wppm_kb_p <= $wppm_kb_total_pages; $wppm_kb_p++){
  if($wppm_kb_p == 1 || $wppm_kb_p == $wppm_kb_total_pages || ($wppm_kb_p >= $wppm_kb_current_page - 2 && $wppm_kb_p <= $wppm_kb_current_page + 2)){
    $wppm_kb_pages_window[] = $wppm_kb_p;
  } elseif(end($wppm_kb_pages_window) !== '...'){
    $wppm_kb_pages_window[] = '...';
  }
}

// Lookup maps + batched task counts built once up front so the card loop
// below never has to re-query per-project categories/task counts (avoids
// N+1 queries when the board has many cards).
$categories = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_project_categories" );
$wppm_kb_category_map = array();
if(!empty($categories)){
  foreach($categories as $wppm_kb_cat_row){
    $wppm_kb_category_map[(int)$wppm_kb_cat_row->id] = $wppm_kb_cat_row->name;
  }
}

// Data for the shared header's advanced-filter panel (created by / co-workers).
$pb_users = get_users(array(
    'orderby' => 'display_name',
    'order'   => 'ASC'
));
$assigned_project_users = $wpdb->get_col( "SELECT DISTINCT users FROM {$wpdb->prefix}wppm_project WHERE users != ''" );
$all_assigned_proj_users = array();
foreach ( $assigned_project_users as $wppm_kb_assigned_row ) {
    foreach ( explode( ',', $wppm_kb_assigned_row ) as $wppm_kb_uid ) {
        $wppm_kb_uid = trim( $wppm_kb_uid );
        if ( $wppm_kb_uid !== '' ) {
            $all_assigned_proj_users[] = $wppm_kb_uid;
        }
    }
}
$all_assigned_proj_users = array_unique( $all_assigned_proj_users );
$wppm_kb_task_counts = array();
if(!empty($wppm_kb_visible_projects)){
  $wppm_kb_ids = array_filter(array_map(function($wppm_kb_row){ return absint($wppm_kb_row->id); }, $wppm_kb_visible_projects));
  if(!empty($wppm_kb_ids)){
    $wppm_kb_ids_in = implode(',', $wppm_kb_ids);
    if($is_admin){
      $wppm_kb_tc_rows = $wpdb->get_results("SELECT project, COUNT(*) AS cnt FROM {$wpdb->prefix}wppm_task WHERE project IN ($wppm_kb_ids_in) GROUP BY project");
    } else {
      $wppm_kb_tc_query = "SELECT Task.project, COUNT(*) AS cnt FROM
          ( SELECT Task.*
          FROM {$wpdb->prefix}wppm_task AS Task
          Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
          Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
          Left join {$wpdb->prefix}wppm_project_meta proj_meta ON proj.id = proj_meta.project_id
          where Task.project IN ($wppm_kb_ids_in) AND ((FIND_IN_SET('$cu_id',Task.users)>0) OR (Task.created_by= '$cu_id') OR (proj_users.user_id = '$cu_id' AND proj_users.role_id = 1 ) OR (proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR ( Task.project = proj.id AND proj.created_by='$cu_id')) Group by Task.id ) AS Task
          GROUP BY Task.project";
      $wppm_kb_tc_rows = $wpdb->get_results($wppm_kb_tc_query);
    }
    if(!empty($wppm_kb_tc_rows)){
      foreach($wppm_kb_tc_rows as $wppm_kb_tc_row){
        $wppm_kb_task_counts[(int)$wppm_kb_tc_row->project] = (int)$wppm_kb_tc_row->cnt;
      }
    }
  }
}

/**
 * Stat cards (identical logic to the list view, kept in sync deliberately).
 */
$stat_current_date = $current_date;
if($is_admin){
  $stat_where = "Project.is_archived = ".( $is_archieved ? 1 : 0 );
} else {
  $stat_where = $wpdb->prepare(
      "Project.is_archived = %d AND (
          FIND_IN_SET(%d, Project.users) > 0
          OR Project.created_by = %d
          OR EXISTS (
              SELECT 1 FROM {$wpdb->prefix}wppm_project_meta pm
              WHERE pm.project_id = Project.id AND pm.meta_key = 'public_project' AND pm.meta_value = 1
          )
      )",
      $is_archieved ? 1 : 0,
      $current_user->ID,
      $cu_id
  );
}
// Add-ons (e.g. BuddyPress groups) can limit the stat cards / header count like the list itself.
$stat_where = apply_filters( 'wppm_project_stats_where', $stat_where, $is_archieved );
// "Hide completed projects" (Settings > General) leaves them out of the Total card too, so it
// matches the list; the Completed card keeps its count (it is how the hidden ones are reached).
$stat_total_expr = ( get_option('wppm_hide_completed_status_proj') == 0 ) ? "SUM(CASE WHEN Project.status != 4 THEN 1 ELSE 0 END)" : "COUNT(*)";
$stat_row = $wpdb->get_row(
    "SELECT
        $stat_total_expr AS total_count,
        SUM(CASE WHEN Project.status != 4 AND Project.is_archived = 0 THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN Project.status = 4 THEN 1 ELSE 0 END) AS completed_count,
        SUM(CASE WHEN Project.status != 4 AND Project.end_date < '$stat_current_date' AND Project.end_date NOT IN ('0000-00-00','0000-00-00 00:00:00') THEN 1 ELSE 0 END) AS overdue_count
     FROM {$wpdb->prefix}wppm_project AS Project
     WHERE $stat_where"
);
$stat_total = !empty($stat_row->total_count) ? intval($stat_row->total_count) : 0;
$stat_active = !empty($stat_row->active_count) ? intval($stat_row->active_count) : 0;
$stat_completed = !empty($stat_row->completed_count) ? intval($stat_row->completed_count) : 0;
$stat_overdue = !empty($stat_row->overdue_count) ? intval($stat_row->overdue_count) : 0;

$new_status_name = $wpdb->get_var( "SELECT name FROM {$wpdb->prefix}wppm_project_statuses where id='".esc_sql(1)."'" );
$inp_status_name = $wpdb->get_var( "SELECT name FROM {$wpdb->prefix}wppm_project_statuses where id='".esc_sql(2)."'" );
$hold_status_name = $wpdb->get_var( "SELECT name FROM {$wpdb->prefix}wppm_project_statuses where id='".esc_sql(3)."'" );
$completed_status_name = $wpdb->get_var( "SELECT name FROM {$wpdb->prefix}wppm_project_statuses where id='".esc_sql(4)."'" );
$new_style = (!empty($new_status_name))? "display:inline" :"display:none;";
$inp_status_style = (!empty($inp_status_name))? "display:inline" :"display:none;";
$hold_status_style = (!empty($hold_status_name))? "display:inline" :"display:none;";
$complete_status_style = (!empty($completed_status_name))? "display:inline" :"display:none;";

include WPPM_ABSPATH.'includes/admin/projects/wppm_projects_list_header.php';
?>
      <div class="wppm-pl-kanban-board" id="wppm_project_kanban_board">
        <?php foreach($wppm_kanban_statuses as $wppm_kb_status){
          if($wppm_kanban_only_status && (int)$wppm_kb_status->id !== $wppm_kanban_only_status){
            continue;
          }
          if($wppm_kb_hide_completed && (int)$wppm_kb_status->id === 4){
            continue;
          }
          if($wppm_kb_is_frontend && in_array((string)$wppm_kb_status->id, $wppm_hide_proj_statuses_from_frontend, true)){
            continue;
          }
          $wppm_kb_col_projects = isset($wppm_kanban_by_status[$wppm_kb_status->id]) ? $wppm_kanban_by_status[$wppm_kb_status->id] : array();
          ?>
          <div class="wppm-pl-kanban-col" style="--kb-status:<?php echo esc_attr($wppm_kb_status->bg_color);?>;">
            <div class="wppm-pl-kanban-col-head" style="border-top-color:<?php echo esc_attr($wppm_kb_status->bg_color);?>">
              <span class="wppm-pl-kanban-col-dot" style="background-color:<?php echo esc_attr($wppm_kb_status->bg_color);?>"></span>
              <span class="wppm-pl-kanban-col-title"><?php echo esc_html($wppm_kb_status->name); ?></span>
              <span class="wppm-pl-kanban-col-count"><?php echo esc_html(isset($wppm_kb_column_totals[$wppm_kb_status->id]) ? $wppm_kb_column_totals[$wppm_kb_status->id] : count($wppm_kb_col_projects)); ?></span>
            </div>
            <div class="wppm-pl-kanban-col-body" id="wppm_proj_card_body_container_<?php echo esc_attr($wppm_kb_status->id); ?>">
              <?php
              foreach($wppm_kb_col_projects as $wppm_kb_project){
                $wppm_kb_pid = absint($wppm_kb_project->id);
                $wppm_kb_category = '';
                if(!empty($wppm_kb_project->cat_id)){
                  $wppm_kb_cat_id = absint($wppm_kb_project->cat_id);
                  $wppm_kb_category = isset($wppm_kb_category_map[$wppm_kb_cat_id]) ? $wppm_kb_category_map[$wppm_kb_cat_id] : '';
                }
                $wppm_kb_no_of_tasks = isset($wppm_kb_task_counts[$wppm_kb_pid]) ? $wppm_kb_task_counts[$wppm_kb_pid] : 0;
                $wppm_kb_no_of_tasks = apply_filters('wppm_no_of_task_proj_list_query',$wppm_kb_no_of_tasks,$wppm_kb_project->id);
                $wppm_kb_avatar_palette = array('#eef2ff|#4f46e5','#fce7f3|#db2777','#dcfce7|#16a34a','#fef3c7|#d97706','#e0f2fe|#0284c7','#f3e8ff|#9333ea','#ffe4e6|#e11d48','#e2e8f0|#475569');
                $wppm_kb_avatar_key = abs(crc32($wppm_kb_project->project_name.$wppm_kb_pid)) % count($wppm_kb_avatar_palette);
                list($wppm_kb_avatar_bg,$wppm_kb_avatar_fg) = explode('|',$wppm_kb_avatar_palette[$wppm_kb_avatar_key]);
                $wppm_kb_avatar_letter = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr(trim($wppm_kb_project->project_name),0,1)) : strtoupper(substr(trim($wppm_kb_project->project_name),0,1));
                $wppm_kb_end_date = '';
                $wppm_kb_overdue = false;
                if(!empty($wppm_kb_project->end_date) && $wppm_kb_project->end_date != '0000-00-00 00:00:00'){
                  $wppm_kb_peDate = new DateTime($wppm_kb_project->end_date);
                  $wppm_kb_end_date = $wppm_kb_peDate->format(!empty($wppm_date_setting) ? $wppm_date_setting : 'Y-m-d');
                  if($wppm_kb_project->status != 4 && $wppm_kb_peDate->format('Y-m-d') < $current_date){
                    $wppm_kb_overdue = true;
                  }
                }
                $wppm_kb_users = array_filter(explode(",", (string) $wppm_kb_project->users));
                $wppm_kb_can_delete = ($current_user->ID && $current_user->has_cap('manage_options')) || $wppm_current_user_capability == 'wppm_admin' || ($wppm_kb_project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || $wppmfunction->has_project_permission('delete_project',$wppm_kb_pid);
                ?>
                <div class="wppm-pl-kanban-card<?php echo $wppm_kb_overdue ? ' is-overdue' : ''; ?><?php echo (int) $wppm_kb_project->status === 4 ? ' is-done' : ''; ?>" id="wppm_proj_draggable_card_<?php echo esc_attr($wppm_kb_pid); ?>" onclick="wppm_open_project(<?php echo esc_attr($wppm_kb_pid); ?>)">
                  <div class="wppm-pl-kanban-card-top">
                    <span class="wppm-pl-project-avatar" style="background-color:<?php echo esc_attr($wppm_kb_avatar_bg); ?>; color:<?php echo esc_attr($wppm_kb_avatar_fg); ?>"><?php echo esc_html($wppm_kb_avatar_letter); ?></span>
                    <span class="wppm-pl-kanban-card-name"><?php echo esc_html($wppm_kb_project->project_name); ?></span>
                    <div class="wppm-pl-kanban-card-menu">
                      <span class="wppm-pl-kanban-card-menu-btn" onclick="event.stopPropagation(); wppm_toggle_kanban_card_menu(event, <?php echo esc_attr($wppm_kb_pid); ?>);"><span class="dashicons dashicons-ellipsis"></span></span>
                      <div class="wppm-pl-kanban-card-menu-dropdown" id="wppm_kanban_card_menu_<?php echo esc_attr($wppm_kb_pid); ?>">
                        <div class="wppm-pl-kanban-menu-item" onclick="event.stopPropagation(); wppm_close_kanban_card_menus(); wppm_open_project(<?php echo esc_attr($wppm_kb_pid); ?>);"><span class="dashicons dashicons-edit"></span><?php echo esc_html_e('Edit','taskbuilder'); ?></div>
                        <?php if($wppm_kb_can_delete){ ?>
                        <div class="wppm-pl-kanban-menu-item danger" onclick="event.stopPropagation(); wppm_close_kanban_card_menus(); wppm_delete_project(<?php echo esc_attr($wppm_kb_pid); ?>);"><span class="dashicons dashicons-trash"></span><?php echo esc_html_e('Delete','taskbuilder'); ?></div>
                        <?php } ?>
                      </div>
                    </div>
                  </div>
                  <span class="wppm-pl-project-id">#<?php echo esc_html($wppm_kb_pid); ?></span>
                  <div class="wppm-pl-kanban-card-meta">
                    <?php if(!empty($wppm_kb_category)){ ?><span class="wppm-pl-chip"><?php echo esc_html($wppm_kb_category); ?></span><?php } ?>
                    <span class="wppm-pl-chip wppm-pl-chip-tasks"><?php echo esc_html($wppm_kb_no_of_tasks ? $wppm_kb_no_of_tasks : 0); ?>&nbsp;<?php echo esc_html_e('Tasks','taskbuilder'); ?></span>
                  </div>
                  <div class="wppm-pl-kanban-card-footer">
                    <div class="wppm-pl-kanban-card-users">
                      <?php $wppm_kb_i=0; foreach($wppm_kb_users as $wppm_kb_user){
                        $wppm_kb_i++;
                        if($wppm_kb_i > 4){ break; }
                        $wppm_kb_user_info = get_user_by('id', $wppm_kb_user);
                        if(!empty($wppm_kb_user_info)){ ?>
                          <a href="#" title="<?php echo esc_html($wppm_kb_user_info->display_name); ?>"><?php echo get_avatar($wppm_kb_user_info->ID, 22, "mysteryman"); ?></a>
                        <?php }
                      } ?>
                    </div>
                    <?php if(!empty($wppm_kb_end_date)){ ?>
                      <span class="wppm-pl-kanban-card-date<?php echo $wppm_kb_overdue ? ' overdue' : ''; ?>"><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html($wppm_kb_end_date); ?></span>
                    <?php } ?>
                  </div>
                </div>
              <?php } ?>
              <?php if(empty($wppm_kb_col_projects)){ ?>
                <div class="wppm-pl-kanban-empty"><?php echo esc_html_e('No projects','taskbuilder'); ?></div>
              <?php } ?>
            </div>
          </div>
        <?php } ?>
      </div>
      <div class="row wppm_proj_pagination_container wppm-pl-pagination-bar wppm-pl-kanban-pagination">
        <div class="col-sm-4 wppm-pl-pagination-summary">
          <?php
          /* translators: 1: current page, 2: total pages, 3: number of projects */
          echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d projects)', 'taskbuilder' ), $wppm_kb_total_pages ? $wppm_kb_current_page : 0, $wppm_kb_total_pages, count( (array) $wppm_kanban_projects ) ) );
          ?>
        </div>
        <div class="col-sm-4">
          <div class="wppm_proj_pagination" style="<?php echo ($wppm_kb_total_pages > 1) ? 'display:flex;' : 'display:none;'; ?>">
            <?php if($wppm_kb_page_no > 0){ ?>
              <a class="wppm_pagination_prev wppm-pl-page-arrow" onclick="return wppm_load_project_kanban_page(<?php echo esc_attr($wppm_kb_page_no - 1); ?>,'<?php echo esc_attr($is_archieved); ?>');"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
            <?php } ?>
            <span class="wppm-pl-page-numbers">
              <?php foreach($wppm_kb_pages_window as $wppm_kb_page_item){
                if($wppm_kb_page_item === '...'){ ?>
                  <span class="wppm-pl-page-ellipsis">&hellip;</span>
                <?php } else { ?>
                  <a class="wppm-pl-page-number<?php echo ($wppm_kb_page_item == $wppm_kb_current_page) ? ' active' : ''; ?>" onclick="return wppm_load_project_kanban_page(<?php echo esc_attr($wppm_kb_page_item - 1); ?>,'<?php echo esc_attr($is_archieved); ?>');"><?php echo esc_html($wppm_kb_page_item); ?></a>
                <?php }
              } ?>
            </span>
            <?php if($wppm_kb_current_page < $wppm_kb_total_pages){ ?>
              <a class="wppm_pagination_next wppm-pl-page-arrow" onclick="return wppm_load_project_kanban_page(<?php echo esc_attr($wppm_kb_page_no + 1); ?>,'<?php echo esc_attr($is_archieved); ?>');"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
            <?php } ?>
          </div>
        </div>
        <div class="col-sm-4 wppm-pl-per-page">
          <label for="wppm_pl_kanban_per_page_select"><?php echo esc_html_e('Per column','taskbuilder'); ?></label>
          <select id="wppm_pl_kanban_per_page_select" onchange="return wppm_load_project_kanban_page(0,'<?php echo esc_attr($is_archieved); ?>',this.value);">
            <?php foreach($wppm_kb_allowed_per_page as $wppm_kb_pp_option){ ?>
              <option value="<?php echo esc_attr($wppm_kb_pp_option); ?>" <?php echo ($wppm_kb_per_page == $wppm_kb_pp_option) ? 'selected' : ''; ?>><?php echo esc_html($wppm_kb_pp_option); ?></option>
            <?php } ?>
          </select>
        </div>
      </div>
      <input type="hidden" id="wppm_proj_kanban_page_no" value="<?php echo esc_attr($wppm_kb_page_no); ?>">
      <input type="hidden" id="wppm_proj_kanban_is_archived" value="<?php echo esc_attr($is_archieved); ?>">
      <?php wp_nonce_field('wppm_project_drag_and_drop_card','wppm_project_drag_and_drop_card_ajax_nonce'); ?>
    </div>
  </div>
</form>
<script type="text/javascript">
  jQuery( document ).ready( function( jQuery ) {
    dragula([
      <?php foreach($wppm_kanban_statuses as $wppm_kb_status){
        if($wppm_kanban_only_status && (int)$wppm_kb_status->id !== $wppm_kanban_only_status){ continue; }
        if($wppm_kb_hide_completed && (int)$wppm_kb_status->id === 4){ continue; }
        if($wppm_kb_is_frontend && in_array((string)$wppm_kb_status->id, $wppm_hide_proj_statuses_from_frontend, true)){ continue; }
        ?>
        document.getElementById("wppm_proj_card_body_container_<?php echo esc_attr($wppm_kb_status->id) ?>"),
      <?php } ?>
    ], {removeOnSpill: false})
    .on('drop', function (el,target,source) {
      wppm_project_drag_drop_card(el,target,source);
    });

    // Let a normal (vertical) mouse wheel scroll the board horizontally
    // instead of scrolling the page down, whenever the board actually
    // overflows and the gesture is mostly vertical.
    var wppmKanbanBoard = document.getElementById('wppm_project_kanban_board');
    if (wppmKanbanBoard) {
      wppmKanbanBoard.addEventListener('wheel', function (e) {
        if (wppmKanbanBoard.scrollWidth <= wppmKanbanBoard.clientWidth) {
          return;
        }
        if (Math.abs(e.deltaY) <= Math.abs(e.deltaX)) {
          return;
        }
        wppmKanbanBoard.scrollLeft += e.deltaY;
        e.preventDefault();
      }, { passive: false });

      // Click-and-drag panning on the board/column background (not on a
      // card, so dragula's own card drag-and-drop keeps working): dragging
      // the mouse right reveals content further to the right, and vice versa.
      var wppmKanbanPanning = false;
      var wppmKanbanPanStartX = 0;
      var wppmKanbanPanStartScroll = 0;
      wppmKanbanBoard.addEventListener('mousedown', function (e) {
        if (e.target.closest('.wppm-pl-kanban-card, button, a, input, select, textarea')) {
          return;
        }
        wppmKanbanPanning = true;
        wppmKanbanPanStartX = e.pageX;
        wppmKanbanPanStartScroll = wppmKanbanBoard.scrollLeft;
        wppmKanbanBoard.classList.add('wppm-pl-kanban-panning');
      });
      document.addEventListener('mousemove', function (e) {
        if (!wppmKanbanPanning) {
          return;
        }
        e.preventDefault();
        var dx = e.pageX - wppmKanbanPanStartX;
        wppmKanbanBoard.scrollLeft = wppmKanbanPanStartScroll + dx;
      });
      document.addEventListener('mouseup', function () {
        if (wppmKanbanPanning) {
          wppmKanbanPanning = false;
          wppmKanbanBoard.classList.remove('wppm-pl-kanban-panning');
        }
      });
    }

    // Close any open card menu when clicking anywhere outside of it.
    jQuery(document).on('click', function () {
      wppm_close_kanban_card_menus();
    });
  });

  function wppm_toggle_kanban_card_menu(e, id) {
    var menu = document.getElementById('wppm_kanban_card_menu_' + id);
    if (!menu) {
      return;
    }
    var isOpen = menu.classList.contains('show');
    wppm_close_kanban_card_menus();
    if (!isOpen) {
      menu.classList.add('show');
    }
  }

  function wppm_close_kanban_card_menus() {
    document.querySelectorAll('.wppm-pl-kanban-card-menu-dropdown.show').forEach(function (menu) {
      menu.classList.remove('show');
    });
  }
</script>
