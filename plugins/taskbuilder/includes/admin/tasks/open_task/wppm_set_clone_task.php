<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
global $wpdb, $current_user, $wppmfunction;
$is_internal_clone = ! empty( $internal_code_flag );
if ( ! $is_internal_clone ) {
    if (
        empty( $_POST['_ajax_nonce'] ) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash( $_POST['_ajax_nonce'] )
            ),
            'wppm_set_clone_task'
        )
    ) {
        wp_send_json_error(
            array(
                'message' => esc_html__(
                    'Security check failed.',
                    'taskbuilder'
                )
            )
        );
    }
}
$prev_task_id  = isset($_POST['task_id']) ? absint(sanitize_text_field(wp_unslash($_POST['task_id']))) : $ptask_id ;
$task     = $wppmfunction->get_task($prev_task_id);
if ( empty($task) ) {
    wp_send_json_error('Invalid task', 404);
}
if (!(($current_user->has_cap('manage_options')) || $wppmfunction->has_permission('clone_task',$task['id']))) {
 wp_send_json_error('Unauthorized', 403);
}
$wppm_default_duplicate_project_email_notification = get_option('wppm_default_duplicate_project_email_notification');
$task_project = isset($project_id) ? $project_id : $task['project'];
$prev_task_id = esc_sql($prev_task_id);
$task_name    = isset($_POST['task_name']) ? stripslashes(sanitize_text_field(wp_unslash($_POST['task_name']))) : $task['task_name'] ;
$now   = wp_date("Y-m-d H:i:s");
$values = array(
    'created_by'=>$task['created_by'],
    'name'=>$task_name,
    'wppm_task_description'=>$task['description'],
    'wppm_task_project'=>$task_project,
    'wppm_task_start_date'=>$task['start_date'],
    'wppm_task_end_date'=>$task['end_date'],
    'status'=>$task['status'],
    'wppm_create_task_priority'=>$task['priority'],
    'user_names'=>explode(",",$task['users']),
    'date_created'=>$task['date_created'],
    'task_auth_code'=> $wppmfunction->getRandomString(10),
    'active'=>1,
    'parent_task_id'=>isset($task['parent_task_id']) ? $task['parent_task_id'] : 0
);
$task_id = $wppmfunction->create_task($values);
if(!isset($project_id) || $wppm_default_duplicate_project_email_notification==1){
    do_action('wppm_after_task_created', $task_id);
}
// Copies a task's checklists (with items) and comments (with attachments and comment
// meta) onto another task. Used for the cloned task and for each cloned subtask.
$wppm_clone_task_extras = function( $from_task_id, $to_task_id ) use ( $wpdb, $wppmfunction ) {
$from_task_id = absint($from_task_id);
$task_id      = absint($to_task_id);
$checklists = $wppmfunction->get_checklist($from_task_id);
$task_comments = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}wppm_task_comment WHERE task_id = %d",
        $from_task_id
    )
);
if(!empty($checklists)){
    foreach($checklists as $checklist){
        $chk_values = array(
            'task_id' => $task_id,
            'checklist_name' => $checklist['checklist_name'],
            'created_by'=> $checklist['created_by']
        );
        $checklist_id = $wppmfunction->create_checklist($chk_values);
        $checklist_items = $wppmfunction->get_checklist_items($checklist['id']);
        if(!empty($checklist_items)){
            $chk_items_values = array();
            $checklist_item_id = array();
            foreach($checklist_items as $checklist_item){
                $chk_items_values = array(
                    'checklist_id' => $checklist_id,
                    'item_name' => $checklist_item['item_name'],
                    'checked'=>$checklist_item['checked'],
                    'members'=>$checklist_item['members'],
                    'due_date'=> $checklist_item['due_date']
                );
                if(!empty($chk_items_values)){
                    $checklist_item_id[] = $wppmfunction->create_checklist_item($chk_items_values);
                }
            }
            
        }
    }
}
if(!empty($task_comments)){
    $args = array();
    foreach($task_comments as $task_comment){
        $task_comment_data = json_decode(wp_json_encode($task_comment), true);
        $attachment_ids = $task_comment_data['attachment_ids'];
        $attachment_ids_array = explode(",",$attachment_ids);
        if(!empty($attachment_ids_array)){
            $attachment_id = array();
            $values = array();
			foreach($attachment_ids_array as $attach_id){
                if(!empty($attach_id)){
                    $attachment_data = $wppmfunction->get_attachment($attach_id);
                    $values=array(
                        'name'=>!empty($attachment_data['name']) ? $attachment_data['name'] : '',
                        'file_name'=> !empty($attachment_data['file_name']) ? $attachment_data['file_name'] : '',
                        'file_path'=>!empty($attachment_data['file_path']) ? $attachment_data['file_path'] : '',
                        'is_image'=>!empty($attachment_data['is_image']) ? $attachment_data['is_image'] : 0,
                        'is_active'=>1,
                        'is_uploaded'=>0,
                        'date_created'=>!empty($attachment_data['date_created']) ? $attachment_data['date_created'] : ''
                    );
                    if(!empty($values)){
                        $wpdb->insert($wpdb->prefix.'wppm_attachments',$values);
                        $attachment_id[] = $wpdb->insert_id;
                    }
                }
			}
		}
        $args = array(
            'task_id'=>$task_id,
            'body'=>$task_comment_data['body'],
            'attachment_ids' =>implode(',',$attachment_id) ,
            'create_time'=>$task_comment_data['create_time'],
            'created_by'=>$task_comment_data['created_by']
        ); 
        if(!empty($args)){
            $comment_id = $wppmfunction->wppm_submit_task_comment($args);
            $task_comm_id = esc_sql($task_comment->id);
            $task_comment_type = $wpdb->get_var( $wpdb->prepare("SELECT comment_type FROM {$wpdb->prefix}wppm_task_comment_meta WHERE task_id = %d AND comment_id = %d",$from_task_id,$task_comm_id));
            if(!empty($task_comment_type)){
                $meta_values = array(
                    'task_id'=>$task_id,
                    'comment_id'=>$comment_id,
                    'comment_type'=>$task_comment_type
                );
                $comment_meta_id = $wppmfunction->wppm_submit_task_comment_meta($meta_values);
            }
        }
    }
}
};
$wppm_clone_task_extras( $prev_task_id, $task_id );
do_action("wppm_after_task_clone",$prev_task_id,$task_id);

