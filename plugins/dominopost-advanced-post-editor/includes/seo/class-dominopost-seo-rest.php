<?php
/**
 * DominoPost SEO Suite - REST API used by the admin UI and the editor box.
 *
 * Namespace: dominopost/v1/seo/*
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_REST
{
    const NS = 'dominopost/v1';

    public function __construct()
    {
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    public function can_manage()
    {
        return current_user_can('manage_options');
    }

    public function can_edit()
    {
        return current_user_can('edit_posts');
    }

    public function can_add_rank_keywords($request)
    {
        if (current_user_can('manage_options')) {
            return true;
        }
        $post_id = (int) $request->get_param('post_id');
        return ($post_id > 0 && current_user_can('edit_post', $post_id));
    }

    public function register_routes()
    {
        $admin = array($this, 'can_manage');

        register_rest_route(self::NS, '/seo/settings', array(
            array('methods' => 'GET', 'callback' => array($this, 'get_settings'), 'permission_callback' => $admin),
            array('methods' => 'POST', 'callback' => array($this, 'save_settings'), 'permission_callback' => $admin),
        ));
        register_rest_route(self::NS, '/seo/audit', array(
            'methods' => 'GET', 'callback' => array($this, 'audit'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/post/(?P<id>\d+)', array(
            'methods' => 'POST', 'callback' => array($this, 'update_post'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/redirects', array(
            array('methods' => 'GET', 'callback' => array($this, 'list_redirects'), 'permission_callback' => $admin),
            array('methods' => 'POST', 'callback' => array($this, 'save_redirect'), 'permission_callback' => $admin),
        ));
        register_rest_route(self::NS, '/seo/redirects/bulk', array(
            'methods' => 'POST', 'callback' => array($this, 'bulk_redirects'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/404', array(
            array('methods' => 'GET', 'callback' => array($this, 'list_404'), 'permission_callback' => $admin),
            array('methods' => 'DELETE', 'callback' => array($this, 'delete_404'), 'permission_callback' => $admin),
        ));
        register_rest_route(self::NS, '/seo/import/detect', array(
            'methods' => 'GET', 'callback' => array($this, 'import_detect'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/import/run', array(
            'methods' => 'POST', 'callback' => array($this, 'import_run'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/import/post/(?P<id>\d+)', array(
            'methods' => 'POST', 'callback' => array($this, 'import_single'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/switch/preview', array(
            'methods' => 'GET', 'callback' => array($this, 'switch_preview'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/takeover/dismiss', array(
            'methods' => 'POST', 'callback' => array($this, 'takeover_dismiss'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/ai/suggest', array(
            'methods' => 'POST', 'callback' => array($this, 'ai_suggest'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/keyword-usage', array(
            'methods' => 'GET', 'callback' => array($this, 'keyword_usage'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/modules/toggle', array(
            'methods' => 'POST', 'callback' => array($this, 'toggle_module'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/indexnow/submit', array(
            'methods' => 'POST', 'callback' => array($this, 'submit_indexnow'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/images/status', array(
            'methods' => 'GET', 'callback' => array($this, 'image_status'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/images/bulk-update', array(
            'methods' => 'POST', 'callback' => array($this, 'image_bulk_update'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/ai/bulk-autofix', array(
            'methods' => 'POST', 'callback' => array($this, 'ai_bulk_autofix'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/links/orphans', array(
            'methods' => 'GET', 'callback' => array($this, 'get_orphans_analytics'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/ai/generate-schema', array(
            'methods' => 'POST', 'callback' => array($this, 'ai_generate_schema'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/ai/decay-audit', array(
            'methods' => 'POST', 'callback' => array($this, 'ai_decay_audit'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/links/bidirectional', array(
            'methods' => 'GET', 'callback' => array($this, 'get_bidirectional_links'), 'permission_callback' => array($this, 'can_edit'),
        ));
        register_rest_route(self::NS, '/seo/rank-tracker/keywords', array(
            array('methods' => 'GET', 'callback' => array($this, 'get_rank_keywords'), 'permission_callback' => $admin),
            array('methods' => 'POST', 'callback' => array($this, 'add_rank_keywords'), 'permission_callback' => array($this, 'can_add_rank_keywords')),
            array('methods' => 'DELETE', 'callback' => array($this, 'delete_rank_keyword'), 'permission_callback' => $admin),
        ));
        register_rest_route(self::NS, '/seo/rank-tracker/sync', array(
            'methods' => 'POST', 'callback' => array($this, 'sync_rank_keywords'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/seo/rank-tracker/summary', array(
            'methods' => 'GET', 'callback' => array($this, 'get_rank_summary'), 'permission_callback' => $admin,
        ));
    }

    /* ---------------------------------------------------------------------
     * Settings
     * ------------------------------------------------------------------ */

    public static function settings_payload()
    {
        $default_robots = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
        if (class_exists('DominoPost_Sitemap') && DominoPost_Sitemap::is_enabled()) {
            $default_robots .= "\nSitemap: " . DominoPost_Sitemap::get_sitemap_url() . "\n";
        }
        return array(
            'options'       => DominoPost_SEO::get_options(true),
            'conflicts'     => DominoPost_SEO::detect_conflicts(),
            'outputActive'  => DominoPost_SEO::should_output(),
            'postTypes'     => DominoPost_SEO::get_post_types(),
            'taxonomies'    => DominoPost_SEO::get_taxonomies(),
            'robotsPhysical' => file_exists(ABSPATH . 'robots.txt'),
            'robotsDefault' => $default_robots,
            'robotsUrl'     => home_url('/robots.txt'),
            'sitemapUrl'    => class_exists('DominoPost_Sitemap') ? DominoPost_Sitemap::get_sitemap_url() : '',
            'blogPublic'    => (bool) get_option('blog_public'),
            'siteName'      => get_bloginfo('name'),
            'tagline'       => get_bloginfo('description'),
            'sitemapActive' => class_exists('DominoPost_Sitemap') ? (bool) DominoPost_Sitemap::is_enabled() : false,
            'themeTitleTag' => current_theme_supports('title-tag'),
            'counts'        => DominoPost_SEO_Redirects::instance()->counts(),
            'importSources' => DominoPost_SEO_Import::detect(),
            'takeover'      => DominoPost_SEO::get_takeover(),
            'inControl'     => DominoPost_SEO::other_plugin_in_control(),
            'indexnowKey'   => class_exists('DominoPost_SEO_IndexNow') ? DominoPost_SEO_IndexNow::get_key() : '',
            'indexnowLogs'  => class_exists('DominoPost_SEO_IndexNow') ? DominoPost_SEO_IndexNow::get_logs() : array(),
            'imageStatus'   => class_exists('DominoPost_SEO_Images') ? DominoPost_SEO_Images::get_status() : array('total' => 0, 'unoptimized' => 0),
        );
    }

    public function get_settings()
    {
        return rest_ensure_response(self::settings_payload());
    }

    public function save_settings($request)
    {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            return new WP_Error('dp_bad_request', __('Invalid request.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }
        DominoPost_SEO::save_options(wp_slash($params));
        return rest_ensure_response(self::settings_payload());
    }

    /* ---------------------------------------------------------------------
     * Audit / bulk editor
     * ------------------------------------------------------------------ */

    private function audit_query_args($filter, $post_types)
    {
        $args = array(
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
        );
        switch ($filter) {
            case 'missing_desc':
                $args['meta_query'] = array(array('key' => '_dominopost_seo_desc', 'compare' => 'NOT EXISTS'));
                break;
            case 'missing_kw':
                $args['meta_query'] = array(array('key' => '_dominopost_seo_focus_kw', 'compare' => 'NOT EXISTS'));
                break;
            case 'noindex':
                $args['meta_query'] = array(array('key' => '_dominopost_seo_noindex', 'value' => '1'));
                break;
            case 'low_score':
                $args['meta_query'] = array(array('key' => '_dominopost_seo_score', 'value' => 50, 'type' => 'NUMERIC', 'compare' => '<'));
                break;
            case 'no_score':
                $args['meta_query'] = array(array('key' => '_dominopost_seo_score', 'compare' => 'NOT EXISTS'));
                break;
        }
        return $args;
    }

    public function audit($request)
    {
        global $wpdb;
        $types = array_keys(DominoPost_SEO::get_post_types());
        if (!$types) {
            return rest_ensure_response(array('stats' => array(), 'items' => array(), 'total' => 0, 'pages' => 0));
        }

        $filter = sanitize_key($request->get_param('filter'));
        $filter = $filter ? $filter : 'all';
        $pt     = sanitize_key($request->get_param('post_type'));
        $page   = max(1, (int) $request->get_param('page'));
        $search = sanitize_text_field((string) $request->get_param('search'));
        $per    = 20;

        // Stats (counts only).
        $stats = array();
        foreach (array('all', 'missing_desc', 'missing_kw', 'noindex', 'low_score', 'no_score') as $f) {
            $q = new WP_Query($this->audit_query_args($f, $types));
            $stats[$f] = (int) $q->found_posts;
        }
        $in  = implode(',', array_fill(0, count($types), '%s'));
        $avg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(pm.meta_value + 0) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dominopost_seo_score' AND pm.meta_value <> '' AND p.post_status = 'publish' AND p.post_type IN ($in)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $types
        ));
        $stats['avg_score'] = $avg !== null ? (int) round($avg) : null;

        // List.
        $args                   = $this->audit_query_args($filter, $pt && in_array($pt, $types, true) ? array($pt) : $types);
        $args['fields']         = '';
        $args['posts_per_page'] = $per;
        $args['paged']          = $page;
        $args['orderby']        = 'modified';
        $args['order']          = 'DESC';
        if ($search !== '') {
            $args['s'] = $search;
        }
        $q = new WP_Query($args);

        $items = array();
        foreach ($q->posts as $p) {
            $m = DominoPost_SEO::get_post_meta($p->ID);
            $items[] = array(
                'id'       => $p->ID,
                'title'    => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'type'     => $p->post_type,
                'edit'     => get_edit_post_link($p->ID, 'raw'),
                'view'     => get_permalink($p),
                'seo_title'          => (string) $m['title'],
                'desc'               => (string) $m['desc'],
                'focus_kw'           => (string) $m['focus_kw'],
                'secondary_keywords' => (string) ($m['secondary_keywords'] ?? ''),
                'canonical'          => (string) ($m['canonical'] ?? ''),
                'noindex'            => $m['noindex'] === '1',
                'nofollow'           => ($m['nofollow'] ?? '') === '1',
                'noarchive'          => ($m['noarchive'] ?? '') === '1',
                'nosnippet'          => ($m['nosnippet'] ?? '') === '1',
                'max_image_preview'  => (string) ($m['max_image_preview'] ?? ''),
                'score'              => $m['score'] === '' ? null : (int) $m['score'],
            );
        }

        return rest_ensure_response(array(
            'stats' => $stats,
            'items' => $items,
            'total' => (int) $q->found_posts,
            'pages' => (int) $q->max_num_pages,
        ));
    }

    public function update_post($request)
    {
        $id = (int) $request['id'];
        if (!get_post($id) || !current_user_can('edit_post', $id)) {
            return new WP_Error('dp_forbidden', __('You cannot edit this item.', 'dominopost-advanced-post-editor'), array('status' => 403));
        }
        $p  = $request->get_json_params();
        $in = array('_partial' => 1);
        foreach (array('title', 'desc', 'focus_kw', 'secondary_keywords', 'canonical', 'max_image_preview') as $k) {
            if (isset($p[$k])) {
                $in[$k] = (string) $p[$k];
            }
        }
        foreach (array('noindex', 'nofollow', 'noarchive', 'nosnippet') as $k) {
            if (isset($p[$k])) {
                $in[$k] = $p[$k] ? '1' : '';
            }
        }
        DominoPost_SEO_Metabox::save_meta_array($id, $in);
        return rest_ensure_response(array('ok' => true));
    }

    /* ---------------------------------------------------------------------
     * Redirects & 404
     * ------------------------------------------------------------------ */

    public function list_redirects($request)
    {
        $res = DominoPost_SEO_Redirects::instance()->query(array(
            'page'     => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
            'search'   => sanitize_text_field((string) $request->get_param('search')),
        ));
        return rest_ensure_response($res);
    }

    public function save_redirect($request)
    {
        $data = $request->get_json_params();
        $res  = DominoPost_SEO_Redirects::instance()->save(wp_slash(is_array($data) ? $data : array()));
        if (is_wp_error($res)) {
            $res->add_data(array('status' => 400));
            return $res;
        }
        return rest_ensure_response($res);
    }

    public function bulk_redirects($request)
    {
        $p      = $request->get_json_params();
        $ids    = isset($p['ids']) ? (array) $p['ids'] : array();
        $action = isset($p['action']) ? sanitize_key($p['action']) : '';
        $r      = DominoPost_SEO_Redirects::instance();
        switch ($action) {
            case 'delete':
                $n = $r->delete_many($ids);
                break;
            case 'enable':
                $n = $r->set_enabled($ids, true);
                break;
            case 'disable':
                $n = $r->set_enabled($ids, false);
                break;
            default:
                return new WP_Error('dp_bad_action', __('Unknown action.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }
        return rest_ensure_response(array('affected' => $n));
    }

    public function list_404($request)
    {
        return rest_ensure_response(DominoPost_SEO_Redirects::instance()->query_404(array(
            'page'     => $request->get_param('page'),
            'per_page' => $request->get_param('per_page'),
        )));
    }

    public function delete_404($request)
    {
        $n = DominoPost_SEO_Redirects::instance()->delete_404((int) $request->get_param('id'));
        return rest_ensure_response(array('deleted' => $n));
    }

    /* ---------------------------------------------------------------------
     * Import
     * ------------------------------------------------------------------ */

    public function import_detect()
    {
        return rest_ensure_response(array('sources' => DominoPost_SEO_Import::detect()));
    }

    public function import_run($request)
    {
        $p   = $request->get_json_params();
        $res = DominoPost_SEO_Import::run(
            isset($p['source']) ? sanitize_key($p['source']) : '',
            isset($p['after_id']) ? (int) $p['after_id'] : 0,
            !empty($p['overwrite'])
        );
        if (is_wp_error($res)) {
            $res->add_data(array('status' => 400));
            return $res;
        }
        return rest_ensure_response($res);
    }

    public function import_single($request)
    {
        $id = (int) $request['id'];
        if (!get_post($id) || !current_user_can('edit_post', $id)) {
            return new WP_Error('dp_forbidden', __('You cannot edit this item.', 'dominopost-advanced-post-editor'), array('status' => 403));
        }
        $p   = $request->get_json_params();
        $res = DominoPost_SEO_Import::import_post($id, isset($p['source']) ? sanitize_key($p['source']) : '', !empty($p['overwrite']));
        if (is_wp_error($res)) {
            $res->add_data(array('status' => 404));
            return $res;
        }
        return rest_ensure_response($res);
    }
    public function ai_suggest($request)
    {
        $p   = $request->get_json_params();
        $p   = is_array($p) ? $p : array();
        $res = DominoPost_SEO_AI::suggest(
            isset($p['task']) ? sanitize_key($p['task']) : '',
            array(
                'title'    => isset($p['title']) ? (string) $p['title'] : '',
                'content'  => isset($p['content']) ? (string) $p['content'] : '',
                'focus_kw' => isset($p['focus_kw']) ? (string) $p['focus_kw'] : '',
            )
        );
        if (is_wp_error($res)) {
            return $res;
        }
        return rest_ensure_response(array('options' => $res));
    }

    /* ---------------------------------------------------------------------
     * Switching from another SEO plugin: "what will change?" preview
     * ------------------------------------------------------------------ */

    public function takeover_dismiss()
    {
        $t = get_option(DominoPost_SEO::TAKEOVER_OPTION, array());
        if (is_array($t)) {
            $t['dismissed'] = 1;
            update_option(DominoPost_SEO::TAKEOVER_OPTION, $t, false);
        }
        return rest_ensure_response(array('ok' => true));
    }

    private function norm($text)
    {
        $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Compare what the live site shows in Google today with what DominoPost would output.
     * "Today" is read from the real pages, so it is the other plugin's actual result.
     */
    public function switch_preview()
    {
        $pages = array();

        // Homepage
        $front = (get_option('show_on_front') === 'page' && get_option('page_on_front')) ? get_post((int) get_option('page_on_front')) : null;
        $pages[] = array(
            'label' => __('Homepage', 'dominopost-advanced-post-editor'),
            'url'   => home_url('/'),
            'edit'  => $front ? get_edit_post_link($front->ID, 'raw') : '',
            'title' => $front ? DominoPost_SEO_Frontend::title_for_post($front) : DominoPost_SEO_Frontend::home_title(),
            'desc'  => $front ? DominoPost_SEO_Frontend::description_for_post($front) : DominoPost_SEO_Frontend::home_description(),
        );

        // A few recent posts and pages
        $posts = get_posts(array('post_type' => array('post', 'page'), 'post_status' => 'publish', 'numberposts' => 8, 'orderby' => 'date', 'order' => 'DESC', 'exclude' => $front ? array($front->ID) : array()));
        foreach ($posts as $p) {
            $pages[] = array(
                'label' => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url'   => get_permalink($p),
                'edit'  => get_edit_post_link($p->ID, 'raw'),
                'title' => DominoPost_SEO_Frontend::title_for_post($p),
                'desc'  => DominoPost_SEO_Frontend::description_for_post($p),
            );
        }

        // Fetch the live pages in parallel (own site only, so certificate checks are skipped for local/self-signed setups).
        $class = class_exists('WpOrg\Requests\Requests') ? 'WpOrg\Requests\Requests' : (class_exists('Requests') ? 'Requests' : '');
        $html  = array();
        if ($class) {
            $requests = array();
            foreach ($pages as $i => $pg) {
                $requests[$i] = array('url' => $pg['url'], 'type' => 'GET', 'headers' => array('User-Agent' => 'DominoPost-Switch-Preview'));
            }
            try {
                $responses = $class::request_multiple($requests, array('timeout' => 25, 'connect_timeout' => 8, 'verify' => false));
            } catch (\Throwable $e) {
                $responses = array();
            }
            foreach ($pages as $i => $pg) {
                $r = isset($responses[$i]) ? $responses[$i] : null;
                $html[$i] = (is_object($r) && isset($r->status_code) && (int) $r->status_code === 200) ? (string) $r->body : '';
            }
        }

        $summary = array('same' => 0, 'changed' => 0, 'unknown' => 0);
        $items   = array();
        foreach ($pages as $i => $pg) {
            $today_title = '';
            $today_desc  = '';
            if (!empty($html[$i])) {
                if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html[$i], $m)) {
                    $today_title = $this->norm($m[1]);
                }
                if (preg_match_all('/<meta\s[^>]*name=["\']description["\'][^>]*>/i', $html[$i], $mm)) {
                    foreach ($mm[0] as $tag) {
                        if (preg_match('/content=(["\'])(.*?)\1/is', $tag, $c)) {
                            $today_desc = $this->norm($c[2]);
                            break;
                        }
                    }
                }
            }
            $after_title = $this->norm($pg['title']);
            $after_desc  = $this->norm($pg['desc']);

            $status = function ($today, $after) {
                if ($today === '') {
                    return 'unknown';
                }
                return $today === $after ? 'same' : 'changed';
            };
            $ts = $status($today_title, $after_title);
            $ds = $status($today_desc, $after_desc);
            $overall = ($ts === 'changed' || $ds === 'changed') ? 'changed' : (($ts === 'unknown' && $ds === 'unknown') ? 'unknown' : 'same');
            $summary[$overall]++;

            $items[] = array(
                'label'        => $pg['label'],
                'url'          => $pg['url'],
                'edit'         => $pg['edit'],
                'today'        => array('title' => $today_title, 'desc' => $today_desc),
                'after'        => array('title' => $after_title, 'desc' => $after_desc),
                'title_status' => $ts,
                'desc_status'  => $ds,
                'status'       => $overall,
            );
        }

        return rest_ensure_response(array(
            'items'        => $items,
            'summary'      => $summary,
            'other_active' => !empty(DominoPost_SEO::detect_conflicts()),
        ));
    }
    /* ---------------------------------------------------------------------
     * Keyword usage (editor)
     * ------------------------------------------------------------------ */

    public function keyword_usage($request)
    {
        $kw      = sanitize_text_field((string) $request->get_param('keyword'));
        $exclude = (int) $request->get_param('exclude');
        if ($kw === '') {
            return rest_ensure_response(array('count' => 0, 'posts' => array()));
        }
        $q = new WP_Query(array(
            'post_type'      => array_keys(DominoPost_SEO::get_post_types()),
            'post_status'    => array('publish', 'draft', 'pending', 'future', 'private'),
            'posts_per_page' => 5,
            'post__not_in'   => $exclude ? array($exclude) : array(),
            'meta_query'     => array(array('key' => '_dominopost_seo_focus_kw', 'value' => $kw, 'compare' => '=')),
            'no_found_rows'  => false,
        ));
        $posts = array();
        foreach ($q->posts as $p) {
            if (!current_user_can('edit_post', $p->ID)) {
                continue;
            }
            $posts[] = array('id' => $p->ID, 'title' => html_entity_decode(wp_strip_all_tags(get_the_title($p)), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: __('(no title)', 'dominopost-advanced-post-editor'), 'edit' => get_edit_post_link($p->ID, 'raw'));
        }
        return rest_ensure_response(array('count' => (int) $q->found_posts, 'posts' => $posts));
    }

    /* ---------------------------------------------------------------------
     * Modules Toggle (Rank Math PRO Model)
     * ------------------------------------------------------------------ */

    public function toggle_module($request)
    {
        $params = $request->get_json_params();
        $module = isset($params['module']) ? sanitize_key($params['module']) : '';
        $state  = isset($params['state']) && ($params['state'] === '1' || $params['state'] === true) ? '1' : '0';

        if (!$module) {
            return new WP_Error('dp_bad_request', 'Missing module name', array('status' => 400));
        }

        if ($module === 'seo_suite' || $module === 'enabled') {
            $opts = DominoPost_SEO::get_options();
            $opts['enabled'] = $state;
            DominoPost_SEO::save_options(wp_slash($opts));
            return rest_ensure_response(array(
                'success' => true,
                'module'  => 'seo_suite',
                'state'   => $state,
                'payload' => self::settings_payload(),
            ));
        }

        $opts = DominoPost_SEO::get_options();
        $modules = isset($opts['modules']) && is_array($opts['modules']) ? $opts['modules'] : array();
        $modules[$module] = $state;
        $opts['modules'] = $modules;
        DominoPost_SEO::save_options(wp_slash($opts));

        return rest_ensure_response(array(
            'success' => true,
            'module'  => $module,
            'state'   => $state,
            'modules' => $modules,
        ));
    }

    /* ---------------------------------------------------------------------
     * Instant Indexing (IndexNow)
     * ------------------------------------------------------------------ */

    public function submit_indexnow($request)
    {
        $params = $request->get_json_params();
        $urls = isset($params['urls']) && is_array($params['urls']) ? $params['urls'] : array();
        if (empty($urls)) {
            return new WP_Error('dp_bad_request', 'No URLs provided', array('status' => 400));
        }

        $result = DominoPost_SEO_IndexNow::submit_urls($urls);
        return rest_ensure_response($result);
    }

    /* ---------------------------------------------------------------------
     * Image SEO (Autobute)
     * ------------------------------------------------------------------ */

    public function image_status($request = null)
    {
        $refresh = $request && $request->get_param('refresh') === '1';
        return rest_ensure_response(DominoPost_SEO_Images::get_status($refresh));
    }

    public function image_bulk_update($request)
    {
        $params = $request->get_json_params();
        $limit = isset($params['limit']) ? max(1, min(50, (int) $params['limit'])) : 10;
        $test_mode = !empty($params['test_mode']);

        $result = DominoPost_SEO_Images::run_bulk_update($limit, $test_mode);
        return rest_ensure_response($result);
    }

    /* ---------------------------------------------------------------------
     * AI Bulk Auto-Fix
     * ------------------------------------------------------------------ */

    public function ai_bulk_autofix($request)
    {
        $params = $request->get_json_params();
        $post_ids = isset($params['post_ids']) && is_array($params['post_ids']) ? array_map('intval', $params['post_ids']) : array();

        if (empty($post_ids)) {
            return new WP_Error('dp_bad_request', 'No post IDs provided', array('status' => 400));
        }

        $results = array();
        foreach (array_slice($post_ids, 0, 5) as $id) {
            $post = get_post($id);
            if (!$post) {
                continue;
            }

            $cur_desc  = get_post_meta($id, '_dominopost_seo_desc', true);
            $cur_kw    = get_post_meta($id, '_dominopost_seo_focus_kw', true);
            $cur_title = get_post_meta($id, '_dominopost_seo_title', true);

            $ai_res = DominoPost_SEO_AI::suggest($post, 'all');
            if (is_wp_error($ai_res)) {
                $results[] = array('id' => $id, 'error' => $ai_res->get_error_message());
                continue;
            }

            $update = array();
            if (empty($cur_title) && !empty($ai_res['titles'][0])) {
                update_post_meta($id, '_dominopost_seo_title', sanitize_text_field($ai_res['titles'][0]));
                $update['title'] = $ai_res['titles'][0];
            }
            if (empty($cur_desc) && !empty($ai_res['descriptions'][0])) {
                update_post_meta($id, '_dominopost_seo_desc', sanitize_text_field($ai_res['descriptions'][0]));
                $update['desc'] = $ai_res['descriptions'][0];
            }
            if (empty($cur_kw) && !empty($ai_res['keywords'][0])) {
                update_post_meta($id, '_dominopost_seo_focus_kw', sanitize_text_field($ai_res['keywords'][0]));
                $update['focus_kw'] = $ai_res['keywords'][0];
            }

            $results[] = array('id' => $id, 'success' => true, 'updated' => $update);
        }

        return rest_ensure_response(array('processed' => count($results), 'items' => $results));
    }

    /* ---------------------------------------------------------------------
     * Link Health & Orphan Content
     * ------------------------------------------------------------------ */

    public function get_orphans_analytics()
    {
        if (!class_exists('DominoPost_SEO_Links')) {
            require_once DOMINOPOST_PLUGIN_DIR . 'includes/seo/class-dominopost-seo-links.php';
        }
        $analytics = DominoPost_SEO_Links::get_site_link_analytics();
        return rest_ensure_response(array_merge(array('success' => true), $analytics));
    }

    /* ---------------------------------------------------------------------
     * Phase 3: AI Schema, Content Decay, and Bidirectional Links
     * ------------------------------------------------------------------ */

    public function ai_generate_schema($request)
    {
        $params   = $request->get_json_params();
        $post_id  = isset($params['post_id']) ? (int) $params['post_id'] : 0;
        $type     = isset($params['type']) ? sanitize_key($params['type']) : 'faq';
        $content  = isset($params['content']) ? (string) $params['content'] : '';

        // Security: Caller must have permission to edit the target post
        if ($post_id > 0) {
            if (!current_user_can('edit_post', $post_id)) {
                return new WP_Error('dp_forbidden', __('You are not permitted to edit this post.', 'dominopost-advanced-post-editor'), array('status' => 403));
            }
            if (empty($content)) {
                $post = get_post($post_id);
                if ($post) {
                    $content = $post->post_content;
                }
            }
        }

        if (empty($content)) {
            return new WP_Error('dp_bad_request', 'No content provided for schema generation.', array('status' => 400));
        }

        $canonical = $post_id ? get_permalink($post_id) : home_url('/');
        $prompt    = DominoPost_SEO_AI::build_schema_prompt($type, $content);
        $raw       = DominoPost_SEO_AI::call_ai($prompt);

        if (is_wp_error($raw)) {
            return $raw;
        }

        $schema = DominoPost_SEO_AI::parse_schema_response($raw, $type, $canonical);
        if (!$schema) {
            return new WP_Error('dp_schema_failed', 'Could not parse structured schema from content.', array('status' => 500));
        }

        if ($post_id > 0 && !empty($params['save'])) {
            if (!current_user_can('edit_post', $post_id)) {
                return new WP_Error('dp_forbidden', __('You are not permitted to edit this post.', 'dominopost-advanced-post-editor'), array('status' => 403));
            }
            update_post_meta($post_id, '_dominopost_seo_custom_schema', wp_json_encode($schema));
        }

        return rest_ensure_response(array('success' => true, 'schema' => $schema));
    }

    public function ai_decay_audit($request)
    {
        $params  = $request->get_json_params();
        $post_id = isset($params['post_id']) ? (int) $params['post_id'] : 0;

        if ($post_id > 0 && !current_user_can('edit_post', $post_id)) {
            return new WP_Error('dp_forbidden', __('You are not permitted to inspect this post.', 'dominopost-advanced-post-editor'), array('status' => 403));
        }

        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('dp_not_found', 'Post not found', array('status' => 404));
        }

        $staleness = DominoPost_SEO_AI::calculate_content_staleness($post);
        $focus_kw  = DominoPost_SEO::pm($post_id, 'focus_kw');

        $prompt = DominoPost_SEO_AI::build_decay_audit_prompt($post->post_title, $post->post_content, $focus_kw, $staleness['days_old']);
        $raw    = DominoPost_SEO_AI::call_ai($prompt);

        $report = array();
        if (!is_wp_error($raw)) {
            $clean  = trim(preg_replace('/^```(?:json|text)?\s*|\s*```$/i', '', trim((string) $raw)));
            $report = json_decode($clean, true);
        }

        return rest_ensure_response(array(
            'success'   => true,
            'staleness' => $staleness,
            'report'    => is_array($report) ? $report : array(
                'outdated_elements'     => array('Check statistics and dates'),
                'suggested_subheadings' => array('Key Takeaways', 'Updated Best Practices', 'Frequently Asked Questions'),
                'questions_to_answer'   => array('How does this compare to modern solutions?'),
                'quick_fixes'           => array('Update intro with current findings'),
            ),
        ));
    }

    public function get_bidirectional_links($request)
    {
        $post_id = (int) $request->get_param('id');
        if ($post_id > 0 && !current_user_can('edit_post', $post_id)) {
            return new WP_Error('dp_forbidden', __('You are not permitted to inspect this post.', 'dominopost-advanced-post-editor'), array('status' => 403));
        }

        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('dp_not_found', 'Post not found', array('status' => 404));
        }

        $target = (object) array(
            'ID'           => $post->ID,
            'post_title'   => $post->post_title,
            'focus_kw'     => DominoPost_SEO::pm($post->ID, 'focus_kw'),
            'post_content' => $post->post_content,
        );

        $candidates = get_posts(array(
            'post_type'      => array('post', 'page'),
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'exclude'        => array($post->ID),
        ));

        $cand_objects = array();
        foreach ($candidates as $c) {
            $cand_objects[] = (object) array(
                'ID'           => $c->ID,
                'post_title'   => $c->post_title,
                'focus_kw'     => DominoPost_SEO::pm($c->ID, 'focus_kw'),
                'post_content' => $c->post_content,
                'edit_url'     => get_edit_post_link($c->ID, 'raw'),
            );
        }

        $res = DominoPost_SEO_Links::find_bidirectional_opportunities($target, $cand_objects);
        return rest_ensure_response(array('success' => true, 'target_id' => $post->ID, 'opportunities' => $res));
    }

    /* ---------------------------------------------------------------------
     * Rank Tracker Endpoints
     * ------------------------------------------------------------------ */

    public function get_rank_keywords($request)
    {
        $search  = (string) $request->get_param('search');
        $orderby = (string) $request->get_param('orderby') ?: 'current_position';
        $order   = (string) $request->get_param('order') ?: 'ASC';
        $limit   = max(1, (int) ($request->get_param('limit') ?: 100));
        $offset  = max(0, (int) ($request->get_param('offset') ?: 0));

        $keywords     = DominoPost_SEO_Rank_Tracker::get_keywords(array(
            'search'  => $search,
            'orderby' => $orderby,
            'order'   => $order,
            'limit'   => $limit,
            'offset'  => $offset,
        ));
        $all_keywords = DominoPost_SEO_Rank_Tracker::get_keywords(array('limit' => 1000));
        $summary      = DominoPost_SEO_Rank_Tracker::compute_summary_metrics($all_keywords);

        $tokens = get_option('dominopost_gsc_tokens', array());
        $is_gsc = !empty($tokens['access_token']);

        return rest_ensure_response(array(
            'success'       => true,
            'items'         => $keywords,
            'summary'       => $summary,
            'gsc_connected' => $is_gsc,
        ));
    }

    public function add_rank_keywords($request)
    {
        $is_admin   = current_user_can('manage_options');
        $raw_kws    = $request->get_param('keywords');
        $target_url = (string) $request->get_param('target_url');
        $post_id    = (int) $request->get_param('post_id');

        // Security: Non-administrators must have permission to edit the specified post
        if (!$is_admin) {
            if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
                return new WP_Error('dp_forbidden', __('You are not permitted to track keywords for this post.', 'dominopost-advanced-post-editor'), array('status' => 403));
            }
        }

        if (is_array($raw_kws)) {
            $keywords = $raw_kws;
        } else {
            $keywords = DominoPost_SEO_Rank_Tracker::parse_bulk_keywords($raw_kws);
        }

        if (empty($keywords)) {
            return new WP_Error('dp_empty_keywords', 'No valid keywords provided', array('status' => 400));
        }

        // Bounded request limit: max 50 keywords for administrators, max 5 keywords for authors
        $max_allowed = $is_admin ? 50 : 5;
        $keywords    = array_slice($keywords, 0, $max_allowed);

        // Cap total tracked keywords per post for non-administrators to prevent table flooding
        if (!$is_admin && $post_id > 0) {
            $current_count = DominoPost_SEO_Rank_Tracker::count_keywords_for_post($post_id);
            if ($current_count >= 10) {
                return new WP_Error('dp_limit_exceeded', __('Maximum keyword tracking limit reached for this post (10 keywords max).', 'dominopost-advanced-post-editor'), array('status' => 400));
            }
            $remaining = 10 - $current_count;
            $keywords  = array_slice($keywords, 0, $remaining);
        }

        $added_ids = array();
        foreach ($keywords as $kw) {
            $id = DominoPost_SEO_Rank_Tracker::add_keyword($kw, $target_url, $post_id);
            if ($id) {
                $added_ids[] = $id;
            }
        }

        // GSC API request protection:
        // Do NOT trigger synchronous GSC API synchronization for non-admin users to prevent request flooding & quota exhaustion.
        // For administrators, sync at most 3 newly added keywords.
        if ($is_admin && !empty($added_ids)) {
            $sync_batch = array_slice($added_ids, 0, 3);
            foreach ($sync_batch as $sync_id) {
                DominoPost_SEO_Rank_Tracker::sync_keyword($sync_id);
            }
        }

        return rest_ensure_response(array(
            'success'     => true,
            'added_count' => count($added_ids),
            'added_ids'   => $added_ids,
        ));
    }

    public function delete_rank_keyword($request)
    {
        $id = $request->get_param('id');
        if (empty($id)) {
            $id = $request->get_param('keyword');
        }

        if (empty($id)) {
            return new WP_Error('dp_missing_id', 'Keyword ID or keyword required', array('status' => 400));
        }

        $success = DominoPost_SEO_Rank_Tracker::delete_keyword($id);
        return rest_ensure_response(array('success' => (bool) $success));
    }

    public function sync_rank_keywords($request)
    {
        $id = $request->get_param('id');
        if (!empty($id)) {
            $res = DominoPost_SEO_Rank_Tracker::sync_keyword((int) $id);
            return rest_ensure_response(array('success' => (bool) $res, 'updated' => $res));
        }

        $keywords = DominoPost_SEO_Rank_Tracker::get_keywords(array('limit' => 50));
        $synced   = 0;
        foreach ($keywords as $kw) {
            if (DominoPost_SEO_Rank_Tracker::sync_keyword($kw)) {
                $synced++;
            }
        }

        return rest_ensure_response(array('success' => true, 'synced_count' => $synced));
    }

    public function get_rank_summary($request)
    {
        $all_keywords = DominoPost_SEO_Rank_Tracker::get_keywords(array('limit' => 1000));
        $summary      = DominoPost_SEO_Rank_Tracker::compute_summary_metrics($all_keywords);
        return rest_ensure_response(array('success' => true, 'summary' => $summary));
    }
}
