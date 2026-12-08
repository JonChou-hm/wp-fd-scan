<?php
/**
 * DominoPost SEO Suite - redirect manager & 404 monitor.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Redirects
{
    const DB_VERSION     = '1.0';
    const DB_OPTION      = 'dominopost_seo_db_version';
    const REGEX_TRANSIENT = 'dominopost_seo_regex_rules';
    const MAX_404_ROWS   = 2000;

    private static $instance = null;

    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('init', array($this, 'maybe_install'), 1);

        if (!is_admin()) {
            add_action('template_redirect', array($this, 'handle_request'), 1);
            add_action('template_redirect', array($this, 'maybe_fuzzy_redirect'), 990);
            add_action('template_redirect', array($this, 'log_404'), 999);
        }
        add_action('post_updated', array($this, 'auto_redirect_on_slug_change'), 10, 3);
    }

    /* ---------------------------------------------------------------------
     * Tables
     * ------------------------------------------------------------------ */

    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'dominopost_redirects';
    }

    public static function table_404()
    {
        global $wpdb;
        return $wpdb->prefix . 'dominopost_404_log';
    }

    public function maybe_install()
    {
        if (get_option(self::DB_OPTION) === self::DB_VERSION) {
            return;
        }
        self::install();
    }

    public static function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $sql1 = "CREATE TABLE " . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(191) NOT NULL,
            match_type varchar(10) NOT NULL DEFAULT 'exact',
            target text NOT NULL,
            status_code smallint(4) NOT NULL DEFAULT 301,
            hits bigint(20) unsigned NOT NULL DEFAULT 0,
            last_hit datetime DEFAULT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            created datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY source (source),
            KEY enabled_type (enabled, match_type)
        ) $charset;";

        $sql2 = "CREATE TABLE " . self::table_404() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            url_hash char(32) NOT NULL,
            url varchar(255) NOT NULL,
            referrer varchar(255) NOT NULL DEFAULT '',
            hits bigint(20) unsigned NOT NULL DEFAULT 1,
            first_seen datetime NOT NULL,
            last_seen datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY url_hash (url_hash),
            KEY last_seen (last_seen)
        ) $charset;";

        dbDelta($sql1);
        dbDelta($sql2);
        update_option(self::DB_OPTION, self::DB_VERSION, false);
    }

    /* ---------------------------------------------------------------------
     * Request helpers
     * ------------------------------------------------------------------ */

    /**
     * Normalise a path for storage / comparison.
     * Lower-cased, decoded, no trailing slash (except root), leading slash.
     */
    public static function normalize_path($path)
    {
        $path = rawurldecode((string) $path);
        $path = '/' . ltrim(trim($path), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return function_exists('mb_strtolower') ? mb_strtolower($path, 'UTF-8') : strtolower($path);
    }

    /**
     * Turn whatever the admin typed (full URL or path) into a normalised source.
     */
    public static function normalize_source($input)
    {
        $input = trim((string) $input);
        if ($input === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $input)) {
            $parts = wp_parse_url($input);
            $path  = isset($parts['path']) ? $parts['path'] : '/';
            $input = $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
        $home_path = rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path && strpos($input, $home_path . '/') === 0) {
            $input = substr($input, strlen($home_path));
        }

        $query = '';
        if (($pos = strpos($input, '?')) !== false) {
            $query = substr($input, $pos);
            $input = substr($input, 0, $pos);
        }
        return substr(self::normalize_path($input) . $query, 0, 191);
    }

    private function request_candidates()
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '';
        if ($uri === '') {
            return array();
        }
        $uri = preg_replace('/#.*/', '', $uri);

        $home_path = rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home_path && strpos($uri, $home_path . '/') === 0) {
            $uri = substr($uri, strlen($home_path));
        }
        $path  = $uri;
        $query = '';
        if (($pos = strpos($uri, '?')) !== false) {
            $path  = substr($uri, 0, $pos);
            $query = substr($uri, $pos);
        }
        $norm = self::normalize_path($path);
        $out  = array('path' => substr($norm, 0, 191));
        if ($query !== '') {
            $out['full'] = substr($norm . $query, 0, 191);
        }
        return $out;
    }

    /* ---------------------------------------------------------------------
     * Redirect handling
     * ------------------------------------------------------------------ */

    public function handle_request()
    {
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax() || (defined('DOING_CRON') && DOING_CRON)) {
            return;
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET';
        if (!in_array($method, array('GET', 'HEAD'), true)) {
            return;
        }

        $cand = $this->request_candidates();
        if (empty($cand)) {
            return;
        }

        global $wpdb;
        $table = self::table();

        $values = array_values(array_unique($cand));
        $in     = implode(',', array_fill(0, count($values), '%s'));
        // Prefer the rule that includes the query string.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE enabled = 1 AND match_type = 'exact' AND source IN ($in) ORDER BY LENGTH(source) DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $values
        ));

        $target = '';
        if ($row) {
            $target = $row->target;
        } else {
            $rules = $this->get_regex_rules();
            foreach ($rules as $rule) {
                $pattern = '#' . str_replace('#', '\#', $rule->source) . '#i';
                $res = @preg_match($pattern, $cand['path']);
                if ($res === 1) {
                    $row    = $rule;
                    $target = (string) @preg_replace($pattern, $rule->target, $cand['path'], 1);
                    break;
                }
            }
        }

        if (!$row) {
            return;
        }

        $status = (int) $row->status_code;

        // Count the hit.
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET hits = hits + 1, last_hit = %s WHERE id = %d",
            current_time('mysql'),
            $row->id
        ));

        if (in_array($status, array(410, 451), true)) {
            status_header($status);
            nocache_headers();
            wp_die(
                esc_html($status === 410 ? __('This content has been permanently removed.', 'dominopost-advanced-post-editor') : __('Unavailable for legal reasons.', 'dominopost-advanced-post-editor')),
                esc_html(get_bloginfo('name')),
                array('response' => $status)
            );
        }

        $url = $this->resolve_target($target);
        if ($url === '') {
            return;
        }
        // Loop guard.
        $target_path = self::normalize_path((string) wp_parse_url($url, PHP_URL_PATH));
        if ($target_path === $cand['path'] && (!wp_parse_url($url, PHP_URL_HOST) || wp_parse_url($url, PHP_URL_HOST) === wp_parse_url(home_url(), PHP_URL_HOST))) {
            return;
        }

        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- targets are set by administrators and may be external.
        wp_redirect($url, $status, 'DominoPost SEO');
        exit;
    }

    private function resolve_target($target)
    {
        $target = trim((string) $target);
        if ($target === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $target)) {
            return esc_url_raw($target);
        }
        if ($target[0] === '/') {
            return esc_url_raw(home_url($target));
        }
        return esc_url_raw(home_url('/' . $target));
    }

    private function get_regex_rules()
    {
        $rules = get_transient(self::REGEX_TRANSIENT);
        if ($rules === false) {
            global $wpdb;
            $rules = $wpdb->get_results("SELECT id, source, target, status_code FROM " . self::table() . " WHERE enabled = 1 AND match_type = 'regex' ORDER BY id ASC LIMIT 500");
            $rules = is_array($rules) ? $rules : array();
            set_transient(self::REGEX_TRANSIENT, $rules, DAY_IN_SECONDS);
        }
        return $rules;
    }

    private function flush_cache()
    {
        delete_transient(self::REGEX_TRANSIENT);
    }

    /* ---------------------------------------------------------------------
     * 404 logging
     * ------------------------------------------------------------------ */

    public function log_404()
    {
        if (DominoPost_SEO::other_plugin_in_control()) {
            return; // the other SEO plugin keeps its own 404 log
        }
        if (!is_404() || DominoPost_SEO::get('log_404') !== '1') {
            return;
        }
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
            return;
        }
        $cand = $this->request_candidates();
        if (empty($cand)) {
            return;
        }
        $url = isset($cand['full']) ? $cand['full'] : $cand['path'];

        $referrer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        $referrer = substr($referrer, 0, 255);

        global $wpdb;
        $now = current_time('mysql');
        $wpdb->query($wpdb->prepare(
            "INSERT INTO " . self::table_404() . " (url_hash, url, referrer, hits, first_seen, last_seen)
             VALUES (%s, %s, %s, 1, %s, %s)
             ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer)",
            md5($url),
            $url,
            $referrer,
            $now,
            $now
        ));

        // Occasionally prune so the table stays small.
        if (mt_rand(1, 50) === 1) {
            $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::table_404());
            if ($count > self::MAX_404_ROWS) {
                $wpdb->query("DELETE FROM " . self::table_404() . " ORDER BY last_seen ASC LIMIT " . (int) ($count - self::MAX_404_ROWS + 200));
            }
        }
    }

    /* ---------------------------------------------------------------------
     * Automatic redirect when a published slug changes
     * ------------------------------------------------------------------ */

    public function auto_redirect_on_slug_change($post_id, $after, $before)
    {
        if (DominoPost_SEO::other_plugin_in_control()) {
            return; // avoid two plugins creating redirects for the same change
        }
        if (DominoPost_SEO::get('auto_redirect_slug') !== '1') {
            return;
        }
        if ($before->post_status !== 'publish' || $after->post_status !== 'publish') {
            return;
        }
        if ($before->post_name === $after->post_name || $before->post_parent !== $after->post_parent) {
            return;
        }
        if (!is_post_type_viewable($after->post_type)) {
            return;
        }
        $old = get_permalink($before);
        $new = get_permalink($after);
        if (!$old || !$new || $old === $new) {
            return;
        }
        $this->add_redirect(self::normalize_source($old), $new, 301, 'exact');
    }

    /**
     * Insert a redirect unless one for the same source exists.
     * Also removes rules that would form a loop with the new one.
     */
    public function add_redirect($source, $target, $status = 301, $type = 'exact')
    {
        global $wpdb;
        $table = self::table();
        if ($source === '' || $target === '') {
            return 0;
        }

        // Remove any rule that points the destination back (loop prevention).
        if ($type === 'exact') {
            $target_source = self::normalize_source($target);
            if ($target_source !== '' && $target_source !== $source) {
                $wpdb->delete($table, array('source' => $target_source, 'match_type' => 'exact'));
            }
            if ($target_source === $source) {
                return 0;
            }
        }

        $existing = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE source = %s AND match_type = %s LIMIT 1", $source, $type));
        if ($existing) {
            return $existing;
        }
        $wpdb->insert($table, array(
            'source'      => $source,
            'match_type'  => $type,
            'target'      => $target,
            'status_code' => $status,
            'created'     => current_time('mysql'),
        ));
        $this->flush_cache();
        return (int) $wpdb->insert_id;
    }

    /* ---------------------------------------------------------------------
     * CRUD for the admin UI (called by REST)
     * ------------------------------------------------------------------ */

    public function query($args)
    {
        global $wpdb;
        $table    = self::table();
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(100, max(5, (int) ($args['per_page'] ?? 20)));
        $search   = isset($args['search']) ? trim($args['search']) : '';

        $where  = '1=1';
        $params = array();
        if ($search !== '') {
            $like    = '%' . $wpdb->esc_like($search) . '%';
            $where  .= ' AND (source LIKE %s OR target LIKE %s)';
            $params[] = $like;
            $params[] = $like;
        }
        $total_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $total     = (int) ($params ? $wpdb->get_var($wpdb->prepare($total_sql, $params)) : $wpdb->get_var($total_sql)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        $sql    = "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $params = array_merge($params, array($per_page, ($page - 1) * $per_page));
        $rows   = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        return array('items' => $rows ? $rows : array(), 'total' => $total, 'pages' => (int) ceil($total / $per_page));
    }

    /**
     * Create or update a rule. Returns array(id) or WP_Error.
     * Expects slashed data (WordPress convention); the REST layer wp_slash()es it.
     */
    public function save($data)
    {
        global $wpdb;
        $id     = isset($data['id']) ? (int) $data['id'] : 0;
        $type   = (isset($data['match_type']) && $data['match_type'] === 'regex') ? 'regex' : 'exact';
        $status = isset($data['status_code']) ? (int) $data['status_code'] : 301;
        if (!in_array($status, array(301, 302, 307, 308, 410, 451), true)) {
            $status = 301;
        }
        $target = isset($data['target']) ? trim(wp_unslash($data['target'])) : '';

        if ($type === 'exact') {
            $source = self::normalize_source(isset($data['source']) ? wp_unslash($data['source']) : '');
        } else {
            $source = trim(isset($data['source']) ? wp_unslash($data['source']) : '');
            if ($source !== '' && @preg_match('#' . str_replace('#', '\#', $source) . '#i', '') === false) {
                return new WP_Error('dp_bad_regex', __('That regular expression is not valid.', 'dominopost-advanced-post-editor'));
            }
        }
        if ($source === '') {
            return new WP_Error('dp_no_source', __('Source URL is required.', 'dominopost-advanced-post-editor'));
        }
        if (!in_array($status, array(410, 451), true)) {
            if ($target === '') {
                return new WP_Error('dp_no_target', __('Target URL is required for this redirect type.', 'dominopost-advanced-post-editor'));
            }
            if ($type === 'exact' && self::normalize_source($target) === $source) {
                return new WP_Error('dp_loop', __('Source and target are the same, which would cause a redirect loop.', 'dominopost-advanced-post-editor'));
            }
        } else {
            $target = '';
        }
        $target = preg_match('#^https?://#i', $target) ? esc_url_raw($target) : DominoPost_SEO::clean_line($target);

        $row = array(
            'source'      => $source,
            'match_type'  => $type,
            'target'      => $target,
            'status_code' => $status,
            'enabled'     => isset($data['enabled']) ? ((int) (bool) $data['enabled']) : 1,
        );

        if ($id) {
            $wpdb->update(self::table(), $row, array('id' => $id));
        } else {
            $dup = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::table() . " WHERE source = %s AND match_type = %s", $source, $type));
            if ($dup) {
                return new WP_Error('dp_duplicate', __('A redirect for this source already exists.', 'dominopost-advanced-post-editor'));
            }
            $row['created'] = current_time('mysql');
            $wpdb->insert(self::table(), $row);
            $id = (int) $wpdb->insert_id;
        }
        $this->flush_cache();
        return array('id' => $id);
    }

    public function delete_many($ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', (array) $ids));
        if (!$ids) {
            return 0;
        }
        $in = implode(',', $ids);
        $n  = $wpdb->query("DELETE FROM " . self::table() . " WHERE id IN ($in)"); // ids are cast to int above
        $this->flush_cache();
        return (int) $n;
    }

    public function set_enabled($ids, $enabled)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', (array) $ids));
        if (!$ids) {
            return 0;
        }
        $in = implode(',', $ids);
        $n  = $wpdb->query($wpdb->prepare("UPDATE " . self::table() . " SET enabled = %d WHERE id IN ($in)", $enabled ? 1 : 0)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->flush_cache();
        return (int) $n;
    }

    public function query_404($args)
    {
        global $wpdb;
        $table    = self::table_404();
        $page     = max(1, (int) ($args['page'] ?? 1));
        $per_page = min(100, max(5, (int) ($args['per_page'] ?? 20)));
        $total    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $rows     = $wpdb->get_results($wpdb->prepare(
            "SELECT id, url, referrer, hits, first_seen, last_seen FROM {$table} ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d",
            $per_page,
            ($page - 1) * $per_page
        ), ARRAY_A);
        return array('items' => $rows ? $rows : array(), 'total' => $total, 'pages' => (int) ceil($total / $per_page));
    }

    public function delete_404($id = 0)
    {
        global $wpdb;
        if ($id) {
            return (int) $wpdb->delete(self::table_404(), array('id' => (int) $id));
        }
        return (int) $wpdb->query("DELETE FROM " . self::table_404());
    }

    public function counts()
    {
        global $wpdb;
        return array(
            'redirects' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::table()),
            'log_404'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::table_404()),
        );
    }

    /* ---------------------------------------------------------------------
     * Smart 404 Auto-Redirect by Slug Similarity (Fuzzy Matcher)
     * ------------------------------------------------------------------ */

    public static function extract_slug($path)
    {
        $path = trim((string) $path);
        if (false !== ($pos = strpos($path, '?'))) {
            $path = substr($path, 0, $pos);
        }
        $path = trim($path, '/');
        if ($path === '') {
            return '';
        }
        $parts = explode('/', $path);
        $last  = end($parts);
        if (function_exists('sanitize_title')) {
            return sanitize_title($last);
        }
        $last = strtolower(trim($last));
        $last = preg_replace('/[^a-z0-9-_]/', '-', $last);
        $last = preg_replace('/-+/', '-', $last);
        return trim($last, '-');
    }

    public static function match_slug_against_candidates($requested_path, $candidates, $threshold = 75)
    {
        $slug = self::extract_slug($requested_path);
        if ($slug === '' || empty($candidates)) {
            return null;
        }

        $threshold     = max(50, min(100, (int) $threshold));
        $best_match    = null;
        $highest_score = 0;

        foreach ($candidates as $candidate) {
            $candidate_slug = is_object($candidate) ? ($candidate->post_name ?? '') : ($candidate['post_name'] ?? '');
            if (!$candidate_slug) {
                continue;
            }

            if ($slug === $candidate_slug) {
                return $candidate;
            }

            similar_text($slug, $candidate_slug, $percent);

            $max_len = max(strlen($slug), strlen($candidate_slug));
            $lev = $max_len > 0 ? (1 - (levenshtein($slug, $candidate_slug) / $max_len)) * 100 : 0;

            $score = ($percent * 0.6) + ($lev * 0.4);

            if ($score >= $threshold && $score > $highest_score) {
                $highest_score = $score;
                $best_match    = $candidate;
            }
        }

        return $best_match;
    }

    public function find_fuzzy_match($requested_path, $threshold = 75)
    {
        $slug = self::extract_slug($requested_path);
        if ($slug === '') {
            return null;
        }

        global $wpdb;
        $like = '%' . $wpdb->esc_like(substr($slug, 0, min(8, strlen($slug)))) . '%';
        $candidates = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_name, post_title, post_type FROM {$wpdb->posts} 
             WHERE post_status = 'publish' 
               AND post_type IN ('post', 'page', 'product') 
               AND post_name LIKE %s
             LIMIT 150",
            $like
        ));

        if (empty($candidates)) {
            $candidates = $wpdb->get_results(
                "SELECT ID, post_name, post_title, post_type FROM {$wpdb->posts} 
                 WHERE post_status = 'publish' 
                   AND post_type IN ('post', 'page', 'product') 
                 ORDER BY post_date DESC LIMIT 100"
            );
        }

        return self::match_slug_against_candidates($slug, $candidates, $threshold);
    }

    public function maybe_fuzzy_redirect()
    {
        if (class_exists('DominoPost_SEO') && DominoPost_SEO::other_plugin_in_control()) {
            return;
        }
        if (!is_404() || DominoPost_SEO::get('auto_redirect_404_fuzzy') !== '1') {
            return;
        }
        if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()) {
            return;
        }

        $cand = $this->request_candidates();
        if (empty($cand['path'])) {
            return;
        }

        $threshold = (int) DominoPost_SEO::get('auto_redirect_404_threshold');
        if ($threshold < 50) {
            $threshold = 75;
        }

        $match = $this->find_fuzzy_match($cand['path'], $threshold);
        if ($match && !empty($match->ID)) {
            $url = get_permalink($match->ID);
            if ($url) {
                global $wpdb;
                $table     = self::table();
                $clean_src = '/' . ltrim($cand['path'], '/');
                $existing  = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$table} WHERE source = %s", $clean_src));
                if ($existing) {
                    $wpdb->query($wpdb->prepare("UPDATE {$table} SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time('mysql'), $existing->id));
                } else {
                    $wpdb->insert($table, array(
                        'source'      => substr($clean_src, 0, 191),
                        'match_type'  => 'fuzzy',
                        'target'      => $url,
                        'status_code' => 301,
                        'hits'        => 1,
                        'last_hit'    => current_time('mysql'),
                        'enabled'     => 1,
                        'created'     => current_time('mysql'),
                    ), array('%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s'));
                }

                wp_redirect($url, 301, 'DominoPost SEO Fuzzy 404');
                exit;
            }
        }
    }
}
