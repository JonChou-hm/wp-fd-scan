<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}
if ( ! class_exists( 'WPPM_Functions' ) ) :
    final class WPPM_Functions {
        // Array sanitization
        public static function sanitize_array($array) {
            if(!empty($array)){
                foreach ( $array as $key => $value ) {
                    if ( is_array( $value ) ) {
                        $value = $this->sanitize_array($value);
                    }
                    else {
                        $value = sanitize_text_field( wp_unslash( $value ) );
                    }
                }
            }
            return $array;
        }

        public static function create_project($args){
            global $wpdb,$current_user;
            $default_proj_status = get_option('wppm_default_project_status');
            $values = array(
                'created_by'=>$current_user->ID,
                'project_name'=>$args['name'],
                'description'=>isset($args['wppm_proj_description']) ? $args['wppm_proj_description']:"",
                'start_date'=>isset($args['wppm_start_date']) ?$args['wppm_start_date']:"",
                'end_date'=>isset($args['wppm_end_date'])? $args['wppm_end_date']:"",
                'status'=>isset($args['status'])? $args['status']:$default_proj_status,
                'cat_id'=>isset($args['wppm_create_project_category']) ? $args['wppm_create_project_category']:"",
                'users'=>isset($args['user_names']) ? implode(",",$args['user_names']):"",
                'date_created'=>isset($args['date_created'])? $args['date_created']:wp_date("Y-m-d h:i:sa"),
                'project_auth_code'=> self::getRandomString(10)

            );
            $wpdb->insert($wpdb->prefix .'wppm_project', $values);
            $project_id = $wpdb->insert_id;
            return $project_id;
        }

        public static function create_task($args){
            global $wpdb,$current_user;
            $default_task_status = get_option('wppm_default_task_status');
            $values = array(
                'created_by'=>(isset($args['created_by'])) ? $args['created_by']: $current_user->ID,
                'task_name'=>$args['name'],
                'description'=>(isset($args['wppm_task_description']))?$args['wppm_task_description']:"",
                'project'=>(isset($args['wppm_task_project']))?$args['wppm_task_project']:"",
                'start_date'=>(isset($args['wppm_task_start_date']))?$args['wppm_task_start_date']:"",
                'end_date'=>(isset($args['wppm_task_end_date']))?$args['wppm_task_end_date']:"",
                'status'=>(!empty($args['status']))?$args['status']:$default_task_status,
                'priority'=>(isset($args['wppm_create_task_priority']))?$args['wppm_create_task_priority']:"",
                'users'=>(!empty($args['user_names']))?implode(",",$args['user_names']):"",
                'date_created'=>isset($args['date_created'])? $args['date_created']:wp_date("Y-m-d h:i:sa"),
                'task_auth_code'=> self::getRandomString(10),
                'active'=>1,
                'parent_task_id'=>(isset($args['parent_task_id']))?absint($args['parent_task_id']):0
            );
            $wpdb->insert($wpdb->prefix .'wppm_task', $values);
            $task_id = $wpdb->insert_id;
            return $task_id;
        }

        public static function create_checklist($args){
            global $wpdb,$current_user,$wppmfunction;
            $values = array(
                'task_id'=>$args['task_id'],
                'checklist_name' => $args['checklist_name'],
                'created_by'=> $args['created_by']
            );
            $wpdb->insert($wpdb->prefix .'wppm_checklist', $values);
            $checklist_id = $wpdb->insert_id;
            return $checklist_id;
        }

        public static function create_checklist_item($args){
            global $wpdb,$current_user,$wppmfunction;
            $chk_items_values = array(
                'checklist_id' => $args['checklist_id'],
                'item_name' => $args['item_name'],
                'checked'=>$args['checked'],
                'members'=>$args['members'],
                'due_date'=> $args['due_date']
            );
            $wpdb->insert($wpdb->prefix .'wppm_checklist_items', $chk_items_values);
            $checklist_item_id = $wpdb->insert_id;
            return $checklist_item_id;
        }

        public static function wppm_submit_task_comment($args){
            global $wpdb;
            $wpdb->insert($wpdb->prefix.'wppm_task_comment',$args);
            $comment_id = $wpdb->insert_id;
            return $comment_id;
        }

        public static function wppm_submit_task_comment_meta($args){
            global $wpdb;
            $wpdb->insert($wpdb->prefix.'wppm_task_comment_meta',$args);
            $comment_meta_id = $wpdb->insert_id;
            return $comment_meta_id;
        }

        public static function wppm_submit_proj_comment($args){
            global $wpdb;
            $wpdb->insert($wpdb->prefix.'wppm_project_comment',$args);
            $comment_id = $wpdb->insert_id;
            return $comment_id;
        }

        public static function wppm_submit_proj_comment_meta($args){
            global $wpdb;
            $wpdb->insert($wpdb->prefix.'wppm_project_comment_meta',$args);
            $comment_meta_id = $wpdb->insert_id;
            return $comment_meta_id;
        }

        // Random string
        public static function getRandomString($length = 8) {
            $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $string = '';
            for ($i = 0; $i < $length; $i++) {
            $string .= $characters[wp_rand(0, strlen($characters) - 1)];
            }
            return $string;
        }

        public static function wppm_get_auth_code($id){
            global $wpdb;
            $id = absint($id);
            $auth_code = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT task_auth_code 
                    FROM {$wpdb->prefix}wppm_task 
                    WHERE id = %d",
                    ($id)
                )
            );
            $auth_code = isset($auth_code) ? $auth_code : "";
            return $auth_code;
        }

        public static function wppm_get_proj_auth_code($id){
            global $wpdb;
            $id = absint($id);
            $auth_code = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT project_auth_code 
                    FROM {$wpdb->prefix}wppm_project 
                    WHERE id = %d",
                    ($id)
                )
            );
            $auth_code = isset($auth_code) ? $auth_code : "";
            return $auth_code;
        }

        public static function get_task_fields($task_id,$select_field){
            global $wpdb;
            $task_id = absint($task_id);
            $task_field_value = '';
            $allowed_fields = array(
                'id',
                'created_by',
                'task_name',
                'description',
                'project',
                'start_date',
			    'end_date',
			    'status',
			    'priority',
			    'users',
                'date_created',
                'task_auth_code'
            );

            // Validate column name
            if ( ! in_array( $select_field, $allowed_fields, true ) ) {
                return '';
            }
            if (apply_filters('wppm_get_select_field',true,$task_id,$select_field)) {
              $get_task_field_value = $wpdb->get_var($wpdb->prepare("SELECT $select_field FROM {$wpdb->prefix}wppm_task WHERE id = %d", $task_id));
              $task_field_value = $get_task_field_value ? $get_task_field_value : '';
            }
            return stripslashes($task_field_value);
        }

        public static function get_project_fields($proj_id,$select_field){
            global $wpdb;
            $proj_id = absint($proj_id);
            $project_field_value = '';
            $allowed_fields = array(
                'id',
                'created_by',
                'project_name',
                'description',
                'start_date',
			    'end_date',
			    'status',
			    'cat_id',
			    'users',
                'date_created',    
                'project_auth_code'
            );

            // Validate column name
            if ( ! in_array( $select_field, $allowed_fields, true ) ) {
                return '';
            }
            if (apply_filters('wppm_get_select_proj_field',true,$proj_id,$select_field)) {
              $get_project_field_value = $wpdb->get_var($wpdb->prepare("SELECT $select_field FROM {$wpdb->prefix}wppm_project WHERE id = %d", $proj_id));
              $project_field_value = $get_project_field_value ? $get_project_field_value : '';
            }
            return stripslashes($project_field_value);
        }

        public function get_task($task_id){
            global $wpdb;
            $task_data = array();
            $task_id = absint($task_id);
            $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task WHERE id = %d", $task_id));
            if( $task ){
                $task_data = json_decode(wp_json_encode($task), true);
            }
            return $task_data;
        }

        public function get_checklist($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            $checklist_data = array();
            $checklist = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist WHERE task_id = %d", $task_id));
            if( $checklist ){
                $checklist_data = json_decode(wp_json_encode($checklist), true);
            }
            return $checklist_data;
        }

        public function get_checklist_items($checklist_id){
            global $wpdb;
            $checklist_items_data = array();
            $checklist_id = absint($checklist_id);
            $checklist_items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_checklist_items WHERE checklist_id = %d", $checklist_id));
            if( $checklist_items ){
                $checklist_items_data = json_decode(wp_json_encode($checklist_items), true);
            }
            return $checklist_items_data;
        }

        public function get_subtasks($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            $subtasks_data = array();
            $subtasks = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task WHERE parent_task_id = %d ORDER BY id ASC", $task_id));
            if( $subtasks ){
                $subtasks_data = json_decode(wp_json_encode($subtasks), true);
            }
            return $subtasks_data;
        }

        /**
         * Task assignment suggestions: project members matching $term, most frequently
         * assigned (number of tasks in this project they are assigned to) first,
         * then by display name.
         */
        public function get_task_assign_user_suggestions($project_id, $member_ids, $term = '', $limit = 5){
            global $wpdb;
            $project_id = absint($project_id);
            $member_ids = array_values(array_unique(array_filter(array_map('absint', (array) $member_ids))));
            if(empty($member_ids)){
                return array();
            }
            $args = array('include' => $member_ids);
            if($term !== ''){
                $args['search'] = '*'.$term.'*';
            }
            $users = get_users($args);
            if(empty($users)){
                return array();
            }
            $counts = array();
            if($project_id){
                $select = array();
                $params = array();
                foreach($users as $user){
                    $select[] = 'SUM(FIND_IN_SET(%d, users) > 0)';
                    $params[] = $user->ID;
                }
                $params[] = $project_id;
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
                $row = $wpdb->get_row($wpdb->prepare("SELECT ".implode(',', $select)." FROM {$wpdb->prefix}wppm_task WHERE project = %d", $params), ARRAY_N);
                foreach($users as $i => $user){
                    $counts[$user->ID] = isset($row[$i]) ? (int) $row[$i] : 0;
                }
            }
            usort($users, function($a, $b) use ($counts){
                $ca = isset($counts[$a->ID]) ? $counts[$a->ID] : 0;
                $cb = isset($counts[$b->ID]) ? $counts[$b->ID] : 0;
                if($ca !== $cb){
                    return $cb - $ca;
                }
                return strcasecmp($a->display_name, $b->display_name);
            });
            // Add-ons may show more (e.g. BuddyPress: the whole group inside a group page).
            $limit = apply_filters('wppm_assign_user_suggestion_limit', $limit, $project_id, $term);
            return array_slice($users, 0, absint($limit));
        }

        public function get_subtask_progress($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            $completed_status_id = 4;
            $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE parent_task_id = %d", $task_id));
            $completed = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE parent_task_id = %d AND status = %d", $task_id, $completed_status_id));
            return array('total'=>$total,'completed'=>$completed);
        }

        // Deletes a task along with its subtasks (and each one's checklists/comments/attachments).
        public static function delete_task_and_children($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            // Task (and its comments, checklists, meta) still exist here.
            do_action('wppm_before_delete_task', $task_id);
            $child_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wppm_task WHERE parent_task_id = %d", $task_id));
            foreach($child_ids as $child_id){
                self::delete_task_and_children($child_id);
            }
            $thread_attachment_ids = $wpdb->get_results($wpdb->prepare("SELECT attachment_ids FROM {$wpdb->prefix}wppm_task_comment WHERE task_id = %d", $task_id));
            if(!empty($thread_attachment_ids)){
                foreach ($thread_attachment_ids as $thread_attachment_id){
                    $attachment_ids_temp = array();
                    if($thread_attachment_id->attachment_ids){
                        $attachment_ids_temp = explode(',', $thread_attachment_id->attachment_ids);
                    }
                    foreach ($attachment_ids_temp as $attachment_id){
                        $attachment_id = absint($attachment_id);
                        $result = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_attachments WHERE id = %d", $attachment_id));
                        if(!empty($result)){
                            $attach_result = $wpdb->get_results($wpdb->prepare("SELECT file_path FROM {$wpdb->prefix}wppm_attachments WHERE file_path = %s", $result->file_path));
                            if(file_exists($result->file_path) && count($attach_result) < 2){
                                wp_delete_file($result->file_path);
                            }
                            $wpdb->delete($wpdb->prefix.'wppm_attachments', array('id' => $attachment_id));
                        }
                    }
                }
            }
            $checklists = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$wpdb->prefix}wppm_checklist WHERE task_id = %d", $task_id));
            if(!empty($checklists)){
                foreach($checklists as $checklist){
                    $checklist_id = absint($checklist->id);
                    $wpdb->delete($wpdb->prefix.'wppm_checklist_items', array('checklist_id'=>$checklist_id));
                    $wpdb->delete($wpdb->prefix.'wppm_checklist', array('id'=>$checklist_id));
                }
            }
            $wpdb->delete($wpdb->prefix.'wppm_task', array('id'=>$task_id));
            $wpdb->delete($wpdb->prefix.'wppm_task_meta', array('task_id'=>$task_id));
            $wpdb->delete($wpdb->prefix.'wppm_task_comment', array('task_id'=>$task_id));
            $wpdb->delete($wpdb->prefix.'wppm_task_comment_meta', array('task_id'=>$task_id));
            do_action('wppm_after_delete_task', $task_id);
        }

        public function get_project($project_id){
            global $wpdb;
            $project_data = array();
            $project_id = absint($project_id);
            $project = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project WHERE id = %d", $project_id));
            if( $project ){
                $project_data = json_decode(wp_json_encode($project), true);
            }
            return $project_data;
        }

        public function get_attachment($attachment_id){
            global $wpdb;
            $attachment_data = array();
            $attachment_id = absint($attachment_id);
            $attachment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_attachments WHERE id = %d", $attachment_id));
            if( $attachment ){
                $attachment_data = json_decode(wp_json_encode($attachment), true);
            }
            return $attachment_data;
        }

        public function has_permission($permission, $task_id){
            global $current_user,$wppmfunction,$wpdb;
            $task_id = absint($task_id);
            $wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
            $wppm_edit_tasks_permission = get_option('wppm_default_edit_tasks_permission');
            $wppm_allow_coworkers_add_checklist = get_option('wppm_allow_coworkers_add_checklist');
            $wppm_allow_coworkers_create_task = get_option('wppm_allow_coworkers_create_task');
            $wppm_allow_coworkers_change_status = get_option('wppm_allow_coworkers_change_status');
            $wppm_allow_coworkers_assign_users = get_option('wppm_allow_coworkers_assign_users');
            if(empty($comment_id)){
                $comment_id = 0;
            }
            $comment_id = absint($comment_id);
            $task_data = $wppmfunction->get_task($task_id);
            $task_comment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_comment WHERE task_id = %d AND id = %d", $task_id, $comment_id));
            
            if(!empty($task_data['project'])){
                $project_id = $task_data['project'];
                $project_id = absint($project_id);
                $project_data = $wppmfunction->get_project($project_id);
                $cu_user_id = absint($current_user->ID);
                $project_user_role = $wpdb->get_var($wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $project_id, $cu_user_id));
                $project_users = $wpdb->get_var($wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d", $project_id));
                $project_users_arr = explode(',',(string)$project_users);
            }
            $response = false;
            $flag = false;
            if(!empty($task_data)){
                $co_worker = $task_data['users'];
                $co_worker_array = explode(",",(string)$co_worker);
            }
            if((!empty($project_user_role)) && ($project_user_role == 1) && in_array($current_user->ID,$project_users_arr)){
                $flag= true;
            }
            if($wppm_current_user_capability=='wppm_admin'){
                $flag = true;
            }
            if(!empty($project_data) && $project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager'){
                $flag = true;
            }
            if($current_user->has_cap('manage_options')){
                $flag = true;
            }
            if(!empty($project_id)){
                $project_id = absint($project_id);
                $public_proj_meta = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta where project_id= %d AND meta_key='public_project'", $project_id));
            }else{
                $public_proj_meta ="";
            }
            switch ($permission) {
                case 'change_status':
                case 'view_task':
                case 'add_task_comment':
                    ((!empty($co_worker_array)) && (in_array($current_user->ID,$co_worker_array )) )|| ($current_user->ID == $task_data['created_by']) ||  $public_proj_meta==1 || ($flag==true) || $current_user->has_cap('manage_options') ? $response = true: $response = false;
                    break;
                case 'change_task_details':
                    (($flag==true) || ($current_user->ID == $task_data['created_by']) || $wppm_edit_tasks_permission == 1) ? $response = true: $response = false;
                    break;
                case 'add_new_task':
                    (($flag==true) || $wppm_allow_coworkers_create_task == 1) ? $response = true: $response = false;
                    break;
                case 'add_checklist':
                    (($flag==true) || $wppm_allow_coworkers_add_checklist == 1) ? $response = true: $response = false;
                    break;
                case 'change_task_status':
                    (($flag==true) || $wppm_allow_coworkers_change_status == 1) ? $response = true: $response = false;
                    break;
                case 'delete_task':
                case 'clone_task':
                    (($flag==true) || ($current_user->ID == $task_data['created_by'])) ? $response = true: $response = false;
                    break;
                case 'assign_task_users':
                    (($flag==true) || $wppm_allow_coworkers_assign_users == 1) ? $response = true: $response = false;
                    break;
                case 'change_raised_by':
                case 'edit_checklist':
                case 'delete_checklist':
                    (($flag==true) ? $response = true: $response = false);
                    break;   
            }
            return apply_filters( 'wppm_has_permission', $response, $task_id, $permission );
        }

        public function has_comment_permission($permission, $task_id,$comment_id){
            global $current_user,$wppmfunction,$wpdb;
            $task_id = absint($task_id);
            $comment_id = absint($comment_id);
            $wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
            if(empty($comment_id)){
                $comment_id = 0;
            }
            $task_data = $wppmfunction->get_task($task_id);
            $project_user = array();
            $task_comment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_comment WHERE task_id = %d AND id = %d", $task_id, $comment_id));
            
            if(isset($task_data['project'])){
                $project_id = $task_data['project'];
                $project_id = absint($project_id);
                $cu_id = absint($current_user->ID);
                $project_data = $wppmfunction->get_project($project_id);
                $project_user = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $project_id, $cu_id));
                $project_users = $wpdb->get_var($wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d", $project_id));
                $project_users_arr = explode(',',(string)$project_users);
            }
            $response = false;
            $flag = false;
            if(!empty($task_data)){
                $co_worker = $task_data['users'];
                $co_worker_array = explode(",",(string)$co_worker);
            }
            if((!empty($project_user)) && ($project_user->role_id == 1) && in_array($current_user->ID,$project_users_arr)){
                $flag= true;
            }
            if($wppm_current_user_capability=='wppm_admin'){
                $flag = true;
            }

            if(!empty($project_data) && $project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager'){
                $flag = true;
            }

            switch ($permission) {
                case 'delete_task_thread':
                case 'edit_task_comment':
                (($flag==true) || ($current_user->ID == $task_comment->created_by)) ? $response = true: $response = false;
                break;
            }
            return apply_filters( 'wppm_has_comment_permission', $response, $task_id, $comment_id, $permission );
        }

        public function has_proj_comment_permission($permission, $proj_id,$comment_id){
            global $current_user,$wppmfunction,$wpdb;
            $wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
            $proj_id = absint($proj_id);
            $comment_id = absint($comment_id);
            $cu_id = absint($current_user->ID);
            if(empty($comment_id)){
                $comment_id = 0;
            }
            $project_user = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $proj_id, $cu_id));
            $project_users = $wpdb->get_var($wpdb->prepare("SELECT users FROM {$wpdb->prefix}wppm_project WHERE id = %d", $proj_id));
            $project_users_arr = explode(',',(string)$project_users);
            $proj_comment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_comment WHERE proj_id = %d AND id = %d", $proj_id, $comment_id));
            $response = false;
            $flag = false;
            $project_data = $wppmfunction->get_project($proj_id);
            if((!empty($project_user)) && ($project_user->role_id == 1) && in_array($current_user->ID,$project_users_arr)){
                $flag= true;
            }
            if($wppm_current_user_capability=='wppm_admin'){
                $flag = true;
            }
            if(!empty($project_data) && $project_data['created_by']==$current_user->ID && $wppm_current_user_capability=='wppm_manager'){
                $flag = true;
            }
            switch ($permission) {
                case 'delete_proj_thread':
                case 'edit_proj_comment':
                (($flag==true) || ($current_user->ID == $proj_comment->created_by)) ? $response = true: $response = false;
                break;
            }
            return apply_filters( 'wppm_has_proj_comment_permission', $response, $proj_id, $comment_id, $permission );
        }

        /**
         * Modern light table header for the Task List, Project List and Project > Tasks.
         *
         * - New installs (and Appearance > Reset) store #f8fafc / #64748b.
         * - Sites that never saved this list's Appearance settings and still have the old
         *   defaults (#304FFE / white) get the modern colors, swapped in $settings before
         *   rendering (nothing is written to the database).
         * - Once an admin saves Appearance for that list ("<option>-saved" flag, set in
         *   wppm_set_ap_task_list.php / wppm_set_ap_proj_list.php), the stored colors are
         *   always used exactly as saved, including #304FFE.
         *
         * $option: 'wppm-ap-task-list' or 'wppm-ap-project-list'.
         * Returns true when the modern header colors are shown (adds 'wppm-modern-thead',
         * which tints the white sort arrows so they stay visible).
         */
        public function wppm_apply_modern_list_header( &$settings, $option = 'wppm-ap-task-list' ){
            if ( ! is_array( $settings ) ) {
                $settings = array();
            }
            $bg   = strtolower( trim( (string) ( $settings['list-header-background-color'] ?? '' ) ) );
            $text = strtolower( trim( (string) ( $settings['list-header-text-color'] ?? '' ) ) );
            $is_modern = ( $bg === '#f8fafc' && $text === '#64748b' );
            $swap      = false;
            if ( ! $is_modern && ! get_option( $option . '-saved' ) ) {
                $swap = in_array( $bg, array( '', '#304ffe' ), true ) && in_array( $text, array( '', '#fff', '#ffffff', 'white' ), true );
            }
            $swap = (bool) apply_filters( 'wppm_use_modern_list_header', $swap, $settings, $option );
            if ( $swap ) {
                $settings['list-header-background-color'] = '#f8fafc';
                $settings['list-header-text-color']       = '#64748b';
            }
            $this->wppm_apply_modern_list_buttons( $settings, $option );
            return $is_modern || $swap;
        }

        /**
         * Same rule for the list header buttons (Add New on the Task List / Project List):
         * the old defaults #0052CC / hover #0065ff / white become the modern indigo
         * #4f46e5 / hover #4338ca / white, unless an admin has saved this list's
         * Appearance settings, in which case the stored colors are used as saved.
         */
        public function wppm_apply_modern_list_buttons( &$settings, $option = 'wppm-ap-task-list' ){
            if ( ! is_array( $settings ) ) {
                $settings = array();
            }
            if ( get_option( $option . '-saved' ) ) {
                return false;
            }
            $bg    = strtolower( trim( (string) ( $settings['list-header-button-background-color'] ?? '' ) ) );
            $hover = strtolower( trim( (string) ( $settings['list-header-button-hover-color'] ?? '' ) ) );
            $text  = strtolower( trim( (string) ( $settings['list-header-button-text-color'] ?? '' ) ) );
            $swap  = in_array( $bg, array( '', '#0052cc' ), true )
                && in_array( $hover, array( '', '#0065ff' ), true )
                && in_array( $text, array( '', '#fff', '#ffffff', 'white' ), true );
            $swap  = (bool) apply_filters( 'wppm_use_modern_list_buttons', $swap, $settings, $option );
            if ( $swap ) {
                $settings['list-header-button-background-color'] = '#4f46e5';
                $settings['list-header-button-hover-color']      = '#4338ca';
                $settings['list-header-button-text-color']       = '#ffffff';
            }
            return $swap;
        }

        /**
         * List rows: the old default zebra stripes (odd #fff, even #F2F2F2, hover #F5F5F5) become
         * plain white rows with a soft indigo hover, unless an admin has saved this list's
         * Appearance settings, in which case the stored colors are used as saved. Text colors stay.
         */
        public function wppm_apply_modern_list_rows( &$settings, $option = 'wppm-ap-project-list' ){
            if ( ! is_array( $settings ) || get_option( $option . '-saved' ) ) {
                return false;
            }
            $odd   = strtolower( trim( (string) ( $settings['list-item-odd-background-color'] ?? '' ) ) );
            $even  = strtolower( trim( (string) ( $settings['list-item-even-background-color'] ?? '' ) ) );
            $hover = strtolower( trim( (string) ( $settings['list-item-hover-background-color'] ?? '' ) ) );
            $swap  = in_array( $odd, array( '', '#fff', '#ffffff', 'white' ), true )
                && in_array( $even, array( '', '#f2f2f2' ), true )
                && in_array( $hover, array( '', '#f5f5f5' ), true );
            $swap  = (bool) apply_filters( 'wppm_use_modern_list_rows', $swap, $settings, $option );
            if ( $swap ) {
                $settings['list-item-odd-background-color']   = '#ffffff';
                $settings['list-item-even-background-color']  = '#ffffff';
                $settings['list-item-hover-background-color'] = '#f8faff';
            }
            return $swap;
        }
        /**
         * Open project header buttons (Settings > Appearance > Individual Project, "menu button").
         * Modern button hierarchy (primary Add New, outline secondary, red Delete) is used while
         * the colors are the modern defaults (#4f46e5 / #4338ca / white) or the old untouched
         * defaults (#0052CC / #0065ff / white, swapped to the modern ones in $settings).
         * Once an admin saves Individual Project Appearance, the stored colors are used as saved.
         * Returns true when the modern hierarchy applies (adds 'wppm-op-actions--modern').
         */
        public function wppm_apply_modern_op_buttons( &$settings ){
            if ( ! is_array( $settings ) ) {
                $settings = array();
            }
            $white = array( '', '#fff', '#ffffff', 'white' );
            $bg    = strtolower( trim( (string) ( $settings['menu-button-bg-color'] ?? '' ) ) );
            $hover = strtolower( trim( (string) ( $settings['menu-button-hover-color'] ?? '' ) ) );
            $text  = strtolower( trim( (string) ( $settings['menu-button-text-color'] ?? '' ) ) );
            $is_modern = ( $bg === '#4f46e5' && $hover === '#4338ca' && in_array( $text, $white, true ) );
            if ( ! $is_modern && ! get_option( 'wppm-ap-individual-project-saved' )
                && in_array( $bg, array( '', '#0052cc' ), true ) && in_array( $hover, array( '', '#0065ff' ), true ) && in_array( $text, $white, true ) ) {
                $settings['menu-button-bg-color']    = '#4f46e5';
                $settings['menu-button-hover-color'] = '#4338ca';
                $settings['menu-button-text-color']  = '#ffffff';
                $is_modern = true;
            }
            return (bool) apply_filters( 'wppm_use_modern_op_buttons', $is_modern, $settings );
        }
        /**
         * Settings pages colors (Settings > Appearance > Settings: active tab, Add New and
         * Save Changes buttons), hooked on the 'option_wppm-ap-settings' filter.
         * Same rule as the list header: a site that never saved these colors and still has
         * every old default (#0052CC tab / Add New, #306EFF Save) gets the modern indigo
         * colors when the option is read (nothing is written to the database).
         * Once an admin saves them ('wppm-ap-settings-saved', set in wppm_set_ap_settings.php),
         * or if any color differs from the old defaults, the stored colors are used as is.
         */
        public static function wppm_modern_ap_settings( $settings ){
            if ( ! is_array( $settings ) || get_option( 'wppm-ap-settings-saved' ) ) {
                return $settings;
            }
            $white    = array( '', '#fff', '#ffffff', 'white' );
            $defaults = array(
                'tab-background-color'           => array( '', '#0052cc' ),
                'tab-text-color'                 => $white,
                'add-new-button-bg-color'        => array( '', '#0052cc' ),
                'add-new-button-text-color'      => $white,
                'add-new-button-hover-color'     => array( '', '#0065ff' ),
                'save-changes-button-bg-color'   => array( '', '#306eff' ),
                'save-changes-button-text-color' => $white,
            );
            $swap = true;
            foreach ( $defaults as $key => $old_values ) {
                if ( ! in_array( strtolower( trim( (string) ( $settings[ $key ] ?? '' ) ) ), $old_values, true ) ) {
                    $swap = false;
                    break;
                }
            }
            if ( ! apply_filters( 'wppm_use_modern_settings_colors', $swap, $settings ) ) {
                return $settings;
            }
            return array_merge( $settings, self::wppm_modern_ap_settings_defaults() );
        }
        /**
         * Modern Settings pages colors: new installs and Appearance > Settings > Reset.
         */
        public static function wppm_modern_ap_settings_defaults(){
            return array(
                'tab-background-color'           => '#eef2ff',
                'tab-text-color'                 => '#4338ca',
                'add-new-button-bg-color'        => '#4f46e5',
                'add-new-button-text-color'      => '#ffffff',
                'add-new-button-hover-color'     => '#4338ca',
                'save-changes-button-bg-color'   => '#4f46e5',
                'save-changes-button-text-color' => '#ffffff',
            );
        }

        public function has_project_permission($permission,$project_id){
            global $current_user,$wppmfunction,$wpdb ;
            $project_data = $wppmfunction->get_project($project_id);
            $project_id = absint($project_id);
            $cu_id = absint($current_user->ID);
            // Same row as $project_data, so reuse it instead of querying the project again.
            $project_users_arr = explode(',',(string)( !empty($project_data) ? $project_data['users'] : '' ));
            $wppm_current_user_capability = get_user_meta( $current_user->ID, 'wppm_capability', true );
            if(!empty($project_data)){
                $co_worker = $project_data['users'];
                $co_worker_array = explode(",",(string)$co_worker);
            }
            // Only load what the requested permission actually checks.
            $project_user = null;
            if( in_array($permission, array('change_project_status','assign_project_users','change_project_raised_by','change_project_details','delete_project'), true) ){
                $project_user = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $project_id, $cu_id));
            }
            $public_proj_meta = "";
            if( $permission === 'add_proj_comment' && !empty($project_id) ){
                $public_proj_meta = $wpdb->get_var( $wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta where project_id= %d AND meta_key='public_project'", $project_id));
            }

            switch ($permission) {
                case 'view_project':
                ((!empty($co_worker_array)) && (in_array($current_user->ID,$co_worker_array )) )? $response = true: $response = false;
                  break;
                case 'add_proj_comment':
                    ( ((!empty($co_worker_array)) && (in_array($current_user->ID,$co_worker_array )) ) || ( $public_proj_meta == '1') || $current_user->has_cap('manage_options')|| $wppm_current_user_capability == 'wppm_admin' || $wppm_current_user_capability == 'wppm_manager')? $response = true: $response = false;
                  break;
                case 'change_project_status':
                case 'assign_project_users':
                case 'change_project_raised_by':
                case 'change_project_details':
                case 'delete_project':
                    $flag = false;
                    if( (!empty($project_user)) && ($project_user->role_id == 1) && in_array($current_user->ID,$project_users_arr)){
                        $flag = true;
                    }
                    
                    (((!empty($co_worker_array)) && (in_array($current_user->ID,$co_worker_array) && $flag==true) || $wppm_current_user_capability == 'wppm_admin')) ? $response = true: $response = false;
                    break;
            }
            return apply_filters( 'wppm_has_project_permission', $response, $project_id, $permission );
        }

        public function change_status($task_id, $status_id){
            global $wpdb,$wppmfunction;
            $task_data = $wppmfunction->get_task($task_id);
            $prev_status = $task_data['status'];
            $values=array(
                'status'=>esc_sql($status_id)
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>esc_sql($task_id)));
            $old_task_status_meta = $wppmfunction->get_task_meta($task_id,'old_task_status',true);
            if(!empty($old_task_status_meta)){
                $wppmfunction->delete_task_meta($task_id,'old_task_status');
            }
            $wppmfunction->add_task_meta($task_id,'old_task_status',$prev_status);
            
            do_action('wppm_set_change_task_status', $task_id, $status_id, $prev_status);
            do_action('wppm_task_updated', absint($task_id), 'status', absint($status_id));
        }

        public function change_raised_by($task_id, $user_id){
            global $wpdb;
            $values=array(
                'created_by'=>absint($user_id)
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'created_by', absint($user_id));
        }

        /**
         * After users leave a project: unassign them from every task of that project and drop
         * their project role rows. Each task is rewritten once with all removed users taken out,
         * so removing several users at a time cannot put an earlier one back.
         */
        public function remove_users_from_project($proj_id, $removed_ids){
            global $wpdb;
            $proj_id     = absint($proj_id);
            $removed_ids = array_values( array_filter( array_map( 'absint', (array) $removed_ids ) ) );
            if ( ! $proj_id || ! $removed_ids ) {
                return;
            }
            $tasks = $wpdb->get_results( $wpdb->prepare( "SELECT id, users FROM {$wpdb->prefix}wppm_task WHERE project = %d AND users != ''", $proj_id ) );
            foreach ( (array) $tasks as $task ) {
                $old  = array_filter( array_map( 'trim', explode( ',', (string) $task->users ) ), 'strlen' );
                $keep = array();
                foreach ( $old as $uid ) {
                    if ( ! in_array( absint( $uid ), $removed_ids, true ) ) {
                        $keep[] = $uid;
                    }
                }
                if ( count( $keep ) !== count( $old ) ) {
                    $wpdb->update( $wpdb->prefix.'wppm_task', array( 'users' => implode( ',', $keep ) ), array( 'id' => absint( $task->id ) ) );
                }
            }
            $placeholders = implode( ',', array_fill( 0, count( $removed_ids ), '%d' ) );
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id IN ($placeholders)", array_merge( array( $proj_id ), $removed_ids ) ) );
            do_action( 'wppm_after_remove_users_from_project', $proj_id, $removed_ids );
        }

        /**
         * Users who can be a task's creator: members of the task's project plus the
         * project's creator. Returns null when the task has no project (anyone allowed).
         */
        public function get_task_project_member_ids($task_id){
            global $wpdb;
            $project = $wpdb->get_row( $wpdb->prepare(
                "SELECT Project.id, Project.users, Project.created_by
                 FROM {$wpdb->prefix}wppm_task AS Task
                 INNER JOIN {$wpdb->prefix}wppm_project AS Project ON Project.id = Task.project
                 WHERE Task.id = %d", absint($task_id) ) );
            if ( empty( $project ) ) {
                return null;
            }
            $ids = array_map( 'absint', explode( ',', (string) $project->users ) );
            $ids[] = absint( $project->created_by );
            $ids = array_values( array_unique( array_filter( $ids ) ) );
            return apply_filters( 'wppm_task_project_member_ids', $ids, absint($task_id), absint($project->id) );
        }

        public function change_task_label($task_id, $task_label){
            global $wpdb;
            $values=array(
                'task_name'=>stripslashes($task_label)
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'task_name', $values['task_name']);
        }

        public function change_task_project_label($task_id, $project_label){
            global $wpdb;
            $values=array(
                'project'=>absint($project_label)
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'project', absint($project_label));
        }

        public function change_start_date($task_id, $task_start_date){
            global $wpdb;
            $values=array(
                'start_date'=>$task_start_date
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'start_date', $task_start_date);
        }

        public function change_end_date($task_id, $task_end_date){
            global $wpdb;
            $values=array(
                'end_date'=>$task_end_date
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'end_date', $task_end_date);
        }

        public function change_priority($task_id, $task_priority){
            global $wpdb;
            $values=array(
                'priority'=>absint($task_priority)
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'priority', absint($task_priority));
        }

        public function change_description($task_id, $task_description){
            global $wpdb;
            $task_description = !empty($task_description) ? wp_kses_post($task_description) : '';
            $values=array(
                'description'=>$task_description
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'description', $task_description);
        }

        public function change_project($task_id,$proj_id){
            global $wpdb,$wppmfunction;
            $task_data = $wppmfunction->get_task($task_id);
            $old_proj = $task_data['project'];
            $old_proj = absint( $old_proj);
            $proj_id = absint( $proj_id);
            $project_data = $wppmfunction->get_project($proj_id);
            $task_assign_users = $task_data['users'];
            $tusers_array = array();
            if(!empty($task_data['users'])){
                $task_users_array = explode(",",(string)$task_assign_users);
            }
            if(!empty($project_data['users'])){
                $project_users = explode(",",(string)$project_data['users']);
            }
            if(!empty($project_users)){
                if(!empty($task_users_array)){
                    foreach($task_users_array as $tuser){
                        if(!in_array($tuser,$project_users)){
                            $wpdb->delete( $wpdb->prefix.'wppm_project_users', array( 'proj_id' => "$proj_id",'user_id'=>"$tuser") );
                        }
                        elseif(in_array($tuser,$project_users)){
                            $tusers_array[] = $tuser; 
                            $tuser = absint($tuser);
                            $sql = $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $old_proj, $tuser);
                            $old_proj_user_role =  $wpdb->get_var( $sql );
                            $sql = $wpdb->prepare("SELECT role_id FROM {$wpdb->prefix}wppm_project_users WHERE proj_id = %d AND user_id = %d", $proj_id, $tuser);
                            $proj_users_role =  $wpdb->get_var( $sql );
                            if(!empty( $old_proj_user_role) && $old_proj_user_role!=$proj_users_role){
                                $value=array(
                                    'role_id'=>absint($proj_users_role)
                                );
                                $wpdb->update($wpdb->prefix.'wppm_project_users', $value, array('proj_id'=>"$proj_id", 'user_id'=>"$tuser"));
                            }
                        }
                    }
                }  
            }
            // Keep every remaining assignee (absint() on the joined "3,5,9" string kept only the first).
            $tusers = implode(",", array_filter(array_map('absint', $tusers_array)));
            $values=array(
                'project'=>absint($proj_id),
                'users'=>$tusers
            );
            $wpdb->update($wpdb->prefix.'wppm_task', $values, array('id'=>absint($task_id)));
            do_action('wppm_task_updated', absint($task_id), 'project', $proj_id);
        }

        public function get_task_comment($comment_id){
            global $wpdb;
            $task_comment_data = array();
            $comment_id = absint($comment_id);
            $task_comment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_comment WHERE id=%d", $comment_id));
            if( $task_comment ){
                $task_comment_data = json_decode(wp_json_encode($task_comment), true);
            }
            return $task_comment_data;
        }

        public function get_proj_comment($comment_id){
            global $wpdb;
            $project_comment_data = array();
            $comment_id = absint($comment_id);
            $project_comment = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_comment WHERE id=%d", $comment_id));
            if( $project_comment ){
                $project_comment_data = json_decode(wp_json_encode($project_comment), true);
            }
            return $project_comment_data;
        }

        public function change_task_comment($comment_id,$comment_body){
            global $wpdb;
            $comment_id = absint($comment_id);
            $comment_body = !empty($comment_body) ? wp_kses_post($comment_body) : '';
            $values=array(
                'body'=>$comment_body
            );
            $wpdb->update($wpdb->prefix.'wppm_task_comment', $values, array('id'=>"$comment_id"));
        }

        public function change_proj_comment($comment_id,$comment_body){
            global $wpdb;
            $comment_id = absint($comment_id);
            $comment_body = !empty($comment_body) ? wp_kses_post($comment_body) : '';
            $values=array(
                'body'=>$comment_body
            );
            $wpdb->update($wpdb->prefix.'wppm_project_comment', $values, array('id'=>"$comment_id"));
        }

        /**
         * Attachment changes saved from the Edit Thread dialog (wppm_thread_edit_attachments.php).
         * $type: 'task' or 'project'; $parent_id: the task / project id (passed to the hooks).
         * Removed files go the same way as the comment's inline remove button
         * (wppm_thread_attachment_remove.php / wppm_proj_thread_attachment_remove.php): the file
         * is deleted unless another attachment row uses it, the row is deleted and the same filter
         * runs. Only ids that belong to this comment are removed. New files must be uploads not yet
         * used by any comment (is_active = 0); they are activated and appended.
         * Returns true when the comment's attachments changed.
         */
        public function wppm_edit_comment_attachments( $type, $comment_id, $parent_id, $remove_ids, $add_ids ){
            global $wpdb;
            $table      = ( $type === 'project' ) ? $wpdb->prefix.'wppm_project_comment' : $wpdb->prefix.'wppm_task_comment';
            $comment_id = absint( $comment_id );
            $parent_id  = absint( $parent_id );
            $remove_ids = array_unique( array_filter( array_map( 'absint', (array) $remove_ids ) ) );
            $add_ids    = array_unique( array_filter( array_map( 'absint', (array) $add_ids ) ) );
            if ( ! $comment_id || ( empty( $remove_ids ) && empty( $add_ids ) ) ) {
                return false;
            }
            // attachment_ids can be NULL / empty for a comment that never had files
            $comment = $wpdb->get_row( $wpdb->prepare( "SELECT attachment_ids FROM {$table} WHERE id = %d", $comment_id ) );
            if ( ! $comment ) {
                return false;
            }
            $ids     = array_values( array_filter( array_map( 'absint', explode( ',', (string) $comment->attachment_ids ) ) ) );
            $changed = false;
            foreach ( $remove_ids as $attachment ) {
                if ( ! in_array( $attachment, $ids, true ) ) {
                    continue;
                }
                $result = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wppm_attachments WHERE id = %d", $attachment ) );
                if ( $result ) {
                    $shared = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_attachments WHERE file_path = %s", $result->file_path ) );
                    if ( $result->file_path && file_exists( $result->file_path ) && $shared < 2 ) {
                        wp_delete_file( $result->file_path );
                    }
                    $wpdb->delete( $wpdb->prefix.'wppm_attachments', array( 'id' => $attachment ) );
                }
                $ids     = array_values( array_diff( $ids, array( $attachment ) ) );
                $changed = true;
                if ( $type === 'project' ) {
                    apply_filters( 'wppm_after_delete_proj_comment_attachment', $attachment, $comment_id, $parent_id );
                } else {
                    apply_filters( 'wppm_after_delete_comment_attachment', $attachment, $comment_id, $parent_id );
                }
            }
            foreach ( $add_ids as $attachment ) {
                if ( in_array( $attachment, $ids, true ) ) {
                    continue;
                }
                $is_active = $wpdb->get_var( $wpdb->prepare( "SELECT is_active FROM {$wpdb->prefix}wppm_attachments WHERE id = %d", $attachment ) );
                if ( $is_active === null || (int) $is_active !== 0 ) {
                    continue;
                }
                $wpdb->update( $wpdb->prefix.'wppm_attachments', array( 'is_active' => 1 ), array( 'id' => $attachment ) );
                $ids[]   = $attachment;
                $changed = true;
            }
            if ( $changed ) {
                $wpdb->update( $table, array( 'attachment_ids' => implode( ',', $ids ) ), array( 'id' => $comment_id ) );
                do_action( 'wppm_after_edit_comment_attachments', $type, $comment_id, $parent_id, $remove_ids, $add_ids );
            }
            return $changed;
        }

        public function change_project_label($project_id,$project_label){
            global $wpdb;
            $project_id = absint($project_id);
            $values=array(
                'project_name'=>esc_sql($project_label)
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>"$project_id"));
            do_action('wppm_project_updated', $project_id, 'project_name', $project_label);
        }

        public function change_project_start_date($project_id, $project_start_date){
            global $wpdb;
            $project_id = absint($project_id);
            $project_start_date = esc_sql($project_start_date);
            $values=array(
                'start_date'=>$project_start_date
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>"$project_id"));
            do_action('wppm_project_updated', $project_id, 'start_date', $project_start_date);
        }

        public function change_project_end_date($project_id, $project_end_date){
            global $wpdb;
            $project_id = absint($project_id);
            $project_end_date = esc_sql($project_end_date);
            $values=array(
                'end_date'=>$project_end_date
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>$project_id));
            do_action('wppm_project_updated', $project_id, 'end_date', $project_end_date);
        }

        public function change_category($project_id, $project_category){
            global $wpdb;
            $project_id = absint($project_id);
            $project_category = absint($project_category);
            $values=array(
                'cat_id'=>$project_category
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>"$project_id"));
            do_action('wppm_project_updated', $project_id, 'cat_id', $project_category);
        }

        public function change_project_description($project_id, $project_description){
            global $wpdb;
            $project_id = absint($project_id);
            $project_description = (string) ( $project_description ?? '' );
            $values = array(
                'description' => wp_kses_post( $project_description )
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>"$project_id"));
            do_action('wppm_project_updated', $project_id, 'description', $values['description']);
        }

        public function change_project_status($project_id,$status_id){
            global $wpdb,$wppmfunction,$current_user;
            $change_status_value= array();
            $proj_data = $wppmfunction->get_project($project_id);
            $prev_status = $proj_data['status'];
            $cu_id = absint($current_user->ID);
            $values=array(
                'status'=>absint($status_id)
            );
            $project_id = absint($project_id);
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>$project_id));
            $old_project_status_meta = $wppmfunction->get_project_meta($project_id,'old_project_status',true);
            if(!empty($old_project_status_meta)){
                $wppmfunction->delete_project_meta($project_id,'old_project_status');
            }
            $change_status_value = array('prev_status'=>"$prev_status",'new_status'=>"$status_id");
            $change_status_obj = serialize($change_status_value);
            $log_values = array('proj_id'=>"$project_id",'body'=>$change_status_obj,'attachment_ids'=>"",'create_time'=>wp_date("Y-m-d h:i:sa"),'created_by'=>"$cu_id" );
            $wpdb->insert($wpdb->prefix . 'wppm_project_comment',$log_values);
            $log_id = absint($wpdb->insert_id);
            $proj_log_values = array('proj_id'=>"$project_id",'comment_id'=>"$log_id",'comment_type'=>'change_proj_status');
            $wpdb->insert($wpdb->prefix . 'wppm_project_comment_meta',$proj_log_values);
            $wppmfunction->add_project_meta($project_id,'old_project_status',$prev_status);
            do_action('wppm_set_change_project_status', $project_id, $status_id, $prev_status);
            do_action('wppm_project_updated', $project_id, 'status', absint($status_id));
        }

        public function change_project_raised_by($project_id, $user_id){
            global $wpdb;
            $values=array(
                'created_by'=>absint($user_id)
            );
            $wpdb->update($wpdb->prefix.'wppm_project', $values, array('id'=>"$project_id"));
            do_action('wppm_project_updated', absint($project_id), 'created_by', absint($user_id));
        }

        // Email Notification types
        public function get_email_notification_types(){
            $notification_types = array(
            'new_project'=>esc_html__('New Project','taskbuilder'),
            'new_task'=>esc_html__('New Task','taskbuilder'),
            'change_project_status'       => esc_html__('Change Project Status','taskbuilder'),
            'change_task_status'    => esc_html__('Change Task Status','taskbuilder'),
            'change_project_assign_users' => esc_html__('Change Project Assign Users','taskbuilder'),
            'change_task_assign_users'    => esc_html__('Change Task Assign Users','taskbuilder'),
            'new_discussion'     => esc_html__('New Comment','taskbuilder'),
            'new_proj_discussion'  =>esc_html__('New Project Comment','taskbuilder')
            );
            return apply_filters('wppm_en_types',$notification_types);
        }

        public function check_rtl(){
            $rtl_locale = array('ar','ary','ckb','haz','he_IL','fa_IR','ps','ur','ug_CN');
            if(in_array(get_locale(),$rtl_locale)){
              return 'rtl';
            }else{
              return 'ltr';
            } 
        }

        public function add_project_meta($proj_id,$meta_key,$meta_value){
            global $wpdb;
            $wpdb->insert( 
              $wpdb->prefix . 'wppm_project_meta', 
              array(
                'project_id' =>$proj_id,
                'meta_key' => $meta_key,
                'meta_value' =>$meta_value
            ));
        }

        public function add_task_meta($task_id,$meta_key,$meta_value){
            global $wpdb;
            $wpdb->insert( 
              $wpdb->prefix . 'wppm_task_meta', 
              array(
                'task_id' => $task_id,
                'meta_key' => $meta_key,
                'meta_value' =>$meta_value
            ));
        }

        public function get_project_meta($project_id,$meta_key,$flag = false){
            global $wpdb,$wppmfunction;
            $project_id = absint($project_id);
            $meta_key = esc_sql($meta_key);
            if($flag){
                $get_meta = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta WHERE project_id = %d AND meta_key = %s",$project_id,$meta_key));
                $project_meta = isset($get_meta) ? stripslashes($get_meta) : '';
                
            } else {
                $project_meta = array();
                $results = $wpdb->get_results($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_project_meta WHERE project_id = %d AND meta_key = %s",$project_id,$meta_key));
                if( (!empty($results)) ){
                    foreach ($results as $result) {
                        if(!empty($result)){
                            $project_meta[]= stripslashes($result->meta_value);
                        }
                    }
                }
            }
            return $project_meta;
        }

        public function get_task_meta($task_id,$meta_key,$flag = false){
            global $wpdb,$wppmfunction;
            $task_id = absint($task_id);
            $meta_key = esc_sql($meta_key);
            if($flag){
                $get_meta = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_task_meta WHERE task_id = %d AND meta_key = %s",$task_id,$meta_key));
                $task_meta = isset($get_meta) ? stripslashes($get_meta) : '';
                
            } else {
                $task_meta = array();
                $results = $wpdb->get_results($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}wppm_task_meta WHERE task_id = %d AND meta_key = %s",$task_id,$meta_key));
                if( (!empty($results)) ){
                    foreach ($results as $result) {
                        if(!empty($result)){
                            $task_meta[]= stripslashes($result->meta_value);
                        }
                    }
                }
            }
            return $task_meta;
        }

        public function get_previously_assigned_users($project_id){
            global $wpdb,$wppmfunction;
            $prev_assigned_users = $wppmfunction->get_project_meta($project_id,'prev_assigned_users');
            $user_emails = array();
            if(!empty($prev_assigned_users)){
                foreach ($prev_assigned_users as $user) {
                    $userdata = get_userdata($user);
                    $user_emails[] = $userdata->user_email;
                    
                }
            }
            return apply_filters( 'wppm_get_prev_assigned_users_emails', $user_emails ,$project_id);
        }

        public function get_project_creator_email($project_id){
            global $wpdb,$wppmfunction;
            $project_data = $wppmfunction->get_project($project_id,'created_by');
            $userdata = get_userdata($project_data['created_by']);
            if(!empty( $userdata)){
                $proj_creator_email[] = $userdata->user_email;
            }
            return apply_filters( 'wppm_get_project_creator_email', $proj_creator_email ,$project_id);
        }

        public function get_task_creator_email($task_id){
            global $wpdb,$wppmfunction;
            $task_data = $wppmfunction->get_task($task_id,'created_by');
            $userdata = get_userdata($task_data['created_by']);
            if(!empty( $userdata)){
                $task_creator_email[] = $userdata->user_email;
            }
            return apply_filters( 'wppm_get_task_creator_email', $task_creator_email ,$task_id);
        }

        public function get_previously_assigned_task_users($task_id){
            global $wpdb,$wppmfunction;
            $prev_assigned_task_users = $wppmfunction->get_task_meta($task_id,'prev_assigned_task_users');
            $user_emails = array();
            if(!empty($prev_assigned_task_users)){
                foreach ($prev_assigned_task_users as $user) {
                    if(!empty($user)){
                        $userdata = get_userdata($user);
                        $user_emails[] = $userdata->user_email;
                    }
                }
            }
            return apply_filters( 'wppm_get_prev_assigned_task_users_emails', $user_emails ,$task_id);
        }
        /**
         * Update project meta for project
         */
        function update_project_meta($project_id ,$meta_key ,$meta_value){
            global $wpdb;
            $project_id = absint($project_id);
            $meta_key = esc_sql($meta_key);
            $results = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_project_meta WHERE project_id = %d AND meta_key = %s",$project_id,$meta_key));
            $wpdb->update($wpdb->prefix.'wppm_project_meta', $meta_value, array('project_id'=>$project_id,'meta_key' => "$meta_key"));
        }
        
        /**
        * Update task meta for task
        */
        function update_task_meta($task_id ,$meta_key ,$meta_value){
            global $wpdb;
            $task_id = absint($task_id);
            $meta_key = esc_sql($meta_key);
            $results = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}wppm_task_meta WHERE task_id = %d AND meta_key = %s",$task_id,$meta_key));
            $wpdb->update($wpdb->prefix.'wppm_task_meta', $meta_value, array('task_id'=>$task_id,'meta_key' => "$meta_key"));
        }

        function delete_project_meta($project_id  ,$meta_key){
            global $wpdb;
            $project_id = absint($project_id);
            $meta_key = ($meta_key);
            $wpdb->delete( $wpdb->prefix.'wppm_project_meta', array( 'project_id' => "$project_id",'meta_key'=>"$meta_key") );
        }

        function delete_task_meta($task_id ,$meta_key){
            global $wpdb;
            $task_id = absint($task_id);
            $meta_key = ($meta_key);
            $wpdb->delete( $wpdb->prefix.'wppm_task_meta', array( 'task_id' => "$task_id",'meta_key'=>"$meta_key") );
        }

        public function replace_macro($str,$project_id){
            include WPPM_ABSPATH . 'includes/replace_macro.php';
            return $str;
        }

        public function replace_task_macro($str,$task_id){
            include WPPM_ABSPATH . 'includes/replace_task_macro.php';
            return $str;
        }

        public function get_old_project_status_name($id){
            global $wppmfunction, $wpdb;
            $old_project_status = $wppmfunction->get_project_meta($id,'old_project_status',true);
            $old_project_status = absint($old_project_status);
            $status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_project_statuses WHERE id = %d",$old_project_status));
            return $status_name;
        }

        public function get_new_project_status_name($status_id){
            global $wpdb;
            $status_id = absint($status_id);
            $status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_project_statuses WHERE id = %d",$status_id));
            return $status_name;
        }

        public function get_old_task_status_name($task_id){
            global $wppmfunction, $wpdb;
            $old_task_status = $wppmfunction->get_task_meta($task_id,'old_task_status',true);
            $old_task_status = absint($old_task_status);
            $status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d",$old_task_status));
            return $status_name;
        }

        public function get_new_task_status_name($status_id){
            global $wpdb;
            $status_id = absint($status_id);
            $status_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_statuses WHERE id = %d",$status_id));
            return $status_name;
        }

        public function get_project_category_name($cat_id){
            global $wpdb;
            $cat_id = absint($cat_id);
            if(!empty($cat_id)){
                $cat_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_project_categories WHERE id = %d",$cat_id));
            }else{
                $cat_name = ""; 
            }
            return $cat_name;
        }

        public function get_project_assigned_users_names($project_id){
            global $wppmfunction;
            $wppm_project_data = $wppmfunction->get_project($project_id);
            if(!empty($wppm_project_data['users'])){
                $wppm_project_assign_users_array = explode(",", $wppm_project_data['users']);
            }else{
                $wppm_project_assign_users_array = array();
            }
            $users_names = array();
            if(!empty($wppm_project_assign_users_array)){
                foreach ($wppm_project_assign_users_array as $user_id) {
                    if(!empty($user_id)){
                        $userdata = get_userdata( $user_id );
                        if(!empty($userdata)){
                            $users_names[] = $userdata->display_name;
                        }
                    }
                }
            }
            return implode(', ', $users_names);
        }

        public function get_task_assigned_users_names($task_id){
            global $wppmfunction;
            $wppm_task_data = $wppmfunction->get_task($task_id);
            $wppm_task_assign_users_array = explode(",", (string)$wppm_task_data['users']);
            $users_names = array();
            if(!empty($wppm_task_assign_users_array)){
                foreach ($wppm_task_assign_users_array as $user_id) {
                    if(!empty($user_id)){
                        $userdata = get_userdata( $user_id );
                        if(!empty($userdata)){
                            $users_names[] = $userdata->display_name;
                        }
                    }
                }
            }
            return implode(', ', $users_names);
        }

        public function get_project_previously_assigned_users_names($project_id){
            global $wppmfunction;
            $wppm_project_assign_users = $wppmfunction->get_project_meta($project_id,'prev_assigned_users');            
            $users_names = array();
            if(!empty($wppm_project_assign_users)){
                foreach ($wppm_project_assign_users as $user) {
                    if(!empty($user)){
                        $userdata = get_userdata( $user );
                        $users_names[] = $userdata->display_name; 
                    }  
                }
            }
            return implode(', ', $users_names);
        }

        public function get_task_previously_assigned_users_names($task_id){
            global $wppmfunction;
            $wppm_task_assign_users = $wppmfunction->get_task_meta($task_id,'prev_assigned_task_users');            
            $users_names = array();
            if(!empty($wppm_task_assign_users)){
                foreach ($wppm_task_assign_users as $user) {
                    if(!empty($user)){
                        $userdata = get_userdata( $user );
                        $users_names[] = $userdata->display_name;
                    } 
                }
            }
            return implode(', ', $users_names);
        }

        public function get_task_priority_name($priority){
            global $wpdb;
            $priority = absint($priority);
            $priority_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}wppm_task_priorities WHERE id = %d",$priority));
            return $priority_name;
        }

        public function get_last_comment_user_name($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            $task_comment_creator = $wpdb->get_var($wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}wppm_task_comment WHERE (id=(select MAX(id) from {$wpdb->prefix}wppm_task_comment) AND task_id = %d)",$task_id));
            if(!empty($task_comment_creator)){
                $user = get_userdata( $task_comment_creator );
                return $user->display_name;
            }
        }

        public function get_last_comment_body($task_id){
            global $wpdb;
            $task_id = absint($task_id);
            $task_comment = $wpdb->get_var($wpdb->prepare("SELECT body FROM {$wpdb->prefix}wppm_task_comment WHERE (id=(select MAX(id) from {$wpdb->prefix}wppm_task_comment) AND task_id = %d)",$task_id));
            return $task_comment;
        }
        
        public function create_duplicate_task($ptask_id, $project_id,$internal_code_flag=false){
            include WPPM_ABSPATH . 'includes/admin/tasks/open_task/wppm_set_clone_task.php';
        }

        public function get_last_comment_proj_user_name($project_id){
            global $wpdb;
            $project_id = absint($project_id);
            $proj_comment_creator = $wpdb->get_var($wpdb->prepare("SELECT created_by FROM {$wpdb->prefix}wppm_project_comment WHERE (id=(select MAX(id) from {$wpdb->prefix}wppm_project_comment) AND proj_id = %d)",$project_id));
            if(!empty($proj_comment_creator)){
                $user = get_userdata( $proj_comment_creator );
                return $user->display_name;
            }
        }

        public function get_proj_comment_body($project_id){
            global $wpdb;
            $project_id = absint($project_id);
            $proj_comment = $wpdb->get_var($wpdb->prepare("SELECT body FROM {$wpdb->prefix}wppm_project_comment WHERE (id=(select MAX(id) from {$wpdb->prefix}wppm_project_comment) AND proj_id = %d)",$project_id));
            return $proj_comment;
        }

        /**
         * True when the current request belongs to a frontend page (a shortcode page, or an AJAX
         * call made from one), false for wp-admin. Shared list / overview templates are loaded over
         * admin-ajax.php from both, so AJAX requests are told apart by their referring page.
         */
        public static function wppm_is_frontend_request(){
            if ( ! wp_doing_ajax() ) {
                return ! is_admin();
            }
            if ( isset( $_POST['is_frontend'] ) && sanitize_text_field( wp_unslash( $_POST['is_frontend'] ) ) == 1 ) { // phpcs:ignore WordPress.Security.NonceVerification
                return true;
            }
            $referer = (string) wp_get_raw_referer();
            return $referer !== '' && strpos( $referer, admin_url() ) !== 0;
        }

        /**
         * "Dashboard" buttons: the frontend Dashboard page (Settings > Page Settings > Dashboard page)
         * on frontend pages, the admin dashboard in wp-admin (or when no frontend page is set).
         */
        public static function wppm_dashboard_url(){
            if ( self::wppm_is_frontend_request() ) {
                $page_settings = get_option( 'wppm-page-settings' );
                $page_id = ! empty( $page_settings['dashboard-url-page'] ) ? absint( $page_settings['dashboard-url-page'] ) : 0;
                if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
                    return get_permalink( $page_id );
                }
            }
            return admin_url( 'admin.php?page=wppm-dashboard' );
        }

        /**
         * "My Tasks" links: the frontend My Tasks page (Settings > Page Settings > My Tasks page)
         * on frontend pages, wp-admin > My Tasks in wp-admin (or when no frontend page is set).
         * $tab: optional tab (all, today, upcoming, overdue, completed).
         */
        public static function wppm_my_tasks_url( $tab = '' ){
            $url = admin_url( 'admin.php?page=wppm-my-tasks' );
            if ( self::wppm_is_frontend_request() ) {
                $page_settings = get_option( 'wppm-page-settings' );
                $page_id = ! empty( $page_settings['my-tasks-url-page'] ) ? absint( $page_settings['my-tasks-url-page'] ) : 0;
                if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
                    $url = get_permalink( $page_id );
                }
            }
            return $tab !== '' ? add_query_arg( 'tab', sanitize_key( $tab ), $url ) : $url;
        }

        public function get_project_url($project_id, $view){
            global $wpdb,$wppmfunction;
            $project_id = absint($project_id);
			$page_settings = get_option( 'wppm-page-settings' );
			if ( $view == '0' ) {
				$url = admin_url( 'admin.php?page=wppm-projects&section=project-list&id=' . $project_id );
			} else {
                $url = get_permalink( $page_settings['project-url-page'] );
                // The code the open-project screen checks is the one in the project table
                // (get_project_fields( 'project_auth_code' )); the old project meta copy never
                // matched it, so links built from it did not open the project.
                $auth_id  = self::wppm_get_proj_auth_code( $project_id );
                if ( empty( $auth_id ) ) {
                    $auth_id = $wppmfunction->get_project_meta($project_id,'project_auth_code',true);
                }

				$url = add_query_arg(
					array(
						'project-id' => $project_id,
						'auth-code' => $auth_id,

					),
					$url
				);
			}

			return $url;
        }

        public function get_task_url($task_id, $view){
            global $wpdb,$wppmfunction;
            $task_id = absint($task_id);
			$page_settings = get_option( 'wppm-page-settings' );
			if ( $view == '0' || empty( $page_settings['task-url-page'] ) ) {
				$url = admin_url( 'admin.php?page=wppm-tasks&task_id=' . $task_id );
			} else{
				$url = get_permalink( $page_settings['task-url-page'] );
			    $auth_id  = $this->wppm_get_auth_code($task_id);
				$url = add_query_arg(
					array(
						'task-id' => $task_id,
						'auth-code' => $auth_id,
					),
					$url
				);

			}

			return $url;
        }

        public function wppm_user_role(){
            $user_role = array(
                'wppm_admin' => array(
                    'label' => esc_html__('WPPM Administrator','taskbuilder'),
                ),
                'wppm_manager' => array(
                    'label' => esc_html__('WPPM Manager','taskbuilder'),
                )
			);
            return $user_role;
        }

        /* ------------------------------------------------------------------
         * Getting started / guidance helpers.
         * They read real capabilities and project membership (never WordPress
         * role names) and repeat the exact rules the screens already use, so the
         * guidance never disagrees with what the forms allow.
         * ------------------------------------------------------------------ */

        /**
         * Can the current user create projects? Same rule as the project list,
         * Add Project form and create handler (incl. the wppm_can_create_project filter).
         */
        public static function wppm_current_user_can_create_project() {
            $user = wp_get_current_user();
            if ( ! $user || ! $user->ID ) {
                return false;
            }
            $cap = get_user_meta( $user->ID, 'wppm_capability', true );
            $can = $user->has_cap( 'manage_options' ) || $cap === 'wppm_manager' || $cap === 'wppm_admin';
            return (bool) apply_filters( 'wppm_can_create_project', $can, $user->ID );
        }

        /** Site or Taskbuilder administrator: sees and manages every project. */
        public static function wppm_current_user_is_tb_admin() {
            $user = wp_get_current_user();
            if ( ! $user || ! $user->ID ) {
                return false;
            }
            return $user->has_cap( 'manage_options' ) || get_user_meta( $user->ID, 'wppm_capability', true ) === 'wppm_admin';
        }

        /**
         * Projects the current user may add tasks to: the same query (and filters)
         * as the project selector of the Add New Task form (wppm_add_new_task.php).
         *
         * @return array Project rows.
         */
        public static function wppm_get_task_projects_for_current_user() {
            global $wpdb;
            $user = wp_get_current_user();
            if ( ! $user || ! $user->ID ) {
                return array();
            }
            $cu_id = absint( $user->ID );
            if ( self::wppm_current_user_is_tb_admin() ) {
                $query = "SELECT * FROM {$wpdb->prefix}wppm_project ORDER BY project_name";
                $where = '';
            } else {
                $query = "SELECT Proj.*
                          FROM {$wpdb->prefix}wppm_project AS Proj
                          Left join {$wpdb->prefix}wppm_project_meta proj_meta ON Proj.id = proj_meta.project_id
                          Left join {$wpdb->prefix}wppm_project_users proj_users ON Proj.id = proj_users.proj_id
                          ";
                if ( get_option( 'wppm_allow_coworkers_create_task' ) != 1 ) {
                    $where = $wpdb->prepare( " where ((FIND_IN_SET(%s,Proj.users) AND proj_users.role_id=1) OR (Proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR (Proj.created_by=%d)) Group by Proj.id ORDER BY Proj.project_name", (string) $cu_id, $cu_id );
                } else {
                    $where = $wpdb->prepare( " where ((FIND_IN_SET(%s,Proj.users)) OR (Proj.id = proj_meta.project_id AND proj_meta.meta_key='public_project' AND proj_meta.meta_value=1) OR (Proj.created_by=%d)) Group by Proj.id ORDER BY Proj.project_name", (string) $cu_id, $cu_id );
                }
            }
            $query = apply_filters( 'wppm_projects_list_in_create_task_query', $query );
            $where = apply_filters( 'wppm_projects_list_in_create_task_query_where', $where );
            return (array) $wpdb->get_results( $query . $where );
        }

        /**
         * Ids of the projects the current user belongs to: member, creator or a
         * public project (administrators: every project). Archived projects are left out.
         *
         * @return int[]
         */
        public static function wppm_get_member_project_ids_for_current_user() {
            global $wpdb;
            $user = wp_get_current_user();
            if ( ! $user || ! $user->ID ) {
                return array();
            }
            $cu_id = absint( $user->ID );
            $not_archived = '(p.is_archived = 0 OR p.is_archived IS NULL)';
            if ( self::wppm_current_user_is_tb_admin() ) {
                $ids = $wpdb->get_col( "SELECT p.id FROM {$wpdb->prefix}wppm_project p WHERE $not_archived" );
            } else {
                $ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT p.id FROM {$wpdb->prefix}wppm_project p
                     LEFT JOIN {$wpdb->prefix}wppm_project_meta pm ON p.id = pm.project_id AND pm.meta_key = 'public_project'
                     WHERE $not_archived AND ( FIND_IN_SET(%s, p.users) OR p.created_by = %d OR pm.meta_value = '1' )",
                    (string) $cu_id, $cu_id
                ) );
            }
            return array_map( 'intval', (array) $ids );
        }

        /**
         * What the current user should do next, from real data only.
         *
         * state:
         *  - no_projects_can_create   No project yet, and the user may create one.
         *  - no_projects_cannot_create The site has no projects, and the user may not create one.
         *  - no_access                Projects exist, but the user belongs to none of them.
         *  - no_tasks                 The user has projects, but there are no tasks in them yet.
         *  - ready                    The user has projects and tasks.
         *
         * steps (only for users who can create projects), each done only when truly met:
         *  project  - the user has a project.
         *  members  - one of the projects they manage has a member other than its creator.
         *  tasks    - one of their projects has a task.
         *  progress - a task in their projects has changed status (or was completed).
         *
         * @return array
         */
        public static function wppm_get_started_state() {
            global $wpdb;
            $can_create      = self::wppm_current_user_can_create_project();
            $is_admin        = self::wppm_current_user_is_tb_admin();
            $member_ids      = self::wppm_get_member_project_ids_for_current_user();
            $task_projects   = self::wppm_get_task_projects_for_current_user();
            $site_projects   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_project" );
            $tasks_in_scope  = 0;
            if ( $member_ids ) {
                $in             = implode( ',', $member_ids ); // integers only
                $tasks_in_scope = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppm_task WHERE project IN ($in)" );
            }

            if ( ! $member_ids ) {
                if ( $can_create ) {
                    $state = 'no_projects_can_create';
                } elseif ( ! $site_projects ) {
                    $state = 'no_projects_cannot_create';
                } else {
                    $state = 'no_access';
                }
            } elseif ( ! $tasks_in_scope ) {
                $state = 'no_tasks';
            } else {
                $state = 'ready';
            }

            $steps = array();
            if ( $can_create ) {
                // Projects whose members this user manages: administrators any project,
                // everyone else the projects they created or manage (project role 1).
                if ( $is_admin ) {
                    $managed = $wpdb->get_results( "SELECT id, users, created_by FROM {$wpdb->prefix}wppm_project LIMIT 500" );
                } else {
                    $managed = $wpdb->get_results( $wpdb->prepare(
                        "SELECT DISTINCT p.id, p.users, p.created_by FROM {$wpdb->prefix}wppm_project p
                         LEFT JOIN {$wpdb->prefix}wppm_project_users pu ON pu.proj_id = p.id AND pu.user_id = %d
                         WHERE p.created_by = %d OR pu.role_id = 1 LIMIT 500",
                        get_current_user_id(), get_current_user_id()
                    ) );
                }
                $has_members  = false;
                $first_project = 0;
                foreach ( (array) $managed as $p ) {
                    if ( ! $first_project ) {
                        $first_project = (int) $p->id;
                    }
                    $others = array_diff( array_filter( array_map( 'intval', explode( ',', (string) $p->users ) ) ), array( (int) $p->created_by ) );
                    if ( $others ) {
                        $has_members = true;
                        break;
                    }
                }
                $progress = false;
                if ( $member_ids ) {
                    $in       = implode( ',', $member_ids );
                    $progress = (bool) $wpdb->get_var(
                        "SELECT 1 FROM {$wpdb->prefix}wppm_task t
                         WHERE t.project IN ($in) AND ( t.status = 4 OR EXISTS (
                            SELECT 1 FROM {$wpdb->prefix}wppm_task_meta m WHERE m.task_id = t.id AND m.meta_key = 'old_task_status'
                         ) ) LIMIT 1"
                    );
                }
                $steps = array(
                    'project'  => ! empty( $member_ids ),
                    'members'  => $has_members,
                    'tasks'    => $tasks_in_scope > 0,
                    'progress' => $progress,
                );
            }

            return apply_filters( 'wppm_get_started_state', array(
                'state'          => $state,
                'can_create'     => $can_create,
                'can_add_tasks'  => ! empty( $task_projects ),
                'project_count'  => count( $member_ids ),
                'task_count'     => $tasks_in_scope,
                'first_project'  => isset( $first_project ) ? $first_project : ( $member_ids ? $member_ids[0] : 0 ),
                'steps'          => $steps,
            ) );
        }

        public static function wppm_toolbar_options_setting() {
			$toolbar = array(
				array(
					'name'  => esc_attr__( 'Bold', 'taskbuilder' ),
					'value' => 'bold',
				),
				array(
					'name'  => esc_attr__( 'Italic', 'taskbuilder' ),
					'value' => 'italic',
				),
				array(
					'name'  => esc_attr__( 'Underline', 'taskbuilder' ),
					'value' => 'underline',
				),
				array(
					'name'  => esc_attr__( 'Blockquote', 'taskbuilder' ),
					'value' => 'blockquote',
				),
				array(
					'name'  => esc_attr__( 'Align', 'taskbuilder' ),
					'value' => 'align',
				),
				array(
					'name'  => esc_attr__( 'Bulleted list', 'taskbuilder' ),
					'value' => 'bullist',
				),
				array(
					'name'  => esc_attr__( 'Numbered list', 'taskbuilder' ),
					'value' => 'numlist',
				),
				array(
					'name'  => esc_attr__( 'Right to left', 'taskbuilder' ),
					'value' => 'rtl',
				),
				array(
					'name'  => esc_attr__( 'Link', 'taskbuilder' ),
					'value' => 'link',
				),
				array(
					'name'  => esc_attr__( 'Image', 'taskbuilder' ),
					'value' => 'wppm_insert_editor_img',
				),
				array(
					'name'  => esc_attr__( 'Text Color', 'taskbuilder' ),
					'value' => 'forecolor',
				),
				array(
					'name'  => esc_attr__( 'Text Background Color', 'taskbuilder' ),
					'value' => 'backcolor',
				),
				array(
					'name'  => esc_attr__( 'Strikethrough', 'taskbuilder' ),
					'value' => 'strikethrough',
				),
			);
			return $toolbar;
		}

        public static function wppm_load_setting_header_html() {
			?>
			<div class="wppm-header" style="padding-left:20px;margin:10px 0 10px 0;display: flex; justify-content: space-between; align-items: center; position: sticky;top: 0;background: #fff;z-index: 9999;width:99%; left: 0; ">
				<div class="wppm-header-title" style="display: flex; align-items: center;">
					<?php /* Brand: app-icon tile (white mark on indigo) + wordmark; links to the Dashboard. Styles in wppm-header-saas.css, inline values are the fallback. */ ?>
					<a class="wppm-hdr-brand" href="<?php echo esc_url( admin_url( 'admin.php?page=wppm-dashboard' ) ); ?>" title="<?php esc_attr_e( 'Taskbuilder Dashboard', 'taskbuilder' ); ?>" style="display:inline-flex;align-items:center;gap:10px;text-decoration:none;">
						<span class="wppm-hdr-logo" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:10px;background:#4f46e5;">
							<img src="<?php echo esc_url( WPPM_PLUGIN_URL . 'asset/images/taskbuilder_logo.svg'); ?>" alt="" style="width:20px;height:20px;"/>
						</span>
						<h2 class="wppm-hdr-name" style="margin:0;color:#0f172a;font-size:18px;font-weight:700;"><?php esc_html_e( 'Taskbuilder', 'taskbuilder' ); ?></h2>
					</a>
				</div>
                <?php /* Help / Support / Get Pro: whole button is the link (styles in wppm-header-saas.css). */ ?>
                <nav class="wppm-header-button wppm-hdr-actions" aria-label="<?php esc_attr_e( 'Taskbuilder resources', 'taskbuilder' ); ?>">
                    <a class="wppm-hdr-btn" href="https://taskbuilder.net/help/" target="_blank" rel="noopener noreferrer">
                        <svg class="wppm-hdr-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.6 9.3a2.5 2.5 0 0 1 4.8.9c0 1.7-2.4 2.3-2.4 3.6"/><path d="M12 17h.01"/></svg>
                        <span><?php esc_html_e( 'Help', 'taskbuilder' ); ?></span>
                    </a>
                    <a class="wppm-hdr-btn" href="https://taskbuilder.net/support/?wpsc-section=ticket-list" target="_blank" rel="noopener noreferrer">
                        <svg class="wppm-hdr-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5"/><path d="M5.6 5.6l3.9 3.9M14.5 14.5l3.9 3.9M18.4 5.6l-3.9 3.9M9.5 14.5l-3.9 3.9"/></svg>
                        <span><?php esc_html_e( 'Support', 'taskbuilder' ); ?></span>
                    </a>
                    <a class="wppm-hdr-btn wppm-hdr-btn-pro" href="https://taskbuilder.net/pricing/" target="_blank" rel="noopener noreferrer">
                        <svg class="wppm-hdr-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.2 7.6l4.3 3.3L12 4.8l4.5 6.1 4.3-3.3-1.7 10.1a1 1 0 0 1-1 .8H5.9a1 1 0 0 1-1-.8L3.2 7.6z"/><rect x="5.5" y="19.6" width="13" height="1.8" rx=".9"/></svg>
                        <span><?php esc_html_e( 'Get pro', 'taskbuilder' ); ?></span>
                    </a>
                </nav>
			</div>
			<?php
		}

        public function wppm_get_duration($start_date, $end_date){
            if ( empty($start_date) || empty($end_date) || $start_date=='0000-00-00 00:00:00' || $end_date =='0000-00-00 00:00:00') {
                return '';
            }

            $start_ts = strtotime($start_date);
            $end_ts   = strtotime($end_date);

            if ( $end_ts <= $start_ts ) {
                return '0 min';
            }

            $diff = $end_ts - $start_ts;

            $days    = floor($diff / 86400);
            $hours   = floor(($diff % 86400) / 3600);
            $minutes = floor(($diff % 3600) / 60);

            $duration = [];

            if ($days > 0)    $duration[] = $days . 'd';
            if ($hours > 0)  $duration[] = $hours . 'h';
            if ($minutes > 0 || empty($duration)) $duration[] = $minutes . 'm';

            return implode(' ', $duration);

        }

        public function wppm_highlight_user_mentions($content, $current_user_id) {

            return preg_replace_callback(
                '/<span[^>]*class="wppm-mention"[^>]*data-user-id="(\d+)"[^>]*>(.*?)<\/span>/is',
                function($matches) use ($current_user_id) {

                    $user_id = intval($matches[1]);
                    $text = $matches[2];

                    // already processed → skip
                    if (strpos($matches[0], 'wppm-mention-me') !== false) {
                        return $matches[0];
                    }

                    if ($user_id === $current_user_id) {
                        return '<span class="wppm-mention wppm-mention-me" data-user-id="' . esc_attr($user_id) . '">' . $text . '</span>';
                    }

                    return '<span class="wppm-mention" data-user-id="' . esc_attr($user_id) . '">' . $text . '</span>';
                },
                $content
            );
        }
        function wppm_clean_mentions_html($content) {
             // Remove dropdown items
            $content = preg_replace('/<div[^>]*class="mention-item"[^>]*>.*?<\/div>/is', '', $content);

            // Remove mention dropdown container
            $content = preg_replace('/<div[^>]*id="wppm_mention_list"[^>]*>.*?<\/div>/is', '', $content);

            return $content;
        }

        function wppm_extract_mentions($comment) {
            preg_match_all('/data-user-id="(\d+)"/', $comment, $matches);
            return $matches[1];
        }

        function wppm_get_users_from_mentions($user_ids) {
            $users = [];
            foreach ($user_ids as $user_id) {
                $user = get_user_by('id', intval($user_id));
                if ($user) {
                    $users[] = $user;
                }
            }
            return $users;
        }

        function wppm_send_mention_email($email_addresses, $comment, $task_id) {
            $page_setting = get_option('wppm-page-settings');
            $from_name    = get_option('wppm_en_from_name');
            $from_email   = get_option('wppm_en_from_email');
            $view         = $page_setting['task-url-page'];
            $subject      = esc_html__("You were mentioned in a comment", "taskbuilder");
            $to = isset($email_addresses[0]) ? $email_addresses[0] : '';
            if (!$to) {
                return;
            }
            unset($email_addresses[0]);
            $headers  = "From: {$from_name} <{$from_email}>\r\n";
            foreach ($email_addresses as $email_address) {
                $headers .= "BCC: {$email_address}\r\n";
            }
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $task_url = $this->get_task_url($task_id, $view);
            $message  = esc_html__("Hello,", "taskbuilder");
            $message .= "<br><br>";
            $message .= esc_html__("You were mentioned in a comment:", "taskbuilder");
            $message .= "<br><br>";
            $message .= nl2br(esc_html(strip_tags($comment)));
            $message .= "<br><br>";
            $message .= esc_html__("View Task:", "taskbuilder") . " ";
            $message .= '<a class="wppm_link" href="' . esc_url($task_url) . '" target="_blank">' . esc_html__("View Task", "taskbuilder") . '</a>';
            wp_mail($to, $subject, $message, $headers);
            do_action('wppm_after_sent_mention_mail', $email_addresses, $comment, $task_id);
        }
        
        function wppm_insert_notification($user_id, $message, $link,$is_read,$type) {
            global $wpdb;
            $wpdb->insert(
                $wpdb->prefix . 'wppm_notifications',
                [
                    'user_id' => $user_id,
                    'message' => $message,
                    'link'    => $link,
                    'is_read' => $is_read,
                    'notification_type'=>$type,
                    'created_at' => current_time('mysql')
                ]
            );
        }
    }
endif;
$GLOBALS['wppmfunction'] =  new WPPM_Functions();
add_filter( 'option_wppm-ap-settings', array( 'WPPM_Functions', 'wppm_modern_ap_settings' ) );