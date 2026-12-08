<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
$status = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_project_statuses" );
$categories = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wppm_project_categories" );
$wppm_pl_status_map = array();
if(!empty($status)){
  foreach($status as $wppm_pl_status_row){
    $wppm_pl_status_map[(int)$wppm_pl_status_row->id] = $wppm_pl_status_row;
  }
}
$wppm_pl_category_map = array();
if(!empty($categories)){
  foreach($categories as $wppm_pl_category_row){
    $wppm_pl_category_map[(int)$wppm_pl_category_row->id] = $wppm_pl_category_row->name;
  }
}
// Only ID + display_name are used (Created By filter); skips building a full
// WP_User object and loading user meta for every account on large sites.
$pb_users = get_users(array(
    'orderby' => 'display_name',
    'order'   => 'ASC',
    'fields'  => array( 'ID', 'display_name' ),
));
$assigned_project_users = $wpdb->get_col( "SELECT DISTINCT users FROM {$wpdb->prefix}wppm_project WHERE users != ''" );
$all_assigned_proj_users = array();
foreach ( $assigned_project_users as $row ) {
    foreach ( explode( ',', $row ) as $uid ) {
        $uid = trim( $uid );
        if ( $uid !== '' ) {
            $all_assigned_proj_users[] = $uid;
        }
    }
}
$all_assigned_proj_users = array_unique( $all_assigned_proj_users );
$appearance_settings = wp_parse_args(
    get_option( "wppm-ap-project-list", array() ),
    array(
        'list-header-button-background-color' => '#0052CC',
        'list-header-button-hover-color'      => '#0065ff',
        'list-header-button-text-color'       => '#fff',
    )
);
// Default header colors -> modern light header; customized colors are kept.
$wppm_modern_thead = $wppmfunction->wppm_apply_modern_list_header( $appearance_settings, 'wppm-ap-project-list' );
// Default zebra stripes -> plain white rows with a soft hover; saved colors are kept.
$wppm_modern_rows = $wppmfunction->wppm_apply_modern_list_rows( $appearance_settings, 'wppm-ap-project-list' );
$wppm_date_setting = get_option('wppm_date_setting');
$wppm_deafault_time_duration_project = get_option('wppm_display_time_duration_project');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
$allowed_per_page = array(10,20,50,100);
$per_page = isset($_POST['per_page']) ? intval(sanitize_text_field($_POST['per_page'])) : 20;
$wppm_can_create_project = ($current_user->has_cap('manage_options')) || $wppm_current_user_capability == 'wppm_manager'|| $wppm_current_user_capability == 'wppm_admin';
$wppm_can_create_project = apply_filters( 'wppm_can_create_project', $wppm_can_create_project, $current_user->ID );
$proj_per_page = 20;
$page_no = (isset($_POST['page_no'])) ? intval(sanitize_text_field($_POST['page_no'])): '0';
$page = isset($_POST['page']) ? sanitize_text_field(wp_unslash($_POST['page'])):"";
$search_tag = isset($_POST['project_search']) ? sanitize_text_field($_POST['project_search']) : '';
$order = isset($_POST['order']) ? sanitize_text_field($_POST['order']) :"ASC";
$sort_by = isset($_POST['sort_by']) ? sanitize_text_field($_POST['sort_by']):"project_name";
$filter_by = isset($_POST['wppm_project_filter']) ? sanitize_text_field($_POST['wppm_project_filter']) : "all";
$is_archieved = !empty($_POST['is_archieved']) ? 1 : 0;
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
$current_date = wp_date('Y-m-d');
$wppm_pl_filter = "1=1";
$wppm_hide_completed_status_proj = get_option('wppm_hide_completed_status_proj');
$cu_id = esc_sql($current_user->ID);
$wppm_hide_proj_statuses_from_frontend = get_option('wppm_hide_proj_statuses_from_frontend');
if(!empty($wppm_hide_proj_statuses_from_frontend)){
  $wppm_hide_proj_statuses_from_frontend = explode(",",$wppm_hide_proj_statuses_from_frontend);
} else {
  $wppm_hide_proj_statuses_from_frontend = '';
}
$is_admin = ( $wppm_current_user_capability === 'wppm_admin' || current_user_can('manage_options') ) ? 1 : 0;
$filters = array(
  'sort_by' => $sort_by,
  'order' => $order,
  'search' => $search_tag,
  'filter'=>$filter_by,
  'per_page'=>$per_page
);
$pl_filters = isset( $_COOKIE['wppm_proj_filters'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['wppm_proj_filters'] ) ) : $filters;
if(!is_array($pl_filters)){
  $pl_filters  = json_decode($pl_filters);
  $pl_filters_arr = (array) $pl_filters;
} else{
  $pl_filters_arr = $filters;
}
$search_tag = isset($_POST['project_search']) ? sanitize_text_field($_POST['project_search']) : $pl_filters_arr['search'];
$order = isset($_POST['order']) ? sanitize_text_field($_POST['order']) :$pl_filters_arr['order'];
$sort_by = isset($_POST['sort_by']) ? sanitize_text_field($_POST['sort_by']):$pl_filters_arr['sort_by'];
$filter_by = isset($_POST['wppm_project_filter']) ? sanitize_text_field($_POST['wppm_project_filter']) : $pl_filters_arr['filter'];
$per_page = isset($_POST['per_page']) ? intval(sanitize_text_field($_POST['per_page'])) : (isset($pl_filters_arr['per_page']) ? intval($pl_filters_arr['per_page']) : 20);
if(!in_array($per_page, $allowed_per_page, true)){
  $per_page = 20;
}
$proj_per_page = $per_page;
if($sort_by == ""){
  $sort_by = 'project_name';
}
$filters = array(
  'sort_by' => $sort_by,
  'order' => $order,
  'search'=>$search_tag,
  'filter'=>$filter_by,
  'per_page'=>$per_page
);
setcookie('wppm_proj_filters',wp_json_encode( $filters ),time() + 3600);

