<?php

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Sitemap
{
    const CACHE_VERSION_OPTION = 'tam_rank_sitemap_cache_version';

    const POST_CHUNK = 500;

    const ENTRIES_PER_PAGE = 1000;

    const PAGED_OPTION = 'tam_rank_sitemap_paged';

    const EXCLUDE_META = '_tam_rank_exclude_from_sitemap';

    public static $hold_exclusion_clear = false;

    private $sitemap_settings;

    private $exact_redirect_rules = null;

    private $candidate_memo = array();

    private $redirect_clear_scheduled = false;

    public function __construct()
    {
        $this->sitemap_settings = tam_rank_cached_option('tam_rank_sitemap_settings', array());

        if (tam_rank_sitemap_is_enabled()) {
            add_filter('wp_sitemaps_enabled', '__return_false', 1);
        }

        add_action('init', array($this, 'intercept_sitemap_request'), 0);

        add_action('parse_request', array($this, 'intercept_sitemap_request'), 0);

        add_action('transition_post_status', array($this, 'maybe_clear_sitemap_cache_on_transition'), 10, 3);
        add_action('before_delete_post', array($this, 'maybe_clear_sitemap_cache_on_delete'));
        add_action('post_updated', array($this, 'maybe_clear_sitemap_cache_on_password_change'), 10, 3);

        add_action('add_attachment', array($this, 'clear_sitemap_cache'));
        add_action('edit_attachment', array($this, 'clear_sitemap_cache'));
        add_action('delete_attachment', array($this, 'clear_sitemap_cache'));

        add_action('edited_term', array($this, 'clear_sitemap_cache'));
        add_action('created_term', array($this, 'clear_sitemap_cache'));
        add_action('delete_term', array($this, 'clear_sitemap_cache'));

        foreach (array('added', 'updated', 'deleted') as $when) {
            add_action($when . '_post_meta', array($this, 'maybe_clear_sitemap_cache_on_exclusion'), 10, 3);
            add_action($when . '_term_meta', array($this, 'maybe_clear_sitemap_cache_on_term_exclusion'), 10, 3);
        }
        add_action('wp_ajax_tam_rank_regenerate_sitemap', array($this, 'regenerate_sitemap_ajax'));

        add_action('update_option_tam_rank_sitemap_settings', array($this, 'clear_sitemap_cache'));

        add_action('tamrank_meta_csv_import_done', array($this, 'clear_sitemap_cache'));
        add_action('tamrank_meta_csv_rollback_done', array($this, 'clear_sitemap_cache'));

        add_action('tamrank_redirects_changed', array($this, 'schedule_cache_clear_for_redirects'));
        add_action('update_option_tam_rank_sitemap_settings', array($this, 'maybe_flush_rewrites_on_switch'), 10, 2);
        add_action('update_option_tam_rank_general_settings', array($this, 'clear_sitemap_cache'));
        add_action('add_option_tam_rank_general_settings', array($this, 'clear_sitemap_cache'));

        add_filter('attachment_fields_to_edit', array($this, 'add_attachment_sitemap_field'), 10, 2);
        add_filter('attachment_fields_to_save', array($this, 'save_attachment_sitemap_field'), 10, 2);

        add_action('admin_enqueue_scripts', array($this, 'enqueue_attachment_field_assets'));
    }

    public function enqueue_attachment_field_assets($hook)
    {
        if (!in_array($hook, array('upload.php', 'post.php', 'post-new.php'), true)) {
            return;
        }
        wp_enqueue_style('tamrank-sitemap-attachment', TAM_RANK_PLUGIN_URL . 'assets/css/sitemap-attachment-field.css', array('tamrank-variables'), TAM_RANK_VERSION);
        wp_enqueue_script('tamrank-sitemap-attachment', TAM_RANK_PLUGIN_URL . 'assets/js/sitemap-attachment-field.js', array(), TAM_RANK_VERSION, true);
    }

    public function maybe_flush_rewrites_on_switch($old_value, $value)
    {
        $was = !is_array($old_value) || !array_key_exists('sitemap_enabled', $old_value)
            ? true
            : (bool) $old_value['sitemap_enabled'];
        $now = !is_array($value) || !array_key_exists('sitemap_enabled', $value)
            ? true
            : (bool) $value['sitemap_enabled'];

        if ($was === $now) {
            return;
        }

        if ($now) {
            add_filter('wp_sitemaps_enabled', '__return_false', 1);
        } else {
            remove_filter('wp_sitemaps_enabled', '__return_false', 1);
        }

        if (function_exists('wp_sitemaps_get_server')) {
            wp_sitemaps_get_server();
        }
        flush_rewrite_rules(false);
    }

    public function intercept_sitemap_request()
    {
        if (!tam_rank_sitemap_is_enabled()) {
            return;
        }

        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        $request_path = strtok($request_uri, '?');

        $relative = $this->relative_request_path($request_path);

        $index_target = $this->sitemap_index_redirect_target($relative);
        if ($index_target !== '') {
            wp_safe_redirect($index_target, 301);
            exit;
        }

        if (preg_match('/^\/sitemap\.xml$/i', $relative)) {
            $this->serve_sitemap('main');
        } elseif (preg_match('/^\/sitemap-([a-zA-Z0-9_-]+)\.xml$/i', $relative, $matches)) {
            $this->serve_sitemap(sanitize_key($matches[1]));
        } elseif (preg_match('/\/sitemap(?:-[a-zA-Z0-9_-]+)?\.xml$/i', $relative, $matches)) {
            $canonical = $this->sitemap_home_url($matches[0]);
            $canonical_path = (string) wp_parse_url($canonical, PHP_URL_PATH);
            if (untrailingslashit($canonical_path) !== untrailingslashit($request_path)) {
                wp_safe_redirect($canonical, 301);
                exit;
            }
        }
    }

    private function relative_request_path($request_path)
    {
        $home_path = (string) wp_parse_url($this->sitemap_home_url('/'), PHP_URL_PATH);
        $relative  = (string) $request_path;
        if ($home_path !== '' && $home_path !== '/' && strpos($relative, $home_path) === 0) {
            $relative = substr($relative, strlen($home_path) - 1);
        }
        return '/' . ltrim((string) $relative, '/');
    }

    public function sitemap_index_redirect_target($relative)
    {
        if (!preg_match('/^\/sitemap_index\.xml$/i', (string) $relative)) {
            return '';
        }
        if (!tam_rank_sitemap_is_enabled() || self::other_seo_plugin_active()) {
            return '';
        }
        return $this->sitemap_home_url('/sitemap.xml');
    }

    private static function other_seo_plugin_active()
    {
        $active = defined('WPSEO_VERSION')
            || class_exists('RankMath')
            || defined('AIOSEO_VERSION')
            || defined('SEOPRESS_VERSION')
            || class_exists('The_SEO_Framework\\Load')
            || function_exists('the_seo_framework')
            || defined('SLIM_SEO_VERSION');

        return (bool) apply_filters('tamrank_sitemap_index_other_seo_plugin', $active);
    }

    private function sitemap_home_url($path = '')
    {
        if ($this->multilingual_is_per_domain()) {
            return home_url($path);
        }

        $home = (string) get_option('home');
        if ($home === '') {
            return home_url($path);
        }

        return untrailingslashit($home) . '/' . ltrim((string) $path, '/');
    }

    private function serve_sitemap($type)
    {
        if (!defined('QM_DISABLED')) {
            define('QM_DISABLED', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- third-party Query Monitor constant; name is defined by that plugin
        }
        remove_action('shutdown', 'wp_ob_end_flush_all', 1);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        ob_start();

        $wpml_state  = $this->disable_wpml_id_adjustment();
        $xml_content = $this->generate_sitemap_content($type);
        $this->restore_wpml_id_adjustment($wpml_state);

        if ($xml_content === null) {
            ob_end_clean();
            $this->serve_not_found();
        }

        if (!headers_sent()) {
            status_header(200);
        }

        if (!headers_sent()) {
            header_remove('Content-Type');
            header_remove('X-Pingback');
            header_remove('Link');

            header('Content-Type: application/xml; charset=UTF-8');

            header('X-Robots-Tag: noindex, follow');

            header('Cache-Control: public, max-age=3600');
            header('Pragma: public');

            header('Vary: Accept-Encoding');
        }

        $xml_content = ltrim($xml_content);

        $xml_content = preg_replace('/<\?xml-stylesheet\b[^?]*\?>/', $this->stylesheet_instruction(), $xml_content, 1);
        // Sitemaps cached by 1.3.17 and older still carry the XHTML <script> that Search Console reports as an unknown tag; strip it on every serve.
        $xml_content = preg_replace('#\n?\t?<script xmlns="http://www\.w3\.org/1999/xhtml"[^>]*></script>#', '', $xml_content);

        if (strpos($xml_content, '<?xml') !== 0) {
            $xml_content = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml_content;
        }

        if (!headers_sent()) {
            header('Content-Length: ' . strlen($xml_content));
        }

        ob_get_clean();

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- complete XML sitemap document generated internally and sent with an XML content-type; HTML escaping would corrupt it.
        echo $xml_content;

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            if (ob_get_level() > 0) {
                ob_end_flush();
            }
            flush();
        }

        die();
    }

    private function serve_not_found()
    {
        if (!headers_sent()) {
            status_header(404);
            nocache_headers();
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Robots-Tag: noindex, follow');
        }
        echo 'Not Found';
        die();
    }

    private function disable_wpml_id_adjustment()
    {
        if (!class_exists('SitePress')) {
            return null;
        }

        global $sitepress, $sitepress_settings;

        $state = array(
            'had_key'  => is_array($sitepress_settings) && array_key_exists('auto_adjust_ids', $sitepress_settings),
            'previous' => is_array($sitepress_settings) && isset($sitepress_settings['auto_adjust_ids'])
                ? $sitepress_settings['auto_adjust_ids']
                : null,
            'filters'  => array(),
        );

        if (is_array($sitepress_settings)) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $sitepress_settings is WPML's own global; renaming it would write to a variable WPML never reads.
            $sitepress_settings['auto_adjust_ids'] = 0;
        }

        if (!is_object($sitepress)) {
            return $state;
        }

        $filters = array(
            array('category_link', 'category_link_adjust_id', 1, 1),
            array('get_term', 'get_term_adjust_id', 1, 1),
        );
        if (!$this->wpml_is_per_domain($sitepress)) {
            $filters[] = array('terms_clauses', 'terms_clauses', 10, 3);
            $filters[] = array('get_terms_args', 'get_terms_args_filter', 10, 2);
        }

        foreach ($filters as $filter) {
            if (!method_exists($sitepress, $filter[1])) {
                continue;
            }
            if (remove_filter($filter[0], array($sitepress, $filter[1]), $filter[2])) {
                $state['filters'][] = $filter;
            }
        }

        return $state;
    }

    private function restore_wpml_id_adjustment($state)
    {
        if (!is_array($state)) {
            return;
        }

        global $sitepress, $sitepress_settings;

        if (is_array($sitepress_settings)) {
            if ($state['had_key']) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- $sitepress_settings is WPML's own global; renaming it would write to a variable WPML never reads.
                $sitepress_settings['auto_adjust_ids'] = $state['previous'];
            } else {
                unset($sitepress_settings['auto_adjust_ids']);
            }
        }

        if (!is_object($sitepress)) {
            return;
        }

        foreach ($state['filters'] as $filter) {
            add_filter($filter[0], array($sitepress, $filter[1]), $filter[2], $filter[3]);
        }
    }

    private function wpml_is_per_domain($sitepress)
    {
        if (!method_exists($sitepress, 'get_setting')) {
            return false;
        }

        return (int) $sitepress->get_setting('language_negotiation_type', 0) === 2;
    }

    private function multilingual_is_per_domain()
    {
        if (class_exists('SitePress')) {
            global $sitepress;
            if (is_object($sitepress) && $this->wpml_is_per_domain($sitepress)) {
                return true;
            }
        }

        if (function_exists('PLL')) {
            $pll = PLL();
            if (is_object($pll) && isset($pll->options) && isset($pll->options['force_lang'])) {
                return (int) $pll->options['force_lang'] === 3;
            }
        }

        return false;
    }

    private function sitemap_cache_key($base)
    {
        if (!$this->multilingual_is_per_domain()) {
            return $base;
        }

        return $base . '_' . $this->sitemap_language_key()
            . '_' . (int) get_option(self::CACHE_VERSION_OPTION, 0);
    }

    private function sitemap_language_key()
    {
        if (function_exists('pll_current_language')) {
            $lang = (string) pll_current_language();
            if ($lang !== '') {
                return sanitize_key($lang);
            }
        }

        if (defined('ICL_LANGUAGE_CODE') && ICL_LANGUAGE_CODE) {
            return sanitize_key((string) ICL_LANGUAGE_CODE);
        }

        $host = (string) wp_parse_url((string) home_url('/'), PHP_URL_HOST);

        return $host !== '' ? substr(md5($host), 0, 8) : 'x';
    }

    private function generate_sitemap_content($type)
    {
        if ($type === 'main') {
            return $this->generate_sitemap_index();
        }

        $types = $this->sitemap_types();
        $slug  = (string) $type;
        $page  = 1;
        if (!isset($types[$slug])) {
            if (!preg_match('/^(.+?)([1-9][0-9]*)$/', $slug, $m) || !isset($types[$m[1]]) || (int) $m[2] < 2) {
                return null;
            }
            $slug = $m[1];
            $page = (int) $m[2];
        }

        $cache_key = $this->page_cache_key($slug, $page);
        $cached    = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $info  = $types[$slug];
        $ids   = $this->sitemap_candidates($info);
        $per   = self::entries_per_page();
        $pages = max(1, (int) ceil(count($ids) / $per));
        if ($page > $pages) {
            return null;
        }

        $slice   = array_slice($ids, ($page - 1) * $per, $per);
        $sitemap = $this->render_sitemap($this->page_urls($info, $slice, $page));
        set_transient($cache_key, $sitemap, 12 * HOUR_IN_SECONDS);
        $this->remember_page($slug, $page);

        return $sitemap;
    }

    public static function entries_per_page()
    {
        $per = (int) apply_filters('tam_rank_sitemap_entries_per_page', self::ENTRIES_PER_PAGE);
        return max(1, min(50000, $per));
    }

    private function sitemap_types()
    {
        $types = array();

        foreach (TamRank_Content_Type_Config::get_enabled_sitemap_slugs() as $pt) {
            if (!$this->post_type_listed($pt)) {
                continue;
            }
            $slug = ($pt === 'post') ? 'posts' : (($pt === 'page') ? 'pages' : $pt);
            $types[$slug] = array('kind' => 'post_type', 'name' => $pt);
        }

        foreach (TamRank_Content_Type_Config::get_enabled_sitemap_taxonomy_slugs() as $tax) {
            $obj = get_taxonomy($tax);
            if (!$obj || $obj->publicly_queryable === false || !$this->taxonomy_listed($tax)) {
                continue;
            }
            $types[$this->get_taxonomy_sitemap_slug($tax)] = array('kind' => 'taxonomy', 'name' => $tax);
        }

        if ($this->images_enabled()) {
            $types['images'] = array('kind' => 'images', 'name' => 'attachment');
        }

        return $types;
    }

    private function images_enabled()
    {
        $value = $this->get_setting('include_images', true);
        return !($value === false || $value === 0 || $value === '0' || $value === '' || $value === 'off');
    }

    private function noindex_post_types()
    {
        $out = array();
        if (!function_exists('tam_rank_content_type_noindex')) {
            return $out;
        }

        foreach (TamRank_Content_Type_Config::get_enabled_sitemap_slugs() as $pt) {
            if (!tam_rank_content_type_noindex('post_types', $pt)) {
                continue;
            }
            $keep = array();
            foreach (array((int) get_option('page_on_front'), (int) get_option('page_for_posts')) as $id) {
                if ($id > 0 && get_post_type($id) === $pt) {
                    $keep[] = $id;
                }
            }
            $out[$pt] = $keep;
        }

        return $out;
    }

    private function post_type_listed($post_type)
    {
        $noindex = $this->noindex_post_types();
        return !isset($noindex[$post_type]) || !empty($this->post_type_candidate_ids($post_type, 'id'));
    }

    private function taxonomy_noindex($taxonomy)
    {
        return function_exists('tam_rank_content_type_noindex') && tam_rank_content_type_noindex('taxonomies', $taxonomy);
    }

    private function taxonomy_listed($taxonomy)
    {
        return !$this->taxonomy_noindex($taxonomy) || !empty($this->collect_sitemap_term_ids($taxonomy));
    }

    // A taxonomy on noindex keeps the terms whose own robots leave out noindex, as the front end does.
    private function without_noindex_taxonomy_terms($taxonomy, array $term_ids)
    {
        if (!$this->taxonomy_noindex($taxonomy)) {
            return $term_ids;
        }

        $keep = array();
        if (function_exists('tamrank_noindex_type_post_sends_noindex')) {
            foreach ($this->own_robots_meta($taxonomy, 'term') as $term_id => $meta) {
                if (!tamrank_noindex_type_post_sends_noindex($meta)) {
                    $keep[$term_id] = true;
                }
            }
        }

        return array_values(array_filter($term_ids, function ($id) use ($keep) {
            return isset($keep[(int) $id]);
        }));
    }

    private function without_noindex_type_posts($post_type, array $ids)
    {
        $ids     = $this->without_woocommerce_noindex_pages($post_type, $ids);
        $noindex = $this->noindex_post_types();
        if (!isset($noindex[$post_type])) {
            return $ids;
        }

        $keep = array_flip($noindex[$post_type]);
        if (function_exists('tamrank_noindex_type_post_sends_noindex')) {
            foreach ($this->own_robots_meta($post_type) as $post_id => $meta) {
                if (!tamrank_noindex_type_post_sends_noindex($meta)) {
                    $keep[$post_id] = true;
                }
            }
        }

        return array_values(array_filter($ids, function ($id) use ($keep) {
            return isset($keep[$id]);
        }));
    }

    private function own_robots_meta($name, $kind = 'post')
    {
        if (!function_exists('tamrank_robots_meta_keys')) {
            return array();
        }

        global $wpdb;
        $keys         = tamrank_robots_meta_keys();
        $placeholders = implode(',', array_fill(0, count($keys), '%s'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one batch read; every value bound through prepare(), only a %s list of fixed length is interpolated; output cached.
        $sql  = $kind === 'term'
            ? "SELECT tm.term_id AS id, tm.meta_key, tm.meta_value
               FROM {$wpdb->termmeta} tm
               INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
               WHERE tt.taxonomy = %s
                 AND tm.meta_key IN ({$placeholders}) AND tm.meta_value <> ''"
            : "SELECT pm.post_id AS id, pm.meta_key, pm.meta_value
               FROM {$wpdb->postmeta} pm
               INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
               WHERE p.post_type = %s AND p.post_status = 'publish'
                 AND pm.meta_key IN ({$placeholders}) AND pm.meta_value <> ''";
        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge(array($name), $keys)));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $out = array();
        foreach ((array) $rows as $row) {
            $out[(int) $row->id][$row->meta_key] = $row->meta_value;
        }
        return $out;
    }

    private function without_woocommerce_noindex_pages($post_type, array $ids)
    {
        if ($post_type !== 'page' || !function_exists('wc_get_page_id') || !has_filter('wp_robots', 'wc_page_no_robots')) {
            return $ids;
        }

        $drop = array();
        foreach (array('cart', 'checkout', 'myaccount') as $page) {
            $page_id = (int) wc_get_page_id($page);
            if ($page_id > 0) {
                $drop[] = $page_id;
                foreach ($this->wcml_page_translations($page_id) as $translation_id) {
                    $drop[] = $translation_id;
                }
            }
        }

        return $drop ? array_values(array_diff($ids, $drop)) : $ids;
    }

    // Other-language copies of a WooCommerce page under WCML: wc_get_page_id() names only the request's language, so /en/cart/ stayed in the sitemap while noindex (1.3.15). Without WCML a translation is an ordinary page.
    private function wcml_page_translations($page_id)
    {
        if (!defined('WCML_VERSION')) {
            return array();
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
        $trid = apply_filters('wpml_element_trid', null, $page_id, 'post_page');
        if (!$trid) {
            return array();
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
        $translations = apply_filters('wpml_get_element_translations', null, $trid, 'post_page');
        $ids          = array();
        foreach ((array) $translations as $translation) {
            if (is_object($translation) && !empty($translation->element_id)) {
                $ids[] = (int) $translation->element_id;
            }
        }
        return $ids;
    }

    private function sitemap_candidates(array $info)
    {
        switch ($info['kind']) {
            case 'post_type':
                return $this->post_type_candidate_ids($info['name'], 'id');
            case 'taxonomy':
                return array_map('intval', (array) $this->collect_sitemap_term_ids($info['name']));
            case 'images':
                return $this->image_candidate_ids();
        }
        return array();
    }

    private function page_urls(array $info, array $slice, $page)
    {
        if ($info['kind'] === 'taxonomy') {
            return $this->get_taxonomy_urls($info['name'], $slice);
        }
        if ($info['kind'] === 'images') {
            return $this->image_page_urls($slice);
        }

        $post_type = $info['name'];
        $prefix    = ($post_type === 'post') ? 'posts' : (($post_type === 'page') ? 'pages' : null);
        list($changefreq, $priority) = $this->post_type_frequency($post_type, $prefix);

        $urls = $this->post_ids_to_urls($slice, $post_type, $changefreq, $priority, $this->images_enabled());

        if ((int) $page === 1) {
            $urls = $this->with_post_type_archive($post_type, $urls, $changefreq, $priority, $this->get_last_modified_date($post_type));
        }

        return $urls;
    }

    private function page_cache_key($slug, $page)
    {
        $base = 'tam_rank_sitemap_' . $slug;
        return $this->sitemap_cache_key((int) $page > 1 ? $base . '_p' . (int) $page : $base);
    }

    private function remember_page($slug, $page)
    {
        if ((int) $page < 2) {
            return;
        }
        $paged = get_option(self::PAGED_OPTION, array());
        $paged = is_array($paged) ? $paged : array();
        if (isset($paged[$slug]) && (int) $paged[$slug] >= (int) $page) {
            return;
        }
        $paged[$slug] = (int) $page;
        update_option(self::PAGED_OPTION, $paged, false);
    }

    public static function delete_paged_transients($slug = null, $from = 2)
    {
        $paged = get_option(self::PAGED_OPTION, array());
        if (!is_array($paged) || empty($paged)) {
            return;
        }
        $from = max(2, (int) $from);

        foreach ($paged as $name => $high) {
            if ($slug !== null && $name !== $slug) {
                continue;
            }
            for ($n = $from; $n <= (int) $high; $n++) {
                delete_transient('tam_rank_sitemap_' . $name . '_p' . $n);
            }
            if ($from <= 2) {
                unset($paged[$name]);
            } else {
                $paged[$name] = $from - 1;
            }
        }

        if (empty($paged)) {
            delete_option(self::PAGED_OPTION);
        } else {
            update_option(self::PAGED_OPTION, $paged, false);
        }
    }

    private function ids_lastmod(array $ids)
    {
        global $wpdb;

        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) {
            return '';
        }

        $in = implode(',', $ids);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- by primary key; $in holds intval()'d IDs; the index is cached.
        $last = $wpdb->get_var("SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE ID IN ($in)");

        return $last ? gmdate('c', strtotime($last)) : '';
    }

    private function generate_sitemap_index()
    {
        $cache_key = $this->sitemap_cache_key('tam_rank_sitemap_index');
        $cached    = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $sitemaps = array();
        $per      = self::entries_per_page();

        foreach ($this->sitemap_types() as $slug => $info) {
            $type_lastmod = '';
            if ($info['kind'] === 'taxonomy') {
                // The index only needs the newest date and whether any term has posts (1.3.17).
                $type_lastmod = $this->get_taxonomy_lastmod($info['name']);
                if ($type_lastmod === '') {
                    continue;
                }
            } elseif ($info['kind'] === 'images') {
                // Attachments are 'inherit': the newest listed one, not "now".
                $type_lastmod = $this->ids_lastmod($this->sitemap_candidates($info));
            } else {
                $type_lastmod = $this->get_last_modified_date($info['name']);
            }

            $ids   = $this->sitemap_candidates($info);
            $pages = max(1, (int) ceil(count($ids) / $per));

            for ($n = 1; $n <= $pages; $n++) {
                $lastmod = $type_lastmod;
                if ($pages > 1 && $info['kind'] !== 'taxonomy') {
                    $page_lastmod = $this->ids_lastmod(array_slice($ids, ($n - 1) * $per, $per));
                    if ($page_lastmod !== '') {
                        $lastmod = $page_lastmod;
                    }
                }
                $sitemaps[] = array(
                    'loc'     => home_url('/sitemap-' . $slug . ($n > 1 ? $n : '') . '.xml'),
                    'lastmod' => $lastmod,
                );
            }
        }

        if (count($sitemaps) > 1) {
            $index = $this->render_sitemap_index_xml($sitemaps);
            set_transient($cache_key, $index, 12 * HOUR_IN_SECONDS);
            return $index;
        }

        return $this->generate_main_sitemap();
    }

    private function generate_main_sitemap()
    {
        $cache_key = $this->sitemap_cache_key('tam_rank_sitemap_main');
        $cached_sitemap = get_transient($cache_key);

        if ($cached_sitemap) {
            return $cached_sitemap;
        }

        $urls = array();
        $seen = array();
        foreach ($this->get_content_groups($this->images_enabled()) as $group) {
            foreach ($group['urls'] as $entry) {
                $key = isset($entry['loc']) ? (string) $entry['loc'] : '';
                if ($key !== '' && isset($seen[$key])) {
                    if (!empty($entry['images']) && is_array($entry['images'])) {
                        $kept = $seen[$key];
                        $have = (isset($urls[$kept]['images']) && is_array($urls[$kept]['images'])) ? $urls[$kept]['images'] : array();
                        $urls[$kept]['images'] = array_merge($have, $entry['images']);
                    }
                    continue;
                }
                $seen[$key] = count($urls);
                $urls[]     = $entry;
            }
        }

        $sitemap_xml = $this->render_sitemap($urls);

        set_transient($cache_key, $sitemap_xml, 12 * HOUR_IN_SECONDS);

        return $sitemap_xml;
    }

    public function get_content_groups(bool $with_images = true, bool $current_language = false): array
    {
        $groups = array();

        $language  = $current_language ? $this->request_language() : '';
        $lang_only = $language !== '';

        $front_id = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        if ($front_id <= 0 || (string) get_post_meta($front_id, self::EXCLUDE_META, true) !== '1') {
            $groups[] = array(
                'type'  => 'home',
                'slug'  => 'home',
                'label' => tamrank__('frontend_home', 'Home'),
                'urls'  => array(
                    array(
                        'loc'        => $lang_only ? $this->language_home_url($language) : home_url('/'),
                        'title'      => tamrank__('frontend_home', 'Home'),
                        'lastmod'    => $this->get_last_modified_date(),
                        'changefreq' => 'daily',
                        'priority'   => '1.0',
                    ),
                ),
            );
        }

        $enabled_pt_slugs = TamRank_Content_Type_Config::get_enabled_sitemap_slugs();
        foreach ($enabled_pt_slugs as $pt_slug) {
            if (!$this->post_type_listed($pt_slug)) {
                continue;
            }
            $prefix   = ($pt_slug === 'post') ? 'posts' : (($pt_slug === 'page') ? 'pages' : null);
            $pt_obj   = get_post_type_object($pt_slug);
            $groups[] = array(
                'type'  => 'post_type',
                'slug'  => $pt_slug,
                'label' => ($pt_obj && isset($pt_obj->labels->name)) ? $pt_obj->labels->name : $pt_slug,
                'urls'  => $this->get_post_type_urls($pt_slug, $prefix, $with_images, $lang_only),
            );
        }

        $enabled_tax_slugs = TamRank_Content_Type_Config::get_enabled_sitemap_taxonomy_slugs();
        foreach ($enabled_tax_slugs as $tax_slug) {
            $tax = get_taxonomy($tax_slug);
            if (!$tax || $tax->publicly_queryable === false || !$this->taxonomy_listed($tax_slug)) {
                continue;
            }
            $groups[] = array(
                'type'  => 'taxonomy',
                'slug'  => $tax_slug,
                'label' => isset($tax->labels->name) ? $tax->labels->name : $tax_slug,
                'urls'  => $this->get_taxonomy_urls($tax_slug, null, $lang_only),
            );
        }

        return $groups;
    }

    private function request_language()
    {
        if (function_exists('pll_current_language')) {
            $lang = (string) pll_current_language();
            if ($lang !== '') {
                return $lang;
            }
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
        $lang = apply_filters('wpml_current_language', null);

        return (is_string($lang) && $lang !== '' && $lang !== 'all') ? $lang : '';
    }

    private function language_home_url($language)
    {
        if (function_exists('pll_home_url')) {
            $url = (string) pll_home_url($language);
            if ($url !== '') {
                return $url;
            }
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own public hook; the name is WPML's, not ours.
        $url = apply_filters('wpml_home_url', home_url('/'));

        return is_string($url) && $url !== '' ? $url : home_url('/');
    }

    private function get_post_type_urls(string $post_type, ?string $settings_prefix = null, bool $with_images = true, bool $current_language = false): array
    {
        list($changefreq, $priority) = $this->post_type_frequency($post_type, $settings_prefix);

        $ids = $this->post_type_candidate_ids($post_type, 'date', $current_language);

        return $this->with_post_type_archive($post_type, $this->post_ids_to_urls($ids, $post_type, $changefreq, $priority, $with_images), $changefreq, $priority);
    }

    private function post_type_frequency($post_type, $settings_prefix = null)
    {
        $type_defaults = array(
            'post' => array('changefreq' => 'weekly',  'priority' => '0.6'),
            'page' => array('changefreq' => 'monthly', 'priority' => '0.8'),
        );
        $default_changefreq = $type_defaults[$post_type]['changefreq'] ?? 'weekly';
        $default_priority   = $type_defaults[$post_type]['priority']   ?? '0.5';

        if ($settings_prefix !== null) {
            return array(
                $this->get_setting($settings_prefix . '_frequency', $default_changefreq),
                $this->get_setting($settings_prefix . '_priority',  $default_priority),
            );
        }

        return array($default_changefreq, $default_priority);
    }

    private function post_type_candidate_ids($post_type, $order = 'date', $current_language = false)
    {
        $memo_key = $post_type . '|' . $order . ($current_language ? '|lang:' . $this->request_language() : '');
        if (isset($this->candidate_memo[$memo_key])) {
            return $this->candidate_memo[$memo_key];
        }

        if ($current_language || $this->multilingual_is_per_domain()) {
            $ids = get_posts(array(
                'numberposts'      => -1,
                'fields'           => 'ids',
                'post_status'      => 'publish',
                'post_type'        => $post_type,
                'has_password'     => false,
                'orderby'          => $order === 'id' ? array('ID' => 'ASC') : array('date' => 'DESC', 'ID' => 'DESC'),
                'no_found_rows'    => true,
                'suppress_filters' => false,
            ));

            return $this->candidate_memo[$memo_key] = $this->without_excluded_posts($post_type, $this->without_noindex_type_posts($post_type, array_map('intval', (array) $ids)));
        }

        global $wpdb;

        $where = $wpdb->prepare(
            " AND {$wpdb->posts}.post_type = %s AND {$wpdb->posts}.post_status = 'publish' AND {$wpdb->posts}.post_password = ''",
            $post_type
        );

        $order_by = $order === 'id'
            ? "{$wpdb->posts}.ID ASC"
            : "{$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- raw read: get_posts() is language-filtered by multilingual plugins. $where is built here with prepare() (post type bound), no filter output (1.3.17). Output cached.
        $ids = $wpdb->get_col(
            "SELECT {$wpdb->posts}.ID
             FROM {$wpdb->posts}
             WHERE 1=1
               {$where}
             ORDER BY {$order_by}"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $this->candidate_memo[$memo_key] = $this->without_excluded_posts($post_type, $this->without_noindex_type_posts($post_type, array_map('intval', (array) $ids)));
    }

    private function without_excluded_posts($post_type, array $ids)
    {
        global $wpdb;

        if (empty($ids)) {
            return $ids;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- batch read of one type's flagged posts; prepared; output cached.
        $flagged = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.post_type = %s AND pm.meta_key = %s AND pm.meta_value = '1'",
            $post_type,
            self::EXCLUDE_META
        ));
        if (empty($flagged)) {
            return $ids;
        }

        $drop = array_flip(array_map('intval', $flagged));
        return array_values(array_filter($ids, function ($id) use ($drop) {
            return !isset($drop[(int) $id]);
        }));
    }

    private function post_ids_to_urls(array $ids, $post_type, $changefreq, $priority, $with_images)
    {
        global $wpdb;

        $urls       = array();
        $seen       = array();
        $taxonomies = get_object_taxonomies($post_type);
        $homes      = $post_type === 'page' ? $this->front_translation_homes() : array();

        foreach (array_chunk(array_map('intval', $ids), self::POST_CHUNK) as $chunk) {
            $in = implode(',', $chunk);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one block of rows by ID; $in is a list of intval()'d IDs from the query above.
            $rows = $wpdb->get_results("SELECT * FROM {$wpdb->posts} WHERE ID IN ($in)", OBJECT_K);

            $posts = array();
            foreach ($chunk as $id) {
                if (isset($rows[$id])) {
                    $posts[] = $rows[$id];
                }
            }
            unset($rows);

            update_post_caches($posts, $post_type, true, true);
            $this->prefetch_wpml_languages($chunk);
            foreach ($this->post_rows_to_urls($posts, $changefreq, $priority, $with_images, $seen, $homes) as $entry) {
                $urls[] = $entry;
            }
            unset($posts);

            wp_cache_delete_multiple($chunk, 'posts');
            wp_cache_delete_multiple($chunk, 'post_meta');
            foreach ($taxonomies as $taxonomy) {
                wp_cache_delete_multiple($chunk, $taxonomy . '_relationships');
            }
        }

        return $urls;
    }

    private function with_post_type_archive($post_type, array $urls, $changefreq, $priority, $lastmod = null)
    {
        if (empty($urls) || in_array($post_type, array('post', 'page'), true)) {
            return $urls;
        }

        $pt_obj = get_post_type_object($post_type);
        if (!$pt_obj || empty($pt_obj->has_archive) || !is_post_type_viewable($pt_obj)) {
            return $urls;
        }

        if (!apply_filters('tam_rank_sitemap_include_post_type_archive', true, $post_type)) {
            return $urls;
        }

        $link = get_post_type_archive_link($post_type);
        if (!is_string($link) || $link === '' || untrailingslashit($link) === untrailingslashit(home_url('/'))) {
            return $urls;
        }

        foreach ($urls as $entry) {
            if ($entry['loc'] === $link) {
                return $urls;
            }
        }

        $home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
        $path      = (string) wp_parse_url($link, PHP_URL_PATH);
        if ($home_path !== '' && $home_path !== '/' && strpos($path, $home_path) === 0) {
            $path = substr($path, strlen($home_path));
        }
        $page = get_page_by_path(trim($path, '/'), OBJECT, 'page');
        if ($page instanceof WP_Post && $page->post_status === 'publish') {
            return $urls;
        }

        if ($this->url_redirects_away($link, false)) {
            return $urls;
        }

        if ($lastmod === null) {
            $lastmod = '';
            foreach ($urls as $entry) {
                if (!empty($entry['lastmod']) && strtotime($entry['lastmod']) > strtotime((string) $lastmod)) {
                    $lastmod = $entry['lastmod'];
                }
            }
        }

        array_unshift($urls, array(
            'loc'        => $link,
            'title'      => isset($pt_obj->labels->name) ? $pt_obj->labels->name : $post_type,
            'lastmod'    => $lastmod,
            'changefreq' => $changefreq,
            'priority'   => $priority,
            'images'     => array(),
        ));

        return $urls;
    }

    // WPML's own batch read of the language rows; get_permalink() otherwise costs a query per post (1.3.15, WPML 5.3.0).
    private function prefetch_wpml_languages(array $ids)
    {
        global $wpml_post_translations;
        if ($ids && is_object($wpml_post_translations) && method_exists($wpml_post_translations, 'prefetch_ids')) {
            $wpml_post_translations->prefetch_ids($ids);
        }
    }

    // Same for terms: WPML keys their language rows by term_taxonomy_id, and
    // get_term_link() otherwise reads them one term at a time (1.3.17).
    private function prefetch_wpml_term_languages($taxonomy, array $term_ids)
    {
        global $wpml_term_translations, $wpdb;
        if (!$term_ids || !is_object($wpml_term_translations) || !method_exists($wpml_term_translations, 'prefetch_ids')) {
            return;
        }
        $in = implode(',', array_map('intval', $term_ids));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds intval()'d IDs, taxonomy bound; feeds WPML's own batch cache.
        $tt_ids = $wpdb->get_col($wpdb->prepare("SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_id IN ($in)", $taxonomy));
        if ($tt_ids) {
            $wpml_term_translations->prefetch_ids(array_map('intval', $tt_ids));
        }
    }

    // Translation of the static front page => its language home; get_permalink() gives its own path, a 301 (1.3.15).
    private function front_translation_homes()
    {
        $front = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        $homes = array();
        if ($front && function_exists('pll_get_post_translations')) {
            foreach (pll_get_post_translations($front) as $lang => $id) {
                $homes[$id] = pll_home_url($lang);
            }
        } elseif ($front) {
            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hooks.
            foreach (array_keys((array) apply_filters('wpml_active_languages', null, 'skip_missing=0')) as $lang) {
                $homes[(int) apply_filters('wpml_object_id', $front, 'page', false, $lang)] = (string) apply_filters('wpml_permalink', home_url('/'), $lang);
            }
            // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        }
        unset($homes[$front], $homes[0]);

        return $homes;
    }

    private function post_rows_to_urls($posts, $changefreq, $priority, $with_images, array &$seen = array(), array $homes = array())
    {
        $urls = array();

        foreach ($posts as $post) {
            $noindex = get_post_meta($post->ID, '_tam_rank_noindex', true);
            if ($noindex == '1') {
                continue;
            }

            $loc = ($homes[$post->ID] ?? '') ?: (string) get_permalink($post->ID);
            if (isset($seen[$loc])) {
                continue;
            }
            $seen[$loc] = true;

            if ($this->url_redirects_away($loc, true)) {
                continue;
            }

            $urls[] = array(
                'loc'        => $loc,
                'title'      => get_the_title($post->ID),
                'lastmod'    => get_post_modified_time('c', false, $post->ID, true),
                'changefreq' => $changefreq,
                'priority'   => $priority,
                'images'     => $with_images ? $this->get_post_images($post->ID) : array(),
            );
        }

        return $urls;
    }

    private function url_redirects_away($loc, $is_post)
    {
        $path  = wp_parse_url($loc, PHP_URL_PATH);
        $path  = is_string($path) && $path !== '' ? $path : '/';
        $query = wp_parse_url($loc, PHP_URL_QUERY);
        $uri   = is_string($query) && $query !== '' ? $path . '?' . $query : $path;

        $rules = $this->get_exact_redirect_rules();
        $rule  = isset($rules[$uri]) ? $rules[$uri] : null;
        if (!$rule && $uri !== $path && isset($rules[$path])
            && !(class_exists('TamRank_Redirect_Manager') && TamRank_Redirect_Manager::target_is_same_path($rules[$path]->target_url, $path))) {
            $rule = $rules[$path];
        }
        if ($rule) {

            $yield = (bool) apply_filters('tamrank_redirect_yield_to_live_content', !empty($rule->auto_generated), $rule);

            if (!($yield && $is_post)) {
                return true;
            }
        }

        if (class_exists('TamRank_404_Resolution') && TamRank_404_Resolution::has_regex_rules()) {
            return TamRank_404_Resolution::regex_catches($uri);
        }

        return false;
    }

    private function get_exact_redirect_rules()
    {
        if (is_array($this->exact_redirect_rules)) {
            return $this->exact_redirect_rules;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'tam_rank_redirects';

        $suppress = $wpdb->suppress_errors(true);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table tam_rank_redirects, only its name is interpolated; memoised, output cached.
        $rows = $wpdb->get_results(
            "SELECT id, source_url, target_url, redirect_type, active, auto_generated FROM $table WHERE active = 1 AND match_type = 'exact'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->suppress_errors($suppress);

        $this->exact_redirect_rules = array();
        foreach ((array) $rows as $row) {
            $this->exact_redirect_rules[(string) $row->source_url] = $row;
        }

        return $this->exact_redirect_rules;
    }

    public function schedule_cache_clear_for_redirects()
    {
        $this->exact_redirect_rules = null;

        if ($this->redirect_clear_scheduled) {
            return;
        }
        $this->redirect_clear_scheduled = true;
        add_action('shutdown', array($this, 'clear_sitemap_cache'));
    }

    private function get_post_images($post_id)
    {
        $images = array();

        if (has_post_thumbnail($post_id)) {
            $thumbnail_id = get_post_thumbnail_id($post_id);

            if (!get_post_meta($thumbnail_id, '_tam_rank_exclude_from_sitemap', true)) {
                $image_url = get_the_post_thumbnail_url($post_id, 'full');
                if ($image_url) {
                    $images[] = array(
                        'loc' => $image_url,
                        'title' => get_the_title($thumbnail_id),
                        'caption' => wp_get_attachment_caption($thumbnail_id)
                    );
                }
            }
        }

        $post_content = get_post_field('post_content', $post_id);
        preg_match_all('/<img[^>]+>/i', $post_content, $img_tags);

        foreach ($img_tags[0] as $img_tag) {
            if (preg_match('/src=["\']([^"\']+)["\']/i', $img_tag, $src_match)) {
                $image_url = $src_match[1];

                $attachment_id = attachment_url_to_postid($image_url);

                if ($attachment_id && get_post_meta($attachment_id, '_tam_rank_exclude_from_sitemap', true)) {
                    continue;
                }

                $alt = '';
                if (preg_match('/alt=["\']([^"\']+)["\']/i', $img_tag, $alt_match)) {
                    $alt = $alt_match[1];
                }

                $images[] = array(
                    'loc' => $image_url,
                    'title' => $alt,
                    'caption' => ''
                );
            }
        }

        $unique_images = array();
        foreach ($images as $image) {
            $unique_images += array((string) $image['loc'] => $image);
        }

        return array_values($unique_images);
    }

    // Newest post date across a taxonomy's terms, '' when no term has a published post.
    // Same result as max() over get_taxonomy_term_lastmods() (ancestors only repeat child values),
    // without grouping every term: one scan of published posts with an EXISTS per post.
    private function get_taxonomy_lastmod(string $taxonomy): string
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one aggregate for the index, no API; prepared; output cached.
        $max = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(p.post_modified_gmt)
             FROM {$wpdb->posts} p
             WHERE p.post_status = 'publish'
               AND p.post_password = ''
               AND EXISTS (
                   SELECT 1 FROM {$wpdb->term_relationships} tr
                   INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                   WHERE tr.object_id = p.ID AND tt.taxonomy = %s
               )",
            $taxonomy
        ));

        return ($max === null || $max === '') ? '' : gmdate('c', strtotime($max));
    }

    private function get_taxonomy_term_lastmods(string $taxonomy): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- batch term lastmods, no API; prepared; output cached.
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_id,
                    MAX(p.post_modified_gmt) AS lastmod
             FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             WHERE tt.taxonomy = %s
               AND p.post_status = 'publish'
               AND p.post_password = ''
             GROUP BY tt.term_id",
            $taxonomy
        ));

        $map = $this->up_the_tree($taxonomy, wp_list_pluck((array) $results, 'lastmod', 'term_id'));

        return array_map(function ($d) {
            return gmdate('c', strtotime($d));
        }, $map);
    }

    // Each ancestor gets the highest value below it: a parent with posts only in child terms is not empty (1.3.15).
    private function up_the_tree($taxonomy, array $values)
    {
        global $wpdb;

        if (!$values || !is_taxonomy_hierarchical($taxonomy)) {
            return $values;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one taxonomy's hierarchy; prepared; output cached.
        $up = array_map('intval', wp_list_pluck((array) $wpdb->get_results($wpdb->prepare("SELECT term_id, parent FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy)), 'parent', 'term_id'));
        foreach ($values as $id => $v) {
            for ($p = $up[$id] ?? 0, $n = 0; $p > 0 && $n++ < 99 && !(isset($values[$p]) && strcmp($values[$p], $v) >= 0); $p = $up[$p] ?? 0) {
                $values[$p] = $v;
            }
        }

        return $values;
    }

    private function collect_sitemap_term_ids($taxonomy, $current_language = false)
    {
        if ($current_language || $this->multilingual_is_per_domain()) {
            $ids = get_terms(array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => true,
                'fields'     => 'ids',
                'orderby'    => 'name',
                'order'      => 'ASC',
            ));

            return is_wp_error($ids) ? array() : $this->without_excluded_terms($taxonomy, (array) $ids);
        }

        global $wpdb;

        $where = $wpdb->prepare(' AND tt.taxonomy = %s', $taxonomy);

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- raw read: get_terms() is language-filtered by multilingual plugins. $where is built here with prepare() (taxonomy bound), no filter output (1.3.17). Output cached.
        $counts = wp_list_pluck((array) $wpdb->get_results(
            "SELECT tt.term_id, tt.count
             FROM {$wpdb->term_taxonomy} AS tt
             INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id
             WHERE 1=1
               {$where}
             ORDER BY t.name ASC"
        ), 'count', 'term_id');
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // A parent with posts only in child terms counts, as in tam_rank_term_has_posts().
        return $this->without_excluded_terms($taxonomy, array_keys(array_intersect_key($counts, $this->up_the_tree($taxonomy, array_filter($counts)))));
    }

    private function without_excluded_terms($taxonomy, $term_ids)
    {
        global $wpdb;

        $term_ids = $this->without_noindex_taxonomy_terms($taxonomy, (array) $term_ids);
        if (empty($term_ids)) {
            return $term_ids;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- batch read of one taxonomy's flagged terms; prepared; output cached.
        $flagged = $wpdb->get_col($wpdb->prepare(
            "SELECT tm.term_id
             FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE tt.taxonomy = %s AND tm.meta_key = %s AND tm.meta_value = '1'",
            $taxonomy,
            self::EXCLUDE_META
        ));
        if (empty($flagged)) {
            return $term_ids;
        }

        $drop = array_flip(array_map('intval', $flagged));
        return array_values(array_filter((array) $term_ids, function ($id) use ($drop) {
            return !isset($drop[(int) $id]);
        }));
    }

    private function get_taxonomy_urls($taxonomy, $term_ids = null, $current_language = false)
    {
        $urls = array();

        if ($term_ids === null) {
            $term_ids = $this->collect_sitemap_term_ids($taxonomy, $current_language);
        }

        if (empty($term_ids)) {
            return $urls;
        }

        $term_ids = array_map('intval', $term_ids);
        _prime_term_caches($term_ids);

        update_object_term_cache($term_ids, 'term');
        $this->prefetch_wpml_term_languages($taxonomy, $term_ids);

        $lastmod_map = $this->get_taxonomy_term_lastmods($taxonomy);

        $priority = '0.4';
        $changefreq = 'weekly';
        if ($taxonomy === 'post_tag') {
            $priority = '0.3';
            $changefreq = 'monthly';
        }

        $seen = array();

        foreach ($term_ids as $term_id) {
            $term = get_term((int) $term_id, $taxonomy);
            if (!$term instanceof WP_Term) {
                continue;
            }

            $noindex = get_term_meta($term->term_id, '_tam_rank_noindex', true);
            if ($noindex == '1') {
                continue;
            }

            $lastmod = $lastmod_map[$term->term_id] ?? null;
            if ($lastmod === null) {
                continue;
            }

            $link = get_term_link($term);
            if (is_wp_error($link)) {
                continue;
            }

            $loc = (string) $link;
            if (isset($seen[$loc])) {
                continue;
            }
            $seen[$loc] = true;

            if ($this->url_redirects_away($loc, false)) {
                continue;
            }

            $urls[] = array(
                'loc'        => $loc,
                'title'      => $term->name,
                'lastmod'    => $lastmod,
                'changefreq' => $changefreq,
                'priority'   => $priority,
            );
        }

        return $urls;
    }

    private function get_taxonomy_sitemap_slug($taxonomy)
    {
        if ($taxonomy === 'category') {
            return 'categories';
        }
        if ($taxonomy === 'post_tag') {
            return 'tags';
        }
        return 'tax-' . $taxonomy;
    }

    private function image_candidate_ids()
    {
        if (isset($this->candidate_memo['|images'])) {
            return $this->candidate_memo['|images'];
        }

        global $wpdb;

        $noindex    = $this->noindex_post_types();
        $post_types = array();
        $keep_ids   = array();
        foreach (TamRank_Content_Type_Config::get_enabled_sitemap_slugs() as $pt) {
            if (!isset($noindex[$pt])) {
                $post_types[] = $pt;
            } elseif (!empty($noindex[$pt])) {
                $keep_ids = array_merge($keep_ids, $noindex[$pt]);
            }
        }
        if (empty($post_types) && empty($keep_ids)) {
            return $this->candidate_memo['|images'] = array();
        }
        $in_types = implode(',', array_map(function ($pt) use ($wpdb) {
            return $wpdb->prepare('%s', $pt);
        }, $post_types));
        $parent_in = array();
        if (!empty($post_types)) {
            $parent_in[] = "tr_parent.post_type IN ($in_types)";
        }
        if (!empty($keep_ids)) {
            $parent_in[] = 'tr_parent.ID IN (' . implode(',', array_map('intval', $keep_ids)) . ')';
        }
        $parent_in = '(' . implode(' OR ', $parent_in) . ')';

        $where = " AND {$wpdb->posts}.post_type = 'attachment'"
               . " AND {$wpdb->posts}.post_status = 'inherit'"
               . wp_post_mime_type_where('image', $wpdb->posts);

        $per_domain = $this->multilingual_is_per_domain();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- raw read, see get_post_type_urls(). Post types bound through prepare(), other clauses literal or core-built, no filter output (1.3.17). Output cached.
        $ids = $wpdb->get_col(
            "SELECT {$wpdb->posts}.ID
             FROM {$wpdb->posts}
             INNER JOIN {$wpdb->posts} AS tr_parent ON tr_parent.ID = {$wpdb->posts}.post_parent
             WHERE 1=1
               {$where}
               AND tr_parent.post_status = 'publish'
               AND tr_parent.post_password = ''
               AND {$parent_in}
               AND NOT EXISTS (
                   SELECT 1 FROM {$wpdb->postmeta} AS tr_ex
                   WHERE tr_ex.post_id = tr_parent.ID
                     AND tr_ex.meta_key = '" . self::EXCLUDE_META . "'
                     AND tr_ex.meta_value = '1'
               )
             ORDER BY {$wpdb->posts}.post_parent ASC, {$wpdb->posts}.ID ASC"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $ids = array_map('intval', (array) $ids);

        if ($per_domain && !empty($ids)) {
            $own = get_posts(array(
                'numberposts'      => -1,
                'fields'           => 'ids',
                'post_type'        => 'attachment',
                'post_mime_type'   => 'image',
                'post_status'      => 'inherit',
                'no_found_rows'    => true,
                'suppress_filters' => false,
            ));
            $own = array_flip(array_map('intval', (array) $own));
            $ids = array_values(array_filter($ids, function ($id) use ($own) {
                return isset($own[$id]);
            }));
        }

        return $this->candidate_memo['|images'] = $ids;
    }

    private function image_page_urls(array $ids)
    {
        global $wpdb;

        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) {
            return array();
        }

        $in = implode(',', $ids);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one page of attachment rows by ID; $in is a list of intval()'d IDs.
        $rows = (array) $wpdb->get_results("SELECT * FROM {$wpdb->posts} WHERE ID IN ($in)", OBJECT_K);
        $attachment_rows = array_values($rows);
        update_post_caches($attachment_rows, 'attachment', false, true);

        $parents = array();
        foreach ($rows as $row) {
            $parents[(int) $row->post_parent] = true;
        }
        _prime_post_caches(array_keys($parents), false, true);

        $homes  = $this->front_translation_homes();
        $groups = array();
        foreach ($ids as $id) {
            if (!isset($rows[$id])) {
                continue;
            }
            $attachment = $rows[$id];

            if (get_post_meta($id, '_tam_rank_exclude_from_sitemap', true) == '1') {
                continue;
            }

            $image_url = wp_get_attachment_url($id);
            if (!$image_url) {
                continue;
            }

            $parent_id = (int) $attachment->post_parent;
            if (!isset($groups[$parent_id])) {
                $groups[$parent_id] = false;
                if (get_post_meta($parent_id, '_tam_rank_noindex', true) == '1') {
                    continue;
                }
                $loc = ($homes[$parent_id] ?? '') ?: (string) get_permalink($parent_id);
                if ($loc === '' || $this->url_redirects_away($loc, true)) {
                    continue;
                }
                $groups[$parent_id] = array(
                    'loc'        => $loc,
                    'lastmod'    => get_post_modified_time('c', false, $parent_id, true),
                    'changefreq' => 'monthly',
                    'priority'   => '0.5',
                    'images'     => array(),
                    'seen'       => array(),
                );
            }
            if ($groups[$parent_id] === false || isset($groups[$parent_id]['seen'][$image_url])) {
                continue;
            }
            $groups[$parent_id]['seen'][$image_url] = true;

            $modified = get_post_modified_time('c', false, $id, true);
            if ($modified && strtotime($modified) > strtotime((string) $groups[$parent_id]['lastmod'])) {
                $groups[$parent_id]['lastmod'] = $modified;
            }

            $groups[$parent_id]['images'][] = array(
                'loc'     => $image_url,
                'title'   => get_the_title($id),
                'caption' => wp_get_attachment_caption($id),
            );
        }

        $urls = array();
        foreach ($groups as $group) {
            if ($group === false || empty($group['images'])) {
                continue;
            }
            unset($group['seen']);
            $urls[] = $group;
        }

        return $urls;
    }

    private function stylesheet_instruction()
    {
        return '<?xml-stylesheet type="text/css" href="' . esc_url(TAM_RANK_PLUGIN_URL . 'assets/sitemap.css?ver=' . TAM_RANK_VERSION) . '"?>';
    }

    private function render_sitemap($urls)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= $this->stylesheet_instruction() . "\n";
        $xml .= '<!-- Generated by TamRank SEO -->' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
        $xml .= '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

        foreach ($urls as $url) {
            $xml .= "\t<url>\n";
            $xml .= "\t\t<loc>" . esc_url($url['loc']) . "</loc>\n";

            if (!empty($url['lastmod'])) {
                $xml .= "\t\t<lastmod>" . esc_html($url['lastmod']) . "</lastmod>\n";
            }

            if (!empty($url['changefreq'])) {
                $xml .= "\t\t<changefreq>" . esc_html($url['changefreq']) . "</changefreq>\n";
            }

            if (!empty($url['priority'])) {
                $xml .= "\t\t<priority>" . esc_html($url['priority']) . "</priority>\n";
            }

            if (!empty($url['images'])) {
                foreach ($url['images'] as $image) {
                    $xml .= "\t\t<image:image>\n";
                    $xml .= "\t\t\t<image:loc>" . esc_url($image['loc']) . "</image:loc>\n";

                    foreach (array('title', 'caption') as $tag) {
                        if (!empty($image[$tag])) {
                            $text = sanitize_text_field(wp_strip_all_tags($image[$tag]));
                            $xml .= "\t\t\t<image:$tag><![CDATA[" . str_replace(']]>', ']]]]><![CDATA[>', $text) . "]]></image:$tag>\n";
                        }
                    }

                    $xml .= "\t\t</image:image>\n";
                }
            }

            $xml .= "\t</url>\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    private function render_sitemap_index_xml($sitemaps)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= $this->stylesheet_instruction() . "\n";
        $xml .= '<!-- Generated by TamRank SEO -->' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($sitemaps as $sitemap) {
            $xml .= "\t<sitemap>\n";
            $xml .= "\t\t<loc>" . esc_url($sitemap['loc']) . "</loc>\n";

            if (!empty($sitemap['lastmod'])) {
                $xml .= "\t\t<lastmod>" . esc_html($sitemap['lastmod']) . "</lastmod>\n";
            }

            $xml .= "\t</sitemap>\n";
        }

        $xml .= '</sitemapindex>';

        return $xml;
    }

    private function get_last_modified_date($post_type = null)
    {
        global $wpdb;

        if ($post_type) {
            $where = $wpdb->prepare(" AND {$wpdb->posts}.post_type = %s AND {$wpdb->posts}.post_password = ''", $post_type);

            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- newest lastmod, no API. $where is built here with prepare() (post type bound), no filter output (1.3.17). Output cached.
            $last_modified = $wpdb->get_var(
                "SELECT {$wpdb->posts}.post_modified_gmt FROM {$wpdb->posts}
                WHERE {$wpdb->posts}.post_status = 'publish'
                {$where}
                ORDER BY {$wpdb->posts}.post_modified_gmt DESC LIMIT 1"
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- newest lastmod, no API; prepared; output cached.
            $last_modified = $wpdb->get_var(
                "SELECT post_modified_gmt FROM {$wpdb->posts}
                WHERE post_status = 'publish' AND post_password = ''
                ORDER BY post_modified_gmt DESC LIMIT 1"
            );
        }

        return $last_modified ? gmdate('c', strtotime($last_modified)) : gmdate('c');
    }

    private function get_setting($key, $default = null)
    {
        return isset($this->sitemap_settings[$key]) ? $this->sitemap_settings[$key] : $default;
    }

    public function maybe_clear_sitemap_cache_on_transition($new_status, $old_status, $post)
    {
        if ($new_status !== 'publish' && $old_status !== 'publish') {
            return;
        }
        if (!$this->post_can_be_in_sitemap($post)) {
            return;
        }
        $this->clear_sitemap_cache_for_post($post, $new_status === 'publish' && $old_status === 'publish');
    }

    public function maybe_clear_sitemap_cache_on_password_change($post_id, $post_after, $post_before)
    {
        if (!$post_after instanceof WP_Post || !$post_before instanceof WP_Post) {
            return;
        }
        if ($post_after->post_status !== 'publish' || (string) $post_after->post_password === (string) $post_before->post_password) {
            return;
        }
        if (!$this->post_can_be_in_sitemap($post_after)) {
            return;
        }
        $this->clear_sitemap_cache_for_post($post_after, false);
    }

    private function post_has_published_children($post)
    {
        if (!is_post_type_hierarchical($post->post_type)) {
            return false;
        }
        $kids = get_posts(array(
            'post_type'        => $post->post_type,
            'post_parent'      => (int) $post->ID,
            'post_status'      => 'publish',
            'numberposts'      => 1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
        ));
        return !empty($kids);
    }

    private function clear_sitemap_cache_for_post($post, $in_place)
    {
        $pt   = $post->post_type;
        $slug = ($pt === 'post') ? 'posts' : (($pt === 'page') ? 'pages' : $pt);

        if ($this->multilingual_is_per_domain() || !isset($this->sitemap_types()[$slug])) {
            $this->clear_sitemap_cache();
            return;
        }

        $this->candidate_memo = array();
        $before = count($this->candidate_ids_below($pt, (int) $post->ID));
        $page = (int) floor($before / self::entries_per_page()) + 1;

        $own = array();
        if ($this->post_has_published_children($post)) {
            $own[] = 'tam_rank_sitemap_' . $slug;
            self::delete_paged_transients($slug, 2);
        } elseif ($page === 1) {
            $own[] = 'tam_rank_sitemap_' . $slug;
        } else {
            $own[] = 'tam_rank_sitemap_' . $slug . '_p' . $page;
        }
        if (!$in_place) {
            self::delete_paged_transients($slug, $page + 1);
        }

        $this->clear_sitemap_cache_keeping(array_keys(array_filter($this->sitemap_types(), function ($info) {
            return $info['kind'] === 'post_type';
        })), $own);
    }

    /**
     * The sitemap candidates of one post type with an ID below $below, after
     * the same filters as post_type_candidate_ids() (raw read, noindex type,
     * WooCommerce noindex pages, excluded posts). Those filters keep or drop an
     * ID by membership only, so filtering this subset gives exactly the
     * candidates of the full list that sit below $below, and their count is
     * the position a post with ID $below has in the ID-ordered list.
     *
     * 1.3.17: the page lookup on every save read all candidate IDs of the
     * type (5,000 rows on a 5k site) to count the ones in front of the post.
     *
     * @param string $post_type Post type.
     * @param int    $below     Exclusive upper bound on the post ID.
     * @return int[]
     */
    private function candidate_ids_below($post_type, $below)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- same raw read as post_type_candidate_ids() (get_posts() is language-filtered by multilingual plugins), bounded by ID; prepared; feeds a cache invalidation, not output.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = %s AND post_status = 'publish' AND post_password = '' AND ID < %d",
            $post_type,
            (int) $below
        ));

        return $this->without_excluded_posts($post_type, $this->without_noindex_type_posts($post_type, array_map('intval', (array) $ids)));
    }

    /**
     * delete_transient() for every name in $names. Without a persistent object
     * cache each delete_transient() reads its option row first, also when the
     * transient does not exist (most of the sitemap caches, most of the time).
     * One query finds the ones that exist; only those are deleted, through
     * delete_transient() itself, so its hooks and the timeout row behave as
     * before. With an object cache delete_transient() costs no query: as is.
     *
     * @param string[] $names Transient names.
     * @return void
     */
    private static function delete_transients(array $names)
    {
        global $wpdb;

        $names = array_values(array_unique(array_filter($names, 'is_string')));
        if (empty($names)) {
            return;
        }
        if (wp_using_ext_object_cache() || wp_installing()) {
            foreach ($names as $name) {
                delete_transient($name);
            }
            return;
        }

        $options = array();
        foreach ($names as $name) {
            $options[] = '_transient_' . $name;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one existence read for a list of transient rows; every name bound through prepare(), only a %s list of the same length is interpolated.
        $existing = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name IN (" . implode(',', array_fill(0, count($options), '%s')) . ')',
            $options
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $existing = array_flip((array) $existing);

        foreach ($names as $name) {
            if (isset($existing['_transient_' . $name])) {
                delete_transient($name);
            }
        }
    }

    public function maybe_clear_sitemap_cache_on_exclusion($meta_id, $object_id, $meta_key)
    {
        if ($meta_key !== self::EXCLUDE_META) {
            return;
        }
        $this->candidate_memo = array();
        if (self::$hold_exclusion_clear) {
            return;
        }
        $post = get_post((int) $object_id);
        if (!$post instanceof WP_Post || $post->post_type === 'attachment' || $post->post_status !== 'publish') {
            return;
        }
        if (!$this->post_can_be_in_sitemap($post)) {
            return;
        }
        $this->clear_sitemap_cache_for_post($post, false);
    }

    public function maybe_clear_sitemap_cache_on_term_exclusion($meta_id, $object_id, $meta_key)
    {
        if ($meta_key !== self::EXCLUDE_META) {
            return;
        }
        $this->candidate_memo = array();
        if (self::$hold_exclusion_clear) {
            return;
        }
        $this->clear_sitemap_cache();
    }

    public function maybe_clear_sitemap_cache_on_delete($post_id)
    {
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            return;
        }
        if (!$this->post_can_be_in_sitemap($post)) {
            return;
        }
        $this->clear_sitemap_cache_for_post($post, false);
    }

    private function post_can_be_in_sitemap($post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return false;
        }
        if (!$post instanceof WP_Post || wp_is_post_revision($post->ID)) {
            return false;
        }
        $post_type_object = get_post_type_object($post->post_type);
        return ($post_type_object && $post_type_object->public);
    }

    public function clear_sitemap_cache($keep = array())
    {
        $this->clear_sitemap_cache_keeping($keep);
    }

    /**
     * clear_sitemap_cache() plus the transients in $extra, deleted in the same
     * batch (see delete_transients()). $keep comes straight from hook
     * arguments when clear_sitemap_cache() is a callback, hence the check.
     *
     * @param mixed    $keep  Sitemap slugs whose own transients stay.
     * @param string[] $extra More transient names to delete.
     * @return void
     */
    private function clear_sitemap_cache_keeping($keep, array $extra = array())
    {
        $keep = (is_array($keep) && $keep === array_filter($keep, 'is_string')) ? array_flip($keep) : array();

        $paged = get_option(self::PAGED_OPTION, array());
        foreach (is_array($paged) ? array_keys($paged) : array() as $name) {
            if (!isset($keep[$name])) {
                self::delete_paged_transients($name);
            }
        }

        $names   = $extra;
        $names[] = 'tam_rank_sitemap_main';
        $names[] = 'tam_rank_sitemap_index';
        if (!isset($keep['posts'])) {
            $names[] = 'tam_rank_sitemap_posts';
        }
        if (!isset($keep['pages'])) {
            $names[] = 'tam_rank_sitemap_pages';
        }
        $names[] = 'tam_rank_sitemap_images';
        $names[] = 'tam_rank_sitemap_categories';
        $names[] = 'tam_rank_sitemap_tags';

        $taxonomies = get_taxonomies(array('public' => true), 'names');
        unset($taxonomies['post_format'], $taxonomies['nav_menu'], $taxonomies['category'], $taxonomies['post_tag']);
        foreach ($taxonomies as $taxonomy) {
            $names[] = 'tam_rank_sitemap_tax-' . $taxonomy;
        }

        $cpt_config = tamrank_get_content_type_config();
        foreach (array_keys($cpt_config['sitemap']['post_types']) as $slug) {
            if (in_array($slug, array('post', 'page'), true) || isset($keep[$slug])) {
                continue;
            }
            $names[] = 'tam_rank_sitemap_' . $slug;
        }

        self::delete_transients($names);

        if ($this->multilingual_is_per_domain()) {
            update_option(self::CACHE_VERSION_OPTION, (int) get_option(self::CACHE_VERSION_OPTION, 0) + 1, false);
        }

        if (class_exists('TamRank_HTML_Sitemap')) {
            TamRank_HTML_Sitemap::bump_cache_version();
        }

    }

    public function regenerate_sitemap_ajax()
    {
        check_ajax_referer('tam_rank_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        }

        if (!tam_rank_sitemap_is_enabled()) {
            wp_send_json_error(array(
                'message' => tamrank__('sitemap_disabled_regenerate_error', 'The XML sitemap is switched off, so there is nothing to regenerate. Switch it on first.'),
                'code'    => 'sitemap_disabled',
            ));
        }

        $this->clear_sitemap_cache();

        wp_send_json_success('Sitemap cache cleared and will be regenerated on next request');
    }

    public function add_attachment_sitemap_field($form_fields, $post)
    {
        $exclude_from_sitemap = get_post_meta($post->ID, '_tam_rank_exclude_from_sitemap', true);
        $is_checked = $exclude_from_sitemap === '1';
        $field_id = 'attachments-' . $post->ID . '-tam_rank_exclude_from_sitemap';

        $form_fields['tam_rank_exclude_from_sitemap'] = array(
            'label' => '',
            'input' => 'html',
            'html' => '
                <label for="' . esc_attr($field_id) . '" class="tam-sitemap-exclude-label' . ($is_checked ? ' checked' : '') . '">
                    <input type="checkbox"
                           name="attachments[' . $post->ID . '][tam_rank_exclude_from_sitemap]"
                           id="' . esc_attr($field_id) . '"
                           class="tam-sitemap-checkbox"
                           value="1" ' . checked($is_checked, true, false) . ' />
                    <div>
                        <span style="font-weight: 600; font-size: 14px; color: var(--tr-color-slate-800); display: block; line-height: 1.3; min-height: 20px; padding-top: 2px;">' . esc_html(tamrank__('exclude_xml_sitemap', 'Exclude from XML sitemap')) . '</span>
                        <span style="font-size: 13px; color: var(--tr-color-slate-500); margin-top: 2px; display: block; line-height: 1.4;">' . esc_html(tamrank__('exclude_xml_sitemap_desc', 'Search engines will not index this image via the sitemap')) . '</span>
                    </div>
                </label>
            '
        );

        return $form_fields;
    }

    public function save_attachment_sitemap_field($post, $attachment)
    {
        if (isset($attachment['tam_rank_exclude_from_sitemap'])) {
            update_post_meta($post['ID'], '_tam_rank_exclude_from_sitemap', '1');
        } else {
            delete_post_meta($post['ID'], '_tam_rank_exclude_from_sitemap');
        }

        $this->clear_sitemap_cache();

        return $post;
    }
}
