<?php
/**
 * DominoPost SEO Suite - core.
 *
 * Options, defaults, helpers and bootstrapping of every SEO sub-module.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_SEO
{
    const OPTION_KEY = 'dominopost_seo_options';

    /** @var DominoPost_SEO|null */
    private static $instance = null;

    /** @var array|null */
    private static $options_cache = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $dir = DOMINOPOST_PLUGIN_DIR . 'includes/seo/';

        require_once $dir . 'class-dominopost-seo-frontend.php';
        require_once $dir . 'class-dominopost-seo-breadcrumbs.php';
        require_once $dir . 'class-dominopost-seo-schema.php';
        require_once $dir . 'class-dominopost-seo-metabox.php';
        require_once $dir . 'class-dominopost-seo-redirects.php';
        require_once $dir . 'class-dominopost-seo-import.php';
        require_once $dir . 'class-dominopost-seo-ai.php';
        require_once $dir . 'class-dominopost-seo-legacy.php';
        require_once $dir . 'class-dominopost-seo-images.php';
        require_once $dir . 'class-dominopost-seo-indexnow.php';
        require_once $dir . 'class-dominopost-seo-links.php';
        require_once $dir . 'class-dominopost-seo-rank-tracker.php';
        require_once $dir . 'class-dominopost-seo-rest.php';

        // Boot image SEO and instant indexing services
        DominoPost_SEO_Images::init();
        DominoPost_SEO_IndexNow::init();
        DominoPost_SEO_Rank_Tracker::init();

        // Front-end output is only registered when it is safe to do so.
        // (Skipped automatically if another SEO plugin is active.)
        new DominoPost_SEO_Frontend();
        new DominoPost_SEO_Schema();
        new DominoPost_SEO_Breadcrumbs();

        // Editor UI, redirects & REST are always available so that data can be
        // prepared / imported before switching another SEO plugin off.
        new DominoPost_SEO_Metabox();
        DominoPost_SEO_Redirects::instance();
        new DominoPost_SEO_REST();

        add_action('admin_menu', array($this, 'register_menu'), 11);
        add_action('admin_init', array($this, 'track_takeover'));
        add_filter('robots_txt', array($this, 'filter_robots_txt'), 20, 2);
        add_filter('dominopost_sitemap_excluded_ids', array($this, 'exclude_noindex_from_sitemap'));
    }

    /* ---------------------------------------------------------------------
     * Admin menu
     * ------------------------------------------------------------------ */

    public function register_menu()
    {
        add_submenu_page(
            'dominopost-settings',
            __('DominoPost SEO Suite', 'dominopost-advanced-post-editor'),
            __('SEO Suite', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-seo',
            array($this, 'render_page')
        );

        add_submenu_page(
            'dominopost-settings',
            __('Image SEO', 'dominopost-advanced-post-editor'),
            __('Image SEO', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-image-seo',
            array($this, 'render_page')
        );
    }

    public function render_page()
    {
        $react_admin = new DominoPost_Admin_React();
        $react_admin->render_root();
    }

    /* ---------------------------------------------------------------------
     * Options
     * ------------------------------------------------------------------ */

    public static function defaults()
    {
        return array(
            'enabled'           => '1',
            'force_output'      => '0',
            'separator'         => '-',
            'templates'         => array(
                'home'     => array('title' => '%sitename% %sep% %tagline%', 'desc' => ''),
                'post'     => array('title' => '%title% %sep% %sitename%', 'desc' => ''),
                'page'     => array('title' => '%title% %sep% %sitename%', 'desc' => ''),
                '_singular' => array('title' => '%title% %sep% %sitename%', 'desc' => ''),
                '_tax'     => array('title' => '%term% %sep% %sitename%', 'desc' => ''),
                'author'   => array('title' => '%author% %sep% %sitename%', 'desc' => ''),
                'date'     => array('title' => '%date% %sep% %sitename%', 'desc' => ''),
                'search'   => array('title' => 'Search Results for "%search%" %sep% %sitename%', 'desc' => ''),
                'notfound' => array('title' => 'Page not found %sep% %sitename%', 'desc' => ''),
                'archive'  => array('title' => '%archive_title% %sep% %sitename%', 'desc' => ''),
            ),
            'noindex_date'      => '1',
            'noindex_author'    => '0',
            'noindex_tax'       => array(),
            'noindex_post_types' => array(),
            // Social
            'og_enabled'        => '1',
            'twitter_enabled'   => '1',
            'twitter_card'      => 'summary_large_image',
            'twitter_site'      => '',
            'default_image'     => '',
            'facebook_app_id'   => '',
            // Schema / knowledge graph
            'schema_enabled'    => '1',
            'org_type'          => 'Organization',
            'org_name'          => '',
            'org_logo'          => '',
            'social_profiles'   => '',
            'schema_article'    => 'Article',
            // Breadcrumbs
            'bc_separator'      => '»',
            'bc_home'           => 'Home',
            'bc_show_current'   => '1',
            // Technical
            'redirect_attachments'        => '1',
            'auto_redirect_slug'          => '1',
            'auto_redirect_404_fuzzy'     => '1',
            'auto_redirect_404_threshold' => '75',
            'log_404'                     => '1',
            'robots_txt'                  => '',
            'legacy_fallback'             => '1',
            'wc_remove_category_base'     => '0',
            // Modular Feature Toggles (Rank Math PRO Model)
            'modules'              => array(
                'instant_indexing' => '1',
                'image_seo'        => '1',
                'schema'           => '1',
                'redirects'        => '1',
                'sitemap'          => '1',
                'local_seo'        => '0',
                'rank_tracker'     => '1',
            ),
            'image_seo'            => DominoPost_SEO_Images::get_default_settings(),
            'indexnow_key'         => '',
            'indexnow_logs'        => array(),
            // Local SEO
            'local_type'           => 'LocalBusiness',
            'local_name'           => '',
            'local_phone'          => '',
            'local_street'         => '',
            'local_city'           => '',
            'local_state'          => '',
            'local_postcode'       => '',
            'local_country'        => '',
        );
    }

    public static function get_options($refresh = false)
    {
        if (null === self::$options_cache || $refresh) {
            $saved    = get_option(self::OPTION_KEY, array());
            $defaults = self::defaults();
            $merged   = wp_parse_args(is_array($saved) ? $saved : array(), $defaults);

            // Templates are merged per key so new defaults always exist.
            $templates = $defaults['templates'];
            if (!empty($saved['templates']) && is_array($saved['templates'])) {
                foreach ($saved['templates'] as $key => $tpl) {
                    if (!is_array($tpl)) {
                        continue;
                    }
                    $templates[$key] = wp_parse_args($tpl, array('title' => '', 'desc' => ''));
                }
            }
            $merged['templates'] = $templates;
            self::$options_cache = $merged;
        }
        return self::$options_cache;
    }

    public static function get($key, $default = '')
    {
        $options = self::get_options();
        return isset($options[$key]) ? $options[$key] : $default;
    }

    public static function save_options($input)
    {
        $d   = self::defaults();
        $cur = self::get_options(true);
        $out = $cur;

        $flags = array(
            'enabled', 'force_output', 'noindex_date', 'noindex_author', 'og_enabled', 'twitter_enabled',
            'schema_enabled', 'bc_show_current', 'redirect_attachments', 'auto_redirect_slug', 'log_404', 'legacy_fallback',
            'wc_remove_category_base',
        );
        foreach ($flags as $f) {
            if (isset($input[$f])) {
                $out[$f] = ($input[$f] === true || $input[$f] === '1' || $input[$f] === 1 || $input[$f] === 'true') ? '1' : '0';
            }
        }

        $texts = array('separator', 'twitter_site', 'org_name', 'bc_separator', 'bc_home', 'facebook_app_id');
        foreach ($texts as $t) {
            if (isset($input[$t])) {
                $out[$t] = DominoPost_SEO::clean_line(wp_unslash($input[$t]));
            }
        }
        if (isset($input['twitter_card']) && in_array($input['twitter_card'], array('summary', 'summary_large_image'), true)) {
            $out['twitter_card'] = $input['twitter_card'];
        }
        if (isset($input['org_type']) && in_array($input['org_type'], array('Organization', 'Person'), true)) {
            $out['org_type'] = $input['org_type'];
        }
        if (isset($input['schema_article']) && in_array($input['schema_article'], array('Article', 'BlogPosting', 'NewsArticle', 'none'), true)) {
            $out['schema_article'] = $input['schema_article'];
        }
        foreach (array('default_image', 'org_logo') as $u) {
            if (isset($input[$u])) {
                $out[$u] = esc_url_raw(trim($input[$u]));
            }
        }
        if (isset($input['social_profiles'])) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $input['social_profiles']);
            $urls  = array();
            foreach ($lines as $line) {
                $url = esc_url_raw(trim($line));
                if ($url) {
                    $urls[] = $url;
                }
            }
            $out['social_profiles'] = implode("\n", array_unique($urls));
        }
        foreach (array('noindex_tax', 'noindex_post_types') as $arr) {
            if (isset($input[$arr]) && is_array($input[$arr])) {
                $out[$arr] = array_values(array_filter(array_map('sanitize_key', $input[$arr])));
            }
        }
        if (isset($input['templates']) && is_array($input['templates'])) {
            foreach ($input['templates'] as $key => $tpl) {
                $key = sanitize_key($key);
                if ($key === '' || !is_array($tpl)) {
                    continue;
                }
                $out['templates'][$key] = array(
                    'title' => isset($tpl['title']) ? DominoPost_SEO::clean_line(wp_unslash($tpl['title'])) : '',
                    'desc'  => isset($tpl['desc']) ? DominoPost_SEO::clean_line(wp_unslash($tpl['desc'])) : '',
                );
            }
        }
        if (isset($input['robots_txt'])) {
            $out['robots_txt'] = DominoPost_SEO::clean_text(wp_unslash($input['robots_txt']));
        }

        update_option(self::OPTION_KEY, $out, false);
        self::$options_cache = null;
        return self::get_options(true);
    }

    /* ---------------------------------------------------------------------
     * Environment helpers
     * ------------------------------------------------------------------ */

    /**
     * Other SEO plugins that are currently active.
     *
     * @return array slug => label
     */
    public static function detect_conflicts()
    {
        static $cache = null;
        // Constants of other plugins only exist once they have been loaded. DominoPost loads early
        // (alphabetical order), so never trust (or cache) a result from before 'plugins_loaded'.
        if ($cache !== null && did_action('plugins_loaded')) {
            return $cache;
        }

        $found = array();
        if (defined('WPSEO_VERSION')) {
            $found['yoast'] = 'Yoast SEO';
        }
        if (defined('RANK_MATH_VERSION') || class_exists('RankMath', false)) {
            $found['rankmath'] = 'Rank Math';
        }
        if (defined('AIOSEO_VERSION') || function_exists('aioseo')) {
            $found['aioseo'] = 'All in One SEO';
        }
        if (defined('SEOPRESS_VERSION')) {
            $found['seopress'] = 'SEOPress';
        }
        if (defined('THE_SEO_FRAMEWORK_VERSION')) {
            $found['tsf'] = 'The SEO Framework';
        }
        if (defined('SLIM_SEO_VER')) {
            $found['slimseo'] = 'Slim SEO';
        }
        if (defined('SMARTCRAWL_VERSION')) {
            $found['smartcrawl'] = 'SmartCrawl';
        }
        if (defined('SQ_VERSION')) {
            $found['squirrly'] = 'Squirrly SEO';
        }
        $found = apply_filters('dominopost_seo_conflicts', $found);

        if (did_action('plugins_loaded')) {
            $cache = $found;
        }
        return $found;
    }

    /**
     * Another SEO plugin is running and the site owner has not forced DominoPost to print tags.
     * In this state DominoPost keeps its hands off everything that would overlap (tags, schema,
     * editor box, automatic redirects, 404 logging, robots.txt override).
     */
    public static function other_plugin_in_control()
    {
        return !empty(self::detect_conflicts()) && self::get('force_output') !== '1';
    }

    /**
     * Post SEO value: DominoPost's own value, otherwise whatever a previous SEO plugin left behind
     * (only for posts DominoPost has not managed yet - see DominoPost_SEO_Legacy).
     */
    public static function pm($post_id, $key)
    {
        $v = get_post_meta($post_id, '_dominopost_seo_' . $key, true);
        if (($v === '' || $v === false) && DominoPost_SEO_Legacy::enabled()) {
            return DominoPost_SEO_Legacy::post($post_id, $key);
        }
        return $v;
    }

    /**
     * Term SEO value with the same legacy fallback.
     *
     * @param WP_Term $term
     */
    public static function tm($term, $key)
    {
        $v = get_term_meta($term->term_id, '_dominopost_seo_' . $key, true);
        if (($v === '' || $v === false) && DominoPost_SEO_Legacy::enabled()) {
            return DominoPost_SEO_Legacy::term($term, $key);
        }
        return $v;
    }

    /* ---------------------------------------------------------------------
     * Takeover tracking (another SEO plugin was deactivated)
     * ------------------------------------------------------------------ */

    const LAST_CONFLICTS_OPTION = 'dominopost_seo_last_conflicts';
    const TAKEOVER_OPTION       = 'dominopost_seo_takeover';

    public function track_takeover()
    {
        if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        $now  = self::detect_conflicts();
        $last = get_option(self::LAST_CONFLICTS_OPTION, array());
        $last = is_array($last) ? $last : array();

        if ($now) {
            if ($now !== $last) {
                update_option(self::LAST_CONFLICTS_OPTION, $now, false);
            }
            return;
        }
        if (!$last) {
            return;
        }

        // Something was active before and is gone now: DominoPost is the SEO engine from here on.
        $carried = array();
        if (get_option(self::OPTION_KEY, false) === false) {
            // Never configured here: carry the old plugin's site-wide settings over (homepage title, separator...).
            foreach (array_keys($last) as $slug) {
                $n = DominoPost_SEO_Import::import_settings($slug, false);
                if ($n) {
                    $carried[$slug] = $n;
                }
            }
        }
        update_option(self::TAKEOVER_OPTION, array('from' => array_values($last), 'at' => time(), 'settings' => $carried, 'dismissed' => 0), false);
        update_option(self::LAST_CONFLICTS_OPTION, array(), false);
        self::$options_cache = null;
    }

    public static function get_takeover()
    {
        $t = get_option(self::TAKEOVER_OPTION, array());
        if (!empty(self::detect_conflicts())) {
            return null; // another SEO plugin is active again: DominoPost is not in charge
        }
        return (is_array($t) && !empty($t['from']) && empty($t['dismissed'])) ? $t : null;
    }
    /**
     * Is the SEO Suite enabled?
     * Default is true ('1').
     */
    public static function is_enabled()
    {
        return self::get('enabled', '1') === '1';
    }

    /**
     * Should DominoPost print SEO tags on the front-end?
     */
    public static function should_output()
    {
        if (!self::is_enabled()) {
            return false;
        }
        if (self::get('force_output') === '1') {
            return true;
        }
        return empty(self::detect_conflicts());
    }

    /**
     * Post types the SEO box applies to.
     */
    public static function get_post_types()
    {
        $types = get_post_types(array('public' => true, 'show_ui' => true), 'objects');
        unset($types['attachment']);
        // Builder / internal types that should never carry SEO data.
        foreach (array('elementor_library', 'elementor-hf', 'e-floating-buttons', 'wpforms', 'ct_template', 'wp_block', 'wp_navigation') as $skip) {
            unset($types[$skip]);
        }
        $out = array();
        foreach ($types as $slug => $obj) {
            $out[$slug] = $obj->labels->singular_name;
        }
        return apply_filters('dominopost_seo_post_types', $out);
    }

    public static function get_taxonomies()
    {
        $taxes = get_taxonomies(array('public' => true, 'show_ui' => true), 'objects');
        $out   = array();
        foreach ($taxes as $slug => $obj) {
            if ($slug === 'post_format') {
                continue;
            }
            $out[$slug] = $obj->labels->singular_name;
        }
        return $out;
    }

    /* ---------------------------------------------------------------------
     * Text helpers
     * ------------------------------------------------------------------ */

    /**
     * Single-line sanitiser for templates / titles / descriptions.
     * Unlike sanitize_text_field() it keeps "%date%" and "%category%" intact
     * (WordPress strips "%da" / "%ca" as if they were percent-encoded octets).
     */
    public static function clean_line($s)
    {
        $s = wp_strip_all_tags((string) $s);
        $s = preg_replace('/[\r\n\t]+/', ' ', $s);
        return trim(preg_replace('/ {2,}/', ' ', $s));
    }

    /** Multi-line variant (robots.txt). */
    public static function clean_text($s)
    {
        return trim(str_replace("\r", '', wp_strip_all_tags((string) $s)));
    }
    public static function plain_text($html)
    {
        $html = strip_shortcodes((string) $html);
        $html = preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $html);
        $text = wp_strip_all_tags($html, true);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public static function truncate($text, $length = 155)
    {
        $text = trim((string) $text);
        if (function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') <= $length : strlen($text) <= $length) {
            return $text;
        }
        $cut  = function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : substr($text, 0, $length);
        $last = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ', 0, 'UTF-8') : strrpos($cut, ' ');
        if ($last !== false && $last > $length * 0.6) {
            $cut = function_exists('mb_substr') ? mb_substr($cut, 0, $last, 'UTF-8') : substr($cut, 0, $last);
        }
        return rtrim($cut, " \t\n\r\0\x0B,.;:-–—") . '…';
    }

    /**
     * Replace %variables% in a template.
     *
     * @param string $template
     * @param array  $vars name => value (without percent signs)
     */
    public static function replace_vars($template, $vars = array())
    {
        $sep = self::get('separator', '-');
        $vars = array_merge(array(
            'sitename'    => get_bloginfo('name'),
            'tagline'     => get_bloginfo('description'),
            'sep'         => $sep,
            'currentyear' => gmdate('Y'),
            'page'        => '',
        ), $vars);

        $paged = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($paged > 1 && $vars['page'] === '') {
            global $wp_query;
            $max = isset($wp_query->max_num_pages) ? (int) $wp_query->max_num_pages : 0;
            /* translators: 1: current page number, 2: total pages */
            $vars['page'] = $max > 1
                ? sprintf(__('Page %1$d of %2$d', 'dominopost-advanced-post-editor'), $paged, $max)
                : sprintf(__('Page %d', 'dominopost-advanced-post-editor'), $paged);
        }

        $search  = array();
        $replace = array();
        foreach ($vars as $k => $v) {
            $search[]  = '%' . $k . '%';
            $replace[] = is_scalar($v) ? (string) $v : '';
        }
        $out = str_replace($search, $replace, (string) $template);

        // Drop unknown variables.
        $out = preg_replace('/%[a-z_]+%/i', '', $out);
        $out = html_entity_decode(wp_strip_all_tags($out), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $out = trim(preg_replace('/\s+/u', ' ', $out));

        // Remove dangling / doubled separators caused by empty variables.
        if ($sep !== '') {
            $q   = preg_quote($sep, '/');
            $out = preg_replace('/(\s' . $q . '\s)(?:\s*' . $q . '\s)+/u', '$1', $out);
            $out = preg_replace('/^(?:' . $q . '\s+)+|(?:\s+' . $q . ')+$/u', '', $out);
        }
        return trim($out);
    }

    /* ---------------------------------------------------------------------
     * Post / term meta
     * ------------------------------------------------------------------ */

    public static function meta_keys()
    {
        return array(
            'title', 'desc', 'focus_kw', 'secondary_keywords', 'canonical', 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'max_image_preview',
            'og_title', 'og_desc', 'og_image', 'og_image_id', 'schema_type', 'score', 'breadcrumb_title',
            'redirect_url', 'redirect_type',
        );
    }

    public static function get_post_meta($post_id)
    {
        $out = array();
        foreach (self::meta_keys() as $k) {
            $out[$k] = get_post_meta($post_id, '_dominopost_seo_' . $k, true);
        }
        return $out;
    }

    /* ---------------------------------------------------------------------
     * robots.txt
     * ------------------------------------------------------------------ */

    public function filter_robots_txt($output, $public)
    {
        $custom = trim((string) self::get('robots_txt'));
        if ($custom === '' || self::other_plugin_in_control()) {
            return $output;
        }

        // Preserve any Sitemap lines that were appended by other code (e.g. the DominoPost sitemap).
        $sitemaps = array();
        if (preg_match_all('/^\s*Sitemap:\s*(\S+)\s*$/mi', $output, $m)) {
            $sitemaps = $m[1];
        }
        $result = $custom . "\n";
        foreach (array_unique($sitemaps) as $url) {
            if (stripos($custom, $url) === false) {
                $result .= "\nSitemap: " . esc_url_raw($url);
            }
        }
        return rtrim($result) . "\n";
    }

    /* ---------------------------------------------------------------------
     * Sitemap integration (additive, via filter)
     * ------------------------------------------------------------------ */

    /**
     * Keep noindex posts out of the DominoPost XML sitemap.
     */
    public function exclude_noindex_from_sitemap($ids)
    {
        global $wpdb;
        $ids = is_array($ids) ? $ids : array();
        $noindex = $wpdb->get_col(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dominopost_seo_noindex' AND meta_value = '1' LIMIT 5000"
        );
        if ($noindex) {
            $ids = array_merge($ids, array_map('intval', $noindex));
        }
        if (DominoPost_SEO_Legacy::enabled()) {
            $ids = array_merge($ids, DominoPost_SEO_Legacy::noindex_post_ids());
        }
        return array_values(array_unique($ids));
    }
}
