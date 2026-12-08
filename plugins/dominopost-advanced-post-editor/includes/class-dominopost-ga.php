<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_GA
{
    private $proxy_url = 'https://dominopress.com/google/auth';
    private $namespace = 'dominopost/v1';

    public function __construct()
    {
        add_action('admin_init', array($this, 'handle_auth_callback'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('admin_menu', array($this, 'add_ga_menu'), 16);
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes()
    {
        register_rest_route($this->namespace, '/ga/data', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_data'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/realtime', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_realtime'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/content-performance', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_content_performance'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/disconnect', array(
            'methods' => 'POST',
            'callback' => array($this, 'rest_disconnect_ga'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/top-content', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_top_content'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/traffic-sources', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_traffic_sources'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/compare', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_compare'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/events', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_events'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/landing-pages', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_landing_pages'),
            'permission_callback' => array($this, 'check_permissions'),
        ));

        register_rest_route($this->namespace, '/ga/ecommerce', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_ga_ecommerce'),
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
     * Add Google Analytics submenu
     */
    public function add_ga_menu()
    {
        add_submenu_page(
            'dominopost-settings',
            __('Google Analytics', 'dominopost-advanced-post-editor'),
            __('Google Analytics', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-google-analytics',
            array($this, 'render_ga_page')
        );
    }

    public function render_ga_page()
    {
        // Always render the React app. If not connected, the React app will show a locked preview with mock data.
        $react_admin = new DominoPost_Admin_React();
        $react_admin->render_root();
    }

    /**
     * REST: Disconnect GA
     */
    public function rest_disconnect_ga($request)
    {
        delete_option('dominopost_ga_tokens');
        return new WP_REST_Response(array('success' => true), 200);
    }

    /**
     * Get the connection URL pointing to the proxy
     */
    public function get_connect_url()
    {
        $site_url = get_site_url();
        $return_url = admin_url('admin.php?page=dominopost-google-analytics');

        return add_query_arg(array(
            'site_url' => urlencode($site_url),
            'return_url' => urlencode($return_url),
            'type' => 'ga',
        ), $this->proxy_url);
    }

    /**
     * Handle tokens sent back from the proxy server
     */
    public function handle_auth_callback()
    {
        if (!isset($_GET['ga_connected']) || !current_user_can('manage_options')) {
            return;
        }

        $access_token = isset($_GET['ga_access_token']) ? sanitize_text_field($_GET['ga_access_token']) : '';
        $refresh_token = isset($_GET['ga_refresh_token']) ? sanitize_text_field($_GET['ga_refresh_token']) : '';
        $expires_in = isset($_GET['ga_expires_in']) ? intval($_GET['ga_expires_in']) : 0;

        if ($access_token) {
            $options = array(
                'access_token' => $access_token,
                'refresh_token' => $refresh_token,
                'expires_at' => time() + $expires_in,
                'connected' => true,
            );

            // Try to fetch account summaries to let user select later or pick first
            $response = wp_remote_get("https://analyticsadmin.googleapis.com/v1alpha/accountSummaries", array(
                'headers' => array('Authorization' => 'Bearer ' . $access_token),
                'timeout' => 15
            ));

            if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                $body = json_decode(wp_remote_retrieve_body($response), true);
                update_option('dominopost_ga_tokens', $options);
            } else {
                update_option('dominopost_ga_tokens', $options);
            }

            $redirect_args = array('ga_connected', 'ga_access_token', 'ga_refresh_token', 'ga_expires_in');
            wp_redirect(remove_query_arg($redirect_args));
            exit;
        }
    }

    /**
     * Resolve start and end date from request or range string
     */
    public function resolve_date_range($request_or_range)
    {
        $start_date = '';
        $end_date = '';
        $range = '';

        if (is_a($request_or_range, 'WP_REST_Request')) {
            $start_date = sanitize_text_field($request_or_range->get_param('startDate'));
            $end_date = sanitize_text_field($request_or_range->get_param('endDate'));
            $range = sanitize_text_field($request_or_range->get_param('range'));
        } elseif (is_string($request_or_range)) {
            $range = $request_or_range;
        }

        if (!empty($start_date) && !empty($end_date)) {
            return array($start_date, $end_date);
        }

        if (empty($range)) {
            $range = '30daysAgo';
        }

        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));

        switch ($range) {
            case 'today':
                return array($today, $today);
            case 'yesterday':
                return array($yesterday, $yesterday);
            case '7d':
            case '7daysAgo':
                return array(date('Y-m-d', strtotime('-6 days')), $today);
            case '30d':
            case '30daysAgo':
                return array(date('Y-m-d', strtotime('-29 days')), $today);
            case '90d':
            case '90daysAgo':
                return array(date('Y-m-d', strtotime('-89 days')), $today);
            case 'thisMonth':
                return array(date('Y-m-01'), $today);
            case 'lastMonth':
                return array(
                    date('Y-m-01', strtotime('first day of last month')),
                    date('Y-m-t', strtotime('last month'))
                );
            case 'all':
                return array('2015-01-01', $today);
            default:
                if (preg_match('/^(\d+)daysAgo$/i', $range, $m)) {
                    $days = max(1, intval($m[1]) - 1);
                    return array(date('Y-m-d', strtotime("-{$days} days")), $today);
                }
                return array(date('Y-m-d', strtotime('-29 days')), $today);
        }
    }

    /**
     * REST: Get GA4 Data - Full Dashboard
     */
    public function rest_get_ga_data($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = $request->get_param('propertyId') ? sanitize_text_field($request->get_param('propertyId')) : (isset($tokens['propertyId']) ? $tokens['propertyId'] : '');

        if ($request->get_param('propertyId')) {
            $tokens['propertyId'] = $property_id;
            update_option('dominopost_ga_tokens', $tokens);
        }

        if (!$property_id) {
            return $this->get_properties_list($access_token);
        }

        list($start_date, $end_date) = $this->resolve_date_range($request);

        $result = array(
            'totals' => $this->get_report_totals($access_token, $property_id, $start_date, $end_date),
            'daily' => $this->get_daily_sessions($access_token, $property_id, $start_date, $end_date),
            'countries' => $this->get_top_countries($access_token, $property_id, $start_date, $end_date),
            'devices' => $this->get_top_devices($access_token, $property_id, $start_date, $end_date),
        );

        return new WP_REST_Response($result, 200);
    }

    /**
     * Get totals for all key metrics
     */
    private function get_report_totals($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'activeUsers'),
                array('name' => 'newUsers'),
                array('name' => 'sessions'),
                array('name' => 'engagedSessions'),
                array('name' => 'engagementRate'),
                array('name' => 'averageEngagementTime', 'expression' => 'userEngagementDuration/activeUsers'),
                array('name' => 'totalRevenue'),
                array('name' => 'screenPageViews'),
            ),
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
            error_log('DominoPost GA Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        if (isset($body['totals'][0]['metricValues'])) {
            return $body['totals'][0]['metricValues'];
        }

        if (isset($body['rows'][0]['metricValues'])) {
            return $body['rows'][0]['metricValues'];
        }

        return array();
    }

    /**
     * Get daily sessions for chart
     */
    private function get_daily_sessions($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'sessions'),
            ),
            'dimensions' => array(
                array('name' => 'date'),
            ),
            'orderBys' => array(
                array('dimension' => array('dimensionName' => 'date')),
            ),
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
            error_log('DominoPost GA Daily Sessions Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Daily Sessions API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * Get top countries
     */
    private function get_top_countries($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'activeUsers'),
            ),
            'dimensions' => array(
                array('name' => 'country'),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'activeUsers'), 'desc' => true),
            ),
            'limit' => 10,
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
            error_log('DominoPost GA Top Countries Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Top Countries API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * Get top devices
     */
    private function get_top_devices($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'sessions'),
            ),
            'dimensions' => array(
                array('name' => 'deviceCategory'),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'sessions'), 'desc' => true),
            ),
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
            error_log('DominoPost GA Top Devices Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Top Devices API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * REST: Get Content Performance Data (per post/page)
     */
    public function rest_get_ga_content_performance($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        list($start_date, $end_date) = $this->resolve_date_range($request);

        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'screenPageViews'),
                array('name' => 'activeUsers'),
                array('name' => 'sessions'),
                array('name' => 'bounceRate'),
                array('name' => 'averageSessionDuration'),
                array('name' => 'conversions'),
            ),
            'dimensions' => array(
                array('name' => 'pageTitle'),
                array('name' => 'pagePath'),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'screenPageViews'), 'desc' => true),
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
            error_log('DominoPost GA Content Performance Fetch Error: ' . $response->get_error_message());
            return new WP_REST_Response(array('message' => 'Failed to fetch content performance data.'), 500);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Content Performance API Error (' . $code . '): ' . print_r($body, true));
            return new WP_REST_Response(array('message' => 'Google API returned error.'), 500);
        }

        $rows = $body['rows'] ?? array();
        return new WP_REST_Response($rows, 200);
    }

    /**
     * REST: Get Top Performing Content
     */
    public function rest_get_ga_top_content($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        list($start_date, $end_date) = $this->resolve_date_range($request);

        $start_ts = strtotime($start_date);
        $end_ts = strtotime($end_date);
        $diff_days = max(1, round(($end_ts - $start_ts) / 86400) + 1);
        $prev_end_date = date('Y-m-d', $start_ts - 86400);
        $prev_start_date = date('Y-m-d', $start_ts - ($diff_days * 86400));

        // Get current period data
        $current_data = $this->get_content_metrics($access_token, $property_id, $start_date, $end_date);

        // Get previous period data for growth calculation
        $previous_data = $this->get_content_metrics($access_token, $property_id, $prev_start_date, $prev_end_date);

        // Build performance data with growth
        $performance_data = array();
        foreach ($current_data as $row) {
            $path = $row['dimensionValues'][1]['value'];
            $current_views = intval($row['metricValues'][0]['value']);

            // Find matching previous period data
            $previous_views = 0;
            foreach ($previous_data as $prev_row) {
                if ($prev_row['dimensionValues'][1]['value'] === $path) {
                    $previous_views = intval($prev_row['metricValues'][0]['value']);
                    break;
                }
            }

            // Calculate growth rate
            $growth_rate = $previous_views > 0
                ? (($current_views - $previous_views) / $previous_views) * 100
                : ($current_views > 0 ? 100 : 0);

            $performance_data[] = array(
                'title' => $row['dimensionValues'][0]['value'],
                'path' => $path,
                'views' => $current_views,
                'users' => intval($row['metricValues'][1]['value']),
                'sessions' => intval($row['metricValues'][2]['value']),
                'bounceRate' => floatval($row['metricValues'][3]['value']),
                'engagementTime' => floatval($row['metricValues'][4]['value']),
                'previousViews' => $previous_views,
                'growthRate' => round($growth_rate, 1),
                'isPost' => $this->is_post_path($path),
            );
        }

        // Sort and categorize
        $posts = array_filter($performance_data, function($item) { return $item['isPost']; });
        $pages = array_filter($performance_data, function($item) { return !$item['isPost']; });

        // Top Posts (by views)
        $top_posts = $posts;
        usort($top_posts, function($a, $b) { return $b['views'] - $a['views']; });
        $top_posts = array_slice($top_posts, 0, 10);

        // Top Pages (by views)
        $top_pages = $pages;
        usort($top_pages, function($a, $b) { return $b['views'] - $a['views']; });
        $top_pages = array_slice($top_pages, 0, 10);

        // Fastest Growing Posts
        $growing = $posts;
        usort($growing, function($a, $b) { return $b['growthRate'] - $a['growthRate']; });
        $fastest_growing = array_slice($growing, 0, 10);

        // Trending Posts (high growth + significant views)
        $trending = array_filter($posts, function($item) {
            return $item['growthRate'] > 0 && $item['views'] > 10;
        });
        usort($trending, function($a, $b) { return $b['growthRate'] - $a['growthRate']; });
        $trending = array_slice($trending, 0, 10);

        // Lowest Performing Posts
        $lowest = $posts;
        usort($lowest, function($a, $b) { return $a['views'] - $b['views']; });
        $lowest_performing = array_slice($lowest, 0, 10);

        return new WP_REST_Response(array(
            'topPosts' => array_values($top_posts),
            'topPages' => array_values($top_pages),
            'fastestGrowing' => array_values($fastest_growing),
            'trending' => array_values($trending),
            'lowestPerforming' => array_values($lowest_performing),
        ), 200);
    }

    /**
     * Get previous period range for comparison
     */
    private function get_previous_range($range)
    {
        $map = array(
            '7daysAgo' => '14daysAgo',
            '30daysAgo' => '60daysAgo',
            '90daysAgo' => '180daysAgo',
        );
        return $map[$range] ?? '60daysAgo';
    }

    /**
     * Check if path is a post
     */
    private function is_post_path($path)
    {
        // Simple heuristic: posts typically have dates or /?p= pattern or are not common page paths
        $page_patterns = array('/about', '/contact', '/privacy', '/terms', '/blog', '/category', '/tag', '/author');
        foreach ($page_patterns as $pattern) {
            if (stripos($path, $pattern) !== false) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get content metrics for a specific range
     */
    private function get_content_metrics($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'screenPageViews'),
                array('name' => 'activeUsers'),
                array('name' => 'sessions'),
                array('name' => 'bounceRate'),
                array('name' => 'averageSessionDuration'),
            ),
            'dimensions' => array(
                array('name' => 'pageTitle'),
                array('name' => 'pagePath'),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'screenPageViews'), 'desc' => true),
            ),
            'limit' => 200,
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
            error_log('DominoPost GA Top Content Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Top Content API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * REST: Get Traffic Sources Data
     */
    public function rest_get_ga_traffic_sources($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        list($start_date, $end_date) = $this->resolve_date_range($request);

        // Get traffic by source category
        $source_category_data = $this->get_traffic_by_dimension(
            $access_token,
            $property_id,
            $start_date,
            $end_date,
            'sessionDefaultChannelGroup'
        );

        // Get traffic by source
        $source_data = $this->get_traffic_by_dimension(
            $access_token,
            $property_id,
            $start_date,
            $end_date,
            'sessionSource'
        );

        // Get traffic by medium
        $medium_data = $this->get_traffic_by_dimension(
            $access_token,
            $property_id,
            $start_date,
            $end_date,
            'sessionMedium'
        );

        // Process source categories
        $categories = array(
            'Organic Search' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
            'Direct' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
            'Referral' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
            'Social' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
            'Email' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
            'Paid Search' => array('sessions' => 0, 'users' => 0, 'conversions' => 0),
        );

        $total_sessions = 0;
        foreach ($source_category_data as $row) {
            $channel = $row['dimensionValues'][0]['value'];
            $sessions = intval($row['metricValues'][0]['value']);
            $users = intval($row['metricValues'][1]['value']);
            $conversions = intval($row['metricValues'][2]['value']);

            $total_sessions += $sessions;

            if (isset($categories[$channel])) {
                $categories[$channel]['sessions'] = $sessions;
                $categories[$channel]['users'] = $users;
                $categories[$channel]['conversions'] = $conversions;
            }
        }

        // Process top referrers
        $top_referrers = array();
        foreach ($source_data as $row) {
            $source = $row['dimensionValues'][0]['value'];
            $sessions = intval($row['metricValues'][0]['value']);
            $users = intval($row['metricValues'][1]['value']);

            // Filter for known referrers
            $known_sources = array('google', 'facebook', 'youtube', 'reddit', 'linkedin', 'twitter', 'instagram', 'pinterest', 'bing', 'yahoo');
            foreach ($known_sources as $known) {
                if (stripos($source, $known) !== false) {
                    $top_referrers[] = array(
                        'source' => $source,
                        'sessions' => $sessions,
                        'users' => $users,
                        'pct' => $total_sessions > 0 ? round(($sessions / $total_sessions) * 100, 1) : 0,
                    );
                    break;
                }
            }
        }

        // Sort referrers by sessions
        usort($top_referrers, function($a, $b) { return $b['sessions'] - $a['sessions']; });
        $top_referrers = array_slice($top_referrers, 0, 10);

        // Format categories with percentages
        $formatted_categories = array();
        foreach ($categories as $name => $data) {
            $formatted_categories[] = array(
                'name' => $name,
                'sessions' => $data['sessions'],
                'users' => $data['users'],
                'conversions' => $data['conversions'],
                'pct' => $total_sessions > 0 ? round(($data['sessions'] / $total_sessions) * 100, 1) : 0,
            );
        }

        return new WP_REST_Response(array(
            'categories' => $formatted_categories,
            'topReferrers' => $top_referrers,
            'totalSessions' => $total_sessions,
        ), 200);
    }

    /**
     * Get traffic data by dimension
     */
    private function get_traffic_by_dimension($access_token, $property_id, $start_date, $end_date, $dimension)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'sessions'),
                array('name' => 'activeUsers'),
                array('name' => 'conversions'),
            ),
            'dimensions' => array(
                array('name' => $dimension),
            ),
            'orderBys' => array(
                array('metric' => array('metricName' => 'sessions'), 'desc' => true),
            ),
            'limit' => 50,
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
            error_log('DominoPost GA Traffic Sources Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Traffic Sources API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * REST: Get Compare Data for Two Periods
     */
    public function rest_get_ga_compare($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        $start_date = $request->get_param('startDate') ? sanitize_text_field($request->get_param('startDate')) : '30daysAgo';
        $end_date = $request->get_param('endDate') ? sanitize_text_field($request->get_param('endDate')) : 'yesterday';
        $previous_start_date = $request->get_param('previousStartDate') ? sanitize_text_field($request->get_param('previousStartDate')) : '60daysAgo';
        $previous_end_date = $request->get_param('previousEndDate') ? sanitize_text_field($request->get_param('previousEndDate')) : '31daysAgo';

        // Get current period data
        $current_data = $this->get_compare_period_data($access_token, $property_id, $start_date, $end_date);

        // Get previous period data
        $previous_data = $this->get_compare_period_data($access_token, $property_id, $previous_start_date, $previous_end_date);

        return new WP_REST_Response(array(
            'current' => $current_data,
            'previous' => $previous_data,
        ), 200);
    }

    /**
     * Get compare period data
     */
    private function get_compare_period_data($access_token, $property_id, $start_date, $end_date)
    {
        $report_body = array(
            'dateRanges' => array(
                array('startDate' => $start_date, 'endDate' => $end_date)
            ),
            'metrics' => array(
                array('name' => 'activeUsers'),
                array('name' => 'sessions'),
                array('name' => 'screenPageViews'),
                array('name' => 'engagementRate'),
                array('name' => 'averageEngagementTime'),
                array('name' => 'conversions'),
            ),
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
            error_log('DominoPost GA Compare Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Compare API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        $values = null;
        if (isset($body['totals'][0]['metricValues'])) {
            $values = $body['totals'][0]['metricValues'];
        } elseif (isset($body['rows'][0]['metricValues'])) {
            $values = $body['rows'][0]['metricValues'];
        }

        if ($values) {
            return array(
                'activeUsers' => intval($values[0]['value'] ?? 0),
                'sessions' => intval($values[1]['value'] ?? 0),
                'screenPageViews' => intval($values[2]['value'] ?? 0),
                'engagementRate' => floatval($values[3]['value'] ?? 0),
                'averageEngagementTime' => floatval($values[4]['value'] ?? 0),
                'conversions' => intval($values[5]['value'] ?? 0),
            );
        }

        return array(
            'activeUsers' => 0,
            'sessions' => 0,
            'screenPageViews' => 0,
            'engagementRate' => 0,
            'averageEngagementTime' => 0,
            'conversions' => 0,
        );
    }

    /**
     * REST: Get Full Realtime Analytics Data
     */
    public function rest_get_ga_realtime($request)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }

        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }

        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';

        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        $api_url = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runRealtimeReport";

        $result = array(
            'totalActiveUsers' => $this->get_realtime_total($access_token, $api_url),
            'pages'            => $this->get_realtime_dimension($access_token, $api_url, 'unifiedScreenName', 15),
            'sources'          => $this->get_realtime_dimension($access_token, $api_url, 'sessionSource', 10),
            'countries'        => $this->get_realtime_dimension($access_token, $api_url, 'country', 10),
            'devices'          => $this->get_realtime_dimension($access_token, $api_url, 'deviceCategory', 5),
            'perMinute'        => $this->get_realtime_per_minute($access_token, $api_url),
        );

        return new WP_REST_Response($result, 200);
    }

    /**
     * Get total active users (no dimension)
     */
    private function get_realtime_total($access_token, $api_url)
    {
        $report_body = array(
            'metrics' => array(
                array('name' => 'activeUsers'),
            ),
        );

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($report_body),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            error_log('DominoPost GA Realtime Total Fetch Error: ' . $response->get_error_message());
            return 0;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Realtime Total API Error (' . $code . '): ' . print_r($body, true));
            return 0;
        }

        if (isset($body['rows'][0]['metricValues'][0]['value'])) {
            return intval($body['rows'][0]['metricValues'][0]['value']);
        }

        if (isset($body['totals'][0]['metricValues'][0]['value'])) {
            return intval($body['totals'][0]['metricValues'][0]['value']);
        }

        return 0;
    }

    /**
     * Get realtime data by dimension
     */
    private function get_realtime_dimension($access_token, $api_url, $dimension, $limit = 10)
    {
        $report_body = array(
            'metrics' => array(
                array('name' => 'activeUsers'),
            ),
            'dimensions' => array(
                array('name' => $dimension),
            ),
            'limit' => $limit,
        );

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($report_body),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            error_log('DominoPost GA Realtime Dimension Fetch Error (' . $dimension . '): ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Realtime Dimension API Error (' . $dimension . ', ' . $code . '): ' . print_r($body, true));
            return array();
        }

        return $body['rows'] ?? array();
    }

    /**
     * Get active users per minute (last 30 minutes)
     */
    private function get_realtime_per_minute($access_token, $api_url)
    {
        $report_body = array(
            'metrics' => array(
                array('name' => 'activeUsers'),
            ),
            'dimensions' => array(
                array('name' => 'minutesAgo'),
            ),
            'limit' => 30,
        );

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($report_body),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            error_log('DominoPost GA Realtime Per Minute Fetch Error: ' . $response->get_error_message());
            return array();
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            error_log('DominoPost GA Realtime Per Minute API Error (' . $code . '): ' . print_r($body, true));
            return array();
        }

        $rows = $body['rows'] ?? array();

        usort($rows, function($a, $b) {
            return intval($a['dimensionValues'][0]['value']) - intval($b['dimensionValues'][0]['value']);
        });

        return $rows;
    }

    private function get_properties_list($access_token) {
        $response = wp_remote_get("https://analyticsadmin.googleapis.com/v1alpha/accountSummaries", array(
            'headers' => array('Authorization' => 'Bearer ' . $access_token),
            'timeout' => 20
        ));

        if (is_wp_error($response)) {
            return new WP_REST_Response(array('message' => 'Failed to connect to Google API: ' . $response->get_error_message()), 500);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            return new WP_REST_Response(array('message' => 'Google API returned error ' . $code, 'details' => $body), 500);
        }

        return new WP_REST_Response(array(
            'needs_setup' => true,
            'summaries' => $body
        ), 200);
    }

    public function get_access_token($tokens)
    {
        if (time() < ($tokens['expires_at'] - 60)) {
            return $tokens['access_token'];
        }

        if (empty($tokens['refresh_token'])) {
            return new WP_Error('no_refresh_token', 'No refresh token available.');
        }

        $refresh_url = "https://dominopress.com/google/refresh?refresh_token=" . $tokens['refresh_token'];
        $response = wp_remote_get($refresh_url, array('timeout' => 15));

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (!empty($body['access_token'])) {
            $tokens['access_token'] = sanitize_text_field($body['access_token']);
            $tokens['expires_at']   = time() + (isset($body['expires_in']) ? intval($body['expires_in']) : 3600);
            update_option('dominopost_ga_tokens', $tokens);
            return $tokens['access_token'];
        }

        return new WP_Error('refresh_failed', 'Failed to refresh GA token.');
    }

    public function rest_get_ga_events($request)
    {
        return $this->generic_ga_report($request, array('eventName'), array('eventCount', 'totalUsers'), array('metricName' => 'eventCount'));
    }

    public function rest_get_ga_landing_pages($request)
    {
        return $this->generic_ga_report($request, array('landingPagePlusQueryString'), array('sessions', 'activeUsers', 'bounceRate', 'averageSessionDuration'), array('metricName' => 'sessions'));
    }

    public function rest_get_ga_ecommerce($request)
    {
        return $this->generic_ga_report($request, array('itemName'), array('itemsViewed', 'itemsAddedToCart', 'itemRevenue'), array('metricName' => 'itemRevenue'));
    }

    private function generic_ga_report($request, $dimensions_names, $metrics_names, $order_by_metric)
    {
        $tokens = get_option('dominopost_ga_tokens');
        if (empty($tokens) || !$tokens['connected']) {
            return new WP_REST_Response(array('message' => 'GA not connected'), 400);
        }
        $access_token = $this->get_access_token($tokens);
        if (is_wp_error($access_token)) {
            return new WP_REST_Response(array('message' => $access_token->get_error_message()), 400);
        }
        $property_id = isset($tokens['propertyId']) ? $tokens['propertyId'] : '';
        if (!$property_id) {
            return new WP_REST_Response(array('message' => 'No property selected'), 400);
        }

        list($start_date, $end_date) = $this->resolve_date_range($request);
        
        $dims = array();
        foreach($dimensions_names as $dn) $dims[] = array('name' => $dn);
        
        $mets = array();
        foreach($metrics_names as $mn) $mets[] = array('name' => $mn);

        $report_body = array(
            'dateRanges' => array(array('startDate' => $start_date, 'endDate' => $end_date)),
            'metrics' => $mets,
            'dimensions' => $dims,
            'orderBys' => array(array('metric' => $order_by_metric, 'desc' => true)),
            'limit' => 25,
        );

        $api_url = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runReport";
        $response = wp_remote_post($api_url, array(
            'headers' => array('Authorization' => 'Bearer ' . $access_token, 'Content-Type' => 'application/json'),
            'body' => json_encode($report_body),
            'timeout' => 20
        ));

        if (is_wp_error($response)) {
            return new WP_REST_Response(array('message' => 'Failed to fetch data.'), 500);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            return new WP_REST_Response(array('message' => 'Google API returned error.'), 500);
        }
        return new WP_REST_Response($body['rows'] ?? array(), 200);
    }
}
