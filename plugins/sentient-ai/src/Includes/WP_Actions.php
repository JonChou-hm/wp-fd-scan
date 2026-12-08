<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class WP_Actions {

    /**
     * Check for plugin and theme updates
     *
     * @return array
     */
    public static function check_updates() {
        // Include update functions
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (!function_exists('get_theme_updates')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        if (!function_exists('get_filesystem_method')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $plugins = \get_plugins();
        $updates = \get_plugin_updates();
        $theme_updates = \get_theme_updates();

        $result = [
            'plugin_count'    => count($plugins),
            'plugin_updates'  => [],
            'theme_updates'   => 0,
            'wordpress_update' => false,
        ];

        // Plugin updates
        if (!empty($updates)) {
            foreach ($updates as $plugin_file => $plugin_data) {
                $result['plugin_updates'][] = [
                    'name'    => $plugin_data->Name,
                    'current' => $plugin_data->Version,
                    'new'     => $plugin_data->update->new_version,
                ];
            }
        }

        // Theme updates
        if (!empty($theme_updates)) {
            $result['theme_updates'] = count($theme_updates);
        }

        // WordPress core update
        $core_updates = \get_core_updates();
        if (!empty($core_updates)) {
            $result['wordpress_update'] = true;
            $result['wp_new_version'] = $core_updates[0]->current;
        }

        $total = count($result['plugin_updates']) + $result['theme_updates'] + ($result['wordpress_update'] ? 1 : 0);

        if ($total === 0) {
            return [
                'success' => true,
                'message' => \esc_html__('Everything is up to date! No plugin, theme, or WordPress updates available.', 'sentient-ai'),
                'data'    => $result,
            ];
        }

        $message = \sprintf(
            \esc_html__('Found %d update(s): %d plugin(s), %d theme(s)', 'sentient-ai'),
            $total,
            count($result['plugin_updates']),
            $result['theme_updates']
        );

        if ($result['wordpress_update']) {
            $message .= \sprintf(
                \esc_html__(', WordPress %s available', 'sentient-ai'),
                $result['wp_new_version']
            );
        }

        return [
            'success' => true,
            'message' => $message,
            'data'    => $result,
        ];
    }

    /**
     * Find posts with broken images
     *
     * @return array
     */
    public static function find_broken_images() {
        // Cache results for 1 hour to avoid repeated expensive scans
        $cache_key = 'sentient_ai_broken_images_cache';
        $cached = \get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $posts = \get_posts([
            'post_type'      => ['post', 'page'],
            'posts_per_page' => 25,
            'post_status'    => 'publish',
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);

        $broken = [];

        foreach ($posts as $post) {
            $content = \apply_filters('the_content', $post->post_content);
            preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/', $content, $matches);

            if (!empty($matches[1])) {
                foreach ($matches[1] as $src) {
                    if (strpos($src, 'data:') === 0 || strpos($src, 'http') !== 0) {
                        continue;
                    }

                    $response = \wp_remote_head($src, ['timeout' => 3]);
                    if (\is_wp_error($response) || \wp_remote_retrieve_response_code($response) !== 200) {
                        $broken[] = [
                            'post_id'    => $post->ID,
                            'post_title' => $post->post_title,
                            'image_url'  => $src,
                        ];
                        break;
                    }
                }
            }
        }

        if (empty($broken)) {
            $result = [
                'success' => true,
                'message' => \esc_html__('No broken images found in your posts!', 'sentient-ai'),
                'data'    => ['count' => 0],
            ];
            \set_transient($cache_key, $result, HOUR_IN_SECONDS);
            return $result;
        }

        $message = \sprintf(
            \esc_html__('Found %d post(s) with broken images:', 'sentient-ai'),
            count($broken)
        );

        $list = [];
        foreach ($broken as $item) {
            $list[] = \sprintf(
                '"%s" (ID: %d)',
                $item['post_title'],
                $item['post_id']
            );
        }

        $result = [
            'success' => true,
            'message' => $message . ' ' . implode(', ', $list),
            'data'    => ['count' => count($broken), 'items' => $broken],
        ];
        \set_transient($cache_key, $result, HOUR_IN_SECONDS);
        return $result;
    }

    /**
     * List or search posts
     *
     * @param string $query
     * @return array
     */
    public static function list_posts($query = '') {
        // Extract search term from query
        $search = '';
        if (preg_match('/(?:about|called|named|titled|containing)\s+(.+)/i', $query, $matches)) {
            $search = $matches[1];
        }

        $post_types = ['post', 'page'];
        $total_count = 0;
        foreach ($post_types as $pt) {
            $counts = \wp_count_posts($pt);
            $total_count += isset($counts->publish) ? (int) $counts->publish : 0;
        }

        $args = [
            'post_type'      => $post_types,
            'posts_per_page' => 100,
            'post_status'    => 'publish',
        ];

        if ($search) {
            $args['s'] = $search;
        }

        $posts = \get_posts($args);
        $returned = count($posts);

        if ($returned === 0) {
            return [
                'success' => true,
                'message' => $search
                    ? \sprintf(\esc_html__('No posts found matching "%s".', 'sentient-ai'), $search)
                    : \esc_html__('No posts found.', 'sentient-ai'),
                'data' => ['count' => 0],
            ];
        }

        $list = [];
        foreach ($posts as $post) {
            $list[] = \sprintf(
                '#%d: %s (%s)',
                $post->ID,
                $post->post_title,
                \gmdate('M j, Y', strtotime($post->post_date))
            );
        }

        if ($returned < $total_count) {
            $message = \sprintf(
                \esc_html__('Found %d post(s) (showing %d):', 'sentient-ai'),
                $total_count,
                $returned
            );
        } else {
            $message = \sprintf(
                \esc_html__('Found %d post(s):', 'sentient-ai'),
                $returned
            );
        }

        return [
            'success' => true,
            'message' => $message . "\n" . implode("\n", $list),
            'data'    => ['count' => $returned, 'total' => $total_count, 'posts' => $list],
        ];
    }

    /**
     * Create a new post (draft)
     *
     * @param string $query
     * @return array
     */
    public static function create_post($query = '') {
        // Extract title from query
        $title = '';
        if (preg_match('/(?:about|called|named|titled)\s+(.+)/i', $query, $matches)) {
            $title = trim($matches[1]);
        } else {
            // Use query as title
            $title = preg_replace('/^(create|write|new|draft)\s+(post|page)\s*/i', '', $query);
            $title = trim($title);
        }

        if (empty($title)) {
            return [
                'success' => false,
                'message' => \esc_html__('Please specify a title for the post. Example: "Create a page about pricing"', 'sentient-ai'),
            ];
        }

        $post_type = (stripos($query, 'page') !== false) ? 'page' : 'post';

        $post_id = \wp_insert_post([
            'post_title'   => $title,
            'post_content' => '',
            'post_type'    => $post_type,
            'post_status'  => 'draft',
        ]);

        if (\is_wp_error($post_id)) {
            return [
                'success' => false,
                'message' => \esc_html__('Failed to create post.', 'sentient-ai') . ' ' . $post_id->get_error_message(),
            ];
        }

        $edit_url = \admin_url("post.php?post={$post_id}&action=edit");

        return [
            'success' => true,
            'message' => \sprintf(
                \esc_html__('Created %s "%s" as draft. [Edit](%s)', 'sentient-ai'),
                $post_type,
                $title,
                $edit_url
            ),
            'data'    => ['post_id' => $post_id, 'post_type' => $post_type, 'title' => $title],
        ];
    }

    /**
     * Check for security vulnerabilities
     *
     * @return array
     */
    public static function check_security() {
        $issues = [];

        // Check WordPress version
        global $wp_version;
        $latest_version = \get_bloginfo('version');
        if (version_compare($wp_version, '6.0', '<')) {
            $issues[] = \sprintf(
                \esc_html__('WordPress %s is outdated. Consider updating.', 'sentient-ai'),
                $wp_version
            );
        }

        // Check PHP version
        if (version_compare(PHP_VERSION, '8.0', '<')) {
            $issues[] = \sprintf(
                \esc_html__('PHP %s is outdated. PHP 8.0+ recommended.', 'sentient-ai'),
                PHP_VERSION
            );
        }

        // Check for debug mode
        if (\defined('WP_DEBUG') && WP_DEBUG) {
            $issues[] = \esc_html__('WP_DEBUG is enabled. Disable in production.', 'sentient-ai');
        }

        // Check file permissions
        $upload_dir = \wp_upload_dir();
        if (!isset($upload_dir['basedir'])) {
            $issues[] = \esc_html__('Upload directory not configured.', 'sentient-ai');
        }

        // Check for SSL
        if (!\is_ssl() && \get_option('siteurl') === \get_option('home')) {
            $issues[] = \esc_html__('Site is not using SSL. HTTPS recommended.', 'sentient-ai');
        }

        if (empty($issues)) {
            return [
                'success' => true,
                'message' => \esc_html__('Security check passed! No issues found.', 'sentient-ai'),
                'data'    => ['issues' => []],
            ];
        }

        return [
            'success' => true,
            'message' => \sprintf(
                \esc_html__('Found %d potential security issue(s):', 'sentient-ai'),
                count($issues)
            ) . "\n• " . implode("\n• ", $issues),
            'data'    => ['issues' => $issues],
        ];
    }

    /**
     * Clear site cache (transients)
     *
     * @return array
     */
    public static function clear_cache() {
        global $wpdb;

        $cleared = 0;

        // Delete expired plugin transients only (not site-wide)
        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < UNIX_TIMESTAMP()",
                '_transient_timeout_sentient_ai_%'
            )
        );
        if ($result !== false) {
            $cleared += $result;
        }

        // Delete orphaned plugin transients only
        $result = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s
                 AND option_name NOT IN (
                     SELECT CONCAT('_transient_timeout_', SUBSTRING(option_name, 12))
                     FROM (SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s) AS t
                 )",
                '_transient_sentient_ai_%',
                '_transient_timeout_sentient_ai_%',
                '_transient_sentient_ai_%'
            )
        );
        if ($result !== false) {
            $cleared += $result;
        }

        return [
            'success' => true,
            'message' => \sprintf(
                \esc_html__('Cache cleared! Removed %d plugin transients.', 'sentient-ai'),
                $cleared
            ),
            'data'    => ['transients_cleared' => $cleared],
        ];
    }

    /**
     * Get site statistics
     *
     * @return array
     */
    public static function get_stats() {
        $post_count = \wp_count_posts();
        $page_count = \wp_count_posts('page');
        $comment_count = \wp_count_comments();
        $user_count = \count_users();

        $stats = [
            'posts'        => $post_count->publish ?? 0,
            'pages'        => $page_count->publish ?? 0,
            'drafts'       => ($post_count->draft ?? 0) + ($page_count->draft ?? 0),
            'comments'     => $comment_count->approved ?? 0,
            'pending_comments' => $comment_count->moderated ?? 0,
            'users'        => $user_count['total_users'] ?? 0,
            'categories'   => wp_count_terms('category', ['hide_empty' => false]) ?: 0,
            'tags'         => wp_count_terms('post_tag', ['hide_empty' => false]) ?: 0,
            'media'        => wp_count_posts('attachment')->inherit ?? 0,
        ];

        $message = \sprintf(
            \esc_html__('Site Overview: %d posts, %d pages, %d drafts, %d comments (%d pending), %d users, %d media files', 'sentient-ai'),
            $stats['posts'],
            $stats['pages'],
            $stats['drafts'],
            $stats['comments'],
            $stats['pending_comments'],
            $stats['users'],
            $stats['media']
        );

        return [
            'success' => true,
            'message' => $message,
            'data'    => $stats,
        ];
    }

    /**
     * Check site health
     *
     * @return array
     */
    public static function check_health() {
        global $wp_version;

        $info = [
            'wordpress_version' => $wp_version,
            'php_version'       => PHP_VERSION,
            'mysql_version'     => '',
            'server_software'   => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'memory_limit'      => \ini_get('memory_limit'),
            'upload_max_size'   => \ini_get('upload_max_filesize'),
            'post_max_size'     => \ini_get('post_max_size'),
            'max_execution_time' => \ini_get('max_execution_time'),
            'theme'             => wp_get_theme()->get('Name'),
            'active_plugins'    => count(\get_option('active_plugins', [])),
        ];

        // Get MySQL version
        global $wpdb;
        $mysql_version = $wpdb->get_var("SELECT VERSION()");
        $info['mysql_version'] = $mysql_version ?: 'Unknown';

        $message = \sprintf(
            \esc_html__('WordPress %s | PHP %s | MySQL %s | Memory: %s | Active plugins: %d', 'sentient-ai'),
            $info['wordpress_version'],
            $info['php_version'],
            $info['mysql_version'],
            $info['memory_limit'],
            $info['active_plugins']
        );

        return [
            'success' => true,
            'message' => $message,
            'data'    => $info,
        ];
    }

    /**
     * Get FAQ statistics
     *
     * @return array
     */
    public static function manage_faqs() {
        global $wpdb;
        $table = $wpdb->prefix . 'posts';

        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE post_type = %s AND post_status = %s",
                'sentient_ai_faq',
                'publish'
            )
        );

        $with_keywords = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                 WHERE p.post_type = %s AND p.post_status = %s AND pm.meta_key = '_sentient_ai_faq_keywords' AND pm.meta_value != ''",
                'sentient_ai_faq',
                'publish'
            )
        );

        return [
            'success' => true,
            'message' => \sprintf(
                \esc_html__('FAQ Database: %d total FAQs, %d with keywords configured', 'sentient-ai'),
                $total,
                $with_keywords
            ),
            'data' => [
                'total'        => $total,
                'with_keywords' => $with_keywords,
            ],
        ];
    }

    /**
     * Get recent chat logs
     *
     * @return array
     */
    public static function check_logs() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $recent = $wpdb->get_results(
            "SELECT query, response_type, created_at FROM {$table_name} ORDER BY created_at DESC LIMIT 5"
        );

        $total = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");

        if (empty($recent)) {
            return [
                'success' => true,
                'message' => \esc_html__('No chat logs yet.', 'sentient-ai'),
                'data'    => ['total' => 0],
            ];
        }

        $list = [];
        foreach ($recent as $log) {
            $list[] = \sprintf(
                '[%s] %s (%s)',
                \gmdate('M j g:i A', strtotime($log->created_at)),
                \wp_trim_words($log->query, 8, '...'),
                $log->response_type
            );
        }

        return [
            'success' => true,
            'message' => \sprintf(
                \esc_html__('Total logs: %d. Recent 5:', 'sentient-ai'),
                $total
            ) . "\n" . implode("\n", $list),
            'data'    => ['total' => $total, 'recent' => $list],
        ];
    }

    /**
     * Generate schema markup for a post
     *
     * @param string $query
     * @return array
     */
    public static function generate_schema($query) {
        $post_id = 0;
        $schema_type = '';

        if (\preg_match('/(?:post|page)\s+(?:id\s+)?(\d+)/i', $query, $m)) {
            $post_id = (int) $m[1];
        } elseif (\preg_match('/(?:about|for|for post|for page)\s+(.+)/i', $query, $m)) {
            $title = trim($m[1]);
            $posts = \get_posts([
                's'         => $title,
                'post_type' => ['post', 'page'],
                'numberposts' => 1,
            ]);
            if (!empty($posts)) {
                $post_id = $posts[0]->ID;
            }
        }

        if (\preg_match('/(?:type|as)\s+(article|faq|howto|product|event|organization|person|video|local\s*business)/i', $query, $m)) {
            $type_map = [
                'article'         => 'Article',
                'faq'             => 'FAQPage',
                'howto'           => 'HowTo',
                'product'         => 'Product',
                'event'           => 'Event',
                'organization'    => 'Organization',
                'person'          => 'Person',
                'video'           => 'VideoObject',
                'local business'  => 'LocalBusiness',
            ];
            $schema_type = $type_map[strtolower($m[1])] ?? '';
        }

        if (!$post_id) {
            return [
                'success' => false,
                'message' => \esc_html__('Please specify a post ID or title. Example: "generate schema for post 42" or "add schema for my blog post about WordPress".', 'sentient-ai'),
                'data'    => null,
            ];
        }

        $result = \SentientAi\Schema_Generator::generate_schema($post_id, $schema_type, 'auto');

        if ($result['success']) {
            $post = \get_post($post_id);
            return [
                'success' => true,
                'message' => \sprintf(
                    \esc_html__('Schema "%s" generated for "%s". View it at %s', 'sentient-ai'),
                    $result['type'],
                    $post->post_title,
                    \get_edit_post_link($post_id, 'raw')
                ),
                'data'    => ['post_id' => $post_id, 'schema_type' => $result['type']],
            ];
        }

        return [
            'success' => false,
            'message' => $result['message'],
            'data'    => null,
        ];
    }

    /**
     * List schema status across posts
     *
     * @return array
     */
    public static function list_schema_status() {
        $status = \SentientAi\Schema_Generator::get_schema_status();

        $msg = \sprintf(
            \esc_html__('Schema Status: %d posts with schema, %d without (out of %d total).', 'sentient-ai'),
            $status['with_schema'],
            $status['without_schema'],
            $status['total']
        );

        if (!empty($status['by_type'])) {
            $msg .= "\n\n" . \esc_html__('By type:', 'sentient-ai') . "\n";
            foreach ($status['by_type'] as $type => $count) {
                $msg .= "- {$type}: {$count->count}\n";
            }
        }

        $msg .= "\n" . \sprintf(
            \esc_html__('Manage schemas at %s', 'sentient-ai'),
            \admin_url('admin.php?page=sentientai-tools&sub_tab=schema')
        );

        return [
            'success' => true,
            'message' => $msg,
            'data'    => $status,
        ];
    }

    /**
     * Validate schema for a post
     *
     * @param string $query
     * @return array
     */
    public static function validate_schema($query) {
        $post_id = 0;

        if (\preg_match('/(?:post|page)\s+(?:id\s+)?(\d+)/i', $query, $m)) {
            $post_id = (int) $m[1];
        } elseif (\preg_match('/(?:for|of)\s+(.+)/i', $query, $m)) {
            $title = trim($m[1]);
            $posts = \get_posts([
                's'         => $title,
                'post_type' => ['post', 'page'],
                'numberposts' => 1,
            ]);
            if (!empty($posts)) {
                $post_id = $posts[0]->ID;
            }
        }

        if (!$post_id) {
            return [
                'success' => false,
                'message' => \esc_html__('Please specify a post ID or title. Example: "validate schema for post 42".', 'sentient-ai'),
                'data'    => null,
            ];
        }

        $schema_data = \get_post_meta($post_id, '_schema_data', true);
        if (empty($schema_data)) {
            return [
                'success' => false,
                'message' => \esc_html__('No schema found for this post.', 'sentient-ai'),
                'data'    => null,
            ];
        }

        $result = \SentientAi\Schema_Generator::validate_schema($schema_data);
        $post = \get_post($post_id);

        if ($result['valid']) {
            $msg = \sprintf(\esc_html__('Schema for "%s" is valid!', 'sentient-ai'), $post->post_title);
        } else {
            $msg = \sprintf(\esc_html__('Schema for "%s" has issues:', 'sentient-ai'), $post->post_title) . "\n";
            foreach ($result['errors'] as $err) {
                $msg .= "- {$err}\n";
            }
        }

        if (!empty($result['warnings'])) {
            $msg .= "\n" . \esc_html__('Warnings:', 'sentient-ai') . "\n";
            foreach ($result['warnings'] as $warn) {
                $msg .= "- {$warn}\n";
            }
        }

        return [
            'success' => $result['valid'],
            'message' => $msg,
            'data'    => $result,
        ];
    }
}
