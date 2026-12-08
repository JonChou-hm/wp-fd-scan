<?php
if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Broken_Link_Checker
{

    public function __construct()
    {
        add_action('wp_ajax_dominopost_scan_broken_links', array($this, 'ajax_scan_links'));
        add_action('wp_ajax_dominopost_update_broken_link', array($this, 'ajax_update_link'));
        add_action('wp_ajax_dominopost_delete_broken_link', array($this, 'ajax_delete_link'));
    }

    /**
     * AJAX Handler: Delete (Unlink) a broken link
     */
    public function ajax_delete_link()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $url_to_remove = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';

        if (!$post_id || !$url_to_remove) {
            wp_send_json_error('Missing required fields');
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
        }

        $content = $post->post_content;

        // Regex to match the specific link and keep its inner content
        // This regex looks for an anchor tag with the specific href
        $escaped_url = preg_quote($url_to_remove, '/');
        $pattern = '/<a\s+(?:[^>]*?\s+)?href=["\']' . $escaped_url . '["\'][^>]*>(.*?)<\/a>/is';

        // Replace with just the captured inner content (Group 1)
        $new_content = preg_replace($pattern, '$1', $content);

        if ($new_content === null || $new_content === $content) {
            // Try encoded version if plain fail
            $url_encoded = str_replace('&', '&amp;', $url_to_remove);
            $escaped_url_encoded = preg_quote($url_encoded, '/');
            $pattern_encoded = '/<a\s+(?:[^>]*?\s+)?href=["\']' . $escaped_url_encoded . '["\'][^>]*>(.*?)<\/a>/is';
            $new_content = preg_replace($pattern_encoded, '$1', $content);

            if ($new_content === null || $new_content === $content) {
                wp_send_json_error('Link not found in content to delete.');
                return;
            }
        }

        $updated = wp_update_post(array(
            'ID' => $post_id,
            'post_content' => $new_content
        ));

        if (is_wp_error($updated)) {
            wp_send_json_error('Failed to update post');
        }

        wp_send_json_success('Link deleted (unlinked) successfully');
    }

    /**
     * AJAX Handler: Update a broken link
     */
    public function ajax_update_link()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        $old_url = isset($_POST['old_url']) ? esc_url_raw(wp_unslash($_POST['old_url'])) : '';
        $new_url = isset($_POST['new_url']) ? esc_url_raw(wp_unslash($_POST['new_url'])) : '';

        if (!$post_id || !$old_url || !$new_url) {
            wp_send_json_error('Missing required fields');
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
        }

        $content = $post->post_content;

        // Simple string replace. In a real world, we might need more robust HTML parsing.
        // We decode entities just in case WP stored `&` as `&amp;`
        $old_url_encoded = str_replace('&', '&amp;', $old_url);

        if (strpos($content, $old_url) !== false) {
            $content = str_replace($old_url, $new_url, $content);
        } elseif (strpos($content, $old_url_encoded) !== false) {
            $content = str_replace($old_url_encoded, $new_url, $content);
        } else {
            wp_send_json_error('Old URL not found in content.');
            return;
        }

        $updated = wp_update_post(array(
            'ID' => $post_id,
            'post_content' => $content
        ));

        if (is_wp_error($updated)) {
            wp_send_json_error('Failed to update post');
        }

        wp_send_json_success('Link updated successfully');
    }

    /**
     * AJAX Handler: Scan for broken links
     */
    public function ajax_scan_links()
    {
        check_admin_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        $limit = 5; // Scan 5 posts per batch to prevent timeout

        $posts = get_posts(array(
            'post_type' => array('post', 'page'),
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'offset' => $offset,
            'orderby' => 'ID',
            'order' => 'ASC'
        ));

        $total_posts = wp_count_posts('post')->publish + wp_count_posts('page')->publish;
        $broken_links = array();

        foreach ($posts as $post) {
            $links_data = $this->extract_links_with_text($post->post_content);
            foreach ($links_data as $item) {
                if ($this->is_broken_link($item['url'])) {
                    $broken_links[] = array(
                        'post_id' => $post->ID,
                        'post_title' => $post->post_title,
                        'edit_url' => get_edit_post_link($post->ID),
                        'url' => $item['url'],
                        'anchor_text' => strip_tags($item['text'])
                    );
                }
            }
        }

        $next_offset = $offset + $limit;
        $progress = $total_posts > 0 ? min(100, round(($next_offset / $total_posts) * 100)) : 100;
        $is_complete = ($posts && count($posts) < $limit) || empty($posts);

        wp_send_json_success(array(
            'broken_links' => $broken_links,
            'next_offset' => $next_offset,
            'progress' => $progress,
            'complete' => $is_complete
        ));
    }

    /**
     * Extract URLs AND Anchor Text from content
     */
    private function extract_links_with_text($content)
    {
        $links = array();
        // Regex to capture HREF (Group 1 or 3 depending on quotes) and Anchor Text (last group)
        // Corrected robust regex for simple tasks
        if (preg_match_all('/<a\s+(?:[^>]*?\s+)?href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $links[] = array(
                    'url' => $match[2],
                    'text' => $match[3]
                );
            }
        }
        return $links;
    }

    /**
     * Check if a link is broken (404)
     */
    private function is_broken_link($url)
    {
        // Skip local anchors
        if (strpos($url, '#') === 0)
            return false;

        // Skip mailto and tel
        if (strpos($url, 'mailto:') === 0 || strpos($url, 'tel:') === 0)
            return false;

        // Resolve relative URLs to absolute URLs
        if (!preg_match('/^(https?:)?\/\//i', $url)) {
            $url = home_url('/' . ltrim($url, '/'));
        }

        $site_url = home_url();
        $site_host = wp_parse_url($site_url, PHP_URL_HOST);
        $url_host = wp_parse_url($url, PHP_URL_HOST);

        // Internal Link Check
        if (empty($url_host) || $url_host === $site_host) {
            // Check if it is the home page
            $path = trim(wp_parse_url($url, PHP_URL_PATH), '/');
            if (empty($path)) {
                return false;
            }

            // Check if it maps to an existing post/page in WordPress
            if (url_to_postid($url) > 0) {
                return false;
            }
        }

        // Determine if it is a local environment URL
        $is_local_host = false;
        if ($url_host) {
            if ($url_host === 'localhost' || $url_host === '127.0.0.1' || preg_match('/\.(test|local|dev)$/i', $url_host)) {
                $is_local_host = true;
            }
        }

        $response = wp_remote_head($url, array(
            'timeout' => 5,
            'sslverify' => false,
            'redirection' => 5
        ));

        if (is_wp_error($response)) {
            // If loopback/connection fails on a local development domain, do not mark it broken
            if ($is_local_host) {
                return false;
            }
            return true; // Connection failed for external/live URLs
        }

        $code = wp_remote_retrieve_response_code($response);

        // Consider 404 as broken
        if ($code == 404) {
            return true;
        }

        return false;
    }
}
