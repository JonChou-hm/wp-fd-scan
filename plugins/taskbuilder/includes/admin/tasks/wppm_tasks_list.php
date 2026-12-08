<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
$allowed_task_per_page = array(10,20,50,100);
$task_per_page = 20;
// Never negative: some callers compute page - 1 from an empty page, which gave LIMIT -20,20.
$page_no = isset($_POST['page_no']) ? max(0, intval(sanitize_text_field(wp_unslash($_POST['page_no'])))) : 0;
$project_id = isset($_POST['project_id']) ? intval(sanitize_text_field(wp_unslash($_POST['project_id']))) : "0";
// Shown inside a project (project > Tasks tab): no page header / view toggle / Project filter,
// and its sort / search / filter are remembered separately from the main Tasks page.
$wppm_tl_in_project = !empty($project_id);
$wppm_tl_cookie = $wppm_tl_in_project ? 'wppm_proj_tl_filters' : 'wppm_filters';
$search_tag = isset($_POST['task_search']) ? sanitize_text_field(wp_unslash($_POST['task_search'])) : '';
$order = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) :"ASC";
$sort_by = isset($_POST['sort_by']) ? sanitize_text_field(wp_unslash($_POST['sort_by'])):"task_name";
$filter_by = isset($_POST['wppm_task_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_filter'])) : "all";
if (isset($_POST['filters'])) {
  if (is_string($_POST['filters'])) {
      $advanced_filter = json_decode( stripslashes( sanitize_text_field( wp_unslash($_POST['filters']))),true );
  } elseif (is_array($_POST['filters'])) {
      $raw_filters = wp_unslash($_POST['filters']);
      $advanced_filter = [
          'created_by' => array_map('absint', (array) ($raw_filters['created_by'] ?? [])),
          'assigned'   => array_map('absint', (array) ($raw_filters['assigned'] ?? [])),
          'priority'   => array_map('absint', (array) ($raw_filters['priority'] ?? [])),
          'start_date' => sanitize_text_field($raw_filters['start_date'] ?? ''),
          'end_date'   => sanitize_text_field($raw_filters['end_date'] ?? ''),
      ];
  } else {
      $advanced_filter = [];
  }
}else{
  $advanced_filter = [];
}
///$advanced_filter = isset($_POST['filters']) ? (($_POST['filters'])) : "array()";
$proj_filter = isset($_POST['wppm_proj_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_proj_filter'])) : "0";
$proj_attr = isset($_POST['wppm_project_attr']) ? sanitize_text_field(wp_unslash($_POST['wppm_project_attr'])):"";
$public_projects = isset($_POST['public_projects']) ? sanitize_text_field(wp_unslash($_POST['public_projects'])):"0";
$tb_start_date = isset($_POST['tb_start_date']) ? sanitize_text_field($_POST['tb_start_date']) : '';
$tb_end_date   = isset($_POST['tb_end_date']) ? sanitize_text_field($_POST['tb_end_date']) : '';
$tb_created_by = isset($_POST['tb_created_by']) ? sanitize_text_field($_POST['tb_created_by']) : '';
$page = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])):"";
$priorities = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}wppm_task_priorities ORDER BY id ASC ");
// Only ID + display_name are used (Created By filter); skips building a full
// WP_User object and loading user meta for every account on large sites.
$users = get_users(array(
    'orderby' => 'display_name',
    'order'   => 'ASC',
    'fields'  => array( 'ID', 'display_name' ),
));
$assigned_users = $wpdb->get_col( " SELECT DISTINCT users FROM {$wpdb->prefix}wppm_task WHERE users != ''");
$all_assigned = [];
foreach ($assigned_users as $row) {
    $ids = explode(',', $row);
    foreach ($ids as $id) {
        $all_assigned[] = trim($id);
    }
}
$all_assigned = array_unique($all_assigned);
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_create_tasks_coworkers_permission = get_option('wppm_allow_coworkers_create_task');
$orderby_proj_sql = esc_sql(sanitize_sql_orderby( "project_name" ));
$wppm_date_setting = get_option('wppm_date_setting');
$wppm_hide_completed_status_task = get_option('wppm_hide_completed_status_task');
$wppm_hide_task_statuses_from_frontend = get_option('wppm_hide_task_statuses_from_frontend');
$wppm_deafault_time_duration_task = get_option('wppm_display_time_duration_task');
if(!empty($wppm_hide_task_statuses_from_frontend)){
  $wppm_hide_task_statuses_from_frontend = explode(",",$wppm_hide_task_statuses_from_frontend);
} else {
  $wppm_hide_task_statuses_from_frontend = '';
}
$proj_attr = esc_sql($proj_attr);
$is_frontend = 0;
if ( ! empty( $proj_attr ) ) {
    $wppm_proj_attr = $wpdb->prepare(
        ' AND (proj.project_name = %s)',
        $proj_attr
    );
} else {
    $wppm_proj_attr = '';
}
$current_date = wp_date('Y-m-d');
$current_date = esc_sql($current_date );
$cu_id = esc_sql($current_user->ID);
// Archived tasks only on the Archived Tasks page (same rule as the grid/kanban view);
// the "Archived" filter still shows them anywhere, since it skips this clause.
$archived_where = ' AND Task.is_archived = 0';
if ( isset( $page ) && $page === 'wppm-archived-tasks' ) {
    $archived_where = ' AND Task.is_archived = 1';
}
$wppm_task_time = get_option('wppm_task_time');
$query = "SELECT proj.*
FROM {$wpdb->prefix}wppm_project AS proj
LEFT JOIN {$wpdb->prefix}wppm_project_meta AS proj_meta ON proj.id = proj_meta.project_id";
if ( $current_user->has_cap( 'manage_options' ) || $wppm_current_user_capability === 'wppm_admin' ) {
    if ( ! empty( $proj_attr ) ) {
        $where = $wpdb->prepare(
            " WHERE proj.project_name = %s
            GROUP BY proj.id
            ORDER BY $orderby_proj_sql",
            $proj_attr
        );
    } else {
        if ( ! empty( $public_projects ) ) {
            $where = $wpdb->prepare(
                " WHERE proj_meta.meta_key = %s
                AND proj_meta.meta_value = %d
                GROUP BY proj.id
                ORDER BY $orderby_proj_sql",
                'public_project',
                1
            );
        } else {
            $where = " GROUP BY proj.id ORDER BY $orderby_proj_sql";
        }
    }
} else {
    if ( ! empty( $public_projects ) ) {
        $where = $wpdb->prepare(
            " WHERE (
                proj_meta.meta_key = %s
                AND proj_meta.meta_value = %d
            )
            $wppm_proj_attr
            GROUP BY proj.id
            ORDER BY $orderby_proj_sql",
            'public_project',
            1
        );

    } else {
        $where = $wpdb->prepare(
            " WHERE (
                FIND_IN_SET(%d, proj.users)
                OR (
                    proj_meta.meta_key = %s
                    AND proj_meta.meta_value = %d
                )
                OR proj.created_by = %d
            )
            $wppm_proj_attr
            GROUP BY proj.id
            ORDER BY $orderby_proj_sql",
            $current_user->ID,
            'public_project',
            1,
            $cu_id
        );
    }
}
$where = apply_filters('wppm_project_filter_in_task_list_where',$where);
$query.= $where;
$projects = $wpdb->get_results($query);
$appearance_settings = get_option("wppm-ap-task-list");
// Default header colors -> modern light header; customized colors are kept.
$wppm_modern_thead = $wppmfunction->wppm_apply_modern_list_header( $appearance_settings );
// Default zebra stripes -> plain white rows with a soft hover; saved colors are kept.
$wppm_modern_rows = $wppmfunction->wppm_apply_modern_list_rows( $appearance_settings, 'wppm-ap-task-list' );
// Date cells: the date, with the time (if any) small and muted underneath.
$wppm_tl_date_html = function( $value ){
  $parts = explode( ' ', trim( (string) $value ), 2 );
  return '<span class="wppm-tl-date-day">' . esc_html( $parts[0] ) . '</span>' . ( ! empty( $parts[1] ) ? '<small>' . esc_html( $parts[1] ) . '</small>' : '' );
};
$filters = array(
  'sort_by' => $sort_by,
  'order' => $order,
  'search' => $search_tag,
  'filter'=>$filter_by,
  'proj_filter' =>$proj_filter
);
$tl_filters = isset( $_COOKIE[$wppm_tl_cookie] ) ? sanitize_text_field( wp_unslash( $_COOKIE[$wppm_tl_cookie] ) ) : $filters;
$tl_advanced_filters = [];
if ( !empty($_COOKIE['tb_list_filters']) ) {
  $tl_advanced_filters = json_decode(
      stripslashes($_COOKIE['tb_list_filters']),
      true
  );
  if ( ! is_array($tl_advanced_filters) ) {
      $tl_advanced_filters = [];
  }
}
//$tl_advanced_filters = isset( $_COOKIE['wppm_advanced_filters'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wppm_advanced_filters'] ) ) : $tl_advanced_filters;