$stat_current_date = wp_date('Y-m-d');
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

$allowed_sort_by = [
    'project_name' => 'project_name',
    'status'       => 'proj_statuses.name',
    'category'     => 'proj_categories.name',
    'start_date'   => 'start_date',
    'end_date'     => 'end_date',
    'TIMESTAMPDIFF(SECOND, start_date, end_date)'=> 'TIMESTAMPDIFF(SECOND, start_date, end_date)'
];
// Resolve sort_by safely
$sort_key = isset($pl_filters_arr['sort_by'])
    ? sanitize_text_field($pl_filters_arr['sort_by'])
    : 'project_name';

$sort_by = $allowed_sort_by[$sort_key] ?? 'project_name';
$order = ( isset($pl_filters_arr['order']) && strtoupper($pl_filters_arr['order']) === 'ASC' )
    ? 'ASC'
    : 'DESC';
if($filter_by=='all'){
  if($wppm_hide_completed_status_proj == 0){
     $wppm_pl_filter = "status!='4'";
  }
}
if($filter_by=='4'){
  $wppm_pl_filter = "status='4'";
}elseif($filter_by=='overdue'){
  $wppm_pl_filter = "status!='4' AND (CAST(end_date AS DATE)) < '$current_date' AND end_date NOT IN ('0000-00-00','0000-00-00 00:00:00')";
}elseif($filter_by == 'unassigned'){
  $wppm_pl_filter = "users=''";
}elseif($filter_by == '1'){
	$wppm_pl_filter = "status='1'";
}elseif($filter_by == '2'){
	$wppm_pl_filter = "status='2'";
}elseif($filter_by == '3'){
	$wppm_pl_filter = "status='3'";
}elseif($filter_by == 'mine'){
	$wppm_pl_filter = "(FIND_IN_SET('$current_user->ID',users)>0)";
}elseif($filter_by == 'active'){
  $wppm_pl_filter = " (FIND_IN_SET('$current_user->ID', users) OR created_by = '$current_user->ID' OR $is_admin = 1 )
              AND status != 4 AND Project.is_archived = 0"; // archived projects are never "active"
}

