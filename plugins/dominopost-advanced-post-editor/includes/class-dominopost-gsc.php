<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_GSC
{
    private $proxy_url = 'https://dominopress.com/google/auth';


    private $namespace = 'dominopost/v1';

    public function __construct()
    {
        add_action('admin_init', array($this, 'handle_auth_callback'));
        add_action('wp_ajax_dp_get_gsc_data', array($this, 'ajax_get_gsc_data'));
        add_action('wp_ajax_dp_get_gsc_comparison', array($this, 'ajax_get_gsc_comparison'));
        add_action('wp_ajax_dp_disconnect_gsc', array($this, 'ajax_disconnect_gsc'));
        add_action('wp_ajax_dp_save_gsc_verification', array($this, 'ajax_save_verification_code'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('admin_menu', array($this, 'add_gsc_menu'), 15);
        add_action('wp_head', array($this, 'output_gsc_verification_tag'), 1);
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes()
    {
        register_rest_route($this->namespace, '/gsc/seo-analytics-merged', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_seo_analytics_merged'),
            'permission_callback' => array($this, 'check_permissions'),
        ));
    }

    /**
     * Check user permissions
     */
    public function check_permissions()
    {
        return current_user_can('manage_options');
    }

    /**
     * Add GSC submenu
     */
    public function add_gsc_menu()
    {
        add_submenu_page(
            'dominopost-settings',
            __('Google Search Console', 'dominopost-advanced-post-editor'),
            __('SEO Analytics', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-gsc-analytics',
            array($this, 'render_gsc_page')
        );
    }

    public function render_gsc_page()
    {
        $react_admin = new DominoPost_Admin_React();
        $react_admin->render_root();
    }
    public function ajax_disconnect_gsc()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        delete_option('dominopost_gsc_tokens');
        wp_send_json_success();
    }

    /**
     * AJAX handler to save Google site verification code directly
     */
    public function ajax_save_verification_code()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $code = isset($_POST['verification_code']) ? trim($_POST['verification_code']) : '';
        if (preg_match('/content=["\']([^"\']+)["\']/i', $code, $matches)) {
            $code = $matches[1];
        }
        $clean_code = sanitize_text_field(strip_tags($code));

        $general = get_option('dominopost_general_options', array());
        $general['gsc_verification_code'] = $clean_code;
        update_option('dominopost_general_options', $general);

        wp_send_json_success(array(
            'code' => $clean_code,
            'message' => __('Google verification code saved successfully.', 'dominopost-advanced-post-editor')
        ));
    }

    /**
     * Output Google Search Console & Webmaster verification meta tags in head
     */
    public function output_gsc_verification_tag()
    {
        $general = get_option('dominopost_general_options', array());
        
        $engines = array(
            'google-site-verification' => isset($general['gsc_verification_code']) ? $general['gsc_verification_code'] : '',
            'msvalidate.01'             => isset($general['bing_verification_code']) ? $general['bing_verification_code'] : '',
            'p:domain_verify'           => isset($general['pinterest_verification_code']) ? $general['pinterest_verification_code'] : '',
            'yandex-verification'       => isset($general['yandex_verification_code']) ? $general['yandex_verification_code'] : '',
            'baidu-site-verification'   => isset($general['baidu_verification_code']) ? $general['baidu_verification_code'] : '',
        );

        $output_lines = array();
        foreach ($engines as $name => $code) {
            $code = trim($code);
            if (!empty($code)) {
                if (preg_match('/content=["\']([^"\']+)["\']/i', $code, $matches)) {
                    $code = $matches[1];
                }
                $clean_code = esc_attr(strip_tags($code));
                if (!empty($clean_code)) {
                    $output_lines[] = '<meta name="' . esc_attr($name) . '" content="' . $clean_code . '" />';
                }
            }
        }

        if (!empty($output_lines)) {
            echo "\n<!-- DominoPost Webmaster Verification -->\n";
            foreach ($output_lines as $line) {
                echo $line . "\n";
            }
            echo "<!-- /DominoPost Webmaster Verification -->\n\n";
        }
    }

    /**
     * Get the connection URL pointing to the proxy
     */
    public function get_connect_url()
    {
        $site_url = get_site_url();
        $return_url = admin_url('admin.php?page=dominopost-gsc-analytics'); // Redirect back to GSC page

        return add_query_arg(array(
            'site_url' => urlencode($site_url),
            'return_url' => urlencode($return_url),
        ), $this->proxy_url);
    }

    /**
     * Handle tokens sent back from the proxy server
     */
    public function handle_auth_callback()
    {
        if (!isset($_GET['gsc_connected']) || !current_user_can('manage_options')) {
            return;
        }

        $access_token = isset($_GET['gsc_access_token']) ? sanitize_text_field($_GET['gsc_access_token']) : '';
        $refresh_token = isset($_GET['gsc_refresh_token']) ? sanitize_text_field($_GET['gsc_refresh_token']) : '';
        $expires_in = isset($_GET['gsc_expires_in']) ? intval($_GET['gsc_expires_in']) : 0;

        if ($access_token) {
            // Verify if the site exists in this GSC account
            $sites_response = wp_remote_get("https://www.googleapis.com/webmasters/v3/sites", array(
                'headers' => array('Authorization' => 'Bearer ' . $access_token),
                'timeout' => 15
            ));

            $redirect_args = array('gsc_connected', 'gsc_access_token', 'gsc_refresh_token', 'gsc_expires_in');

            if (!is_wp_error($sites_response) && wp_remote_retrieve_response_code($sites_response) === 200) {
                $sites_body = json_decode(wp_remote_retrieve_body($sites_response), true);

                $host = parse_url(get_site_url(), PHP_URL_HOST);
                $url_prefix = trailingslashit(get_site_url());
                $domain_property = "sc-domain:" . $host;
                $matched_site_url = null;
                $is_new_property = false;

                if (!empty($sites_body['siteEntry'])) {
                    foreach ($sites_body['siteEntry'] as $site) {
                        $siteUrl = $site['siteUrl'];
                        if ($siteUrl === $url_prefix || $siteUrl === $domain_property || strpos($siteUrl, $host) !== false) {
                            $matched_site_url = $siteUrl;
                            break;
                        }
                    }
                }

                // If property not found in account, automatically attempt to create/add the URL-prefix property
                if (!$matched_site_url) {
                    $create_url = "https://www.googleapis.com/webmasters/v3/sites/" . urlencode($url_prefix);
                    $create_response = wp_remote_request($create_url, array(
                        'method'  => 'PUT',
                        'headers' => array(
                            'Authorization'  => 'Bearer ' . $access_token,
                            'Content-Length' => '0',
                        ),
                        'timeout' => 15
                    ));

                    $resp_code = (!is_wp_error($create_response)) ? wp_remote_retrieve_response_code($create_response) : 0;
                    if ($resp_code === 204 || $resp_code === 200) {
                        $matched_site_url = $url_prefix;
                        $is_new_property = true;
                    }
                }

                if ($matched_site_url) {
                    $existing_tokens = get_option('dominopost_gsc_tokens', array());
                    $connected_at = (!empty($existing_tokens['connected_at']) && empty($is_new_property)) 
                        ? intval($existing_tokens['connected_at']) 
                        : time();

                    $options = array(
                        'access_token'    => $access_token,
                        'refresh_token'   => $refresh_token,
                        'expires_at'      => time() + $expires_in,
                        'connected'       => true,
                        'siteUrl'         => $matched_site_url,
                        'connected_at'    => $connected_at,
                        'is_new_property' => $is_new_property,
                    );
                    update_option('dominopost_gsc_tokens', $options);
                } else {
                    // Site not found in account and auto-creation was not permitted
                    wp_redirect(add_query_arg('gsc_error', 'not_found', remove_query_arg($redirect_args)));
                    exit;
                }
            } else {
                // Verification request failed, but tokens might be valid, just reject for safety or log it.
                wp_redirect(add_query_arg('gsc_error', 'api_error', remove_query_arg($redirect_args)));
                exit;
            }

            // Clean up URL to avoid repeated processing
            wp_redirect(remove_query_arg($redirect_args));
            exit;
        }
    }

    /**
     * Fetch search analytics data from Google.
     *
     * @param string $start_date Start date Y-m-d.
     * @param string $end_date   End date Y-m-d.
     * @param array  $args       Optional override arguments (falls back to $_POST for AJAX compatibility).
     */
    public function fetch_search_analytics($start_date = '', $end_date = '', $args = array())
    {
        $src = !empty($args) && is_array($args) ? $args : $_POST;

        $tokens = get_option('dominopost_gsc_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_Error('not_connected', 'GSC not connected');
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return $access_token;
        }

        $site_url = !empty($tokens['siteUrl']) ? $tokens['siteUrl'] : trailingslashit(get_site_url());

        if (!$start_date) {
            $start_date = date('Y-m-d', strtotime("-30 days"));
        }
        if (!$end_date) {
            $end_date = date('Y-m-d', strtotime('-1 days'));
        }

        $row_limit = isset($src['rowLimit']) ? intval($src['rowLimit']) : 1000;
        $smart_filter = isset($src['smartFilter']) ? sanitize_text_field($src['smartFilter']) : '';

        // If smart filtering, fetch a larger batch once to ensure we have enough candidates
        if (!empty($smart_filter)) {
            $row_limit = 5000;
        }

        $body = array(
            'startDate' => $start_date,
            'endDate' => $end_date,
            'rowLimit' => $row_limit,
            'startRow' => !empty($smart_filter) ? 0 : (isset($src['startRow']) ? intval($src['startRow']) : 0),
        );

        // Add dimensions and filters if requested
        $client_dimensions = isset($src['dimensions']) ? sanitize_text_field($src['dimensions']) : '';
        $allowed_dimensions = array('query', 'page', 'country', 'device');

        if (in_array($client_dimensions, $allowed_dimensions)) {
            $body['dimensions'] = array($client_dimensions);

            $filters = array();

            // Backend search support
            $search = isset($src['search']) ? sanitize_text_field($src['search']) : '';
            if (!empty($search)) {
                $filters[] = array(
                    'dimension' => $client_dimensions,
                    'operator' => 'contains',
                    'expression' => $search
                );
            }

            // Advanced filters (applied by Google, so they are fast and exact)
            $adv_device = isset($src['device']) ? strtoupper(sanitize_text_field(wp_unslash($src['device']))) : '';
            if (in_array($adv_device, array('DESKTOP', 'MOBILE', 'TABLET'), true)) {
                $filters[] = array('dimension' => 'device', 'operator' => 'equals', 'expression' => $adv_device);
            }
            $adv_country = isset($src['country']) ? strtolower(sanitize_text_field(wp_unslash($src['country']))) : '';
            if (preg_match('/^[a-z]{3}$/', $adv_country)) {
                $filters[] = array('dimension' => 'country', 'operator' => 'equals', 'expression' => $adv_country);
            }
            foreach (array('include' => 'contains', 'exclude' => 'notContains') as $adv_key => $adv_op) {
                $adv_raw = isset($src[$adv_key]) ? sanitize_text_field(wp_unslash($src[$adv_key])) : '';
                foreach (array_slice(array_filter(array_map('trim', explode(',', $adv_raw))), 0, 5) as $adv_term) {
                    $filters[] = array('dimension' => $client_dimensions, 'operator' => $adv_op, 'expression' => $adv_term);
                }
            }

            // Filter keywords by specific page URL
            $page_filter = isset($src['pageFilter']) ? sanitize_text_field($src['pageFilter']) : '';
            if (!empty($page_filter)) {
                $filters[] = array(
                    'dimension' => 'page',
                    'operator' => 'equals',
                    'expression' => $page_filter
                );
            }



            if (!empty($filters)) {
                $body['dimensionFilterGroups'] = array(
                    array('filters' => $filters)
                );
            }
        }

        $api_url = "https://www.googleapis.com/webmasters/v3/sites/" . urlencode($site_url) . "/searchAnalytics/query";

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($body),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            error_log('GSC Fetch Error: ' . $response->get_error_message());
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            // If GSC returns 400, retry with a safer end date (3 days ago) in case data is delayed
            $safe_fallback_end = date('Y-m-d', strtotime('-3 days'));
            if ($code === 400 && $start_date < $safe_fallback_end) {
                $retry_body = $body;
                $retry_req_body = array(
                    'startDate' => $start_date,
                    'endDate' => $safe_fallback_end,
                    'rowLimit' => $row_limit,
                    'startRow' => !empty($smart_filter) ? 0 : (isset($src['startRow']) ? intval($src['startRow']) : 0),
                );
                if (in_array($client_dimensions, $allowed_dimensions)) {
                    $retry_req_body['dimensions'] = array($client_dimensions);
                    if (!empty($filters)) {
                        $retry_req_body['dimensionFilterGroups'] = array(array('filters' => $filters));
                    }
                }
                $retry_resp = wp_remote_post($api_url, array(
                    'headers' => array(
                        'Authorization' => 'Bearer ' . $access_token,
                        'Content-Type' => 'application/json',
                    ),
                    'body' => json_encode($retry_req_body),
                    'timeout' => 15
                ));
                $retry_code = wp_remote_retrieve_response_code($retry_resp);
                if ($retry_code === 200) {
                    $code = 200;
                    $body = json_decode(wp_remote_retrieve_body($retry_resp), true);
                }
            }

            if ($code !== 200) {
                error_log('GSC API Error (' . $code . '): ' . print_r($body, true));
                return new WP_Error('gsc_api_error', 'GSC API returned ' . $code);
            }
        }

        // Apply Smart Filters if requested
        if ($smart_filter && isset($body['rows'])) {
            $filtered_rows = array();
            foreach ($body['rows'] as $row) {
                $pass = false;
                switch ($smart_filter) {
                    case 'top':
                        if ($row['position'] <= 10) $pass = true;
                        break;
                    case 'high_imp':
                        if ($row['impressions'] >= 300) $pass = true;
                        break;
                    case 'striking':
                        if ($row['position'] >= 8 && $row['position'] <= 20) $pass = true;
                        break;
                    case 'zero_click':
                        if ($row['clicks'] == 0 && $row['impressions'] >= 50) $pass = true;
                        break;
                    case 'low_ctr':
                        if ($row['ctr'] < 0.025 && $row['position'] <= 10) $pass = true;
                        break;
                }
                if ($pass) $filtered_rows[] = $row;
            }

            // Sort by impressions descending for opportunity filters
            if ($smart_filter === 'striking' || $smart_filter === 'zero_click' || $smart_filter === 'low_ctr' || $smart_filter === 'high_imp') {
                usort($filtered_rows, function($a, $b) {
                    return $b['impressions'] <=> $a['impressions'];
                });
            }

            $body['rows'] = $filtered_rows;
        }

        return $body;
    }


    /**
     * Get a valid access token, refreshing if necessary
     */
    public function get_access_token($tokens)
    {
        // If not expired (and not about to expire in the next 60 seconds), return the current token
        if (time() < ($tokens['expires_at'] - 60)) {
            return $tokens['access_token'];
        }

        if (empty($tokens['refresh_token'])) {
            return new WP_Error('no_refresh_token', 'No refresh token available to renew connection.');
        }

        // Request a new access token from the proxy using the refresh token via GET
        $refresh_base_url = str_replace('/auth', '/refresh', $this->proxy_url);
        $refresh_url = add_query_arg(array(
            'refresh_token' => $tokens['refresh_token'],
        ), $refresh_base_url);

        $response = wp_remote_get($refresh_url, array('timeout' => 15));

        if (is_wp_error($response)) {
            error_log('GSC Token Refresh Error: ' . $response->get_error_message());
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!empty($body['access_token'])) {
            $tokens['access_token'] = sanitize_text_field($body['access_token']);
            $tokens['expires_at']   = time() + (isset($body['expires_in']) ? intval($body['expires_in']) : 3600);

            // If the proxy sent a new refresh token, update it too
            if (!empty($body['refresh_token'])) {
                $tokens['refresh_token'] = sanitize_text_field($body['refresh_token']);
            }

            update_option('dominopost_gsc_tokens', $tokens);
            return $tokens['access_token'];
        }

        error_log('GSC Token Refresh Failed: ' . wp_remote_retrieve_body($response));
        return new WP_Error('refresh_failed', 'Failed to refresh connection token. Please try reconnecting.');
    }

    /**
     * Resolve start and end date from range or explicit dates
     */
    public function resolve_date_range($range = '30d', $start_date = '', $end_date = '')
    {
        // Google Search Console data is delayed by 2 to 3 days.
        // Queries requesting dates closer than 2 days fail with HTTP 400.
        $max_gsc_end = date('Y-m-d', strtotime('-2 days'));

        if (!empty($start_date) && !empty($end_date)) {
            if ($end_date > $max_gsc_end) {
                $offset_sec = max(0, strtotime($end_date) - strtotime($max_gsc_end));
                if ($offset_sec > 0) {
                    $end_date = $max_gsc_end;
                    $start_date = date('Y-m-d', strtotime($start_date) - $offset_sec);
                }
            }
            return array($start_date, $end_date);
        }

        if (empty($range)) {
            $range = '30d';
        }

        switch ($range) {
            case 'today':
                return array($max_gsc_end, $max_gsc_end);
            case 'yesterday':
                $y = date('Y-m-d', strtotime('-3 days'));
                return array($y, $y);
            case '7d':
            case '7daysAgo':
                return array(date('Y-m-d', strtotime('-8 days')), $max_gsc_end);
            case '30d':
            case '30daysAgo':
                return array(date('Y-m-d', strtotime('-31 days')), $max_gsc_end);
            case '90d':
            case '90daysAgo':
                return array(date('Y-m-d', strtotime('-91 days')), $max_gsc_end);
            case 'thisMonth':
                return array(date('Y-m-01'), $max_gsc_end);
            case 'lastMonth':
                return array(
                    date('Y-m-01', strtotime('first day of last month')),
                    date('Y-m-t', strtotime('last month'))
                );
            case 'all':
                return array('2015-01-01', $max_gsc_end);
            default:
                if (preg_match('/^(\d+)daysAgo$/i', $range, $m)) {
                    $days = max(1, intval($m[1]) - 1);
                    return array(date('Y-m-d', strtotime("-{$days} days")), $max_gsc_end);
                }
                return array(date('Y-m-d', strtotime('-31 days')), $max_gsc_end);
        }
    }

    /**
     * AJAX endpoint to return GSC data to React UI
     */
    public function ajax_get_gsc_data()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $range = isset($_POST['range']) ? sanitize_text_field($_POST['range']) : '30d';
        $req_start = isset($_POST['startDate']) ? sanitize_text_field($_POST['startDate']) : '';
        $req_end = isset($_POST['endDate']) ? sanitize_text_field($_POST['endDate']) : '';
        list($start_date, $end_date) = $this->resolve_date_range($range, $req_start, $req_end);

        $data = $this->fetch_search_analytics($start_date, $end_date);
        if (is_wp_error($data)) {
            wp_send_json_error(array('message' => $data->get_error_message()));
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX endpoint for date comparison
     */
    public function ajax_get_gsc_comparison()
    {
        check_ajax_referer('dominopost-admin-nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access.'));
        }

        $comparison = $this->compare_search_analytics($_POST);
        if (is_wp_error($comparison)) {
            wp_send_json_error(array('message' => $comparison->get_error_message()));
        }

        wp_send_json_success($comparison);
    }

    /**
     * Compare current vs previous Google Search Console periods for AJAX and MCP callers.
     *
     * @param array $args Date/dimension parameters.
     * @return array|WP_Error
     */
    public function compare_search_analytics($args = array())
    {
        $req_start      = isset($args['startDate']) ? sanitize_text_field($args['startDate']) : '';
        $req_end        = isset($args['endDate']) ? sanitize_text_field($args['endDate']) : '';
        $req_prev_start = isset($args['previousStartDate']) ? sanitize_text_field($args['previousStartDate']) : '';
        $req_prev_end   = isset($args['previousEndDate']) ? sanitize_text_field($args['previousEndDate']) : '';

        $dim   = isset($args['dimensions']) && in_array($args['dimensions'], array('query', 'page', 'country', 'device'), true) ? sanitize_text_field($args['dimensions']) : 'query';
        $limit = isset($args['rowLimit']) ? intval($args['rowLimit']) : 250;

        $max_gsc_end = date('Y-m-d', strtotime('-2 days'));

        if (!empty($req_start) && !empty($req_end) && !empty($req_prev_start) && !empty($req_prev_end)) {
            if ($req_end > $max_gsc_end) {
                $offset_sec = max(0, strtotime($req_end) - strtotime($max_gsc_end));
                if ($offset_sec > 0) {
                    $req_end        = $max_gsc_end;
                    $req_start      = date('Y-m-d', strtotime($req_start) - $offset_sec);
                    $req_prev_end   = date('Y-m-d', strtotime($req_prev_end) - $offset_sec);
                    $req_prev_start = date('Y-m-d', strtotime($req_prev_start) - $offset_sec);
                }
            }
            $start_date_current = $req_start;
            $end_date_current   = $req_end;
            $start_date_prev    = $req_prev_start;
            $end_date_prev      = $req_prev_end;
        } else {
            $range_days         = isset($args['days']) ? max(1, intval($args['days'])) : 30;
            $end_date_current   = $max_gsc_end;
            $start_date_current = date('Y-m-d', strtotime($max_gsc_end . " -" . ($range_days - 1) . " days"));
            $end_date_prev      = date('Y-m-d', strtotime($start_date_current . " -1 day"));
            $start_date_prev    = date('Y-m-d', strtotime($end_date_prev . " -" . ($range_days - 1) . " days"));
        }

        $fetch_args   = array('dimensions' => $dim, 'rowLimit' => $limit);
        $current_data = $this->fetch_search_analytics($start_date_current, $end_date_current, $fetch_args);
        $prev_data    = $this->fetch_search_analytics($start_date_prev, $end_date_prev, $fetch_args);

        if (is_wp_error($current_data) || is_wp_error($prev_data)) {
            return new WP_Error('gsc_compare_failed', 'Failed to fetch comparison data.');
        }

        $comparison   = array();
        $prev_map     = array();
        $all_keywords = array();

        if (isset($prev_data['rows'])) {
            foreach ($prev_data['rows'] as $row) {
                $item = $row['keys'][0];
                $prev_map[$item] = array(
                    'clicks'      => $row['clicks'],
                    'impressions' => $row['impressions'],
                    'position'    => $row['position']
                );
                $all_keywords[$item] = true;
            }
        }

        $curr_map = array();
        if (isset($current_data['rows'])) {
            foreach ($current_data['rows'] as $row) {
                $item = $row['keys'][0];
                $curr_map[$item] = array(
                    'clicks'      => $row['clicks'],
                    'impressions' => $row['impressions'],
                    'position'    => $row['position']
                );
                $all_keywords[$item] = true;
            }
        }

        foreach ($all_keywords as $item => $val) {
            $curr_clicks = isset($curr_map[$item]) ? $curr_map[$item]['clicks'] : 0;
            $prev_clicks = isset($prev_map[$item]) ? $prev_map[$item]['clicks'] : 0;
            $curr_imp    = isset($curr_map[$item]) ? $curr_map[$item]['impressions'] : 0;
            $prev_imp    = isset($prev_map[$item]) ? $prev_map[$item]['impressions'] : 0;
            $curr_pos    = isset($curr_map[$item]) ? $curr_map[$item]['position'] : 100;
            $prev_pos    = isset($prev_map[$item]) ? $prev_map[$item]['position'] : 100;

            $post_id  = 0;
            $edit_url = '';
            if ($dim === 'page') {
                $post_id = url_to_postid($item);
                if ($post_id) {
                    $edit_url = get_edit_post_link($post_id, 'raw');
                }
            }

            $comparison[] = array(
                'keyword'     => $item,
                'page'        => $item,
                'item'        => $item,
                'dimension'   => $dim,
                'postId'      => $post_id,
                'editUrl'     => $edit_url,
                'current'     => $curr_clicks,
                'previous'    => $prev_clicks,
                'diff'        => $curr_clicks - $prev_clicks,
                'curr_imp'    => $curr_imp,
                'prev_imp'    => $prev_imp,
                'imp_diff'    => $curr_imp - $prev_imp,
                'curr_pos'    => $curr_pos,
                'prev_pos'    => $prev_pos,
                'pos_diff'    => $prev_pos - $curr_pos
            );
        }

        return $comparison;
    }

    /**
     * REST: Get Merged SEO + Analytics Data
     */
    public function rest_get_seo_analytics_merged($request)
    {
        $range = $request->get_param('range') ? sanitize_text_field($request->get_param('range')) : '30d';
        $req_start = $request->get_param('startDate') ? sanitize_text_field($request->get_param('startDate')) : '';
        $req_end = $request->get_param('endDate') ? sanitize_text_field($request->get_param('endDate')) : '';
        list($start_date, $end_date) = $this->resolve_date_range($range, $req_start, $req_end);

        // Get GSC data by page
        $gsc_pages = $this->fetch_search_analytics($start_date, $end_date, array(
            'dimensions' => 'page',
            'rowLimit'   => 100,
            'startRow'   => 0,
        ));

        if (is_wp_error($gsc_pages)) {
            return new WP_REST_Response(array('message' => $gsc_pages->get_error_message()), 400);
        }

        // Get GA data by page
        $ga_data = $this->get_ga_data_by_page($start_date, $end_date);

        // Merge data by page
        $merged_data = array();

        if (isset($gsc_pages['rows'])) {
            foreach ($gsc_pages['rows'] as $gsc_row) {
                $page_url = $gsc_row['keys'][0];

                // Normalize URL for matching
                $normalized_url = $this->normalize_url($page_url);

                // Find matching GA data
                $ga_match = null;
                if (isset($ga_data['rows'])) {
                    foreach ($ga_data['rows'] as $ga_row) {
                        $ga_page = $this->normalize_url($ga_row['dimensionValues'][1]['value']);
                        if ($ga_page === $normalized_url || strpos($ga_page, $normalized_url) !== false || strpos($normalized_url, $ga_page) !== false) {
                            $ga_match = $ga_row;
                            break;
                        }
                    }
                }

                $merged_data[] = array(
                    'page' => $page_url,
                    'clicks' => $gsc_row['clicks'],
                    'impressions' => $gsc_row['impressions'],
                    'ctr' => $gsc_row['ctr'],
                    'position' => $gsc_row['position'],
                    'users' => $ga_match ? intval($ga_match['metricValues'][0]['value']) : 0,
                    'engagement_time' => $ga_match ? floatval($ga_match['metricValues'][1]['value']) : 0,
                    'conversions' => $ga_match ? intval($ga_match['metricValues'][2]['value']) : 0,
                    'bounce_rate' => $ga_match ? floatval($ga_match['metricValues'][3]['value']) : 0,
                    'sessions' => $ga_match ? intval($ga_match['metricValues'][4]['value']) : 0,
                );
            }
        }

        // Sort by clicks descending
        usort($merged_data, function($a, $b) {
            return $b['clicks'] - $a['clicks'];
        });

        return new WP_REST_Response(array(
            'data' => $merged_data,
            'totals' => array(
                'total_clicks' => array_sum(array_column($merged_data, 'clicks')),
                'total_impressions' => array_sum(array_column($merged_data, 'impressions')),
                'total_users' => array_sum(array_column($merged_data, 'users')),
                'total_conversions' => array_sum(array_column($merged_data, 'conversions')),
                'avg_position' => !empty($merged_data) ? array_sum(array_column($merged_data, 'position')) / count($merged_data) : 0,
            ),
        ), 200);
    }

    /**
     * Normalize URL for matching
     */
    private function normalize_url($url)
    {
        $url = trim($url, '/');
        $url = str_replace(array('http://', 'https://', 'www.'), '', $url);
        return strtolower($url);
    }

    /**
     * Get GA data by page
     */
    private function get_ga_data_by_page($start_date, $end_date)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return array('rows' => array());
        }

        $ga_class = new DominoPost_GA();
        $access_token = $ga_class->get_access_token($tokens);

        if (is_wp_error($access_token)) {
            return array('rows' => array());
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return array('rows' => array());
        }

        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'activeUsers'),
                array('name' => 'averageEngagementTime'),
                array('name' => 'conversions'),
                array('name' => 'bounceRate'),
                array('name' => 'sessions'),
            ),
            'dimensions' => array(
                array('name' => 'pageTitle'),
                array('name' => 'pagePath'),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'activeUsers'), 'desc' => true),
            ),
            'limit' => 100,
        );

        $api_url = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runReport";

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($report_body),
            'timeout' => 20
        ));

        if (is_wp_error($response)) {
            return array('rows' => array());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            return array('rows' => array());
        }

        return $body;
    }
}