if(!is_array($tl_filters)){
    $tl_filters  = json_decode($tl_filters);
    $tl_filters_arr = (array) $tl_filters;
} else{
  $tl_filters_arr = $filters;
}
$wppm_tl_filter = "1=1";
$order = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) :$tl_filters_arr['order'];
$sort_by = isset($_POST['sort_by']) ? sanitize_text_field(wp_unslash($_POST['sort_by'])):$tl_filters_arr['sort_by'];
$search_tag = isset($_POST['task_search']) ? sanitize_text_field(wp_unslash($_POST['task_search'])) : $tl_filters_arr['search'];
$filter_by = isset($_POST['wppm_task_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_filter'])) : $tl_filters_arr['filter'];
$proj_filter = isset($_POST['wppm_proj_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_proj_filter'])) : $tl_filters_arr['proj_filter'];
$proj_filter = esc_sql($proj_filter);
// Rows per page: posted value, else the remembered one, else the default.
$task_per_page = isset($_POST['per_page']) ? intval(sanitize_text_field(wp_unslash($_POST['per_page']))) : (isset($tl_filters_arr['per_page']) ? intval($tl_filters_arr['per_page']) : 20);
if(!in_array($task_per_page, $allowed_task_per_page, true)){
  $task_per_page = 20;
}
if($sort_by == ""){
  $sort_by = 'task_name';
}
$filters = array(
  'sort_by' => $sort_by,
  'order' => $order,
  'search'=>$search_tag,
  'filter'=>$filter_by,
  'proj_filter'=>$proj_filter,
  'per_page'=>$task_per_page
);
// Inside a project's Tasks tab this file is included after the project header was printed.
if ( ! headers_sent() ) {
  setcookie($wppm_tl_cookie,wp_json_encode( $filters ),time() + 3600);
}
//setcookie('wppm_advanced_filters',wp_json_encode( $tl_advanced_filters ),time() + 3600);
// Allowed sort columns
$allowed_sort_by = [
    'project'       => 'proj.project_name',
    'status'        => 'task_statuses.name',
    'priority'      => 'task_priorities.name',
    'start_date'    => 'Task.start_date',
    'end_date'      => 'Task.end_date',
    'TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)' => 'TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)',
];

// Resolve sort_by safely
$sort_key = isset($_POST['sort_by'])
    ? sanitize_text_field(wp_unslash($_POST['sort_by']))
    : ($tl_filters_arr['sort_by'] ?? 'task_name');

$sort_by = $allowed_sort_by[$sort_key] ?? 'Task.task_name';
// Resolve order safely
$order = (isset($_POST['order']) && strtoupper(wp_unslash($_POST['order'])) === 'ASC')
    ? 'ASC'
    : 'DESC';

if($filter_by=='all'){
  if($wppm_hide_completed_status_task == 0){
     $wppm_tl_filter = "Task.status!='4'";
  }
}
if($filter_by=='4'){
  $wppm_tl_filter = "Task.status='4'";
}elseif($filter_by=='overdue'){
  $wppm_tl_filter = "Task.status!='4' AND Task.end_date IS NOT NULL AND Task.end_date > '1000-01-01' AND (CAST(Task.end_date AS DATE)) < '$current_date'"; // no due date (0000-00-00) is not overdue
}elseif($filter_by == 'open'){
  // Not completed: the project overview's "Open" count (shown in the dropdown inside a project only).
  $wppm_tl_filter = "Task.status!='4'";
}elseif($filter_by == 'unassigned'){
  $wppm_tl_filter = "Task.users=''";
}elseif($filter_by == '1'){
  $wppm_tl_filter = "Task.status='1'";
}elseif($filter_by == '2'){
  $wppm_tl_filter = "Task.status='2'";
}elseif($filter_by == '3'){
  $wppm_tl_filter = "Task.status='3'";
}elseif($filter_by == 'mine'){
  $wppm_tl_filter = "(FIND_IN_SET('$current_user->ID',Task.users)>0)";
}elseif($filter_by == 'archived'){
  $wppm_tl_filter = "Task.is_archived = 1";
} elseif($filter_by == 'today'){
  $wppm_tl_filter = "DATE(Task.end_date) = CURDATE()";
}elseif($filter_by == 'upcoming'){
  $wppm_tl_filter = "DATE(Task.end_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND Task.status != 4 AND Task.active = 1 AND Task.is_archived = 0";
}elseif ($filter_by == 'mytasks') {
    // Open tasks ASSIGNED to the current user (same rule as the My Tasks page and the dashboard).
    $wppm_tl_filter = "FIND_IN_SET('" . absint( $current_user->ID ) . "', Task.users) > 0
    AND Task.status != 4
    AND Task.active = 1
    AND Task.is_archived = 0";

}

// "Hide completed tasks" (Settings > General) applies to every filter that does not ask for a
// status on purpose (Completed, a single status, Archived), not only to "All" - so Mine,
// Unassigned, Today, My tasks etc. stop listing completed tasks too.
if( $wppm_hide_completed_status_task == 0 && !in_array( (string) $filter_by, array('all','1','2','3','4','archived'), true ) ){
  $wppm_tl_filter .= " AND Task.status!='4'";
}
if(!empty($tl_advanced_filters['created_by'])){
  $created_by_ids = array_map('intval', $tl_advanced_filters['created_by']);
  $wppm_tl_filter .= " AND Task.created_by IN (" . implode(',', $created_by_ids) . ")";
}
if(!empty($tl_advanced_filters['assigned'])){
  $assigned_ids = array_map('intval', $tl_advanced_filters['assigned']);
  $assigned_sql = [];
  foreach ($assigned_ids as $id) {
    $assigned_sql[] = "FIND_IN_SET('$id', Task.users)";
  }
  $wppm_tl_filter .= " AND (" . implode(' OR ', $assigned_sql) . ")";
}
if(!empty($tl_advanced_filters['priority'])){
  $priority = array_map('intval', $tl_advanced_filters['priority']);
  $wppm_tl_filter .= " AND Task.priority IN (" . implode(',', $priority) . ")";
}
if(!empty($tl_advanced_filters['start_date'])){
  $start_date = sanitize_text_field($tl_advanced_filters['start_date']);
  $wppm_tl_filter .= $wpdb->prepare(" AND (CAST(Task.start_date AS DATE)) >= %s", $start_date);
}
if(!empty($tl_advanced_filters['end_date'])){
  $end_date = sanitize_text_field($tl_advanced_filters['end_date']);
  $wppm_tl_filter .= $wpdb->prepare(" AND (CAST(Task.end_date AS DATE)) <= %s", $end_date);
}