if(!empty($wppm_hide_proj_statuses_from_frontend) && is_array($wppm_hide_proj_statuses_from_frontend) && ((isset($_POST['is_frontend'])) && (sanitize_text_field($_POST['is_frontend'])==1))){
  foreach($wppm_hide_proj_statuses_from_frontend as $status){
    $wppm_pl_filter .= " AND status != '$status'";
  }
}
// "Hide completed projects" (Settings > General) applies to every filter that does not ask for a
// status on purpose (Completed, a single status), not only to "All" - so Mine and Unassigned
// stop listing completed projects too.
if( $wppm_hide_completed_status_proj == 0 && !in_array( (string) $filter_by, array('all','1','2','3','4'), true ) ){
  $wppm_pl_filter .= " AND status!='4'";
}
$advanced_conditions = array();
if ( ! empty( $advanced_filter['created_by'] ) ) {
  $created_by_ids = array_map( 'intval', (array) $advanced_filter['created_by'] );
  $advanced_conditions[] = "created_by IN (" . implode( ',', $created_by_ids ) . ")";
}
if ( ! empty( $advanced_filter['assigned'] ) ) {
  $assigned_ids = array_map( 'intval', (array) $advanced_filter['assigned'] );
  $assigned_sql = array();
  foreach ( $assigned_ids as $id ) {
    $assigned_sql[] = "FIND_IN_SET('$id', users)";
  }
  $advanced_conditions[] = "(" . implode( ' OR ', $assigned_sql ) . ")";
}
if ( ! empty( $advanced_filter['category'] ) ) {
  $category_ids = array_map( 'intval', (array) $advanced_filter['category'] );
  $advanced_conditions[] = "cat_id IN (" . implode( ',', $category_ids ) . ")";
}
if ( ! empty( $advanced_filter['start_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $advanced_filter['start_date'] ) ) {
  $advanced_conditions[] = $wpdb->prepare( "(CAST(start_date AS DATE)) >= %s", $advanced_filter['start_date'] );
}
if ( ! empty( $advanced_filter['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $advanced_filter['end_date'] ) ) {
  $advanced_conditions[] = $wpdb->prepare( "(CAST(end_date AS DATE)) <= %s", $advanced_filter['end_date'] );
}
if ( ! empty( $advanced_conditions ) ) {
  $wppm_pl_filter .= " AND " . implode( " AND ", $advanced_conditions );
}
$wppm_project_time = get_option('wppm_project_time');
$wppm_default_project_date = get_option('wppm_default_project_date');
$sort_by = apply_filters('wppm_project_list_sort_by_query',$sort_by);
$order = apply_filters('wppm_project_list_order_query',$order);
$search_tag_text = '%'.$wpdb->esc_like($search_tag).'%';
if (!empty($search_tag)) {
    $search_tag_text = '%' . $wpdb->esc_like($search_tag) . '%';
    // Search by ID too: "12" or "#12" also matches the project with that ID.
    $wppm_search_id_sql = preg_match( '/^#?\s*(\d+)$/', trim( (string) $search_tag ), $wppm_search_id_m ) ? $wpdb->prepare( 'Project.id = %d OR ', $wppm_search_id_m[1] ) : '';
    $query = "SELECT Project.*
        FROM {$wpdb->prefix}wppm_project AS Project 
        LEFT JOIN {$wpdb->prefix}wppm_project_statuses proj_statuses ON Project.status = proj_statuses.id
        LEFT JOIN {$wpdb->prefix}wppm_project_categories proj_categories ON Project.cat_id = proj_categories.id
        LEFT JOIN {$wpdb->base_prefix}users user ON FIND_IN_SET(user.ID, Project.users) > 0
        LEFT JOIN {$wpdb->prefix}wppm_project_meta proj_meta ON Project.id = proj_meta.project_id";
    // SAFE search condition
    $search_sql = $wpdb->prepare(
        "({$wppm_search_id_sql}Project.project_name LIKE %s
        OR proj_statuses.name LIKE %s 
        OR proj_categories.name LIKE %s 
        OR user.display_name LIKE %s)",
        $search_tag_text,
        $search_tag_text,
        $search_tag_text,
        $search_tag_text
    );
    if ($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin') {
        // ✅ Admin (safe)
        $where = " WHERE $wppm_pl_filter AND $search_sql";
    } else {
        // ✅ Non-admin (safe)
        $where = $wpdb->prepare(
            " WHERE $wppm_pl_filter
              AND $search_sql
              AND (
                  FIND_IN_SET(%d, Project.users) > 0
                  OR (
                      proj_meta.meta_key = 'public_project'
                      AND proj_meta.meta_value = 1
                  )
                  OR Project.created_by = %d
              )",
            $current_user->ID,
            $cu_id
        );
    }
} else {
    if ($sort_by == 'project_name' || $sort_by == 'start_date' || $sort_by == 'end_date') {
        $query = "SELECT Project.*
            FROM {$wpdb->prefix}wppm_project AS Project
            LEFT JOIN {$wpdb->prefix}wppm_project_meta proj_meta ON Project.id = proj_meta.project_id";
    } else {
        $query = "SELECT Project.*
            FROM {$wpdb->prefix}wppm_project AS Project
            LEFT JOIN {$wpdb->prefix}wppm_project_statuses proj_statuses ON Project.status = proj_statuses.id
            LEFT JOIN {$wpdb->prefix}wppm_project_categories proj_categories ON Project.cat_id = proj_categories.id
            LEFT JOIN {$wpdb->prefix}wppm_project_meta proj_meta ON Project.id = proj_meta.project_id";
    }
    if ($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin') {
        $where = " WHERE $wppm_pl_filter";
    } else {
        $where = $wpdb->prepare(
            " WHERE $wppm_pl_filter
              AND (
                  FIND_IN_SET(%d, Project.users) > 0
                  OR (
                      proj_meta.meta_key = 'public_project'
                      AND proj_meta.meta_value = 1
                  )
                  OR Project.created_by = %d
              )",
            $current_user->ID,
            $cu_id
        );
    }
}
$archived_where = '';
if ( isset( $is_archieved ) && $is_archieved === 1 ) {
    $archived_where = ' AND Project.is_archived = 1';
} else {
    $archived_where = ' AND Project.is_archived = 0';
}
$where .= $archived_where;
$no_of_rows = ( "SELECT count(*) FROM ($query");
$no_of_rows = apply_filters('wppm_project_list_no_of_rows',$no_of_rows,$wppm_pl_filter,$search_tag);
$where = apply_filters('wppm_project_list_query_where',$where, $wppm_pl_filter,$search_tag);
$query .= $where." Group by Project.id ORDER BY $sort_by $order";
$no_of_rows .= $where." Group by Project.id) AS Project";
$totalrows = $wpdb->get_var( $no_of_rows );
$query = apply_filters('wppm_project_list_query',$query);
$limit_start=$page_no*$proj_per_page;
$limit="\n LIMIT ".$limit_start.",".$proj_per_page." ";
$query = $query.$limit;
$wppm_fillter = $wpdb->get_results($query);
// Batch task counts for every project on this page in a single query instead
// of one query per row (major N+1 source on large lists).
$wppm_pl_task_counts = array();
if(!empty($wppm_fillter)){
  $wppm_pl_ids = array_filter(array_map(function($wppm_pl_row){ return absint($wppm_pl_row->id); }, $wppm_fillter));
  if(!empty($wppm_pl_ids)){
    $wppm_pl_ids_in = implode(',', $wppm_pl_ids);
    if($current_user->has_cap('manage_options') || $wppm_current_user_capability == 'wppm_admin'){
      $wppm_pl_tc_rows = $wpdb->get_results("SELECT project, COUNT(*) AS cnt FROM {$wpdb->prefix}wppm_task WHERE project IN ($wppm_pl_ids_in) GROUP BY project");
    } else {
      $wppm_pl_tc_query = "SELECT Task.project, COUNT(*) AS cnt FROM
          ( SELECT Task.*
          FROM {$wpdb->prefix}wppm_task AS Task
          Left join {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
          Left join {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
          Left join {$wpdb->prefix}wppm_project_meta proj_meta ON proj.id = proj_meta.project_id
          where Task.project IN ($wppm_pl_ids_in) AND ((FIND_IN_SET('$cu_id',Task.users)>0) OR (Task.created_by= '$cu_id') OR (proj_users.user_id = '$cu_id' AND proj_users.role_id = 1 ) OR (proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR ( Task.project = proj.id AND proj.created_by='$cu_id')) Group by Task.id ) AS Task
          GROUP BY Task.project";
      $wppm_pl_tc_rows = $wpdb->get_results($wppm_pl_tc_query);
    }
    if(!empty($wppm_pl_tc_rows)){
      foreach($wppm_pl_tc_rows as $wppm_pl_tc_row){
        $wppm_pl_task_counts[(int)$wppm_pl_tc_row->project] = (int)$wppm_pl_tc_row->cnt;
      }
    }
  }
}
// Load every user this page renders (co-worker filter + row avatars) in one
// query instead of one get_userdata()/get_user_by() query per user.
$wppm_pl_prime_ids = $all_assigned_proj_users;
if(!empty($wppm_fillter)){
  foreach($wppm_fillter as $wppm_pl_row){
    $wppm_pl_prime_ids = array_merge($wppm_pl_prime_ids, array_slice(explode(',', (string) $wppm_pl_row->users), 0, 4));
  }
}
$wppm_pl_prime_ids = array_unique(array_filter(array_map('absint', $wppm_pl_prime_ids)));
if(!empty($wppm_pl_prime_ids)){
  cache_users($wppm_pl_prime_ids);
}
// Status names come from the statuses already loaded above.
$new_status_name = isset($wppm_pl_status_map[1]) ? $wppm_pl_status_map[1]->name : null;
$inp_status_name = isset($wppm_pl_status_map[2]) ? $wppm_pl_status_map[2]->name : null;
$hold_status_name = isset($wppm_pl_status_map[3]) ? $wppm_pl_status_map[3]->name : null;
$completed_status_name = isset($wppm_pl_status_map[4]) ? $wppm_pl_status_map[4]->name : null;
$new_style = (!empty($new_status_name))? "display:inline" :"display:none;";
$inp_status_style = (!empty($inp_status_name))? "display:inline" :"display:none;";
$hold_status_style = (!empty($hold_status_name))? "display:inline" :"display:none;";
$complete_status_style = (!empty($completed_status_name))? "display:inline" :"display:none;";
$current_view = 'list';
include WPPM_ABSPATH.'includes/admin/projects/wppm_projects_list_header.php';
?>
      <div class="table-responsive wppm-pl-table-wrap">
      <div class="table-responsive">
        <table id="wppm_project_table" class="wppm_table table<?php echo $wppm_modern_thead ? ' wppm-modern-thead' : ''; ?>">
          <tr>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>" onchange="wppm_bulk_select_change()">
              <div class="checkbox-container">
                <input id="wppm_bulk_select_option" class="wppm-bulk-selector" type="checkbox" onchange="wppm_bulk_select_change();"/>
                <label for="wppm_bulk_select_option"></label>
              </div>
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_proj_name_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Project','taskbuilder'); ?></span>
              <img width="16" height="16" onclick="wppm_sort_up_project_list('project_name','ASC')" style = "<?php echo ($sort_by == 'project_name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_name_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" onclick="wppm_sort_up_project_list('project_name','DESC')" style = "<?php echo ($sort_by == 'project_name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_name_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_project_status_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Status','taskbuilder'); ?></span>
              <img width="16" height="16" onclick="wppm_sort_up_project_list('status','ASC')" style = "<?php echo ($sort_by == 'proj_statuses.name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_status_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" onclick="wppm_sort_up_project_list('status','DESC')" style = "<?php echo ($sort_by == 'proj_statuses.name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_status_img" class="wppm_chevron_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_proj_list_users_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Users','taskbuilder'); ?></span></th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
              <span id="wppm_project_category_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Category','taskbuilder'); ?></span>
              <img width="16" height="16" onclick="wppm_sort_up_project_list('category','ASC')" style = "<?php echo ($sort_by == 'proj_categories.name' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_cat_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
              <img width="16" height="16" onclick="wppm_sort_up_project_list('category','DESC')" style = "<?php echo ($sort_by == 'proj_categories.name' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_cat_img" class="wppm_chevron_img"  src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
            </th>
            <?php if($wppm_default_project_date==1 && $wppm_deafault_time_duration_project==0){ ?>
                    <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                      <span id="wppm_project_start_date_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Start Date','taskbuilder'); ?></span>
                      <img width="16" height="16" onclick="wppm_sort_up_project_list('start_date','ASC')" style = "<?php echo ($sort_by == 'start_date' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_start_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                      <img width="16" height="16" onclick="wppm_sort_up_project_list('start_date','DESC')" style = "<?php echo ($sort_by == 'start_date' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_start_date_img" class="wppm_chevron_img"  src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                    </th>
                    <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                      <span id="wppm_project_end_date_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('End Date','taskbuilder'); ?></span>
                      <img width="16" height="16" onclick="wppm_sort_up_project_list('end_date','ASC')" style = "<?php echo ($sort_by == 'end_date' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_end_date_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                      <img width="16" height="16" onclick="wppm_sort_up_project_list('end_date','DESC')" style = "<?php echo ($sort_by == 'end_date' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_end_date_img" class="wppm_chevron_img"  src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                    </th>
            <?php }
            if( $wppm_deafault_time_duration_project==1){ ?>
                  <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>">
                    <span id="wppm_project_time_duration_th" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Duration','taskbuilder'); ?></span>
                    <img width="16" height="16" onclick="wppm_sort_up_project_list('TIMESTAMPDIFF(SECOND, start_date, end_date)','ASC')" style = "<?php echo ($sort_by == 'TIMESTAMPDIFF(SECOND, start_date, end_date)' && $order == 'DESC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_up_project_time_duration_img" src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_up_icon.svg'); ?>" alt="chevron_sort_up_icon">
                    <img width="16" height="16" onclick="wppm_sort_up_project_list('TIMESTAMPDIFF(SECOND, start_date, end_date)','DESC')" style = "<?php echo ($sort_by == 'TIMESTAMPDIFF(SECOND, start_date, end_date)' && $order == 'ASC') ? 'display:inline': 'display:none;'?>" class="wppm_chevron_img" id="wppm_chevron_sort_down_project_time_duration_img" class="wppm_chevron_img"  src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/sort_down_icon.svg'); ?>" alt="chevron_sort_down_icon">
                  </th> 
          <?php }?>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>"><span style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('No. of tasks','taskbuilder'); ?></span></th>
            <?php // Add-on columns (e.g. Group) before the actions column, so actions stay on the far right ?>
            <?php do_action('wppm_project_list_extra_column_header'); ?>
            <th class="wppm_table_header wppm-pl-actions-th" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>"><span class="dashicons dashicons-admin-generic" style="color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"></span></th>
          </tr>
          <tbody>
          <?php
          $total_projects=0;
          $users = array();
          if(!empty($wppm_fillter)){ 
            foreach( $wppm_fillter as $project ){
                $total_projects++;
                $wppm_proj_duration = $wppmfunction->wppm_get_duration($project->start_date,$project->end_date);
                $pstatus= absint($project->status);
                $status = isset($wppm_pl_status_map[$pstatus]) ? $wppm_pl_status_map[$pstatus] : null;
                $users = explode(",",$project->users);
                $pid= absint($project->id);
                $wppm_pl_avatar_palette = array('#eef2ff|#4f46e5','#fce7f3|#db2777','#dcfce7|#16a34a','#fef3c7|#d97706','#e0f2fe|#0284c7','#f3e8ff|#9333ea','#ffe4e6|#e11d48','#e2e8f0|#475569');
                $wppm_pl_avatar_key = abs(crc32($project->project_name.$pid)) % count($wppm_pl_avatar_palette);
                list($wppm_pl_avatar_bg,$wppm_pl_avatar_fg) = explode('|',$wppm_pl_avatar_palette[$wppm_pl_avatar_key]);
                $wppm_pl_avatar_letter = function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr(trim($project->project_name),0,1)) : strtoupper(substr(trim($project->project_name),0,1));
                $category = '';
                if(isset($project->cat_id)){
                  $pcat_id = absint($project->cat_id);
                  $category = isset($wppm_pl_category_map[$pcat_id]) ? $wppm_pl_category_map[$pcat_id] : '';
                }
                if(isset($project->id)){
                  $no_of_tasks = isset($wppm_pl_task_counts[$pid]) ? $wppm_pl_task_counts[$pid] : 0;
                  $no_of_tasks = apply_filters('wppm_no_of_task_proj_list_query',$no_of_tasks,$project->id);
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
                    }
                    if($project->start_date!='0000-00-00 00:00:00'){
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
                      $psDate = new DateTime($project->start_date);
                      $peDate = new DateTime($project->end_date);
                      $proj_start_date = $psDate->format('Y-m-d');
                      $proj_end_date = $peDate->format('Y-m-d');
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

                      }if($project->start_date!='0000-00-00 00:00:00'){
                         if($wppm_date_setting=='Y-m-d H:i:s'){
                          $proj_start_date = $psDate->format('Y-m-d');
                        }elseif($wppm_date_setting=='d-m-Y H:i:s'){
                          $proj_start_date = $psDate->format('d-m-Y');
                        }elseif($wppm_date_setting=='m-d-Y H:i:s'){
                          $proj_start_date = $psDate->format('m-d-Y');
                        }else{
                          $proj_start_date = $psDate->format('Y-m-d');
                        }
                      }
                    if($project->end_date!='0000-00-00 00:00:00'){
                        if($wppm_date_setting=='Y-m-d H:i:s'){
                          $proj_end_date = $peDate->format('Y-m-d');
                        }elseif($wppm_date_setting=='d-m-Y H:i:s'){
                          $proj_end_date = $peDate->format('d-m-Y');
                        }elseif($wppm_date_setting=='m-d-Y H:i:s'){
                          $proj_end_date = $peDate->format('m-d-Y');
                            }else{
                              $proj_end_date = $peDate->format('Y-m-d');
                            }
                    }
                  }
                  ?>
                  <tr onclick="if(link)wppm_open_project(<?php echo esc_attr($project->id) ?>)">
                    <td class="bulk-selector" onmouseover="link=false;" onmouseout="link=true;">
                      <div class="wppm-pl-item-selector">
                        <div class="checkbox-container">
                          <input id="wppm_bulk_select_<?php echo esc_attr($project->id) ?>" class="wppm-bulk-select" type="checkbox" onchange="wppm_bulk_item_select_change();" value="<?php echo esc_attr( $project->id ); ?>"/>
                          <label for="wppm_bulk_select_<?php echo esc_attr($project->id) ?>"></label>
                        </div>
                      </div>
                    </td>
                    <td onmouseover="link=true;">
                      <div class="wppm-pl-project-cell">
                        <span class="wppm-pl-project-avatar" style="background-color:<?php echo esc_attr($wppm_pl_avatar_bg); ?>; color:<?php echo esc_attr($wppm_pl_avatar_fg); ?>"><?php echo esc_html($wppm_pl_avatar_letter); ?></span>
                        <span class="wppm-pl-project-info">
                          <span class="wppm-pl-project-name"><?php echo esc_html($project->project_name) ?></span>
                          <span class="wppm-pl-project-id">#<?php echo esc_html($project->id) ?></span>
                        </span>
                      </div>
                    </td>
                    <td onmouseover="link=true;"><span class="wppm_td_project_status" style="background-color:<?php echo esc_attr($status->bg_color);?>; color: <?php echo esc_attr($status->color); ?>"><span class="wppm-pl-status-dot"></span><?php echo esc_html($status->name) ?></span></td>
                    <td onmouseover="link=true;">
                      <div class="wppm-pl-users">
                      <?php
                        $i=0;
                        if(!empty(array_filter($users))){
                          foreach($users as $user){ 
                            $i++;
                            if( $i <= 4 ){
                              $user_info = get_user_by('id', $user );
                              if(!empty($user_info)){
                                ?>
                                <a href="#" title="<?php echo esc_html($user_info->display_name) ?>">
                                  <?php echo get_avatar($user_info->ID, 25, "mysteryman");?>
                                </a> <?php
                              }
                            }
                          }
                        } else{
                          ?><span class="wppm-pl-dash" title="<?php esc_attr_e('No users','taskbuilder'); ?>">&mdash;</span><?php
                        }
                      if($i > 4){
                      ?>
                      <a href="#" class="wppm_avatar">
                        <span id="wppm_avatar" style="background-color:black;" class="avatar">+<?php echo esc_html($i-4) ?></span>
                      </a>
                      <?php } ?>
                      </div>
                    </td>
                    <td onmouseover="link=true;" class="wppm_table_td"><?php if(!empty($category)){ ?><span class="wppm-pl-chip"><?php echo esc_html($category); ?></span><?php } else { ?><span class="wppm-pl-dash">&mdash;</span><?php } ?></td>
                    <?php if($wppm_default_project_date==1 && $wppm_deafault_time_duration_project==0){ ?>
                            <td onmouseover="link=true;" class="wppm_table_td"><?php
                              if(empty($project->start_date) || strpos((string) $project->start_date, '0000-00-00') === 0){ ?><span class="wppm-pl-dash">&mdash;</span><?php }
                              else { $wppm_pl_d = explode(' ', (string) $proj_start_date, 2); ?><span class="wppm-pl-date"><span><?php echo esc_html($wppm_pl_d[0]); ?></span><?php if(!empty($wppm_pl_d[1])){ ?><small><?php echo esc_html($wppm_pl_d[1]); ?></small><?php } ?></span><?php } ?></td>
                            <?php
                            if(!empty($proj_end_date) && $project->status!=4 && $proj_end_date < $current_date && ($proj_end_date != '0000-00-00 00:00:00' && $proj_end_date != '00-00-0000 00:00:00' && $proj_end_date != '00-00-0000' && $proj_end_date != '0000-00-00')) {
                              $style = "color:#FF0000";
                            } else {
                              $style = "color:#2C3E50";
                            } ?>
                            <td onmouseover="link=true;" class="wppm_table_td"><?php
                              $wppm_pl_overdue = ($style === "color:#FF0000");
                              if(empty($project->end_date) || strpos((string) $project->end_date, '0000-00-00') === 0){ ?><span class="wppm-pl-dash">&mdash;</span><?php }
                              else { $wppm_pl_d = explode(' ', (string) $proj_end_date, 2); ?><span class="wppm-pl-date<?php echo $wppm_pl_overdue ? ' overdue' : ''; ?>"<?php echo $wppm_pl_overdue ? ' title="'.esc_attr__('Overdue','taskbuilder').'"' : ''; ?>><span><?php if($wppm_pl_overdue){ ?><span class="dashicons dashicons-clock"></span><?php } ?><?php echo esc_html($wppm_pl_d[0]); ?></span><?php if(!empty($wppm_pl_d[1])){ ?><small><?php echo esc_html($wppm_pl_d[1]); ?></small><?php } ?></span><?php } ?></td>
                    <?php } ?>
                     <?php if($wppm_deafault_time_duration_project==1){ ?>
                            <?php
                            if(!empty($proj_end_date) && $project->status!=4 && $proj_end_date < $current_date && ($proj_end_date != '0000-00-00 00:00:00' && $proj_end_date != '00-00-0000 00:00:00' && $proj_end_date != '00-00-0000' && $proj_end_date != '0000-00-00')) {
                              $style = "color:#FF0000";
                            } else {
                              $style = "color:#2C3E50";
                            } ?>
                            <td onmouseover="link=true;" class="wppm_table_td"><span class="wppm-pl-date<?php echo ($style === "color:#FF0000") ? ' overdue' : ''; ?>"><span><?php echo isset($wppm_proj_duration) ? esc_html($wppm_proj_duration):"" ?></span></span></td>
                    <?php } ?>
                    <td onmouseover="link=true;" class="wppm_table_td"><span class="wppm-pl-chip wppm-pl-chip-tasks"><?php echo isset($no_of_tasks) ? esc_html($no_of_tasks):"0" ?>&nbsp;<?php echo esc_html_e('Tasks','taskbuilder'); ?></span></td>
                    <?php do_action('wppm_project_list_extra_column_cell', $project); ?>
                    <td onmouseover="link=true;" class="wppm_delete_action">
                      <?php $style = (($current_user->ID && $current_user->has_cap('manage_options')) || $wppm_current_user_capability == 'wppm_admin' || ($project->created_by==$current_user->ID && $wppm_current_user_capability == 'wppm_manager') || ($wppmfunction->has_project_permission('delete_project',$pid)) )? "display:inline":"display:none"; ?>
                      <span style="<?php echo esc_attr($style); ?>" onclick="wppm_delete_project(<?php echo esc_attr($project->id) ?>)" role="button" tabindex="0" title="<?php esc_attr_e('Delete project','taskbuilder'); ?>" aria-label="<?php esc_attr_e('Delete project','taskbuilder'); ?>" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}"><img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/trash.svg'); ?>" alt=""></span>
                      <?php ?>
                    </td>
                  </tr>
                <?php
              } 
            } 
            ?>
          </tbody>
        </table>
        <?php 
        $total_pages=ceil($totalrows/$proj_per_page);
        $current_page=$page_no+1;
        $prev_page_no=$current_page-1;
        $prev_class=($prev_page_no==0)?'disabled':'';
        $next_page_no=($total_pages==$current_page)? $current_page-1:$current_page;
        $next_class=($total_pages==$current_page)?'disabled':'';
        $showing_start = ($totalrows > 0) ? ($limit_start + 1) : 0;
        $showing_end = $limit_start + $total_projects;
        $wppm_pl_pages_window = array();
        if($total_pages > 0){
          $window = 2;
          for($p=1; $p <= $total_pages; $p++){
            if($p == 1 || $p == $total_pages || ($p >= $current_page - $window && $p <= $current_page + $window)){
              $wppm_pl_pages_window[] = $p;
            } elseif(empty($wppm_pl_pages_window) || end($wppm_pl_pages_window) !== '...'){
              $wppm_pl_pages_window[] = '...';
            }
          }
        }
        ?>
        <div class="wppm_project_result wppm-pl-empty" style="<?php echo esc_attr($total_pages==0)? '':'display: none;';?>"><?php echo esc_html_e('Your search request returned no results.','taskbuilder');?></div>
        <hr style="<?php echo esc_attr($total_pages==0)? '':'display: none;';?>">
      </div>
      <div class="row wppm_proj_pagination_container wppm-pl-pagination-bar">
        <div class="col-sm-4 wppm-pl-pagination-summary">
          <?php echo esc_html_e('Showing','taskbuilder'); ?>&nbsp;<?php echo esc_html($showing_start) ?>&nbsp;<?php echo esc_html_e('to','taskbuilder') ?>&nbsp;<?php echo esc_html($showing_end) ?>&nbsp;<?php echo esc_html_e('of','taskbuilder') ?>&nbsp;<?php echo esc_html($totalrows) ?>&nbsp;<?php echo esc_html_e('projects','taskbuilder')?>
        </div>
        <div class="col-sm-4">
          <div class="wppm_proj_pagination" style="<?php echo esc_attr($total_pages==0)? "display:none;":"display:flex;"?>">
            <span
              <?php echo esc_html($prev_class) ?>
              style="<?php echo (isset($prev_class) && esc_attr($prev_class) == 'disabled') ? 'display:none;':'display:inline-flex;'?>">
              <a class="wppm_pagination_prev wppm-pl-page-arrow" onclick="return wppm_load_prev_page(<?php echo esc_attr($prev_page_no) ?>,<?php echo esc_attr($page_no) ?>,'<?php echo esc_attr($sort_by)?>','<?php echo esc_attr($order) ?>','<?php echo esc_attr($is_archieved)?>');"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
            </span>
            <span class="wppm-pl-page-numbers">
              <?php foreach($wppm_pl_pages_window as $wppm_pl_page_item){
                if($wppm_pl_page_item === '...'){ ?>
                  <span class="wppm-pl-page-ellipsis">&hellip;</span>
                <?php } else { ?>
                  <a class="wppm-pl-page-number<?php echo ($wppm_pl_page_item == $current_page) ? ' active' : ''; ?>" onclick="return wppm_load_project_page(<?php echo esc_attr($wppm_pl_page_item-1) ?>,'<?php echo esc_attr($is_archieved)?>');"><?php echo esc_html($wppm_pl_page_item); ?></a>
                <?php }
              } ?>
            </span>
            <span
              <?php echo esc_attr($next_class) ?>
              style="<?php echo (isset($next_class) && $next_class == 'disabled')?'display:none;':'display:inline-flex;'?>cursor:pointer;">
              <a class="wppm_pagination_next wppm-pl-page-arrow" onclick="return wppm_load_next_page('<?php echo esc_attr($next_page_no) ?>','<?php echo esc_attr($page_no) ?>','<?php echo esc_attr($sort_by)?>','<?php echo esc_attr($order) ?>','<?php echo esc_attr($is_archieved)?>');"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
            </span>
          </div>
        </div>
        <div class="col-sm-4 wppm-pl-per-page">
          <label for="wppm_pl_per_page_select"><?php echo esc_html_e('Per page','taskbuilder'); ?></label>
          <select id="wppm_pl_per_page_select" onchange="return wppm_change_project_per_page(this.value,'<?php echo esc_attr($is_archieved)?>');">
            <?php foreach($allowed_per_page as $wppm_pl_pp_option){ ?>
              <option value="<?php echo esc_attr($wppm_pl_pp_option); ?>" <?php echo ($proj_per_page == $wppm_pl_pp_option) ? 'selected' : ''; ?>><?php echo esc_html($wppm_pl_pp_option); ?></option>
            <?php } ?>
          </select>
        </div>
      </div>
    </div>
  </div>
</form>
<style>
  /* Extra columns added by add-ons (e.g. BuddyPress "Group") have no inline color:
     give them the same header colors as the core columns instead of admin.css's #304FFE. */
  #wppm_project_table th:not([style*="background"]){
    background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>;
  }
  #wppm_project_table th:not([style*="background"]) span:not([style]){
    color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>;
  }
  #wppm_project_table tr:nth-child(even) td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-even-background-color'])?>!important;
    color:<?php echo esc_attr($appearance_settings['list-item-even-text-color'])?>!important;
  }
  #wppm_project_table tr:nth-child(odd) td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-odd-background-color'])?>!important;
    color:<?php echo esc_attr($appearance_settings['list-item-odd-text-color'])?>!important;
  }
  #wppm_project_table tr:hover td{
    background-color:<?php echo esc_attr($appearance_settings['list-item-hover-background-color'])?>!important;
  }
  #wppm_project_table tr:hover td{
    color: <?php echo esc_attr($appearance_settings['list-item-hover-text-color'])?>!important;
  }
