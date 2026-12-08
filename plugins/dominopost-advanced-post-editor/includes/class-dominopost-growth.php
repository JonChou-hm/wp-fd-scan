<?php
/**
 * DominoPost Growth Insights.
 *
 * Combines Google Search Console, Google Analytics 4 and the site's own posts to answer practical
 * questions: where do my keywords rank, are my posts competing with each other, when should I
 * publish, how engaged are my readers, what do visitors search for on my site, and does publishing
 * more actually help.
 *
 * Uses the connections that already exist (DominoPost_GSC / DominoPost_GA). Read-only.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Growth
{
    const NS          = 'dominopost/v1';
    const BRAND_OPT   = 'dominopost_growth_brand_terms';
    const CACHE_TTL   = HOUR_IN_SECONDS;

    /** @var DominoPost_GSC */
    private $gsc;
    /** @var DominoPost_GA */
    private $ga;

    public function __construct($gsc, $ga)
    {
        $this->gsc = $gsc;
        $this->ga  = $ga;
        add_action('rest_api_init', array($this, 'register_routes'));
        add_action('admin_menu', array($this, 'register_menu'), 16);
    }

    public function register_menu()
    {
        add_submenu_page(
            'dominopost-settings',
            __('Growth Insights', 'dominopost-advanced-post-editor'),
            __('Growth Insights', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-growth',
            array($this, 'render_page')
        );
    }

    public function render_page()
    {
        $react = new DominoPost_Admin_React();
        $react->render_root();
    }

    /* ------------------------------------------------------------------ */
    /* Routes                                                              */
    /* ------------------------------------------------------------------ */

    public function register_routes()
    {
        $admin = function () {
            return current_user_can('manage_options');
        };
        foreach (array('status', 'rankings', 'cannibalization', 'publish-times', 'audience', 'site-search', 'publishing') as $r) {
            register_rest_route(self::NS, '/growth/' . $r, array(
                'methods'             => 'GET',
                'callback'            => array($this, 'rest_' . str_replace('-', '_', $r)),
                'permission_callback' => $admin,
            ));
        }
        register_rest_route(self::NS, '/growth/brand', array(
            'methods' => 'POST', 'callback' => array($this, 'rest_brand'), 'permission_callback' => $admin,
        ));
        register_rest_route(self::NS, '/growth/post-keywords', array(
            'methods' => 'POST', 'callback' => array($this, 'rest_post_keywords'), 'permission_callback' => function () {
                return current_user_can('edit_posts');
            },
        ));
    }

    /* ------------------------------------------------------------------ */
    /* Google plumbing                                                     */
    /* ------------------------------------------------------------------ */

    private function days($request)
    {
        $d = (int) $request->get_param('days');
        return in_array($d, array(7, 28, 90), true) ? $d : 28;
    }

    private function gsc_ready()
    {
        $tokens = get_option('dominopost_gsc_tokens');
        if (!is_array($tokens) || empty($tokens['connected'])) {
            return new WP_Error('not_connected', __('Google Search Console is not connected.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }
        $token = $this->gsc->get_access_token($tokens);
        if (is_wp_error($token)) {
            return new WP_Error('token', $token->get_error_message(), array('status' => 400));
        }
        $site = !empty($tokens['siteUrl']) ? $tokens['siteUrl'] : trailingslashit(get_site_url());
        return array('token' => $token, 'site' => $site);
    }

    private function ga_ready()
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (!is_array($tokens) || empty($tokens['connected'])) {
            return new WP_Error('not_connected', __('Google Analytics is not connected.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }
        if (empty($tokens['propertyId'])) {
            return new WP_Error('no_property', __('Choose a Google Analytics property first.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }
        $token = $this->ga->get_access_token($tokens);
        if (is_wp_error($token)) {
            return new WP_Error('token', $token->get_error_message(), array('status' => 400));
        }
        return array('token' => $token, 'property' => $tokens['propertyId']);
    }

    /** Search Console date window (data is a few days behind). */
    private function gsc_range($days)
    {
        $end   = gmdate('Y-m-d', strtotime('-3 days'));
        $start = gmdate('Y-m-d', strtotime('-' . ($days + 2) . ' days'));
        return array($start, $end);
    }

    /**
     * @return array|WP_Error rows
     */
    private function gsc_query($body)
    {
        $ctx = $this->gsc_ready();
        if (is_wp_error($ctx)) {
            return $ctx;
        }
        $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($ctx['site']) . '/searchAnalytics/query';
        $res = wp_remote_post($url, array(
            'headers' => array('Authorization' => 'Bearer ' . $ctx['token'], 'Content-Type' => 'application/json'),
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ));
        return $this->parse_google($res, 'rows');
    }

    /**
     * @return array|WP_Error rows
     */
    private function ga_report($body)
    {
        $ctx = $this->ga_ready();
        if (is_wp_error($ctx)) {
            return $ctx;
        }
        $url = 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode($ctx['property']) . ':runReport';
        $res = wp_remote_post($url, array(
            'headers' => array('Authorization' => 'Bearer ' . $ctx['token'], 'Content-Type' => 'application/json'),
            'body'    => wp_json_encode($body),
            'timeout' => 30,
        ));
        return $this->parse_google($res, 'rows');
    }

    private function parse_google($res, $key)
    {
        if (is_wp_error($res)) {
            return new WP_Error('google_http', $res->get_error_message(), array('status' => 502));
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode(wp_remote_retrieve_body($res), true);
        if ($code !== 200) {
            $msg = is_array($data) && isset($data['error']['message']) ? $data['error']['message'] : sprintf(__('Google returned an error (%d).', 'dominopost-advanced-post-editor'), $code);
            return new WP_Error('google_api', $msg, array('status' => 502));
        }
        return isset($data[$key]) && is_array($data[$key]) ? $data[$key] : array();
    }

    /** Cache expensive reports for an hour. */
    private function remember($key, $callback)
    {
        $cache_key = 'dp_growth_' . md5($key);
        $hit       = get_transient($cache_key);
        if (is_array($hit)) {
            $hit['cached'] = true;
            return $hit;
        }
        $out = call_user_func($callback);
        if (is_array($out)) {
            set_transient($cache_key, $out, self::CACHE_TTL);
        }
        return $out;
    }

    private function respond($result)
    {
        if (is_wp_error($result)) {
            return $result;
        }
        return rest_ensure_response($result);
    }

    /* ------------------------------------------------------------------ */
    /* Status + brand terms                                                */
    /* ------------------------------------------------------------------ */

    public function brand_terms()
    {
        $saved = get_option(self::BRAND_OPT, null);
        if (is_string($saved)) {
            return array_values(array_filter(array_map('trim', explode(',', function_exists('mb_strtolower') ? mb_strtolower($saved, 'UTF-8') : strtolower($saved)))));
        }
        $host  = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $label = preg_replace('/^www\./', '', $host);
        $label = explode('.', $label)[0];
        $terms = array_filter(array(strtolower(get_bloginfo('name')), strtolower($label)));
        return array_values(array_unique($terms));
    }

    public function rest_status()
    {
        $gsc = get_option('dominopost_gsc_tokens');
        $ga  = get_option('dominopost_ga_tokens');
        return rest_ensure_response(array(
            'gsc'        => array('connected' => is_array($gsc) && !empty($gsc['connected']), 'site' => is_array($gsc) && !empty($gsc['siteUrl']) ? $gsc['siteUrl'] : ''),
            'ga'         => array('connected' => is_array($ga) && !empty($ga['connected']), 'property' => is_array($ga) && !empty($ga['propertyId']) ? $ga['propertyId'] : ''),
            'brandTerms' => $this->brand_terms(),
        ));
    }

    public function rest_brand($request)
    {
        $p     = $request->get_json_params();
        $terms = isset($p['terms']) ? DominoPost_SEO::clean_line($p['terms']) : '';
        update_option(self::BRAND_OPT, $terms, false);
        // Brand split depends on the terms, so drop cached rankings.
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_dp\_growth\_%' OR option_name LIKE '\_transient\_timeout\_dp\_growth\_%'");
        return rest_ensure_response(array('brandTerms' => $this->brand_terms()));
    }

    /* ------------------------------------------------------------------ */
    /* 1. Where do my keywords rank?                                       */
    /* ------------------------------------------------------------------ */

    public function rest_rankings($request)
    {
        $days  = $this->days($request);
        $terms = $this->brand_terms();
        return $this->respond($this->remember('rankings' . $days . implode(',', $terms), function () use ($days, $terms) {
            list($start, $end) = $this->gsc_range($days);
            $rows = $this->gsc_query(array('startDate' => $start, 'endDate' => $end, 'dimensions' => array('query'), 'rowLimit' => 5000));
            if (is_wp_error($rows)) {
                return $rows;
            }

            $buckets = array(
                array('label' => 'Top 3', 'min' => 1, 'max' => 3.5),
                array('label' => 'Positions 4–10', 'min' => 3.5, 'max' => 10.5),
                array('label' => 'Page 2 (11–20)', 'min' => 10.5, 'max' => 20.5),
                array('label' => 'Beyond page 2', 'min' => 20.5, 'max' => 1000),
            );
            foreach ($buckets as &$b) {
                $b['queries'] = $b['clicks'] = $b['impressions'] = 0;
            }
            unset($b);
            $brand = array('queries' => 0, 'clicks' => 0, 'impressions' => 0);
            $non   = array('queries' => 0, 'clicks' => 0, 'impressions' => 0);
            $clicks = $impr = 0;
            $pos_sum = 0;

            foreach ($rows as $r) {
                $q   = isset($r['keys'][0]) ? (function_exists('mb_strtolower') ? mb_strtolower($r['keys'][0], 'UTF-8') : strtolower($r['keys'][0])) : '';
                $pos = (float) $r['position'];
                $c   = (int) $r['clicks'];
                $i   = (int) $r['impressions'];
                $clicks += $c;
                $impr   += $i;
                $pos_sum += $pos * $i;
                foreach ($buckets as &$b) {
                    if ($pos >= $b['min'] && $pos < $b['max']) {
                        $b['queries']++;
                        $b['clicks'] += $c;
                        $b['impressions'] += $i;
                        break;
                    }
                }
                unset($b);
                $is_brand = false;
                foreach ($terms as $t) {
                    if ($t !== '' && strpos($q, $t) !== false) {
                        $is_brand = true;
                        break;
                    }
                }
                if ($is_brand) {
                    $brand['queries']++; $brand['clicks'] += $c; $brand['impressions'] += $i;
                } else {
                    $non['queries']++; $non['clicks'] += $c; $non['impressions'] += $i;
                }
            }

            return array(
                'days'         => $days,
                'range'        => array($start, $end),
                'queries'      => count($rows),
                'clicks'       => $clicks,
                'impressions'  => $impr,
                'avg_position' => $impr ? round($pos_sum / $impr, 1) : null,
                'buckets'      => $buckets,
                'brand'        => array('terms' => $terms, 'branded' => $brand, 'non_branded' => $non),
                'capped'       => count($rows) >= 5000,
            );
        }));
    }

    /* ------------------------------------------------------------------ */
    /* 2. Are my posts competing with each other?                          */
    /* ------------------------------------------------------------------ */

    public function rest_cannibalization($request)
    {
        $days = max(28, $this->days($request));
        return $this->respond($this->remember('cannibal_v2_' . $days, function () use ($days) {
            list($start, $end) = $this->gsc_range($days);
            $rows = $this->gsc_query(array('startDate' => $start, 'endDate' => $end, 'dimensions' => array('query', 'page'), 'rowLimit' => 10000));
            if (is_wp_error($rows)) {
                return $rows;
            }
            return $this->analyze_cannibalization($rows, $days);
        }));
    }

    /**
     * Group Search Console (query, page) rows by canonical page/post before detecting
     * keyword cannibalization so URL variants (#anchors, ?utm_*, http/https, www, AMP,
     * trailing slashes) of a single WordPress post merge into one entry.
     *
     * @param array $rows Raw Search Console rows with ['keys' => [query, page], ...].
     * @param int   $days Reporting window in days.
     * @return array
     */
    public function analyze_cannibalization($rows, $days = 28)
    {
        $by         = array();
        $page_cache = array();

        foreach ((array) $rows as $r) {
            if (empty($r['keys'][0]) || empty($r['keys'][1])) {
                continue;
            }
            $q    = (string) $r['keys'][0];
            $impr = isset($r['impressions']) ? (int) $r['impressions'] : 0;
            $clk  = isset($r['clicks']) ? (int) $r['clicks'] : 0;
            $pos  = isset($r['position']) ? (float) $r['position'] : 0.0;

            $resolved = $this->resolve_cannibalization_page($r['keys'][1], $page_cache);
            $pkey     = $resolved['key'];

            $by[$q]['total']  = ($by[$q]['total'] ?? 0) + $impr;
            $by[$q]['clicks'] = ($by[$q]['clicks'] ?? 0) + $clk;

            if (!isset($by[$q]['pages'][$pkey])) {
                $by[$q]['pages'][$pkey] = array(
                    'url'         => $resolved['url'],
                    'post_id'     => $resolved['post_id'],
                    'title'       => $resolved['title'],
                    'edit'        => $resolved['edit'],
                    'impressions' => 0,
                    'clicks'      => 0,
                    'pos_sum'     => 0.0,
                    'raw_pos_sum' => 0.0,
                    'raw_count'   => 0,
                );
            }
            $by[$q]['pages'][$pkey]['impressions'] += $impr;
            $by[$q]['pages'][$pkey]['clicks']      += $clk;
            $by[$q]['pages'][$pkey]['pos_sum']     += $pos * $impr;
            $by[$q]['pages'][$pkey]['raw_pos_sum'] += $pos;
            $by[$q]['pages'][$pkey]['raw_count']   += 1;
        }

        $issues = array();
        foreach ($by as $q => $info) {
            if ($info['total'] < 30) {
                continue;
            }
            $pages = array();
            foreach ($info['pages'] as $p) {
                if ($p['impressions'] < 10 || $p['impressions'] < $info['total'] * 0.1) {
                    continue;
                }
                $avg_pos = $p['impressions'] > 0
                    ? round($p['pos_sum'] / $p['impressions'], 1)
                    : ($p['raw_count'] > 0 ? round($p['raw_pos_sum'] / $p['raw_count'], 1) : 0.0);
                $pages[] = array(
                    'url'         => $p['url'],
                    'post_id'     => $p['post_id'],
                    'title'       => $p['title'],
                    'edit'        => $p['edit'],
                    'impressions' => $p['impressions'],
                    'clicks'      => $p['clicks'],
                    'position'    => $avg_pos,
                );
            }
            if (count($pages) < 2) {
                continue;
            }
            usort($pages, function ($a, $b) {
                return $b['impressions'] <=> $a['impressions'];
            });
            $issues[] = array(
                'query'       => $q,
                'impressions' => $info['total'],
                'clicks'      => $info['clicks'],
                'pages'       => array_slice($pages, 0, 4),
            );
        }
        usort($issues, function ($a, $b) {
            return $b['impressions'] <=> $a['impressions'];
        });
        $issues = array_slice($issues, 0, 25);

        return array('days' => $days, 'issues' => $issues, 'checked' => count($by));
    }

    /**
     * Resolve a GSC page URL to a canonical identity key ('post:<id>' or 'url:<canonical>')
     * and memoized post metadata.
     */
    private function resolve_cannibalization_page($raw_url, &$cache)
    {
        $norm = $this->normalize_gsc_url($raw_url);
        if (isset($cache[$norm])) {
            return $cache[$norm];
        }

        $pid = $norm !== '' ? (int) url_to_postid($norm) : 0;
        if (!$pid) {
            $aligned = $this->align_url_to_home(explode('#', trim((string) $raw_url), 2)[0]);
            if ($aligned !== '' && $aligned !== $norm) {
                $pid = (int) url_to_postid($aligned);
            }
        }

        if ($pid > 0) {
            $permalink = function_exists('get_permalink') ? get_permalink($pid) : '';
            $title     = html_entity_decode(wp_strip_all_tags(get_the_title($pid)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $url       = $permalink ? $permalink : $norm;
            $resolved  = array(
                'key'     => 'post:' . $pid,
                'post_id' => $pid,
                'url'     => $url,
                'title'   => $title !== '' ? $title : $url,
                'edit'    => get_edit_post_link($pid, 'raw'),
            );
        } else {
            $resolved = array(
                'key'     => 'url:' . $this->canonical_url_key($norm),
                'post_id' => 0,
                'url'     => $norm !== '' ? $norm : (string) $raw_url,
                'title'   => $norm !== '' ? $norm : (string) $raw_url,
                'edit'    => '',
            );
        }

        $cache[$norm] = $resolved;
        return $resolved;
    }

    /**
     * Normalize a GSC URL: remove fragments, align local host/scheme with home_url(),
     * collapse /amp endpoints, trim trailing slashes, and drop tracking query parameters.
     */
    public function normalize_gsc_url($raw_url)
    {
        $raw_url = trim((string) $raw_url);
        if ($raw_url === '') {
            return '';
        }

        $no_frag = explode('#', $raw_url, 2)[0];
        $parts   = wp_parse_url($no_frag);
        if (!is_array($parts) || empty($parts['host'])) {
            $clean = rtrim($no_frag, '/');
            return $clean !== '' ? $clean : '/';
        }

        $home      = wp_parse_url(home_url('/'));
        $home_host = is_array($home) && !empty($home['host']) ? strtolower($home['host']) : '';
        $home_sch  = is_array($home) && !empty($home['scheme']) ? strtolower($home['scheme']) : 'https';
        $home_port = is_array($home) && !empty($home['port']) ? ':' . (int) $home['port'] : '';

        $url_host  = strtolower($parts['host']);
        $url_sch   = !empty($parts['scheme']) ? strtolower($parts['scheme']) : $home_sch;
        $url_port  = isset($parts['port']) ? ':' . (int) $parts['port'] : '';

        $is_local_host = ($home_host !== '' && preg_replace('/^www\./i', '', $url_host) === preg_replace('/^www\./i', '', $home_host));
        $scheme        = $is_local_host ? $home_sch : $url_sch;
        $host          = $is_local_host ? $home_host : $url_host;
        $port          = $is_local_host && $home_port !== '' ? $home_port : $url_port;

        $path = isset($parts['path']) ? $parts['path'] : '/';
        $path = preg_replace('#/amp/?$#i', '/', $path);
        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
            if ($path === '') {
                $path = '/';
            }
        }

        $query_str = '';
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $q_params);
            if (is_array($q_params) && !empty($q_params)) {
                $noise_exact = array(
                    'fbclid', 'gclid', 'dclid', 'gbraid', 'wbraid', 'msclkid',
                    'mc_cid', 'mc_eid', 'srsltid', '_gl', '_ga', 'yclid', 'wickedid',
                    'igshid', 'mkt_tok', 'ref', 'amp', 'noamp', 'replytocom',
                    'share', 'nb', 'print', 'preview', 'customize_changeset_uuid',
                );
                foreach ($q_params as $k => $v) {
                    $lk = strtolower((string) $k);
                    if (strpos($lk, 'utm_') === 0 || strpos($lk, 'hsa_') === 0 || in_array($lk, $noise_exact, true)) {
                        unset($q_params[$k]);
                    }
                }
                if (!empty($q_params)) {
                    ksort($q_params);
                    $query_str = '?' . http_build_query($q_params);
                }
            }
        }

        return $scheme . '://' . $host . $port . $path . $query_str;
    }

    private function align_url_to_home($url)
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return $url;
        }
        $home = wp_parse_url(home_url('/'));
        if (!is_array($home) || empty($home['host'])) {
            return $url;
        }
        $url_host  = strtolower($parts['host']);
        $home_host = strtolower($home['host']);
        if (preg_replace('/^www\./i', '', $url_host) !== preg_replace('/^www\./i', '', $home_host)) {
            return $url;
        }
        $scheme = !empty($home['scheme']) ? strtolower($home['scheme']) : 'https';
        $port   = !empty($home['port']) ? ':' . (int) $home['port'] : (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $path   = isset($parts['path']) ? $parts['path'] : '/';
        $query  = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        return $scheme . '://' . $home_host . $port . $path . $query;
    }

    private function canonical_url_key($norm_url)
    {
        $parts = wp_parse_url($norm_url);
        if (!is_array($parts) || empty($parts['host'])) {
            $lower = function_exists('mb_strtolower') ? mb_strtolower((string) $norm_url, 'UTF-8') : strtolower((string) $norm_url);
            return rawurldecode($lower);
        }
        $host  = preg_replace('/^www\./i', '', strtolower($parts['host']));
        $port  = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path  = isset($parts['path']) ? rawurldecode($parts['path']) : '/';
        $path  = function_exists('mb_strtolower') ? mb_strtolower($path, 'UTF-8') : strtolower($path);
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
        return $host . $port . $path . $query;
    }

    /* ------------------------------------------------------------------ */
    /* 3. When should I publish?                                           */
    /* ------------------------------------------------------------------ */

    public function rest_publish_times($request)
    {
        $days = max(28, $this->days($request));
        return $this->respond($this->remember('times' . $days, function () use ($days) {
            $rows = $this->ga_report(array(
                'dateRanges' => array(array('startDate' => $days . 'daysAgo', 'endDate' => 'yesterday')),
                'dimensions' => array(array('name' => 'dayOfWeek'), array('name' => 'hour')),
                'metrics'    => array(array('name' => 'sessions')),
                'limit'      => 200,
            ));
            if (is_wp_error($rows)) {
                return $rows;
            }
            $matrix = array_fill(0, 7, array_fill(0, 24, 0));
            $total  = 0;
            foreach ($rows as $r) {
                $d = (int) $r['dimensionValues'][0]['value'];
                $h = (int) $r['dimensionValues'][1]['value'];
                $v = (int) $r['metricValues'][0]['value'];
                if ($d >= 0 && $d <= 6 && $h >= 0 && $h <= 23) {
                    $matrix[$d][$h] = $v;
                    $total += $v;
                }
            }
            $slots = array();
            foreach ($matrix as $d => $hours) {
                foreach ($hours as $h => $v) {
                    $slots[] = array('day' => $d, 'hour' => $h, 'sessions' => $v);
                }
            }
            usort($slots, function ($a, $b) { return $b['sessions'] <=> $a['sessions']; });

            $by_day = array();
            foreach ($matrix as $d => $hours) {
                $by_day[$d] = array_sum($hours);
            }
            arsort($by_day);

            return array('days' => $days, 'matrix' => $matrix, 'total' => $total, 'top' => array_slice($slots, 0, 3), 'best_day' => (int) array_key_first($by_day), 'by_day' => $by_day);
        }));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Are readers engaged?                                             */
    /* ------------------------------------------------------------------ */

    public function rest_audience($request)
    {
        $days = $this->days($request);
        return $this->respond($this->remember('audience' . $days, function () use ($days) {
            $range = array(array('startDate' => $days . 'daysAgo', 'endDate' => 'yesterday'));

            $totals = $this->ga_report(array(
                'dateRanges' => $range,
                'metrics'    => array(array('name' => 'activeUsers'), array('name' => 'sessions'), array('name' => 'engagementRate'), array('name' => 'averageSessionDuration'), array('name' => 'bounceRate'), array('name' => 'screenPageViews')),
            ));
            if (is_wp_error($totals)) {
                return $totals;
            }
            $nvr = $this->ga_report(array(
                'dateRanges' => $range,
                'dimensions' => array(array('name' => 'newVsReturning')),
                'metrics'    => array(array('name' => 'activeUsers'), array('name' => 'sessions'), array('name' => 'engagementRate'), array('name' => 'averageSessionDuration')),
            ));
            if (is_wp_error($nvr)) {
                return $nvr;
            }
            $channels = $this->ga_report(array(
                'dateRanges' => $range,
                'dimensions' => array(array('name' => 'sessionDefaultChannelGroup')),
                'metrics'    => array(array('name' => 'sessions'), array('name' => 'activeUsers'), array('name' => 'engagementRate'), array('name' => 'averageSessionDuration')),
                'orderBys'   => array(array('metric' => array('metricName' => 'sessions'), 'desc' => true)),
                'limit'      => 10,
            ));
            if (is_wp_error($channels)) {
                return $channels;
            }

            $t = isset($totals[0]['metricValues']) ? $totals[0]['metricValues'] : array();
            $m = function ($i) use ($t) { return isset($t[$i]['value']) ? (float) $t[$i]['value'] : 0; };

            $segments = array();
            foreach ($nvr as $r) {
                $segments[] = array(
                    'type' => $r['dimensionValues'][0]['value'],
                    'users' => (int) $r['metricValues'][0]['value'], 'sessions' => (int) $r['metricValues'][1]['value'],
                    'engagement_rate' => (float) $r['metricValues'][2]['value'], 'avg_duration' => (float) $r['metricValues'][3]['value'],
                );
            }
            $chan = array();
            foreach ($channels as $r) {
                $chan[] = array(
                    'channel' => $r['dimensionValues'][0]['value'],
                    'sessions' => (int) $r['metricValues'][0]['value'], 'users' => (int) $r['metricValues'][1]['value'],
                    'engagement_rate' => (float) $r['metricValues'][2]['value'], 'avg_duration' => (float) $r['metricValues'][3]['value'],
                );
            }

            return array(
                'days' => $days,
                'totals' => array(
                    'users' => (int) $m(0), 'sessions' => (int) $m(1), 'engagement_rate' => $m(2), 'avg_duration' => $m(3),
                    'bounce_rate' => $m(4), 'pageviews' => (int) $m(5), 'pages_per_session' => $m(1) ? round($m(5) / $m(1), 2) : 0,
                ),
                'segments' => $segments,
                'channels' => $chan,
            );
        }));
    }

    /* ------------------------------------------------------------------ */
    /* 5. What do visitors search for on my site?                          */
    /* ------------------------------------------------------------------ */

    public function rest_site_search($request)
    {
        $days = max(28, $this->days($request));
        return $this->respond($this->remember('sitesearch' . $days, function () use ($days) {
            $rows = $this->ga_report(array(
                'dateRanges' => array(array('startDate' => $days . 'daysAgo', 'endDate' => 'yesterday')),
                'dimensions' => array(array('name' => 'searchTerm')),
                'metrics'    => array(array('name' => 'eventCount')),
                'orderBys'   => array(array('metric' => array('metricName' => 'eventCount'), 'desc' => true)),
                'limit'      => 60,
            ));
            if (is_wp_error($rows)) {
                return $rows;
            }
            $titles = DominoPost_Keyword_Research::site_titles();
            $terms  = array();
            foreach ($rows as $r) {
                $term = trim($r['dimensionValues'][0]['value']);
                if ($term === '' || $term === '(not set)') {
                    continue;
                }
                $lower = function_exists('mb_strtolower') ? mb_strtolower($term, 'UTF-8') : strtolower($term);
                $terms[] = array('term' => $term, 'searches' => (int) $r['metricValues'][0]['value'], 'covered' => DominoPost_Keyword_Research::coverage($lower, $titles));
            }
            return array('days' => $days, 'terms' => $terms);
        }));
    }

    /* ------------------------------------------------------------------ */
    /* 6. Does publishing more help?                                       */
    /* ------------------------------------------------------------------ */

    public function rest_publishing($request)
    {
        $weeks = 12;
        return $this->respond($this->remember('publishing' . $weeks, function () use ($weeks) {
            $start_ts = strtotime('monday this week -' . ($weeks - 1) . ' weeks');
            $end      = gmdate('Y-m-d', strtotime('-3 days'));
            $start    = gmdate('Y-m-d', $start_ts);

            $rows = $this->gsc_query(array('startDate' => $start, 'endDate' => $end, 'dimensions' => array('date'), 'rowLimit' => 200));
            if (is_wp_error($rows)) {
                return $rows;
            }

            $series = array();
            for ($i = 0; $i < $weeks; $i++) {
                $wk = gmdate('Y-m-d', strtotime('+' . $i . ' weeks', $start_ts));
                $series[$wk] = array('week' => $wk, 'posts' => 0, 'clicks' => 0, 'impressions' => 0);
            }
            $week_of = function ($date) {
                return gmdate('Y-m-d', strtotime('monday this week', strtotime($date)));
            };
            foreach ($rows as $r) {
                $wk = $week_of($r['keys'][0]);
                if (isset($series[$wk])) {
                    $series[$wk]['clicks'] += (int) $r['clicks'];
                    $series[$wk]['impressions'] += (int) $r['impressions'];
                }
            }
            $posts = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'date_query' => array(array('after' => $start)), 'numberposts' => 1000, 'fields' => 'ids', 'orderby' => 'date'));
            foreach ($posts as $pid) {
                $wk = $week_of(get_post_time('Y-m-d', true, $pid));
                if (isset($series[$wk])) {
                    $series[$wk]['posts']++;
                }
            }

            $with = $without = array();
            // The most recent (incomplete) week is left out of the comparison.
            $list = array_values($series);
            foreach (array_slice($list, 0, -1) as $w) {
                if ($w['posts'] > 0) { $with[] = $w['clicks']; } else { $without[] = $w['clicks']; }
            }
            $avg = function ($a) { return $a ? round(array_sum($a) / count($a), 1) : null; };

            return array(
                'weeks' => $list,
                'total_posts' => count($posts),
                'avg_clicks_with_posts' => $avg($with),
                'avg_clicks_without_posts' => $avg($without),
                'weeks_with_posts' => count($with),
                'weeks_without_posts' => count($without),
            );
        }));
    }

    /* ------------------------------------------------------------------ */
    /* Editor: which keywords does this post already rank for?             */
    /* ------------------------------------------------------------------ */

    public function rest_post_keywords($request)
    {
        $p  = $request->get_json_params();
        $id = isset($p['post_id']) ? (int) $p['post_id'] : 0;
        $post = $id ? get_post($id) : null;
        if (!$post || !current_user_can('edit_post', $id)) {
            return new WP_Error('dp_forbidden', __('You cannot view this item.', 'dominopost-advanced-post-editor'), array('status' => 403));
        }
        if ($post->post_status !== 'publish') {
            return new WP_Error('dp_not_published', __('Publish the post first — Google only has data for live pages.', 'dominopost-advanced-post-editor'), array('status' => 400));
        }

        $url = get_permalink($post);
        return $this->respond($this->remember('postkw' . $url, function () use ($url) {
            list($start, $end) = $this->gsc_range(90);
            $base = array('startDate' => $start, 'endDate' => $end, 'dimensions' => array('query'), 'rowLimit' => 25);

            $rows = $this->gsc_query($base + array('dimensionFilterGroups' => array(array('filters' => array(array('dimension' => 'page', 'operator' => 'equals', 'expression' => $url))))));
            if (!is_wp_error($rows) && !$rows) {
                // Fall back to the path (covers trailing-slash / protocol differences).
                $path = (string) wp_parse_url($url, PHP_URL_PATH);
                if ($path !== '' && $path !== '/') {
                    $rows = $this->gsc_query($base + array('dimensionFilterGroups' => array(array('filters' => array(array('dimension' => 'page', 'operator' => 'contains', 'expression' => $path))))));
                }
            }
            if (is_wp_error($rows)) {
                return $rows;
            }
            $out = array();
            foreach ($rows as $r) {
                $out[] = array('query' => $r['keys'][0], 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'ctr' => round((float) $r['ctr'] * 100, 1), 'position' => round((float) $r['position'], 1));
            }
            usort($out, function ($a, $b) { return $b['impressions'] <=> $a['impressions']; });
            return array('url' => $url, 'rows' => $out);
        }));
    }
}