$advanced_conditions = [];
// Created By
if (!empty($advanced_filter['created_by'])) {
  $created_by_ids = array_map('intval', $advanced_filter['created_by']);
  $advanced_conditions[] = "Task.created_by IN (" . implode(',', $created_by_ids) . ")";
}
// Assigned Users
if (!empty($advanced_filter['assigned'])) {
  $assigned_ids = array_map('intval', $advanced_filter['assigned']);
  $assigned_sql = [];
  foreach ($assigned_ids as $id) {
    $assigned_sql[] = "FIND_IN_SET('$id', Task.users)";
  }
  $advanced_conditions[] = "(" . implode(' OR ', $assigned_sql) . ")";
}
// Priority
if (!empty($advanced_filter['priority'])) {
  $priority = array_map('intval', $advanced_filter['priority']);
  $advanced_conditions[] = "Task.priority IN (" . implode(',', $priority) . ")";
}
// Start Date
if (!empty($advanced_filter['start_date'])) {
  $start_date = sanitize_text_field($advanced_filter['start_date']);
  $advanced_conditions[] = $wpdb->prepare("(CAST(Task.start_date AS DATE)) >= %s", $start_date);
}
// End Date
if (!empty($advanced_filter['end_date'])) {
  $end_date = sanitize_text_field($advanced_filter['end_date']);
  $advanced_conditions[] = $wpdb->prepare("(CAST(Task.end_date AS DATE)) <= %s", $end_date);
}
if (!empty($advanced_conditions)) {
  $wppm_tl_filter .= " AND " . implode(" AND ", $advanced_conditions);
}
// Subtasks are shown only within their parent task, never as their own row in the task list.
$wppm_tl_filter .= " AND (Task.parent_task_id = 0 OR Task.parent_task_id IS NULL)";
//setcookie('wppm_advanced_filters',wp_json_encode( $advanced_filter ),time() + 3600);
if(!empty($wppm_hide_task_statuses_from_frontend) && is_array($wppm_hide_task_statuses_from_frontend) && ((isset($_POST['is_frontend'])) && (sanitize_text_field(wp_unslash($_POST['is_frontend']))==1))){
  foreach($wppm_hide_task_statuses_from_frontend as $status){
    $wppm_tl_filter .= " AND Task.status != '$status'";
  }
}
if ( $proj_filter != 0 || $project_id != 0 ) {
    if ( $project_id != 0 ) {
        $proj_filter = $project_id;
    }
    $proj_filter = absint( $proj_filter );
    $wppm_task_by_proj_filter = $wpdb->prepare(
        "Task.project = %d",
        $proj_filter
    );
} else {
    $wppm_task_by_proj_filter = "1=1";
}
$wppm_default_task_date = get_option('wppm_default_task_date');
$search_tag_text = "";
// Search by ID too: "12" or "#12" also matches the task with that ID.
$wppm_search_id_sql = preg_match( '/^#?\s*(\d+)$/', trim( (string) $search_tag ), $wppm_search_id_m ) ? $wpdb->prepare( 'Task.id = %d OR ', $wppm_search_id_m[1] ) : '';
if(!empty($search_tag)){
  $search_tag_text = '%'.$wpdb->esc_like($search_tag).'%';
  $query = ("SELECT Task.*
              FROM {$wpdb->prefix}wppm_task AS Task
              Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
              Left join {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
              Left join {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
              Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
              Left join {$wpdb->base_prefix}users user ON (FIND_IN_SET(user.ID,Task.users)>0)
              Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id");          
} 
else{ 
  if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
    if($sort_by=='task_name'|| $sort_by=='start_date' || $sort_by=='end_date'){
      $query = ( "SELECT Task.* FROM {$wpdb->prefix}wppm_task AS Task
      Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
      Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
      ");
    } else{
      $query = ( "SELECT Task.* FROM {$wpdb->prefix}wppm_task AS Task
      Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
      Left join {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
      Left join {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
      Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
    ");
    }
  }else{
    $query = ( "SELECT Task.*
      FROM {$wpdb->prefix}wppm_task AS Task
      Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
      Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
      Left join {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
      Left join {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
      Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
      ");
  }
}
$no_of_rows = ( "SELECT count(*) FROM ($query");
if(!empty($search_tag )){
  if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
    if(!empty($public_projects)){
      //$where = " where (proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) AND $wppm_tl_filter AND $wppm_task_by_proj_filter AND (Task.task_name LIKE '$search_tag_text' OR proj.project_name LIKE '$search_tag_text' OR task_statuses.name LIKE '$search_tag_text' OR task_priorities.name LIKE '$search_tag_text' OR user.display_name LIKE '$search_tag_text') $wppm_proj_attr ";
      $where = $wpdb->prepare( " WHERE (proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) AND $wppm_tl_filter AND $wppm_task_by_proj_filter
    AND (
        {$wppm_search_id_sql}Task.task_name LIKE %s
        OR proj.project_name LIKE %s
        OR task_statuses.name LIKE %s
        OR task_priorities.name LIKE %s
        OR user.display_name LIKE %s
        ) $wppm_proj_attr",
        $search_tag_text,
        $search_tag_text,
        $search_tag_text,
        $search_tag_text,
        $search_tag_text
      );    
    }else{
      $where = $wpdb->prepare(
        " WHERE $wppm_tl_filter
        AND $wppm_task_by_proj_filter
        AND (
            {$wppm_search_id_sql}Task.task_name LIKE %s
            OR proj.project_name LIKE %s
            OR task_statuses.name LIKE %s
            OR task_priorities.name LIKE %s
            OR user.display_name LIKE %s
        )
        $wppm_proj_attr",
        $search_tag_text,
        $search_tag_text,
        $search_tag_text,
        $search_tag_text,
        $search_tag_text
      );   
    }
  } else{
    if(!empty($public_projects)){
      $where = $wpdb->prepare(
            " WHERE
            (proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) AND (proj.is_archived = 0)
            AND $wppm_tl_filter
            AND $wppm_task_by_proj_filter
            AND (
                (
                    FIND_IN_SET(%d, Task.users) > 0
                    OR Task.created_by = %d
                    OR (
                        proj_users.user_id = %d
                        AND proj_users.role_id = 1
                        AND FIND_IN_SET(%d, proj.users) > 0
                    )
                    OR (
                        Task.project = proj_meta.project_id
                        AND proj_meta.meta_key='public_project'
                        AND proj_meta.meta_value=1
                    )
                    OR (
                        proj.created_by = %d
                        AND FIND_IN_SET(%d, proj.users) > 0
                    )
                )
                AND (
                    {$wppm_search_id_sql}Task.task_name LIKE %s
                    OR proj.project_name LIKE %s
                    OR task_statuses.name LIKE %s
                    OR task_priorities.name LIKE %s
                    OR user.display_name LIKE %s
                )
            )
            $wppm_proj_attr",
            $current_user->ID,
            $cu_id,
            $cu_id,
            $current_user->ID,
            $cu_id,
            $current_user->ID,
            $search_tag_text,
            $search_tag_text,
            $search_tag_text,
            $search_tag_text,
            $search_tag_text
        ); 
     }else{
      $where = $wpdb->prepare(
          " WHERE
          (proj.is_archived = 0)
          AND $wppm_tl_filter
          AND $wppm_task_by_proj_filter
          AND (
              (
                  FIND_IN_SET(%d, Task.users) > 0
                  OR Task.created_by = %d
                  OR (
                      proj_users.user_id = %d
                      AND proj_users.role_id = 1
                      AND FIND_IN_SET(%d, proj.users) > 0
                  )
                  OR (
                      Task.project = proj_meta.project_id
                      AND proj_meta.meta_key='public_project'
                      AND proj_meta.meta_value=1
                  )
                  OR (
                      proj.created_by = %d
                      AND FIND_IN_SET(%d, proj.users) > 0
                  )
              )
              AND (
                  {$wppm_search_id_sql}Task.task_name LIKE %s
                  OR proj.project_name LIKE %s
                  OR task_statuses.name LIKE %s
                  OR task_priorities.name LIKE %s
                  OR user.display_name LIKE %s
              )
          )
          $wppm_proj_attr",
          $current_user->ID,
          $cu_id,
          $cu_id,
          $current_user->ID,
          $cu_id,
          $current_user->ID,
          $search_tag_text,
          $search_tag_text,
          $search_tag_text,
          $search_tag_text,
          $search_tag_text
      );
    }
  }
}else{
  if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
    if(!empty($public_projects)){
      $where = $wpdb->prepare(
          " WHERE
          (proj_meta.meta_key = %s AND proj_meta.meta_value = %d)
          AND (proj.is_archived = 0)
          AND $wppm_tl_filter
          AND $wppm_task_by_proj_filter
          $wppm_proj_attr",
          'public_project',
          1
      );
    }else{
      $where = " where (proj.is_archived = 0) AND $wppm_tl_filter AND $wppm_task_by_proj_filter $wppm_proj_attr";
    }
  } else{
    if(!empty($public_projects)){
      $where = $wpdb->prepare(
                      " WHERE
                      (
                          proj_meta.meta_key = %s
                          AND proj_meta.meta_value = %d
                      )
                      AND (proj.is_archived = 0)
                      AND $wppm_tl_filter
                      AND $wppm_task_by_proj_filter
                      $wppm_proj_attr",
                      'public_project',
                      1
                  );  
    }else{
       $where = $wpdb->prepare(
              " WHERE
              (proj.is_archived = 0)
              AND $wppm_tl_filter
              AND $wppm_task_by_proj_filter
              AND (
                  (
                      FIND_IN_SET(%d, Task.users) > 0
                  )
                  OR (
                      Task.created_by = %d
                  )
                  OR (
                      proj_users.user_id = %d
                      AND proj_users.role_id = %d
                      AND FIND_IN_SET(%d, proj.users) > 0
                  )
                  OR (
                      Task.project = proj_meta.project_id
                      AND proj_meta.meta_key = %s
                      AND proj_meta.meta_value = %d
                  )
                  OR (
                      proj.created_by = %d
                      AND FIND_IN_SET(%d, proj.users) > 0
                  )
              )
              $wppm_proj_attr",
              $current_user->ID,
              $cu_id,
              $cu_id,
              1,
              $current_user->ID,
              'public_project',
              1,
              $cu_id,
              $current_user->ID
        );   
    }
  }
}
$query = apply_filters('wppm_task_list_list_view_query',$query,$search_tag_text);
$no_of_rows= apply_filters('wppm_task_list_number_of_rows_query',$no_of_rows,$search_tag_text);
$where = apply_filters('wppm_task_list_query_where',$where, $wppm_tl_filter,$search_tag_text);
if($filter_by != 'archived'){
  $where .= $archived_where;
}
$no_of_rows_where = $where." Group by Task.id) AS Task";
$no_of_rows .= $no_of_rows_where;
$no_of_rows = apply_filters('wppm_task_list_no_of_rows',$no_of_rows,$wppm_tl_filter,$search_tag_text);
$totalrows = $wpdb->get_var($no_of_rows);
$query .= $where." Group by Task.id ORDER BY ".$sort_by." ".$order."";
$query = apply_filters('wppm_task_list_query',$query);
$limit_start=$page_no*$task_per_page;
$limit="\n LIMIT ".$limit_start.",".$task_per_page." ";
$task_id_array = array();
$query = $query.$limit;
$wppm_task_fillter = $wpdb->get_results($query);
$flag = false;
$project_creator = $wpdb->get_var($wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}wppm_project WHERE created_by = %d LIMIT 1",$cu_id));
// Projects shown on this page, loaded once (only these rows, not the whole table).
$wppm_tl_page_projects = array();
if(!empty($wppm_task_fillter)){
  $wppm_tl_page_proj_ids = array_unique(array_filter(array_map(function($wppm_tl_row){ return absint($wppm_tl_row->project); }, $wppm_task_fillter)));
  if(!empty($wppm_tl_page_proj_ids)){
    $wppm_tl_page_projects = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_project WHERE id IN (".implode(',', $wppm_tl_page_proj_ids).")", OBJECT_K);
  }
}
// Does the user lead (role 1) any project of a task assigned to them on this page?
// One query for the whole page instead of two per task.
if(!empty($wppm_task_fillter)){
  $wppm_tl_my_proj_ids = array();
  foreach($wppm_task_fillter as $key_filter=>$val_filter){
    $tusers_arr = explode(',',(string)$val_filter->users);
    if(!empty($val_filter->users) && in_array($current_user->ID,$tusers_arr)){
      $wppm_tl_my_proj_ids[] = absint($val_filter->project);
    }
  }
  $wppm_tl_my_proj_ids = array_unique(array_filter($wppm_tl_my_proj_ids));
  if(!empty($wppm_tl_my_proj_ids)){
    $wppm_tl_lead_proj_ids = $wpdb->get_col($wpdb->prepare("SELECT proj_id FROM {$wpdb->prefix}wppm_project_users WHERE user_id = %d AND role_id = 1 AND proj_id IN (".implode(',', $wppm_tl_my_proj_ids).")",$cu_id));
    foreach($wppm_tl_lead_proj_ids as $wppm_tl_lead_proj_id){
      $wppm_tl_lead_proj = $wppm_tl_page_projects[$wppm_tl_lead_proj_id] ?? null;
      if($wppm_tl_lead_proj && in_array($current_user->ID, explode(',',(string)$wppm_tl_lead_proj->users))){
        $flag = true;
        break;
      }
    }
  }
}
if(($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',0) || ($flag==true) || ($project_creator!="")) && (isset($page) && $page != 'wppm-archived-tasks' )){
  $style = "display:inline;";
}else{
  $style = "display:none;";
}
$style = apply_filters('wppm_tl_add_new_task_btn_style',$style);
if($current_user->has_cap('manage_options') || $wppm_current_user_capability == ('wppm_admin') || ($flag==true) || ($wppmfunction->has_permission('change_task_status',0))!="" || ($project_creator!="")){
  $cs_style = "display:flex;";
}else{
  $cs_style = "display:none;";
}
if ( isset($page) && $page === 'wppm-archived-tasks' ) {
  $ar_filter_style = "display:none;";
} else {
  $ar_filter_style = "display:flex;";
}
// Statuses/priorities loaded once and reused below for the rows.
$wppm_tl_statuses = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_task_statuses", OBJECT_K );
$wppm_tl_priorities = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_task_priorities", OBJECT_K );
$todo_status_name = isset($wppm_tl_statuses[1]) ? $wppm_tl_statuses[1]->name : null;
$inp_status_name = isset($wppm_tl_statuses[2]) ? $wppm_tl_statuses[2]->name : null;
$hold_status_name = isset($wppm_tl_statuses[3]) ? $wppm_tl_statuses[3]->name : null;
$completed_status_name = isset($wppm_tl_statuses[4]) ? $wppm_tl_statuses[4]->name : null;
// Load every user this page renders (Assigned To filter + row avatars) in one
// query instead of one get_userdata() query per user.
$wppm_tl_prime_ids = $all_assigned;
if(!empty($wppm_task_fillter)){
  foreach($wppm_task_fillter as $wppm_tl_row){
    $wppm_tl_prime_ids = array_merge($wppm_tl_prime_ids, explode(',', (string) $wppm_tl_row->users));
  }
}
$wppm_tl_prime_ids = array_unique(array_filter(array_map('absint', $wppm_tl_prime_ids)));
if(!empty($wppm_tl_prime_ids)){
  cache_users($wppm_tl_prime_ids);
}
$todo_status_style = (!empty($todo_status_name))? "display:inline" :"display:none;";
$inp_status_style = (!empty($inp_status_name))? "display:inline" :"display:none;";
$hold_status_style = (!empty($hold_status_name))? "display:inline" :"display:none;";
$completed_status_style = (!empty($completed_status_name))? "display:inline" :"display:none;";
// "Archived" filter option: on the Tasks page and inside a project's Tasks tab (not on Archived Tasks itself).
if( (isset($page) && $page === 'wppm-tasks') || $wppm_tl_in_project ){
 $arch_filter_style = "display:inline;";
}else{
  $arch_filter_style = "display:none;";
}
// Bulk Actions: Restore when looking at archived tasks, otherwise Archive.
$wppm_tl_restore_mode = ( isset($page) && $page === 'wppm-archived-tasks' ) || $filter_by === 'archived';
// "wppm_tl_add_new_task_btn_style" may return any inline style; only swap the default
// display:inline for inline-flex so the icon + label line up, keep the rest (e.g. display:none).
$wppm_tl_btn_style = preg_replace( '/display\s*:\s*inline\s*(;|$)/i', 'display:inline-flex;', (string) $style );
$wppm_tl_is_archived_page = ( isset($page) && $page === 'wppm-archived-tasks' );
?>
<form id="wppm_task_list_frm">
  <div id="wppm_task_list_container" class="wppm_bootstrap wppm-tl-shell<?php echo $wppm_tl_in_project ? ' wppm-tl-in-project' : ''; ?>">
    <?php if(!$wppm_tl_in_project){ ?>
    <?php /* .wppm-heading-inline must stay a direct child of #wppm_heading_inline: the BuddyPress
             add-on's read-only group view hides every other direct child (the action buttons). */ ?>
    <div class="wppm-tl-header" id="wppm_heading_inline">
      <div class="wppm-heading-inline wppm-tl-header-title">
        <div class="wppm-tl-header-title-row">
          <span class="wppm-tl-title"><?php echo $wppm_tl_is_archived_page ? esc_html__('Archived Tasks','taskbuilder') : esc_html__('Tasks','taskbuilder'); ?></span>
          <span class="wppm-tl-header-count"><?php echo esc_html($totalrows); ?></span>
        </div>
        <span class="wppm-tl-header-subtitle"><?php echo $wppm_tl_is_archived_page ? esc_html__('Tasks that have been archived from your projects.','taskbuilder') : esc_html__('Plan, track and deliver your work in one place.','taskbuilder'); ?></span>
      </div>
      <div class="wppm-tl-header-actions">
        <!-- Dashboard Button -->
        <a class="wppm-add-new-btn secondary" style="<?php echo esc_attr($wppm_tl_btn_style); ?>" href="<?php echo esc_url( WPPM_Functions::wppm_dashboard_url() ); ?>" title="<?php echo esc_attr_e('Go to Dashboard','taskbuilder'); ?>">
          <span class="dashicons dashicons-chart-area"></span>
          <span><?php esc_html_e('Dashboard','taskbuilder'); ?></span>
        </a>
        <span class="wppm-add-new-btn primary" id="wppm_add_new_task_btn_tl" role="button" tabindex="0" style="background-color:<?php echo esc_attr($appearance_settings['list-header-button-background-color'])?>;border-color:<?php echo esc_attr($appearance_settings['list-header-button-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-button-text-color'])?>;<?php echo esc_attr($wppm_tl_btn_style)?>" onclick="wppm_add_new_task()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_add_new_task();}">
          <img class="wppm_add_new_task_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/plus_icon.svg'); ?>" alt="">
          <span><?php echo esc_html_e('Add New','taskbuilder');?></span>
        </span>
      </div>
    </div>
    <?php } ?>
    <div class="wppm-tl-toolbar">
      <div class="wppm-tl-toolbar-filters">
        <?php if(!$wppm_tl_in_project){ /* inside a project the Tasks / Kanban View tabs switch views */ ?>
        <div class="wppm-tl-view-toggle" role="group" aria-label="<?php echo esc_attr__('View','taskbuilder'); ?>">
          <?php /* Clicking the active view reloads it (same page). */ ?>
          <button type="button" class="wppm-tl-view-btn active" aria-pressed="true" title="<?php echo esc_attr__('Reload','taskbuilder'); ?>" onclick="wppm_get_task_list('<?php echo esc_attr($page_no)?>')"><span class="dashicons dashicons-editor-justify"></span><?php echo esc_html_e('List','taskbuilder'); ?></button>
          <button type="button" class="wppm-tl-view-btn" id="wppm_grid_view_btn" aria-pressed="false" onclick="wppm_view_task_search_filter('<?php echo esc_attr($page_no)?>','<?php echo esc_attr($page)?>','<?php echo esc_attr($project_id)?>')"><span class="dashicons dashicons-screenoptions"></span><?php echo esc_html_e('Kanban','taskbuilder');?></button>
          <?php // Gantt / Calendar: Pro add-on views (locked "Pro" button for site admins in wp-admin when missing).
          foreach ( wppm_task_pro_views() as $wppm_tl_view_key => $wppm_tl_view ) {
            if ( wppm_task_view_enabled( $wppm_tl_view_key ) ) { ?>
          <button type="button" class="wppm-tl-view-btn" id="wppm_<?php echo esc_attr( $wppm_tl_view_key ); ?>_view_btn" aria-pressed="false" onclick="wppm_get_tasks_timeline_view('<?php echo esc_attr( $wppm_tl_view_key ); ?>')"><span class="dashicons <?php echo esc_attr( $wppm_tl_view['icon'] ); ?>"></span><?php echo esc_html( $wppm_tl_view['label'] ); ?></button>
          <?php } elseif ( wppm_task_view_locked( $wppm_tl_view_key ) ) {
              echo wppm_locked_task_view_html( $wppm_tl_view_key, 'wppm-tl-view-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
            }
          } ?>
        </div>
        <?php } ?>
        <div id="wppm_task_filter_container">
          <div class="wppm-bulk-actions">
            <button
              id="wppm-task-bulk-actions-btn"
              class="wppm-button small secondary"
              type="button"
              style="display:none;"
              data-popover="wppm-task-bulk-actions">
              <?php esc_attr_e( 'Bulk Actions ', 'taskbuilder' ); ?><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/wppm_chevron_down_icon.svg'); ?>" alt="chevron_down">
            </button>
            <div id="wppm-task-bulk-actions" class="gpopover wppm-popover-menu wppm-proj-bulk-actions">
              <div class="wppm-popover-menu-item" style="<?php echo esc_attr($cs_style);?><?php echo esc_attr($ar_filter_style);?>" onclick="wppm_bulk_change_task_status('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_change_task_status' ) ); ?>');">
                <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/gps-navigation.svg'); ?>" alt="task_status"><?php echo esc_html_e('Change Status','taskbuilder'); ?></span>
              </div>
              <div class="wppm-popover-menu-item" style="<?php echo esc_attr($ar_filter_style);?>" onclick="wppm_bulk_change_task_priority('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_change_task_priority' ) ); ?>');">
                <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/priority_up_icon.svg'); ?>" alt="priority"><?php echo esc_html_e('Change Priority','taskbuilder'); ?></span>
              </div>
              <div class="wppm-popover-menu-item" style="<?php echo esc_attr($ar_filter_style);?>" onclick="wppm_bulk_assign_task_users('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_assign_task_users' ) ); ?>');">
                <span><span class="dashicons dashicons-groups" style="margin-right:5px;" aria-hidden="true"></span><?php echo esc_html_e('Assign Users','taskbuilder'); ?></span>
              </div>
              <?php if($wppm_tl_restore_mode){ ?>
              <div class="wppm-popover-menu-item" onclick="wppm_bulk_archive_tasks(0,'<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_archive_tasks' ) ); ?>');">
                <span><span class="dashicons dashicons-undo" style="margin-right:5px;" aria-hidden="true"></span><?php echo esc_html_e('Restore','taskbuilder'); ?></span>
              </div>
              <?php } else { ?>
              <div class="wppm-popover-menu-item" onclick="wppm_bulk_archive_tasks(1,'<?php echo esc_attr( wp_create_nonce( 'wppm_set_bulk_archive_tasks' ) ); ?>');">
                <span><span class="dashicons dashicons-archive" style="margin-right:5px;" aria-hidden="true"></span><?php echo esc_html_e('Archive','taskbuilder'); ?></span>
              </div>
              <?php } ?>
              <div class="wppm-popover-menu-item" onclick="wppm_bulk_delete_task('<?php echo esc_attr( wp_create_nonce( 'wppm_bulk_delete_task' ) ); ?>');">
                <span><img style="margin-right:5px;" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash-alt-solid.svg'); ?>" alt="delete"><?php echo esc_html_e('Delete Tasks','taskbuilder'); ?></span>
              </div>
            </div>
          </div>
          <?php
          // Filter dropdowns (wppm_fancy_select): status dot colors + project letter-avatar colors.
          $wppm_fs_status_colors = $wpdb->get_results( "SELECT id, bg_color FROM {$wpdb->prefix}wppm_task_statuses", OBJECT_K );
          $wppm_fs_status_color  = function( $id ) use ( $wppm_fs_status_colors ) {
            return isset( $wppm_fs_status_colors[ $id ] ) ? $wppm_fs_status_colors[ $id ]->bg_color : '';
          };
          $wppm_fs_proj_avatar = function( $proj ) {
            // Same palette + hash as the project list avatars, so a project keeps its color.
            $palette = array( '#eef2ff|#4f46e5', '#fce7f3|#db2777', '#dcfce7|#16a34a', '#fef3c7|#d97706', '#e0f2fe|#0284c7', '#f3e8ff|#9333ea', '#ffe4e6|#e11d48', '#e2e8f0|#475569' );
            list( $bg, $fg ) = explode( '|', $palette[ abs( crc32( $proj->project_name . absint( $proj->id ) ) ) % count( $palette ) ] );
            return 'data-bg="' . esc_attr( $bg ) . '" data-fg="' . esc_attr( $fg ) . '"';
          };
          ?>
          <div class="wppm-filter-item">
            <label for="wppm_task_filter"> <?php echo esc_html_e('Filter','taskbuilder');?></label>
            <select id="wppm_task_filter" name="wppm_task_filter" onchange="wppm_apply_task_filter('<?php echo esc_attr($page); ?>')">
              <option value="all"<?php echo ($filter_by == "all")? 'selected':""?>><?php echo esc_html_e('All','taskbuilder');?></option>
              <?php if ( $wppm_tl_in_project || $filter_by == 'open' ) : ?>
              <option value="open" <?php echo ($filter_by == "open")? 'selected':""?>><?php echo esc_html_e('Open','taskbuilder');?></option>
              <?php endif; ?>
              <option value="1" data-color="<?php echo esc_attr( $wppm_fs_status_color(1) ); ?>" style="<?php echo esc_attr($todo_status_style); ?>" <?php echo ($filter_by == "1")? 'selected':""?>><?php echo  esc_html($todo_status_name);?></option>
              <option value="2" data-color="<?php echo esc_attr( $wppm_fs_status_color(2) ); ?>" style="<?php echo esc_attr($inp_status_style); ?>" <?php echo ($filter_by == "2")? 'selected':""?>><?php echo  esc_html($inp_status_name);?></option>
              <option value="3" data-color="<?php echo esc_attr( $wppm_fs_status_color(3) ); ?>" style="<?php echo esc_attr($hold_status_style); ?>" <?php echo ($filter_by == "3")? 'selected':""?>><?php echo  esc_html($hold_status_name);?></option>
              <option value="4" data-color="<?php echo esc_attr( $wppm_fs_status_color(4) ); ?>" style="<?php echo esc_attr($completed_status_style); ?>" <?php echo ($filter_by == "4")? 'selected':""?>><?php echo  esc_html($completed_status_name);?></option>
              <option value="mine" <?php echo ($filter_by == "mine")? 'selected':""?>><?php echo  esc_html_e('Mine','taskbuilder');?></option>
              <option value="unassigned" <?php echo ($filter_by == "unassigned")? 'selected':""?>><?php echo  esc_html_e('Unassigned','taskbuilder');?></option>
              <option value="overdue" <?php echo ($filter_by == "overdue")? 'selected':""?>><?php echo  esc_html_e('Overdue','taskbuilder');?></option>
              <option value="archived" style="<?php echo esc_attr($arch_filter_style); ?>" <?php echo ($filter_by == "archived")? 'selected':""?>><?php echo  esc_html_e('Archived','taskbuilder');?></option>
            </select>
          </div>
        </div>
        <div class="wppm-filter-item wppm_project_autocomplete_container wppm-tl-project-filter">
          <label for="wppm_task_list_proj_filter">
              <?php echo esc_html_e('Project','taskbuilder');?>
          </label>
          <select searchable="search here" onchange="wppm_tasks_by_select_project('<?php echo esc_attr($page); ?>')" class="form-control" size="40" name="wppm_task_list_proj_filter" id="wppm_task_list_proj_filter" data-width="100%" style="width: 100%!important;">
              <option value="0" <?php echo ($proj_filter == 0)? 'selected':""?>><?php echo esc_html_e('All','taskbuilder');?></option>
              <?php
              if(!empty($projects)){
                  foreach($projects as $proj) {
                      ?><option value="<?php echo esc_attr($proj->id)?>" <?php echo $wppm_fs_proj_avatar( $proj ); ?> <?php echo ($proj_filter == $proj->id)? 'selected':""?>><?php echo esc_html($proj->project_name,'taskbuilder');?></option>
              <?php }
              } ?>
          </select>
        </div>
        <!-- FILTER BUTTON -->
        <div class="tb-filters">
          <div class="tb-filter-bar">
            <span id="tb-advanced-toggle" class="tb-btn" role="button" tabindex="0">
              <span class="dashicons dashicons-filter"></span> <?php echo esc_html_e('Filters', 'taskbuilder'); ?>
            </span>

            <!-- ACTIVE FILTER CHIPS -->
            <div id="tb-active-filters" class="tb-chips"></div>

            <!-- POPOVER -->
            <div id="tb-advanced-panel" class="tb-popover">
              <div class="tb-mobile-header">
                <span><?php echo esc_html_e('Filters', 'taskbuilder'); ?></span>
                <button type="button" id="tb-close-filters">✕</button>
              </div>
              <div class="tb-arrow"></div>

              <div class="tb-section">
                <h4> <?php echo esc_html_e('Created By', 'taskbuilder'); ?></h4>
                <select id="tb-created-by" class="form-control" multiple>
                  <?php
                    if(!empty($users)){
                      foreach($users as $user): ?>
                      <option value="<?php echo esc_attr($user->ID); ?>"><?php echo esc_html($user->display_name); ?></option>
                    <?php endforeach; ?>
                  <?php } ?>
                </select>
                 <h4> <?php echo esc_html_e('Assigned To', 'taskbuilder'); ?></h4>
                <select id="tb-assigned" multiple>
                <?php
                if(!empty($all_assigned)){
                  foreach($all_assigned as $uid){
                    $user = get_userdata($uid);
                    if($user){ ?>
                    <option value="<?php echo esc_attr($uid); ?>">
                      <?php echo esc_html($user->display_name); ?>
                    </option>
                  <?php }
                  }
                }
                ?>
              </select>
              </div>
              <div class="tb-section">
                <h4> <?php echo esc_html_e('Priority', 'taskbuilder'); ?></h4>
                <select id="tb-priority" class="form-control" multiple>
              <?php if(!empty($priorities)) {
                foreach($priorities as $priority){ ?>
                  <option value="<?php echo esc_attr($priority->id); ?>">
                    <?php echo esc_html($priority->name); ?>
                  </option>
                <?php } } ?>
                </select>
              </div>
              <div class="tb-section">
                <h4> <?php echo esc_html_e('Date', 'taskbuilder'); ?></h4>
                <input type="date" class="form-control" id="tb-start-date">
                <input type="date" class="form-control"id="tb-end-date">
              </div>
              <div id="tb-filter-actions">
                <button class="wppm-submit-btn" id="tb-apply-filter" type="button"> <?php echo esc_html_e('Apply', 'taskbuilder'); ?></button>
                <button class="wppm_reset_btn" id="tb-reset-filter" type="button"> <?php echo esc_html_e('Reset', 'taskbuilder'); ?></button>
              </div>
            </div>
          </div>
          <div id="tb-backdrop"></div>
        </div>
        <div class="wppm_display_submit">
          <div class="wppm-filter-actions">
              <span class="wppm-link wppm-tl-reset-link" role="button" tabindex="0" onclick="wppm_tl_reset_filter('<?php echo esc_attr($page); ?>')"><span class="dashicons dashicons-undo"></span><?php echo esc_html_e('Reset','taskbuilder');?></span>
          </div>
        </div>
      </div>
      <div id="wppm_task_search" class="wppm-tl-search">
        <img class="wppm-tl-search-icon" width="15" height="15" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/search.svg'); ?>" alt="">
        <input type="search" id="wppm_task_search_filter" name="wppm_task_search_filter" class="form-control form-control-sm wppm-tl-search-input" aria-controls="selection-datatable" placeholder="<?php echo esc_attr__('Search','taskbuilder');?>" value="<?php echo (!empty($search_tag)) ? esc_attr($search_tag) : "" ?>">
      </div>
    </div>
    <script>
      jQuery('#wppm-more-actions-btn, #wppm-task-bulk-actions-btn').gpopover({width: 200});
    </script>
    <div id="wppm_task_table_container" class="wppm_task_table_container table-responsive wppm-tl-table-wrap">
      <table id="wppm_task_table" class="wppm_table table<?php echo $wppm_modern_thead ? ' wppm-modern-thead' : ''; ?>">
        <thead>
          <tr>
            <th style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>" onchange="wppm_task_bulk_select_change()">
              <div class="checkbox-container">
                <input id="wppm_task_bulk_select_option" class="wppm-bulk-selector" type="checkbox" onchange="wppm_task_bulk_select_change();"/>
                <label for="wppm_task_bulk_select_option"></label>
              </div>
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <div id="wppm_task_name_container">
                <span id="wppm_task_name_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Task name','taskbuilder'); ?></span>
                <img width="16" height="16" style = "<?php echo ($sort_by == 'task_name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('task_name','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_task_name_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                <img width="16" height="16" style = "<?php echo ($sort_by == 'task_name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('task_name','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_task_name_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
              </div>
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_project_name_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Project','taskbuilder'); ?></span>
              <img width="16" height="16" style = "<?php echo ($sort_by == 'proj.project_name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('project','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_list_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" style = "<?php echo ($sort_by == 'proj.project_name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('project','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_list_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_status_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Status','taskbuilder'); ?></span>
              <img width="16" height="16" style = "<?php echo ($sort_by == 'task_statuses.name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('status','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_status_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" style = "<?php echo ($sort_by == 'task_statuses.name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('status','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_status_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_priority_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Priority','taskbuilder'); ?></span>
              <img width="16" height="16" style = "<?php echo ($sort_by == ('task_priorities.name') && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('priority','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_priority_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" style = "<?php echo ($sort_by == ('task_priorities.name') && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('priority','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_priority_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <?php if($wppm_default_task_date == 1 && $wppm_deafault_time_duration_task==0) { ?>
                    <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                      <span id="wppm_start_date_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Start date','taskbuilder'); ?></span>
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'Task.start_date' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('start_date','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_start_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'Task.start_date' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('start_date','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_start_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                    </th>
                    <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                      <span id="wppm_end_date_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('End date','taskbuilder'); ?></span>
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'Task.end_date' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('end_date','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_end_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'Task.end_date' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('end_date','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_end_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                    </th>
            <?php }
            if( $wppm_deafault_time_duration_task==1){ ?>
                  <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                      <span id="wppm_task_duration_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Duration','taskbuilder'); ?></span>
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)','ASC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_up_task_duration_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                      <img width="16" height="16" style = "<?php echo ($sort_by == 'TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" onclick="wppm_sort_up_task_list('TIMESTAMPDIFF(SECOND, Task.start_date, Task.end_date)','DESC','<?php echo esc_attr($page); ?>')" class="wppm_chevron_img" id="wppm_chevron_sort_down_task_duration_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                    </th>
          <?php }?>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Assign To','taskbuilder'); ?></span>
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Progress','taskbuilder'); ?></span>
            </th>
            <?php do_action('wppm_table_header');?>
          </tr>
        </thead>
        <tbody>
          <?php 
          $task_index = 0;
          $statuses = $wppm_tl_statuses;
          $priorities = $wppm_tl_priorities;
          $projects = $wppm_tl_page_projects;
          $task_ids = wp_list_pluck($wppm_task_fillter, 'id');
          // Subtask progress for every task on this page in one query
          // (was two COUNT queries per row via get_subtask_progress()).
          $wppm_tl_subtask_progress = array();
          if (!empty($task_ids)) {
              $wppm_tl_subtask_rows = $wpdb->get_results(" SELECT parent_task_id,
                      COUNT(*) AS total,
                      SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) AS completed
                      FROM {$wpdb->prefix}wppm_task
                      WHERE parent_task_id IN (" . implode(',', array_map('absint', $task_ids)) . ")
                      GROUP BY parent_task_id"
              );
              foreach ($wppm_tl_subtask_rows as $row) {
                  $wppm_tl_subtask_progress[(int) $row->parent_task_id] = array( 'total' => (int) $row->total, 'completed' => (int) $row->completed );
              }
          }
          $checklist_counts = [];
          if (!empty($task_ids)) {
              $task_ids_sql = implode(',', array_map('absint', $task_ids));
              $checklist_results = $wpdb->get_results(" SELECT checklist.task_id,
                      COUNT(Items.id) AS total_items,
                      SUM(CASE WHEN Items.checked = 1 THEN 1 ELSE 0 END) AS checked_items
                      FROM {$wpdb->prefix}wppm_checklist_items AS Items
                      LEFT JOIN {$wpdb->prefix}wppm_checklist AS checklist
                          ON Items.checklist_id = checklist.id
                      WHERE checklist.task_id IN ($task_ids_sql)
                      GROUP BY checklist.task_id"
              );
              foreach ($checklist_results as $row) {
                  $checklist_counts[$row->task_id] = [
                      'total'   => (int) $row->total_items,
                      'checked' => (int) $row->checked_items,
                  ];
              }
          }
          if(!empty($wppm_task_fillter)){
            foreach($wppm_task_fillter as $task) {
              $task_id = absint($task->id);
              $wppm_task_duration = $wppmfunction->wppm_get_duration($task->start_date,$task->end_date);
                if(!empty($task)){
                  // Same row get_project() would return, from the page's project map.
                  $project_data = isset($wppm_tl_page_projects[$task->project]) ? (array) $wppm_tl_page_projects[$task->project] : array();
                  $task_index++;
                  $total = $checklist_counts[$task_id]['total'] ?? 0;
                  $total_checked_items = $checklist_counts[$task_id]['checked'] ?? 0;
                  if(isset($task->status)){
                    $tstatus = absint($task->status);
                    $status = $statuses[$task->status] ?? null;
                  }
                  if(!empty($task->priority)){
                    $tpriority = absint($task->priority);
                    $priority = $priorities[$task->priority] ?? null;
                  }
                  if(isset($task->project)){
                    $tproj = absint($task->project);
                    $project = $projects[$task->project] ?? null;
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
                      } else {
                        $task_start_date = isset($task->start_date)? $task->start_date:"";
                      }
                    }if($task->end_date!='0000-00-00 00:00:00'){
                      if(!empty($wppm_date_setting)){
                        $task_end_date = $teDate->format($wppm_date_setting);
                      }else{
                        $task_end_date = isset($task->end_date) ? $task->end_date: "" ;
                      }
                    }
                  } elseif($wppm_task_time == 0){
                      $tsDate = new DateTime($task->start_date);
                      $teDate = new DateTime($task->end_date);
                      $task_start_date = $tsDate->format('Y-m-d');
                      $task_end_date = $teDate->format('Y-m-d');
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
                        }else{
                          $task_end_date = '0000-00-00';
                        }
                      }
                      if($task->start_date!='0000-00-00 00:00:00'){
                        if($wppm_date_setting=='Y-m-d H:i:s'){
                          $task_start_date = $tsDate->format('Y-m-d');
                        }elseif($wppm_date_setting=='d-m-Y H:i:s'){
                          $task_start_date = $tsDate->format('d-m-Y');                       
                        }elseif($wppm_date_setting=='m-d-Y H:i:s'){
                          $task_start_date = $tsDate->format('m-d-Y');
                        }else{
                          $task_start_date = $tsDate->format('Y-m-d');
                        }
                      }
                      if($task->end_date!='0000-00-00 00:00:00'){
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
                  $url = $wppmfunction->get_task_url( $task->id, $is_frontend );
                  ?>
                  <tr onclick= "if(link)wppm_tl_handle_click(event, <?php echo esc_attr($task->id) ?>, '<?php echo esc_url( $url ); ?>',<?php echo esc_attr($project_id) ?>)" >
                    <td class="bulk-selector" onmouseover="link=false;" onmouseout="link=true;">
                      <div class="wppm-pl-item-selector">
                        <div class="checkbox-container">
                          <input id="wppm_bulk_select_<?php echo esc_attr($task->id) ?>" class="wppm-task-bulk-select" type="checkbox" onchange="wppm_bulk_task_item_select_change();" value="<?php echo esc_attr( $task->id ); ?>"/>
                          <label for="wppm_bulk_select_<?php echo esc_attr($task->id) ?>"></label>
                        </div>
                      </div>
                    </td>
                    <td onmouseover="link=true;">
                      <div class="wppm-tl-task-cell">
                        <span class="wppm-tl-task-name"><?php echo esc_html($task->task_name) ?></span>
                        <span class="wppm-tl-task-meta">
                          <span class="wppm-tl-task-id">#<?php echo esc_html($task->id) ?></span>
                          <?php $wppm_row_subtask_progress = $wppm_tl_subtask_progress[$task_id] ?? array('total'=>0,'completed'=>0);
                          if($wppm_row_subtask_progress['total'] > 0){ ?>
                            <span class="wppm_subtask_badge" title="<?php esc_attr_e('Subtasks','taskbuilder'); ?>"><?php echo esc_html($wppm_row_subtask_progress['completed'].'/'.$wppm_row_subtask_progress['total']); ?></span>
                          <?php } ?>
                        </span>
                      </div>
                    </td>
                    <td onmouseover="link=true;">
                      <?php if(!empty($project->project_name)){
                        // Same palette + hash as the project list, so a project keeps its color on both screens.
                        $wppm_tl_avatar_palette = array('#eef2ff|#4f46e5','#fce7f3|#db2777','#dcfce7|#16a34a','#fef3c7|#d97706','#e0f2fe|#0284c7','#f3e8ff|#9333ea','#ffe4e6|#e11d48','#e2e8f0|#475569');
                        $wppm_tl_avatar_key = abs(crc32($project->project_name.absint($project->id))) % count($wppm_tl_avatar_palette);
                        list($wppm_tl_avatar_bg,$wppm_tl_avatar_fg) = explode('|',$wppm_tl_avatar_palette[$wppm_tl_avatar_key]);
                        $wppm_tl_avatar_letter = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr(trim($project->project_name),0,1)) : strtoupper(substr(trim($project->project_name),0,1));
                        ?>
                        <div class="wppm-tl-project-cell">
                          <span class="wppm-tl-project-avatar" style="background-color:<?php echo esc_attr($wppm_tl_avatar_bg); ?>; color:<?php echo esc_attr($wppm_tl_avatar_fg); ?>"><?php echo esc_html($wppm_tl_avatar_letter); ?></span>
                          <span class="wppm-tl-project-name" title="<?php echo esc_attr($project->project_name); ?>"><?php echo esc_html($project->project_name); ?></span>
                        </div>
                      <?php } ?>
                    </td>
                    <td onmouseover="link=true;">
                    <?php if(!empty($task->status)){ ?>
                              <span class="wppm_td_task_status" style="background-color:<?php echo (isset($status->bg_color))? esc_attr($status->bg_color):"";?>; color: <?php echo (isset($status->color))? esc_attr($status->color):""; ?>"><span class="wppm-tl-pill-dot"></span><?php echo (isset($status->name))? esc_html($status->name):"" ?></span>
                    <?php } ?>
                    </td>
                    <td onmouseover="link=true;">
                      <?php if(!empty($task->priority)){ ?>
                              <span class ="wppm_td_task_priority" style="background-color:<?php echo (isset($priority->bg_color))? esc_attr($priority->bg_color):"" ;?>; color: <?php echo (isset($priority->color))? esc_attr($priority->color):""; ?>"><span class="dashicons dashicons-flag"></span><?php echo (isset($priority->name))? esc_html($priority->name):"" ?></span>
                      <?php } ?>
                    </td>
                    <?php
                    $wppm_tl_is_overdue = (!empty($task_end_date) && ($task->status!=4 && $task_end_date < $current_date && $task_end_date != '0000-00-00 00:00:00' && $task_end_date != '00-00-0000 00:00:00' && $task_end_date != '00-00-0000' && $task_end_date != '0000-00-00'));
                    if($wppm_default_task_date == 1 && $wppm_deafault_time_duration_task==0) { ?>
                            <?php $wppm_tl_no_date = function( $v ){ return empty( $v ) || preg_match( '/^0{2,4}-0{2}-0{2,4}/', (string) $v ); }; ?>
                            <td onmouseover="link=true;">
                            <?php if( ! $wppm_tl_no_date( $task_start_date ) ){ ?>
                                      <span class="wppm-tl-date is-split"><?php echo $wppm_tl_date_html( $task_start_date ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the closure ?></span>
                            <?php } else { ?><span class="wppm-tl-muted">&mdash;</span><?php } ?>
                            </td>
                            <td onmouseover="link=true;">
                            <?php if( ! $wppm_tl_no_date( $task_end_date ) ){ ?>
                              <span class="wppm-tl-date is-split<?php echo $wppm_tl_is_overdue ? ' overdue' : ''; ?>"<?php echo $wppm_tl_is_overdue ? ' title="'.esc_attr__('Overdue','taskbuilder').'"' : ''; ?>><?php
                                $wppm_tl_end_html = $wppm_tl_date_html( $task_end_date );
                                if ( $wppm_tl_is_overdue ) {
                                  $wppm_tl_end_html = str_replace( '<span class="wppm-tl-date-day">', '<span class="wppm-tl-date-day"><span class="dashicons dashicons-clock"></span>', $wppm_tl_end_html );
                                }
                                echo $wppm_tl_end_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the closure
                              ?></span>
                            <?php } else { ?><span class="wppm-tl-muted">&mdash;</span><?php } ?>
                            </td>
                    <?php } ?>
                    <?php if($wppm_deafault_time_duration_task==1){ ?>
                            <td onmouseover="link=true;" class="wppm_table_td"><span class="wppm-tl-date<?php echo $wppm_tl_is_overdue ? ' overdue' : ''; ?>"<?php echo $wppm_tl_is_overdue ? ' title="'.esc_attr__('Overdue','taskbuilder').'"' : ''; ?>><?php if($wppm_tl_is_overdue){ ?><span class="dashicons dashicons-clock"></span><?php } ?><?php echo isset($wppm_task_duration) ? esc_html($wppm_task_duration):"" ?></span></td>
                    <?php } ?>
                    <td onmouseover="link=true;">
                      <div class="wppm-tl-avatars">
                      <?php
                        $i=0;
                        if(!empty($project_data['users'])){
                          $proj_users = explode(',',$project_data['users']);
                        }
                        if(!empty($task->users)){
                          $users = explode(",",$task->users);
                          foreach($users as $user){
                            if( (!empty($proj_users)) && (in_array($user,$proj_users))){
                              $i++;
                              if( $i <= 4 ){
                                $userdata = get_userdata( $user );
                                if(!empty($userdata)){
                                  ?>
                                  <a href="#" title="<?php echo esc_attr($userdata->display_name); ?>">
                                    <?php echo get_avatar($userdata->ID, 25, "mysteryman")?>
                                  </a> <?php
                                }
                              }
                            }
                          }
                        }
                        if($i > 4){
                          ?>
                          <a href="#" class="wppm_avatar">
                            <span id="wppm_avatar" style="background-color:black;" class="avatar">+<?php echo esc_html($i-4) ?></span>
                          </a>
                        <?php } ?>
                        <?php
                        if($i==0){ ?>
                          <span class="wppm-tl-muted" title="<?php esc_attr_e('Unassigned','taskbuilder'); ?>">&mdash;</span>
                        <?php } ?>
                      </div>
                    </td>
                    <td onmouseover="link=true;">
                      <?php
                      $completion = 0;
                      if ($total != 0 && $total != NULL) {
                        $completion = intval($total_checked_items/$total*100);
                      }
                      ?>
                      <div class="wppm-tl-progress<?php echo ($completion >= 100) ? ' complete' : ''; ?>">
                        <span class="wppm-tl-progress-track"><span class="wppm-tl-progress-bar" style="width:<?php echo esc_attr($completion); ?>%"></span></span>
                        <span class="wppm-tl-progress-value"><?php echo esc_html($completion).'%'; ?></span>
                      </div>
                    </td>
                    <?php do_action('wppm_table_column', $task);?>
                  </tr>
        <?php   }
            } 
          }
          ?>
        </tbody>
      </table>
      <script>
      function wppm_tl_handle_click(event, id, url,project_id) {
        if ( ( event.ctrlKey || event.metaKey ) && url ) {
          window.open(url, '_blank');
        } else {
          wppm_open_task(id,project_id);
        }
      }
			</script>
      <?php
      $current_page=$page_no+1;
      $total_pages=ceil($totalrows/$task_per_page);
      $prev_page_no=$current_page-1;
      $prev_class=($prev_page_no==0)?'disabled':'';
      $next_page_no=($total_pages==$current_page)? $current_page-1:$current_page;
      $next_class=($total_pages==$current_page)?'disabled':'';
      $wppm_tl_showing_start = ($totalrows > 0) ? ($limit_start + 1) : 0;
      $wppm_tl_showing_end = $limit_start + $task_index;
      $wppm_tl_pages_window = array();
      if($total_pages > 0){
        $window = 2;
        for($p=1; $p <= $total_pages; $p++){
          if($p == 1 || $p == $total_pages || ($p >= $current_page - $window && $p <= $current_page + $window)){
            $wppm_tl_pages_window[] = $p;
          } elseif(empty($wppm_tl_pages_window) || end($wppm_tl_pages_window) !== '...'){
            $wppm_tl_pages_window[] = '...';
          }
        }
      }
      ?>
      <div class="wppm_task_result wppm-tl-empty" style="<?php echo esc_attr($total_pages==0)? '':'display: none;';?>">
        <span class="wppm-tl-empty-icon"><span class="dashicons dashicons-clipboard"></span></span>
        <span><?php esc_html_e('Your search request returned no results.','taskbuilder');?></span>
      </div>
    </div>
    <div class="wppm_task_pagination_container wppm-tl-pagination-bar">
      <div class="wppm-tl-pagination-summary">
        <?php echo esc_html_e('Showing','taskbuilder'); ?>&nbsp;<strong><?php echo esc_html($wppm_tl_showing_start) ?></strong>&nbsp;<?php echo esc_html_e('to','taskbuilder') ?>&nbsp;<strong><?php echo esc_html($wppm_tl_showing_end) ?></strong>&nbsp;<?php echo esc_html_e('of','taskbuilder') ?>&nbsp;<strong><?php echo esc_html($totalrows) ?></strong>&nbsp;<?php echo esc_html_e('Tasks','taskbuilder')?>
      </div>
      <div class="wppm_task_pagination" style="<?php echo esc_attr($total_pages==0)? "display:none;":"display:flex;"?>">
        <span <?php echo esc_attr($prev_class) ?>
          style="<?php echo (isset($prev_class) && esc_attr($prev_class)== 'disabled') ? 'display:none;':'display:inline-flex;'?>">
          <a class="wppm_pagination_prev wppm-tl-page-arrow" title="<?php echo esc_attr__('PREV','taskbuilder'); ?>" onclick="return wppm_load_prev_task_page(<?php echo esc_attr($prev_page_no) ?>,<?php echo esc_attr($page_no) ?>,'<?php echo esc_attr($sort_by)?>','<?php echo esc_attr($order) ?>');"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
        </span>
        <span class="wppm-tl-page-numbers">
          <?php foreach($wppm_tl_pages_window as $wppm_tl_page_item){
            if($wppm_tl_page_item === '...'){ ?>
              <span class="wppm-tl-page-ellipsis">&hellip;</span>
            <?php } else { ?>
              <?php /* page_no -1 makes wppm_load_next_task_page() always load the requested page. */ ?>
              <a class="wppm-tl-page-number<?php echo ($wppm_tl_page_item == $current_page) ? ' active' : ''; ?>" onclick="return wppm_load_next_task_page(<?php echo esc_attr($wppm_tl_page_item-1) ?>,-1,'<?php echo esc_attr($sort_by)?>','<?php echo esc_attr($order) ?>');"><?php echo esc_html($wppm_tl_page_item); ?></a>
            <?php }
          } ?>
        </span>
        <span <?php echo esc_attr($next_class) ?>
          style="<?php echo (isset($next_class) && esc_attr($next_class) == 'disabled')?'display:none;':'display:inline-flex;'?>">
          <a class="wppm_pagination_next wppm-tl-page-arrow" title="<?php echo esc_attr__('NEXT','taskbuilder'); ?>" onclick="return wppm_load_next_task_page(<?php echo esc_attr($next_page_no) ?>,<?php echo esc_attr($page_no) ?>,'<?php echo esc_attr($sort_by)?>','<?php echo esc_attr($order) ?>');"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
        </span>
      </div>
      <div class="wppm-tl-per-page">
        <label for="wppm_tl_per_page_select"><?php echo esc_html_e('Per page','taskbuilder'); ?></label>
        <select id="wppm_tl_per_page_select" onchange="return wppm_change_task_per_page(this.value);">
          <?php foreach($allowed_task_per_page as $wppm_tl_pp_option){ ?>
            <option value="<?php echo esc_attr($wppm_tl_pp_option); ?>" <?php echo ($task_per_page == $wppm_tl_pp_option) ? 'selected' : ''; ?>><?php echo esc_html($wppm_tl_pp_option); ?></option>
          <?php } ?>
        </select>
      </div>
    </div>
  </div>
</form>
<style>
  /* Extra columns added by add-ons (e.g. BuddyPress "Group") have no inline color:
     give them the same header colors as the core columns instead of admin.css's #304FFE. */
  #wppm_task_table th:not([style*="background"]){
    background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>;
  }
  #wppm_task_table th:not([style*="background"]) span:not([style]){
    color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>;
  }
	.select2-selection--single {
		height: 30px!important;
	}
  .select2-dropdown:hover {
    	color: #23527c!important;;
	}
	.select2-results__options{
		font:15px "Helvetica Neue",Arial,Helvetica,sans-serif !important;
		margin: 0!important;
		line-height: inherit!important;
	}
	.select2-selection__rendered{
		font:15px "Helvetica Neue",Arial,Helvetica,sans-serif !important;
		margin-top: 5px!important;
	}
	.select2-selection__rendered:hover{
		color: #2271b1 !important;
	}
	.select2-container--default .select2-results__option--highlighted.select2-results__option--selectable{
		background-color: #e85f08!important;
		color: white !important;
	}
  .select2-container {
    max-width: 150px !important;
    min-width: 150px !important;
  }

  .select2-selection--multiple {
    max-width: 290px !important;
    min-width: 290px !important;
  }

  #wppm_task_filter{
		min-height: 30px !important;
    max-height: 35px !important;
	}
  #wppm_task_table tr:nth-child(even) td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-even-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-item-even-text-color'])?>;
  }
  #wppm_task_table tr:nth-child(odd) td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-odd-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-item-odd-text-color'])?>;
  }
  #wppm_task_table tr:hover td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-hover-background-color'])?>;
  }
  #wppm_task_table tr:hover td{
    color: <?php echo esc_attr($appearance_settings['list-item-hover-text-color'])?>;
  }
  #wppm_add_new_task_btn_tl:hover{
    background-color:<?php echo esc_attr($appearance_settings['list-header-button-hover-color'])?>!important; 
  }
