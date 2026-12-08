<?php
class AutoArticle_Generator {
    private $admin;
    private $cron;
    private $api;

    public function init() {
        $this->admin = new AutoArticle_Admin();
        $this->cron = new AutoArticle_Cron();
        $this->api = new AutoArticle_API();

        add_action('admin_menu', array($this->admin, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this->admin, 'enqueue_admin_assets'));
        
        add_action('wp_ajax_autoarticle_verify_membership', array($this, 'verify_membership'));
        add_action('wp_ajax_autoarticle_generate_article', array($this, 'generate_article'));
        add_action('wp_ajax_autoarticle_schedule_article', array($this, 'schedule_article'));
        add_action('wp_ajax_autoarticle_logout', array($this, 'logout'));
        add_action('wp_ajax_autoarticle_save_topics', array($this, 'save_topics'));
        add_action('wp_ajax_autoarticle_save_membership', array($this, 'save_membership'));
        add_action('wp_ajax_autoarticle_save_writing_style', array($this, 'save_writing_style'));
        add_action('wp_ajax_autoarticle_save_image_style', array($this, 'save_image_style'));
        add_action('wp_ajax_autoarticle_save_language', array($this, 'save_language'));
        add_action('wp_ajax_autoarticle_save_image_size', array($this, 'save_image_size'));
        add_action('wp_ajax_autoarticle_save_schedule', array($this, 'save_schedule'));
        add_action('wp_ajax_autoarticle_save_topic_usage', array($this, 'save_topic_usage'));
        add_action('wp_ajax_autoarticle_save_post_status', array($this, 'save_post_status'));
    }

    public function verify_membership() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $password = isset($_POST['password']) ? sanitize_text_field(wp_unslash($_POST['password'])) : '';
        $api = new AutoArticle_API();
        $response = $api->verify_membership($email, $password);

        if (!$response || !isset($response['success']) || $response['success'] != 1) {
            wp_send_json_error('Failed to verify membership');
            return;
        }

        $user_id = get_current_user_id();
        update_user_meta($user_id, 'autoarticle_membership_email', $email);
        update_user_meta($user_id, 'autoarticle_password', $password);
        
