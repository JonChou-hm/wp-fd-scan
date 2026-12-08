<?php
/**
 * Rank Forge — XML Sitemap Generator
 *
 * Generates /sitemap_index.xml and per-post-type sub-sitemaps.
 * Respects noindex posts. Cached via transients. Pings Google on publish.
 *
 * FREE feature — available on all plans.
 *
 * @package RankForge
 * @since 1.2.0
 */

if (!defined('ABSPATH')) exit;

class RANKFORGE_Sitemap {
    private static $instance = null;
    public static function instance() { if (!self::$instance) self::$instance = new self(); return self::$instance; }

    private function __construct() {
        add_action('init', [$this, 'register_rewrites']);
        add_filter('query_vars', [$this, 'add_query_vars']);
        add_filter('redirect_canonical', [$this, 'prevent_canonical_redirect'], 10, 2);
        add_action('template_redirect', [$this, 'render_sitemap']);
        add_action('save_post', [$this, 'invalidate_cache'], 99);
        add_action('delete_post', [$this, 'invalidate_cache']);

        // The maps are cached for an hour, and an import (Yoast, Rank Math, ...) or any code that writes post meta
        // changes what they list without saving the post: drop them when what they are made from is written.
        add_action('added_post_meta',   [$this, 'invalidate_on_meta_change'], 10, 3);
        add_action('updated_post_meta', [$this, 'invalidate_on_meta_change'], 10, 3);
        add_action('deleted_post_meta', [$this, 'invalidate_on_meta_change'], 10, 3);
        // The "Show in search results" switch of a post type and the limit of URLs, whoever changes them. The addresses in the
        // index follow the permalinks (map_url): saving them drops the cached index.
        foreach (['rankforge_posttype_robots', 'rankforge_sitemap_settings', 'permalink_structure'] as $option) {
            add_action('add_option_' . $option,    [$this, 'invalidate_cache']);
            add_action('update_option_' . $option, [$this, 'invalidate_cache']);
        }
    }

    /**
 * Post meta the maps are made from: the noindex flag and the canonical decide whether a post is listed, the
 * videos fill the video map, the featured image is the picture of an entry.
 */
    const CACHE_META_KEYS = ['_rankforge_noindex', '_rankforge_canonical_url', '_rankforge_videos', '_thumbnail_id'];

    /** The maps were dropped in this request and no map has been built since: more writes of the same meta drop nothing new. */
    private static $maps_dropped = false;

    /** The clean-up at the end of the request is queued. */
    private static $final_drop_queued = false;

    /**
 * added_post_meta, updated_post_meta and deleted_post_meta: drop the cached maps (and the index) when one of the
 * meta keys they depend on is written. Other meta (an import writes a dozen keys per post) leaves the cache alone.
 *
 * An import writes the same key for thousands of posts in one request: the maps are dropped by the first write and
 * the next writes drop nothing until a map is built again (store_map lifts the stop). A map another request builds
 * from half-imported data in the meantime is dropped once more when this request ends.
 *
 * @param mixed $meta_id Unused.
 * @param int $post_id Unused: every map is dropped, they are cheap to build again.
 * @param string $meta_key The key written.
 */
    public function invalidate_on_meta_change($meta_id = 0, $post_id = 0, $meta_key = '') {
        if (!is_string($meta_key) || !in_array($meta_key, self::CACHE_META_KEYS, true)) return;

        if (!self::$maps_dropped) {
            $this->invalidate_cache();
            return;
        }
        if (!self::$final_drop_queued) {
            self::$final_drop_queued = true;
            add_action('shutdown', [$this, 'invalidate_cache']);
        }
    }

    /**
 * Cache a map for an hour. A map that is built again can be made from data written since the last drop, so the
 * next write of meta the maps depend on has to drop it.
 *
 * @param string $key Transient key.
 * @param string $xml The map.
 */
    public static function store_map(string $key, string $xml): void {
        set_transient($key, $xml, HOUR_IN_SECONDS);
        self::$maps_dropped = false;
    }

    /**
 * Keep WordPress core's redirect_canonical from 301-redirecting our
 * XML sitemap URLs to a trailing-slash variant (/sitemap.xml ->
 * /sitemap.xml/). On any site whose permalink structure uses a trailing
 * slash, redirect_canonical fires on template_redirect *before* our
 * render_sitemap and appends the slash — so crawlers and Google Search
 * Console get a 301 instead of the XML and report "couldn't fetch" /
 * "general HTTP error" for the index while child sitemaps that were
 * submitted directly still passed. A sitemap file must resolve with a 200
 * at its exact URL, so we bail out of canonicalisation for sitemap
 * requests (index, per-post-type, and video). The query var is already
 * populated by parse_request at this point for both the slashed and
 * unslashed forms, so this matches every sitemap request.
 */
    public function prevent_canonical_redirect($redirect_url, $requested_url) {
        if (get_query_var('rankforge_sitemap')) {
            return false;
        }
        return $redirect_url;
    }

