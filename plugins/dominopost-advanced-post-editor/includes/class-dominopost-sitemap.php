<?php
/**
 * DominoPost XML Sitemap Engine
 *
 * Generates XML Sitemaps with beautiful XSL stylesheets for search engines and visitors.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_Sitemap
{
    const OPTION_KEY = 'dominopost_sitemap_options';

    public function __construct()
    {
        // Core sitemap registration & rewrite
        add_action('init', array($this, 'register_rewrite_rules'));
        add_filter('query_vars', array($this, 'register_query_vars'));
        add_action('parse_request', array($this, 'intercept_request'));
        add_action('template_redirect', array($this, 'render_sitemap'), 0);

        // Whether another SEO plugin already provides sitemaps can only be known once ALL plugins
        // have loaded (DominoPost loads before Yoast / Rank Math), so decide on 'init'.
        add_action('init', array($this, 'boot'), 0);

        // Post status transitions to ping search engines
        add_action('transition_post_status', array($this, 'on_post_status_change'), 10, 3);

        // Admin AJAX endpoints
        add_action('wp_ajax_dominopost_get_sitemap_preview', array($this, 'ajax_get_sitemap_preview'));
        add_action('wp_ajax_dominopost_ping_search_engines', array($this, 'ajax_ping_search_engines'));
        add_action('wp_ajax_dominopost_scan_existing_sitemaps', array($this, 'ajax_scan_existing_sitemaps'));
    }

    public function boot()
    {
        if ($this->is_enabled()) {
            add_filter('wp_sitemaps_enabled', '__return_false');
            add_filter('robots_txt', array($this, 'add_sitemap_to_robots_txt'), PHP_INT_MAX, 2); // last, so other plugins' Sitemap lines can be replaced in override mode
            return;
        }
        // Another plugin provides the sitemap: DominoPost stays completely out of the way.
    }

    /**
     * Activation logic: set default options and trigger rewrite flush
     */
    public static function activate()
    {
        $existing = get_option(self::OPTION_KEY, false);
        if ($existing === false) {
            $detected = self::detect_existing_sitemap(true);
            // Default to enabled ONLY IF no existing sitemap was found on the website!
            $initial_enabled = ($detected['found']) ? '0' : '1';

            $defaults = array(
                'enabled'             => $initial_enabled,
                'override_external'   => '0',
                'post_types'          => array('post', 'page', 'product'),
                'taxonomies'          => array('category', 'post_tag'),
                'include_images'      => '1',
                'max_entries'         => 500,
                'exclude_ids'         => '',
                'ping_search_engines' => '1',
                'last_ping'           => 0,
            );
            update_option(self::OPTION_KEY, $defaults);
        }

        // Flush rewrite rules on next load safely
        update_option('dominopost_flush_sitemap_rewrite', '1');
    }

    /**
     * Get sitemap options with defaults
     */
    public static function get_options()
    {
        $defaults = array(
            'enabled'             => '1',
            'override_external'   => '0',
            'post_types'          => array('post', 'page'),
            'taxonomies'          => array('category', 'post_tag'),
            'include_images'      => '1',
            'max_entries'         => 500,
            'exclude_ids'         => '',
            'ping_search_engines' => '1',
            'last_ping'           => 0,
        );

        if (class_exists('WooCommerce')) {
            $defaults['post_types'][] = 'product';
        }

        $options = get_option(self::OPTION_KEY, array());
        return wp_parse_args($options, $defaults);
    }

    /**
     * Check if sitemaps are enabled
     */
    public static function is_enabled()
    {
        $options = self::get_options();
        $enabled = !empty($options['enabled']) && $options['enabled'] !== '0';
        if (!$enabled) {
            return false;
        }

        // If user explicitly chose to override external sitemaps, allow it
        if (!empty($options['override_external']) && $options['override_external'] !== '0') {
            return true;
        }

        // Check if an external sitemap was found on the website
        $detected = self::detect_existing_sitemap();
        if ($detected['found']) {
            return false;
        }

        return true;
    }

    /**
     * Get public sitemap URL
     */
    public static function get_sitemap_url()
    {
        if (get_option('permalink_structure')) {
            return trailingslashit(home_url()) . 'sitemap.xml';
        }
        return add_query_arg('dominopost_sitemap', 'index', home_url('/'));
    }

    /**
     * Get XSL stylesheet URL
     */
    /**
     * Optional "pretty" stylesheet reference for sitemaps. OFF by default: Chrome and Edge no
     * longer support XSLT and show "This document cannot be formatted as intended" above the
     * sitemap. Search engines ignore the stylesheet, so nothing is lost.
     * Re-enable with: add_filter('dominopost_sitemap_use_xsl', '__return_true');
     */
    private static function stylesheet_pi()
    {
        if (!apply_filters('dominopost_sitemap_use_xsl', false)) {
            return '';
        }
        return '<?xml-stylesheet type="text/xsl" href="' . esc_url(self::get_xsl_url()) . '"?>' . "\n";
    }

    public static function get_xsl_url()
    {
        if (get_option('permalink_structure')) {
            return trailingslashit(home_url()) . 'sitemap.xsl';
        }
        return add_query_arg('dominopost_sitemap', 'xsl', home_url('/'));
    }

    /**
     * Register rewrite rules
     */
    public function register_rewrite_rules()
    {
        // While another SEO plugin provides the sitemap, DominoPost must not claim any sitemap URL:
        // our rules would otherwise swallow requests that belong to that plugin.
        $active = $this->is_enabled();

        if ($active) {
            add_rewrite_rule('^sitemap\.xml$', 'index.php?dominopost_sitemap=index', 'top');
            add_rewrite_rule('^sitemap_index\.xml$', 'index.php?dominopost_sitemap=index', 'top');
            add_rewrite_rule('^wp-sitemap\.xml$', 'index.php?dominopost_sitemap=index', 'top');
            add_rewrite_rule('^([a-zA-Z0-9_-]+)-sitemap([0-9]*)\.xml$', 'index.php?dominopost_sitemap=$matches[1]&dominopost_sitemap_page=$matches[2]', 'top');
            add_rewrite_rule('^sitemap\.xsl$', 'index.php?dominopost_sitemap=xsl', 'top');
        }

        // Flush when we start / stop being the provider, on request, or if our rule went missing.
        $rules   = get_option('rewrite_rules');
        $state   = $active ? '1' : '0';
        $changed = get_option('dominopost_sitemap_rules_state') !== $state;
        $missing = $active && is_array($rules) && !isset($rules['^sitemap\.xml$']);
        if ($changed || $missing || get_option('dominopost_flush_sitemap_rewrite') === '1') {
            delete_option('dominopost_flush_sitemap_rewrite');
            update_option('dominopost_sitemap_rules_state', $state, false);
            flush_rewrite_rules(false);
        }
    }
    /**
     * Register query vars
     */
    public function register_query_vars($vars)
    {
        $vars[] = 'dominopost_sitemap';
        $vars[] = 'dominopost_sitemap_page';
        return $vars;
    }

    /**
     * Intercept request as early fallback if rewrite rules fail on custom servers
     */
    public function intercept_request($wp)
    {
        if (!$this->is_enabled()) {
            return;
        }

        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        $uri = wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $uri = trim($uri, '/');
        $basename = basename($uri);

        if ($basename === 'sitemap.xml' || $basename === 'sitemap_index.xml' || $basename === 'wp-sitemap.xml') {
            $wp->query_vars['dominopost_sitemap'] = 'index';
        } elseif ($basename === 'sitemap.xsl') {
            $wp->query_vars['dominopost_sitemap'] = 'xsl';
        } elseif ($basename === 'video-sitemap.xml') {
            $wp->query_vars['dominopost_sitemap'] = 'video';
            $wp->query_vars['dominopost_sitemap_page'] = 1;
        } elseif ($basename === 'news-sitemap.xml') {
            $wp->query_vars['dominopost_sitemap'] = 'news';
            $wp->query_vars['dominopost_sitemap_page'] = 1;
        } elseif (preg_match('/^([a-zA-Z0-9_-]+)-sitemap([0-9]*)\.xml$/', $basename, $matches)) {
            $wp->query_vars['dominopost_sitemap'] = $matches[1];
            $wp->query_vars['dominopost_sitemap_page'] = !empty($matches[2]) ? intval($matches[2]) : 1;
        }

        // The site owner chose to override another plugin's sitemap. That plugin (e.g. Rank Math) answers
        // its own sitemap URLs before the page template loads, so answer first, right here, instead of
        // waiting for template_redirect. Otherwise some URLs would still come from the other plugin.
        $options = self::get_options();
        if (!empty($options['override_external']) && $options['override_external'] !== '0' && !empty($wp->query_vars['dominopost_sitemap'])) {
            $this->render_sitemap();
        }
    }

    /**
     * Render the sitemap or XSL stylesheet
     */
    public function render_sitemap()
    {
        $sitemap = get_query_var('dominopost_sitemap');
        $page    = intval(get_query_var('dominopost_sitemap_page'));

        // Fallback detection if query vars were not populated by rewrite engine
        if (empty($sitemap) && isset($_SERVER['REQUEST_URI'])) {
            $uri = wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
            $basename = basename(trim($uri, '/'));

            if ($basename === 'sitemap.xml' || $basename === 'sitemap_index.xml' || $basename === 'wp-sitemap.xml') {
                $sitemap = 'index';
            } elseif ($basename === 'sitemap.xsl') {
                $sitemap = 'xsl';
            } elseif ($basename === 'video-sitemap.xml') {
                $sitemap = 'video';
                $page    = 1;
            } elseif ($basename === 'news-sitemap.xml') {
                $sitemap = 'news';
                $page    = 1;
            } elseif (preg_match('/^([a-zA-Z0-9_-]+)-sitemap([0-9]*)\.xml$/', $basename, $matches)) {
                $sitemap = $matches[1];
                $page = !empty($matches[2]) ? intval($matches[2]) : 1;
            }
        }

        if (empty($sitemap)) {
            return;
        }

        if (!$this->is_enabled() && $sitemap !== 'xsl') {
            return;
        }

        global $wp_query;
        if (isset($wp_query)) {
            $wp_query->is_404 = false;
        }

        // Clean any output buffer from previous plugins
        while (ob_get_level()) {
            ob_end_clean();
        }

        if ($sitemap === 'xsl') {
            $this->output_xsl();
            exit;
        }

        if ($page < 1) {
            $page = 1;
        }

        // People in a browser get a styled page, search engines get the real XML.
        $html_view = $this->wants_html_view();

        status_header(200);
        header('HTTP/1.1 200 OK');
        header('X-Robots-Tag: noindex, follow', true);
        header('Vary: Accept');
        if ($html_view) {
            ob_start();
        } else {
            header('Content-Type: text/xml; charset=UTF-8');
            header('Cache-Control: public, max-age=3600');
        }

        if ($sitemap === 'index') {
            $this->output_sitemap_index();
        } elseif ($sitemap === 'video') {
            $this->output_video_sitemap($page);
        } elseif ($sitemap === 'news') {
            $this->output_news_sitemap();
        } else {
            $this->output_sub_sitemap($sitemap, $page);
        }

        if ($html_view) {
            $xml = ob_get_clean();
            if (!$this->output_html_view($xml)) {
                header('Content-Type: text/xml; charset=UTF-8');
                header('Cache-Control: public, max-age=3600');
                echo $xml;
            }
        }
        exit;
    }

    /**
     * Add Sitemap URL to robots.txt
     */
    public function add_sitemap_to_robots_txt($output, $public)
    {
        if ($this->is_enabled()) {
            // Override mode: the other plugin's sitemap URLs now serve DominoPost's sitemap too, so
            // drop their "Sitemap:" lines of this site and advertise just one.
            $options = self::get_options();
            if (!empty($options['override_external']) && $options['override_external'] !== '0') {
                $host   = (string) wp_parse_url(home_url(), PHP_URL_HOST);
                $output = preg_replace('/^[ \t]*Sitemap:[ \t]*\S*' . preg_quote($host, '/') . '\S*\.xml[ \t]*\r?\n?/mi', '', $output);
            }
            $sitemap_url = self::get_sitemap_url();
            $output .= "\n# DominoPost XML Sitemap\n";
            $output .= "Sitemap: " . esc_url($sitemap_url) . "\n";
        }
        return $output;
    }

    /**
     * Output Sitemap Index XML
     */
    private function output_sitemap_index()
    {
        $options = self::get_options();

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo self::stylesheet_pi();
        echo "<!-- XML Sitemap generated by DominoPost - Next-Gen WordPress Content & SEO Ecosystem -->\n";
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        $post_types = isset($options['post_types']) && is_array($options['post_types']) ? $options['post_types'] : array('post', 'page');
        $max_entries = isset($options['max_entries']) ? max(10, intval($options['max_entries'])) : 500;

        foreach ($post_types as $pt) {
            if (!post_type_exists($pt)) {
                continue;
            }

            $count = $this->count_published_posts($pt);
            if ($count <= 0) {
                continue;
            }

            $total_pages = max(1, (int) ceil($count / $max_entries));
            $lastmod = $this->get_latest_modified_date($pt);

            for ($p = 1; $p <= $total_pages; $p++) {
                $page_suffix = ($total_pages > 1) ? $p : '';
                $url = $this->get_sub_sitemap_url($pt, $page_suffix);

                echo "  <sitemap>\n";
                echo "    <loc>" . esc_url($url) . "</loc>\n";
                if ($lastmod) {
                    echo "    <lastmod>" . esc_html($lastmod) . "</lastmod>\n";
                }
                echo "  </sitemap>\n";
            }
        }

        // Taxonomies
        $taxonomies = isset($options['taxonomies']) && is_array($options['taxonomies']) ? $options['taxonomies'] : array('category', 'post_tag');
        foreach ($taxonomies as $tax) {
            if (!taxonomy_exists($tax)) {
                continue;
            }

            $term_count = wp_count_terms(array('taxonomy' => $tax, 'hide_empty' => true));
            if (is_wp_error($term_count) || $term_count <= 0) {
                continue;
            }

            $url = $this->get_sub_sitemap_url($tax);
            $lastmod = $this->get_latest_taxonomy_modified_date($tax);

            echo "  <sitemap>\n";
            echo "    <loc>" . esc_url($url) . "</loc>\n";
            if ($lastmod) {
                echo "    <lastmod>" . esc_html($lastmod) . "</lastmod>\n";
            }
            echo "  </sitemap>\n";
        }

        echo '</sitemapindex>';
    }

    /**
     * Output Sub-Sitemap XML (Post Type or Taxonomy)
     */
    private function output_sub_sitemap($type, $page = 1)
    {
        $options = self::get_options();
        $include_images = !empty($options['include_images']) && $options['include_images'] !== '0';

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo self::stylesheet_pi();
        echo "<!-- XML Sitemap generated by DominoPost - Next-Gen WordPress Content & SEO Ecosystem -->\n";

        if ($include_images) {
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        } else {
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        }

        if (post_type_exists($type)) {
            $this->output_post_type_urls($type, $page, $include_images);
        } elseif (taxonomy_exists($type)) {
            $this->output_taxonomy_urls($type);
        } else {
            // Unknown type
            echo '</urlset>';
            return;
        }

        echo '</urlset>';
    }

    /**
     * Output post URLs for a post type
     */
    private function output_post_type_urls($post_type, $page, $include_images)
    {
        $options = self::get_options();
        $max_entries = isset($options['max_entries']) ? max(10, intval($options['max_entries'])) : 500;
        $exclude_ids = $this->get_excluded_ids();

        // If page-sitemap and page 1, prepend homepage
        if ($post_type === 'page' && $page === 1) {
            $home_url = trailingslashit(home_url());
            $home_lastmod = $this->get_latest_modified_date('page');
            if (!$home_lastmod) {
                $home_lastmod = gmdate('Y-m-d\TH:i:sP');
            }

            echo "  <url>\n";
            echo "    <loc>" . esc_url($home_url) . "</loc>\n";
            echo "    <lastmod>" . esc_html($home_lastmod) . "</lastmod>\n";
            echo "    <changefreq>daily</changefreq>\n";
            echo "    <priority>1.0</priority>\n";
            echo "  </url>\n";
        }

        $args = array(
            'post_type'              => $post_type,
            'post_status'            => 'publish',
            'posts_per_page'         => $max_entries,
            'paged'                  => $page,
            'orderby'                => 'modified',
            'order'                  => 'DESC',
            'has_password'           => false,
            'post__not_in'           => $exclude_ids,
            'update_post_meta_cache' => $include_images,
            'update_post_term_cache' => false,
        );

        $query = new WP_Query($args);

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $post_id = get_the_ID();
                $permalink = get_permalink($post_id);

                // Skip if permalink is home URL and already printed
                if ($post_type === 'page' && trailingslashit($permalink) === trailingslashit(home_url())) {
                    continue;
                }

                $lastmod = get_post_modified_time('c', true, $post_id);
                $priority = $this->calculate_priority($post_type);
                $changefreq = $this->calculate_changefreq($post_type);

                echo "  <url>\n";
                echo "    <loc>" . esc_url($permalink) . "</loc>\n";
                if ($lastmod) {
                    echo "    <lastmod>" . esc_html($lastmod) . "</lastmod>\n";
                }
                echo "    <changefreq>" . esc_html($changefreq) . "</changefreq>\n";
                echo "    <priority>" . esc_html($priority) . "</priority>\n";

                // Images
                if ($include_images) {
                    $images = $this->get_post_images($post_id);
                    foreach ($images as $img) {
                        echo "    <image:image>\n";
                        echo "      <image:loc>" . esc_url($img['loc']) . "</image:loc>\n";
                        if (!empty($img['title'])) {
                            echo "      <image:title><![CDATA[" . $img['title'] . "]]></image:title>\n";
                        }
                        if (!empty($img['caption'])) {
                            echo "      <image:caption><![CDATA[" . $img['caption'] . "]]></image:caption>\n";
                        }
                        echo "    </image:image>\n";
                    }
                }

                echo "  </url>\n";
            }
            wp_reset_postdata();
        }
    }

    /**
     * Output taxonomy terms URLs
     */
    private function output_taxonomy_urls($taxonomy)
    {
        $terms = get_terms(array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => true,
        ));

        if (is_wp_error($terms) || empty($terms)) {
            return;
        }

        foreach ($terms as $term) {
            $link = get_term_link($term, $taxonomy);
            if (is_wp_error($link)) {
                continue;
            }

            $lastmod = $this->get_term_latest_modified_date($term->term_id, $taxonomy);

            echo "  <url>\n";
            echo "    <loc>" . esc_url($link) . "</loc>\n";
            if ($lastmod) {
                echo "    <lastmod>" . esc_html($lastmod) . "</lastmod>\n";
            }
            echo "    <changefreq>weekly</changefreq>\n";
            echo "    <priority>0.5</priority>\n";
            echo "  </url>\n";
        }
    }

    /**
     * Extract images from post (featured image + content images)
     */
    private function get_post_images($post_id)
    {
        $images = array();
        $seen = array();

        // 1. Featured Image
        if (has_post_thumbnail($post_id)) {
            $thumb_id = get_post_thumbnail_id($post_id);
            $img_src = wp_get_attachment_image_src($thumb_id, 'full');
            if ($img_src && !empty($img_src[0])) {
                $images[] = array(
                    'loc'     => $img_src[0],
                    'title'   => get_the_title($thumb_id),
                    'caption' => wp_get_attachment_caption($thumb_id),
                );
                $seen[$img_src[0]] = true;
            }
        }

        // 2. Content Images (max 5)
        $content = get_post_field('post_content', $post_id);
        if (!empty($content) && preg_match_all('/<img[^>]+src=[\'"]([^\'"]+)[\'"][^>]*>/i', $content, $matches)) {
            foreach ($matches[1] as $index => $src) {
                if (count($images) >= 5) {
                    break;
                }
                if (empty($src) || isset($seen[$src])) {
                    continue;
                }

                // Skip inline data URIs
                if (strpos($src, 'data:') === 0) {
                    continue;
                }

                // Resolve relative URLs
                if (strpos($src, 'http') !== 0) {
                    $src = site_url($src);
                }

                $title = '';
                if (preg_match('/alt=[\'"]([^\'"]*)[\'"]/i', $matches[0][$index], $alt_match)) {
                    $title = $alt_match[1];
                }

                $images[] = array(
                    'loc'     => $src,
                    'title'   => $title,
                    'caption' => '',
                );
                $seen[$src] = true;
            }
        }

        return $images;
    }

    /**
     * Calculate change frequency
     */
    private function calculate_changefreq($post_type)
    {
        switch ($post_type) {
            case 'page':
                return 'monthly';
            case 'product':
                return 'weekly';
            case 'post':
            default:
                return 'weekly';
        }
    }

    /**
     * Calculate priority
     */
    private function calculate_priority($post_type)
    {
        switch ($post_type) {
            case 'product':
                return '0.9';
            case 'post':
                return '0.8';
            case 'page':
                return '0.6';
            default:
                return '0.7';
        }
    }

    /**
     * Helper to get sub-sitemap URL
     */
    private function get_sub_sitemap_url($type, $page = '')
    {
        $slug = $type . '-sitemap' . $page . '.xml';
        if (get_option('permalink_structure')) {
            return trailingslashit(home_url()) . $slug;
        }
        $args = array('dominopost_sitemap' => $type);
        if (!empty($page)) {
            $args['dominopost_sitemap_page'] = $page;
        }
        return add_query_arg($args, home_url('/'));
    }

    /**
     * Count published posts
     */
    private function count_published_posts($post_type)
    {
        $counts = wp_count_posts($post_type);
        return isset($counts->publish) ? intval($counts->publish) : 0;
    }

    /**
     * Get latest modified date for a post type
     */
    private function get_latest_modified_date($post_type)
    {
        global $wpdb;
        $exclude_ids = $this->get_excluded_ids();
        $exclude_sql = '';
        if (!empty($exclude_ids)) {
            $exclude_sql = " AND ID NOT IN (" . implode(',', array_map('intval', $exclude_ids)) . ") ";
        }

        $date = $wpdb->get_var($wpdb->prepare(
            "SELECT post_modified_gmt FROM $wpdb->posts 
             WHERE post_type = %s AND post_status = 'publish' $exclude_sql 
             ORDER BY post_modified_gmt DESC LIMIT 1",
            $post_type
        ));

        if ($date && $date !== '0000-00-00 00:00:00') {
            return gmdate('Y-m-d\TH:i:sP', strtotime($date));
        }
        return null;
    }

    /**
     * Get latest modified date for posts in a taxonomy
     */
    private function get_latest_taxonomy_modified_date($taxonomy)
    {
        global $wpdb;
        $date = $wpdb->get_var($wpdb->prepare(
            "SELECT p.post_modified_gmt FROM $wpdb->posts p
             INNER JOIN $wpdb->term_relationships tr ON (p.ID = tr.object_id)
             INNER JOIN $wpdb->term_taxonomy tt ON (tr.term_taxonomy_id = tt.term_taxonomy_id)
             WHERE tt.taxonomy = %s AND p.post_status = 'publish'
             ORDER BY p.post_modified_gmt DESC LIMIT 1",
            $taxonomy
        ));

        if ($date && $date !== '0000-00-00 00:00:00') {
            return gmdate('Y-m-d\TH:i:sP', strtotime($date));
        }
        return gmdate('Y-m-d\TH:i:sP');
    }

    /**
     * Get latest modified date for posts in a specific term
     */
    private function get_term_latest_modified_date($term_id, $taxonomy)
    {
        global $wpdb;
        $date = $wpdb->get_var($wpdb->prepare(
            "SELECT p.post_modified_gmt FROM $wpdb->posts p
             INNER JOIN $wpdb->term_relationships tr ON (p.ID = tr.object_id)
             INNER JOIN $wpdb->term_taxonomy tt ON (tr.term_taxonomy_id = tt.term_taxonomy_id)
             WHERE tt.taxonomy = %s AND tt.term_id = %d AND p.post_status = 'publish'
             ORDER BY p.post_modified_gmt DESC LIMIT 1",
            $taxonomy,
            $term_id
        ));

        if ($date && $date !== '0000-00-00 00:00:00') {
            return gmdate('Y-m-d\TH:i:sP', strtotime($date));
        }
        return gmdate('Y-m-d\TH:i:sP');
    }

    /**
     * Parse excluded IDs
     */
    private function get_excluded_ids()
    {
        $options = self::get_options();
        $ids = array();
        if (!empty($options['exclude_ids'])) {
            $parts = explode(',', $options['exclude_ids']);
            foreach ($parts as $p) {
                $id = intval(trim($p));
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }
        // Allow other modules (e.g. the SEO Suite) to exclude noindex content.
        $ids = apply_filters('dominopost_sitemap_excluded_ids', $ids);
        return is_array($ids) ? $ids : array();
    }

    /**
     * Ping search engines on post publish or update
     */
    public function on_post_status_change($new_status, $old_status, $post)
    {
        if ($new_status !== 'publish' || wp_is_post_revision($post) || wp_is_post_autosave($post)) {
            return;
        }

        $options = self::get_options();
        if (empty($options['enabled']) || empty($options['ping_search_engines'])) {
            return;
        }

        // Avoid pinging more than once every 10 minutes
        $last_ping = isset($options['last_ping']) ? intval($options['last_ping']) : 0;
        if (time() - $last_ping < 600) {
            return;
        }

        $this->ping_search_engines();
    }

    /**
     * Execute ping to Google and Bing
     */
    public function ping_search_engines()
    {
        $sitemap_url = self::get_sitemap_url();
        $encoded_url = rawurlencode($sitemap_url);

        $endpoints = array(
            'Google' => 'https://www.google.com/ping?sitemap=' . $encoded_url,
            'Bing'   => 'https://www.bing.com/ping?sitemap=' . $encoded_url,
        );

        $results = array();
        foreach ($endpoints as $engine => $url) {
            $response = wp_remote_get($url, array(
                'timeout'   => 5,
                'blocking'  => false,
                'sslverify' => false,
            ));
            $results[$engine] = is_wp_error($response) ? false : true;
        }

        $options = self::get_options();
        $options['last_ping'] = time();
        update_option(self::OPTION_KEY, $options);

        return $results;
    }

    /**
     * AJAX handler to ping search engines manually
     */
    public function ajax_ping_search_engines()
    {
        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : (isset($_REQUEST['nonce']) ? $_REQUEST['nonce'] : '');
        if (!wp_verify_nonce($nonce, 'dominopost-admin-nonce')) {
            wp_send_json_error(array('message' => 'Invalid security token (nonce).'));
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $this->ping_search_engines();
        wp_send_json_success(array(
            'message' => 'Search engines pinged successfully with latest sitemap URL!',
            'time'    => wp_date('M j, Y g:i a', time()),
        ));
    }

    /**
     * Detect if an existing sitemap is active on the website
     * Checks:
     * 1. Active SEO / Sitemap plugins (instant)
     * 2. Physical static sitemap files in WordPress root directory (instant)
     * 3. Probing domain.com/sitemap.xml and sitemap_index.xml (network, only when requested)
     */
    public static function detect_existing_sitemap($force_refresh = false, $check_network = false)
    {
        $transient_key = 'dominopost_detected_external_sitemap';

        $result = array(
            'found'   => false,
            'source'  => '',
            'name'    => '',
            'url'     => '',
            'details' => '',
        );

        // 1. Check known active SEO plugins that provide XML sitemaps
        $known_plugins = array(
            'WPSEO_VERSION'          => array('name' => 'Yoast SEO', 'url' => home_url('/sitemap_index.xml')),
            'RANK_MATH_VERSION'      => array('name' => 'Rank Math SEO', 'url' => home_url('/sitemap_index.xml')),
            'AIOSEO_VERSION'         => array('name' => 'All in One SEO', 'url' => home_url('/sitemap.xml')),
            'SEOPRESS_VERSION'       => array('name' => 'SEOPress', 'url' => home_url('/sitemaps.xml')),
            'SM_VERSION'             => array('name' => 'XML Sitemap Generator', 'url' => home_url('/sitemap.xml')),
            'SLIM_SEO_VER'           => array('name' => 'Slim SEO', 'url' => home_url('/sitemap.xml')),
            'SQ_VERSION'             => array('name' => 'Squirrly SEO', 'url' => home_url('/sitemap.xml')),
            'THE_SEO_FRAMEWORK_VERSION' => array('name' => 'The SEO Framework', 'url' => home_url('/sitemap.xml')),
            'SMARTCRAWL_VERSION'     => array('name' => 'SmartCrawl', 'url' => home_url('/sitemap.xml')),
        );

        foreach ($known_plugins as $constant => $info) {
            if (defined($constant)) {
                $result['found'] = true;
                $result['source'] = 'plugin';
                $result['name'] = $info['name'];
                $result['url'] = $info['url'];
                $result['details'] = 'Active SEO plugin (' . $info['name'] . ') manages XML sitemaps.';
                return $result;
            }
        }

        if (class_exists('Jetpack') && method_exists('Jetpack', 'is_module_active') && Jetpack::is_module_active('sitemaps')) {
            $result['found'] = true;
            $result['source'] = 'plugin';
            $result['name'] = 'Jetpack Sitemaps';
            $result['url'] = home_url('/sitemap.xml');
            $result['details'] = 'Jetpack Sitemaps module is currently active.';
            return $result;
        }

        // Plugins are checked live above (cheap, and they can be switched on/off at any time).
        // Only the slower file / network results below are cached.
        if (!$force_refresh) {
            $cached = get_transient($transient_key);
            if ($cached !== false && is_array($cached) && (!$cached['found'] || $cached['source'] !== 'plugin')) {
                return $cached;
            }
        }

        // 2. Check for physical sitemap files in WordPress root directory
        $physical_files = array('sitemap.xml', 'sitemap_index.xml');
        foreach ($physical_files as $file) {
            $filepath = ABSPATH . $file;
            if (file_exists($filepath) && filesize($filepath) > 0) {
                $sample = file_get_contents($filepath, false, null, 0, 500);
                if ($sample && stripos($sample, 'DominoPost') === false) {
                    $result['found'] = true;
                    $result['source'] = 'file';
                    $result['name'] = 'Static ' . $file . ' file';
                    $result['url'] = home_url('/' . $file);
                    $result['details'] = 'A static physical file (' . $file . ') exists in root directory.';
                    set_transient($transient_key, $result, 12 * HOUR_IN_SECONDS);
                    return $result;
                }
            }
        }

        // 3. Probe URLs only if network checking is explicitly enabled (e.g. from manual admin scan)
        if ($check_network) {
            $probe_urls = array(
                home_url('/sitemap_index.xml'),
                home_url('/sitemap.xml'),
            );

            foreach ($probe_urls as $probe_url) {
                $response = wp_remote_get($probe_url, array(
                    'timeout'     => 3,
                    'sslverify'   => false,
                    'redirection' => 2,
                    'headers'     => array('User-Agent' => 'DominoPost-Sitemap-Scanner/1.0'),
                ));

                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                    $body = wp_remote_retrieve_body($response);
                    if ((strpos($body, '<sitemapindex') !== false || strpos($body, '<urlset') !== false) && stripos($body, 'DominoPost') === false) {
                        $result['found'] = true;
                        $result['source'] = 'url';
                        $result['name'] = 'Existing XML Sitemap';
                        $result['url'] = $probe_url;
                        $result['details'] = 'An active XML sitemap was found at ' . esc_url($probe_url);
                        set_transient($transient_key, $result, 12 * HOUR_IN_SECONDS);
                        return $result;
                    }
                }
            }
        }

        // No existing sitemap found
        set_transient($transient_key, $result, 12 * HOUR_IN_SECONDS);
        return $result;
    }

    /**
     * AJAX handler to re-scan for existing third-party sitemaps
     */
    public function ajax_scan_existing_sitemaps()
    {
        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : (isset($_REQUEST['nonce']) ? $_REQUEST['nonce'] : '');
        if (!wp_verify_nonce($nonce, 'dominopost-admin-nonce')) {
            wp_send_json_error(array('message' => 'Invalid security token (nonce).'));
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $detected = self::detect_existing_sitemap(true, true);
        wp_send_json_success(array(
            'detected' => $detected,
            'message'  => $detected['found']
                ? 'Existing sitemap detected: ' . $detected['name'] . ' (' . $detected['url'] . ')'
                : 'No existing third-party sitemaps found. DominoPost sitemap can run safely!',
        ));
    }

    /**
     * Get sitemap stats for admin UI
     */
    public static function get_stats()
    {
        $options = self::get_options();
        $post_types = isset($options['post_types']) ? (array) $options['post_types'] : array('post', 'page');
        $taxonomies = isset($options['taxonomies']) ? (array) $options['taxonomies'] : array('category', 'post_tag');

        $stats = array(
            'total_urls'       => 0,
            'breakdown'        => array(),
            'last_modified'    => '',
            'sitemap_index_url'=> self::get_sitemap_url(),
        );

        $latest_ts = 0;

        foreach ($post_types as $pt) {
            if (!post_type_exists($pt)) continue;
            $pt_obj = get_post_type_object($pt);
            $label = $pt_obj ? $pt_obj->labels->name : ucfirst($pt);
            $counts = wp_count_posts($pt);
            $pub = isset($counts->publish) ? intval($counts->publish) : 0;
            
            $stats['breakdown'][$pt] = array(
                'label' => $label,
                'count' => $pub,
                'type'  => 'post_type',
                'url'   => (new self())->get_sub_sitemap_url($pt),
            );
            $stats['total_urls'] += $pub;
        }

        foreach ($taxonomies as $tax) {
            if (!taxonomy_exists($tax)) continue;
            $tax_obj = get_taxonomy($tax);
            $label = $tax_obj ? $tax_obj->labels->name : ucfirst($tax);
            $term_count = wp_count_terms(array('taxonomy' => $tax, 'hide_empty' => true));
            $count = is_wp_error($term_count) ? 0 : intval($term_count);

            $stats['breakdown'][$tax] = array(
                'label' => $label,
                'count' => $count,
                'type'  => 'taxonomy',
                'url'   => (new self())->get_sub_sitemap_url($tax),
            );
            $stats['total_urls'] += $count;
        }

        return $stats;
    }

    /**
     * Get supported post types for settings
     */
    public static function get_supported_post_types()
    {
        $args = array(
            'public' => true,
        );
        $post_types = get_post_types($args, 'objects');
        $results = array();
        $exclude = array('attachment');

        foreach ($post_types as $name => $pt) {
            if (in_array($name, $exclude, true)) continue;
            $results[] = array(
                'name'  => $name,
                'label' => $pt->labels->name,
                'count' => (int) (wp_count_posts($name)->publish ?? 0),
            );
        }
        return $results;
    }

    /**
     * Get supported taxonomies for settings
     */
    public static function get_supported_taxonomies()
    {
        $args = array(
            'public' => true,
        );
        $taxonomies = get_taxonomies($args, 'objects');
        $results = array();
        $exclude = array('post_format');

        foreach ($taxonomies as $name => $tax) {
            if (in_array($name, $exclude, true)) continue;
            $results[] = array(
                'name'  => $name,
                'label' => $tax->labels->name,
                'count' => (int) wp_count_terms(array('taxonomy' => $name, 'hide_empty' => false)),
            );
        }
        return $results;
    }

    /**
     * AJAX endpoint for live in-dashboard sitemap preview inspector
     */
    public function ajax_get_sitemap_preview()
    {
        $nonce = isset($_POST['nonce']) ? $_POST['nonce'] : (isset($_REQUEST['nonce']) ? $_REQUEST['nonce'] : '');
        if (!wp_verify_nonce($nonce, 'dominopost-admin-nonce')) {
            wp_send_json_error(array('message' => 'Invalid security token (nonce).'));
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized.'));
        }

        $type = isset($_POST['sitemap_type']) ? sanitize_text_field($_POST['sitemap_type']) : 'index';
        $items = array();

        if ($type === 'index') {
            $options = self::get_options();
            $post_types = isset($options['post_types']) ? (array) $options['post_types'] : array('post', 'page');
            $taxonomies = isset($options['taxonomies']) ? (array) $options['taxonomies'] : array('category', 'post_tag');

            foreach ($post_types as $pt) {
                if (!post_type_exists($pt)) continue;
                $count = $this->count_published_posts($pt);
                if ($count <= 0) continue;
                $items[] = array(
                    'url'      => $this->get_sub_sitemap_url($pt),
                    'type'     => 'Post Type',
                    'name'     => ucfirst($pt),
                    'count'    => $count,
                    'lastmod'  => $this->get_latest_modified_date($pt) ?: 'N/A',
                );
            }
            foreach ($taxonomies as $tax) {
                if (!taxonomy_exists($tax)) continue;
                $term_count = wp_count_terms(array('taxonomy' => $tax, 'hide_empty' => true));
                if (is_wp_error($term_count) || $term_count <= 0) continue;
                $items[] = array(
                    'url'      => $this->get_sub_sitemap_url($tax),
                    'type'     => 'Taxonomy',
                    'name'     => ucfirst($tax),
                    'count'    => intval($term_count),
                    'lastmod'  => $this->get_latest_taxonomy_modified_date($tax) ?: 'N/A',
                );
            }
        } elseif (post_type_exists($type)) {
            $args = array(
                'post_type'      => $type,
                'post_status'    => 'publish',
                'posts_per_page' => 100, // sample inspection preview
                'orderby'        => 'modified',
                'order'          => 'DESC',
            );
            $query = new WP_Query($args);
            if ($query->have_posts()) {
                while ($query->have_posts()) {
                    $query->the_post();
                    $id = get_the_ID();
                    $images = $this->get_post_images($id);
                    $items[] = array(
                        'url'         => get_permalink($id),
                        'title'       => get_the_title($id),
                        'lastmod'     => get_post_modified_time('Y-m-d H:i', true, $id),
                        'images_count'=> count($images),
                        'priority'    => $this->calculate_priority($type),
                        'changefreq'  => $this->calculate_changefreq($type),
                    );
                }
                wp_reset_postdata();
            }
        } elseif (taxonomy_exists($type)) {
            $terms = get_terms(array('taxonomy' => $type, 'hide_empty' => true, 'number' => 100));
            if (!is_wp_error($terms)) {
                foreach ($terms as $t) {
                    $link = get_term_link($t, $type);
                    if (is_wp_error($link)) continue;
                    $items[] = array(
                        'url'         => $link,
                        'title'       => $t->name,
                        'count'       => $t->count,
                        'lastmod'     => $this->get_term_latest_modified_date($t->term_id, $type),
                        'priority'    => '0.5',
                        'changefreq'  => 'weekly',
                    );
                }
            }
        }

        wp_send_json_success(array('items' => $items));
    }

    /**
     * Should this request get the styled HTML view instead of raw XML?
     * Yes for real browsers; no for crawlers, feed readers, scripts and anything that does not ask for HTML.
     * Force the raw XML in a browser with ?xml=1. Turn the styled view off with
     * add_filter('dominopost_sitemap_html_view', '__return_false');
     */
    private function wants_html_view()
    {
        if (!apply_filters('dominopost_sitemap_html_view', true)) {
            return false;
        }
        if (isset($_GET['xml'])) {
            return false;
        }
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
        if (stripos($accept, 'text/html') === false) {
            return false;
        }
        // Browsers say what they are loading; anything but a top-level page (e.g. a fetch from a tool) gets XML.
        if (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && strtolower((string) $_SERVER['HTTP_SEC_FETCH_DEST']) !== 'document') {
            return false;
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|google|bing|yandex|baidu|duckduck|facebook|twitter|linkedin|pinterest|embed|preview|validator|feed|curl|wget|python|java|php|go-http|node|axios/i', $ua)) {
            return false;
        }
        return true;
    }

    /**
     * Render the sitemap XML as a styled HTML page (the same design as the stylesheet, without
     * needing browser XSLT support, which Chrome and Edge removed). Returns false if the XML
     * could not be parsed, so the caller can fall back to the raw XML.
     */
    /** Echo the styled view for our own sitemap XML (false = could not parse; caller falls back to XML). */
    private function output_html_view($xml)
    {
        $html = $this->build_html_view($xml, self::get_sitemap_url());
        if ($html === false) {
            return false;
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow', true);
        echo $html;
        return true;
    }

    /**
     * Build the styled HTML page for any sitemap XML (ours or another plugin's). Returns false if the
     * XML cannot be parsed or is not a sitemap.
     */
    private function build_html_view($xml, $index_url)
    {
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$ok) {
            return false;
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xp->registerNamespace('i', 'http://www.google.com/schemas/sitemap-image/1.1');

        $val = function ($node, $q) use ($xp) {
            $r = $xp->query($q, $node);
            return $r->length ? trim($r->item(0)->textContent) : '';
        };

        $is_index = $xp->query('/s:sitemapindex')->length > 0;
        if (!$is_index && $xp->query('/s:urlset')->length === 0) {
            return false;
        }
        $site_name = get_bloginfo('name');
        $site_url = home_url();

        $rows = '';
        $n = 0;
        if ($is_index) {
            foreach ($xp->query('/s:sitemapindex/s:sitemap') as $node) {
                $n++;
                $loc = $val($node, 's:loc');
                $rows .= '<tr><td style="color: #94a3b8; font-weight: 600;">' . $n . '</td>'
                    . '<td><a class="dp-url-link" href="' . esc_url($loc) . '">' . esc_html($loc) . '</a></td>'
                    . '<td style="color: #64748b; font-size: 12px;">' . esc_html($val($node, 's:lastmod')) . '</td></tr>';
            }
            $head = '<th style="width: 60px;">#</th><th>Sitemap URL</th><th style="width: 220px;">Last Modified (GMT)</th>';
            $stat = 'Total Sub-Sitemaps: <strong>' . $n . '</strong>';
        } else {
            foreach ($xp->query('/s:urlset/s:url') as $node) {
                $n++;
                $loc = $val($node, 's:loc');
                $imgs = $xp->query('i:image', $node)->length;
                $p = $val($node, 's:priority');
                $pc = $p === '' ? 'low' : ((float) $p >= 0.8 ? 'high' : ((float) $p >= 0.6 ? 'med' : 'low'));
                $rows .= '<tr><td style="color: #94a3b8; font-weight: 600;">' . $n . '</td>'
                    . '<td><a class="dp-url-link" target="_blank" rel="noopener" href="' . esc_url($loc) . '">' . esc_html($loc) . '</a></td>'
                    . '<td style="text-align: center;">' . ($imgs > 0 ? '<span class="dp-tag-badge" style="background:#e0f2fe; color:#0369a1; font-weight: 700;">📸 ' . $imgs . '</span>' : '<span style="color: #cbd5e1;">-</span>') . '</td>'
                    . '<td><span class="dp-tag-badge">' . esc_html($val($node, 's:changefreq')) . '</span></td>'
                    . '<td><span class="dp-tag-badge dp-priority-' . $pc . '">' . esc_html($p) . '</span></td>'
                    . '<td style="color: #64748b; font-size: 12px;">' . esc_html($val($node, 's:lastmod')) . '</td></tr>';
            }
            $head = '<th style="width: 50px;">#</th><th>URL</th><th style="width: 90px; text-align: center;">Images</th><th style="width: 110px;">Frequency</th><th style="width: 90px;">Priority</th><th style="width: 200px;">Last Modified</th>';
            $stat = 'Total URLs in this Sitemap: <strong>' . $n . '</strong>';
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8" />'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
            . '<meta name="robots" content="noindex, nofollow" />'
            . '<title>XML Sitemap | ' . esc_html($site_name) . '</title><style type="text/css">' . self::view_css() . '</style></head><body>'
            . '<div class="dp-sitemap-header"><div class="dp-container"><div class="dp-badge">DominoPost SEO Engine</div>'
            . '<h1 class="dp-title">XML <span>Sitemap</span></h1>'
            . '<p class="dp-subtitle">This is an XML Sitemap generated by DominoPost to help search engines like Google, Bing, and DuckDuckGo crawl and index content with maximum precision.</p>'
            . '<div class="dp-nav"><a class="dp-nav-btn" href="' . esc_url($site_url) . '">🌐 Home Site</a>'
            . '<a class="dp-nav-btn" href="' . esc_url($index_url) . '">📋 Sitemap Index</a>'
            . '<a class="dp-nav-btn" href="' . esc_url(add_query_arg('xml', '1')) . '">&lt;/&gt; Raw XML</a></div></div></div>'
            . '<div class="dp-container"><div class="dp-card"><div class="dp-toolbar"><div class="dp-stat-pill">' . $stat . '</div>'
            . '<div><input type="text" id="dpSearch" class="dp-search-input" placeholder="🔍 Search URLs..." onkeyup="filterSitemap()" /></div></div>'
            . '<table id="sitemapTable"><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table></div></div>'
            . '<div class="dp-footer">Powered by <a href="' . esc_url($site_url) . '">DominoPost</a> • Next-Generation WordPress Content &amp; SEO Ecosystem</div>'
            . '<script type="text/javascript">' . self::view_js() . '</script></body></html>';
    }

    /** Shared design for the styled sitemap page. */
    private static function view_css()
    {
        return <<<'CSSX'
                    * { box-sizing: border-box; }
                    body {
                        margin: 0;
                        padding: 0;
                        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                        color: #1e293b;
                        background-color: #f8fafc;
                        font-size: 14px;
                        line-height: 1.5;
                    }
                    .dp-sitemap-header {
                        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #311042 100%);
                        color: #ffffff;
                        padding: 48px 24px;
                        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
                    }
                    .dp-container {
                        max-width: 1200px;
                        margin: 0 auto;
                        padding: 0 24px;
                    }
                    .dp-badge {
                        display: inline-block;
                        padding: 4px 10px;
                        font-size: 11px;
                        font-weight: 700;
                        text-transform: uppercase;
                        letter-spacing: 0.5px;
                        border-radius: 9999px;
                        background: rgba(6, 182, 212, 0.2);
                        color: #22d3ee;
                        border: 1px solid rgba(34, 211, 238, 0.3);
                        margin-bottom: 12px;
                    }
                    .dp-title {
                        margin: 0 0 8px 0;
                        font-size: 32px;
                        font-weight: 800;
                        letter-spacing: -0.5px;
                    }
                    .dp-title span {
                        color: #22d3ee;
                    }
                    .dp-subtitle {
                        margin: 0 0 20px 0;
                        font-size: 15px;
                        color: #94a3b8;
                        max-width: 720px;
                    }
                    .dp-nav {
                        display: flex;
                        gap: 12px;
                        flex-wrap: wrap;
                        align-items: center;
                    }
                    .dp-nav-btn {
                        display: inline-flex;
                        align-items: center;
                        gap: 6px;
                        padding: 8px 16px;
                        border-radius: 8px;
                        background: rgba(255, 255, 255, 0.1);
                        color: #ffffff;
                        text-decoration: none;
                        font-weight: 600;
                        font-size: 13px;
                        border: 1px solid rgba(255, 255, 255, 0.15);
                        transition: all 0.2s ease;
                    }
                    .dp-nav-btn:hover {
                        background: rgba(255, 255, 255, 0.2);
                        color: #22d3ee;
                        border-color: #22d3ee;
                    }
                    .dp-card {
                        background: #ffffff;
                        border-radius: 16px;
                        border: 1px solid #e2e8f0;
                        box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.05);
                        margin-top: -30px;
                        margin-bottom: 48px;
                        overflow: hidden;
                    }
                    .dp-toolbar {
                        padding: 20px 24px;
                        background: #ffffff;
                        border-bottom: 1px solid #e2e8f0;
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                        flex-wrap: wrap;
                        gap: 16px;
                    }
                    .dp-stat-pill {
                        font-size: 13px;
                        color: #64748b;
                        font-weight: 500;
                    }
                    .dp-stat-pill strong {
                        color: #0f172a;
                        font-weight: 700;
                    }
                    .dp-search-input {
                        padding: 8px 14px;
                        border: 1px solid #cbd5e1;
                        border-radius: 8px;
                        font-size: 13px;
                        width: 260px;
                        outline: none;
                        transition: border-color 0.2s;
                    }
                    .dp-search-input:focus {
                        border-color: #8b5cf6;
                        box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.15);
                    }
                    table {
                        width: 100%;
                        border-collapse: collapse;
                        text-align: left;
                    }
                    th {
                        background: #f8fafc;
                        color: #475569;
                        font-weight: 600;
                        font-size: 12px;
                        text-transform: uppercase;
                        letter-spacing: 0.5px;
                        padding: 14px 24px;
                        border-bottom: 1px solid #e2e8f0;
                    }
                    td {
                        padding: 14px 24px;
                        border-bottom: 1px solid #f1f5f9;
                        vertical-align: middle;
                    }
                    tr:last-child td {
                        border-bottom: none;
                    }
                    tr:hover td {
                        background: #f8fafc;
                    }
                    .dp-url-link {
                        color: #2563eb;
                        text-decoration: none;
                        font-weight: 500;
                        word-break: break-all;
                        display: block;
                    }
                    .dp-url-link:hover {
                        color: #1d4ed8;
                        text-decoration: underline;
                    }
                    .dp-tag-badge {
                        display: inline-block;
                        padding: 3px 8px;
                        font-size: 11px;
                        font-weight: 600;
                        border-radius: 6px;
                        background: #f1f5f9;
                        color: #475569;
                    }
                    .dp-priority-high {
                        background: #ecfdf5;
                        color: #059669;
                        font-weight: 700;
                    }
                    .dp-priority-med {
                        background: #eff6ff;
                        color: #2563eb;
                        font-weight: 600;
                    }
                    .dp-priority-low {
                        background: #f8fafc;
                        color: #64748b;
                    }
                    .dp-footer {
                        text-align: center;
                        padding: 32px 24px 48px;
                        color: #94a3b8;
                        font-size: 13px;
                    }
                    .dp-footer a {
                        color: #6366f1;
                        text-decoration: none;
                        font-weight: 600;
                    }
                    .dp-footer a:hover {
                        text-decoration: underline;
                    }
CSSX;
    }

    /** Shared "search URLs" script for the styled sitemap page. */
    private static function view_js()
    {
        return <<<'JSX'
                    function filterSitemap() {
                        var input = document.getElementById("dpSearch");
                        if (!input) return;
                        var filter = input.value.toLowerCase();
                        var table = document.getElementById("sitemapTable");
                        if (!table) return;
                        var tr = table.getElementsByTagName("tr");
                        for (var i = 1; i < tr.length; i++) {
                            var td = tr[i].getElementsByTagName("td")[1];
                            if (td) {
                                var txtValue = td.textContent || td.innerText;
                                if (txtValue.toLowerCase().indexOf(filter) > -1) {
                                    tr[i].style.display = "";
                                } else {
                                    tr[i].style.display = "none";
                                }
                            }
                        }
                    }
JSX;
    }
    /**
     * Output high-end XSL stylesheet for in-browser visual sitemap display
     */
    private function output_xsl()
    {
        global $wp_query;
        if (isset($wp_query)) {
            $wp_query->is_404 = false;
        }

        status_header(200);
        header('HTTP/1.1 200 OK');
        header('Content-Type: text/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow', true);
        header('Cache-Control: public, max-age=86400');

        $site_name = esc_html(get_bloginfo('name'));
        $site_url = esc_url(home_url());
        $sitemap_index_url = esc_url(self::get_sitemap_url());

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        ?>
<xsl:stylesheet version="1.0" 
    xmlns:html="http://www.w3.org/TR/REC-html40"
    xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"
    xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
    <xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes"/>
    <xsl:template match="/">
        <html xmlns="http://www.w3.org/1999/xhtml">
            <head>
                <title>XML Sitemap | <?php echo esc_html($site_name); ?></title>
                <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
                <meta name="viewport" content="width=device-width, initial-scale=1.0" />
                <style type="text/css">
<?php echo self::view_css(); ?>
                </style>
            </head>
            <body>
                <div class="dp-sitemap-header">
                    <div class="dp-container">
                        <div class="dp-badge">DominoPost SEO Engine</div>
                        <h1 class="dp-title">XML <span>Sitemap</span></h1>
                        <p class="dp-subtitle">
                            This is an XML Sitemap generated by DominoPost to help search engines like Google, Bing, and DuckDuckGo crawl and index content with maximum precision.
                        </p>
                        <div class="dp-nav">
                            <a class="dp-nav-btn" href="<?php echo $site_url; ?>">
                                🌐 Home Site
                            </a>
                            <a class="dp-nav-btn" href="<?php echo $sitemap_index_url; ?>">
                                📋 Sitemap Index
                            </a>
                        </div>
                    </div>
                </div>

                <div class="dp-container">
                    <div class="dp-card">
                        <div class="dp-toolbar">
                            <div class="dp-stat-pill">
                                <xsl:choose>
                                    <xsl:when test="sitemap:sitemapindex">
                                        Total Sub-Sitemaps: <strong><xsl:value-of select="count(sitemap:sitemapindex/sitemap:sitemap)"/></strong>
                                    </xsl:when>
                                    <xsl:otherwise>
                                        Total URLs in this Sitemap: <strong><xsl:value-of select="count(sitemap:urlset/sitemap:url)"/></strong>
                                    </xsl:otherwise>
                                </xsl:choose>
                            </div>
                            <div>
                                <input type="text" id="dpSearch" class="dp-search-input" placeholder="🔍 Search URLs..." onkeyup="filterSitemap()" />
                            </div>
                        </div>

                        <!-- Sitemap Index Display -->
                        <xsl:if test="sitemap:sitemapindex">
                            <table id="sitemapTable">
                                <thead>
                                    <tr>
                                        <th style="width: 60px;">#</th>
                                        <th>Sitemap URL</th>
                                        <th style="width: 220px;">Last Modified (GMT)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <xsl:for-each select="sitemap:sitemapindex/sitemap:sitemap">
                                        <tr>
                                            <td style="color: #94a3b8; font-weight: 600;">
                                                <xsl:value-of select="position()"/>
                                            </td>
                                            <td>
                                                <a class="dp-url-link">
                                                    <xsl:attribute name="href">
                                                        <xsl:value-of select="sitemap:loc"/>
                                                    </xsl:attribute>
                                                    <xsl:value-of select="sitemap:loc"/>
                                                </a>
                                            </td>
                                            <td style="color: #64748b; font-size: 12px;">
                                                <xsl:value-of select="sitemap:lastmod"/>
                                            </td>
                                        </tr>
                                    </xsl:for-each>
                                </tbody>
                            </table>
                        </xsl:if>

                        <!-- URL Set Display -->
                        <xsl:if test="sitemap:urlset">
                            <table id="sitemapTable">
                                <thead>
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        <th>URL</th>
                                        <th style="width: 90px; text-align: center;">Images</th>
                                        <th style="width: 110px;">Frequency</th>
                                        <th style="width: 90px;">Priority</th>
                                        <th style="width: 200px;">Last Modified</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <xsl:for-each select="sitemap:urlset/sitemap:url">
                                        <tr>
                                            <td style="color: #94a3b8; font-weight: 600;">
                                                <xsl:value-of select="position()"/>
                                            </td>
                                            <td>
                                                <a class="dp-url-link" target="_blank">
                                                    <xsl:attribute name="href">
                                                        <xsl:value-of select="sitemap:loc"/>
                                                    </xsl:attribute>
                                                    <xsl:value-of select="sitemap:loc"/>
                                                </a>
                                            </td>
                                            <td style="text-align: center;">
                                                <xsl:choose>
                                                    <xsl:when test="count(image:image) &gt; 0">
                                                        <span class="dp-tag-badge" style="background:#e0f2fe; color:#0369a1; font-weight: 700;">
                                                            📸 <xsl:value-of select="count(image:image)"/>
                                                        </span>
                                                    </xsl:when>
                                                    <xsl:otherwise>
                                                        <span style="color: #cbd5e1;">-</span>
                                                    </xsl:otherwise>
                                                </xsl:choose>
                                            </td>
                                            <td>
                                                <span class="dp-tag-badge">
                                                    <xsl:value-of select="sitemap:changefreq"/>
                                                </span>
                                            </td>
                                            <td>
                                                <xsl:variable name="p" select="sitemap:priority"/>
                                                <span>
                                                    <xsl:attribute name="class">
                                                        <xsl:choose>
                                                            <xsl:when test="$p &gt;= 0.8">dp-tag-badge dp-priority-high</xsl:when>
                                                            <xsl:when test="$p &gt;= 0.6">dp-tag-badge dp-priority-med</xsl:when>
                                                            <xsl:otherwise>dp-tag-badge dp-priority-low</xsl:otherwise>
                                                        </xsl:choose>
                                                    </xsl:attribute>
                                                    <xsl:value-of select="sitemap:priority"/>
                                                </span>
                                            </td>
                                            <td style="color: #64748b; font-size: 12px;">
                                                <xsl:value-of select="sitemap:lastmod"/>
                                            </td>
                                        </tr>
                                    </xsl:for-each>
                                </tbody>
                            </table>
                        </xsl:if>
                    </div>
                </div>

                <div class="dp-footer">
                    Powered by <a href="<?php echo $site_url; ?>">DominoPost</a> • Next-Generation WordPress Content &amp; SEO Ecosystem
                </div>

                <script type="text/javascript">
                //<![CDATA[
<?php echo self::view_js(); ?>
                //]]>
                </script>
            </body>
        </html>
    </xsl:template>
</xsl:stylesheet>
<?php
        exit;
    }

    /* ---------------------------------------------------------------------
     * Phase 4: Video XML Sitemap & Google News XML Sitemap
     * ------------------------------------------------------------------ */

    public static function extract_video_from_content($html)
    {
        if (empty($html)) {
            return null;
        }

        // 1. YouTube iframe or URL
        if (preg_match('#(?:youtube\.com/(?:watch\?v=|embed/)|youtu\.be/)([a-zA-Z0-9_-]{11})#i', $html, $m)) {
            $vid = $m[1];
            return array(
                'type'       => 'youtube',
                'video_id'   => $vid,
                'player_loc' => 'https://www.youtube.com/embed/' . $vid,
                'thumbnail'  => 'https://img.youtube.com/vi/' . $vid . '/hqdefault.jpg',
            );
        }

        // 2. Vimeo iframe or URL
        if (preg_match('#player\.vimeo\.com/video/([0-9]+)#i', $html, $m)) {
            $vid = $m[1];
            return array(
                'type'       => 'vimeo',
                'video_id'   => $vid,
                'player_loc' => 'https://player.vimeo.com/video/' . $vid,
                'thumbnail'  => '',
            );
        }

        // 3. HTML5 <video src="...">
        if (preg_match('#<video[^>]*?src=([\'"])(.*?)\1#i', $html, $m)) {
            return array(
                'type'        => 'html5',
                'content_loc' => $m[2],
                'player_loc'  => $m[2],
                'thumbnail'   => '',
            );
        }

        return null;
    }

    public static function format_video_sitemap_entry($loc, $title, $description, $video)
    {
        $thumb  = !empty($video['thumbnail']) ? $video['thumbnail'] : '';
        $player = !empty($video['player_loc']) ? $video['player_loc'] : '';

        $xml  = "  <url>\n";
        $xml .= "    <loc>" . esc_url($loc) . "</loc>\n";
        $xml .= "    <video:video>\n";
        if ($thumb) {
            $xml .= "      <video:thumbnail_loc>" . esc_url($thumb) . "</video:thumbnail_loc>\n";
        }
        $xml .= "      <video:title>" . esc_html($title) . "</video:title>\n";
        $desc = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($description) : strip_tags($description);
        $xml .= "      <video:description>" . esc_html($desc) . "</video:description>\n";
        if ($player) {
            $xml .= "      <video:player_loc>" . esc_url($player) . "</video:player_loc>\n";
        }
        $xml .= "    </video:video>\n";
        $xml .= "  </url>\n";
        return $xml;
    }

    public static function format_news_sitemap_entry($loc, $pub_name, $lang, $pub_date, $title)
    {
        $xml  = "  <url>\n";
        $xml .= "    <loc>" . esc_url($loc) . "</loc>\n";
        $xml .= "    <news:news>\n";
        $xml .= "      <news:publication>\n";
        $xml .= "        <news:name>" . esc_html($pub_name) . "</news:name>\n";
        $xml .= "        <news:language>" . esc_html($lang) . "</news:language>\n";
        $xml .= "      </news:publication>\n";
        $xml .= "      <news:publication_date>" . esc_html($pub_date) . "</news:publication_date>\n";
        $xml .= "      <news:title>" . esc_html($title) . "</news:title>\n";
        $xml .= "    </news:news>\n";
        $xml .= "  </url>\n";
        return $xml;
    }

    public function output_video_sitemap($page = 1)
    {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";

        if (function_exists('get_posts')) {
            $posts = get_posts(array(
                'post_type'      => array('post', 'page'),
                'post_status'    => 'publish',
                'posts_per_page' => 100,
                's'              => 'http',
            ));

            foreach ($posts as $p) {
                $video = self::extract_video_from_content($p->post_content);
                if ($video) {
                    if (empty($video['thumbnail']) && function_exists('has_post_thumbnail') && has_post_thumbnail($p->ID)) {
                        $video['thumbnail'] = get_the_post_thumbnail_url($p->ID, 'large');
                    }
                    echo self::format_video_sitemap_entry(
                        get_permalink($p),
                        $p->post_title,
                        $p->post_excerpt ? $p->post_excerpt : substr(strip_tags($p->post_content), 0, 160),
                        $video
                    );
                }
            }
        }

        echo '</urlset>' . "\n";
    }

    public function output_news_sitemap()
    {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

        if (function_exists('get_posts')) {
            $posts = get_posts(array(
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => 100,
                'date_query'     => array(
                    array(
                        'after' => '48 hours ago',
                    ),
                ),
            ));

            $pub_name = function_exists('get_bloginfo') ? get_bloginfo('name') : 'Site';
            $lang     = function_exists('get_bloginfo') ? (substr(get_bloginfo('language'), 0, 2) ?: 'en') : 'en';

            foreach ($posts as $p) {
                $pub_date = gmdate('Y-m-d\TH:i:s\Z', strtotime(!empty($p->post_date_gmt) ? $p->post_date_gmt : $p->post_date));
                echo self::format_news_sitemap_entry(
                    get_permalink($p),
                    $pub_name,
                    $lang,
                    $pub_date,
                    $p->post_title
                );
            }
        }

        echo '</urlset>' . "\n";
    }
}