        wp_send_json_success(array(
            'membership_level' => $response['membership_level'],
            'membership_name' => $response['membership_name'],
            'articles_remaining' => $response['articles_remaining']
        ));
    }

    public function generate_article() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if (!current_user_can('edit_posts')) { wp_send_json_error('Unauthorized', 403); return; }
        $user_id = get_current_user_id();
        $article_data = isset($_POST['article_data']) ? $_POST['article_data'] : null;
        if (!$article_data || !isset($article_data['success']) || !$article_data['success']) { wp_send_json_error('Invalid article data'); return; }
        $post_status = get_user_meta($user_id, 'autoarticle_post_status', true) ?: 'publish';
        $post_data = array('post_title' => $article_data['title'], 'post_content' => $article_data['content'], 'post_status' => $post_status, 'post_author' => $user_id);
        $post_id = wp_insert_post($post_data);
        if ($post_id) {
            if (isset($article_data['image_url']) && !empty($article_data['image_url'])) {
                $image_url = $article_data['image_url'];
                $upload_dir = wp_upload_dir();
                $filename = 'autoarticle-' . $post_id . '-' . time() . '.jpg';
                $image_data_remote = wp_remote_get($image_url, array('timeout' => 15));
                if (!is_wp_error($image_data_remote) && wp_remote_retrieve_response_code($image_data_remote) === 200) {
                    $image_contents = wp_remote_retrieve_body($image_data_remote);
                    $file = wp_mkdir_p($upload_dir['path']) ? $upload_dir['path'] . '/' . $filename : $upload_dir['basedir'] . '/' . $filename;
                    file_put_contents($file, $image_contents);
                    require_once(ABSPATH . 'wp-admin/includes/image.php');
                    $image = wp_get_image_editor($file);
                    if (!is_wp_error($image)) {
                        $image->set_quality(85);
                        $image->save($file);
                    }
                    $wp_filetype = wp_check_filetype($filename, null);
                    $attachment = array('post_mime_type' => $wp_filetype['type'], 'post_title' => sanitize_file_name($filename), 'post_content' => '', 'post_status' => 'inherit');
                    $attach_id = wp_insert_attachment($attachment, $file, $post_id);
                    if ($attach_id) {
                        $attach_data = wp_generate_attachment_metadata($attach_id, $file);
                        wp_update_attachment_metadata($attach_id, $attach_data);
                        set_post_thumbnail($post_id, $attach_id);
                    }
                }
            }
            $articles_remaining = isset($article_data['articles_remaining']) ? $article_data['articles_remaining'] : 0;
            $email = get_user_meta($user_id, 'autoarticle_membership_email', true);
            $password = get_user_meta($user_id, 'autoarticle_password', true);
            if ($email && $password) {
                $api = new AutoArticle_API();
                $response = $api->verify_membership($email, $password);
                if ($response && isset($response['articles_remaining'])) $articles_remaining = $response['articles_remaining'];
            }
            wp_send_json_success(array('post_id' => $post_id, 'post_url' => get_permalink($post_id), 'articles_remaining' => $articles_remaining));
        } else {
            wp_send_json_error('Failed to create post');
        }
    }

    public function logout() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        delete_user_meta($user_id, 'autoarticle_membership_level');
        delete_user_meta($user_id, 'autoarticle_membership_email');
        wp_send_json_success();
    }

    public function save_topics() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $topics_raw = isset($_POST['topics']) ? wp_unslash($_POST['topics']) : array(); 
        
        if (!is_array($topics_raw)) {
             $topics_raw = array();
        }

        $topics = array_map(function($topic) {
            return sanitize_text_field($topic); 
        }, $topics_raw);
        
        $topics = array_filter($topics, function($topic) {
            return !empty($topic) && strlen($topic) >= 3;
        });
        
        $topics = array_values($topics);
        update_user_meta($user_id, 'autoarticle_topics', $topics);
        $this->update_scheduled_job($user_id, 'topics');
        
        wp_send_json_success(array('topics' => $topics));
    }

    public function save_membership() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $password = isset($_POST['password']) ? sanitize_text_field(wp_unslash($_POST['password'])) : '';
        
        if ($email && $password) {
            update_user_meta($user_id, 'autoarticle_membership_email', $email);
            update_user_meta($user_id, 'autoarticle_password', $password);
            wp_send_json_success();
        } else {
            wp_send_json_error('Invalid membership data');
        }
    }

    private function update_scheduled_job($user_id, $style_type = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . 'autoarticle_scheduled';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d",
            $user_id
        ));
        
        if ($existing) {
            $update_data = array();
            switch($style_type) {
                case 'writing':
                    $update_data['style'] = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'professional';
                    break;
                case 'image':
                    $update_data['image_style'] = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'realistic';
                    break;
                case 'language':
                    $update_data['language'] = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'en'; 
                    break;
                case 'image_size':
                    $update_data['image_size'] = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'square';
                    break;
                case 'schedule':
                    $frequency = isset($_POST['frequency']) ? sanitize_text_field(wp_unslash($_POST['frequency'])) : '';
                    $time = isset($_POST['schedule_time']) ? sanitize_text_field(wp_unslash($_POST['schedule_time'])) : '09:00';
                    $update_data['frequency'] = $frequency;
                    $update_data['next_run'] = $this->calculate_next_run($frequency, $time);
                    break;
                case 'topics':
                    $topics_json = get_user_meta($user_id, 'autoarticle_topics', true);
                    if (is_array($topics_json)) {
                        $topics_json = json_encode($topics_json);
                    }
                    $update_data['topics'] = $topics_json ?: '[]';
                    break;
                case 'topic_usage':
                    $update_data['topic_usage'] = isset($_POST['topic_usage']) ? sanitize_text_field(wp_unslash($_POST['topic_usage'])) : 'exact_match';
                    break;
                case 'post_status':
                    $update_data['post_status'] = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'publish';
                    break;
            }
            
            if (!empty($update_data)) {
                $wpdb->update(
                    $table_name,
                    $update_data,
                    array('user_id' => $user_id)
                );
            }
        }
    }

    public function save_writing_style() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $style = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'professional';
        update_user_meta($user_id, 'autoarticle_writing_style', $style);
        $this->update_scheduled_job($user_id, 'writing');
        wp_send_json_success();
    }

    public function save_image_style() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $style = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'realistic';
        update_user_meta($user_id, 'autoarticle_image_style', $style);
        $this->update_scheduled_job($user_id, 'image');
        wp_send_json_success();
    }

    public function save_language() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $language = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'en'; 
        update_user_meta($user_id, 'autoarticle_language', $language);
        $this->update_scheduled_job($user_id, 'language');
        wp_send_json_success();
    }

    public function save_image_size() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $size = isset($_POST['style']) ? sanitize_text_field(wp_unslash($_POST['style'])) : 'square';
        update_user_meta($user_id, 'autoarticle_image_size', $size);
        $this->update_scheduled_job($user_id, 'image_size');
        wp_send_json_success();
    }

    public function save_schedule() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $frequency = isset($_POST['frequency']) ? sanitize_text_field(wp_unslash($_POST['frequency'])) : '';
        $time = isset($_POST['schedule_time']) ? sanitize_text_field(wp_unslash($_POST['schedule_time'])) : '09:00';
        
        // Ensure time is valid format
        if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
             $time = '09:00'; // Default if invalid
        }

        update_user_meta($user_id, 'autoarticle_frequency', $frequency);
        update_user_meta($user_id, 'autoarticle_schedule_time', $time);
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'autoarticle_scheduled';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d",
            $user_id
        ));
        
        // Define the base hook names (we might only need one generic hook)
        // Using one hook is simpler to manage scheduling.
        $cron_hook = 'autoarticle_process_scheduled_jobs_hook'; 

        // --- WordPress Cron Scheduling --- 
        // Always clear existing hooks for this plugin first to prevent duplicates
        // If we switch to a single hook, we only need to clear that one.
        wp_clear_scheduled_hook($cron_hook);
        // wp_clear_scheduled_hook('autoarticle_daily_cron'); // Old hooks if used
        // wp_clear_scheduled_hook('autoarticle_weekly_cron');
        // wp_clear_scheduled_hook('autoarticle_monthly_cron');
        
        // Calculate next_run only if frequency is set
        $next_run_timestamp = null;
        $next_run_datetime_str = null;
        if (!empty($frequency)) {
            $next_run_datetime_str = $this->calculate_next_run($frequency, $time);
            if ($next_run_datetime_str) {
                 // Convert the calculated MySQL datetime string to a UTC timestamp for wp_schedule_event
                 // Use the WP timezone to interpret the string, then get the UTC timestamp
                 try {
                      $timezone_string = wp_timezone_string();
                      $timezone = new DateTimeZone($timezone_string);
                      $next_run_dt = new DateTime($next_run_datetime_str, $timezone);
                      $next_run_timestamp = $next_run_dt->getTimestamp();
                 } catch (Exception $e) {
                      $next_run_timestamp = null; // Fail safe
                      $next_run_datetime_str = null; // Clear DB value if timestamp fails
                 }
            }

            // Schedule the *single* event if frequency and timestamp are valid
            if ($next_run_timestamp && in_array($frequency, ['daily', 'weekly', 'monthly'])) {
                 wp_schedule_event($next_run_timestamp, $frequency, $cron_hook); 
            } else {
                 // If scheduling failed, ensure next_run is null in DB too
                 $next_run_datetime_str = null; 
            }
        } else {
        }
        // --- End WordPress Cron Scheduling ---

        if ($existing) {
            // Update existing row in DB
            $update_data = array(
                'frequency' => $frequency,
                'next_run' => $next_run_datetime_str, // Use the calculated string (or null)
                // Also update other fields that might have changed in user meta
                 'style' => get_user_meta($user_id, 'autoarticle_writing_style', true) ?: 'professional',
                 'image_style' => get_user_meta($user_id, 'autoarticle_image_style', true) ?: 'realistic',
                 'language' => get_user_meta($user_id, 'autoarticle_language', true) ?: 'en',
                 'image_size' => get_user_meta($user_id, 'autoarticle_image_size', true) ?: 'square',
                 'topic_usage' => get_user_meta($user_id, 'autoarticle_topic_usage', true) ?: 'exact_match',
                 'post_status' => get_user_meta($user_id, 'autoarticle_post_status', true) ?: 'publish',
                 'topics' => $this->get_valid_topics_json($user_id) // Corrected line 344 area
            );

            $wpdb->update(
                $table_name,
                $update_data,
                array('user_id' => $user_id)
            );
             // Delete row from DB if frequency is now empty
             if (empty($frequency)) {
                 $wpdb->delete($table_name, array('user_id' => $user_id));
             }

        } elseif (!empty($frequency) && $next_run_datetime_str) { // Only insert if frequency is set AND next_run was calculated
            // Insert new row in DB
            $wpdb->insert(
                $table_name,
                array(
                    'user_id' => $user_id,
                    'topics' => $this->get_valid_topics_json($user_id), // Helper function maybe?
                    'style' => get_user_meta($user_id, 'autoarticle_writing_style', true) ?: 'professional',
                    'image_style' => get_user_meta($user_id, 'autoarticle_image_style', true) ?: 'realistic',
                    'language' => get_user_meta($user_id, 'autoarticle_language', true) ?: 'en',
                    'image_size' => get_user_meta($user_id, 'autoarticle_image_size', true) ?: 'square',
                    'frequency' => $frequency,
                    'next_run' => $next_run_datetime_str, 
                    'topic_usage' => get_user_meta($user_id, 'autoarticle_topic_usage', true) ?: 'exact_match',
                    'post_status' => get_user_meta($user_id, 'autoarticle_post_status', true) ?: 'publish',
                    'last_topic_index' => 0 // Reset index when creating schedule
                )
            );
        } 
        
        wp_send_json_success(array(
            'next_run' => $next_run_datetime_str // Send back the calculated next_run time string (or null)
        ));
    }
    
    // Helper function to avoid repetition - adjust as needed
    private function get_valid_topics_json($user_id) {
        $topics_json = get_user_meta($user_id, 'autoarticle_topics', true);
        if (empty($topics_json)) {
             $topics_json = '[]';
        } else if (is_array($topics_json)) {
             $topics_json = json_encode($topics_json);
        }
        json_decode($topics_json);
        if (json_last_error() !== JSON_ERROR_NONE) {
             $topics_json = '[]';
        }
        return $topics_json;
    }

    private function calculate_next_run($frequency, $time) {
        // If frequency is empty/disabled, don't calculate a next run time.
        if (empty($frequency)) {
            // Return a value indicating it's disabled, perhaps null or a very old date.
            // Let's return null and handle it in save_schedule.
            return null; 
        }

        $time_parts = explode(':', $time);
        if (count($time_parts) !== 2) {
             // Default to 9:00 if time format is invalid
             $hour = 9;
             $minute = 0;
        } else {
            $hour = intval($time_parts[0]);
            $minute = intval($time_parts[1]);
        }

        // Get WordPress timezone
        $timezone_string = wp_timezone_string();
        $timezone = new DateTimeZone($timezone_string);
        
        // Get current time in WP timezone
        $now_dt = new DateTime('now', $timezone);
        
        // Create DateTime object for the target time today
        $next_run_dt = new DateTime('now', $timezone);
        $next_run_dt->setTime($hour, $minute, 0); // Set time, reset seconds to 0

        // If the calculated time is in the past today, move to the next interval
        if ($next_run_dt <= $now_dt) {
            switch($frequency) {
                case 'daily':
                    $next_run_dt->modify('+1 day');
                    break;
                case 'weekly':
                     // If today is already past the target time, find the next occurrence
                     // This ensures it lands on the same day of the week next week
                     $next_run_dt->modify('+1 week'); 
                    break;
                case 'monthly':
                    // If today is already past the target time, find the next occurrence next month
                    $next_run_dt->modify('+1 month');
                    break;
                default:
                    // If frequency is invalid but not empty, default to next day
                     $next_run_dt->modify('+1 day');
                    break;
            }
        } else {
             // If the time is later today, check frequency for weekly/monthly initial offset
             switch($frequency) {
                 case 'weekly':
                      // If it's weekly and the time is later today, it should still be today unless modified above
                      // No change needed here unless we specifically wanted to force it to next week
                      break;
                 case 'monthly':
                      // If it's monthly and the time is later today, it should still be today unless modified above
                      // No change needed here unless we specifically wanted to force it to next month
                      break;
                 case 'daily':
                 default:
                      // Time is later today, keep it as is for daily or default
                      break;
             }
        }

        // Format for database storage (MySQL DATETIME format in UTC)
        // Although current_time('mysql') uses WP timezone, WP Cron usually works best with UTC timestamps.
        // Let's store in WP timezone format 'Y-m-d H:i:s' as used by current_time('mysql') and the cron check.
        return $next_run_dt->format('Y-m-d H:i:s');
    }

    public function get_remaining_articles($user_id) {
        $email = get_user_meta($user_id, 'autoarticle_membership_email', true);
        $password = get_user_meta($user_id, 'autoarticle_password', true);
        
        if (!$email || !$password) {
            return 0;
        }
        
        $api = new AutoArticle_API();
        return $api->get_articles_remaining($email, $password);
    }

    public function save_topic_usage() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $topic_usage = isset($_POST['topic_usage']) ? sanitize_text_field(wp_unslash($_POST['topic_usage'])) : 'exact_match';
        
        // Validate topic_usage value
        if (!in_array($topic_usage, array('exact_match', 'relevant_articles'))) {
            $topic_usage = 'exact_match';
        }
        
        update_user_meta($user_id, 'autoarticle_topic_usage', $topic_usage);
        $this->update_scheduled_job($user_id, 'topic_usage');
        
        wp_send_json_success();
    }

    public function save_post_status() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        $post_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'publish';
        
        // Additional validation if needed, e.g., check against allowed post statuses
        $allowed_statuses = get_post_stati();
        if (!array_key_exists($post_status, $allowed_statuses)) {
             $post_status = 'publish'; // Default to publish if invalid
        }

        update_user_meta($user_id, 'autoarticle_post_status', $post_status);
        $this->update_scheduled_job($user_id, 'post_status');

        wp_send_json_success();
    }

    public function schedule_article() {
        check_ajax_referer('autoarticle_nonce', 'nonce');
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
            return;
        }
        $user_id = get_current_user_id();
        // Retrieve settings from user meta first
        $topics = $this->get_valid_topics_json($user_id); // Use helper to get valid JSON string
        $style = get_user_meta($user_id, 'autoarticle_writing_style', true) ?: 'professional';
        $image_style = get_user_meta($user_id, 'autoarticle_image_style', true) ?: 'realistic';
        $language = get_user_meta($user_id, 'autoarticle_language', true) ?: 'en';
        $image_size = get_user_meta($user_id, 'autoarticle_image_size', true) ?: 'square';
        $topic_usage = get_user_meta($user_id, 'autoarticle_topic_usage', true) ?: 'exact_match';
        $post_status = get_user_meta($user_id, 'autoarticle_post_status', true) ?: 'publish';

        // Get frequency and time from POST, sanitize and unslash
        $frequency = isset($_POST['frequency']) ? sanitize_text_field(wp_unslash($_POST['frequency'])) : '';
        $schedule_time = isset($_POST['schedule_time']) ? sanitize_text_field(wp_unslash($_POST['schedule_time'])) : '09:00';

        // Basic validation
        if (empty($topics) || $topics === '[]') { // Check if topics are empty
            wp_send_json_error('Topics cannot be empty.');
            return;
        }
        // Validate schedule time format
        if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $schedule_time)) {
             $schedule_time = '09:00'; // Default if invalid
        }
        
        // Calculate next run time (will return null if frequency is empty)
        $next_run = $this->calculate_next_run($frequency, $schedule_time); 

        global $wpdb;
        $table_name = $wpdb->prefix . 'autoarticle_scheduled';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE user_id = %d",
            $user_id
        ));

        $data = array(
            'user_id'       => $user_id,
            'topics'        => $topics, // Already validated JSON string
            'style'         => $style,
            'image_style'   => $image_style,
            'language'      => $language,
            'image_size'    => $image_size,
            'frequency'     => $frequency,
            'next_run'      => $next_run, // Can be null if frequency is empty
            'topic_usage'   => $topic_usage,
            'post_status'   => $post_status,
            // Reset index only when inserting or if topics changed?
            // For simplicity, let's always update/set index to 0 here
            'last_topic_index' => 0 
        );

        if ($existing) {
            if (empty($frequency)) {
                 // If frequency is disabled, delete the schedule
                 $wpdb->delete($table_name, array('user_id' => $user_id));
                 $next_run = null; // Ensure response reflects deletion
            } else {
                // Update existing schedule
                $wpdb->update(
                    $table_name,
                    $data,
                    array('user_id' => $user_id)
                );
            }
        } elseif (!empty($frequency)) { // Only insert if frequency is not empty
            // Insert new schedule
            $wpdb->insert($table_name, $data);
        } else {
             // Frequency is empty and no existing schedule, do nothing.
             $next_run = null;
        }
        
        // Schedule/clear WP Cron job
        $this->reschedule_wp_cron($user_id, $frequency, $next_run);

        wp_send_json_success(array(
            'next_run' => $next_run,
            // Format using gmdate, check if $next_run is null before formatting
            'formatted_next_run' => $next_run ? gmdate('F j, Y, g:i a', strtotime($next_run)) : 'Not scheduled' 
        ));
    }

    // Helper function to manage WP Cron scheduling based on DB state
    private function reschedule_wp_cron($user_id, $frequency, $next_run_datetime_str) {
         $cron_hook = 'autoarticle_process_scheduled_jobs_hook';
         wp_clear_scheduled_hook($cron_hook); // Always clear first

         if (!empty($frequency) && $next_run_datetime_str) {
             try {
                 $timezone_string = wp_timezone_string();
                 $timezone = new DateTimeZone($timezone_string);
                 $next_run_dt = new DateTime($next_run_datetime_str, $timezone);
                 $next_run_timestamp = $next_run_dt->getTimestamp();

                 if (in_array($frequency, ['daily', 'weekly', 'monthly'])) {
                     wp_schedule_event($next_run_timestamp, $frequency, $cron_hook);
                 }
             } catch (Exception $e) {
                 // Log error or handle failed scheduling
             }
         }
    }
} 