    public function register_rewrites() {
        self::add_rewrite_rules();
    }

    /**
 * The address of a map, the one the site answers (BUG-RANK-ENV-01). The rewrite rules of the maps exist only with pretty
 * permalinks; on a site with plain ones /sitemap_index.xml is taken for the home page and answers 301 to it, while the
 * query variable works without any rule. Every place that names a map (robots.txt, the <loc> of the index, the Settings
 * screen) gets its address here.
 *
 * @param string $type 'index' for the sitemap index, 'video' for the video map, any other name for the map of that post type.
 * @return string /sitemap_index.xml or /<type>-sitemap.xml; with plain permalinks /?rankforge_sitemap=<type>.
 */
    public static function map_url(string $type = 'index'): string {
        if ('' === (string) get_option('permalink_structure', '')) {
            return home_url('/?rankforge_sitemap=' . rawurlencode($type));
        }
        return home_url('index' === $type ? '/sitemap_index.xml' : '/' . $type . '-sitemap.xml');
    }

    /** The rewrite rules of the maps: pattern => query. */
    const REWRITE_RULES = [
        '^sitemap_index\.xml$'         => 'index.php?rankforge_sitemap=index',
        '^sitemap\.xml$'               => 'index.php?rankforge_sitemap=index',
        '^([a-z0-9_-]+)-sitemap\.xml$' => 'index.php?rankforge_sitemap=$matches[1]',
    ];

    /**
 * The rewrite rules of the maps. Added on every `init` (register_rewrites) and by the activation, see on_activate.
 */
    public static function add_rewrite_rules() {
        foreach (self::REWRITE_RULES as $pattern => $query) {
            add_rewrite_rule($pattern, $query, 'top');
        }
    }

    /**
 * Activation step: store the rewrite rules WITH the rules of the maps. They are added on `init`, which has run before
 * a plugin that is being activated is loaded (this request did not load it), so a flush that relied on `init` stored a
 * rule set without them and the index was a 404 until the permalinks were saved. Register first, flush after.
 */
    public static function on_activate() {
        self::add_rewrite_rules();
        flush_rewrite_rules();
    }

    /**
 * Deactivation step: store the rewrite rules WITHOUT the rules of the maps. The plugin was loaded for this request, so
 * its rules were added on `init` and WordPress would store them again with a plain flush; with the plugin gone nothing
 * answers them and /sitemap_index.xml would show the home page with a 200 instead of a 404. A rule of another plugin
 * is left as it is.
 */
    public static function on_deactivate() {
        global $wp_rewrite;
        if (is_object($wp_rewrite) && isset($wp_rewrite->extra_rules_top) && is_array($wp_rewrite->extra_rules_top)) {
            foreach (self::REWRITE_RULES as $pattern => $query) {
                if (isset($wp_rewrite->extra_rules_top[$pattern]) && $wp_rewrite->extra_rules_top[$pattern] === $query) {
                    unset($wp_rewrite->extra_rules_top[$pattern]);
                }
            }
        }
        flush_rewrite_rules();
    }

    public function add_query_vars($vars) {
        $vars[] = 'rankforge_sitemap';
        return $vars;
    }

