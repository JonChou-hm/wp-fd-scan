<?php
/**
 * Link Whisperer Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

class Link_Whisperer
{
    /**
     * Constructor
     */
    public function __construct()
    {
        if (is_admin()) {
            // Post columns
            add_filter('manage_post_posts_columns', [$this, 'add_links_column']);
            add_action('manage_post_posts_custom_column', [$this, 'render_links_column_content'], 10, 2);

            // Page columns
            add_filter('manage_page_posts_columns', [$this, 'add_links_column']);
            add_action('manage_page_posts_custom_column', [$this, 'render_links_column_content'], 10, 2);

            // Product columns
            add_filter('manage_edit-product_columns', [$this, 'add_links_column']);
            add_action('manage_product_posts_custom_column', [$this, 'render_product_links_column_content'], 10, 2);

            // Filters in posts list
            add_action('restrict_manage_posts', [$this, 'add_orphan_filter_dropdown']);
            add_action('pre_get_posts', [$this, 'filter_posts_by_links_count']);
        }

        // Recalculate links count on save_post
        add_action('save_post', [$this, 'recalculate_links_on_save'], 20, 2);
    }
    /**
     * Scan site content for internal linking opportunities.
     */
    public function scan_opportunities(): array
    {
        // 1. Get all targets that have focus keywords
        $targets = [];

        // Singular targets (posts, pages, products)
        $posts_query = new \WP_Query([
            'post_type'      => ['post', 'page', 'product'],
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Meta query required to find posts missing SEO metadata; runs in admin context only.
            'meta_query'     => [
                [
                    'key'     => '_ruxoseo_focus_keyword',
                    'compare' => 'EXISTS',
                ],
            ],
        ]);

        if (!empty($posts_query->posts)) {
            foreach ($posts_query->posts as $p) {
                $kw = get_post_meta($p->ID, '_ruxoseo_focus_keyword', true);
                if (!empty(trim($kw))) {
                    $targets[] = [
                        'id'        => $p->ID,
                        'title'     => $p->post_title,
                        'type'      => $p->post_type,
                        'url'       => get_permalink($p->ID),
                        'keyword'   => trim($kw),
                        'is_term'   => false,
                    ];
                }
            }
        }

        // Term targets (product_cat, category)
        $taxonomies = ['product_cat', 'category'];
        foreach ($taxonomies as $tax) {
            if (!taxonomy_exists($tax)) {
                continue;
            }
            $terms = get_terms([
                'taxonomy'   => $tax,
                'hide_empty' => false,
            ]);
            if (!is_wp_error($terms) && !empty($terms)) {
                foreach ($terms as $term) {
                    $kw = get_term_meta($term->term_id, '_ruxoseo_focus_keyword', true);
                    if (empty($kw)) {
                        $kw = get_term_meta($term->term_id, '_ruxoseo_cat_keyword', true); // fallback
                    }
                    if (!empty(trim($kw))) {
                        $term_link = get_term_link($term);
                        if (!is_wp_error($term_link)) {
                            $targets[] = [
                                'id'        => $term->term_id,
                                'title'     => $term->name,
                                'type'      => $tax,
                                'url'       => $term_link,
                                'keyword'   => trim($kw),
                                'is_term'   => true,
                            ];
                        }
                    }
                }
            }
        }

        if (empty($targets)) {
            return [];
        }

        $targets = apply_filters('ruxoseo_link_whisperer_targets', $targets);

        // 2. Query source posts to scan (limit to last 200 posts/pages/products to keep performance fast)
        $sources_query = new \WP_Query([
            'post_type'      => ['post', 'page', 'product'],
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        $opportunities = [];

        if (!empty($sources_query->posts)) {
            foreach ($sources_query->posts as $source) {
                $content = $source->post_content;
                if (empty(trim($content))) {
                    continue;
                }

                // Check each target against this source content
                foreach ($targets as $target) {
                    // Do not link to self
                    if (!$target['is_term'] && (int)$source->ID === (int)$target['id']) {
                        continue;
                    }

                    $kw = $target['keyword'];
                    if (strlen($kw) < 3) {
                        continue;
                    }

                    // Check if keyword already has a link to this target URL in the source content
                    if (stripos($content, $target['url']) !== false || stripos($content, esc_url($target['url'])) !== false) {
                        continue;
                    }

                    // Regex to find occurrences outside HTML tags and attributes
                    $esc_kw = preg_quote($kw, '/');
                    $pattern = '/(<a[^>]*>.*?<\/a>|<[^>]+>)|((?<![a-zA-Z0-9_ăâîșțĂÂÎȘȚ])' . $esc_kw . '(?![a-zA-Z0-9_ăâîșțĂÂÎȘȚ]))/iu';

                    if (preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
                        foreach ($matches[2] as $match) {
                            if ($match[0] !== '') {
                                $offset = $match[1];
                                // Extract context
                                $start = max(0, $offset - 60);
                                $length = strlen($match[0]) + 120;
                                $snippet = substr($content, $start, $length);
                                
                                $clean_snippet = wp_strip_all_tags($snippet);
                                $highlighted = preg_replace(
                                    '/((?<![a-zA-Z0-9_ăâîșțĂÂÎȘȚ])' . $esc_kw . '(?![a-zA-Z0-9_ăâîșțĂÂÎȘȚ]))/iu',
                                    '<mark>$1</mark>',
                                    $clean_snippet
                                );

                                $opportunities[] = [
                                    'source_id'    => $source->ID,
                                    'source_title' => $source->post_title,
                                    'source_type'  => $source->post_type,
                                    'source_url'   => get_permalink($source->ID),
                                    'keyword'      => $kw,
                                    'target_id'    => $target['id'],
                                    'target_type'  => $target['type'],
                                    'target_title' => $target['title'],
                                    'target_url'   => $target['url'],
                                    'context'      => '...' . trim($highlighted) . '...',
                                ];

                                // Only keep first match per target per source
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $opportunities;
    }

    /**
     * Apply a link suggestion: replace keyword in source content with link to target.
     */
    public function apply_link(int $source_id, string $keyword, string $target_url): bool
    {
        $source = get_post($source_id);
        if (!$source) {
            return false;
        }

        $content = $source->post_content;
        $esc_kw = preg_quote($keyword, '/');
        
        // Regex to replace only the first occurrence of the keyword outside HTML tags
        $pattern = '/(<a[^>]*>.*?<\/a>|<[^>]+>)|((?<![a-zA-Z0-9_ăâîșțĂÂÎȘȚ])' . $esc_kw . '(?![a-zA-Z0-9_ăâîșțĂÂÎȘȚ]))/iu';

        $replaced = false;
        $new_content = preg_replace_callback($pattern, function($matches) use (&$replaced, $target_url, $keyword) {
            if (!empty($matches[1])) {
                return $matches[1];
            }
            if (!$replaced && !empty($matches[2])) {
                $replaced = true;
                return '<a href="' . esc_url($target_url) . '">' . esc_html($matches[2]) . '</a>';
            }
            return $matches[0];
        }, $content);

        if ($replaced) {
            $updated_post = [
                'ID'           => $source_id,
                'post_content' => $new_content,
            ];
            $res = wp_update_post($updated_post);
            return !is_wp_error($res);
        }

        return false;
    }

    /**
     * Add Links Column
     */
    public function add_links_column($columns)
    {
        $columns['ruxoseo_incoming_links'] = '🔗 Link-uri primite';
        return $columns;
    }

    /**
     * Render Links Column Content
     */
    public function render_links_column_content($column_name, $post_id)
    {
        if ($column_name === 'ruxoseo_incoming_links') {
            $count = $this->get_incoming_links_count($post_id);
            if ($count === 0) {
                echo '<span class="badge danger" style="background:#d63638; color:#fff; padding:3px 8px; border-radius:10px; font-weight:bold; font-size:11px;">Orfan 🧟</span>';
            } else {
                echo '<span style="font-weight:bold; font-size:13px; color:#2271b1;">🔗 ' . intval($count) . '</span>';
            }
        }
    }

    /**
     * Render Product Links Column Content (WooCommerce product list)
     */
    public function render_product_links_column_content($column_name, $post_id)
    {
        $this->render_links_column_content($column_name, $post_id);
    }

    /**
     * Get Incoming Links Count (with lazy cache)
     */
    public function get_incoming_links_count($post_id)
    {
        $count = get_post_meta($post_id, '_ruxoseo_incoming_links', true);
        if ($count === '') {
            $count = $this->recalculate_incoming_links($post_id);
        }
        return (int)$count;
    }

    /**
     * Recalculate Incoming Links Count
     */
    public function recalculate_incoming_links($post_id)
    {
        $url = get_permalink($post_id);
        if (empty($url)) {
            return 0;
        }

        $path = wp_parse_url($url, PHP_URL_PATH);
        if (empty($path)) {
            return 0;
        }

        global $wpdb;

        $escaped_url = esc_sql($wpdb->esc_like($url));
        $escaped_path = esc_sql($wpdb->esc_like($path));

        $query = "
            SELECT COUNT(ID) 
            FROM {$wpdb->posts} 
            WHERE post_status = 'publish' 
            AND post_type IN ('post', 'page', 'product', 'ruxo_location')
            AND ID != %d
            AND (
                post_content LIKE %s 
                OR post_content LIKE %s
            )
        ";
        
        $sql = $wpdb->prepare(
            $query, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static string with %d/%s placeholders built above.
            $post_id, 
            '%' . $escaped_url . '%', 
            '%' . $escaped_path . '%'
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above.
        $count = (int)$wpdb->get_var($sql);

        update_post_meta($post_id, '_ruxoseo_incoming_links', $count);

        return $count;
    }

    /**
     * Recalculate Links on Save
     */
    public function recalculate_links_on_save($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!in_array($post->post_type, ['post', 'page', 'product', 'ruxo_location'], true)) {
            return;
        }

        $this->recalculate_incoming_links($post_id);

        $content = $post->post_content;
        preg_match_all('/href=["\']([^"\']+)["\']/i', $content, $matches);

        if (!empty($matches[1])) {
            $home_url = home_url();
            foreach ($matches[1] as $url) {
                if (strpos($url, $home_url) !== false || strpos($url, '/') === 0) {
                    $target_post_id = url_to_postid($url);
                    if ($target_post_id && $target_post_id !== $post_id) {
                        $this->recalculate_incoming_links($target_post_id);
                    }
                }
            }
        }
    }

    /**
     * Add Orphan Filter Dropdown
     */
    public function add_orphan_filter_dropdown()
    {
        global $pagenow;
        if ($pagenow !== 'edit.php') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filter value.
        $selected = isset($_GET['ruxoseo_orphan_filter']) ? sanitize_text_field(wp_unslash($_GET['ruxoseo_orphan_filter'])) : '';
        ?>
        <select name="ruxoseo_orphan_filter">
            <option value=""><?php esc_html_e('Filter by incoming links', 'ruxoseo'); ?></option>
            <option value="orphan" <?php selected($selected, 'orphan'); ?>>🧟 Pagini Orfane (0 Link-uri)</option>
            <option value="linked" <?php selected($selected, 'linked'); ?>>🔗 Pagini cu link-uri (>0)</option>
        </select>
        <?php
    }

    /**
     * Filter Posts by Links Count
     */
    public function filter_posts_by_links_count($query)
    {
        global $pagenow;
        if (!is_admin() || $pagenow !== 'edit.php' || !$query->is_main_query()) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Standard admin list filter (WP_Query pre_get_posts); read-only, no state change.
        if (isset($_GET['ruxoseo_orphan_filter']) && !empty($_GET['ruxoseo_orphan_filter'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filter value.
            $filter = sanitize_text_field(wp_unslash($_GET['ruxoseo_orphan_filter']));
            
            if ($filter === 'orphan') {
                $meta_query = [
                    'relation' => 'OR',
                    [
                        'key'     => '_ruxoseo_incoming_links',
                        'value'   => '0',
                        'compare' => '=',
                    ],
                    [
                        'key'     => '_ruxoseo_incoming_links',
                        'compare' => 'NOT EXISTS',
                    ]
                ];
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Meta query required to find posts missing SEO metadata; runs in admin context only.
                $query->set('meta_query', $meta_query);
            } elseif ($filter === 'linked') {
                $meta_query = [
                    [
                        'key'     => '_ruxoseo_incoming_links',
                        'value'   => '0',
                        'compare' => '>',
                        'type'    => 'NUMERIC',
                    ]
                ];
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Meta query required to find posts missing SEO metadata; runs in admin context only.
                $query->set('meta_query', $meta_query);
            }
        }
    }
}
