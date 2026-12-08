<?php
/**
 * Project task table (.wppm-pt), shared by the Tasks popup (wppm_get_project_tasks.php)
 * and the inline Tasks page (wppm_get_project_tasks_list_view.php).
 * Reads the project id from $_POST['id'].
 */
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $current_user,$wpdb,$wppmfunction;
$project_id = isset($_POST['id']) ? intval(sanitize_text_field(wp_unslash($_POST['id']))) : 0 ;
$project_id = (int)($project_id);
$cu_id = (int)($current_user->ID);
$appearance_settings = get_option("wppm-ap-task-list");
// Default header colors -> modern light header; customized colors are kept.
$wppm_modern_thead = $wppmfunction->wppm_apply_modern_list_header( $appearance_settings );
$wppm_task_time = get_option('wppm_task_time');
$wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
if($current_user->has_cap('manage_options') || $wppm_current_user_capability=='wppm_admin'){
  $query = $wpdb->prepare(
    "SELECT * FROM {$wpdb->prefix}wppm_task WHERE project = %d AND (parent_task_id = 0 OR parent_task_id IS NULL)",
    $project_id
  );
} else{
  $query = $wpdb->prepare( "SELECT Task.* FROM {$wpdb->prefix}wppm_task AS Task
      LEFT JOIN {$wpdb->prefix}wppm_project proj ON Task.project = proj.id
      LEFT JOIN {$wpdb->prefix}wppm_project_users proj_users ON Task.project = proj_users.proj_id
      LEFT JOIN {$wpdb->prefix}wppm_project_meta proj_meta ON Task.project = proj_meta.project_id
      WHERE Task.project = %d AND (Task.parent_task_id = 0 OR Task.parent_task_id IS NULL) AND (FIND_IN_SET(%d, Task.users) > 0 OR Task.created_by = %d OR ( proj_users.user_id = %d AND proj_users.role_id = 1 AND FIND_IN_SET(%d, proj.users) > 0 ) OR ( proj_meta.meta_key = 'public_project' AND proj_meta.meta_value = 1 ) OR proj.created_by = %d ) GROUP BY Task.id",
      $project_id,$cu_id, $cu_id,$cu_id,$cu_id, $cu_id );
}
$query = apply_filters('wppm_get_project_tasks_query',$query,$project_id);
$tasks = $wpdb->get_results($query);
$wppm_pt_today   = wp_date('Y-m-d');
$wppm_pt_total   = is_array($tasks) ? count($tasks) : 0;
$wppm_pt_done    = 0;
$wppm_pt_overdue = 0;
if(!empty($tasks)){
  foreach($tasks as $wppm_pt_t){
    $wppm_pt_has_end = !empty($wppm_pt_t->end_date) && strpos((string) $wppm_pt_t->end_date, '0000-00-00') !== 0;
    if($wppm_pt_t->status == 4){ $wppm_pt_done++; }
    elseif($wppm_pt_has_end && substr((string) $wppm_pt_t->end_date, 0, 10) < $wppm_pt_today){ $wppm_pt_overdue++; }
  }
}
// Renders a date cell: date on top, time muted below; em dash for "no date".
$wppm_pt_date_cell = function($raw, $shown, $overdue){
  if(empty($raw) || strpos((string) $raw, '0000-00-00') === 0){
    return '<span class="wppm-pt-dash">&mdash;</span>';
  }
  $parts = explode(' ', (string) $shown, 2);
  $html  = '<span class="wppm-pt-date'.($overdue ? ' overdue' : '').'"'.($overdue ? ' title="'.esc_attr__('Overdue','taskbuilder').'"' : '').'>';
  $html .= '<span>'.($overdue ? '<span class="dashicons dashicons-clock"></span>' : '').esc_html($parts[0]).'</span>';
  if(!empty($parts[1])){ $html .= '<small>'.esc_html($parts[1]).'</small>'; }
  return $html.'</span>';
};
?>
<form id="wppm_get_project_tasks_frm" name="wppm_get_project_tasks_frm" class="wppm-pt">
  <div class="wppm-pt-summary">
    <span class="wppm-pt-summary-total"><strong><?php echo esc_html($wppm_pt_total); ?></strong> <?php echo esc_html__('Tasks','taskbuilder'); ?></span>
    <span class="wppm-pt-chip done"><span class="dashicons dashicons-yes-alt"></span><?php echo esc_html($wppm_pt_done); ?> <?php echo esc_html__('Completed','taskbuilder'); ?></span>
    <span class="wppm-pt-chip<?php echo $wppm_pt_overdue > 0 ? ' overdue' : ''; ?>"><span class="dashicons dashicons-clock"></span><?php echo esc_html($wppm_pt_overdue); ?> <?php echo esc_html__('Overdue','taskbuilder'); ?></span>
  </div>
  <div class="table-responsive">
		<table id="tbl_project_tasks" class="table table-striped table-bordered<?php echo $wppm_modern_thead ? ' wppm-modern-thead' : ''; ?>" cellspacing="0" width="100%">
				<thead>
  				<tr>
  					<th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Task id','taskbuilder');?> </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>" <?php echo esc_attr($appearance_settings['list-header-text-color'])?>><?php echo esc_html_e('Task Name','taskbuilder');?> </th>
						<th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Task Status','taskbuilder');?> </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Task Priority','taskbuilder');?> </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Assign To','taskbuilder');?> </th>
            <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('Start Date','taskbuilder');?> </th>
  				  <th class="wppm_table_header" style="background-color:<?php echo esc_attr($appearance_settings['list-header-background-color'])?>;color:<?php echo esc_attr($appearance_settings['list-header-text-color'])?>"><?php echo esc_html_e('End Date','taskbuilder');?> </th>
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
              $priority = null;
              if(!empty($task->priority)){
                $priority = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_task_priorities WHERE id = %d", (int) $task->priority));
              }
              if(!empty($task->project)){
                $project = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d",(int) $task->project));
              }
              if($wppm_task_time == 1){
                $task_start_date = $task->start_date;
                $task_end_date = $task->end_date;
              } elseif($wppm_task_time == 0){
                  $tsDate = new DateTime($task->start_date);
                  $teDate = new DateTime($task->end_date);
                  $task_start_date = $tsDate->format('Y-m-d');
                  $task_end_date = $teDate->format('Y-m-d');
              }
              ?>
              <tr onclick= "wppm_open_project_tasks(<?php echo esc_attr($task->id) ?>,<?php echo esc_attr($task->project) ?>)" >
                <td data-order="<?php echo esc_attr($task->id); ?>">
                  <span class="wppm-pt-id">#<?php echo esc_html($task->id); ?></span>
                </td>
                <td>
                  <span class="wppm-pt-name"><?php echo esc_html($task->task_name); ?></span>
                  <?php $wppm_pt_sub = $wppmfunction->get_subtask_progress($task->id);
                  if(!empty($wppm_pt_sub['total'])){ ?>
                    <span class="wppm_subtask_badge" title="<?php esc_attr_e('Subtasks','taskbuilder'); ?>"><?php echo esc_html($wppm_pt_sub['completed'].'/'.$wppm_pt_sub['total']); ?></span>
                  <?php } ?>
                </td>
                <td>
                  <span class="wppm_td_task_status" style="background-color:<?php echo (isset($status->bg_color))? esc_attr($status->bg_color):"";?>; color: <?php echo (isset($status->color))? esc_attr($status->color):""; ?>"><span class="wppm-pt-dot"></span><?php echo (isset($status->name))? esc_html($status->name):"" ?></span>
                </td>
                <td>
                  <?php if(!empty($priority->name)){ ?>
                  <span class ="wppm_td_task_priority" style="background-color:<?php echo (isset($priority->bg_color))? esc_attr($priority->bg_color):"";?>; color: <?php echo (isset($priority->color))? esc_attr($priority->color):""; ?>"><span class="dashicons dashicons-flag"></span><?php echo esc_html($priority->name); ?></span>
                  <?php } else { ?><span class="wppm-pt-dash">&mdash;</span><?php } ?>
                </td>
                <td>
                  <div class="wppm-pt-avatars">
                  <?php 
                    $i=0;
                    if(!empty($users)){
                      foreach($users as $user){ 
                        $i++;
                        if( $i <= 4 ){
                          $userdata = get_userdata( $user ); 
                          if($userdata){
                            ?>
                            <a href="#" title="<?php echo esc_attr($userdata->display_name) ?>">
                              <?php echo (get_avatar($userdata->ID, 25, "mysteryman"))?>
                            </a> <?php
                          }
                        }
                      }
                    } else { ?>
                      <span class="wppm-pt-muted"><?php esc_html_e('None','taskbuilder'); ?></span>
                    <?php }
                    if($i > 4){
                      ?>
                      <a href="#" class="wppm_avatar">
                        <span id="wppm_avatar" style="background-color:black;" class="avatar">+<?php echo esc_html($i-4) ?></span>
                      </a>
                  <?php } ?>
                  </div>
                </td>
                <td data-order="<?php echo esc_attr($task->start_date); ?>">
                  <?php echo $wppm_pt_date_cell($task->start_date, isset($task_start_date) ? $task_start_date : '', false); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
                </td>
                <td data-order="<?php echo esc_attr($task->end_date); ?>">
                  <?php
                  $wppm_pt_is_overdue = ($task->status != 4 && !empty($task->end_date) && strpos((string) $task->end_date, '0000-00-00') !== 0 && substr((string) $task->end_date, 0, 10) < $wppm_pt_today);
                  echo $wppm_pt_date_cell($task->end_date, isset($task_end_date) ? $task_end_date : '', $wppm_pt_is_overdue); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                  ?>
                </td>
              </tr>
            <?php } 
          }
          ?>
        </tbody>
		</table>
	</div>
