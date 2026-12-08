<?php
/**
 * Yoast SEO Integration for Mira LLM Optimizer
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mirallmopt_Yoast_Integration {
    private function __construct() {
        add_action('init', array($this, 'add_rewrite_rules'), 1);
        add_action('init', array($this, 'maybe_generate_sitemap'), 999);
        add_filter('wpseo_sitemap_index', array($this, 'add_to_index'));
        add_filter('wpseo_sitemap_llms_content', array($this, 'generate_sitemap'));
        add_action('mirallmopt_clear_seo_caches', array($this, 'clear_sitemap_cache'));
        add_filter('query_vars', array($this, 'query_vars'));
        add_filter('mirallmopt_get_post_meta_description', array($this, 'get_post_meta_description'), 10, 2);
        add_filter('mirallmopt_get_site_meta_description', array($this, 'get_site_meta_description'), 10);
    }

    public function get_site_meta_description($site_description) {
        if (function_exists('YoastSEO') && isset(YoastSEO()->meta)) {
            $posts_page_meta = YoastSEO()->meta->for_posts_page();
            if (isset($posts_page_meta->description)) {
                $yoast_description = $posts_page_meta->description;
                if ($yoast_description) {
                    $site_description = $yoast_description;
                }
            }
        }
        return $site_description;
    }

    public function get_post_meta_description($meta_description, $post) {
        if (function_exists('YoastSEO') && isset(YoastSEO()->meta, YoastSEO()->meta->for_post($post->ID)->description)) {
            return YoastSEO()->meta->for_post($post->ID)->description;
        }
        return $meta_description;
    }

    public function query_vars($vars) {
        $vars[] = 'sitemap';
        return $vars;
    }

    public function add_rewrite_rules() {
        global $wp_rewrite;
        $existing_rules = $wp_rewrite->wp_rewrite_rules();
        if (!isset($existing_rules['^llms-sitemap\.xml$'])) {
            add_rewrite_rule('^llms-sitemap\.xml$', 'index.php?sitemap=llms', 'top');
        }
    }

    public function maybe_generate_sitemap() {
        if (isset($_SERVER['REQUEST_URI'])) {
            $request_uri = wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])));
            if (isset($request_uri['path']) && $request_uri['path'] == '/llms-sitemap.xml') {
                status_header(200);
                header('Content-Type: application/xml; charset=utf-8');
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output
                echo $this->generate_sitemap();
                exit;
            }
        }
    }

    /**
     * llms.txt is intentionally excluded from XML sitemaps.
     * AI crawlers discover it via the robots.txt Sitemap directive instead.
     * Returning an empty string keeps the Yoast sitemap clean.
     */
    public function generate_sitemap() {
        return '';
    }

    /**
     * Do not add an llms-sitemap.xml entry to the Yoast sitemap index.
     * Discovery is handled via robots.txt.
     */
    public function add_to_index( $sitemap ) {
        return $sitemap;
    }

    public function clear_sitemap_cache() {
        if (class_exists('WPSEO_Sitemaps_Cache') && method_exists('WPSEO_Sitemaps_Cache', 'clear')) {
            WPSEO_Sitemaps_Cache::clear();
        }
    }

    public static function get_instance() {
        static $instance = null;
        if (null === $instance) {
            $instance = new self();
        }
        return $instance;
    }
}

Mirallmopt_Yoast_Integration::get_instance();
