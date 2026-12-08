<?php
/**
 * Technical SEO Manager
 *
 * Handles XML Sitemaps (Index & Sub-sitemaps), Robots.txt, and 404 Monitoring
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

class Technical_SEO
{
    /**
     * Constructor
     */
    public function __construct()
    {
        // 1. Sitemap Generation (Virtual)
        add_action('init', [$this, 'register_sitemap_rewrites']);
        add_action('init', [$this, 'maybe_flush_rewrites'], 99);
        add_action('template_redirect', [$this, 'route_sitemap']);

        // 2. Robots.txt Management
        add_filter('robots_txt', [$this, 'manage_robots_txt'], 10, 2);

        // 3. 404 Monitor & Auto-Redirect
        add_action('template_redirect', [$this, 'monitor_404_errors']);

        // 4. PageSpeed Weekly Audit
        add_filter('cron_schedules', [$this, 'add_weekly_cron_schedule']);
        add_action('ruxoseo_weekly_pagespeed_audit', [$this, 'run_weekly_pagespeed_audit']);
        // Defer event scheduling to 'init' so schedule resolution never runs
        // before the text domain is available (avoids just-in-time notices).
        add_action('init', [$this, 'maybe_schedule_pagespeed_audit']);
    }

    /**
     * Ensure the weekly PageSpeed audit event is scheduled.
     *
     * Runs on 'init' rather than in the constructor so that
     * wp_schedule_event() (which resolves cron schedules) never executes
     * before WordPress is ready to load translations.
     */
    public function maybe_schedule_pagespeed_audit()
    {
        if (!wp_next_scheduled('ruxoseo_weekly_pagespeed_audit')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'weekly', 'ruxoseo_weekly_pagespeed_audit');
        }
    }

    /**
     * Self-healing flush.
     *
     * If any of the plugin's sitemap rewrite rules are missing from the stored
     * rule set (e.g. after upgrading from a version with different sitemap
     * slugs, or if permalinks were reset), flush once so the sitemap URLs
     * resolve instead of returning a 404. Guarded so it only runs when
     * actually needed, never on every request.
     */
    public function maybe_flush_rewrites()
    {
        $rules = get_option('rewrite_rules');

        if (!is_array($rules) || empty($rules)) {
            // Rules not built yet (or using "plain" permalinks); nothing to do.
            return;
        }

        // Representative rules for each sitemap system. If any is absent, the
        // stored rule set is stale and needs rebuilding.
        $required = [
            'sitemap-ruxo\.xml$',            // main index (Technical_SEO)
            '^product-images-sitemap\.xml$',     // Image_Sitemap
            '^product-videos-sitemap\.xml$',     // Video_Sitemap
            '^sitemap-ruxo-news\.xml$',      // News_Sitemap
        ];

        foreach ($required as $rule) {
            if (!isset($rules[$rule])) {
                flush_rewrite_rules(false);
                return;
            }
        }
    }

    /**
     * Register rewrite rules for sitemaps
     */
    public function register_sitemap_rewrites()
    {
        self::add_sitemap_rewrite_rules();
    }

    /**
     * Add the sitemap rewrite rules and tag.
     *
     * Static so it can be called directly on plugin activation (before the
     * normal `init` hook runs) without instantiating the class and triggering
     * its constructor side-effects (hooks, cron scheduling).
     */
    public static function add_sitemap_rewrite_rules()
    {
        // Index: sitemap-ruxo.xml
        add_rewrite_rule('sitemap-ruxo\.xml$', 'index.php?ruxo_sitemap=index', 'top');

        // Sub-sitemaps: sitemap-ruxo-post.xml, sitemap-ruxo-product.xml, etc.
        add_rewrite_rule('sitemap-ruxo-([a-z0-9_-]+)\.xml$', 'index.php?ruxo_sitemap=$matches[1]', 'top');

        add_rewrite_tag('%ruxo_sitemap%', '([^&]+)');
    }

    /**
     * Route sitemap requests to appropriate renderer
     */
    public function route_sitemap()
    {
        global $wp_query;
        $sitemap_type = $wp_query->get('ruxo_sitemap');

        if (!$sitemap_type) {
            return;
        }

        // Avoid conflicts if other plugins are active?
        // We use unique URL structure 'sitemap-ruxo', so it should be fine.

        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');

        if ($sitemap_type === 'index') {
            $this->render_sitemap_index();
        } else {
            $this->render_sitemap_content($sitemap_type);
        }
        exit;
    }

    /**
     * Render the Sitemap Index
     */
    private function render_sitemap_index()
    {
        echo '<?xml version="1.0" encoding="UTF-8"?>';
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        // 1. Posts & Pages
        $post_types = ['post', 'page'];
        if (class_exists('WooCommerce')) {
            $post_types[] = 'product';
        }

        // Add custom post types if needed (public ones)
        $custom_types = get_post_types(['public' => true, '_builtin' => false], 'names');
        foreach ($custom_types as $ct) {
            if (!in_array($ct, $post_types)) {
                $post_types[] = $ct; // Support all public CPTs
            }
        }

        foreach ($post_types as $type) {
            // Check if has posts
            $count = wp_count_posts($type);
            if ($count->publish > 0) {
                echo '<sitemap>';
                echo '<loc>' . esc_url(home_url("/sitemap-ruxo-{$type}.xml")) . '</loc>';
                echo '<lastmod>' . esc_html(gmdate('c')) . '</lastmod>'; // Ideally get latest post date
                echo '</sitemap>';
            }
        }

        // 2. Categories (Product & Blog)
        $taxonomies = ['category'];
        if (class_exists('WooCommerce')) {
            $taxonomies[] = 'product_cat';
        }

        foreach ($taxonomies as $tax) {
            if (wp_count_terms(['taxonomy' => $tax, 'hide_empty' => true]) > 0) {
                echo '<sitemap>';
                echo '<loc>' . esc_url(home_url("/sitemap-ruxo-{$tax}.xml")) . '</loc>';
                echo '<lastmod>' . esc_html(gmdate('c')) . '</lastmod>';
                echo '</sitemap>';
            }
        }

        // 3. Add Video sitemap to index (if enabled)
        if (get_option('ruxoseo_video_sitemap_enabled', true)) {
            echo '<sitemap>';
            echo '<loc>' . esc_url(home_url('/product-videos-sitemap.xml')) . '</loc>';
            echo '<lastmod>' . esc_html(gmdate('c')) . '</lastmod>';
            echo '</sitemap>';
        }

        // 4. Add News sitemap to index
        echo '<sitemap>';
        echo '<loc>' . esc_url(home_url('/sitemap-ruxo-news.xml')) . '</loc>';
        echo '<lastmod>' . esc_html(gmdate('c')) . '</lastmod>';
        echo '</sitemap>';

        echo '</sitemapindex>';
    }

    /**
     * Render individual sitemap content
     */
    private function render_sitemap_content($type)
    {
        if ($type === 'video') {
            wp_safe_redirect(home_url('/product-videos-sitemap.xml'), 301);
            exit;
        }

        echo '<?xml version="1.0" encoding="UTF-8"?>';
        
        if ($type === 'news') {
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
            $this->render_news_sitemap();
        } else {
            // Include image namespace for products/posts
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';
            // Is it a Taxonomy?
            if (taxonomy_exists($type)) {
                $this->render_taxonomy_sitemap($type);
            }
            // Is it a Post Type?
            elseif (post_type_exists($type)) {
                $this->render_post_type_sitemap($type);
            }
        }

        echo '</urlset>';
    }

    /**
     * Render Google Video Sitemap Content
     */
    private function render_video_sitemap()
    {
        $args = [
            'post_type' => ['post', 'page', 'product'],
            'post_status' => 'publish',
            'posts_per_page' => 1000,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
        ];

        $query = new \WP_Query($args);

        foreach ($query->posts as $post) {
            $content = $post->post_content;
            $video_url = '';
            $video_title = html_entity_decode($post->post_title, ENT_QUOTES, 'UTF-8');
            
            // Clean and decode content for XML compatibility
            $video_desc = wp_strip_all_tags($content);
            $video_desc = html_entity_decode($video_desc, ENT_QUOTES, 'UTF-8');
            $video_desc = wp_trim_words($video_desc, 20, '...') ?: $video_title;

            // 1. Regex to check for YouTube URLs
            if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/ ]{11})/', $content, $match)) {
                $video_id = $match[1];
                $player_url = "https://www.youtube.com/embed/{$video_id}";
                $thumbnail_url = "https://img.youtube.com/vi/{$video_id}/hqdefault.jpg";
            }
            // 2. Regex for Vimeo URLs
            elseif (preg_match('/vimeo\.com\/(?:video\/)?([0-9]+)/', $content, $match)) {
                $video_id = $match[1];
                $player_url = "https://player.vimeo.com/video/{$video_id}";
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            }
            // 3. Fallback to HTML5 <video> tag with src attribute
            elseif (preg_match('/<video[^>]+src=["\']([^"\']+)["\']/i', $content, $match)) {
                $player_url = $match[1];
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            }
            // 4. Check for nested <source> tag inside <video>
            elseif (preg_match('/<video[^>]*>.*?<source[^>]+src=["\']([^"\']+)["\']/is', $content, $match)) {
                $player_url = $match[1];
                $thumbnail_url = get_the_post_thumbnail_url($post->ID, 'full') ?: includes_url('images/media/video.png');
            } else {
                continue; // No video found in this post
            }

            echo '<url>';
            echo '<loc>' . esc_url(get_permalink($post)) . '</loc>';
            echo '<video:video>';
            echo '<video:thumbnail_loc>' . esc_url($thumbnail_url) . '</video:thumbnail_loc>';
            echo '<video:title>' . esc_html(substr($video_title, 0, 99)) . '</video:title>';
            echo '<video:description>' . esc_html(substr($video_desc, 0, 2047)) . '</video:description>';
            echo '<video:player_loc>' . esc_url($player_url) . '</video:player_loc>';
            echo '<video:publication_date>' . esc_html(get_the_date('c', $post)) . '</video:publication_date>';
            echo '</video:video>';
            echo '</url>';
        }
    }

    /**
     * Render Google News Sitemap Content
     */
    private function render_news_sitemap()
    {
        // Select posts published in the last 48 hours
        $args = [
            'post_type' => 'post',
            'post_status' => 'publish',
            'date_query' => [
                [
                    'after' => '48 hours ago',
                ],
            ],
            'posts_per_page' => 1000,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ];

        $query = new \WP_Query($args);

        // Fallback: if no posts in last 48h, grab latest 5 posts
        if (!$query->have_posts() || count($query->posts) === 0) {
            $args = [
                'post_type' => 'post',
                'post_status' => 'publish',
                'posts_per_page' => 5,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ];
            $query = new \WP_Query($args);
        }

        $publication_name = get_bloginfo('name');
        $locale = get_locale();
        $lang = 'ro';
        if ($locale) {
            $lang = strtolower(substr($locale, 0, 2));
        }

        foreach ($query->posts as $post) {
            echo '<url>';
            echo '<loc>' . esc_url(get_permalink($post)) . '</loc>';
            echo '<news:news>';
            echo '<news:publication>';
            echo '<news:name>' . esc_html(substr($publication_name, 0, 99)) . '</news:name>';
            echo '<news:language>' . esc_html($lang) . '</news:language>';
            echo '</news:publication>';
            echo '<news:publication_date>' . esc_html(get_the_date('c', $post)) . '</news:publication_date>';
            echo '<news:title>' . esc_html(substr($post->post_title, 0, 255)) . '</news:title>';
            echo '</news:news>';
            echo '</url>';
        }
    }

    /**
     * Render Post Type Sitemap
     */
    private function render_post_type_sitemap($post_type)
    {
        $args = [
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => 50000,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
            'update_post_term_cache' => false,
        ];

        $query = new \WP_Query($args);

        foreach ($query->posts as $post) {
            $permalink = get_permalink($post);
            // Modified date
            $modified = get_the_modified_date('c', $post);
            if (empty($modified)) {
                $modified = get_the_date('c', $post);
            }

            echo '<url>';
            echo '<loc>' . esc_url($permalink) . '</loc>';
            echo '<lastmod>' . esc_html($modified) . '</lastmod>';

            // Priority logic (simple)
            if ($post_type === 'page' && is_front_page()) {
                echo '<priority>1.0</priority>';
            } elseif ($post_type === 'product') {
                echo '<priority>0.8</priority>';
            } else {
                echo '<priority>0.6</priority>';
            }

            // Images
            $thumbnail_id = get_post_thumbnail_id($post->ID);
            if ($thumbnail_id) {
                $image_url = wp_get_attachment_url($thumbnail_id);
                if ($image_url) {
                    echo '<image:image>';
                    echo '<image:loc>' . esc_url($image_url) . '</image:loc>';
                    $alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true) ?: $post->post_title;
                    echo '<image:title>' . esc_html(substr($post->post_title, 0, 100)) . '</image:title>';
                    echo '</image:image>';
                }
            }

            echo '</url>';
        }
    }

    /**
     * Render Taxonomy Sitemap
     */
    private function render_taxonomy_sitemap($taxonomy)
    {
        $terms = get_terms([
            'taxonomy' => $taxonomy,
            'hide_empty' => true,
            'number' => 50000
        ]);

        if (is_wp_error($terms))
            return;

        foreach ($terms as $term) {
            $link = get_term_link($term, $taxonomy);
            if (is_wp_error($link))
                continue;

            echo '<url>';
            echo '<loc>' . esc_url($link) . '</loc>';
            echo '<changefreq>weekly</changefreq>';
            echo '<priority>0.4</priority>';
            echo '</url>';
        }
    }

    /**
     * Manage Robots.txt
     */
    public function manage_robots_txt($output, $public)
    {
        $sitemap_url = home_url('/sitemap-ruxo.xml');
        $home        = home_url('/');

        $rules  = "User-agent: *\n";
        $rules .= "Allow: /wp-admin/admin-ajax.php\n";
        $rules .= "Disallow: /wp-admin/\n";
        $rules .= "Disallow: /checkout/\n";
        $rules .= "Disallow: /cart/\n";
        $rules .= "Disallow: /my-account/\n";
        $rules .= "Disallow: /*?*\n";
        $rules .= "\n";

        // ── Fișiere AI — permise explicit pentru toți crawlerii ──────────────
        $rules .= "# AI Context Files — allow all crawlers\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        // ── AI bots — reguli dedicate ─────────────────────────────────────────
        $rules .= "# OpenAI / ChatGPT\n";
        $rules .= "User-agent: GPTBot\n";
        $rules .= "Allow: /\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        $rules .= "# Anthropic / Claude\n";
        $rules .= "User-agent: ClaudeBot\n";
        $rules .= "Allow: /\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        $rules .= "# Perplexity AI\n";
        $rules .= "User-agent: PerplexityBot\n";
        $rules .= "Allow: /\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        $rules .= "# Google AI (Gemini / AI Overviews)\n";
        $rules .= "User-agent: Google-Extended\n";
        $rules .= "Allow: /\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        $rules .= "# Google Other (crawlers noi Google)\n";
        $rules .= "User-agent: GoogleOther\n";
        $rules .= "Allow: /\n";
        $rules .= "\n";

        $rules .= "# Bing / Copilot\n";
        $rules .= "User-agent: bingbot\n";
        $rules .= "Allow: /\n";
        $rules .= "Allow: /llms.txt\n";
        $rules .= "Allow: /llms-full.txt\n";
        $rules .= "Allow: /ai-context.txt\n";
        $rules .= "Allow: /brand.json\n";
        $rules .= "\n";

        $rules .= "# Meta AI\n";
        $rules .= "User-agent: meta-externalagent\n";
        $rules .= "Allow: /\n";
        $rules .= "\n";

        $rules .= "# Apple\n";
        $rules .= "User-agent: Applebot\n";
        $rules .= "Allow: /\n";
        $rules .= "\n";

        // ── Sitemaps ──────────────────────────────────────────────────────────
        $rules .= "Sitemap: " . $sitemap_url . "\n";
        $rules .= "Sitemap: " . home_url('/sitemap-ruxo-product.xml') . "\n";

        // Image sitemap dacă e activat
        if (get_option('ruxoseo_image_sitemap_enabled', true)) {
            $rules .= "Sitemap: " . home_url('/product-images-sitemap.xml') . "\n";
        }

        // ── LLMs links ────────────────────────────────────────────────────────
        $rules .= "\n# AI Context\n";
        $rules .= "# LLMs index:    " . home_url('/llms.txt') . "\n";
        $rules .= "# LLMs full:     " . home_url('/llms-full.txt') . "\n";
        $rules .= "# AI context:    " . home_url('/ai-context.txt') . "\n";
        $rules .= "# Brand JSON:    " . home_url('/brand.json') . "\n";

        return $rules . "\n" . $output;
    }

    /**
     * Self-Healing 404 Logic
     */
    public function monitor_404_errors()
    {
        if (is_404()) {
            global $wp_query;
            $requested_url = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

            // 1. Log the error
            $log = get_option('ruxoseo_404_log', []);
            if (!isset($log[$requested_url])) {
                $log[$requested_url] = [
                    'count' => 1,
                    'last_seen' => time(),
                    'redirected_to' => false
                ];
            } else {
                $log[$requested_url]['count']++;
                $log[$requested_url]['last_seen'] = time();
            }

            // Trigger webhook
            \RuxoSEO\Features\Webhook_Manager::trigger_webhook('404_error_logged', [
                'requested_url' => $requested_url,
                'count'         => $log[$requested_url]['count'],
                'user_agent'    => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
                'ip'            => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : ''
            ]);

            // Exclude static assets from auto-redirect
            $slug = basename(wp_parse_url($requested_url, PHP_URL_PATH));
            $ext = pathinfo($slug, PATHINFO_EXTENSION);
            $ignored_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'css', 'js', 'ico', 'map', 'woff', 'woff2', 'ttf', 'txt', 'xml', 'json'];

            if (in_array(strtolower($ext), $ignored_exts)) {
                return;
            }

            // Exclude Homepage (empty slug)
            if (empty($slug) || $slug === '/' || $requested_url === '/') {
                return;
            }

            // 2. Attempt "Self-Healing"
            $keywords = str_replace(['-', '_'], ' ', $slug);

            $args = [
                's' => $keywords,
                'posts_per_page' => 1,
                'post_type' => ['product', 'post', 'page'],
                'post_status' => 'publish'
            ];

            $query = new \WP_Query($args);

            if ($query->have_posts()) {
                $match = $query->posts[0];
                $redirect_url = get_permalink($match->ID);

                $log[$requested_url]['redirected_to'] = $redirect_url;
                update_option('ruxoseo_404_log', $log);

                wp_safe_redirect($redirect_url, 301);
                exit;
            }

            update_option('ruxoseo_404_log', $log, false);
        }
    }

    /**
     * Add custom cron schedules
     */
    public function add_weekly_cron_schedule($schedules)
    {
        if (!isset($schedules['weekly'])) {
            // Note: the display label is intentionally NOT wrapped in a
            // translation function. The 'cron_schedules' filter can run very
            // early (during cron-schedule resolution on plugins_loaded, before
            // the 'init' hook), so calling a translation function here would
            // trigger a "_load_textdomain_just_in_time" notice on WP 6.7+.
            $schedules['weekly'] = [
                'interval' => WEEK_IN_SECONDS,
                'display'  => 'Weekly',
            ];
        }
        return $schedules;
    }

    /**
     * Run the weekly PageSpeed audit cron callback
     */
    public function run_weekly_pagespeed_audit()
    {
        $shop_page_url = '';
        if (function_exists('wc_get_page_id')) {
            $shop_page_id = wc_get_page_id('shop');
            if ($shop_page_id && $shop_page_id !== -1) {
                $shop_page_url = get_permalink($shop_page_id);
            }
        }
        if (empty($shop_page_url)) {
            $shop_page_url = home_url('/shop/');
        }

        $product_urls = [];
        if (class_exists('WooCommerce')) {
            $products = wc_get_products([
                'limit'   => 3,
                'status'  => 'publish',
                'orderby' => 'date',
                'order'   => 'DESC',
            ]);
            if (is_array($products)) {
                foreach ($products as $product) {
                    $product_urls[] = $product->get_permalink();
                }
            }
        }

        $urls = array_merge([home_url('/')], [$shop_page_url], $product_urls);
        $urls = array_unique(array_filter($urls));

        require_once RUXOSEO_DIR . 'api/class-pagespeed.php';
        $psi = new \RuxoSEO\API\PageSpeed();

        $audit_results = [];
        foreach ($urls as $url) {
            $mobile = $psi->get_score($url, 'mobile');
            $desktop = $psi->get_score($url, 'desktop');

            $audit_results[] = [
                'url'     => $url,
                'mobile'  => $mobile !== false ? $mobile : null,
                'desktop' => $desktop !== false ? $desktop : null,
            ];
        }

        $log = get_option('ruxoseo_pagespeed_log', []);
        if (!is_array($log)) {
            $log = [];
        }

        array_unshift($log, [
            'timestamp' => time(),
            'results'   => $audit_results,
        ]);

        if (count($log) > 12) {
            $log = array_slice($log, 0, 12);
        }

        update_option('ruxoseo_pagespeed_log', $log);
    }
}

