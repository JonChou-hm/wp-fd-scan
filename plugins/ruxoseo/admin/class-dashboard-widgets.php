<?php
/**
 * Dashboard Widgets Helper
 *
 * Provides data for the enhanced dashboard widgets: the SEO to-do list
 * and the activity timeline. Keeps the dashboard page class lean.
 *
 * @package RuxoSEO\Admin
 */

namespace RuxoSEO\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dashboard_Widgets class.
 */
class Dashboard_Widgets
{
    /**
     * Build the "To-Do Today" SEO task list from real site data.
     *
     * Each task: ['icon','text','count','action_url','priority'].
     *
     * @param array $data Dashboard data bundle.
     * @return array
     */
    public static function get_todo_tasks($data = [])
    {
        $tasks = [];

        // 1. Products/posts without meta description
        $missing_meta = self::count_missing_meta();
        if ($missing_meta > 0) {
            $tasks[] = [
                'icon' => '📝',
                'text' => sprintf(
                    /* translators: %d = number of items */
                    /* translators: %d = number of items without a meta description */
                    _n('%d item without a meta description', '%d items without a meta description', $missing_meta, 'ruxoseo'),
                    $missing_meta
                ),
                'count' => $missing_meta,
                'action_url' => admin_url('admin.php?page=ruxoseo-bulk-generate'),
                'action_label' => __('Generate', 'ruxoseo'),
                'priority' => 'high',
            ];
        }

        // 2. Low-hanging fruits (position 11-20)
        $opportunities = isset($data['opportunities']) && is_array($data['opportunities']) ? count($data['opportunities']) : 0;
        if ($opportunities > 0) {
            $tasks[] = [
                'icon' => '🍋',
                'text' => sprintf(
                    /* translators: %d = number of keywords on page 2 of Google */
                    _n('%d keyword on positions 11-20 (can climb)', '%d keywords on positions 11-20 (can climb)', $opportunities, 'ruxoseo'),
                    $opportunities
                ),
                'count' => $opportunities,
                'action_url' => admin_url('admin.php?page=ruxoseo-oracle'),
                'action_label' => __('Optimize', 'ruxoseo'),
                'priority' => 'high',
            ];
        }

        // 3. Recent 404 errors
        $errors_404 = self::count_recent_404();
        if ($errors_404 > 0) {
            $tasks[] = [
                'icon' => '🔗',
                'text' => sprintf(
                    /* translators: %d = number of recent 404 errors */
                    _n('%d recent 404 error to redirect', '%d recent 404 errors to redirect', $errors_404, 'ruxoseo'),
                    $errors_404
                ),
                'count' => $errors_404,
                'action_url' => admin_url('admin.php?page=ruxoseo-redirects'),
                'action_label' => __('Fix', 'ruxoseo'),
                'priority' => 'medium',
            ];
        }

        // 4. Zombie products (0 organic traffic)
        $zombies = self::count_zombie_products();
        if ($zombies > 0) {
            $tasks[] = [
                'icon' => '🧟',
                'text' => sprintf(
                    /* translators: %d = number of products with no organic traffic */
                    _n('%d product with no organic traffic (needs refresh)', '%d products with no organic traffic (need refresh)', $zombies, 'ruxoseo'),
                    $zombies
                ),
                'count' => $zombies,
                'action_url' => admin_url('admin.php?page=ruxoseo-oracle'),
                'action_label' => __('View', 'ruxoseo'),
                'priority' => 'low',
            ];
        }

        // If everything is clean, celebrate
        if (empty($tasks)) {
            $tasks[] = [
                'icon' => '🎉',
                'text' => __('Everything is optimized! No urgent action today.', 'ruxoseo'),
                'count' => 0,
                'action_url' => '',
                'action_label' => '',
                'priority' => 'done',
            ];
        }

        return $tasks;
    }

    /**
     * Build the activity timeline from logged events.
     *
     * @param int $limit
     * @return array Each: ['icon','text','time','type']
     */
    public static function get_activity_timeline($limit = 12)
    {
        $events = get_option('ruxoseo_activity_log', []);
        if (!is_array($events)) {
            $events = [];
        }

        // Newest first
        $events = array_reverse($events);
        $events = array_slice($events, 0, $limit);

        $out = [];
        foreach ($events as $ev) {
            $out[] = [
                'icon' => $ev['icon'] ?? '•',
                'text' => $ev['text'] ?? '',
                'time' => isset($ev['time']) ? human_time_diff($ev['time'], time()) : '',
                'type' => $ev['type'] ?? 'info',
            ];
        }

        return $out;
    }

    /**
     * Log an activity event (call from anywhere in the plugin).
     *
     * @param string $text
     * @param string $icon
     * @param string $type
     * @return void
     */
    public static function log_activity($text, $icon = '•', $type = 'info')
    {
        $events = get_option('ruxoseo_activity_log', []);
        if (!is_array($events)) {
            $events = [];
        }

        $events[] = [
            'text' => sanitize_text_field($text),
            'icon' => $icon,
            'type' => $type,
            'time' => time(),
        ];

        // Keep only the last 50 events
        if (count($events) > 50) {
            $events = array_slice($events, -50);
        }

        update_option('ruxoseo_activity_log', $events, false);
    }

    /**
     * Count published products/posts without a meta description.
     *
     * @return int
     */
    private static function count_missing_meta()
    {
        global $wpdb;

        if (class_exists('WooCommerce')) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate dashboard count; no caching needed.
            $count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_ruxoseo_desc'
                     WHERE p.post_status = 'publish'
                     AND p.post_type IN (%s, %s, %s)
                     AND (pm.meta_value IS NULL OR pm.meta_value = '')",
                    'product',
                    'post',
                    'page'
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate dashboard count; no caching needed.
            $count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(p.ID) FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_ruxoseo_desc'
                     WHERE p.post_status = 'publish'
                     AND p.post_type IN (%s, %s)
                     AND (pm.meta_value IS NULL OR pm.meta_value = '')",
                    'post',
                    'page'
                )
            );
        }

        return (int) $count;
    }

    /**
     * Count recent 404 errors from the redirect manager log (last 30 days).
     *
     * @return int
     */
    private static function count_recent_404()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ruxoseo_404_log';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate dashboard count; caching not required.
        $count = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", $table)
        );

        return (int) $count;
    }

    /**
     * Count zombie products (published, 0 sales as a lightweight proxy).
     *
     * @return int
     */
    private static function count_zombie_products()
    {
        if (!class_exists('WooCommerce')) {
            return 0;
        }

        $cached = get_transient('ruxoseo_zombie_count');
        if ($cached !== false) {
            return (int) $cached;
        }

        $query = new \WP_Query([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => 50,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Meta query required to find posts missing SEO metadata; runs in admin context only.
            'meta_query' => [
                'relation' => 'OR',
                ['key' => 'total_sales', 'value' => '0', 'compare' => '='],
                ['key' => 'total_sales', 'compare' => 'NOT EXISTS'],
            ],
            'fields' => 'ids',
            'no_found_rows' => false,
        ]);

        $count = $query->found_posts;
        set_transient('ruxoseo_zombie_count', $count, 6 * HOUR_IN_SECONDS);

        return (int) $count;
    }
}