    public function render_sitemap() {
        $type = get_query_var('rankforge_sitemap');
        if (!$type) return;

        $xml = $this->sitemap_for($type);
        if ($xml === null) {
            // No map at this address: a 404 like any other address that is not there, and the theme prints its 404
            // page when template_redirect is done (core's canonical redirect is already off for our addresses).
            global $wp_query;
            if (isset($wp_query) && is_object($wp_query)) $wp_query->set_404();
            status_header(404);
            nocache_headers();
            return;
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex');

        // Not HTML: full XML document sent with an explicit XML Content-Type header above and exit below.
        // esc_html/wp_kses would mangle the XML declaration and tag structure; every dynamic value (URLs,
        // dates, titles) is already escaped individually while the string is assembled in the generate_* methods.
        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- non-HTML XML payload, see comment above
        exit;
    }

    /**
 * The XML of one map: 'index' is the sitemap index, 'video' the video map, any other name the map of that post type.
 *
 * A site that discourages search engines serves no map at all. A post type is served only when the index announces it (get_indexed_types). Any other name, a type the owner
 * switched off, a type that is not public (a WooCommerce coupon, a navigation post) or a name no type has, is not a
 * map: null, and nothing is cached for it.
 *
 * @param string $type The part of the address before `-sitemap.xml`.
 * @return string|null The XML, or null when no map is served at that address.
 */
    public function sitemap_for($type) {
        // As WordPress core does with its own sitemap: a site that asks search engines to stay away
        // ("Discourage search engines", blog_public = 0) has no sitemap.
        if ('0' === (string) get_option('blog_public')) return null;
        if ($type === 'index') return $this->generate_index();
        if ($type === 'video') return $this->generate_video_sitemap();
        if (!in_array($type, $this->get_indexed_types(), true)) return null;
        return $this->generate_post_type_sitemap($type);
    }

    /**
 * The <lastmod> element for a MySQL *_gmt value, or '' when the value gives no date.
 *
 * The *_gmt columns hold UTC. mysql2date reads its input as the site's local time and stamps the site's offset on it,
 * so mysql2date('c', $gmt) wrote an edit at 08:40 UTC as 08:40-04:00 on a New York site: four hours later than it
 * happened, in the future for a recent post, and search engines do not use a <lastmod> in the future. The value is read
 * as UTC and written as UTC, with the +00:00 offset, the same on every site whatever its time zone. The element is
 * optional, so an empty or zero date (posts written straight into the table) leaves it out.
 *
 * @param mixed $gmt A post_modified_gmt value ('Y-m-d H:i:s', UTC).
 */
    public static function lastmod_element($gmt): string {
        $gmt = is_string($gmt) ? trim($gmt) : '';
        if ($gmt === '' || strpos($gmt, '0000-00-00') === 0) return '';
        try {
            $date = new DateTimeImmutable($gmt, new DateTimeZone('UTC'));
        } catch (Exception $e) {
            return '';
        }
        return '  <lastmod>' . $date->setTimezone(new DateTimeZone('UTC'))->format('c') . '</lastmod>' . "\n";
    }

    /**
 * Generate sitemap index.
 */
    private function generate_index() {
        $cached = get_transient('rankforge_sitemap_index');
        if ($cached) return $cached;

        // which post types ship in the sitemap is driven by the
        // "Show in search results" toggle next to each Title Template
        // (rankforge_posttype_robots[pt]['noindex']), not a separate
        // "Include Post Types" list in Sitemap settings. A single switch
        // drives both the robots noindex tag and sitemap inclusion.
        $enabled = $this->get_indexed_types();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url($this->stylesheet_url()) . '"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        global $wpdb;
        foreach ($enabled as $pt) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
            $lastmod = $wpdb->get_var($wpdb->prepare(
                "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password = ''",
                $pt
            ));
            if (!$lastmod) continue;

            $xml .= '<sitemap>' . "\n";
            $xml .= '  <loc>' . esc_url(self::map_url($pt)) . '</loc>' . "\n";
            $xml .= self::lastmod_element($lastmod);
            $xml .= '</sitemap>' . "\n";
        }

        $xml .= '</sitemapindex>';

        self::store_map('rankforge_sitemap_index', $xml);
        return $xml;
    }

