<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

global $current_user,$wpdb,$wppmfunction;
if (!($current_user->ID)) {exit;}

if (!isset($source)) {
	$term       = isset($_REQUEST) && isset($_REQUEST['term']) ? sanitize_text_field(wp_unslash($_REQUEST['term'])) : '';
	$field_slug = isset($_REQUEST) && isset($_REQUEST['field']) ? sanitize_text_field(wp_unslash($_REQUEST['field'])) : '';
    $task_id =    isset($_REQUEST) && isset($_REQUEST['task_id']) ? absint(sanitize_text_field(wp_unslash($_REQUEST['task_id']))) : '0';
    $project_id = isset($_REQUEST) && isset($_REQUEST['proj_id']) ? absint(sanitize_text_field(wp_unslash($_REQUEST['proj_id']))) : '0';
    $users = array();
}
$output = array();
switch ($field_slug) {
    case 'users_name':
        if($field_slug == 'users_name'){
            $users = get_users(array('search'=>'*'.$term.'*','number' => 5));
            $users = apply_filters("wppm_filter_autocomplete_users_name",$users,$field_slug,$term,$task_id,$project_id);
            if(!empty($users)){
                foreach ($users as $user) {
                    $output[] = array(
                        'label' => $user->display_name,
                        'value' => $user->display_name,
                        'user_id'  => $user->ID,
                    );
                }
            }
        }
        break;
    case 'task_user_name':
        $task_id = absint($task_id);
        if($field_slug == 'task_user_name'){
            $wppm_task_project = $wpdb->get_row($wpdb->prepare("SELECT Project.id, Project.users
                  FROM {$wpdb->prefix}wppm_project AS Project
                  Left join {$wpdb->prefix}wppm_task task ON Project.id = task.project
                  where task.id = %d",$task_id));
            $wppm_fillter = !empty($wppm_task_project) ? $wppm_task_project->users : '';
            $users_array = explode(",",(string)$wppm_fillter);
            // Project members only, most frequently assigned first.
            $users = $wppmfunction->get_task_assign_user_suggestions(!empty($wppm_task_project) ? $wppm_task_project->id : 0, $users_array, $term);
            $users = apply_filters("wppm_filter_autocomplete_task_users_name",$users,$field_slug,$term,$task_id,$project_id);
            if(!empty($users)){
                foreach ($users as $user) {
                    if(in_array($user->ID,$users_array)){
                        $output[] = array(
                            'label' => $user->display_name,
                            'value' => $user->display_name,
                            'user_id'  => $user->ID,
                        );
                    }
                }
            }
        }
        break;
        case 'task_users_by_project_name':
            if($field_slug == 'task_users_by_project_name'){
                $project_id = esc_sql($project_id);
                $cu_id = esc_sql($current_user->ID);
                $wppm_fillter = $wpdb->get_var( $wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_project where id = %d",$project_id) );
                $project_creator = $wpdb->get_var( $wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}wppm_project where id = %d",$project_id) );
                $users_array = explode(",",(string)$wppm_fillter);
                // Project members only, most frequently assigned first.
                $users = $wppmfunction->get_task_assign_user_suggestions($project_id, $users_array, $term);
                $users = apply_filters("wppm_filter_autocomplete_task_users_by_project_name",$users,$field_slug,$term,$task_id,$project_id);
                $project_user_role = $wpdb->get_var($wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d",$project_id,$cu_id));
                $wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
                if((!empty($users_array) && ($project_user_role==1 || $current_user->has_cap('manage_options')))|| $wppm_current_user_capability =='wppm_admin' || $project_creator==$current_user->ID ||($wppmfunction->has_permission('assign_task_users',0))!="" ){
                        foreach ($users as $user) {
                            if(in_array($user->ID,$users_array)){
                                $output[] = array(
                                    'label' => $user->display_name,
                                    'value' => $user->display_name,
                                    'user_id'  => $user->ID,
                                );
                            }
                        }
                    
                }else{
                    $output[] = array(
                        'label' => $current_user->display_name,
                        'value' => $current_user->display_name,
                        'user_id'  => $current_user->ID,
                    );
                }
            }
        break;
        case 'task_creator_name':
            // Change Task Creator: only members of the task's project (or its creator) can be picked.
            // A task without a project keeps the old behaviour (any user).
            $member_ids = $wppmfunction->get_task_project_member_ids( absint($task_id) );
            if ( $member_ids === null ) {
                $users = get_users(array('search'=>'*'.$term.'*','number' => 5));
            } elseif ( ! empty( $member_ids ) ) {
                $users = get_users(array(
                    'search'  => '*'.$term.'*',
                    'include' => $member_ids,
                    'number'  => 10,
                    'orderby' => 'display_name',
                    'fields'  => array( 'ID', 'display_name' ),
                ));
            }
            $users = apply_filters("wppm_filter_autocomplete_task_creator_name",$users,$field_slug,$term,$task_id,$project_id);
            if(!empty($users)){
                foreach ($users as $user) {
                    $output[] = array(
                        'label' => $user->display_name,
                        'value' => $user->display_name,
                        'user_id'  => $user->ID,
                    );
                }
            }
            break;
        case 'project_creator_name':
            if($field_slug == 'project_creator_name'){
                $admin_users = get_users(array('search'=>'*'.$term.'*','number' => 5,'role'=>'administrator'));
                $manager_users = get_users(array('search'=>'*'.$term.'*','number' => 5,'capability'=>'wppm_manager'));
                $wppm_admin_users = get_users(array('search'=>'*'.$term.'*','number' => 5,'capability'=>'wppm_admin'));
                $users = array_merge($admin_users,$manager_users,$wppm_admin_users);
                $users = apply_filters("wppm_filter_autocomplete_project_creator_name",$users,$field_slug,$term,$task_id,$project_id);
                if(!empty($users)){
                    foreach ($users as $user) {
                        $output[] = array(
                            'label' => $user->display_name,
                            'value' => $user->display_name,
                            'user_id'  => $user->ID,
                        );
                    }
                }
            }
            break;
}
if (!$output) {
    $output[] = array(
        'label'    => esc_html__('No matching data','taskbuilder'),
        'value'    => '',
        'flag_val' => '',
        'user_id'     => '',
    );
}
  
$output = apply_filters("wppm_filter_autocomplete_search_result",$output,$users,$field_slug,$term,$task_id,$project_id);
if ($output) {
    $output = array_unique($output,SORT_REGULAR);
}

if (!isset($source)) {
    echo wp_json_encode($output);
}