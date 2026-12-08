<?php
/**
 * Redirect Manager Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Redirect Manager class
 *
 * Handles 301/302/307 redirections using a custom database table
 */
class Redirect_Manager
{
    /**
     * Constructor
     */
    public function __construct()
    {
        // Listen for post deletions
        add_action('trashed_post', [$this, 'create_redirect_on_delete']);

        // Listen for post updates to auto-redirect on slug/parent change
        add_action('post_updated', [$this, 'detect_slug_change'], 10, 3);

        // Execute redirects on frontend
        add_action('template_redirect', [$this, 'execute_redirects'], 5);
    }

    /**
     * Detect slug or parent change and create redirect
     *
     * @param int $post_id Post ID
     * @param \WP_Post $post_after Post object after update
     * @param \WP_Post $post_before Post object before update
     */
    public function detect_slug_change($post_id, $post_after, $post_before)
    {
        // Check post status and type
        if ($post_after->post_status !== 'publish' || $post_before->post_status !== 'publish') {
            return;
        }

        if (!in_array($post_after->post_type, ['post', 'page', 'product', 'ruxo_location'], true)) {
            return;
        }

        // Check if name (slug) or parent changed
        if ($post_after->post_name === $post_before->post_name && $post_after->post_parent === $post_before->post_parent) {
            return;
        }

        // Temporarily swap slug and parent to get old permalink
        $orig_name = $post_after->post_name;
        $orig_parent = $post_after->post_parent;

        $post_after->post_name = $post_before->post_name;
        $post_after->post_parent = $post_before->post_parent;

        // Clean post cache for this ID so that WordPress rebuilds the link
        clean_post_cache($post_id);

        $old_url = get_permalink($post_after);

        // Restore original properties
        $post_after->post_name = $orig_name;
        $post_after->post_parent = $orig_parent;
        clean_post_cache($post_id);

        $new_url = get_permalink($post_after);

        if ($old_url && $new_url && $old_url !== $new_url) {
            $old_path = wp_parse_url($old_url, PHP_URL_PATH);
            $new_path = wp_parse_url($new_url, PHP_URL_PATH);

            if ($old_path && $new_path && $old_path !== $new_path) {
                // Save redirect from old relative path to new full URL
                $this->add_redirect($old_path, $new_url, 301);
            }
        }
    }

    /**
     * Create redirect when a post is trashed
     *
     * @param int $post_id Post ID
     */
    public function create_redirect_on_delete($post_id)
    {
        $post = get_post($post_id);

        if (!$post || !in_array($post->post_type, ['product', 'post', 'page'], true)) {
            return;
        }

        // Get the old URL (relative path)
        $old_url = wp_parse_url(get_permalink($post_id), PHP_URL_PATH);
        if (empty($old_url)) {
            return;
        }

        // Target: Category or Homepage
        $target_url = home_url('/'); // Default to home

        // Try to find category
        if ($post->post_type === 'product') {
            $terms = get_the_terms($post_id, 'product_cat');
            if ($terms && !is_wp_error($terms) && !empty($terms)) {
                $term_link = get_term_link($terms[0]);
                if (!is_wp_error($term_link)) {
                    $target_url = $term_link;
                }
            }
        } else {
            $categories = get_the_category($post_id);
            if ($categories && !is_wp_error($categories) && !empty($categories)) {
                $cat_link = get_category_link($categories[0]->term_id);
                if (!is_wp_error($cat_link)) {
                    $target_url = $cat_link;
                }
            }
        }

        $this->add_redirect($old_url, $target_url, 301);
    }

    /**
     * Add a redirect rule
     *
     * @param string $url_from Source relative path/URL
     * @param string $url_to Target relative path/URL or absolute URL
     * @param int $status_code HTTP status code
     * @return bool Success status
     */
    public function add_redirect($url_from, $url_to, $status_code = 301)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ruxoseo_redirects';

        // Normalize url_from to be relative path starting with /
        $url_from_path = wp_parse_url($url_from, PHP_URL_PATH);
        if (empty($url_from_path)) {
            $url_from_path = '/';
        }
        if (strpos($url_from_path, '/') !== 0) {
            $url_from_path = '/' . $url_from_path;
        }

        $url_to = sanitize_text_field($url_to);
        $status_code = in_array((int)$status_code, [301, 302, 307, 308], true) ? (int)$status_code : 301;

        // Prevent redirect loop
        if ($url_from_path === wp_parse_url($url_to, PHP_URL_PATH)) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE url_from = %s",
            $table_name,
            $url_from_path
        ));

        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
            $result = $wpdb->update(
                $table_name,
                [
                    'url_to' => $url_to,
                    'status_code' => $status_code,
                ],
                ['id' => $existing],
                ['%s', '%d'],
                ['%d']
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
            $result = $wpdb->insert(
                $table_name,
                [
                    'url_from' => $url_from_path,
                    'url_to' => $url_to,
                    'status_code' => $status_code,
                ],
                ['%s', '%s', '%d']
            );
        }

        return $result !== false;
    }

    /**
     * Delete a redirect rule
     *
     * @param int $id Rule ID
     * @return bool Success status
     */
    public function delete_redirect($id)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ruxoseo_redirects';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
        $result = $wpdb->delete($table_name, ['id' => (int)$id], ['%d']);
        return $result !== false;
    }

    /**
     * Get redirect rules
     *
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public function get_redirects($limit = 100, $offset = 0)
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ruxoseo_redirects';

        $query = "SELECT * FROM $table_name ORDER BY id DESC LIMIT %d OFFSET %d";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table_name from $wpdb->prefix; query uses %d/%s placeholders via prepare().
        $results = $wpdb->get_results($wpdb->prepare($query, $limit, $offset), ARRAY_A);

        return is_array($results) ? $results : [];
    }

    /**
     * Execute redirect if match found
     */
    public function execute_redirects()
    {
        if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (defined('DOING_CRON') && DOING_CRON)) {
            return;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $current_path = wp_parse_url($request_uri, PHP_URL_PATH);

        if (empty($current_path)) {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'ruxoseo_redirects';

        // Check exact match
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
        $rule = $wpdb->get_row($wpdb->prepare(
            "SELECT url_to, status_code FROM %i WHERE url_from = %s",
            $table_name,
            $current_path
        ), ARRAY_A);

        // Fallback: Check trailing / untrailing slash
        if (!$rule) {
            $alt_path = untrailingslashit($current_path);
            if ($alt_path !== $current_path) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
                $rule = $wpdb->get_row($wpdb->prepare(
                    "SELECT url_to, status_code FROM %i WHERE url_from = %s",
                    $table_name,
                    $alt_path
                ), ARRAY_A);
            } else {
                $alt_path = trailingslashit($current_path);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom/core table; result is transient and caching is not applicable.
                $rule = $wpdb->get_row($wpdb->prepare(
                    "SELECT url_to, status_code FROM %i WHERE url_from = %s",
                    $table_name,
                    $alt_path
                ), ARRAY_A);
            }
        }

        if ($rule) {
            $to = $rule['url_to'];
            $code = (int)$rule['status_code'];

            // Ensure redirect target is not the same as requested path to avoid redirect loop
            $to_path = wp_parse_url($to, PHP_URL_PATH);
            if ($to_path === $current_path || $to_path === $alt_path) {
                return;
            }

            wp_safe_redirect($to, $code);
            exit;
        }
    }
}
