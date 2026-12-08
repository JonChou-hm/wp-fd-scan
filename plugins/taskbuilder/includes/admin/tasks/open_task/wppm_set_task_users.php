<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
global $wpdb,$wppmfunction,$current_user;
if ( check_ajax_referer( 'wppm_set_task_users', '_ajax_nonce', false ) != 1 ) {
	wp_send_json_error( 'Unauthorised request!', 401 );
}
$task_id  = isset($_POST['task_id']) ? intval(sanitize_text_field(wp_unslash($_POST['task_id']))) : '' ;
$cu_id = esc_sql($current_user->ID);
$page_setting = get_option( 'wppm-page-settings' );
$view = $page_setting['task-url-page'];

if (!(($current_user->ID && $current_user->has_cap('manage_options')) || $wppmfunction->has_permission('assign_task_users',$task_id))) {exit;}

$task_data = $wppmfunction->get_task($task_id);
$users = "";
if(!empty($_POST['user_names'])){
  $users = $wppmfunction->sanitize_array(($_POST['user_names']));
  $users = array_unique($users);
  $users = implode(",",$users);
}
$prev_assign_users = $task_data['users'];
if(isset($prev_assign_users)){
  $prev_assign_users = explode(",",$prev_assign_users);
}
$prev_assign_user_meta = $wppmfunction->get_task_meta($task_id,'prev_assigned_task_users');
$wppmfunction->delete_task_meta($task_id,'prev_assigned_task_users');

if(!empty($prev_assign_users)){
  foreach( $prev_assign_users as $ass_user){
    $wppmfunction->add_task_meta($task_id,'prev_assigned_task_users',$ass_user);
  }
}
if(isset($users)){
  $values=array(
    'users'=> esc_sql($users)
  );
}else{
  $values=array(
    'users'=> ''
  );
}
if(($users != $task_data['users'])){
  $task_id = esc_sql($task_id);
  $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>"$task_id"));
  $change_assign_user_value = array('prev_assign_user'=>"$task_data[users]",'new_assign_user'=>"$users");
  $change_assign_user_obj = serialize($change_assign_user_value);
  $log_values = array('task_id'=>"$task_id",'body'=>$change_assign_user_obj,'attachment_ids'=>"",'create_time'=>wp_date("Y-m-d h:i:sa"),'created_by'=>"$cu_id" );
  $wpdb->insert($wpdb->prefix . 'wppm_task_comment',$log_values);
  $log_id = esc_sql($wpdb->insert_id);
  $task_log_values = array('task_id'=>"$task_id",'comment_id'=>"$log_id",'comment_type'=>'change_assign_user');
	$wpdb->insert($wpdb->prefix . 'wppm_task_comment_meta',$task_log_values);
  if(!empty($users)){
    $users = explode(',',$users);
    foreach ($users as $uid => $user) {
      $uid = is_object($user) ? $user->ID : (int) $user;
      // Skip self notification
      if ($uid == $current_user->ID) {
          continue;
      }
      $task_url = esc_url($wppmfunction->get_task_url($task_id, $view));
      $message = sprintf(
          '%s <a class="wppm_link" href="%s" target="_blank">%s</a>',
          esc_html__("You were assigned to a task.", "taskbuilder"),
          $task_url,
          esc_html__("View Task", "taskbuilder")
      );
      $wppmfunction->wppm_insert_notification(
          $uid,
          $message,
          $task_url,
          '0',
          'assign_task'
      );
      $userdata = get_userdata($uid);
    }
  }
  do_action('wppm_set_task_users', $task_id);
  do_action('wppm_task_updated', absint($task_id), 'users', (string) $wpdb->get_var($wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_task WHERE id = %d", $task_id)));
}