</form>
<style>
  #tbl_project_tasks tr:nth-child(even){
    background-color:<?php echo esc_attr($appearance_settings['list-item-even-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-item-even-text-color'])?>;
  }
  #tbl_project_tasks tr:nth-child(odd){
    background-color:<?php echo esc_attr($appearance_settings['list-item-odd-background-color'])?>;
    color:<?php echo esc_attr($appearance_settings['list-item-odd-text-color'])?>;
  }
  #tbl_project_tasks tr:hover{
    background-color:<?php echo esc_attr($appearance_settings['list-item-hover-background-color'])?>;
  }
  #tbl_project_tasks tr:hover td{
    color: <?php echo esc_attr($appearance_settings['list-item-hover-text-color'])?>;
  }
</style>
<script type="text/javascript">
  jQuery(document).ready(function() {
	var table = jQuery('#tbl_project_tasks').DataTable({
		<?php if ( ! empty( $wppm_pt_inline ) ) { // full page: room for more rows ?>
		"aLengthMenu": [[10, 25, 50, -1], [10, 25, 50, "All"]],
		<?php } else { ?>
		"aLengthMenu": [[4, 8, 12, -1], [4, 8, 12, "All"]],
		<?php } ?>
		"columnDefs": [
		{ orderable: false, targets: -1 }
		]
	});
	jQuery('div.dataTables_filter input', table.table().container()).focus();	
} );
</script>
