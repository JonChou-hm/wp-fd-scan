<?php
class AutoArticle_Cron {
    public function __construct() {
        // Add cron hook for the unified processing function
        add_action('autoarticle_process_scheduled_jobs_hook', array($this, 'process_scheduled_jobs'));
        // Remove old frequency-specific hooks if they were ever used
        // add_action('autoarticle_daily_cron', array($this, 'process_scheduled_jobs'));
        // add_action('autoarticle_weekly_cron', array($this, 'process_scheduled_jobs'));
        // add_action('autoarticle_monthly_cron', array($this, 'process_scheduled_jobs'));
    }

    public function process_scheduled_jobs() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'autoarticle_scheduled';
        $now = current_time('mysql');
        $query = $wpdb->prepare("SELECT * FROM $table_name WHERE next_run <= %s", $now);
        $jobs = $wpdb->get_results($query);
        if (empty($jobs)) return;
        foreach ($jobs as $job) {
            $this->process_job($job);
        }
    }

    private function process_job($job) {
        // Attempt to increase max execution time for this potentially long-running job
        if (function_exists('set_time_limit')) {
            @set_time_limit(180); // Set to 3 minutes (180 seconds)
        } else {
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'autoarticle_scheduled';

        // Get topics and current index
        $topics = json_decode($job->topics, true);
        $current_index = $job->last_topic_index;

        // If current_index is out of bounds, reset to 0
        if (empty($topics) || !isset($topics[$current_index])) {
            if (!empty($topics) && isset($topics[0])) {
                $current_index = 0;
                // Optionally update the DB to reflect the reset index
                $wpdb->update($table_name, array('last_topic_index' => 0), array('id' => $job->id));
            } else {
                return;
            }
        }

        // Get the current topic, cycling through the list
        $topic = $topics[$current_index];

        // Get user credentials
        $user_id = $job->user_id;
        $email = get_user_meta($user_id, 'autoarticle_membership_email', true);
        $actual_password = get_user_meta($user_id, 'autoarticle_password', true);
        if (!$email || !$actual_password) {
            return;
        }

        // Prepare the API request
        $api = new AutoArticle_API();
        $params = array(
            'email' => $email,
            'password' => $actual_password,
            'custom' => $topic,
            'style' => $job->style,
            'image_style' => $job->image_style,
            'image_size' => $job->image_size,
            'language' => $job->language,
            'topic_usage' => $job->topic_usage
        );
        $response = $api->generate_article($params);

        // Check API response structure more carefully
        if ($response && !is_wp_error($response) && isset($response['success']) && $response['success'] === true && isset($response['title']) && isset($response['content'])) {
            // Get the job's post status or use user meta as fallback
            $post_status = isset($job->post_status) ? $job->post_status : get_user_meta($user_id, 'autoarticle_post_status', true);
            if (!$post_status) {
                $post_status = 'publish'; // Default fallback
            }
            
            // Create WordPress post with the specified status
            $post_data = array(
                'post_title' => $response['title'],
                'post_content' => $response['content'],
                'post_status' => $post_status,
                'post_author' => $user_id
            );
            
            $post_id = wp_insert_post($post_data);
            
            if ($post_id && isset($response['image_url']) && !empty($response['image_url'])) {
                // Handle image attachment code
                $image_url = $response['image_url'];
                $upload_dir = wp_upload_dir();
                $filename = 'autoarticle-' . $post_id . '-' . time() . '.jpg';
                
                $image_data = wp_remote_get($image_url, array('timeout' => 15));
                if (!is_wp_error($image_data) && wp_remote_retrieve_response_code($image_data) === 200) {
                    $image_data = wp_remote_retrieve_body($image_data);
                    $file = wp_mkdir_p($upload_dir['path']) ? $upload_dir['path'] . '/' . $filename : $upload_dir['basedir'] . '/' . $filename;
                    file_put_contents($file, $image_data);
                    
                    require_once(ABSPATH . 'wp-admin/includes/image.php');
                    $image = wp_get_image_editor($file);
                    if (!is_wp_error($image)) {
                        $image->set_quality(85);
                        $image->save($file);
                    }
                    
                    $wp_filetype = wp_check_filetype($filename, null);
                    $attachment = array(
                        'post_mime_type' => $wp_filetype['type'],
                        'post_title' => sanitize_file_name($filename),
                        'post_content' => '',
                        'post_status' => 'inherit'
                    );
                    
                    $attach_id = wp_insert_attachment($attachment, $file, $post_id);
                    
                    if ($attach_id) {
                        $attach_data = wp_generate_attachment_metadata($attach_id, $file);
                        wp_update_attachment_metadata($attach_id, $attach_data);
                        set_post_thumbnail($post_id, $attach_id);
                    }
                }
            }
            
            if ($post_id) {
                // Update the last topic index, cycling back to 0 if we reach the end
                $next_index = ($current_index + 1) % count($topics);
                
                // Calculate next run time
                $next_run = $this->calculate_next_run($job->frequency);

                // Update the job
                $wpdb->update($table_name, array('last_topic_index' => $next_index, 'next_run' => $next_run), array('id' => $job->id));
            } else {
            }
        } else {
            if (is_wp_error($response)) {
            }
        }
    }

    private function calculate_next_run($frequency) {
        $now = current_time('mysql', true); // Use GMT time
        switch ($frequency) {
            case 'daily':
                // Calculate future time based on GMT timestamp
                return gmdate('Y-m-d H:i:s', strtotime($now . ' +1 day')); 
            case 'weekly':
                return gmdate('Y-m-d H:i:s', strtotime($now . ' +1 week'));
            case 'monthly':
                return gmdate('Y-m-d H:i:s', strtotime($now . ' +1 month'));
            default:
                // If frequency is invalid or not set, return current GMT time
                return gmdate('Y-m-d H:i:s'); 
        }
    }
} 