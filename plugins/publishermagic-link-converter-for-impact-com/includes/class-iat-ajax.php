<?php
/**
 * AJAX Handler
 */

if (!defined('ABSPATH')) {
    exit;
}

class PBMC_Ajax {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Test connection
        add_action('wp_ajax_pbmc_test_connection', array($this, 'test_connection'));
        
        // Get programs
        add_action('wp_ajax_pbmc_get_programs', array($this, 'get_programs'));
        
        // Create tracking link
        add_action('wp_ajax_pbmc_create_tracking_link', array($this, 'create_tracking_link'));
        
        // Bulk convert
        add_action('wp_ajax_pbmc_bulk_convert', array($this, 'bulk_convert'));
        
        // Filter courses
        add_action('wp_ajax_pbmc_filter_courses', array($this, 'filter_courses'));
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        check_ajax_referer('pbmc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        $api = new PBMC_API();
        $result = $api->test_connection();
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }
    
    /**
     * Get programs
     */
    public function get_programs() {
        check_ajax_referer('pbmc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        $api = new PBMC_API();
        $programs = $api->get_programs();
        
        if (is_wp_error($programs)) {
            wp_send_json_error(array('message' => $programs->get_error_message()));
        }
        
        // Extract programs from response
        $program_list = array();
        
        // Check for both 'Programs' and 'Campaigns' response keys
        $campaigns_key = 'Campaigns';
        if (isset($programs['Programs'])) {
            $campaigns_key = 'Programs';
        }
        
        if (isset($programs[$campaigns_key]) && is_array($programs[$campaigns_key])) {
            foreach ($programs[$campaigns_key] as $program) {
                $program_list[] = array(
                    'id' => isset($program['CampaignId']) ? $program['CampaignId'] : (isset($program['Id']) ? $program['Id'] : ''),
                    'name' => isset($program['CampaignName']) ? $program['CampaignName'] : (isset($program['Name']) ? $program['Name'] : 'Unknown')
                );
            }
        }
        
        wp_send_json_success(array('programs' => $program_list));
    }
    
    /**
     * Create tracking link
     */
    public function create_tracking_link() {
        check_ajax_referer('pbmc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        $program_id = isset($_POST['program_id']) ? sanitize_text_field(wp_unslash($_POST['program_id'])) : '';
        $deep_link = isset($_POST['deep_link']) ? esc_url_raw(wp_unslash($_POST['deep_link'])) : '';
        
        if (empty($program_id)) {
            wp_send_json_error(array('message' => 'Program ID is required'));
        }
        
        $settings = get_option('pbmc_settings', array());
        $media_partner_id = isset($settings['default_media_partner_id']) ? $settings['default_media_partner_id'] : '';
        
        // Media Partner ID is optional for Partners (automatically derived from Account SID)
        
        $api = new PBMC_API();
        $tracking_url = $api->create_tracking_link($program_id, $media_partner_id, $deep_link);
        
        if (is_wp_error($tracking_url)) {
            wp_send_json_error(array('message' => $tracking_url->get_error_message()));
        }
        
        wp_send_json_success(array('tracking_url' => $tracking_url));
    }
    
    /**
     * Bulk convert courses
     */
    public function bulk_convert() {
        check_ajax_referer('pbmc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        $program_id = isset($_POST['program_id']) ? sanitize_text_field(wp_unslash($_POST['program_id'])) : '';
        $url_filter = isset($_POST['url_filter']) ? esc_url_raw(wp_unslash($_POST['url_filter'])) : '';
        $batch_size = 15; // Process 15 courses at a time
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        
        if (empty($program_id)) {
            wp_send_json_error(array('message' => 'Program ID is required'));
        }
        
        $settings = get_option('pbmc_settings', array());
        $media_partner_id = isset($settings['default_media_partner_id']) ? $settings['default_media_partner_id'] : '';
        $bulk_config = $this->get_bulk_config_from_request();
        
        // Media Partner ID is optional for Partners (automatically derived from Account SID)
        
        // Get items and filter in PHP based on selected source mode.
        $args = array(
            'post_type' => $bulk_config['target_post_type'],
            'posts_per_page' => $batch_size,
            'offset' => $offset,
            'post_status' => 'any',
        );
        
        $posts = get_posts($args);
        if (empty($posts)) {
            wp_send_json_success(array(
                'completed' => true,
                'message' => __('All items processed', 'publishermagic-link-converter-for-impact-com')
            ));
        }
        
        $api = new PBMC_API();
        $results = array();
        $success_count = 0;
        $error_count = 0;
        $processed_count = 0; // Count of courses actually processed (after filtering)
        
        foreach ($posts as $post_item) {
            if ($this->is_converted($post_item->ID, $bulk_config['converted_flag_key'], $bulk_config['storage_engine'])) {
                continue;
            }

            if ('post_content' === $bulk_config['source_mode']) {
                $conversion_result = $this->convert_post_content_links($post_item, $api, $program_id, $media_partner_id, $url_filter);
            } else {
                $conversion_result = $this->convert_meta_field_link($post_item, $api, $program_id, $media_partner_id, $url_filter, $bulk_config);
            }

            if (!$conversion_result['processed']) {
                continue;
            }

            $processed_count++;

            if ($conversion_result['success']) {
                $this->set_field_value($post_item->ID, $bulk_config['converted_flag_key'], '1', $bulk_config['storage_engine']);
                $success_count++;
            } else {
                $error_count++;
            }

            $results[] = array(
                'course_id' => $post_item->ID,
                'title' => $post_item->post_title,
                'edit_url' => get_edit_post_link($post_item->ID, 'raw'),
                'success' => $conversion_result['success'],
                'tracking_url' => $conversion_result['tracking_url'],
                'message' => $conversion_result['message']
            );
        }
        
        wp_send_json_success(array(
            'completed' => false,
            'batch_processed' => $processed_count,
            'success_count' => $success_count,
            'error_count' => $error_count,
            'results' => $results,
            'fetched_count' => count($posts)
        ));
    }
    
    /**
     * Filter courses by URL
     */
    public function filter_courses() {
        check_ajax_referer('pbmc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }
        
        $url_filter = isset($_POST['url_filter']) ? esc_url_raw(wp_unslash($_POST['url_filter'])) : '';
        $bulk_config = $this->get_bulk_config_from_request();
        
        // Get all items with filters applied.
        $args = array(
            'post_type' => $bulk_config['target_post_type'],
            'posts_per_page' => -1,
            'post_status' => 'any',
        );
        
        $posts = get_posts($args);
        
        // Format items for response
        $filtered_courses = array();

        foreach ($posts as $post_item) {
            if ($this->is_converted($post_item->ID, $bulk_config['converted_flag_key'], $bulk_config['storage_engine'])) {
                continue;
            }

            if ('post_content' === $bulk_config['source_mode']) {
                $links = $this->extract_urls_from_content($post_item->post_content);
                if (!empty($url_filter)) {
                    $links = array_values(array_filter($links, function($item_link) use ($url_filter) {
                        return strpos($item_link, $url_filter) === 0;
                    }));
                }
                if (empty($links)) {
                    continue;
                }

                foreach ($links as $item_link) {
                    $filtered_courses[] = array(
                        'id' => $post_item->ID,
                        'title' => $post_item->post_title,
                        'link' => $item_link,
                        'edit_url' => get_edit_post_link($post_item->ID, 'raw'),
                        'is_affiliate' => false,
                    );
                }
                continue;
            }

            $link = $this->get_field_value($post_item->ID, $bulk_config['source_meta_key'], $bulk_config['storage_engine']);
            if (empty($link)) {
                continue;
            }
            if (!empty($url_filter) && strpos($link, $url_filter) !== 0) {
                continue;
            }

            $filtered_courses[] = array(
                'id' => $post_item->ID,
                'title' => $post_item->post_title,
                'link' => $link,
                'edit_url' => get_edit_post_link($post_item->ID, 'raw'),
                'is_affiliate' => false,
            );
        }
        
        wp_send_json_success(array(
            'courses' => $filtered_courses,
            'count' => count($filtered_courses)
        ));
    }

    /**
     * Build bulk configuration from settings.
     */
    private function get_bulk_config_from_request() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in AJAX handlers calling this method.
        $target_post_type = isset($_POST['target_post_type']) ? sanitize_key(wp_unslash($_POST['target_post_type'])) : 'post';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in AJAX handlers calling this method.
        $source_mode = isset($_POST['source_mode']) ? sanitize_key(wp_unslash($_POST['source_mode'])) : 'meta_field';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in AJAX handlers calling this method.
        $source_meta_key = isset($_POST['source_meta_key']) ? trim(sanitize_text_field(wp_unslash($_POST['source_meta_key']))) : 'affiliate_source_url';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in AJAX handlers calling this method.
        $converted_flag_key = isset($_POST['converted_flag_key']) ? trim(sanitize_text_field(wp_unslash($_POST['converted_flag_key']))) : 'affiliate_converted';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in AJAX handlers calling this method.
        $storage_engine = isset($_POST['storage_engine']) ? sanitize_key(wp_unslash($_POST['storage_engine'])) : 'postmeta';

        if (!in_array($storage_engine, array('postmeta', 'acf'), true)) {
            $storage_engine = 'postmeta';
        }

        if (!in_array($source_mode, array('meta_field', 'post_content'), true)) {
            $source_mode = 'meta_field';
        }

        return array(
            'target_post_type' => post_type_exists($target_post_type) ? $target_post_type : 'post',
            'source_mode' => $source_mode,
            'source_meta_key' => !empty($source_meta_key) ? $source_meta_key : 'affiliate_source_url',
            'converted_flag_key' => !empty($converted_flag_key) ? $converted_flag_key : 'affiliate_converted',
            'storage_engine' => $storage_engine,
        );
    }

    /**
     * Convert a single URL stored in field meta/ACF.
     */
    private function convert_meta_field_link($post_item, $api, $program_id, $media_partner_id, $url_filter, $bulk_config) {
        $link = $this->get_field_value($post_item->ID, $bulk_config['source_meta_key'], $bulk_config['storage_engine']);
        if (empty($link)) {
            return array('processed' => false, 'success' => false, 'tracking_url' => '', 'message' => '');
        }

        if (!empty($url_filter) && strpos($link, $url_filter) !== 0) {
            return array('processed' => false, 'success' => false, 'tracking_url' => '', 'message' => '');
        }

        $tracking_url = $api->create_tracking_link($program_id, $media_partner_id, $link);
        if (is_wp_error($tracking_url)) {
            return array(
                'processed' => true,
                'success' => false,
                'tracking_url' => '',
                'message' => $tracking_url->get_error_message(),
            );
        }

        $this->set_field_value($post_item->ID, $bulk_config['source_meta_key'], $tracking_url, $bulk_config['storage_engine']);
        return array(
            'processed' => true,
            'success' => true,
            'tracking_url' => $tracking_url,
            'message' => '',
        );
    }

    /**
     * Convert all matching links inside post content.
     */
    private function convert_post_content_links($post_item, $api, $program_id, $media_partner_id, $url_filter) {
        $urls = $this->extract_urls_from_content($post_item->post_content);
        if (!empty($url_filter)) {
            $urls = array_values(array_filter($urls, function($link) use ($url_filter) {
                return strpos($link, $url_filter) === 0;
            }));
        }

        if (empty($urls)) {
            return array('processed' => false, 'success' => false, 'tracking_url' => '', 'message' => '');
        }

        $updated_content = $post_item->post_content;
        $first_tracking_url = '';

        foreach ($urls as $url) {
            $tracking_url = $api->create_tracking_link($program_id, $media_partner_id, $url);
            if (is_wp_error($tracking_url)) {
                return array(
                    'processed' => true,
                    'success' => false,
                    'tracking_url' => '',
                    'message' => $tracking_url->get_error_message(),
                );
            }

            if ('' === $first_tracking_url) {
                $first_tracking_url = $tracking_url;
            }

            $updated_content = str_replace($url, $tracking_url, $updated_content);
        }

        wp_update_post(array(
            'ID' => $post_item->ID,
            'post_content' => $updated_content,
        ));

        return array(
            'processed' => true,
            'success' => true,
            'tracking_url' => $first_tracking_url,
            'message' => '',
        );
    }

    /**
     * Extract URLs from post content.
     */
    private function extract_urls_from_content($content) {
        if (empty($content)) {
            return array();
        }

        preg_match_all('/https?:\/\/[^\s"\'<>()]+/i', $content, $matches);
        if (empty($matches[0])) {
            return array();
        }

        return array_values(array_unique($matches[0]));
    }

    /**
     * Read field value from configured storage.
     */
    private function get_field_value($post_id, $key, $storage_engine) {
        if ('acf' === $storage_engine && function_exists('get_field')) {
            $value = get_field($key, $post_id);

            // Some sites store the value as standard post meta even when ACF is selected.
            // Fallback keeps the tool usable without forcing users to change storage mode.
            if (!empty($value) || '0' === (string) $value) {
                return $value;
            }
        }

        return get_post_meta($post_id, $key, true);
    }

    /**
     * Write field value to configured storage.
     */
    private function set_field_value($post_id, $key, $value, $storage_engine) {
        if ('acf' === $storage_engine && function_exists('update_field')) {
            $updated = update_field($key, $value, $post_id);
            if (false !== $updated) {
                return;
            }
        }

        update_post_meta($post_id, $key, $value);
    }

    /**
     * Whether a record has been converted.
     */
    private function is_converted($post_id, $key, $storage_engine) {
        $value = $this->get_field_value($post_id, $key, $storage_engine);
        return !empty($value) && '0' !== (string) $value;
    }

}

// Initialize AJAX handler
new PBMC_Ajax();