</style>
<script type="text/javascript">
  jQuery( document ).ready( function( jQuery ) {
    jQuery("#wppm_proj_name_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_name_img').show();
      jQuery('#wppm_chevron_sort_down_project_name_img').hide();
    });
    jQuery("#wppm_project_status_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_status_img').show();
      jQuery('#wppm_chevron_sort_down_project_status_img').hide();
    });
    jQuery("#wppm_project_category_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_cat_img').show();
      jQuery('#wppm_chevron_sort_down_project_cat_img').hide();
    });
    jQuery("#wppm_project_start_date_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_start_date_img').show();
      jQuery('#wppm_chevron_sort_down_project_start_date_img').hide();
    });
    jQuery("#wppm_project_end_date_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_end_date_img').show();
      jQuery('#wppm_chevron_sort_down_project_end_date_img').hide();
    });
     jQuery("#wppm_project_time_duration_th").hover(function(){
      jQuery('#wppm_chevron_sort_up_project_time_duration_img').show();
      jQuery('#wppm_chevron_sort_down_project_time_duration_img').hide();
    });
    jQuery(".wppm_delete_action").on("click", function(e){
      e.preventDefault();
      return false;
    });

    jQuery('#wppm_project_list_frm').on('submit', function (e) {
      var dataform = new FormData(jQuery('#wppm_project_list_frm')[0]);
        jQuery.ajax({
          url: wppm_admin.ajax_url,
          type: 'POST',
          data: dataform,
          processData: false,
          contentType: false,
          success: function () {
            alert('form was submitted');
          }
        });
    });
  });
  /**
 * Bulk item selector change
 */
function wppm_bulk_item_select_change() {
  jQuery("#wppm-bulk-actions-btn").show();
  var items = jQuery(".wppm-bulk-select:checked");
  var checked = items.length === 0 ? false : true;
  if(checked){
    jQuery(".wppm-bulk-selector").prop("checked", checked);
  }else{
    jQuery("#wppm-bulk-actions-btn").hide();
    jQuery(".wppm-bulk-selector").prop("checked", false);
  }
}
</script>
<?php
add_action('wp_footer', 'wppm_page_inline_script', 999999999999999999);
do_action('wppm_after_shortcode_loaded');
if(!function_exists('wppm_page_inline_script')) {
  function wppm_page_inline_script() { ?>
    <script type="text/javascript">
      jQuery( document ).ready( function( jQuery ) {
        if (getWppmCookie('wppm_proj_view') === 'kanban') {
          wppm_get_project_kanban_view(0);
        } else {
          wppm_get_project_list();
        }
      });
    </script>
  <?php }
}  
?>