</style>
<script type="text/javascript">
    var link = true;
    window.listFilters = window.listFilters || {
    created_by: [],
    assigned: [],
    priority: [],
    start_date: "",
    end_date: ""
  };

  var listFilters = window.listFilters;
    jQuery( document ).ready( function( jQuery ) {
        // SET VALUES AFTER INIT
        let createdBy = <?php echo wp_json_encode(array_map('strval', $advanced_filter['created_by'] ?? [])); ?>;

        let assigned = <?php echo wp_json_encode(array_map('strval', $advanced_filter['assigned'] ?? [])); ?>;

        let priority = <?php echo wp_json_encode(array_map('strval', $advanced_filter['priority'] ?? [])); ?>;
        jQuery('#tb-created-by').val(createdBy).trigger('change');
        jQuery('#tb-assigned').val(assigned).trigger('change');
        jQuery('#tb-priority').val(priority).trigger('change');
        jQuery('#tb-start-date').val('<?php echo esc_attr($advanced_filter['start_date'] ?? ''); ?>');
        jQuery('#tb-end-date').val('<?php echo esc_attr($advanced_filter['end_date'] ?? ''); ?>');
        jQuery(document).off("click", "#tb-apply-filter").on("click", "#tb-apply-filter", function (e) {
          e.preventDefault();
        listFilters.created_by = jQuery("#tb-created-by").val() || [];
        listFilters.assigned   = jQuery("#tb-assigned").val() || [];
        listFilters.priority   = jQuery("#tb-priority").val() || [];
        listFilters.start_date = jQuery("#tb-start-date").val() || "";
        listFilters.end_date   = jQuery("#tb-end-date").val() || "";
        listFilters.id = "<?php echo esc_attr($project_id); ?>";
          renderActiveFilters(listFilters);
          setListFilterCookie(listFilters);
          triggerFilter(1, listFilters,'list');
        });
        jQuery(document).on("click", ".tb-remove", function () {
          let key = jQuery(this).attr("data-key");
          let value = jQuery(this).attr("data-value");
          // DATE REMOVE
          if (key === "date") {
            listFilters.start_date = "";
            listFilters.end_date = "";
            jQuery("#tb-start-date").val("");
            jQuery("#tb-end-date").val("");
          } else {
            listFilters[key] = (listFilters[key] || [])
            .map(String)
            .filter(v => v !== String(value));
            jQuery(`#tb-${key}`).val(listFilters[key]).trigger("change");
          }
          // REMOVE CHIP UI
          jQuery(this).closest(".tb-chip").remove();
          syncUIWithFilters(listFilters);
            // save cookie
          setListFilterCookie(listFilters);
            // reload data
          triggerFilter(1,listFilters,'list');
        });
        jQuery(document)
          .off("click", "#tb-reset-filter").on("click", "#tb-reset-filter", function () {
            resetFilters('list');
        });
        let saved = getListFilterCookie();
        if (saved && typeof saved === "object") {
          window.listFilters = {
            created_by: saved.created_by || [],
            assigned: saved.assigned || [],
            priority: saved.priority || [],
            start_date: saved.start_date || "",
            end_date: saved.end_date || ""
          };
          listFilters = window.listFilters;
        }
        setTimeout(function () {
          syncUIWithFilters(listFilters);
          renderActiveFilters(listFilters);
        }, 100);
      jQuery("input[name='wppm_task_search_filter']").keypress(function(e) {
            //Enter key
        if (e.which == 13) {
          wppm_task_search_filter('<?php echo esc_attr($page); ?>');
        }
      });
    jQuery("#wppm_task_name_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_task_name_img').show();
      jQuery('#wppm_chevron_sort_down_task_name_img').hide();
    });
    jQuery("#wppm_project_name_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_list_img').show();
      jQuery('#wppm_chevron_sort_down_project_list_img').hide();
    });
    jQuery("#wppm_status_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_status_img').show();
      jQuery('#wppm_chevron_sort_down_status_img').hide();
    });
    jQuery("#wppm_priority_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_priority_img').show();
      jQuery('#wppm_chevron_sort_down_priority_img').hide();
    });
    jQuery("#wppm_start_date_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_start_date_img').show();
      jQuery('#wppm_chevron_sort_down_start_date_img').hide();
    });
    jQuery("#wppm_end_date_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_end_date_img').show();
      jQuery('#wppm_chevron_sort_down_end_date_img').hide();
    });
     jQuery("#wppm_task_duration_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_task_duration_img').show();
      jQuery('#wppm_chevron_sort_down_task_duration_img').hide();
    });
    
  })
  // Filter + Project dropdowns (wppm_fancy_select() in admin.js); select2 only as a fallback for an older cached admin.js.
  jQuery('#wppm_task_list_proj_filter').val(<?php echo esc_attr($proj_filter) ?>);
  if (typeof wppm_fancy_select === 'function') {
    wppm_fancy_select('#wppm_task_filter', {
      groups: <?php echo wp_json_encode( array( 'view' => __( 'View', 'taskbuilder' ), 'status' => __( 'Status', 'taskbuilder' ), 'more' => __( 'More', 'taskbuilder' ) ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>,
      defaultGroup: 'status',
      meta: {
        all: ['view', 'dashicons-screenoptions'],
        open: ['view', 'dashicons-marker'],
        mine: ['view', 'dashicons-admin-users'],
        unassigned: ['view', 'dashicons-businessperson'],
        overdue: ['view', 'dashicons-clock'],
        archived: ['more', 'dashicons-archive']
      }
    });
    wppm_fancy_select('#wppm_task_list_proj_filter', {
      groups: <?php echo wp_json_encode( array( 'all' => '', 'projects' => __( 'Projects', 'taskbuilder' ) ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>,
      defaultGroup: 'projects',
      meta: { '0': ['all', 'dashicons-portfolio'] },
      search: true,
      searchPlaceholder: <?php echo wp_json_encode( __( 'Search projects...', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>,
      emptyText: <?php echo wp_json_encode( __( 'No matching projects', 'taskbuilder' ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>
    });
  } else {
    jQuery('#wppm_task_list_proj_filter').select2({ dropdownAutoWidth: true, width: 'auto' });
  }
  jQuery('#tb-created-by').select2({ dropdownAutoWidth: true, width: '100%'});
  jQuery('#tb-created-by').val(<?php echo wp_json_encode($advanced_filter['created_by'] ?? []); ?>).trigger('change');  
  jQuery('#tb-assigned').select2({ dropdownAutoWidth: true, width: '100%' });
  jQuery('#tb-assigned').val(<?php echo wp_json_encode($advanced_filter['assigned'] ?? []); ?>).trigger('change');
  jQuery('#tb-priority').select2({dropdownAutoWidth: true, width: '100%'});
  jQuery('#tb-priority').val(<?php echo wp_json_encode($advanced_filter['priority'] ?? []); ?>).trigger('change');
    /**
 * Bulk item selector change
 */
  function wppm_bulk_task_item_select_change() {
    jQuery("#wppm-task-bulk-actions-btn").show();
    var items = jQuery(".wppm-task-bulk-select:checked");
    var checked = items.length === 0 ? false : true;
    if(checked){
      jQuery(".wppm-bulk-selector").prop("checked", checked);
    }else{
      jQuery("#wppm-task-bulk-actions-btn").hide();
      jQuery(".wppm-bulk-selector").prop("checked", false);
    }
  }
  jQuery(document).off("click", "#tb-advanced-toggle").on("click", "#tb-advanced-toggle", function (e) {
    e.stopPropagation();
    jQuery("#tb-advanced-panel").toggleClass("tb-open");
  });

  /* Close on backdrop click */
  jQuery(document).on("click", "#tb-backdrop", function () {
    jQuery("#tb-advanced-panel").removeClass("tb-open");
    jQuery(this).removeClass("active");
  });

  /* Close on outside (desktop only) */
  jQuery(document).on("click", function (e) {
    if (window.innerWidth > 768) {
      if (!jQuery(e.target).closest("#tb-advanced-panel, #tb-advanced-toggle").length) {
        jQuery("#tb-advanced-panel").removeClass("tb-open");
      }
    }
  });jQuery(document).on("click", "#tb-close-filters", function () {
    jQuery("#tb-advanced-panel").removeClass("tb-open");
    jQuery("#tb-backdrop").removeClass("active");
  });
</script>
