<?php
/**
 * REST API Endpoints
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SFRAN_REST_API {
    
    /**
     * Initialize REST API
     */
    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }
    
    /**
     * Register REST routes
     */
    public static function register_routes() {
        // Summary stats endpoint
        register_rest_route('sfran/v1', '/summary', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_summary'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_summary_args()
        ]);
        
        // Top content endpoint
        register_rest_route('sfran/v1', '/top-content', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_top_content'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_top_content_args()
        ]);
        
        // Traffic sources endpoint
        register_rest_route('sfran/v1', '/traffic-sources', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_traffic_sources'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_traffic_sources_args()
        ]);
        
        // Time series endpoint (daily views/visitors/sessions for charts)
        register_rest_route('sfran/v1', '/time-series', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_time_series'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_time_series_args()
        ]);
        
        // Campaign performance endpoint
        register_rest_route('sfran/v1', '/campaigns', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_campaigns'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_range_args()
        ]);
        
        // Entry pages endpoint
        register_rest_route('sfran/v1', '/entry-pages', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_entry_pages'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);
        
        // Exit pages endpoint
        register_rest_route('sfran/v1', '/exit-pages', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_exit_pages'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);
        
        // Top referrers (individual domains) endpoint
        register_rest_route('sfran/v1', '/referrers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_referrers'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);
        
        // Device breakdown endpoint
        register_rest_route('sfran/v1', '/devices', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_devices'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_range_args()
        ]);
        
        // Browser and OS breakdown endpoint
        register_rest_route('sfran/v1', '/browsers', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_browsers'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);
        
        // Geographic breakdown endpoint
        register_rest_route('sfran/v1', '/geographic', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_geographic'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);

        // Bulk endpoint — returns all data types in a single request (used by Hub)
        register_rest_route('sfran/v1', '/bulk', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_bulk'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_limit_args()
        ]);

        // Daily endpoint — returns per-day snapshots for Hub permanent storage
        register_rest_route('sfran/v1', '/daily', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_daily'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_date_range_args()
        ]);

        // Online now endpoint — returns current active visitor count
        register_rest_route('sfran/v1', '/online-now', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_online_now'],
            'permission_callback' => [__CLASS__, 'check_permission'],
            'args' => self::get_online_now_args()
        ]);
    }
    
    /**
     * Get time series args
     */
    private static function get_time_series_args() {
        return [
            'start_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'end_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ]
        ];
    }
    
    /**
     * Check permission
     */
    public static function check_permission($request) {
        // For REST API requests, WordPress authenticates via Application Passwords
        $user = wp_get_current_user();
        
        // Check if user is authenticated (works for both session cookies and Application Passwords)
        if (!$user || !$user->exists() || $user->ID === 0) {
            return new WP_Error(
                'rest_not_logged_in',
                __('You must be logged in to access analytics data.', 'sfr-analytics'),
                ['status' => 401]
            );
        }
        
        // Check if user has manage_options capability
        if (!current_user_can('manage_options')) {
            return new WP_Error(
                'rest_forbidden',
                __('You do not have permission to access analytics data.', 'sfr-analytics'),
                ['status' => 403]
            );
        }
        
        return true;
    }
    
    /**
     * Get summary args
     */
    private static function get_summary_args() {
        return [
            'start_date' => [
                'required' => true,
                'type' => 'string',
                'format' => 'date',
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'end_date' => [
                'required' => true,
                'type' => 'string',
                'format' => 'date',
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'compare' => [
                'required' => false,
                'type' => 'boolean',
                'default' => false,
                'sanitize_callback' => 'rest_sanitize_boolean'
            ]
        ];
    }
    
    /**
     * Get top content args
     */
    private static function get_top_content_args() {
        return [
            'start_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'end_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'limit' => [
                'required' => false,
                'type' => 'integer',
                'default' => 10,
                'minimum' => 1,
                'maximum' => 100,
                'sanitize_callback' => 'absint'
            ],
            'post_type' => [
                'required' => false,
                'type' => 'string',
                'sanitize_callback' => 'sanitize_key'
            ],
            'offset' => [
                'required' => false,
                'type' => 'integer',
                'default' => 0,
                'minimum' => 0,
                'sanitize_callback' => 'absint'
            ]
        ];
    }
    
    /**
     * Get traffic sources args
     */
    private static function get_traffic_sources_args() {
        return [
            'start_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'end_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'limit' => [
                'required' => false,
                'type' => 'integer',
                'default' => 10,
                'maximum' => 100,
                'sanitize_callback' => 'absint'
            ]
        ];
    }
    
    /**
     * Validate date
     */
    public static function validate_date($param, $request, $key) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $param)) {
            return new WP_Error(
                'invalid_date_format',
                __('Date must be in YYYY-MM-DD format.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $date = DateTime::createFromFormat('Y-m-d', $param);
        if (!$date || $date->format('Y-m-d') !== $param) {
            return new WP_Error(
                'invalid_date',
                __('Invalid date provided.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        // Check date isn't too far in the future
        $date_timestamp = strtotime($param);
        $max_future = time() + 86400; // Allow 1 day in future for timezone issues
        
        if ($date_timestamp > $max_future) {
            return new WP_Error(
                'invalid_date_future',
                __('Date cannot be more than 1 day in the future.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        return true;
    }
    
    /**
     * Get summary stats
     */
    public static function get_summary($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $compare = $request->get_param('compare');
        
        // Validate date range
        if (strtotime($end_date) < strtotime($start_date)) {
            return new WP_Error(
                'invalid_date_range',
                __('End date must be after start date.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        // Limit date range to prevent excessive queries
        $days_diff = (strtotime($end_date) - strtotime($start_date)) / 86400;
        if ($days_diff > 365) {
            return new WP_Error(
                'date_range_too_large',
                __('Date range cannot exceed 365 days.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $stats = sfran_calculate_summary_stats($start_date, $end_date, $compare);
        
        return rest_ensure_response([
            'success' => true,
            'data' => $stats,
            'timestamp' => current_time('c')
        ]);
    }
    
    /**
     * Get top content
     */
    public static function get_top_content($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        $offset = $request->get_param('offset');
        $post_type = $request->get_param('post_type');
        
        // Validate date range
        if (strtotime($end_date) < strtotime($start_date)) {
            return new WP_Error(
                'invalid_date_range',
                __('End date must be after start date.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $posts = sfran_get_top_content($start_date, $end_date, $limit, $offset, $post_type);
        
        // Format response
        $formatted = [];
        foreach ($posts as $post) {
            $formatted[] = [
                'post_id' => intval($post->post_id),
                'title' => $post->post_title ?: __('(No Title)', 'sfr-analytics'),
                'views' => intval($post->views),
                'visitors' => intval($post->visitors),
                'url' => get_permalink($post->post_id)
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => [
                'posts' => $formatted,
                'total' => count($formatted),
                'has_more' => count($formatted) >= $limit
            ]
        ]);
    }
    
    /**
     * Get traffic sources
     */
    public static function get_traffic_sources($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        // Validate date range
        if (strtotime($end_date) < strtotime($start_date)) {
            return new WP_Error(
                'invalid_date_range',
                __('End date must be after start date.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $sources = sfran_get_traffic_sources($start_date, $end_date, $limit);
        
        // Calculate total for percentages
        $total_visits = array_sum(wp_list_pluck($sources, 'visits'));
        
        // Format response
        $formatted = [];
        foreach ($sources as $source) {
            $formatted[] = [
                'referrer' => $source->referrer,
                'visits' => intval($source->visits),
                'visitors' => intval($source->visitors),
                'percentage' => $total_visits > 0 
                    ? round(($source->visits / $total_visits) * 100, 2)
                    : 0
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => [
                'sources' => $formatted,
                'total_visits' => $total_visits
            ]
        ]);
    }
    
    /**
     * Shared args: date range only
     */
    private static function get_date_range_args() {
        return [
            'start_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
            'end_date' => [
                'required' => true,
                'validate_callback' => [__CLASS__, 'validate_date'],
                'sanitize_callback' => 'sanitize_text_field'
            ],
        ];
    }
    
    /**
     * Shared args: date range + limit
     */
    private static function get_date_limit_args() {
        return array_merge(self::get_date_range_args(), [
            'limit' => [
                'required' => false,
                'type' => 'integer',
                'default' => 10,
                'minimum' => 1,
                'maximum' => 100,
                'sanitize_callback' => 'absint'
            ],
        ]);
    }

    /**
     * Shared args: online now window.
     */
    private static function get_online_now_args() {
        return [
            'window' => [
                'required' => false,
                'type' => 'integer',
                'default' => 5,
                'minimum' => 1,
                'maximum' => 30,
                'sanitize_callback' => 'absint'
            ],
        ];
    }
    
    /**
     * Get time series (daily views, visitors, sessions)
     */
    public static function get_time_series($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        // Validate date range
        if (strtotime($end_date) < strtotime($start_date)) {
            return new WP_Error(
                'invalid_date_range',
                __('End date must be after start date.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $days_diff = (strtotime($end_date) - strtotime($start_date)) / 86400;
        if ($days_diff > 365) {
            return new WP_Error(
                'date_range_too_large',
                __('Date range cannot exceed 365 days.', 'sfr-analytics'),
                ['status' => 400]
            );
        }
        
        $rows = sfran_get_time_series($start_date, $end_date);
        
        $formatted = [];
        foreach ($rows as $row) {
            $formatted[] = [
                'date' => $row->date,
                'views' => intval($row->views),
                'visitors' => intval($row->visitors),
                'sessions' => intval($row->sessions),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => [
                'series' => $formatted,
            ]
        ]);
    }
    
    /**
     * Get campaign performance stats
     */
    public static function get_campaigns($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        if (!function_exists('sfran_get_campaign_stats')) {
            return rest_ensure_response(['success' => true, 'data' => ['campaigns' => []]]);
        }
        
        $campaigns = sfran_get_campaign_stats($start_date, $end_date);
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['campaigns' => $campaigns]
        ]);
    }
    
    /**
     * Get entry pages
     */
    public static function get_entry_pages($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        if (!function_exists('sfran_get_entry_pages')) {
            return rest_ensure_response(['success' => true, 'data' => ['pages' => []]]);
        }
        
        $pages = sfran_get_entry_pages($start_date, $end_date, $limit);
        $formatted = [];
        foreach ($pages as $page) {
            $post = get_post($page->post_id);
            $formatted[] = [
                'post_id' => intval($page->post_id),
                'title' => $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics'),
                'url' => get_permalink($page->post_id),
                'entries' => intval($page->entries),
                'visitors' => intval($page->unique_visitors),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['pages' => $formatted]
        ]);
    }
    
    /**
     * Get exit pages
     */
    public static function get_exit_pages($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        if (!function_exists('sfran_get_exit_pages')) {
            return rest_ensure_response(['success' => true, 'data' => ['pages' => []]]);
        }
        
        $pages = sfran_get_exit_pages($start_date, $end_date, $limit);
        $formatted = [];
        foreach ($pages as $page) {
            $post = get_post($page->post_id);
            $formatted[] = [
                'post_id' => intval($page->post_id),
                'title' => $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics'),
                'url' => get_permalink($page->post_id),
                'exits' => intval($page->exits),
                'visitors' => intval($page->unique_visitors),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['pages' => $formatted]
        ]);
    }
    
    /**
     * Get top referrers (individual domains)
     */
    public static function get_referrers($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        if (!function_exists('sfran_get_top_referrers')) {
            return rest_ensure_response(['success' => true, 'data' => ['referrers' => []]]);
        }
        
        $referrers = sfran_get_top_referrers($start_date, $end_date, $limit);
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['referrers' => $referrers]
        ]);
    }
    
    /**
     * Get device breakdown
     */
    public static function get_devices($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        
        if (!function_exists('sfran_get_device_breakdown')) {
            return rest_ensure_response(['success' => true, 'data' => ['devices' => []]]);
        }
        
        $devices = sfran_get_device_breakdown($start_date, $end_date);
        $formatted = [];
        foreach ($devices as $device) {
            $formatted[] = [
                'device_type' => $device->device_type,
                'views' => intval($device->views),
                'visitors' => intval($device->visitors),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['devices' => $formatted]
        ]);
    }
    
    /**
     * Get browser and OS breakdown
     */
    public static function get_browsers($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        $browsers = function_exists('sfran_get_browser_breakdown') ? sfran_get_browser_breakdown($start_date, $end_date, $limit) : [];
        $os_list = function_exists('sfran_get_os_breakdown') ? sfran_get_os_breakdown($start_date, $end_date, $limit) : [];
        
        $formatted_browsers = [];
        foreach ($browsers as $b) {
            $formatted_browsers[] = [
                'browser' => $b->browser,
                'views' => intval($b->views),
                'visitors' => intval($b->visitors),
            ];
        }
        
        $formatted_os = [];
        foreach ($os_list as $o) {
            $formatted_os[] = [
                'os' => $o->os,
                'views' => intval($o->views),
                'visitors' => intval($o->visitors),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => [
                'browsers' => $formatted_browsers,
                'operating_systems' => $formatted_os,
            ]
        ]);
    }
    
    /**
     * Get geographic breakdown
     */
    public static function get_geographic($request) {
        $start_date = $request->get_param('start_date');
        $end_date = $request->get_param('end_date');
        $limit = $request->get_param('limit');
        
        if (!function_exists('sfran_get_geographic_breakdown')) {
            return rest_ensure_response(['success' => true, 'data' => ['countries' => []]]);
        }
        
        $countries = sfran_get_geographic_breakdown($start_date, $end_date, $limit);
        $formatted = [];
        foreach ($countries as $c) {
            $formatted[] = [
                'country_code' => $c->country_code,
                'views' => intval($c->views),
                'visitors' => intval($c->visitors),
            ];
        }
        
        return rest_ensure_response([
            'success' => true,
            'data' => ['countries' => $formatted]
        ]);
    }

    /**
     * Bulk endpoint — returns all analytics data types in a single request.
     * Used by SFR Analytics Hub to avoid 13 sequential HTTP calls.
     */
    public static function get_bulk($request) {
        $start_date = $request->get_param('start_date');
        $end_date   = $request->get_param('end_date');
        $limit      = $request->get_param('limit') ?: 10;

        // Validate date range
        if (strtotime($end_date) < strtotime($start_date)) {
            return new WP_Error('invalid_date_range', __('End date must be after start date.', 'sfr-analytics'), ['status' => 400]);
        }
        $days_diff = (strtotime($end_date) - strtotime($start_date)) / 86400;
        if ($days_diff > 365) {
            return new WP_Error('date_range_too_large', __('Date range cannot exceed 365 days.', 'sfr-analytics'), ['status' => 400]);
        }

        $result = [];

        // 1. Summary
        $result['summary'] = sfran_calculate_summary_stats($start_date, $end_date, false);

        // 2. Top content
        $top_content_raw = sfran_get_top_content($start_date, $end_date, $limit, 0, '');
        $top_content = [];
        foreach ($top_content_raw as $post) {
            $top_content[] = [
                'post_id'  => intval($post->post_id),
                'title'    => $post->post_title ?: __('(No Title)', 'sfr-analytics'),
                'views'    => intval($post->views),
                'visitors' => intval($post->visitors),
                'url'      => get_permalink($post->post_id),
            ];
        }
        $result['top_content'] = ['posts' => $top_content, 'total' => count($top_content)];

        // 3. Traffic sources (both limit=10 for table and limit=15 for chart)
        $sources_10 = sfran_get_traffic_sources($start_date, $end_date, $limit);
        $sources_15 = sfran_get_traffic_sources($start_date, $end_date, 15);
        $fmt_sources = function ($sources) {
            $total = array_sum(wp_list_pluck($sources, 'visits'));
            $out = [];
            foreach ($sources as $s) {
                $out[] = [
                    'referrer'   => $s->referrer,
                    'visits'     => intval($s->visits),
                    'visitors'   => intval($s->visitors),
                    'percentage' => $total > 0 ? round(($s->visits / $total) * 100, 2) : 0,
                ];
            }
            return ['sources' => $out, 'total_visits' => $total];
        };
        $result['traffic_sources']    = $fmt_sources($sources_10);
        $result['traffic_sources_15'] = $fmt_sources($sources_15);

        // 4. Time series
        $ts_rows = function_exists('sfran_get_time_series') ? sfran_get_time_series($start_date, $end_date) : [];
        $ts_formatted = [];
        foreach ($ts_rows as $row) {
            $ts_formatted[] = [
                'date'     => $row->date,
                'views'    => intval($row->views),
                'visitors' => intval($row->visitors),
                'sessions' => intval($row->sessions),
            ];
        }
        $result['time_series'] = ['series' => $ts_formatted];

        // 5. Campaigns
        $result['campaigns'] = ['campaigns' => function_exists('sfran_get_campaign_stats') ? sfran_get_campaign_stats($start_date, $end_date) : []];

        // 6. Entry pages
        $entry_raw = function_exists('sfran_get_entry_pages') ? sfran_get_entry_pages($start_date, $end_date, $limit) : [];
        $entry_fmt = [];
        foreach ($entry_raw as $page) {
            $post = get_post($page->post_id);
            $entry_fmt[] = [
                'post_id'  => intval($page->post_id),
                'title'    => $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics'),
                'url'      => get_permalink($page->post_id),
                'entries'  => intval($page->entries),
                'visitors' => intval($page->unique_visitors),
            ];
        }
        $result['entry_pages'] = ['pages' => $entry_fmt];

        // 7. Exit pages
        $exit_raw = function_exists('sfran_get_exit_pages') ? sfran_get_exit_pages($start_date, $end_date, $limit) : [];
        $exit_fmt = [];
        foreach ($exit_raw as $page) {
            $post = get_post($page->post_id);
            $exit_fmt[] = [
                'post_id'  => intval($page->post_id),
                'title'    => $post ? $post->post_title : __('(Deleted Post)', 'sfr-analytics'),
                'url'      => get_permalink($page->post_id),
                'exits'    => intval($page->exits),
                'visitors' => intval($page->unique_visitors),
            ];
        }
        $result['exit_pages'] = ['pages' => $exit_fmt];

        // 8. Referrers
        $result['referrers'] = ['referrers' => function_exists('sfran_get_top_referrers') ? sfran_get_top_referrers($start_date, $end_date, 20) : []];

        // 9. Devices
        $devices_raw = function_exists('sfran_get_device_breakdown') ? sfran_get_device_breakdown($start_date, $end_date) : [];
        $devices_fmt = [];
        foreach ($devices_raw as $d) {
            $devices_fmt[] = [
                'device_type' => $d->device_type,
                'views'       => intval($d->views),
                'visitors'    => intval($d->visitors),
            ];
        }
        $result['devices'] = ['devices' => $devices_fmt];

        // 10. Browsers & OS
        $browsers_raw = function_exists('sfran_get_browser_breakdown') ? sfran_get_browser_breakdown($start_date, $end_date, $limit) : [];
        $os_raw       = function_exists('sfran_get_os_breakdown') ? sfran_get_os_breakdown($start_date, $end_date, $limit) : [];
        $browsers_fmt = [];
        foreach ($browsers_raw as $b) {
            $browsers_fmt[] = ['browser' => $b->browser, 'views' => intval($b->views), 'visitors' => intval($b->visitors)];
        }
        $os_fmt = [];
        foreach ($os_raw as $o) {
            $os_fmt[] = ['os' => $o->os, 'views' => intval($o->views), 'visitors' => intval($o->visitors)];
        }
        $result['browsers'] = ['browsers' => $browsers_fmt, 'operating_systems' => $os_fmt];

        // 11. Geographic
        $geo_raw = function_exists('sfran_get_geographic_breakdown') ? sfran_get_geographic_breakdown($start_date, $end_date, 15) : [];
        $geo_fmt = [];
        foreach ($geo_raw as $c) {
            $geo_fmt[] = ['country_code' => $c->country_code, 'views' => intval($c->views), 'visitors' => intval($c->visitors)];
        }
        $result['geographic'] = ['countries' => $geo_fmt];

        return rest_ensure_response([
            'success'   => true,
            'data'      => $result,
            'timestamp' => current_time('c'),
        ]);
    }

    /**
     * Daily endpoint — returns per-day snapshots for Hub permanent storage.
     *
     * Runs ~10 GROUP BY DATE queries (efficient) and returns all data types per day.
     * Used by the Hub sync engine to fetch and store daily data incrementally.
     *
     * @param WP_REST_Request $request Request object
     * @return WP_REST_Response|WP_Error Response
     */
    public static function get_daily( $request ) {
        $start_date = $request->get_param( 'start_date' );
        $end_date   = $request->get_param( 'end_date' );

        // Validate date range
        if ( strtotime( $end_date ) < strtotime( $start_date ) ) {
            return new WP_Error( 'invalid_date_range', __( 'End date must be after start date.', 'sfr-analytics' ), [ 'status' => 400 ] );
        }
        $days_diff = ( strtotime( $end_date ) - strtotime( $start_date ) ) / 86400;
        if ( $days_diff > 365 ) {
            return new WP_Error( 'date_range_too_large', __( 'Date range cannot exceed 365 days.', 'sfr-analytics' ), [ 'status' => 400 ] );
        }

        $data = sfran_get_daily_breakdown( $start_date, $end_date );

        return rest_ensure_response( [
            'success'    => true,
            'days'       => $data,
            'start_date' => $start_date,
            'end_date'   => $end_date,
            'timestamp'  => current_time( 'c' ),
        ] );
    }

    /**
     * Get online now active visitor count.
     *
     * "Online now" is defined as unique verified visitors active in the
     * most recent N-minute window (default 5, max 30).
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public static function get_online_now( $request ) {
        global $wpdb;

        $window_minutes = absint( $request->get_param( 'window' ) );
        if ( $window_minutes < 1 ) {
            $window_minutes = 5;
        } elseif ( $window_minutes > 30 ) {
            $window_minutes = 30;
        }

        $cutoff_dt = current_datetime();
        $cutoff_dt = $cutoff_dt->modify( '-' . $window_minutes . ' minutes' );
        $cutoff = $cutoff_dt->format( 'Y-m-d H:i:s' );

        $table = $wpdb->prefix . 'sfran_analytics';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Controlled custom table query; table name from $wpdb->prefix, cutoff value is prepared.
        $online_now = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash)
                 FROM {$table}
                 WHERE is_bot = 0
                   AND viewed_at >= %s",
                $cutoff
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        return rest_ensure_response( [
            'success' => true,
            'data' => [
                'online_now' => $online_now,
                'window_minutes' => $window_minutes,
                'generated_at' => current_time( 'mysql' ),
            ],
        ] );
    }
}
