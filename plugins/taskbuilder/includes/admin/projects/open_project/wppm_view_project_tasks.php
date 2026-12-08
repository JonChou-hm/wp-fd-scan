<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $wpdb,$current_user, $wppmfunction;
$task_per_page = 20;
$total_no_of_rows = 0;
$totalrows_tasks = 0;
$wppm_kb_status_totals = array();
$appearance_settings = get_option("wppm-ap-grid-view");
$cu_id = absint($current_user->ID);
$page_no = isset($_POST['page_no']) ? intval((sanitize_text_field(wp_unslash($_POST['page_no'])))) : '0';
$orderby_sql = (sanitize_sql_orderby( "load_order ASC" ));
$task_status = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}wppm_task_statuses ORDER BY $orderby_sql");
$wppm_task_time = get_option('wppm_task_time');
$page = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])) : '';
$id = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : 0;
$project_id = isset($_POST['project_id']) ? intval(sanitize_text_field(wp_unslash($_POST['project_id']))) : "0";
$wppm_date_setting = get_option('wppm_date_setting');
$search_tag = isset($_POST['task_search']) ? sanitize_text_field(wp_unslash($_POST['task_search'])) : '';
$filter_by = isset($_POST['wppm_task_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_filter'])) : "all";
$proj_filter = isset($_POST['wppm_proj_filter']) ? absint(wp_unslash($_POST['wppm_proj_filter'])) : "0";
$public_projects = isset($_POST['public_projects']) ? sanitize_text_field(wp_unslash($_POST['public_projects'])):"0";
/**
 * PRIORITIES
 */
$priorities = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}wppm_task_priorities ORDER BY id ASC");
/**
 * USERS
 */
$users = get_users(array('orderby' => 'display_name','order'   => 'ASC',));
/**
 * ASSIGNED USERS
 */
