<?php
/**
 * Google Search Console API Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Search Console class
 *
 * Interacts with Google Search Console API
 */
class Google_Search_Console
{
    /**
     * API base URL
     */
    const API_BASE = 'https://www.googleapis.com/webmasters/v3';

    /**
     * OAuth instance
     *
     * @var Google_OAuth
     */
    private $oauth;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->oauth = new Google_OAuth();

        // Auto-submit URLs on product publish
        add_action('transition_post_status', [$this, 'on_post_status_change'], 10, 3);
    }

    /**
     * Check if connected
     *
     * @return bool Connected
     */
    public function is_connected()
    {
        return $this->oauth->is_authenticated();
    }

    /**
     * Get site URL for API
     *
     * @return string Site URL
     */
    private function get_site_url()
    {
        // Proprietatea salvata manual are prioritate absoluta
        $saved = get_option('ruxoseo_gsc_property', '');
        if (!empty($saved)) {
            return trim($saved);
        }

        // Daca suntem conectati, incercam sa auto-detectam proprietatea corecta din GSC si o salvam
        if ($this->oauth->is_authenticated()) {
            $detect_attempted = get_transient('ruxoseo_gsc_detect_attempted');
            if (!$detect_attempted) {
                // Prevenim buclele repetate in caz de eroare / lipsa conexiune
                set_transient('ruxoseo_gsc_detect_attempted', '1', 10 * MINUTE_IN_SECONDS);

                $sites_result = $this->list_sites();
                if ($sites_result['success'] && !empty($sites_result['data'])) {
                    $home = home_url('/');
                    $host = wp_parse_url($home, PHP_URL_HOST);
                    $matched = '';

                    // Cautare potrivire exacta
                    foreach ($sites_result['data'] as $site) {
                        $url = $site['siteUrl'] ?? '';
                        if (empty($url)) {
                            continue;
                        }

                        if ($url === $home || $url === rtrim($home, '/')) {
                            $matched = $url;
                            break;
                        }
                        if ($url === 'sc-domain:' . $host) {
                            $matched = $url;
                            break;
                        }
                    }

                    // Cautare potrivire partiala dupa host
                    if (empty($matched)) {
                        foreach ($sites_result['data'] as $site) {
                            $url = $site['siteUrl'] ?? '';
                            if (strpos($url, $host) !== false) {
                                $matched = $url;
                                break;
                            }
                        }
                    }

                    if (!empty($matched)) {
                        update_option('ruxoseo_gsc_property', $matched);
                        delete_transient('ruxoseo_gsc_detect_attempted');
                        return $matched;
                    }
                }
            }
        }

        // Fallback: home_url cu trailing slash
        $url = home_url();
        if (substr($url, -1) !== '/') {
            $url .= '/';
        }
        return $url;
    }

    /**
     * Submit URL for indexing
     *
     * @param string $url URL to submit
     * @return array Result
     */
    public function submit_url($url)
    {
        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'error' => 'Not authenticated with Google'
            ];
        }

        // Use Indexing API (newer method)
        $endpoint = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

        $response = $this->perform_request('POST', $endpoint, [
            'body' => wp_json_encode([
                'url' => $url,
                'type' => 'URL_UPDATED'
            ])
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => $response->get_error_message()
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code === 200) {
            $this->log_submission($url, 'success');

            return [
                'success' => true,
                'data' => $body
            ];
        } else {
            $error = isset($body['error']['message']) ? $body['error']['message'] : 'Unknown error';
            $this->log_submission($url, 'error', $error);

            return [
                'success' => false,
                'error' => $error
            ];
        }
    }

    /**
     * Get URL inspection data
     *
     * @param string $url URL to inspect
     * @return array Result
     */
    public function inspect_url($url)
    {
        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'error' => 'Not authenticated'
            ];
        }

        $site_url = $this->get_site_url();
        $endpoint = self::API_BASE . '/urlInspection/index:inspect';

        $response = $this->perform_request('POST', $endpoint, [
            'body' => wp_json_encode([
                'inspectionUrl' => $url,
                'siteUrl' => $site_url
            ])
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => $response->get_error_message()
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['inspectionResult'])) {
            return [
                'success' => true,
                'data' => $body['inspectionResult']
            ];
        }

        return [
            'success' => false,
            'error' => isset($body['error']['message']) ? $body['error']['message'] : 'Unknown error'
        ];
    }

    /**
     * Get search analytics data
     *
     * @param array $params Query parameters
     * @return array Result
     */
    public function get_search_analytics($params = [])
    {
        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'error' => 'Not authenticated'
            ];
        }

        $site_url = $this->get_site_url();

        // Default parameters
        $defaults = [
            'startDate' => gmdate('Y-m-d', strtotime('-30 days')),
            'endDate' => gmdate('Y-m-d'),
            'dimensions' => ['query'],
            'rowLimit' => 100
        ];

        $params = wp_parse_args($params, $defaults);

        $endpoint = self::API_BASE . '/sites/' . urlencode($site_url) . '/searchAnalytics/query';

        $response = $this->perform_request('POST', $endpoint, [
            'body' => wp_json_encode($params)
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => $response->get_error_message()
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['rows'])) {
            return [
                'success' => true,
                'data' => $body['rows']
            ];
        }

        return [
            'success' => false,
            'error' => isset($body['error']['message']) ? $body['error']['message'] : 'No data available'
        ];
    }

    /**
     * Get sitemaps
     *
     * @return array Result
     */
    public function get_sitemaps()
    {
        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'error' => 'Not authenticated'
            ];
        }

        $site_url = $this->get_site_url();
        $endpoint = self::API_BASE . '/sites/' . urlencode($site_url) . '/sitemaps';

        $response = $this->perform_request('GET', $endpoint);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => $response->get_error_message()
            ];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['sitemap'])) {
            return [
                'success' => true,
                'data' => $body['sitemap']
            ];
        }

        return [
            'success' => false,
            'error' => 'No sitemaps found'
        ];
    }


    /**
     * List all GSC properties/sites for the authenticated account
     * Folosit pentru auto-detectia proprietatii corecte
     */
    public function list_sites()
    {
        if (!$this->oauth->is_authenticated()) {
            return ['success' => false, 'error' => 'Not authenticated'];
        }

        $endpoint = self::API_BASE . '/sites';

        $response = $this->perform_request('GET', $endpoint, ['timeout' => 20]);

        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $code = wp_remote_retrieve_response_code($response);

        if ($code !== 200) {
            return [
                'success' => false,
                'error'   => isset($body['error']['message']) ? $body['error']['message'] : 'HTTP ' . $code,
            ];
        }

        if (isset($body['siteEntry'])) {
            return ['success' => true, 'data' => $body['siteEntry']];
        }

        return ['success' => false, 'error' => 'No sites found'];
    }

    /**
     * Get current configured site URL (for display)
     */
    public function get_configured_site_url()
    {
        return $this->get_site_url();
    }

    /**
     * Submit sitemap
     *
     * @param string $sitemap_url Sitemap URL
     * @return array Result
     */
    public function submit_sitemap($sitemap_url)
    {
        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'error' => 'Not authenticated'
            ];
        }

        $site_url = $this->get_site_url();
        $endpoint = self::API_BASE . '/sites/' . urlencode($site_url) . '/sitemaps/' . urlencode($sitemap_url);

        $response = $this->perform_request('PUT', $endpoint);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'error' => $response->get_error_message()
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 204 || $status_code === 200) {
            return [
                'success' => true,
                'message' => 'Sitemap submitted successfully'
            ];
        }

        return [
            'success' => false,
            'error' => 'Failed to submit sitemap'
        ];
    }

    /**
     * Handle post status change
     *
     * @param string $new_status New status
     * @param string $old_status Old status
     * @param \WP_Post $post Post object
     * @return void
     */
    public function on_post_status_change($new_status, $old_status, $post)
    {
        // Only for products
        if ($post->post_type !== 'product') {
            return;
        }

        // Only when publishing
        if ($new_status !== 'publish') {
            return;
        }

        // Check if GSC auto-submit is enabled
        if (!get_option('ruxoseo_gsc_auto_submit')) {
            return;
        }

        // Submit URL
        $this->submit_url(get_permalink($post->ID));
    }

    /**
     * Log submission
     *
     * @param string $url URL submitted
     * @param string $status Status
     * @param string $error Error message
     * @return void
     */
    private function log_submission($url, $status, $error = '')
    {
        $log = get_option('ruxoseo_gsc_log', []);

        $log[] = [
            'time' => gmdate('Y-m-d H:i:s'),
            'url' => $url,
            'status' => $status,
            'error' => $error
        ];

        // Keep only last 100 entries
        $log = array_slice($log, -100);

        update_option('ruxoseo_gsc_log', $log);
    }

    /**
     * Get Page Stats (Last 90 days)
     *
     * @param string $url URL to get stats for
     * @return array|false Stats or false on error
     */
    public function get_page_stats($url)
    {
        if (!$this->oauth->is_authenticated()) {
            return false;
        }

        // Check cache first (24 hours)
        $cache_key = 'ruxoseo_gsc_stats_' . md5($url);
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            return $cached;
        }

        $params = [
            'startDate' => gmdate('Y-m-d', strtotime('-90 days')),
            'endDate' => gmdate('Y-m-d', strtotime('-2 days')), // GSC data is usually delayed by 2 days
            'dimensions' => ['page'],
            'dimensionFilterGroups' => [
                [
                    'filters' => [
                        [
                            'dimension' => 'page',
                            'operator' => 'EQUALS',
                            'expression' => $url
                        ]
                    ]
                ]
            ],
            'rowLimit' => 1
        ];

        // Fetch aggregate stats
        $result = $this->get_search_analytics($params);

        $stats = [
            'impressions' => 0,
            'clicks' => 0,
            'ctr' => 0,
            'position' => 0,
            'queries' => []
        ];

        if ($result['success'] && !empty($result['data'])) {
            $row = $result['data'][0];
            $stats['impressions'] = $row['impressions'];
            $stats['clicks'] = $row['clicks'];
            $stats['ctr'] = round($row['ctr'] * 100, 2);
            $stats['position'] = round($row['position'], 1);
        }

        // Fetch top queries for this page
        $query_params = [
            'startDate' => gmdate('Y-m-d', strtotime('-90 days')),
            'endDate' => gmdate('Y-m-d', strtotime('-2 days')),
            'dimensions' => ['query'],
            'dimensionFilterGroups' => [
                [
                    'filters' => [
                        [
                            'dimension' => 'page',
                            'operator' => 'EQUALS',
                            'expression' => $url
                        ]
                    ]
                ]
            ],
            'rowLimit' => 10
        ];

        $query_result = $this->get_search_analytics($query_params);

        if ($query_result['success'] && !empty($query_result['data'])) {
            foreach ($query_result['data'] as $row) {
                $stats['queries'][] = [
                    'term' => $row['keys'][0],
                    'clicks' => $row['clicks'],
                    'impressions' => $row['impressions'],
                    'position' => round($row['position'], 1)
                ];
            }
        }

        // Cache for 24 hours
        set_transient($cache_key, $stats, 24 * HOUR_IN_SECONDS);

        return $stats;
    }

    /**
     * Perform a Google API request with automatic token refresh and retry
     *
     * @param string $method HTTP method (GET, POST, PUT, DELETE)
     * @param string $endpoint Full API URL
     * @param array $args wp_remote_request arguments
     * @param bool $retry Whether to retry on 401
     * @return array|\WP_Error Response array or \WP_Error
     */
    private function perform_request($method, $endpoint, $args = [], $retry = true)
    {
        $access_token = $this->oauth->get_access_token();
        if (!$access_token) {
            return new \WP_Error('oauth_error', 'No valid access token available');
        }

        $default_args = [
            'method' => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type' => 'application/json',
            ],
            'timeout' => 30,
        ];

        // Merge headers if provided
        if (isset($args['headers'])) {
            $args['headers'] = array_merge($default_args['headers'], $args['headers']);
        }

        $request_args = wp_parse_args($args, $default_args);
        $response = wp_remote_request($endpoint, $request_args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code === 401 && $retry) {
            // Access token might be invalid. Try to force refresh.
            $new_access_token = $this->oauth->refresh_token();
            if ($new_access_token) {
                // Retry request with the new access token
                $request_args['headers']['Authorization'] = 'Bearer ' . $new_access_token;
                return $this->perform_request($method, $endpoint, $request_args, false);
            } else {
                // Refresh token is invalid/expired. The OAuth class deleted the options.
                return new \WP_Error('oauth_error', 'Session expired. Please reconnect to Google.');
            }
        }

        return $response;
    }

    /**
     * Get submission log
     *
     * @param int $limit Number of entries
     * @return array Log entries
     */
    public function get_log($limit = 50)
    {
        $log = get_option('ruxoseo_gsc_log', []);
        return array_slice($log, -$limit);
    }
}