    /**
 * Generate post type sitemap.
 */
    private function generate_post_type_sitemap($post_type) {
        $cached = get_transient('rankforge_sitemap_' . $post_type);
        if ($cached) return $cached;

        $settings = get_option('rankforge_sitemap_settings', []);
        $max_urls = (int) ($settings['max_urls'] ?? 1000);

        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table from $wpdb->prefix; one-time/admin read
        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_modified_gmt FROM {$wpdb->posts}
             WHERE post_type = %s AND post_status = 'publish' AND post_password = ''
             ORDER BY post_modified_gmt DESC LIMIT %d",
            $post_type, $max_urls
        ));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url($this->stylesheet_url()) . '"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        $xml .= '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        $is_product_sitemap = ($post_type === 'product' && taxonomy_exists('product_visibility'));

        foreach ($posts as $post) {
            // Skip noindex posts
            if (RANKFORGE_Robots_Meta::is_noindex($post->ID)) continue;

            // skip WooCommerce products hidden from search results
            // (catalog_visibility 'hidden' or 'catalog' carries the
            // 'exclude-from-search' product_visibility term). Such products
            // must never appear in the XML sitemap we submit to Google.
            if ($is_product_sitemap && has_term('exclude-from-search', 'product_visibility', $post->ID)) {
                continue;
            }

            $url = get_permalink($post->ID);

            // A post whose canonical is another address is not listed at its own: the map and the canonical would
            // contradict each other (an import from Yoast puts such a canonical into the post; Yoast leaves the post out).
            if (self::canonical_points_elsewhere($post->ID, $url)) continue;

            $xml .= '<url>' . "\n";
            $xml .= '  <loc>' . esc_url($url) . '</loc>' . "\n";
            $xml .= self::lastmod_element($post->post_modified_gmt);

            // Featured image
            $thumb_id = get_post_thumbnail_id($post->ID);
            if ($thumb_id) {
                $img_url = wp_get_attachment_url($thumb_id);
                if ($img_url) {
                    $xml .= '  <image:image>' . "\n";
                    $xml .= '    <image:loc>' . esc_url($img_url) . '</image:loc>' . "\n";
                    $xml .= '  </image:image>' . "\n";
                }
            }

            $xml .= '</url>' . "\n";
        }

        $xml .= '</urlset>';

        self::store_map('rankforge_sitemap_' . $post_type, $xml);
        return $xml;
    }

    /**
 * Does the canonical the owner set for a post (the one the page prints, RANKFORGE_Meta_Generator::get_custom_canonical_url)
 * name another address than $url? A post with no canonical of its own, or whose canonical is the address itself, does not.
 * The slash at the end and the case of the host do not make an address another one.
 *
 * @param int $post_id The post.
 * @param string $url The address the map would list for it.
 */
    public static function canonical_points_elsewhere($post_id, $url): bool {
        if (!class_exists('RANKFORGE_Meta_Generator')) return false;
        $canonical = RANKFORGE_Meta_Generator::get_custom_canonical_url($post_id);
        if ($canonical === '') return false;
        return self::address_key($canonical) !== self::address_key((string) $url);
    }

    
    private static function address_key(string $url): string {
        // The bytes of a non-ASCII character are written as %XX before the address is cut into parts: parse_url garbles
        // some of them (0x80, 0x82, ... come back as "_"), and the address with the character and the one with its %XX
        // must come out the same.
        $url   = (string) preg_replace_callback('/[^\x00-\x7F]/', static function (array $m): string {
            return rawurlencode($m[0]);
        }, $url);
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) return $url;
        return strtolower((string) ($parts['scheme'] ?? '')) . '://' . strtolower($parts['host'])
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . self::normalize_percent_encoding(rtrim((string) ($parts['path'] ?? ''), '/'))
            . (isset($parts['query']) ? '?' . self::normalize_percent_encoding((string) $parts['query']) : '');
    }

    /**
 * One form for a path or a query: a %XX that stands for a letter, a digit, - . _ or ~ is written as that character;
 * any other %XX (a byte of a non-ASCII character, an encoded slash, ?, &, =, %) stays encoded with its hex digits in
 * capitals, since an encoded slash is not a slash.
 */
    private static function normalize_percent_encoding(string $part): string {
        return (string) preg_replace_callback('/%([0-9A-Fa-f]{2})/', static function (array $m): string {
            $byte = chr((int) hexdec($m[1]));
            if (preg_match('/^[A-Za-z0-9\-._~]$/', $byte) === 1) return $byte;
            return '%' . strtoupper($m[1]);
        }, $part);
    }

    /**
 * Generate video sitemap (delegated to Video SEO if available).
 */
    private function generate_video_sitemap() {
        if (class_exists('RANKFORGE_Video_Seo')) {
            return RANKFORGE_Video_Seo::instance()->generate_video_sitemap_xml();
        }
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
    }

    /**
 * Stylesheet URL for human-friendly sitemap rendering in browsers.
 * Filterable so themes can swap in a custom XSL if needed.
 */
    private function stylesheet_url(): string {
        // Built from the plugin's own file rather than a hardcoded directory
        // name: the folder a site installs this under is not guaranteed to be
        // "rankforge", and the wp.org slug differs from it besides.
        $default = RANKFORGE_URL . 'assets/sitemap.xsl';
        return apply_filters('rankforge_sitemap_stylesheet_url', $default);
    }

    /**
 * Invalidate all sitemap caches.
 */
    public function invalidate_cache($post_id = 0) {
        self::$maps_dropped = true;
        delete_transient('rankforge_sitemap_index');
        delete_transient('rankforge_video_sitemap');

        $types = $this->get_default_types();
        foreach ($types as $pt) {
            delete_transient('rankforge_sitemap_' . $pt);
        }
    }

    /**
 * Post types to include in the sitemap. controlled by the
 * "Show in search results" toggle in Title Templates
 * (rankforge_posttype_robots[pt]['noindex']). A post type is INCLUDED
 * when its noindex flag is empty/false. Attachment excluded always.
 *
 * This replaces the previous `rankforge_sitemap_settings[enabled_types]`
 * list which duplicated the same decision and forced the user to
 * uncheck in two places.
 */
    private function get_indexed_types() {
        $all = $this->get_default_types();
        $robots = get_option('rankforge_posttype_robots', []);
        $out = [];
        foreach ($all as $pt) {
            $noindex = !empty($robots[$pt]['noindex']);
            if (!$noindex) $out[] = $pt;
        }
        return $out;
    }

    /**
 * Get default enabled post types.
 */
    private function get_default_types() {
        $types = get_post_types(['public' => true], 'names');
        unset($types['attachment']);
        return array_values($types);
    }
}
