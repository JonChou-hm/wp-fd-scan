<?php
/**
 * Google Analytics API Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Analytics class
 */
class Google_Analytics
{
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
    }

    /**
     * Get report data from GA4
     *
     * @param string $property_id GA4 Property ID
     * @return array|false Report data or false on failure
     */
    public function get_report_data($property_id)
    {
        if (empty($property_id)) {
            return false;
        }

        if (!$this->oauth->is_authenticated()) {
            return false;
        }

        // Try cache first
        $cache_key = 'ruxoseo_ga4_report_' . $property_id;
        $cached = get_transient($cache_key);
        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        $token = $this->oauth->get_access_token();
        if (!$token) {
            return false;
        }

        // Fetch Main Stats & Chart (by Date)
        $main_report = $this->run_report($property_id, $token, [
            'dateRanges' => [['startDate' => '30daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'date']],
            'metrics' => [
                ['name' => 'activeUsers'],
                ['name' => 'sessions'],
                ['name' => 'screenPageViews'],
                ['name' => 'conversions'],
                ['name' => 'averageSessionDuration'],
                ['name' => 'bounceRate']
            ]
        ]);

        // Fetch Top Pages
        $pages_report = $this->run_report($property_id, $token, [
            'dateRanges' => [['startDate' => '30daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'pagePath']],
            'metrics' => [['name' => 'screenPageViews']],
            'limit' => 10
        ]);

        // Fetch Top Traffic Sources
        $sources_report = $this->run_report($property_id, $token, [
            'dateRanges' => [['startDate' => '30daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'sessionSource']],
            'metrics' => [['name' => 'sessions']],
            'limit' => 10
        ]);

        // Fetch Devices
        $devices_report = $this->run_report($property_id, $token, [
            'dateRanges' => [['startDate' => '30daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'deviceCategory']],
            'metrics' => [['name' => 'activeUsers']],
            'limit' => 5
        ]);

        // Fetch Countries
        $countries_report = $this->run_report($property_id, $token, [
            'dateRanges' => [['startDate' => '30daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'country']],
            'metrics' => [['name' => 'activeUsers']],
            'limit' => 5
        ]);

        if (!$main_report) {
            return false;
        }

        // Process data
        $processed = $this->process_reports($main_report, $pages_report, $sources_report, $devices_report, $countries_report);

        // Cache for 1 hour
        set_transient($cache_key, $processed, HOUR_IN_SECONDS);

        return $processed;
    }

    /**
     * Send runReport request to GA4 API
     */
    private function run_report($property_id, $token, $body)
    {
        $url = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runReport";

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ],
            'body' => wp_json_encode($body),
            'timeout' => 15
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            if (class_exists('RuxoSEO\Includes\Logger')) {
                \RuxoSEO\Includes\Logger::error("GA4 API request failed: " . $error_message, ['property_id' => $property_id]);
            }
            set_transient('ruxoseo_ga4_last_error', "Eroare rețea WordPress: " . $error_message, 10 * MINUTE_IN_SECONDS);
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $body_raw = wp_remote_retrieve_body($response);
            $body_decoded = json_decode($body_raw, true);
            $error_message = isset($body_decoded['error']['message']) ? $body_decoded['error']['message'] : $body_raw;
            
            if (class_exists('RuxoSEO\Includes\Logger')) {
                \RuxoSEO\Includes\Logger::error("GA4 API error response (HTTP {$code}): " . $error_message, ['property_id' => $property_id]);
            }
            set_transient('ruxoseo_ga4_last_error', "Eroare Google API (HTTP {$code}): " . $error_message, 10 * MINUTE_IN_SECONDS);
            return false;
        }

        delete_transient('ruxoseo_ga4_last_error');
        return json_decode(wp_remote_retrieve_body($response), true);
    }

    /**
     * Process report JSONs into unified format
     */
    private function process_reports($main, $pages, $sources, $devices = null, $countries = null)
    {
        $totals = [
            'users' => 0,
            'sessions' => 0,
            'pageviews' => 0,
            'conversions' => 0,
            'avg_session_duration' => 0,
            'bounce_rate' => 0
        ];
        $chart_data = [];
        $total_duration_weight = 0;
        $total_bounce_weight = 0;

        if (isset($main['rows']) && is_array($main['rows'])) {
            foreach ($main['rows'] as $row) {
                // Dim 0 is date (YYYYMMDD)
                $date_str = isset($row['dimensionValues'][0]['value']) ? $row['dimensionValues'][0]['value'] : '';
                $users = isset($row['metricValues'][0]['value']) ? (int)$row['metricValues'][0]['value'] : 0;
                $sessions = isset($row['metricValues'][1]['value']) ? (int)$row['metricValues'][1]['value'] : 0;
                $pageviews = isset($row['metricValues'][2]['value']) ? (int)$row['metricValues'][2]['value'] : 0;
                $conversions = isset($row['metricValues'][3]['value']) ? (int)$row['metricValues'][3]['value'] : 0;
                $avg_duration = isset($row['metricValues'][4]['value']) ? (float)$row['metricValues'][4]['value'] : 0.0;
                $bounce_rate = isset($row['metricValues'][5]['value']) ? (float)$row['metricValues'][5]['value'] : 0.0;

                // Sum totals
                $totals['users'] += $users;
                $totals['sessions'] += $sessions;
                $totals['pageviews'] += $pageviews;
                $totals['conversions'] += $conversions;

                $total_duration_weight += $avg_duration * $sessions;
                $total_bounce_weight += $bounce_rate * $sessions;

                // Format date for Chart js (e.g. "Jun 26")
                if ($date_str && strlen($date_str) === 8) {
                    $year = substr($date_str, 0, 4);
                    $month = substr($date_str, 4, 2);
                    $day = substr($date_str, 6, 2);
                    $timestamp = strtotime("{$year}-{$month}-{$day}");
                    $formatted_date = date_i18n('M d', $timestamp);
                } else {
                    $formatted_date = $date_str;
                }

                $chart_data[] = [
                    'date' => $formatted_date,
                    'users' => $users,
                    'sessions' => $sessions
                ];
            }
        }

        if ($totals['sessions'] > 0) {
            $totals['avg_session_duration'] = round($total_duration_weight / $totals['sessions'], 1);
            
            $avg_bounce = $total_bounce_weight / $totals['sessions'];
            // If bounce rate is returned as a fraction between 0 and 1, convert to percentage
            if ($avg_bounce > 0 && $avg_bounce <= 1.0) {
                $avg_bounce = $avg_bounce * 100;
            }
            $totals['bounce_rate'] = round($avg_bounce, 1);
        }

        // Sort chart chronologically
        usort($chart_data, function($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });

        // Pages
        $top_pages = [];
        if (isset($pages['rows']) && is_array($pages['rows'])) {
            foreach ($pages['rows'] as $row) {
                $path = isset($row['dimensionValues'][0]['value']) ? $row['dimensionValues'][0]['value'] : '';
                $views = isset($row['metricValues'][0]['value']) ? (int)$row['metricValues'][0]['value'] : 0;
                $top_pages[] = [
                    'path' => $path,
                    'views' => $views
                ];
            }
        }

        // Sources
        $top_sources = [];
        if (isset($sources['rows']) && is_array($sources['rows'])) {
            foreach ($sources['rows'] as $row) {
                $src = isset($row['dimensionValues'][0]['value']) ? $row['dimensionValues'][0]['value'] : '';
                $sess = isset($row['metricValues'][0]['value']) ? (int)$row['metricValues'][0]['value'] : 0;
                $top_sources[] = [
                    'source' => $src,
                    'sessions' => $sess
                ];
            }
        }

        // Devices
        $top_devices = [];
        if ($devices && isset($devices['rows']) && is_array($devices['rows'])) {
            foreach ($devices['rows'] as $row) {
                $device = isset($row['dimensionValues'][0]['value']) ? $row['dimensionValues'][0]['value'] : '';
                $users_count = isset($row['metricValues'][0]['value']) ? (int)$row['metricValues'][0]['value'] : 0;
                $top_devices[] = [
                    'device' => ucfirst($device),
                    'users' => $users_count
                ];
            }
        }

        // Countries
        $top_countries = [];
        if ($countries && isset($countries['rows']) && is_array($countries['rows'])) {
            foreach ($countries['rows'] as $row) {
                $country = isset($row['dimensionValues'][0]['value']) ? $row['dimensionValues'][0]['value'] : '';
                $users_count = isset($row['metricValues'][0]['value']) ? (int)$row['metricValues'][0]['value'] : 0;
                $top_countries[] = [
                    'country' => $country,
                    'users' => $users_count
                ];
            }
        }

        return [
            'totals' => $totals,
            'chart' => $chart_data,
            'pages' => $top_pages,
            'sources' => $top_sources,
            'devices' => $top_devices,
            'countries' => $top_countries
        ];
    }
}