$assigned_rows = $wpdb->get_col( "SELECT users FROM {$wpdb->prefix}wppm_task WHERE users IS NOT NULL AND users != ''");
$all_assigned = array();
if (!empty($assigned_rows)) {
    foreach ($assigned_rows as $row) {
        // Handle comma separated IDs
        $ids = explode(',', $row);
        foreach ($ids as $uid) {
            $uid = absint(trim($uid));
            if ($uid > 0) {
                $all_assigned[$uid] = $uid;
            }
        }
    }
}
// Final unique IDs
$all_assigned = array_values($all_assigned);
if (isset($_POST['filters'])) {
  if (is_string($_POST['filters'])) {
      $advanced_filter = json_decode(stripslashes( sanitize_text_field(wp_unslash($_POST['filters']) ) ),true  );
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
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$wppm_hide_completed_status_task = get_option('wppm_hide_completed_status_task');
$wppm_hide_task_statuses_from_frontend = get_option('wppm_hide_task_statuses_from_frontend');
$wppm_deafault_time_duration_task = get_option('wppm_display_time_duration_task');
if(!empty($wppm_hide_task_statuses_from_frontend)){
  $wppm_hide_task_statuses_from_frontend = explode(",",$wppm_hide_task_statuses_from_frontend);
} else {
  $wppm_hide_task_statuses_from_frontend = '';
}
$filters = array(
	'search' => $search_tag,
	'filter'=>$filter_by,
	'proj_filter'=>$proj_filter
);
$grid_view_filter = $filters ;
$tl_filters = isset( $_COOKIE['wppm_grid_view_filters'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wppm_grid_view_filters'] ) ) : $grid_view_filter;
$tl_advanced_filters = [];
if($id != 0){
	if ( isset($_COOKIE['tb_kanban_filters']) ) {
		$tl_advanced_filters = json_decode(
			stripslashes($_COOKIE['tb_kanban_filters']),
			true
		);
		if ( ! is_array($tl_advanced_filters) ) {
			$tl_advanced_filters = [];
		}
	}
}else{
	if ( isset($_COOKIE['tb_filters']) ) {
		$tl_advanced_filters = json_decode(
			stripslashes($_COOKIE['tb_filters']),
			true
		);
		if ( ! is_array($tl_advanced_filters) ) {
			$tl_advanced_filters = [];
		}
	}
}

//$tl_advanced_filters = isset( $_COOKIE['wppm_advanced_filters'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wppm_advanced_filters'] ) ) : $tl_advanced_filters;
$filter_values = !empty($advanced_filter)
    ? $advanced_filter
    : $tl_advanced_filters;
$current_date = wp_date('Y-m-d');
$proj_attr = isset($_POST['wppm_project_attr']) ? sanitize_text_field(wp_unslash($_POST['wppm_project_attr'])):"";
$archived_where = " AND Task.is_archived = 0";
if ( isset($page) && $page === 'wppm-archived-tasks' ) {
  $archived_where = " AND Task.is_archived = 1";
}
if( isset($page) && $page === 'wppm-tasks'){
  $archived_where = " AND Task.is_archived = 0";
}
if (!empty($proj_attr)) {
    $wppm_proj_attr = $wpdb->prepare(
        ' AND proj.project_name = %s',
        $proj_attr
    );
} else {
    $wppm_proj_attr = '';
}
if ($id != 0 || $project_id != 0) {
    $final_project_id = ($project_id != 0) ? intval($project_id) : intval($id);
    $wppm_project_filter = $wpdb->prepare(
        ' AND Task.project = %d',
        $final_project_id
    );
} else {

    $wppm_project_filter = '';
}

$query = ("SELECT proj.*
		FROM {$wpdb->prefix}wppm_project AS proj
		Left join {$wpdb->prefix}wppm_project_meta proj_meta ON proj.id = proj_meta.project_id");
$santitize_order_by = esc_sql(sanitize_sql_orderby( "project_name ASC" ));
if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
	if(!empty($proj_attr )){
		$proj_attr = esc_sql($proj_attr);
		$where = $wpdb->prepare( 
					" WHERE proj.project_name = %s AND proj.is_archived = 0
					GROUP BY proj.id 
					ORDER BY {$santitize_order_by}",
					$proj_attr
				);
	}else{
		if(!empty($public_projects)){
			$where = $wpdb->prepare(
						" WHERE proj.id = proj_meta.project_id
						AND proj_meta.meta_key = %s
						AND proj_meta.meta_value = %d
						AND proj.is_archived = 0
						{$wppm_proj_attr}
						GROUP BY proj.id
						ORDER BY {$santitize_order_by}",
						'public_project',
						1
					);	
		}else{
			$where = " WHERE proj.is_archived = 0 GROUP BY proj.id ORDER BY '$santitize_order_by'";
		}
	}
}else{
	if(!empty($public_projects)){
			$where = $wpdb->prepare(
				" WHERE (
					proj.id = proj_meta.project_id
					AND proj_meta.meta_key = %s
					AND proj_meta.meta_value = %d
				)
				{$wppm_proj_attr} AND proj.is_archived = 0
				GROUP BY proj.id
				ORDER BY {$santitize_order_by}",
				'public_project',
				1
			);	
	} else{
		$where = $wpdb->prepare(
				" WHERE (
					FIND_IN_SET(%d, proj.users) AND proj.is_archived = 0
					OR (
						proj.id = proj_meta.project_id
						AND proj_meta.meta_key = %s
						AND proj_meta.meta_value = %d 
					)
					OR (
						proj.created_by = %d
					)
				)
				{$wppm_proj_attr}
				GROUP BY proj.id
				ORDER BY {$santitize_order_by}",
				$current_user->ID,
				'public_project',
				1,
				$cu_id
			);
	}
}
$where = apply_filters('wppm_project_filter_in_task_list_grid_view_where',$where);
$query.= $where;
$projects = $wpdb->get_results($query);
$wppm_tl_filter = "1=1";
if(!is_array($tl_filters)){
	$tl_filters  = json_decode($tl_filters);
	$tl_filters_arr = (array) $tl_filters;
} else{
$tl_filters_arr = $filters;
}
$search_tag = isset($_POST['task_search']) ? sanitize_text_field(wp_unslash($_POST['task_search'])) : $tl_filters_arr['search'];
$filter_by = isset($_POST['wppm_task_filter']) ? sanitize_text_field(wp_unslash($_POST['wppm_task_filter'])) : $tl_filters_arr['filter'];
$proj_filter = isset($_POST['wppm_proj_filter']) ? absint(wp_unslash($_POST['wppm_proj_filter'])) : $tl_filters_arr['proj_filter'];
$filters = array(
	'search'=>$search_tag,
	'filter'=>$filter_by,
	'proj_filter' =>$proj_filter
);
// Inside a project's Kanban tab this file is included after the project header was printed
// (wppm_get_project_tasks_kanban_view.php), when headers can no longer be sent - same guard
// as the task list (wppm_tasks_list.php).
if ( ! headers_sent() ) {
	setcookie('wppm_grid_view_filters',wp_json_encode( $filters ),time() + 3600);
}
if($filter_by=='all'){
  if($wppm_hide_completed_status_task == 0){
     $wppm_tl_filter = "Task.status!='4'";
  }
}
if($filter_by=='4'){
	$wppm_tl_filter = "Task.status='4'";
}elseif($filter_by=='overdue'){
	$wppm_tl_filter = "Task.status!='4' AND Task.end_date IS NOT NULL AND Task.end_date > '1000-01-01' AND (CAST(Task.end_date AS DATE)) < '$current_date'"; // no due date (0000-00-00) is not overdue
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
}elseif($filter_by == 'today'){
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
  foreach ($assigned_ids as $user_id) {
    $assigned_sql[] = "FIND_IN_SET('$user_id', Task.users)";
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
  foreach ($assigned_ids as $user_id) {
    $assigned_sql[] = "FIND_IN_SET('$user_id', Task.users)";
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
// Subtasks are shown only within their parent task, never as their own row/card in project views.
$wppm_tl_filter .= " AND (Task.parent_task_id = 0 OR Task.parent_task_id IS NULL)";

if(!empty($wppm_hide_task_statuses_from_frontend) && is_array($wppm_hide_task_statuses_from_frontend) && (isset($_POST['is_frontend']) && sanitize_text_field($_POST['is_frontend'])==1)){
  foreach($wppm_hide_task_statuses_from_frontend as $status){
    $wppm_tl_filter .= " AND Task.status != '$status'";
  }
}

if($proj_filter!=0){
	$proj_filter = absint( $proj_filter );
    $wppm_task_by_proj_filter = $wpdb->prepare(
        "Task.project = %d AND proj.is_archived = 0", 
        $proj_filter
    );
}else{
	$wppm_task_by_proj_filter ="1=1";
}
if(!empty($task_status)){
	foreach($task_status as $status) {
		$status_id = absint($status->id);
		if(!empty($search_tag)){
			$search_tag_text = '%'.$wpdb->esc_like($search_tag).'%';
			// Search by ID too: "12" or "#12" also matches the task with that ID.
			$wppm_search_id_sql = preg_match( '/^#?\s*(\d+)$/', trim( (string) $search_tag ), $wppm_search_id_m ) ? $wpdb->prepare( 'Task.id = %d OR ', $wppm_search_id_m[1] ) : '';
			if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
				$query = ("SELECT Task.*
							FROM {$wpdb->prefix}wppm_task AS Task
							Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
							Left join {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
							Left join {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
							Left join {$wpdb->base_prefix}users user ON (FIND_IN_SET(user.ID,Task.users)>0)
							Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
						");
				$no_of_rows = ( "SELECT count(*) FROM ($query");
				if(!empty($public_projects)){
					$where = $wpdb->prepare(
							" WHERE (
								proj_meta.meta_key = %s
								AND proj_meta.meta_value = %d
							)
							AND {$wppm_tl_filter}
							AND {$wppm_task_by_proj_filter}
							AND (
								{$wppm_search_id_sql}Task.task_name LIKE %s
								OR proj.project_name LIKE %s
								OR task_statuses.name LIKE %s
								OR task_priorities.name LIKE %s
								OR user.display_name LIKE %s
							)
							AND Task.status = %d ",
							'public_project',
							1,
							$search_tag_text,
							$search_tag_text,
							$search_tag_text,
							$search_tag_text,
							$search_tag_text,
							$status_id
						);
				}else{
					$where = $wpdb->prepare(
						" WHERE {$wppm_tl_filter}
						AND {$wppm_task_by_proj_filter}
						AND (
							{$wppm_search_id_sql}Task.task_name LIKE %s
							OR proj.project_name LIKE %s
							OR task_statuses.name LIKE %s
							OR task_priorities.name LIKE %s
							OR user.display_name LIKE %s
						)
						AND Task.status = %d ",
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$status_id
					);				
				}
			} else{
				$query = ("SELECT Task.*
					FROM {$wpdb->prefix}wppm_task AS Task
					Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
					Left join {$wpdb->prefix}wppm_task_statuses task_statuses ON Task.status = task_statuses.id
					Left join {$wpdb->prefix}wppm_task_priorities task_priorities ON Task.priority = task_priorities.id
					Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
					Left join {$wpdb->base_prefix}users user ON (FIND_IN_SET(user.ID,Task.users)>0)
					Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
					");
				$no_of_rows = ( "SELECT count(*) FROM ($query");
				if(!empty($public_projects)){
					$where = $wpdb->prepare(
						" WHERE (
							proj_meta.meta_key = %s
							AND proj_meta.meta_value = %d
						)
						AND proj.is_archived = 0
						AND {$wppm_tl_filter}
						AND {$wppm_task_by_proj_filter}
						AND (
							{$wppm_search_id_sql}Task.task_name LIKE %s
							OR proj.project_name LIKE %s
							OR task_statuses.name LIKE %s
							OR task_priorities.name LIKE %s
							OR user.display_name LIKE %s
						)
						AND Task.status = %d ",
						'public_project',
						1,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$status_id
					);
				}else{
					$where = $wpdb->prepare(
						" WHERE {$wppm_tl_filter} AND proj.is_archived = 0
						AND {$wppm_task_by_proj_filter}
						AND (
							(
								FIND_IN_SET(%d, Task.users) > 0
								OR Task.created_by = %d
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
								OR ( proj.created_by = %d AND FIND_IN_SET(%d, proj.users) > 0 )
							)
							AND (
								{$wppm_search_id_sql}Task.task_name LIKE %s
								OR proj.project_name LIKE %s
								OR task_statuses.name LIKE %s
								OR task_priorities.name LIKE %s
								OR user.display_name LIKE %s
							)
						)
						AND Task.status = %d ",
						$current_user->ID,
						$cu_id,
						$cu_id,
						1,
						$current_user->ID,
						'public_project',
						1,
						$cu_id,
						$current_user->ID,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$search_tag_text,
						$status_id
					);
				}
			}
		}else{
			if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
				$query = ( "SELECT Task.* FROM {$wpdb->prefix}wppm_task AS Task
							Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
							Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
				");
				$no_of_rows = ( "SELECT count(*) FROM ($query");
				if(!empty($public_projects)){
					$where = $wpdb->prepare(
							" WHERE (
								proj_meta.meta_key = %s
								AND proj_meta.meta_value = %d
							)
							AND {$wppm_tl_filter} 
							AND proj.is_archived = 0
							AND {$wppm_task_by_proj_filter}
							AND Task.status = %d ",
							'public_project',
							1,
							$status_id
						);
				}else{
					$where = $wpdb->prepare(
						" WHERE {$wppm_tl_filter}
						AND {$wppm_task_by_proj_filter}
						AND proj.is_archived = 0
						AND Task.status = %d ",
						$status_id
					);
				}
			}else{
				$query = ( "SELECT Task.*
					FROM {$wpdb->prefix}wppm_task AS Task
					Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
					Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
					Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
					");
				$no_of_rows = ( "SELECT count(*) FROM ($query");
				if(!empty($public_projects)){
					$where = $wpdb->prepare(
							" WHERE (
								proj_meta.meta_key = %s
								AND proj_meta.meta_value = %d
							)
							AND {$wppm_tl_filter} 
							AND proj.is_archived = 0
							AND {$wppm_task_by_proj_filter}
							AND Task.status = %d ",
							'public_project',
							1,
							$status_id
						);
				} else{
					$where = $wpdb->prepare(
						" WHERE {$wppm_tl_filter}
						AND {$wppm_task_by_proj_filter}
						AND proj.is_archived = 0
						AND (
							FIND_IN_SET(%d, Task.users) > 0
							OR Task.created_by = %d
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
							OR ( proj.created_by = %d AND FIND_IN_SET(%d, proj.users) > 0 )
						)
						AND Task.status = %d ",
						$current_user->ID,
						$cu_id,
						$cu_id,
						1,
						$current_user->ID,
						'public_project',
						1,
						$cu_id,
						$current_user->ID,
						$status_id
					);
				}
			}
		} 
		$query = apply_filters('wppm_query_for_grid_view',$query);
		$no_of_rows = apply_filters('wppm_number_of_rows_query_for_grid_view',$no_of_rows);
		$where.= $wppm_proj_attr;
		if($filter_by != 'archived'){
			$where .= $archived_where;
		}
		if($id!=0){
			$where .=$wppm_project_filter;
		}
		$where = apply_filters('wppm_task_list_where_for_grid_view',$where,$wppm_tl_filter,$search_tag);
		$no_of_rows .= $where;
		$no_of_rows .= " Group by Task.id) AS Task";
		$no_of_rows = apply_filters('wppm_task_list_no_of_rows_for_grid_view',$no_of_rows);
		$totalrows = $wpdb->get_var($no_of_rows);
		$totalrows_tasks +=$totalrows;
		$wppm_kb_status_totals[$status_id] = (int) $totalrows; // per-column count shown in the kanban header
		if($total_no_of_rows > $totalrows){
			$totalrows = $total_no_of_rows;
		}else{
			$total_no_of_rows = $totalrows;
		}
		$limit_start=$page_no*$task_per_page;
		$limit="\n LIMIT ".$limit_start.",".$task_per_page." ";
		$current_page=$page_no+1;
		$query = apply_filters('wppm_tasks_grid_view_query',$query,$search_tag);
		$where .= " Group by Task.id";
		$query .= $where;
		$query = apply_filters('wppm_task_list_grid_view_query',$query);
		$query = $query.$limit;
		$wppm_task_fillter[] = $wpdb->get_results($query);
	}
	$total_pages=ceil($total_no_of_rows/$task_per_page);
	$prev_page_no=$current_page-1;
	$prev_class=(!$prev_page_no)?'disabled':'';
	$next_page_no=($total_pages==$current_page)? $current_page-1:$current_page;
	$next_class=($total_pages==$current_page)?'disabled':'';
	$flag = false;
	if(!empty($wppm_task_fillter)){
		foreach($wppm_task_fillter as $key_filter=>$val_filter){
			foreach($val_filter as $key=>$val){
				$val_array = (array) $val;
				$tusers =  $val_array['users'];
				$tusers_arr = explode(',',$tusers);
				$tproject_id = ($val_array['project']);
				if(!empty($tusers) && in_array($current_user->ID,$tusers_arr)){
					$project_user_role = $wpdb->get_var( $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", absint($tproject_id), absint($cu_id)));
					$project_users = $wpdb->get_var( $wpdb->prepare( "SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d", absint($tproject_id)));
					$project_users_arr = explode(',',(string)$project_users);
					if((!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)){
						$flag = true;
						break;
					}
				}
			}
		}
	}
}
$todo_status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses where id=%d",1));
$inp_status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses where id=%d",2));
$hold_status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses where id=%d",3));
$completed_status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses where id=%d",4));
$todo_status_style = (!empty($todo_status_name))? "display:inline" :"display:none;";
$inp_status_style = (!empty($inp_status_name))? "display:inline" :"display:none;";
$hold_status_style = (!empty($hold_status_name))? "display:inline" :"display:none;";
$completed_status_style = (!empty($completed_status_name))? "display:inline" :"display:none;";
if ( empty( $id ) ) {
	$proj_filter_style = 'display:inline;';
} else {
   $proj_filter_style = 'display:none;';
}
if( isset($page) && $page === 'wppm-tasks'){
	$arch_filter_style = "display:inline;";
	$dashboard_style  = "display:inline;";
}else{
  	$arch_filter_style = "display:none;";
	$dashboard_style  = "display:none;";
}

if ( isset($page) && $page === 'wppm-archived-tasks' ) {
  $arch_filter_style = "display:none;";
} else {
  $arch_filter_style = "display:flex;";
}
?>
<form name="wppm_view_project_task" id="wppm_view_project_task">
	<?php
	if(($current_user->has_cap('manage_options') || $wppmfunction->has_permission('add_new_task',0) || $wppm_current_user_capability=='wppm_manager'|| ($flag==true)) && (isset($page) && $page != 'wppm-archived-tasks' )){
		$style = "display:inline;";
	}else{
		$style = "display:none;";
	}
	$style = apply_filters('wppm_add_new_task_btn_style_grid_view',$style);
	// Only swap the default display:inline for inline-flex (icon + label alignment); keep whatever else the filter returned.
	$wppm_kb_btn_style = preg_replace( '/display\s*:\s*inline\s*(;|$)/i', 'display:inline-flex;', (string) $style );
	// Tasks page header buttons use the Task List button colors (Appearance > Task List), so
	// "Add New" looks the same in List and Kanban view. Card/board colors stay on Grid View.
	$wppm_kb_list_ap = get_option('wppm-ap-task-list');
	$wppmfunction->wppm_apply_modern_list_header( $wppm_kb_list_ap );
	$wppm_kb_list_ap = is_array($wppm_kb_list_ap) ? $wppm_kb_list_ap : array();
	$wppm_kb_add_bg    = isset($wppm_kb_list_ap['list-header-button-background-color']) ? $wppm_kb_list_ap['list-header-button-background-color'] : '#4f46e5';
	$wppm_kb_add_text  = isset($wppm_kb_list_ap['list-header-button-text-color']) ? $wppm_kb_list_ap['list-header-button-text-color'] : '#ffffff';
	$wppm_kb_add_hover = isset($wppm_kb_list_ap['list-header-button-hover-color']) ? $wppm_kb_list_ap['list-header-button-hover-color'] : '#4338ca';
	$wppm_kb_in_project = !empty($id);
	$wppm_kb_is_archived_page = ( isset($page) && $page === 'wppm-archived-tasks' );
	// Tasks per status on the current page (fallback when the status total isn't known).
	$wppm_kb_page_counts = array();
	if(!empty($wppm_task_fillter)){
		foreach($wppm_task_fillter as $wppm_kb_tasks){
			foreach((array) $wppm_kb_tasks as $wppm_kb_task){
				$wppm_kb_page_counts[$wppm_kb_task->status] = (isset($wppm_kb_page_counts[$wppm_kb_task->status]) ? $wppm_kb_page_counts[$wppm_kb_task->status] : 0) + 1;
			}
		}
	}
	$wppm_kb_avatar_palette = array('#eef2ff|#4f46e5','#fce7f3|#db2777','#dcfce7|#16a34a','#fef3c7|#d97706','#e0f2fe|#0284c7','#f3e8ff|#9333ea','#ffe4e6|#e11d48','#e2e8f0|#475569');
	?>
	<?php /* Wrapper div (not the form) carries the scope: inside a project this form is nested in
	         #wppm_open_project_kanban_view and browsers drop a nested <form> tag entirely. */ ?>
	<div class="wppm-kb-shell<?php echo $wppm_kb_in_project ? ' wppm-kb-embedded' : ''; ?>">
	<?php if(!$wppm_kb_in_project){ ?>
	<div class="wppm-kb-header">
		<div class="wppm-kb-header-title">
			<div class="wppm-kb-header-title-row">
				<span class="wppm-heading-inline"><?php echo $wppm_kb_is_archived_page ? esc_html__('Archived Tasks','taskbuilder') : esc_html__('Tasks','taskbuilder'); ?></span>
				<span class="wppm-kb-header-count"><?php echo esc_html($totalrows_tasks); ?></span>
			</div>
			<span class="wppm-kb-header-subtitle"><?php echo $wppm_kb_is_archived_page ? esc_html__('Tasks that have been archived from your projects.','taskbuilder') : esc_html__('Plan, track and deliver your work in one place.','taskbuilder'); ?></span>
		</div>
		<div class="wppm-kb-header-actions">
			<!-- Dashboard Button -->
			<a class="wppm-add-new-btn secondary" style="<?php echo esc_attr($wppm_kb_btn_style); ?>" href="<?php echo esc_url( WPPM_Functions::wppm_dashboard_url() ); ?>" title="<?php echo esc_attr_e('Go to Dashboard','taskbuilder'); ?>">
				<span class="dashicons dashicons-chart-area"></span>
				<span><?php esc_html_e('Dashboard','taskbuilder'); ?></span>
			</a>
			<span class="wppm-add-new-btn primary" id="wppm_add_new_task_btn_kb" role="button" tabindex="0" onclick="wppm_add_new_task('',<?php echo (int)$id; ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_add_new_task('',<?php echo (int)$id; ?>);}" style="background-color:<?php echo esc_attr($wppm_kb_add_bg)?>;border-color:<?php echo esc_attr($wppm_kb_add_bg)?>;color:<?php echo esc_attr($wppm_kb_add_text)?>;<?php echo esc_attr($wppm_kb_btn_style) ?>">
				<img class="wppm_add_new_task_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/plus_icon.svg'); ?>" alt="">
				<span><?php echo esc_html__('Add New','taskbuilder');?></span>
			</span>
		</div>
	</div>
	<?php } ?>
	<div class="wppm-kb-toolbar">
		<div class="wppm-kb-toolbar-filters">
			<?php if(!$wppm_kb_in_project){ ?>
			<div class="wppm-kb-view-toggle" role="group" aria-label="<?php echo esc_attr__('View','taskbuilder'); ?>">
				<button type="button" class="wppm-kb-view-btn" id="wppm_list_view_btn" aria-pressed="false" onclick="wppm_get_task_list(0,<?php echo esc_attr($id)?>)"><span class="dashicons dashicons-editor-justify"></span><?php echo esc_html_e('List view','taskbuilder');?></button>
				<?php /* Clicking the active view reloads it (same page, keeps the search). */ ?>
				<button type="button" class="wppm-kb-view-btn active" aria-pressed="true" title="<?php echo esc_attr__('Reload','taskbuilder'); ?>" onclick="wppm_view_task_search_filter('<?php echo esc_attr($page_no)?>','<?php echo esc_attr($page)?>','<?php echo esc_attr($id)?>')"><span class="dashicons dashicons-screenoptions"></span><?php echo esc_html_e('Grid view','taskbuilder');?></button>
				<?php // Gantt / Calendar: Pro add-on views (locked "Pro" button for site admins in wp-admin when missing).
				foreach ( wppm_task_pro_views() as $wppm_kb_view_key => $wppm_kb_view ) {
					if ( wppm_task_view_enabled( $wppm_kb_view_key ) ) { ?>
				<button type="button" class="wppm-kb-view-btn" id="wppm_<?php echo esc_attr( $wppm_kb_view_key ); ?>_view_btn" aria-pressed="false" onclick="wppm_get_tasks_timeline_view('<?php echo esc_attr( $wppm_kb_view_key ); ?>')"><span class="dashicons <?php echo esc_attr( $wppm_kb_view['icon'] ); ?>"></span><?php echo esc_html( $wppm_kb_view['label'] ); ?></button>
				<?php } elseif ( wppm_task_view_locked( $wppm_kb_view_key ) ) {
						echo wppm_locked_task_view_html( $wppm_kb_view_key, 'wppm-kb-view-btn' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
					}
				} ?>
			</div>
			<?php } ?>
			<div id="wppm_task_filter_container">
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
					<label for="wppm_task_filter"> <?php echo esc_html__('Filter','taskbuilder');?></label>
					<select id="wppm_task_filter" name="wppm_task_filter" onchange="wppm_apply_task_filter_grid_view('<?php echo esc_attr($page)?>','<?php echo esc_attr($id)?>')" class="form-control">
					<option value="all"<?php echo ($filter_by == "all")? 'selected':""?>><?php echo esc_html__('All','taskbuilder');?></option>
					<option value="1" data-color="<?php echo esc_attr( $wppm_fs_status_color(1) ); ?>" style="<?php echo esc_attr($todo_status_style); ?>" <?php echo ($filter_by == "1")? 'selected':""?>><?php echo  esc_html__($todo_status_name);?></option>
					<option value="2" data-color="<?php echo esc_attr( $wppm_fs_status_color(2) ); ?>" style="<?php echo esc_attr($inp_status_style); ?>" <?php echo ($filter_by == "2")? 'selected':""?>><?php echo  esc_html__($inp_status_name);?></option>
					<option value="3" data-color="<?php echo esc_attr( $wppm_fs_status_color(3) ); ?>" style="<?php echo esc_attr($hold_status_style); ?>" <?php echo ($filter_by == "3")? 'selected':""?>><?php echo  esc_html__($hold_status_name);?></option>
					<option value="4" data-color="<?php echo esc_attr( $wppm_fs_status_color(4) ); ?>" style="<?php echo esc_attr($completed_status_style); ?>" <?php echo ($filter_by == "4")? 'selected':""?>><?php echo  esc_html__($completed_status_name);?></option>
					<option value="mine" <?php echo ($filter_by == "mine")? 'selected':""?>><?php echo  esc_html__('Mine','taskbuilder');?></option>
					<option value="unassigned" <?php echo ($filter_by == "unassigned")? 'selected':""?>><?php echo  esc_html__('Unassigned','taskbuilder');?></option>
					<option value="overdue" <?php echo ($filter_by == "overdue")? 'selected':""?>><?php echo  esc_html__('Overdue','taskbuilder');?></option>
					<option value="archived" style="<?php echo esc_attr($arch_filter_style) ?>" <?php echo ($filter_by == "archived")? 'selected':""?>><?php echo  esc_html__('Archived','taskbuilder');?></option>
					</select>
				</div>
				<div class="wppm-filter-item wppm_project_autocomplete_container wppm-kb-project-filter" style="<?php echo esc_attr($proj_filter_style)?>">
					<label for="wppm_task_list_proj_filter">
						<?php echo esc_html__('Project','taskbuilder');?>
					</label>
					<select searchable="search here" onchange="wppm_tasks_by_select_project_grid_view('<?php echo esc_attr($page)?>')" class="form-control" size="40" name="wppm_task_list_proj_filter" id="wppm_task_list_proj_filter">
						<option value="0" <?php echo ($proj_filter == 0)? 'selected':""?>><?php echo esc_html__('All','taskbuilder');?></option>
						<?php
							if(!empty($projects)){
								foreach($projects as $proj) {
									?>
									<option value="<?php echo esc_attr($proj->id)?>" <?php echo $wppm_fs_proj_avatar( $proj ); ?> <?php echo ($proj_filter == $proj->id)? 'selected':""?>><?php echo esc_html($proj->project_name,'taskbuilder');?></option>
							<?php }
							} ?>
					</select>
				</div>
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
					<h4><?php echo esc_html_e('Created By', 'taskbuilder'); ?></h4>
					<select id="tb-created-by" class="form-control" multiple>
						<?php
						if(!empty($users)){
							foreach($users as $user): ?>
							<option value="<?php echo esc_attr($user->ID); ?>"><?php echo esc_html($user->display_name); ?></option>
						<?php endforeach; }?>
					</select>
					<h4><?php echo esc_html_e('Assigned To', 'taskbuilder'); ?></h4>
					<select id="tb-assigned" multiple>
					<?php
					if(!empty($all_assigned)){
						foreach($all_assigned as $uid){
							$user = get_userdata($uid);
							if($user){
						?>
							<option value="<?php echo esc_attr($uid); ?>">
							<?php echo esc_html($user->display_name); ?>
							</option>
						<?php } }
					} ?>
					</select>
					</div>
					<div class="tb-section">
					<h4><?php echo esc_html_e('Priority', 'taskbuilder'); ?></h4>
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
					<h4><?php echo esc_html_e('Date', 'taskbuilder'); ?></h4>
					<input type="date" class="form-control" id="tb-start-date">
					<input type="date" class="form-control"id="tb-end-date">
					</div>
					<div id="tb-filter-actions">
					<button class="wppm-submit-btn" id="tb-apply-filter" type="button"><?php echo esc_html_e('Apply', 'taskbuilder'); ?></button>
					<button class="wppm_reset_btn" id="tb-reset-filter" type="button"><?php echo esc_html_e('Reset', 'taskbuilder'); ?></button>
					</div>
				</div>
				</div>
				<div id="tb-backdrop"></div>
			</div>
			<div class="wppm_display_submit">
				<div class="wppm-filter-actions">
					<span class="wppm-link wppm-kb-reset-link" role="button" tabindex="0" onclick="wppm_tl_reset_grid_view_filter('<?php echo esc_attr($page)?>',<?php echo esc_attr($id)?>)"><span class="dashicons dashicons-undo"></span><?php echo esc_html__('Reset','taskbuilder');?></span>
				</div>
			</div>
		</div>
		<div id="wppm_task_search" class="wppm-kb-search">
			<img class="wppm-kb-search-icon" width="15" height="15" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/search.svg'); ?>" alt="">
			<input type="search" id="wppm_view_task_search_filter" name="wppm_view_task_search_filter" class="form-control form-control-sm wppm-kb-search-input" aria-controls="selection-datatable" placeholder="<?php echo esc_attr__('Search','taskbuilder');?>" value="<?php echo (!empty($search_tag)) ? esc_attr($search_tag) : "" ?>">
		</div>
	</div>
	<input type="hidden" name="wppm_proj_id" id="wppm_proj_id" value="<?php echo esc_attr($id);?>">
	<div class="wppm_task_container wppm-kb-board" id="wppm_task_container">
		<?php
		if(!empty($task_status)){
			foreach($task_status as $status) {
				$wppm_kb_col_count = isset($wppm_kb_status_totals[$status->id]) ? $wppm_kb_status_totals[$status->id] : (isset($wppm_kb_page_counts[$status->id]) ? $wppm_kb_page_counts[$status->id] : 0);
				?>
				<div class="wppm_task_list wppm-kb-col" id="wppm_task_list_<?php echo esc_attr($status->id)?>" style="--kb-status:<?php echo esc_attr($status->bg_color)?>;">
					<div class="wppm-kb-col-head" style="border-top-color:<?php echo esc_attr($status->bg_color)?>;">
						<span class="wppm-kb-col-dot" style="background-color:<?php echo esc_attr($status->bg_color)?>;"></span>
						<span class="wppm_status_name wppm-kb-col-title"><?php echo esc_html($status->name);?></span>
						<span class="wppm-kb-col-count"><?php echo esc_html($wppm_kb_col_count); ?></span>
						<span class="wppm_add_new_icon wppm-kb-col-add" role="button" tabindex="0" title="<?php echo esc_attr( sprintf( __('Add task in %s','taskbuilder'), $status->name ) ); ?>" onclick="wppm_kb_add_task_in_status(<?php echo (int)$status->id; ?>,<?php echo (int)$id; ?>)" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();wppm_kb_add_task_in_status(<?php echo (int)$status->id; ?>,<?php echo (int)$id; ?>);}"><span class="dashicons dashicons-plus-alt2"></span></span>
					</div>
					<div id="wppm_card_body_container_<?php echo esc_attr($status->id) ?>" class="wppm-kb-col-body">
					<?php
					$total_checklist_items=0;
					$total_checked_items=0;
					$task_per_status = false;
					$total_tasks = 0;
					if(!empty($wppm_task_fillter)){
						foreach($wppm_task_fillter as $key=>$tasks){
							foreach($tasks as $task){
								$total_tasks++;
								$wppm_task_duration = $wppmfunction->wppm_get_duration($task->start_date,$task->end_date);
								if((!empty($task)) && $task->status==$status->id){
									$task_per_status = true;
									$task_priority = null;
									if(isset($task->priority)){
										$tpriority = ($task->priority);
										$task_priority = $wpdb->get_row(
											$wpdb->prepare(
												"SELECT * FROM {$wpdb->prefix}wppm_task_priorities
												WHERE id = %d",
												absint($tpriority)
											)
										);
									}
									if($wppm_task_time == 1){
										$task_end_date = $task->end_date;
										$teDate = new DateTime($task->end_date);
										if($task->end_date=='0000-00-00 00:00:00'){
											if($wppm_date_setting=='Y-m-d H:i:s'){
												$task_end_date = '0000-00-00 00:00:00';
											}elseif($wppm_date_setting=='d-m-Y H:i:s'){
												$task_end_date = '00-00-0000 00:00:00';
											}elseif($wppm_date_setting=='m-d-Y H:i:s'){
												$task_end_date = '00-00-0000 00:00:00';
											}else{
												$task_end_date = '0000-00-00 00:00:00';
											}
										}else{
											$task_end_date = $teDate->format($wppm_date_setting);
										}
									}elseif($wppm_task_time == 0){
										$teDate = new DateTime($task->end_date);
										$task_end_date = $teDate->format('Y-m-d');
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
										}else{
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
									if(!empty($task->id)){
										$tid = absint( $task->id );
										$checklists = $wpdb->get_results(
											$wpdb->prepare(
												"SELECT * FROM {$wpdb->prefix}wppm_checklist WHERE task_id = %d",
												$tid
											)
										);
										$total = $wpdb->get_var(
											$wpdb->prepare(
												"SELECT COUNT(Items.id)
												FROM {$wpdb->prefix}wppm_checklist_items AS Items
												LEFT JOIN {$wpdb->prefix}wppm_checklist AS checklist
													ON Items.checklist_id = checklist.id
												WHERE checklist.task_id = %d",
												$tid
											)
										);
										$total_checked_items = (int) $wpdb->get_var(
											$wpdb->prepare(
												"SELECT COUNT(Items.id)
												FROM {$wpdb->prefix}wppm_checklist_items AS Items
												INNER JOIN {$wpdb->prefix}wppm_checklist AS checklist
													ON Items.checklist_id = checklist.id
												WHERE checklist.task_id = %d
												AND Items.checked = 1",
												absint($tid)
											)
										);
										$project_data = $wppmfunction->get_project($task->project);
										$wppm_kb_has_end_date = (strpos((string) $task->end_date, '0000-00-00') !== 0);
										$wppm_kb_overdue = ($task->status!=4 && $wppm_kb_has_end_date && $task->end_date < $current_date);
										$wppm_kb_completion = ((int) $total > 0) ? intval($total_checked_items / $total * 100) : 0;
										$wppm_kb_proj_name = isset($project_data['project_name']) ? $project_data['project_name'] : '';
										?>
										<div class="wppm_card_body wppm-kb-card<?php echo $wppm_kb_overdue ? ' is-overdue' : ''; ?><?php echo (int) $task->status === 4 ? ' is-done' : ''; ?>" style="background-color:<?php echo esc_attr($appearance_settings['grid-background-color'])?>!important;color:<?php echo esc_attr($appearance_settings['grid-header-text-color'])?>!important;" onclick="wppm_open_task(<?php echo esc_attr($task->id)?>,<?php echo esc_attr($id);?>)" id="wppm_draggable_card_<?php echo esc_attr($task->id)?>">
											<div class="wppm-kb-card-top">
												<?php if(!empty($task_priority->name)){ ?>
													<span class="wppm_td_task_priority" style="background-color:<?php echo (!empty($task_priority->bg_color))? esc_attr($task_priority->bg_color):"";?>;color:<?php echo (!empty($task_priority->color))? esc_attr($task_priority->color):"";?>"><span class="dashicons dashicons-flag"></span><?php echo esc_html($task_priority->name); ?></span>
												<?php } else { ?>
													<span class="wppm-kb-card-id">#<?php echo esc_html($task->id); ?></span>
												<?php } ?>
												<div class="wppm_card_task_action wppm-kb-card-actions">
													<?php if((int) $total > 0){ ?><span class="wppm-kb-checklist<?php echo ((int) $total > 0 && $total_checked_items >= $total) ? ' done' : ''; ?>" title="<?php echo esc_attr__('Checklist','taskbuilder'); ?>"><span class="dashicons dashicons-yes-alt"></span><span class="wppm_checklist_total_checked_item"><?php echo esc_html($total_checked_items.'/'.$total)?></span></span><?php } ?>
													<?php
													// Same checks the Edit Task Details / Delete Task modals enforce server-side.
													$wppm_kb_can_edit = ((($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task->id)) && $task->is_archived != 1);
													$wppm_kb_can_delete = (($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('delete_task',$task->id) || $wppm_current_user_capability == 'wppm_admin');
													if($wppm_kb_can_edit || $wppm_kb_can_delete){ ?>
													<button type="button" class="wppm_show_dropdown_menu wppm-kb-card-menu" id="wppm_task_action_<?php echo esc_attr($task->id);?>" aria-haspopup="menu" aria-expanded="false" aria-label="<?php echo esc_attr__('Task actions','taskbuilder'); ?>" data-task-id="<?php echo esc_attr($task->id);?>" data-can-edit="<?php echo $wppm_kb_can_edit ? '1' : '0'; ?>" data-can-delete="<?php echo $wppm_kb_can_delete ? '1' : '0'; ?>" onclick="wppm_kb_toggle_card_menu(event,this);"><span class="dashicons dashicons-ellipsis"></span></button>
													<?php } ?>
												</div>
											</div>
											<div class="wppm_task_name_grid_view wppm-kb-card-title"><?php echo esc_html($task->task_name);?></div>
											<?php if($wppm_kb_proj_name !== ''){
												$wppm_kb_avatar_key = abs(crc32($wppm_kb_proj_name.absint($task->project))) % count($wppm_kb_avatar_palette);
												list($wppm_kb_avatar_bg,$wppm_kb_avatar_fg) = explode('|',$wppm_kb_avatar_palette[$wppm_kb_avatar_key]);
												$wppm_kb_avatar_letter = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr(trim($wppm_kb_proj_name),0,1)) : strtoupper(substr(trim($wppm_kb_proj_name),0,1));
												?>
												<div class="wppm_proj_name_grid_view wppm-kb-card-project" title="<?php echo esc_attr($wppm_kb_proj_name); ?>">
													<span class="wppm-kb-project-avatar" style="background-color:<?php echo esc_attr($wppm_kb_avatar_bg); ?>;color:<?php echo esc_attr($wppm_kb_avatar_fg); ?>"><?php echo esc_html($wppm_kb_avatar_letter); ?></span>
													<span class="wppm-kb-project-name"><?php echo esc_html($wppm_kb_proj_name); ?></span>
												</div>
											<?php } ?>
											<?php if((int) $total > 0){ ?>
												<div class="wppm-kb-progress<?php echo ($wppm_kb_completion >= 100) ? ' complete' : ''; ?>" title="<?php echo esc_attr($wppm_kb_completion.'%'); ?>">
													<span class="wppm-kb-progress-bar" style="width:<?php echo esc_attr($wppm_kb_completion); ?>%"></span>
												</div>
											<?php } ?>
											<div class="wppm-kb-card-footer">
												<?php if($wppm_deafault_time_duration_task==0) { ?>
													<div class="wppm_task_due_date_grid_view wppm-kb-date<?php echo $wppm_kb_overdue ? ' overdue' : ''; ?><?php echo $wppm_kb_has_end_date ? '' : ' no-date'; ?>">
													<?php
													$wppm_kb_date_label = $wppm_kb_has_end_date ? (isset($task_end_date) ? $task_end_date : '') : __('No due date','taskbuilder');
													$can_edit_kanban_date = (($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('change_task_details',$task->id));
													?>
														<span class="dashicons <?php echo $wppm_kb_overdue ? 'dashicons-clock' : 'dashicons-calendar-alt'; ?>"></span>
														<?php if($can_edit_kanban_date){ ?>
														<small class="wppm_kanban_edit_end_date" style="cursor:pointer;" title="<?php echo esc_attr__('Change end date','taskbuilder'); ?>" data-task-id="<?php echo esc_attr($task->id);?>" data-raw-end="<?php echo esc_attr($task->end_date);?>" onclick="event.stopPropagation();"><?php echo esc_html($wppm_kb_date_label); ?></small>
														<?php }else{ ?>
														<small><?php echo esc_html($wppm_kb_date_label); ?></small>
														<?php } ?>
													</div>
												<?php }elseif( $wppm_deafault_time_duration_task==1){ ?>
													<div class="wppm_task_due_date_grid_view wppm-kb-date<?php echo $wppm_kb_overdue ? ' overdue' : ''; ?>">
														<span class="dashicons dashicons-clock"></span>
														<small><?php echo (isset($wppm_task_duration))? esc_html($wppm_task_duration):"" ?></small>
													</div>
												<?php } ?>
												<div class="wppm_card_task_users wppm-kb-avatars">
													<?php
													$task_users = explode(',',$task->users);
													$i=0;
													if(!empty($project_data['users'])){
														$proj_users = explode(',',$project_data['users']);
													}
													if(!empty($task_users)){
														foreach($task_users as $user){
															if( (!empty($proj_users)) && (in_array($user,$proj_users))){
																$i++;
																if( $i <= 4 ){
																	if(!empty($user)){
																		$userdata = get_userdata( $user );
																		?>
																		<a href="#"  title="<?php echo esc_attr($userdata->display_name)?>">
																			<?php echo get_avatar($user, 25, "mysteryman");?>
																		</a>
																<?php }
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
												</div>
											</div>
										</div>
										<?php
									}
								}
							}
						}
					}
					if($task_per_status==false){
						?>
						<div class="wppm-kb-empty">
							<span class="dashicons dashicons-clipboard"></span>
							<span><?php echo esc_html__('Empty','taskbuilder'); ?></span>
						</div>
						<?php
					}
					?>
					</div>
				</div>
			<?php }
		}
		?>
		<input type="hidden" action="wppm_drag_and_drop_card">
		<input type="hidden" name="wppm_drag_and_drop_card_ajax_nonce" id="wppm_drag_and_drop_card_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_drag_and_drop_card' ) ); ?>">
		<input type="hidden" name="wppm_kanban_end_date_ajax_nonce" id="wppm_kanban_end_date_ajax_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wppm_set_change_task_end_date' ) ); ?>">
	</div>
	<?php
	$wppm_kb_pages_window = array();
	if($total_pages > 0){
		for($p=1; $p <= $total_pages; $p++){
			if($p == 1 || $p == $total_pages || ($p >= $current_page - 2 && $p <= $current_page + 2)){
				$wppm_kb_pages_window[] = $p;
			} elseif(empty($wppm_kb_pages_window) || end($wppm_kb_pages_window) !== '...'){
				$wppm_kb_pages_window[] = '...';
			}
		}
	}
	?>
	<div class="wppm_task_pagination_container wppm-kb-pagination-bar">
		<div class="wppm-kb-pagination-summary">
			<?php echo esc_html__('Showing','taskbuilder'); ?>&nbsp;<strong><?php echo esc_html($total_tasks); ?></strong>&nbsp;<?php echo esc_html__('of','taskbuilder') ?>&nbsp;<strong><?php echo esc_html($totalrows_tasks) ?></strong>&nbsp;<?php echo esc_html__('Tasks','taskbuilder')?>
		</div>
		<div class="wppm_task_pagination" style="<?php echo (esc_attr($total_pages)==0)? "display:none;":"display:flex;"?>">
			<span <?php echo esc_attr($prev_class) ?>
			style="<?php echo (isset($prev_class) && esc_attr($prev_class) == 'disabled') ? 'display:none;':'display:inline-flex;'?>">
			<a class="wppm_pagination_prev wppm-kb-page-arrow" title="<?php echo esc_attr__('PREV','taskbuilder'); ?>" onclick="return wppm_load_prev_task_page_card_view(<?php echo esc_attr($prev_page_no) ?>,<?php echo esc_attr($page_no)?>);"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
			</span>
			<span class="wppm-kb-page-numbers">
				<?php foreach($wppm_kb_pages_window as $wppm_kb_page_item){
					if($wppm_kb_page_item === '...'){ ?>
						<span class="wppm-kb-page-ellipsis">&hellip;</span>
					<?php } else { ?>
						<?php /* page_no -1 makes wppm_load_next_task_page_card_view() always load the requested page. */ ?>
						<a class="wppm-kb-page-number<?php echo ($wppm_kb_page_item == $current_page) ? ' active' : ''; ?>" onclick="return wppm_load_next_task_page_card_view(<?php echo esc_attr($wppm_kb_page_item-1) ?>,-1);"><?php echo esc_html($wppm_kb_page_item); ?></a>
					<?php }
				} ?>
			</span>
			<span <?php echo esc_attr($next_class) ?>
			style="<?php echo (isset($next_class) && esc_attr($next_class) == 'disabled')?'display:none;':'display:inline-flex;'?>">
			<a class="wppm_pagination_next wppm-kb-page-arrow" title="<?php echo esc_attr__('NEXT','taskbuilder'); ?>" onclick="return wppm_load_next_task_page_card_view(<?php echo esc_attr($next_page_no) ?>,<?php echo esc_attr($page_no) ?>);"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
			</span>
		</div>
	</div>
	</div>
</form>
<style>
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
	#wppm_view_project_task .wppm-add-new-btn:hover, .wppm-kb-shell .wppm-add-new-btn.primary:hover{
		background-color: <?php echo esc_attr($appearance_settings['menu-button-hover-color'])?>!important;
	}
	.wppm-kb-shell #wppm_add_new_task_btn_kb:hover{
		background-color: <?php echo esc_attr($wppm_kb_add_hover)?>!important;
	}
</style><?php
if (!isset($advanced_filter) || !is_array($advanced_filter)) {
    $advanced_filter = [];
}?>
<script type="text/javascript">
	// Column "+": open the normal Add Task form with that column's status preselected.
	// wppm_add_new_task() is left as is (admin + frontend versions differ); the status rides along
	// on its request through a one-shot prefilter and is posted back by the form as wppm_task_status.
	function wppm_kb_add_task_in_status(status_id, project_id){
		window.wppm_new_task_status = parseInt(status_id, 10) || 0;
		wppm_add_new_task('', project_id);
		window.wppm_new_task_status = 0;
	}
	if (!window.wppm_kb_status_prefilter) {
		window.wppm_kb_status_prefilter = true;
		jQuery.ajaxPrefilter(function(options){
			var st = window.wppm_new_task_status;
			if (!st) { return; }
			if (typeof FormData !== 'undefined' && options.data instanceof FormData) {
				if (options.data.get('action') !== 'wppm_add_new_task') { return; }
				options.data.append('wppm_task_status', st);
			} else if (typeof options.data === 'string') {
				if (new URLSearchParams(options.data).get('action') !== 'wppm_add_new_task') { return; }
				options.data += '&wppm_task_status=' + encodeURIComponent(st);
			} else {
				return;
			}
			window.wppm_new_task_status = 0;
		});
	}
	var link = true;
	window.filters = {
    created_by: [],
    assigned: [],
    priority: [],
    start_date: "",
    end_date: "",
    id: null
};

<?php if (isset($id) && !empty($id)) { ?>
window.filters.id = <?php echo esc_attr($id); ?>;
<?php } ?>

var filters = window.filters;
var wppm_task_filter = <?php echo wp_json_encode($filter_by); ?>;
	jQuery( document ).ready( function( jQuery ) {
		dragula([
			<?php foreach($task_status as $status) { ?>
				document.getElementById("wppm_card_body_container_<?php echo esc_attr($status->id) ?>"),
			<?php } ?>
		], {
			removeOnSpill: false,
			// Only real task cards move — not the "Empty" placeholder — and never when the
			// press starts on the card's "⋯" button or its inline end-date editor.
			moves: function (el, source, handle) {
				if (!el.classList || !el.classList.contains('wppm_card_body')) {
					return false;
				}
				return !jQuery(handle).closest('.wppm-kb-card-menu, .wppm_kanban_edit_end_date').length;
			}
		})
		.on('drag', function () {
			wppm_kb_close_card_menu();
		})
		.on('drop', function (el,target,source) {
			wppm_drag_drop_card(el,target,source);
		});
		// A fresh board: any Edit/Delete started on the previous render was cancelled.
		window.wppm_kb_return = null;
		jQuery('.wppm_kanban_edit_end_date').each(function(){
			var $el = jQuery(this);
			var taskId = $el.data('task-id');
			$el.flatpickr({
				enableTime: true,
				dateFormat: "Y-m-d H:i",
				defaultDate: $el.data('raw-end') || null,
				onChange: function(selectedDates, dateStr, instance) {
					var data = {
						action: 'wppm_set_change_task_end_date',
						task_id: taskId,
						date: dateStr,
						_ajax_nonce: jQuery('#wppm_kanban_end_date_ajax_nonce').val()
					};
					jQuery.post(wppm_admin.ajax_url, data, function(response) {
						instance.close();
						wppm_display_grid_view('<?php echo esc_js($page) ?>','<?php echo esc_js($id) ?>');
					});
				}
			});
		});
		var isKanban = <?php echo (isset($id) && !empty($id)) ? 'true' : 'false'; ?>;
		var filterId = isKanban
			? <?php echo isset($id) ? esc_attr($id) : '0'; ?>
			: 0;
		var filterView = isKanban ? 'kanban' : 'grid';


    // NOW use isKanban/filterId/filterView
		 // SET VALUES AFTER INIT
        let createdBy = <?php echo wp_json_encode(array_map('strval', $filter_values['created_by'] ?? [])); ?>;

        let assigned = <?php echo wp_json_encode(array_map('strval', $filter_values['assigned'] ?? [])); ?>;

        let priority = <?php echo wp_json_encode(array_map('strval', $filter_values['priority'] ?? [])); ?>;

		let startDate = <?php echo wp_json_encode($filter_values['start_date'] ?? ''); ?>;
		let endDate = <?php echo wp_json_encode($filter_values['end_date'] ?? ''); ?>;

		filters.created_by = createdBy;
		filters.assigned   = assigned;
		filters.priority   = priority;
		filters.start_date = startDate;
		filters.end_date   = endDate;

		if (isKanban) {
			filters.id = filterId;
		} else {
			filters.id = null;
		}
        jQuery('#tb-created-by').val(createdBy).trigger('change');
		jQuery('#tb-assigned').val(assigned).trigger('change');
		jQuery('#tb-priority').val(priority).trigger('change');

		jQuery('#tb-start-date').val(startDate);
		jQuery('#tb-end-date').val(endDate);

		setTimeout(function() {
			renderActiveFilters(filters);
		}, 300);   	
		jQuery(document)
		.off("click", "#tb-apply-filter")
		.on("click", "#tb-apply-filter", function (e) {
			e.preventDefault();
			filters.created_by = jQuery("#tb-created-by").val() || [];
			filters.assigned   = jQuery("#tb-assigned").val() || [];
			filters.priority   = jQuery("#tb-priority").val() || [];
			filters.start_date = jQuery("#tb-start-date").val() || "";
			filters.end_date   = jQuery("#tb-end-date").val() || "";
			<?php if (isset($id) && !empty($id)) { ?>
				filters.id = <?php echo esc_attr($id); ?>;
				renderActiveFilters(filters);
				setKanbanFilterCookie(filters);
				triggerFilter(
					1,
					filters,
					'kanban',
					<?php echo esc_attr($id); ?>
				);
			<?php } else { ?>
				filters.id = null;
				renderActiveFilters(filters);
				setFilterCookie(filters);
				triggerFilter(
					1,
					filters,
					'grid',
					0
				);
			<?php } ?>
		});
		jQuery(document).on("click", ".tb-remove", function () {
			let key = jQuery(this).attr("data-key");
			let value = jQuery(this).attr("data-value");
			// DATE REMOVE
			if (key === "date") {
				filters.start_date = "";
				filters.end_date = "";
				jQuery("#tb-start-date").val("").trigger("change");
				jQuery("#tb-end-date").val("").trigger("change");
				jQuery(this).closest(".tb-chip").remove();
				syncUIWithFilters(filters);
				renderActiveFilters(filters);
				<?php if (isset($id) && !empty($id)) { ?>
					filters.id = <?php echo esc_attr($id); ?>;
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);
					setKanbanFilterCookie(filters);
					triggerFilter(
						1,
						filters,
						'kanban',
						<?php echo esc_attr($id); ?>
					);
				<?php } else { ?>
					filters.id = null;
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);
					setFilterCookie(filters);
					triggerFilter(
						1,
						filters,
						'grid',
						0
					);
				<?php } ?>
				return;
			}
			// REMOVE CREATED BY / ASSIGNED / PRIORITY
			else {
				filters[key] = (filters[key] || [])
					.map(String)
					.filter(v => v !== String(value));
				jQuery(`#tb-${key}`)
					.val(filters[key])
					.trigger("change");
				// Remove chip
				jQuery(this).closest(".tb-chip").remove();
				// Sync UI
				syncUIWithFilters(filters);
				// Render active filters
				renderActiveFilters(filters);
				<?php if (isset($id) && !empty($id)) { ?>
					filters.id = <?php echo esc_attr($id); ?>;
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);
					setKanbanFilterCookie(filters);
					triggerFilter(
						1,
						filters,
						'kanban',
						<?php echo esc_attr($id); ?>
					);
				<?php } else { ?>
					filters.id = null;	
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);
					setFilterCookie(filters);
					triggerFilter(
						1,
						filters,
						'grid',
						0
					);
				<?php } ?>
			}
		});
		jQuery(document)
			.off("click", "#tb-reset-filter")
			.on("click", "#tb-reset-filter", function () {
				window.filters = {
					created_by: [],
					assigned: [],
					priority: [],
					start_date: "",
					end_date: "",
					id: isKanban ? filterId : null
				};
				filters = window.filters;
				syncUIWithFilters(filters);
				jQuery("#tb-active-filters").html("");
				if (isKanban) {
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);	
					setKanbanFilterCookie(filters);
				} else {
					syncUIWithFilters(filters);
				    renderActiveFilters(filters);	
					setFilterCookie(filters);
				}
				triggerFilter(
					1,
					filters,
					filterView,
					filterId
				);
				jQuery("#tb-advanced-panel").removeClass("tb-open");
				jQuery("#tb-backdrop").removeClass("active");
			});
		jQuery("input[name='wppm_view_task_search_filter']").keypress(function(e) {
			//Enter key
			if (e.which == 13) {
				e.preventDefault();
				wppm_display_grid_view('<?php echo esc_js($page) ?>','<?php echo esc_js($id) ?>');
			}
		});
  	}) 
	function wppm_show_dropdown_menu(task_id){
		jQuery("#wppm_task_action_"+task_id).gpopover({width: 50});
	}

	/**
	 * Card "⋯" menu (Edit / Delete). One shared menu appended to <body>, so it is never
	 * clipped by the scrolling column and survives board re-renders.
	 */
	function wppm_kb_card_menu_el(){
		var menu = document.getElementById('wppm_kb_card_menu');
		if (menu) {
			return menu;
		}
		menu = document.createElement('div');
		menu.id = 'wppm_kb_card_menu';
		menu.className = 'wppm-kb-menu';
		menu.setAttribute('role', 'menu');
		menu.hidden = true;
		menu.innerHTML =
			'<button type="button" role="menuitem" class="wppm-kb-menu-item" data-action="edit"><span class="dashicons dashicons-edit"></span><span><?php echo esc_js(__('Edit','taskbuilder')); ?></span></button>' +
			'<button type="button" role="menuitem" class="wppm-kb-menu-item danger" data-action="delete"><span class="dashicons dashicons-trash"></span><span><?php echo esc_js(__('Delete','taskbuilder')); ?></span></button>';
		menu.addEventListener('click', function (e) {
			var item = e.target.closest('.wppm-kb-menu-item');
			e.stopPropagation();
			if (!item) {
				return;
			}
			wppm_kb_card_menu_action(item.getAttribute('data-action'), menu.getAttribute('data-task-id'), menu.getAttribute('data-project-id'), menu.getAttribute('data-page'));
		});
		menu.addEventListener('keydown', function (e) {
			var items = Array.prototype.slice.call(menu.querySelectorAll('.wppm-kb-menu-item:not([hidden])'));
			var idx = items.indexOf(document.activeElement);
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				var next = e.key === 'ArrowDown' ? idx + 1 : idx - 1;
				items[(next + items.length) % items.length].focus();
			} else if (e.key === 'Escape' || e.key === 'Tab') {
				wppm_kb_close_card_menu(e.key === 'Escape');
			}
		});
		document.body.appendChild(menu);
		// Close on outside click, Escape, resize, or when anything scrolls (board, column, page).
		document.addEventListener('click', function () { wppm_kb_close_card_menu(); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { wppm_kb_close_card_menu(true); } });
		window.addEventListener('resize', function () { wppm_kb_close_card_menu(); });
		document.addEventListener('scroll', function (e) { if (!menu.contains(e.target)) { wppm_kb_close_card_menu(); } }, true);
		return menu;
	}

	function wppm_kb_toggle_card_menu(e, btn){
		// Don't let the click reach the card (which opens the task) or the outside-click closer.
		e.preventDefault();
		e.stopPropagation();
		var menu = wppm_kb_card_menu_el();
		var taskId = btn.getAttribute('data-task-id');
		if (!menu.hidden && menu.getAttribute('data-task-id') === taskId) {
			wppm_kb_close_card_menu();
			return;
		}
		wppm_kb_close_card_menu();
		menu.setAttribute('data-task-id', taskId);
		menu.setAttribute('data-project-id', '<?php echo esc_js((int) $id); ?>');
		menu.setAttribute('data-page', '<?php echo esc_js($page); ?>');
		menu.querySelector('[data-action="edit"]').hidden = btn.getAttribute('data-can-edit') !== '1';
		menu.querySelector('[data-action="delete"]').hidden = btn.getAttribute('data-can-delete') !== '1';
		menu.hidden = false;
		var rect = btn.getBoundingClientRect();
		var left = rect.right + window.pageXOffset - menu.offsetWidth;
		var top = rect.bottom + window.pageYOffset + 6;
		// Flip above the button if it would run off the bottom of the viewport.
		if (rect.bottom + 6 + menu.offsetHeight > window.innerHeight) {
			top = rect.top + window.pageYOffset - 6 - menu.offsetHeight;
		}
		menu.style.left = Math.max(8 + window.pageXOffset, left) + 'px';
		menu.style.top = top + 'px';
		menu._wppmTrigger = btn;
		btn.setAttribute('aria-expanded', 'true');
		btn.classList.add('is-open');
		var first = menu.querySelector('.wppm-kb-menu-item:not([hidden])');
		if (first && e.detail === 0) {
			// Opened from the keyboard: move focus into the menu.
			first.focus();
		}
	}

	function wppm_kb_close_card_menu(returnFocus){
		var menu = document.getElementById('wppm_kb_card_menu');
		if (!menu || menu.hidden) {
			return;
		}
		menu.hidden = true;
		var trigger = menu._wppmTrigger;
		menu._wppmTrigger = null;
		if (trigger) {
			trigger.setAttribute('aria-expanded', 'false');
			trigger.classList.remove('is-open');
			if (returnFocus && document.body.contains(trigger)) {
				trigger.focus();
			}
		}
	}

	function wppm_kb_card_menu_action(action, taskId, projectId, page){
		wppm_kb_close_card_menu();
		// After the modal is saved, reload this board instead of opening the task / task list.
		window.wppm_kb_return = {
			task_id: taskId,
			reload: function () { wppm_display_grid_view(page, projectId); }
		};
		// proj_id 0 = use the task popup, which both the Tasks page and project kanban provide.
		if (action === 'edit') {
			wppm_edit_task_details(taskId, 0, projectId);
		} else if (action === 'delete') {
			wppm_get_delete_task(taskId, 0, projectId);
		}
	}

	function wppm_drag_drop_card(el,target,source){
		var data = {
			action: 'wppm_drag_and_drop_card',
			el:el.id,
			target: target.id,
			source:source.id,
			_ajax_nonce:jQuery("#wppm_drag_and_drop_card_ajax_nonce").val()
		};
		jQuery.post(wppm_admin.ajax_url, data)
			.always(function(response, textStatus, xhr) {
				// The board reloads either way; when the move was refused, say why instead of the card silently jumping back.
				wppm_kanban_drop_notice(response, xhr);
				wppm_display_grid_view('<?php echo esc_js($page) ?>','<?php echo esc_js($id) ?>');
			});
	}
	function wppm_tl_reset_grid_view_filter(page,id){
		var url = new URL(window.location.href);
		if (url.searchParams.has('wppm_task_filter')) {
			url.searchParams.delete('wppm_task_filter');
			window.location.href = url.toString();
			return false;
		}
		jQuery('#wppm_task_container').html(wppm_admin.loading_html); 
		var data = {
			action: 'wppm_view_project_tasks',
			wppm_task_filter:'all',
			task_search:"",
			sort_by:"task_name",
			order:"ASC",
			wppm_proj_filter:"0",
			page:page,
			id:id
		};
		jQuery.post(wppm_admin.ajax_url, data, function(response) {
			jQuery('#wppm_task_container').html(response); 
		});
		// ✅ close popup
		jQuery("#tb-advanced-panel").removeClass("tb-open");
		jQuery("#tb-backdrop").removeClass("active");

		// ✅ clear inputs
		jQuery('#tb-advanced-panel input').val('');
		jQuery('#tb-advanced-panel select').val([]);

		// ✅ clear chips
		jQuery("#tb-active-filters").html('');
		if(id!=0){
			resetFilters('kanban');
		}else{
			resetFilters('grid');
		}
	}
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
	jQuery('#tb-created-by').val(<?php echo wp_json_encode($filter_values['created_by'] ?? []); ?>).trigger('change');  
	jQuery('#tb-assigned').select2({ dropdownAutoWidth: true, width: '100%' });
	jQuery('#tb-assigned').val(<?php echo wp_json_encode($filter_values['assigned'] ?? []); ?>).trigger('change');
	jQuery('#tb-priority').select2({dropdownAutoWidth: true, width: '100%'});
	jQuery('#tb-priority').val(<?php echo wp_json_encode($filter_values['priority'] ?? []); ?>).trigger('change');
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