// Clone Task button: also clone the task's subtasks, attached to the new task.
// Not for internal clones (e.g. duplicating a whole project), which copy every task
// themselves, so subtasks are never duplicated twice.
if ( ! $is_internal_clone && empty($task['parent_task_id']) ) {
    $wppm_subtasks = $wppmfunction->get_subtasks($prev_task_id);
    foreach ( (array) $wppm_subtasks as $wppm_subtask ) {
        $sub_values = array(
            'created_by'=>$wppm_subtask['created_by'],
            'name'=>$wppm_subtask['task_name'],
            'wppm_task_description'=>$wppm_subtask['description'],
            'wppm_task_project'=>$task_project,
            'wppm_task_start_date'=>$wppm_subtask['start_date'],
            'wppm_task_end_date'=>$wppm_subtask['end_date'],
            'status'=>$wppm_subtask['status'],
            'wppm_create_task_priority'=>$wppm_subtask['priority'],
            'user_names'=>explode(",",(string) $wppm_subtask['users']),
            'date_created'=>$wppm_subtask['date_created'],
            'task_auth_code'=> $wppmfunction->getRandomString(10),
            'active'=>1,
            'parent_task_id'=>$task_id
        );
        $wppm_new_subtask_id = $wppmfunction->create_task($sub_values);
        if ( empty($wppm_new_subtask_id) ) {
            continue;
        }
        if(!isset($project_id) || $wppm_default_duplicate_project_email_notification==1){
            do_action('wppm_after_task_created', $wppm_new_subtask_id);
        }
        $wppm_clone_task_extras( $wppm_subtask['id'], $wppm_new_subtask_id );
        do_action("wppm_after_task_clone",$wppm_subtask['id'],$wppm_new_subtask_id);
    }
}
return $task_id;