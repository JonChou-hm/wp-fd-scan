<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost_Find_Replace
{

    /**
     * Initialize the find/replace functionality
     */
    public function __construct()
    {
        add_action('wp_ajax_dominopost_find_replace_preview', array($this, 'ajax_preview_replace'));
        add_action('wp_ajax_dominopost_find_replace_execute', array($this, 'ajax_execute_replace'));
        add_action('wp_ajax_dominopost_find_in_post', array($this, 'ajax_find_in_post'));
        add_action('wp_ajax_dominopost_replace_in_post', array($this, 'ajax_replace_in_post'));
        
        // Bulk Title Editing Actions
        add_action('wp_ajax_dominopost_bulk_get_posts', array($this, 'ajax_bulk_get_posts'));
        add_action('wp_ajax_dominopost_bulk_title_add', array($this, 'ajax_bulk_title_add'));
        add_action('wp_ajax_dominopost_bulk_title_edit', array($this, 'ajax_bulk_title_edit'));
        add_action('wp_ajax_dominopost_bulk_title_find_replace', array($this, 'ajax_bulk_title_find_replace'));
    }

    /**
     * Find occurrences in content
     */
    public function find_in_content($content, $find_text, $case_sensitive = false, $use_regex = false)
    {
        $matches = array();

        if ($use_regex) {
            // Use regex pattern
            $flags = $case_sensitive ? '' : 'i';
            $pattern = '/' . $find_text . '/' . $flags;

            if (@preg_match_all($pattern, $content, $found, PREG_OFFSET_CAPTURE)) {
                foreach ($found[0] as $match) {
                    $matches[] = array(
                        'text' => $match[0],
                        'position' => $match[1]
                    );
                }
            }
        } else {
            // Simple text search
            $search = $case_sensitive ? $find_text : strtolower($find_text);
            $haystack = $case_sensitive ? $content : strtolower($content);

            $offset = 0;
            while (($pos = strpos($haystack, $search, $offset)) !== false) {
                $matches[] = array(
                    'text' => substr($content, $pos, strlen($find_text)),
                    'position' => $pos
                );
                $offset = $pos + strlen($find_text);
            }
        }

        return $matches;
    }

    /**
     * Replace in content
     */
    public function replace_in_content($content, $find_text, $replace_text, $case_sensitive = false, $use_regex = false)
    {
        $original = $content;

        if ($use_regex) {
            $flags = $case_sensitive ? '' : 'i';
            $pattern = '/' . $find_text . '/' . $flags;
            $content = @preg_replace($pattern, $replace_text, $content, -1, $count);

            // If preg_replace failed, return original
            if ($content === null) {
                return array('content' => $original, 'count' => 0);
            }
        } else {
            if ($case_sensitive) {
                $count = 0;
                $content = str_replace($find_text, $replace_text, $content, $count);
            } else {
                // Case-insensitive replacement is tricky, use preg_replace
                $find_escaped = preg_quote($find_text, '/');
                $pattern = '/' . $find_escaped . '/i';
                $content = preg_replace($pattern, $replace_text, $content, -1, $count);
            }
        }

        return array(
            'content' => $content,
            'count' => isset($count) ? $count : 0
        );
    }

    /**
     * Preview replacement in all posts
     */
    private function preview_bulk_replace($find_text, $replace_text, $case_sensitive, $use_regex)
    {
        $args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        );

        $post_ids = get_posts($args);
        $preview = array();
        $total_matches = 0;

        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            $matches = $this->find_in_content($post->post_content, $find_text, $case_sensitive, $use_regex);

            if (!empty($matches)) {
                $preview[] = array(
                    'post_id' => $post_id,
                    'post_title' => get_the_title($post_id),
                    'post_url' => get_edit_post_link($post_id),
                    'match_count' => count($matches),
                    'matches' => array_slice($matches, 0, 3) // Show first 3 matches
                );
                $total_matches += count($matches);
            }
        }

        return array(
            'posts' => $preview,
            'total_posts' => count($preview),
            'total_matches' => $total_matches
        );
    }

    /**
     * Execute bulk replacement
     */
    private function execute_bulk_replace($find_text, $replace_text, $case_sensitive, $use_regex)
    {
        $args = array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        );

        $post_ids = get_posts($args);
        $results = array(
            'posts_updated' => 0,
            'total_replacements' => 0,
            'errors' => array()
        );

        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            $result = $this->replace_in_content($post->post_content, $find_text, $replace_text, $case_sensitive, $use_regex);

            if ($result['count'] > 0) {
                $updated = wp_update_post(array(
                    'ID' => $post_id,
                    'post_content' => $result['content']
                ), true);

                if (is_wp_error($updated)) {
                    $results['errors'][] = array(
                        'post_id' => $post_id,
                        'post_title' => get_the_title($post_id),
                        'error' => $updated->get_error_message()
                    );
                } else {
                    $results['posts_updated']++;
                    $results['total_replacements'] += $result['count'];
                }
            }
        }

        return $results;
    }

    /**
     * AJAX handler for preview
     */
    public function ajax_preview_replace()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $find_text = isset($_POST['find_text']) ? sanitize_text_field(wp_unslash($_POST['find_text'])) : '';
        $replace_text = isset($_POST['replace_text']) ? sanitize_text_field(wp_unslash($_POST['replace_text'])) : '';
        $case_sensitive = isset($_POST['case_sensitive']) && $_POST['case_sensitive'] === 'true';
        $use_regex = isset($_POST['use_regex']) && $_POST['use_regex'] === 'true';

        if (empty($find_text)) {
            wp_send_json_error(array('message' => __('Find text cannot be empty', 'dominopost-advanced-post-editor')));
        }

        $preview = $this->preview_bulk_replace($find_text, $replace_text, $case_sensitive, $use_regex);

        wp_send_json_success($preview);
    }

    /**
     * AJAX handler for execute
     */
    public function ajax_execute_replace()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $find_text = isset($_POST['find_text']) ? sanitize_text_field(wp_unslash($_POST['find_text'])) : '';
        $replace_text = isset($_POST['replace_text']) ? sanitize_text_field(wp_unslash($_POST['replace_text'])) : '';
        $case_sensitive = isset($_POST['case_sensitive']) && $_POST['case_sensitive'] === 'true';
        $use_regex = isset($_POST['use_regex']) && $_POST['use_regex'] === 'true';

        if (empty($find_text)) {
            wp_send_json_error(array('message' => __('Find text cannot be empty', 'dominopost-advanced-post-editor')));
        }

        $results = $this->execute_bulk_replace($find_text, $replace_text, $case_sensitive, $use_regex);

        wp_send_json_success($results);
    }

    /**
     * AJAX handler for finding in single post
     */
    public function ajax_find_in_post()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $find_text = isset($_POST['find_text']) ? sanitize_text_field(wp_unslash($_POST['find_text'])) : '';
        $case_sensitive = isset($_POST['case_sensitive']) && $_POST['case_sensitive'] === 'true';

        if (!$post_id || empty($find_text)) {
            wp_send_json_error(array('message' => __('Invalid parameters', 'dominopost-advanced-post-editor')));
        }

        $post = get_post($post_id);
        
        if (!$post || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => __('Permission denied for this post', 'dominopost-advanced-post-editor')));
        }

        $matches = $this->find_in_content($post->post_content, $find_text, $case_sensitive, false);

        wp_send_json_success(array(
            'count' => count($matches),
            'matches' => $matches
        ));
    }

    /**
     * AJAX handler for replacing in single post
     */
    public function ajax_replace_in_post()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $find_text = isset($_POST['find_text']) ? sanitize_text_field(wp_unslash($_POST['find_text'])) : '';
        $replace_text = isset($_POST['replace_text']) ? sanitize_text_field(wp_unslash($_POST['replace_text'])) : '';
        $case_sensitive = isset($_POST['case_sensitive']) && $_POST['case_sensitive'] === 'true';

        if (!$post_id || empty($find_text)) {
            wp_send_json_error(array('message' => __('Invalid parameters', 'dominopost-advanced-post-editor')));
        }

        $post = get_post($post_id);

        if (!$post || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => __('Permission denied for this post', 'dominopost-advanced-post-editor')));
        }

        $result = $this->replace_in_content($post->post_content, $find_text, $replace_text, $case_sensitive, false);

        if ($result['count'] > 0) {
            $updated = wp_update_post(array(
                'ID' => $post_id,
                'post_content' => $result['content']
            ), true);

            if (is_wp_error($updated)) {
                wp_send_json_error(array('message' => $updated->get_error_message()));
            }
        }

        wp_send_json_success(array(
            'count' => $result['count'],
            'message' => sprintf(
                /* translators: %d: Number of find/replace occurrences */
                _n('Replaced %d occurrence', 'Replaced %d occurrences', $result['count'], 'dominopost-advanced-post-editor'),
                $result['count']
            )
        ));
    }

    /**
     * AJAX handler to get posts for bulk title editing
     */
    public function ajax_bulk_get_posts()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_others_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $search = isset($_REQUEST['search']) ? sanitize_text_field($_REQUEST['search']) : '';
        $page = isset($_REQUEST['page']) ? max(1, intval($_REQUEST['page'])) : 1;
        $per_page = isset($_REQUEST['per_page']) ? intval($_REQUEST['per_page']) : 10;
        $type_filter = isset($_REQUEST['type']) ? sanitize_text_field($_REQUEST['type']) : 'all';
        $links_filter = isset($_REQUEST['links_filter']) ? sanitize_text_field($_REQUEST['links_filter']) : 'all';

        $post_type = array('post', 'page');
        if ($type_filter === 'post' || $type_filter === 'page') {
            $post_type = $type_filter;
        }

        $args = array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'orderby' => 'date',
            'order' => 'DESC',
            's' => $search
        );

        if ($links_filter === 'all') {
            $args['posts_per_page'] = $per_page;
            $args['paged'] = $page;
            $query = new WP_Query($args);
            $posts_to_process = $query->posts;
            $total_posts = $query->found_posts;
        } else {
            $args['posts_per_page'] = -1;
            $query = new WP_Query($args);
            $posts_to_process = $query->posts;
        }
        
        $filtered_results = array();

        foreach ($posts_to_process as $post) {
            // Count internal links
            $links_count = 0;
            $site_url = home_url();
            $home_domain = wp_parse_url($site_url, PHP_URL_HOST);
            
            if (preg_match_all('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1[^>]*>/is', $post->post_content, $matches)) {
                foreach ($matches[2] as $url) {
                    $url_host = wp_parse_url($url, PHP_URL_HOST);
                    
                    if (empty($url_host) || $url_host === $home_domain || strpos($url, $site_url) === 0) {
                        $links_count++;
                    }
                }
            }

            if ($links_filter === 'linked' && $links_count === 0) {
                continue;
            }
            if ($links_filter === 'unlinked' && $links_count > 0) {
                continue;
            }

            $filtered_results[] = array(
                'id' => $post->ID,
                'title' => html_entity_decode(get_the_title($post->ID), ENT_QUOTES, 'UTF-8'),
                'type' => $post->post_type,
                'status' => $post->post_status,
                'date' => get_the_date('Y-m-d', $post->ID),
                'url' => get_permalink($post->ID),
                'links_count' => $links_count
            );
        }

        if ($links_filter === 'all') {
            $paged_results = $filtered_results;
        } else {
            $total_posts = count($filtered_results);
            $offset = ($page - 1) * $per_page;
            $paged_results = array_slice($filtered_results, $offset, $per_page);
        }

        wp_send_json_success(array(
            'posts' => $paged_results,
            'total' => intval($total_posts),
            'page' => $page,
            'per_page' => $per_page
        ));
    }

    /**
     * AJAX handler for bulk title addition
     */
    public function ajax_bulk_title_add()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_others_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', explode(',', sanitize_text_field(wp_unslash($_POST['post_ids'])))) : array();
        $append_text = isset($_POST['append_text']) ? sanitize_text_field(wp_unslash($_POST['append_text'])) : '';

        if (empty($post_ids) || empty($append_text)) {
            wp_send_json_error(array('message' => __('Invalid parameters', 'dominopost-advanced-post-editor')));
        }

        $updated_count = 0;
        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                continue;
            }
            $title = rtrim(get_the_title($post_id)) . ' ' . trim($append_text);
            $res = wp_update_post(array(
                'ID' => $post_id,
                'post_title' => $title
            ));
            if (!is_wp_error($res)) {
                $updated_count++;
            }
        }

        wp_send_json_success(array('count' => $updated_count));
    }

    /**
     * AJAX handler for bulk individual title editing
     */
    public function ajax_bulk_title_edit()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_others_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $post_titles = isset($_POST['post_titles']) ? wp_unslash($_POST['post_titles']) : array();

        if (empty($post_titles) || !is_array($post_titles)) {
            wp_send_json_error(array('message' => __('No titles provided', 'dominopost-advanced-post-editor')));
        }

        $updated_count = 0;
        foreach ($post_titles as $post_id => $title) {
            $post_id = intval($post_id);
            if ($post_id > 0 && current_user_can('edit_post', $post_id)) {
                $title = sanitize_text_field($title);
                $res = wp_update_post(array(
                    'ID' => $post_id,
                    'post_title' => $title
                ));
                if (!is_wp_error($res)) {
                    $updated_count++;
                }
            }
        }

        wp_send_json_success(array('count' => $updated_count));
    }

    /**
     * AJAX handler for bulk title find & replace
     */
    public function ajax_bulk_title_find_replace()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('edit_others_posts')) {
            wp_send_json_error(array('message' => __('Permission denied', 'dominopost-advanced-post-editor')));
        }

        $post_ids = isset($_POST['post_ids']) ? array_map('intval', explode(',', sanitize_text_field(wp_unslash($_POST['post_ids'])))) : array();
        $find = isset($_POST['find_text']) ? sanitize_text_field(wp_unslash($_POST['find_text'])) : '';
        $replace = isset($_POST['replace_text']) ? sanitize_text_field(wp_unslash($_POST['replace_text'])) : '';

        if (empty($post_ids) || empty($find)) {
            wp_send_json_error(array('message' => __('Invalid parameters', 'dominopost-advanced-post-editor')));
        }

        $updated_count = 0;
        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                continue;
            }
            $title = str_replace($find, $replace, get_the_title($post_id));
            $res = wp_update_post(array(
                'ID' => $post_id,
                'post_title' => $title
            ));
            if (!is_wp_error($res)) {
                $updated_count++;
            }
        }

        wp_send_json_success(array('count' => $updated_count));
    }
}
