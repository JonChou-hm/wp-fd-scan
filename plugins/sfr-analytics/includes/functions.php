<?php
/**
 * Helper Functions
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get cached value or compute and cache it
 * 
 * Uses WordPress transients for short-lived dashboard query caching.
 * Cache is automatically invalidated after 5 minutes.
 * 
 * @param string $key Cache key
 * @param callable $callback Function to compute the value
 * @param int $expiration Cache duration in seconds (default 300 = 5 minutes)
 * @return mixed Cached or freshly computed value
 */
function sfran_cache_get($key, $callback, $expiration = 300) {
    $cache_key = 'sfran_' . md5($key);
    $cached = get_transient($cache_key);
    
    if ($cached !== false) {
        return $cached;
    }
    
    $value = $callback();
    set_transient($cache_key, $value, $expiration);
    
    return $value;
}

/**
 * Clear all SFR Analytics transient caches
 */
function sfran_clear_cache() {
    delete_transient('sfran_storage_stats');

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Clearing transients requires direct query
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_sfran_%' OR option_name LIKE '_transient_timeout_sfran_%'");
}

/**
 * Check if an IP address matches a CIDR range
 * 
 * Supports both IPv4 (e.g. 192.168.1.0/24) and IPv6 CIDR notation.
 * If no prefix length is given, treats as a single IP match.
 * 
 * @param string $ip     The IP address to check
 * @param string $cidr   The CIDR range (e.g. 10.0.0.0/8, 192.168.1.0/24)
 * @return bool True if IP is within the CIDR range
 */
function sfran_ip_in_cidr($ip, $cidr) {
    // If no CIDR notation, do exact match
    if (strpos($cidr, '/') === false) {
        return $ip === $cidr;
    }

    list($range_ip, $prefix_len) = explode('/', $cidr, 2);
    $prefix_len = (int) $prefix_len;

    // Convert both IPs to binary
    $ip_bin = @inet_pton($ip);
    $range_bin = @inet_pton($range_ip);

    if ($ip_bin === false || $range_bin === false) {
        return false;
    }

    // Must be same address family (IPv4 vs IPv6)
    if (strlen($ip_bin) !== strlen($range_bin)) {
        return false;
    }

    // Validate prefix length
    $max_bits = strlen($ip_bin) * 8; // 32 for IPv4, 128 for IPv6
    if ($prefix_len < 0 || $prefix_len > $max_bits) {
        return false;
    }

    // Build the bitmask
    $mask = str_repeat('f', (int) ($prefix_len / 4));
    $remainder = $prefix_len % 4;
    if ($remainder > 0) {
        $hex_map = [0 => '0', 1 => '8', 2 => 'c', 3 => 'e'];
        $mask .= $hex_map[$remainder];
    }
    $mask = str_pad($mask, $max_bits / 4, '0');
    $mask_bin = pack('H*', $mask);

    // Compare masked addresses
    return ($ip_bin & $mask_bin) === ($range_bin & $mask_bin);
}

/**
 * Check if an IP address is in the exclusion list
 * 
 * Supports exact IPs and CIDR ranges.
 * 
 * @param string $ip           The IP address to check
 * @param array  $exclude_ips  Array of IPs and/or CIDR ranges
 * @return bool True if IP should be excluded
 */
function sfran_is_ip_excluded($ip, $exclude_ips) {
    if (empty($exclude_ips) || empty($ip)) {
        return false;
    }

    foreach ($exclude_ips as $entry) {
        $entry = trim($entry);
        if (empty($entry)) {
            continue;
        }
        if (sfran_ip_in_cidr($ip, $entry)) {
            return true;
        }
    }

    return false;
}

/**
 * Get client IP address
 */
function sfran_get_client_ip() {
    $ip = '';
    
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // Check for multiple IPs (proxy chain)
        $forwarded = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
        $ips = explode(',', $forwarded);
        $ip = trim($ips[0]);
    } else {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    }
    
    // Validate IP
    $ip = filter_var($ip, FILTER_VALIDATE_IP);
    
    return $ip ?: '0.0.0.0';
}

/**
 * Calculate summary stats
 */
function sfran_calculate_summary_stats($start_date, $end_date, $include_comparison = false) {
    global $wpdb;
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    // Use transient caching for dashboard performance (5 minute TTL)
    $cache_key = 'sfran_' . md5('summary_' . $start_date . '_' . $end_date . '_' . ($include_comparison ? '1' : '0'));
    $cached = get_transient($cache_key);
    if ($cached !== false) {
        return $cached;
    }
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Main query - use single query with conditional aggregation
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $stats = $wpdb->get_row($wpdb->prepare(
        "SELECT 
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors,
            COUNT(DISTINCT session_hash) as sessions,
            COUNT(CASE WHEN is_bot = 0 THEN 1 END) * 100.0 / GREATEST(COUNT(*), 1) as human_percentage
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    $result = [
        'views' => intval($stats->views ?? 0),
        'visitors' => intval($stats->visitors ?? 0),
        'sessions' => intval($stats->sessions ?? 0),
        'human_percentage' => round(floatval($stats->human_percentage ?? 0), 1),
        'verified_percentage' => 100
    ];
    
    // Comparison period if requested
    if ($include_comparison) {
        $days_diff = (strtotime($end_date) - strtotime($start_date)) / 86400;
        $compare_start = gmdate('Y-m-d', strtotime($start_date . " -{$days_diff} days"));
        $compare_end = gmdate('Y-m-d', strtotime($end_date . " -{$days_diff} days"));
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
        $compare_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as views,
                COUNT(DISTINCT visitor_hash) as visitors,
                COUNT(DISTINCT session_hash) as sessions
            FROM {$table}
            WHERE viewed_at BETWEEN %s AND %s
            AND is_verified = 1",
            $compare_start . ' 00:00:00',
            $compare_end . ' 23:59:59'
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        $prev_views = intval($compare_stats->views ?? 0);
        $prev_visitors = intval($compare_stats->visitors ?? 0);
        $prev_sessions = intval($compare_stats->sessions ?? 0);
        
        $result['comparison'] = [
            'views_change' => $prev_views > 0 
                ? round((($result['views'] - $prev_views) / $prev_views) * 100, 1)
                : 0,
            'visitors_change' => $prev_visitors > 0
                ? round((($result['visitors'] - $prev_visitors) / $prev_visitors) * 100, 1)
                : 0,
            'sessions_change' => $prev_sessions > 0
                ? round((($result['sessions'] - $prev_sessions) / $prev_sessions) * 100, 1)
                : 0
        ];
    }
    
    // Cache result for 5 minutes
    set_transient($cache_key, $result, 300);
    
    return $result;
}

/**
 * Get top content
 */
function sfran_get_top_content($start_date, $end_date, $limit = 10, $offset = 0, $post_type = null) {
    global $wpdb;
    
    $limit = min($limit, 100); // Cap at 100
    $offset = max(0, intval($offset));
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    $post_type = $post_type ? sanitize_key($post_type) : null;
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $posts_table = $wpdb->posts;
    
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    if ($post_type) {
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are safe (from $wpdb->prefix and $wpdb->posts)
        $query = $wpdb->prepare(
            "SELECT 
                a.post_id,
                p.post_title,
                COUNT(*) as views,
                COUNT(DISTINCT a.visitor_hash) as visitors
            FROM {$table} a
            LEFT JOIN {$posts_table} p ON a.post_id = p.ID
            WHERE a.viewed_at BETWEEN %s AND %s
            AND a.is_verified = 1
            AND a.post_type = %s
            GROUP BY a.post_id
            ORDER BY views DESC
            LIMIT %d OFFSET %d",
            $start_datetime,
            $end_datetime,
            $post_type,
            $limit,
            $offset
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    } else {
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are safe (from $wpdb->prefix and $wpdb->posts)
        $query = $wpdb->prepare(
            "SELECT 
                a.post_id,
                p.post_title,
                COUNT(*) as views,
                COUNT(DISTINCT a.visitor_hash) as visitors
            FROM {$table} a
            LEFT JOIN {$posts_table} p ON a.post_id = p.ID
            WHERE a.viewed_at BETWEEN %s AND %s
            AND a.is_verified = 1
            GROUP BY a.post_id
            ORDER BY views DESC
            LIMIT %d OFFSET %d",
            $start_datetime,
            $end_datetime,
            $limit,
            $offset
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    }
    
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above, custom table requires direct query
    return $wpdb->get_results($query);
}

/**
 * Get traffic sources
 */
function sfran_get_traffic_sources($start_date, $end_date, $limit = 10) {
    global $wpdb;
    
    $limit = min($limit, 100);
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            referrer,
            COUNT(*) as visits,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        AND referrer IS NOT NULL
        AND referrer != ''
        GROUP BY referrer
        ORDER BY visits DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get time series data for charts (daily breakdown)
 */
function sfran_get_time_series($start_date, $end_date) {
    global $wpdb;
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            DATE(viewed_at) as date,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors,
            COUNT(DISTINCT session_hash) as sessions
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY DATE(viewed_at)
        ORDER BY date ASC",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get device type breakdown
 */
function sfran_get_device_breakdown($start_date, $end_date) {
    global $wpdb;
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            device_type,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY device_type
        ORDER BY views DESC",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get expanded traffic sources (grouped by type)
 */
function sfran_get_expanded_traffic_sources($start_date, $end_date) {
    global $wpdb;
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Get all referrers
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $referrers = $wpdb->get_results($wpdb->prepare(
        "SELECT 
            referrer,
            COUNT(*) as visits,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        AND referrer IS NOT NULL
        AND referrer != ''
        GROUP BY referrer
        ORDER BY visits DESC",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    // Also get direct traffic count
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $direct = $wpdb->get_row($wpdb->prepare(
        "SELECT 
            COUNT(*) as visits,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        AND (referrer IS NULL OR referrer = '')",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    // Group referrers by type
    $grouped = [
        'direct' => [
            'type' => 'Direct',
            'visits' => intval($direct->visits ?? 0),
            'visitors' => intval($direct->visitors ?? 0),
            'sources' => []
        ],
        'onsite' => [
            'type' => 'On-site',
            'visits' => 0,
            'visitors' => 0,
            'sources' => []
        ],
        'search' => [
            'type' => 'Search Engines',
            'visits' => 0,
            'visitors' => 0,
            'sources' => []
        ],
        'social' => [
            'type' => 'Social Media',
            'visits' => 0,
            'visitors' => 0,
            'sources' => []
        ],
        'referral' => [
            'type' => 'Referral Sites',
            'visits' => 0,
            'visitors' => 0,
            'sources' => []
        ]
    ];

    $own_host = function_exists( 'sfran_get_own_referrer_host' ) ? sfran_get_own_referrer_host() : '';
    
    foreach ($referrers as $ref) {
        $parsed = wp_parse_url($ref->referrer);
        $domain = isset($parsed['host']) ? $parsed['host'] : '';
        if (empty($domain)) {
            // If parsing failed, try to extract domain manually
            $domain = preg_replace('#^https?://#', '', $ref->referrer);
            $domain = preg_replace('#/.*$#', '', $domain);
            if (empty($domain)) {
                continue;
            }
        }

        $domain_lower = function_exists( 'sfran_normalize_referrer_host' )
            ? sfran_normalize_referrer_host( $domain )
            : strtolower( $domain );

        if ( $own_host && $domain_lower === $own_host ) {
            $grouped['onsite']['visits'] += intval($ref->visits);
            $grouped['onsite']['visitors'] += intval($ref->visitors);
            $grouped['onsite']['sources'][] = $ref;
            continue;
        }

        if ( function_exists( 'sfran_referrer_is_search' ) && sfran_referrer_is_search( $domain_lower ) ) {
            $grouped['search']['visits'] += intval($ref->visits);
            $grouped['search']['visitors'] += intval($ref->visitors);
            $grouped['search']['sources'][] = $ref;
        } elseif ( function_exists( 'sfran_referrer_is_social' ) && sfran_referrer_is_social( $domain_lower ) ) {
            $grouped['social']['visits'] += intval($ref->visits);
            $grouped['social']['visitors'] += intval($ref->visitors);
            $grouped['social']['sources'][] = $ref;
        } else {
            $grouped['referral']['visits'] += intval($ref->visits);
            $grouped['referral']['visitors'] += intval($ref->visitors);
            $grouped['referral']['sources'][] = $ref;
        }
    }
    
    // Remove empty groups and sort by visits
    $result = array_filter($grouped, function($group) {
        return $group['visits'] > 0;
    });
    
    // Sort by visits descending
    uasort($result, function($a, $b) {
        return $b['visits'] - $a['visits'];
    });
    
    return $result;
}

/**
 * Get geographic breakdown by country
 */
function sfran_get_geographic_breakdown($start_date, $end_date, $limit = 15) {
    global $wpdb;
    
    $limit = min($limit, 50);
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            COALESCE(NULLIF(country_code, ''), 'Unknown') as country_code,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY COALESCE(NULLIF(country_code, ''), 'Unknown')
        ORDER BY views DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get entry pages (first page in session)
 */
function sfran_get_entry_pages($start_date, $end_date, $limit = 10) {
    global $wpdb;
    
    $limit = min($limit, 50);
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Check if is_entry column exists
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $column_exists = $wpdb->get_results($wpdb->prepare(
        "SHOW COLUMNS FROM {$table} LIKE %s",
        'is_entry'
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    if (empty($column_exists)) {
        // Column doesn't exist yet, return empty array
        return [];
    }
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            a.post_id,
            COUNT(*) as entries,
            COUNT(DISTINCT a.visitor_hash) as unique_visitors
        FROM {$table} a
        WHERE a.viewed_at BETWEEN %s AND %s
        AND a.is_verified = 1
        AND a.is_entry = 1
        GROUP BY a.post_id
        ORDER BY entries DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get exit pages (last page in session)
 */
function sfran_get_exit_pages($start_date, $end_date, $limit = 10) {
    global $wpdb;
    
    $limit = min($limit, 50);
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            a.post_id,
            COUNT(*) as exits,
            COUNT(DISTINCT a.visitor_hash) as unique_visitors
        FROM {$table} a
        WHERE a.viewed_at BETWEEN %s AND %s
        AND a.is_verified = 1
        AND a.is_exit = 1
        GROUP BY a.post_id
        ORDER BY exits DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get browser breakdown
 */
function sfran_get_browser_breakdown($start_date, $end_date, $limit = 10) {
    global $wpdb;
    
    $limit = min($limit, 50);
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            COALESCE(NULLIF(browser, ''), 'Unknown') as browser,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY COALESCE(NULLIF(browser, ''), 'Unknown')
        ORDER BY views DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get OS breakdown
 */
function sfran_get_os_breakdown($start_date, $end_date, $limit = 10) {
    global $wpdb;
    
    $limit = min($limit, 50);
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    return $wpdb->get_results($wpdb->prepare(
        "SELECT 
            COALESCE(NULLIF(os, ''), 'Unknown') as os,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY COALESCE(NULLIF(os, ''), 'Unknown')
        ORDER BY views DESC
        LIMIT %d",
        $start_datetime,
        $end_datetime,
        $limit
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

/**
 * Get filtered traffic stats (total requests vs verified human visits)
 * 
 * Useful for showing users how much bot/unverified traffic is being filtered out.
 * 
 * @param string $start_date Start date (Y-m-d)
 * @param string $end_date End date (Y-m-d)
 * @return array Total requests, verified visits, bot count, unverified count
 */
function sfran_get_filtered_traffic_stats($start_date, $end_date) {
    global $wpdb;
    
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $stats = $wpdb->get_row($wpdb->prepare(
        "SELECT 
            COUNT(*) as total_requests,
            SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) as verified_visits,
            SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) as bot_requests,
            SUM(CASE WHEN is_verified = 0 AND is_bot = 0 THEN 1 ELSE 0 END) as unverified_requests
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    $total = intval($stats->total_requests ?? 0);
    $verified = intval($stats->verified_visits ?? 0);
    $bots = intval($stats->bot_requests ?? 0);
    $unverified = intval($stats->unverified_requests ?? 0);
    
    return [
        'total_requests' => $total,
        'verified_visits' => $verified,
        'bot_requests' => $bots,
        'unverified_requests' => $unverified,
        'filtered_percentage' => $total > 0 ? round((($total - $verified) / $total) * 100, 1) : 0,
    ];
}

/**
 * Calculate additional metrics (bounce rate, pages per session, avg views per visitor)
 */
function sfran_calculate_additional_metrics($start_date, $end_date) {
    global $wpdb;
    
    // Sanitize inputs
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Get session page counts
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $session_data = $wpdb->get_results($wpdb->prepare(
        "SELECT 
            session_hash,
            COUNT(*) as page_count
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        GROUP BY session_hash",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    // Get total stats
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $total_stats = $wpdb->get_row($wpdb->prepare(
        "SELECT 
            COUNT(DISTINCT session_hash) as total_sessions,
            COUNT(DISTINCT visitor_hash) as total_visitors,
            COUNT(*) as total_views
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    $total_sessions = intval($total_stats->total_sessions ?? 0);
    $total_visitors = intval($total_stats->total_visitors ?? 0);
    $total_views = intval($total_stats->total_views ?? 0);
    
    // Calculate bounce sessions (sessions with only 1 pageview)
    $bounce_sessions = 0;
    $total_pages = 0;
    foreach ($session_data as $session) {
        $page_count = intval($session->page_count);
        $total_pages += $page_count;
        if ($page_count === 1) {
            $bounce_sessions++;
        }
    }
    
    $bounce_rate = $total_sessions > 0 ? round(($bounce_sessions / $total_sessions) * 100, 1) : 0;
    $pages_per_session = $total_sessions > 0 ? round($total_pages / $total_sessions, 2) : 0;
    $avg_views_per_visitor = $total_visitors > 0 ? round($total_views / $total_visitors, 2) : 0;
    
    return [
        'bounce_rate' => $bounce_rate,
        'pages_per_session' => $pages_per_session,
        'avg_views_per_visitor' => $avg_views_per_visitor
    ];
}

/**
 * Get campaign performance stats
 * 
 * Returns campaigns with their views/visitors broken down by source and medium.
 * Joins with the campaigns table to include notes.
 */
function sfran_get_campaign_stats($start_date, $end_date) {
    global $wpdb;
    
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    
    $analytics_table = $wpdb->prefix . 'sfran_analytics';
    $campaigns_table = $wpdb->prefix . 'sfran_campaigns';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Get campaign totals (join with campaigns table for notes)
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are safe (from $wpdb->prefix), custom tables require direct query
    $campaign_totals = $wpdb->get_results($wpdb->prepare(
        "SELECT 
            a.utm_campaign,
            c.note,
            c.created_at as campaign_created,
            COUNT(*) as views,
            COUNT(DISTINCT a.visitor_hash) as visitors,
            COUNT(DISTINCT a.session_hash) as sessions
        FROM {$analytics_table} a
        LEFT JOIN {$campaigns_table} c ON c.campaign_name = a.utm_campaign
        WHERE a.viewed_at BETWEEN %s AND %s
        AND a.is_verified = 1
        AND a.utm_campaign IS NOT NULL AND a.utm_campaign != ''
        GROUP BY a.utm_campaign, c.note, c.created_at
        ORDER BY views DESC
        LIMIT 20",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    if (empty($campaign_totals)) {
        return [];
    }
    
    // Get source/medium breakdown for each campaign
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $source_breakdown = $wpdb->get_results($wpdb->prepare(
        "SELECT 
            utm_campaign,
            utm_source,
            utm_medium,
            COUNT(*) as views,
            COUNT(DISTINCT visitor_hash) as visitors
        FROM {$analytics_table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        AND utm_campaign IS NOT NULL AND utm_campaign != ''
        GROUP BY utm_campaign, utm_source, utm_medium
        ORDER BY utm_campaign, views DESC",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    // Build a lookup of source breakdowns by campaign
    $sources_by_campaign = [];
    foreach ($source_breakdown as $row) {
        $sources_by_campaign[$row->utm_campaign][] = $row;
    }
    
    // Combine totals with source breakdowns
    $results = [];
    foreach ($campaign_totals as $campaign) {
        $results[] = [
            'campaign' => $campaign->utm_campaign,
            'note' => $campaign->note ?: '',
            'created' => $campaign->campaign_created ?: '',
            'views' => (int) $campaign->views,
            'visitors' => (int) $campaign->visitors,
            'sessions' => (int) $campaign->sessions,
            'sources' => $sources_by_campaign[$campaign->utm_campaign] ?? [],
        ];
    }
    
    return $results;
}

/**
 * Get top referring domains
 * 
 * Extracts domains from referrer URLs and groups by domain.
 * Excludes self-referrals and empty referrers.
 *
 * @param string $start_date      Start date (Y-m-d).
 * @param string $end_date        End date (Y-m-d).
 * @param int    $limit           Max rows to return. 0 = all matching domains.
 * @param bool   $group_networks  Combine Facebook / Reddit / Pinterest hosts.
 * @return array
 */
function sfran_get_top_referrers($start_date, $end_date, $limit = 20, $group_networks = false) {
    global $wpdb;
    
    $start_date = sanitize_text_field($start_date);
    $end_date = sanitize_text_field($end_date);
    $limit = absint($limit);
    $group_networks = (bool) $group_networks;
    
    $table = $wpdb->prefix . 'sfran_analytics';
    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime = $end_date . ' 23:59:59';
    
    // Get the site's own domain to exclude self-referrals
    $site_host_normalised = function_exists( 'sfran_get_own_referrer_host' )
        ? sfran_get_own_referrer_host()
        : preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    
    // Get all non-empty referrers in the date range
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
    $referrers = $wpdb->get_results($wpdb->prepare(
        "SELECT 
            referrer,
            visitor_hash
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s
        AND is_verified = 1
        AND referrer IS NOT NULL AND referrer != '' AND referrer != 'direct'
        ",
        $start_datetime,
        $end_datetime
    ));
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    
    // Group by domain
    $domains = [];
    $domain_visitors = [];
    
    foreach ($referrers as $row) {
        $host = wp_parse_url($row->referrer, PHP_URL_HOST);
        if (empty($host)) {
            continue;
        }
        $host = function_exists( 'sfran_normalize_referrer_host' )
            ? sfran_normalize_referrer_host( $host )
            : preg_replace( '/^www\./', '', strtolower( $host ) );
        
        // Skip self-referrals (compare after www. stripping)
        if ($host === $site_host_normalised) {
            continue;
        }

        if ( $group_networks && function_exists( 'sfran_group_referrer_host' ) ) {
            $host = sfran_group_referrer_host( $host );
        }
        
        if (!isset($domains[$host])) {
            $domains[$host] = 0;
            $domain_visitors[$host] = [];
        }
        $domains[$host]++;
        $domain_visitors[$host][$row->visitor_hash] = true;
    }
    
    // Sort by views descending
    arsort($domains);
    
    // Build results
    $total_referral_views = array_sum($domains);
    $total_referral_visitors = 0;
    foreach ($domains as $domain => $views) {
        $total_referral_visitors += count($domain_visitors[$domain]);
    }
    $results = [];
    $count = 0;
    
    foreach ($domains as $domain => $views) {
        if ($limit > 0 && $count >= $limit) {
            break;
        }
        $visitors = count($domain_visitors[$domain]);
        $results[] = [
            'domain' => $domain,
            'views' => $views,
            'visitors' => $visitors,
            // Percentage is based on referral visitors (distinct visitor hashes per referrer domain).
            // Note: a single visitor can appear under multiple referrer domains, so percentages may not sum to exactly 100%.
            'percentage' => $total_referral_visitors > 0 ? round(($visitors / $total_referral_visitors) * 100, 1) : 0,
        ];
        $count++;
    }
    
    return $results;
}

/**
 * Get built-in list of known referral spam domains.
 *
 * These are ghost referrers and spam bots that send fake referrer headers.
 * They never actually visit your site but pollute analytics data.
 *
 * @return array List of spam domain strings.
 */
function sfran_get_builtin_spam_referrers() {
    return array(
        'ghost-rider.site',
        'semalt.com',
        'buttons-for-website.com',
        'buttons-for-your-website.com',
        'darodar.com',
        'ilovevitaly.com',
        'priceg.com',
        'hulfingtonpost.com',
        'best-seo-offer.com',
        'best-seo-solution.com',
        'get-free-traffic-now.com',
        'buy-cheap-online.info',
        'free-social-buttons.com',
        'free-share-buttons.com',
        'event-tracking.com',
        'trafficmonetize.org',
        'traffic2money.com',
        'success-seo.com',
        'webmonetizer.net',
        'seo-platform.com',
        'ranksonic.info',
        'rankings-analytics.com',
        'floating-share-buttons.com',
        'o-o-8-o-o.com',
        '4webmasters.org',
        'cenoval.ru',
        'savetubevideo.com',
        'descargar-musica-gratis.net',
        'kambasoft.com',
        'screentoolkit.com',
    );
}

/**
 * Clean referrer spam entries from the database.
 *
 * Sets the referrer field to NULL for any pageview records where the
 * referrer domain matches one of the provided spam domains. This preserves
 * the pageview data itself (views, visitors, sessions still count).
 *
 * @param array $domains List of domain strings to clean.
 * @return int Number of records cleaned.
 */
function sfran_cleanup_referrer_spam( $domains ) {
    if ( empty( $domains ) ) {
        return 0;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sfran_analytics';

    $cleaned = 0;
    foreach ( $domains as $domain ) {
        $domain = strtolower( trim( $domain ) );
        if ( empty( $domain ) ) {
            continue;
        }
        // Match referrer URLs containing this domain (e.g. https://ghost-rider.site/anything or https://sub.ghost-rider.site/...)
        $like_pattern = '%://' . $wpdb->esc_like( $domain ) . '%';
        $like_pattern_sub = '%://%.'. $wpdb->esc_like( $domain ) . '%';

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table with prepared LIKE patterns
        $result = $wpdb->query( $wpdb->prepare(
            "UPDATE {$table} SET referrer = NULL WHERE referrer IS NOT NULL AND (referrer LIKE %s OR referrer LIKE %s)",
            $like_pattern,
            $like_pattern_sub
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( $result !== false ) {
            $cleaned += $result;
        }
    }

    return $cleaned;
}

/**
 * Get daily breakdown of all analytics data for a date range.
 *
 * Returns per-day snapshots suitable for permanent storage by the Hub.
 * Runs a small number of GROUP BY DATE queries (not per-day loops) for efficiency.
 *
 * @param string $start_date Start date (Y-m-d)
 * @param string $end_date   End date (Y-m-d)
 * @return array Keyed by date (Y-m-d), each containing all data types
 */
function sfran_get_daily_breakdown( $start_date, $end_date ) {
    global $wpdb;

    $start_date = sanitize_text_field( $start_date );
    $end_date   = sanitize_text_field( $end_date );
    $table      = $wpdb->prefix . 'sfran_analytics';
    $start_dt   = $start_date . ' 00:00:00';
    $end_dt     = $end_date . ' 23:59:59';

    $days         = [];
    $all_post_ids = [];

    // 1. Summary per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table
    $summary_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT
            DATE(viewed_at) AS date,
            COUNT(*) AS views,
            COUNT(DISTINCT visitor_hash) AS visitors,
            COUNT(DISTINCT session_hash) AS sessions,
            COUNT(CASE WHEN is_bot = 0 THEN 1 END) * 100.0 / GREATEST(COUNT(*), 1) AS human_percentage
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at)
        ORDER BY date ASC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    foreach ( $summary_rows as $row ) {
        $days[ $row->date ]['summary'] = [
            'views'            => intval( $row->views ),
            'visitors'         => intval( $row->visitors ),
            'sessions'         => intval( $row->sessions ),
            'human_percentage' => round( floatval( $row->human_percentage ), 1 ),
        ];
    }

    // 2. Top content per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $content_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, post_id, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), post_id
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $content_by_date = [];
    foreach ( $content_rows as $row ) {
        $all_post_ids[]                   = intval( $row->post_id );
        $content_by_date[ $row->date ][] = [
            'post_id'  => intval( $row->post_id ),
            'views'    => intval( $row->views ),
            'visitors' => intval( $row->visitors ),
        ];
    }
    foreach ( $content_by_date as $date => $items ) {
        $days[ $date ]['top_content'] = array_slice( $items, 0, 20 );
    }

    // 3. Traffic sources per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $sources_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, COALESCE(NULLIF(referrer, ''), 'Direct') AS referrer, COUNT(*) AS visits, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), referrer
        ORDER BY date ASC, visits DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $sources_by_date = [];
    foreach ( $sources_rows as $row ) {
        $sources_by_date[ $row->date ][] = [
            'referrer' => $row->referrer,
            'visits'   => intval( $row->visits ),
            'visitors' => intval( $row->visitors ),
        ];
    }
    foreach ( $sources_by_date as $date => $items ) {
        $days[ $date ]['traffic_sources'] = array_slice( $items, 0, 50 );
    }

    // 4. Entry pages per day (column may not exist on older versions)
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $entry_col_exists = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'is_entry' ) );
    // phpcs:enable
    if ( ! empty( $entry_col_exists ) ) {
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $entry_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DATE(viewed_at) AS date, post_id, COUNT(*) AS entries, COUNT(DISTINCT visitor_hash) AS visitors
            FROM {$table}
            WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1 AND is_entry = 1
            GROUP BY DATE(viewed_at), post_id
            ORDER BY date ASC, entries DESC",
            $start_dt,
            $end_dt
        ) );
        // phpcs:enable
        $entry_by_date = [];
        foreach ( $entry_rows as $row ) {
            $all_post_ids[]                 = intval( $row->post_id );
            $entry_by_date[ $row->date ][] = [
                'post_id'  => intval( $row->post_id ),
                'entries'  => intval( $row->entries ),
                'visitors' => intval( $row->visitors ),
            ];
        }
        foreach ( $entry_by_date as $date => $items ) {
            $days[ $date ]['entry_pages'] = array_slice( $items, 0, 20 );
        }
    }

    // 5. Exit pages per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $exit_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, post_id, COUNT(*) AS exits, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1 AND is_exit = 1
        GROUP BY DATE(viewed_at), post_id
        ORDER BY date ASC, exits DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $exit_by_date = [];
    foreach ( $exit_rows as $row ) {
        $all_post_ids[]                = intval( $row->post_id );
        $exit_by_date[ $row->date ][] = [
            'post_id'  => intval( $row->post_id ),
            'exits'    => intval( $row->exits ),
            'visitors' => intval( $row->visitors ),
        ];
    }
    foreach ( $exit_by_date as $date => $items ) {
        $days[ $date ]['exit_pages'] = array_slice( $items, 0, 20 );
    }

    // 6. Devices per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $device_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, device_type, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), device_type
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    foreach ( $device_rows as $row ) {
        $days[ $row->date ]['devices'][] = [
            'device_type' => $row->device_type,
            'views'       => intval( $row->views ),
            'visitors'    => intval( $row->visitors ),
        ];
    }

    // 7. Browsers per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $browser_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, COALESCE(NULLIF(browser, ''), 'Unknown') AS browser,
            COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), COALESCE(NULLIF(browser, ''), 'Unknown')
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $browsers_by_date = [];
    foreach ( $browser_rows as $row ) {
        $browsers_by_date[ $row->date ][] = [
            'browser'  => $row->browser,
            'views'    => intval( $row->views ),
            'visitors' => intval( $row->visitors ),
        ];
    }
    foreach ( $browsers_by_date as $date => $items ) {
        $days[ $date ]['browsers'] = array_slice( $items, 0, 20 );
    }

    // 8. OS per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $os_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, COALESCE(NULLIF(os, ''), 'Unknown') AS os,
            COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), COALESCE(NULLIF(os, ''), 'Unknown')
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $os_by_date = [];
    foreach ( $os_rows as $row ) {
        $os_by_date[ $row->date ][] = [
            'os'       => $row->os,
            'views'    => intval( $row->views ),
            'visitors' => intval( $row->visitors ),
        ];
    }
    foreach ( $os_by_date as $date => $items ) {
        $days[ $date ]['os'] = array_slice( $items, 0, 20 );
    }

    // 9. Geographic per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $geo_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, COALESCE(NULLIF(country_code, ''), 'Unknown') AS country_code,
            COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
        GROUP BY DATE(viewed_at), COALESCE(NULLIF(country_code, ''), 'Unknown')
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $geo_by_date = [];
    foreach ( $geo_rows as $row ) {
        $geo_by_date[ $row->date ][] = [
            'country_code' => $row->country_code,
            'views'        => intval( $row->views ),
            'visitors'     => intval( $row->visitors ),
        ];
    }
    foreach ( $geo_by_date as $date => $items ) {
        $days[ $date ]['geographic'] = array_slice( $items, 0, 30 );
    }

    // 10. Campaigns per day
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $campaign_rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT DATE(viewed_at) AS date, utm_campaign,
            COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors, COUNT(DISTINCT session_hash) AS sessions
        FROM {$table}
        WHERE viewed_at BETWEEN %s AND %s AND is_verified = 1
            AND utm_campaign IS NOT NULL AND utm_campaign != ''
        GROUP BY DATE(viewed_at), utm_campaign
        ORDER BY date ASC, views DESC",
        $start_dt,
        $end_dt
    ) );
    // phpcs:enable
    $campaign_by_date = [];
    foreach ( $campaign_rows as $row ) {
        $campaign_by_date[ $row->date ][] = [
            'campaign' => $row->utm_campaign,
            'views'    => intval( $row->views ),
            'visitors' => intval( $row->visitors ),
            'sessions' => intval( $row->sessions ),
        ];
    }
    foreach ( $campaign_by_date as $date => $items ) {
        $days[ $date ]['campaigns'] = array_slice( $items, 0, 20 );
    }

    // Batch lookup post titles and URLs
    $all_post_ids = array_unique( $all_post_ids );
    $post_map     = [];
    foreach ( $all_post_ids as $pid ) {
        $post             = get_post( $pid );
        $post_map[ $pid ] = [
            'title' => $post ? $post->post_title : __( '(Deleted Post)', 'sfr-analytics' ),
            'url'   => get_permalink( $pid ),
        ];
    }

    // Compute referrers (domain-level) per day from traffic_sources
    $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
    if ( $site_host && strpos( $site_host, 'www.' ) === 0 ) {
        $site_host = substr( $site_host, 4 );
    }
    $custom_domains  = get_option( 'sfran_custom_spam_referrers', [] );
    $builtin_domains = function_exists( 'sfran_get_builtin_spam_referrers' ) ? sfran_get_builtin_spam_referrers() : [];
    $excluded        = array_merge( $builtin_domains, is_array( $custom_domains ) ? $custom_domains : [] );

    // Enrich and finalise each day
    foreach ( $days as $date => &$day_data ) {
        // Enrich top_content with titles/urls
        if ( ! empty( $day_data['top_content'] ) ) {
            foreach ( $day_data['top_content'] as &$item ) {
                $item['title'] = $post_map[ $item['post_id'] ]['title'] ?? __( '(Unknown)', 'sfr-analytics' );
                $item['url']   = $post_map[ $item['post_id'] ]['url'] ?? '';
            }
            unset( $item );
        }
        if ( ! empty( $day_data['entry_pages'] ) ) {
            foreach ( $day_data['entry_pages'] as &$item ) {
                $item['title'] = $post_map[ $item['post_id'] ]['title'] ?? __( '(Unknown)', 'sfr-analytics' );
                $item['url']   = $post_map[ $item['post_id'] ]['url'] ?? '';
            }
            unset( $item );
        }
        if ( ! empty( $day_data['exit_pages'] ) ) {
            foreach ( $day_data['exit_pages'] as &$item ) {
                $item['title'] = $post_map[ $item['post_id'] ]['title'] ?? __( '(Unknown)', 'sfr-analytics' );
                $item['url']   = $post_map[ $item['post_id'] ]['url'] ?? '';
            }
            unset( $item );
        }

        // Build referrers (domain-level) from traffic_sources
        $domain_map          = [];
        $total_referrer_views = 0;
        foreach ( $day_data['traffic_sources'] ?? [] as $src ) {
            $parsed = wp_parse_url( $src['referrer'] );
            $host   = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : '';
            if ( strpos( $host, 'www.' ) === 0 ) {
                $host = substr( $host, 4 );
            }
            if ( empty( $host ) || $host === $site_host ) {
                continue;
            }
            // Skip spam domains
            $is_spam = false;
            foreach ( $excluded as $spam ) {
                if ( $host === $spam || substr( $host, -( strlen( $spam ) + 1 ) ) === '.' . $spam ) {
                    $is_spam = true;
                    break;
                }
            }
            if ( $is_spam ) {
                continue;
            }
            if ( ! isset( $domain_map[ $host ] ) ) {
                $domain_map[ $host ] = [ 'domain' => $host, 'views' => 0, 'visitors' => 0 ];
            }
            $domain_map[ $host ]['views']    += $src['visits'];
            $domain_map[ $host ]['visitors'] += $src['visitors'];
            $total_referrer_views            += $src['visits'];
        }
        foreach ( $domain_map as &$ref ) {
            $ref['percentage'] = $total_referrer_views > 0 ? round( ( $ref['views'] / $total_referrer_views ) * 100, 1 ) : 0;
        }
        unset( $ref );
        usort( $domain_map, function ( $a, $b ) {
            return $b['views'] - $a['views'];
        } );
        $day_data['referrers'] = array_slice( array_values( $domain_map ), 0, 30 );

        // Ensure defaults for all data types
        $day_data = array_merge( [
            'summary'         => [ 'views' => 0, 'visitors' => 0, 'sessions' => 0, 'human_percentage' => 0 ],
            'top_content'     => [],
            'traffic_sources' => [],
            'referrers'       => [],
            'entry_pages'     => [],
            'exit_pages'      => [],
            'devices'         => [],
            'browsers'        => [],
            'os'              => [],
            'geographic'      => [],
            'campaigns'       => [],
        ], $day_data );
    }
    unset( $day_data );

    return $days;
}

/**
 * Single Unicode scalar value → UTF-8 string (works without mbstring).
 *
 * @param int $cp Code point (e.g. 0x1F1E9 for regional indicator D).
 * @return string UTF-8 character or empty string if out of range.
 */
function sfran_unicode_chr( $cp ) {
    $cp = (int) $cp;
    if ( function_exists( 'mb_chr' ) ) {
        return mb_chr( $cp, 'UTF-8' );
    }
    if ( $cp <= 0 || $cp > 0x10FFFF || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) {
        return '';
    }
    if ( $cp <= 0x7F ) {
        return chr( $cp );
    }
    if ( $cp <= 0x7FF ) {
        return chr( 0xC0 | ( $cp >> 6 ) )
            . chr( 0x80 | ( $cp & 0x3F ) );
    }
    if ( $cp <= 0xFFFF ) {
        return chr( 0xE0 | ( $cp >> 12 ) )
            . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) )
            . chr( 0x80 | ( $cp & 0x3F ) );
    }
    return chr( 0xF0 | ( $cp >> 18 ) )
        . chr( 0x80 | ( ( $cp >> 12 ) & 0x3F ) )
        . chr( 0x80 | ( ( $cp >> 6 ) & 0x3F ) )
        . chr( 0x80 | ( $cp & 0x3F ) );
}

/**
 * Convert a 2-letter ISO country code to a flag emoji.
 *
 * Each letter is offset to the Regional Indicator Symbol range (U+1F1E6).
 *
 * @param string $code 2-letter ISO 3166-1 alpha-2 code (e.g. 'GB', 'US')
 * @return string Flag emoji, or empty string for unknown/invalid codes
 */
function sfran_country_flag_emoji( $code ) {
    $code = strtoupper( trim( $code ) );
    if ( strlen( $code ) !== 2 || 'UNKNOWN' === strtoupper( $code ) ) {
        return '';
    }
    $first  = sfran_unicode_chr( 0x1F1E6 + ord( $code[0] ) - ord( 'A' ) );
    $second = sfran_unicode_chr( 0x1F1E6 + ord( $code[1] ) - ord( 'A' ) );
    return $first . $second;
}

/**
 * Get a human-readable country name from a 2-letter ISO code.
 *
 * @param string $code 2-letter ISO 3166-1 alpha-2 code
 * @return string Country name, or the code itself if not found
 */
function sfran_country_name( $code ) {
    static $names = null;
    if ( null === $names ) {
        $names = [
            'AD' => 'Andorra', 'AE' => 'United Arab Emirates', 'AF' => 'Afghanistan', 'AG' => 'Antigua and Barbuda', 'AL' => 'Albania',
            'AM' => 'Armenia', 'AO' => 'Angola', 'AR' => 'Argentina', 'AT' => 'Austria', 'AU' => 'Australia',
            'AZ' => 'Azerbaijan', 'BA' => 'Bosnia and Herzegovina', 'BB' => 'Barbados', 'BD' => 'Bangladesh', 'BE' => 'Belgium',
            'BF' => 'Burkina Faso', 'BG' => 'Bulgaria', 'BH' => 'Bahrain', 'BI' => 'Burundi', 'BJ' => 'Benin',
            'BN' => 'Brunei', 'BO' => 'Bolivia', 'BR' => 'Brazil', 'BS' => 'Bahamas', 'BT' => 'Bhutan',
            'BW' => 'Botswana', 'BY' => 'Belarus', 'BZ' => 'Belize', 'CA' => 'Canada', 'CD' => 'DR Congo',
            'CF' => 'Central African Republic', 'CG' => 'Congo', 'CH' => 'Switzerland', 'CI' => 'Ivory Coast', 'CL' => 'Chile',
            'CM' => 'Cameroon', 'CN' => 'China', 'CO' => 'Colombia', 'CR' => 'Costa Rica', 'CU' => 'Cuba',
            'CY' => 'Cyprus', 'CZ' => 'Czech Republic', 'DE' => 'Germany', 'DJ' => 'Djibouti', 'DK' => 'Denmark',
            'DM' => 'Dominica', 'DO' => 'Dominican Republic', 'DZ' => 'Algeria', 'EC' => 'Ecuador', 'EE' => 'Estonia',
            'EG' => 'Egypt', 'ES' => 'Spain', 'ET' => 'Ethiopia', 'FI' => 'Finland', 'FJ' => 'Fiji',
            'FR' => 'France', 'GA' => 'Gabon', 'GB' => 'United Kingdom', 'GE' => 'Georgia', 'GH' => 'Ghana',
            'GR' => 'Greece', 'GT' => 'Guatemala', 'GN' => 'Guinea', 'GY' => 'Guyana', 'HK' => 'Hong Kong',
            'HN' => 'Honduras', 'HR' => 'Croatia', 'HT' => 'Haiti', 'HU' => 'Hungary', 'ID' => 'Indonesia',
            'IE' => 'Ireland', 'IL' => 'Israel', 'IN' => 'India', 'IQ' => 'Iraq', 'IR' => 'Iran',
            'IS' => 'Iceland', 'IT' => 'Italy', 'JM' => 'Jamaica', 'JO' => 'Jordan', 'JP' => 'Japan',
            'KE' => 'Kenya', 'KG' => 'Kyrgyzstan', 'KH' => 'Cambodia', 'KR' => 'South Korea', 'KW' => 'Kuwait',
            'KZ' => 'Kazakhstan', 'LA' => 'Laos', 'LB' => 'Lebanon', 'LK' => 'Sri Lanka', 'LR' => 'Liberia',
            'LT' => 'Lithuania', 'LU' => 'Luxembourg', 'LV' => 'Latvia', 'LY' => 'Libya', 'MA' => 'Morocco',
            'MD' => 'Moldova', 'ME' => 'Montenegro', 'MG' => 'Madagascar', 'MK' => 'North Macedonia', 'ML' => 'Mali',
            'MM' => 'Myanmar', 'MN' => 'Mongolia', 'MX' => 'Mexico', 'MY' => 'Malaysia', 'MZ' => 'Mozambique',
            'NA' => 'Namibia', 'NE' => 'Niger', 'NG' => 'Nigeria', 'NI' => 'Nicaragua', 'NL' => 'Netherlands',
            'NO' => 'Norway', 'NP' => 'Nepal', 'NZ' => 'New Zealand', 'OM' => 'Oman', 'PA' => 'Panama',
            'PE' => 'Peru', 'PG' => 'Papua New Guinea', 'PH' => 'Philippines', 'PK' => 'Pakistan', 'PL' => 'Poland',
            'PR' => 'Puerto Rico', 'PS' => 'Palestine', 'PT' => 'Portugal', 'PY' => 'Paraguay', 'QA' => 'Qatar',
            'RO' => 'Romania', 'RS' => 'Serbia', 'RU' => 'Russia', 'RW' => 'Rwanda', 'SA' => 'Saudi Arabia',
            'SD' => 'Sudan', 'SE' => 'Sweden', 'SG' => 'Singapore', 'SI' => 'Slovenia', 'SK' => 'Slovakia',
            'SL' => 'Sierra Leone', 'SN' => 'Senegal', 'SO' => 'Somalia', 'SS' => 'South Sudan', 'SV' => 'El Salvador',
            'SY' => 'Syria', 'TG' => 'Togo', 'TH' => 'Thailand', 'TJ' => 'Tajikistan', 'TM' => 'Turkmenistan',
            'TN' => 'Tunisia', 'TR' => 'Turkey', 'TT' => 'Trinidad and Tobago', 'TW' => 'Taiwan', 'TZ' => 'Tanzania',
            'UA' => 'Ukraine', 'UG' => 'Uganda', 'US' => 'United States', 'UY' => 'Uruguay', 'UZ' => 'Uzbekistan',
            'VE' => 'Venezuela', 'VN' => 'Vietnam', 'YE' => 'Yemen', 'ZA' => 'South Africa', 'ZM' => 'Zambia',
            'ZW' => 'Zimbabwe',
        ];
    }
    $code = strtoupper( trim( $code ) );
    return isset( $names[ $code ] ) ? $names[ $code ] : $code;
}

/**
 * Get a dashicon class for a traffic source type.
 *
 * @param string $type Traffic source type (Direct, Search Engines, Social Media, Referral Sites, Email, Campaign)
 * @return string Dashicon CSS class
 */
function sfran_traffic_source_icon( $type ) {
    $map = [
        'Direct'         => 'dashicons-admin-home',
        'On-site'        => 'dashicons-admin-site',
        'Search Engines' => 'dashicons-search',
        'Social Media'   => 'dashicons-share',
        'Referral Sites' => 'dashicons-admin-links',
        'Email'          => 'dashicons-email-alt',
        'Campaign'       => 'dashicons-megaphone',
    ];
    return isset( $map[ $type ] ) ? $map[ $type ] : 'dashicons-admin-site-alt3';
}

/**
 * Whether a referring host is this domain or a subdomain of it.
 *
 * Uses label boundaries so "t.co" does not match chatgpt.com / reddit.com,
 * and "x.com" does not match cozycrimeindex.com.
 *
 * @param string          $domain Full host (e.g. old.reddit.com).
 * @param string|string[] $hosts  Registrable host(s) (e.g. reddit.com, t.co).
 * @return bool
 */
function sfran_referrer_is_host( $domain, $hosts ) {
    $domain = strtolower( trim( (string) $domain ) );
    $domain = preg_replace( '/^www\./', '', $domain );
    if ( $domain === '' ) {
        return false;
    }

    foreach ( (array) $hosts as $host ) {
        $host = strtolower( trim( (string) $host ) );
        if ( $host === '' ) {
            continue;
        }
        if ( $domain === $host ) {
            return true;
        }
        $suffix = '.' . $host;
        if ( substr( $domain, -strlen( $suffix ) ) === $suffix ) {
            return true;
        }
    }

    return false;
}

/**
 * Lowercase host with a leading www. removed.
 *
 * @param string $host Host name.
 * @return string
 */
function sfran_normalize_referrer_host( $host ) {
    $host = strtolower( trim( (string) $host ) );
    return (string) preg_replace( '/^www\./', '', $host );
}

/**
 * This site's host, normalised for referrer comparisons.
 *
 * @return string
 */
function sfran_get_own_referrer_host() {
    return sfran_normalize_referrer_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/**
 * Facebook / Reddit / Pinterest host families used for grouping and social matching.
 *
 * @return array<string, string[]> Canonical host => alias hosts (including the canonical).
 */
function sfran_get_referrer_network_hosts() {
    return array(
        'facebook.com'  => array( 'facebook.com', 'fb.com', 'fb.me' ),
        'reddit.com'    => array( 'reddit.com', 'redd.it' ),
        'pinterest.com' => array(
            'pinterest.com',
            'pin.it',
            'pinterest.co.uk',
            'pinterest.ca',
            'pinterest.de',
            'pinterest.fr',
            'pinterest.jp',
            'pinterest.com.au',
            'pinterest.at',
            'pinterest.ch',
            'pinterest.se',
            'pinterest.ie',
            'pinterest.co.nz',
            'pinterest.com.mx',
            'pinterest.com.br',
            'pinterest.es',
            'pinterest.it',
            'pinterest.nl',
            'pinterest.pl',
            'pinterest.pt',
            'pinterest.ru',
            'pinterest.cl',
            'pinterest.co.kr',
            'pinterest.com.ar',
            'pinterest.co',
        ),
    );
}

/**
 * Collapse known social network hosts to one display domain.
 *
 * @param string $host Normalised host.
 * @return string
 */
function sfran_group_referrer_host( $host ) {
    $host = sfran_normalize_referrer_host( $host );
    foreach ( sfran_get_referrer_network_hosts() as $canonical => $aliases ) {
        if ( sfran_referrer_is_host( $host, $aliases ) ) {
            return $canonical;
        }
    }
    return $host;
}

/**
 * Hosts counted as social media in Traffic Sources.
 *
 * @return string[]
 */
function sfran_get_social_referrer_hosts() {
    $hosts = array(
        'twitter.com',
        'x.com',
        't.co',
        'linkedin.com',
        'lnkd.in',
        'instagram.com',
        'youtube.com',
        'youtu.be',
        'tiktok.com',
    );
    foreach ( sfran_get_referrer_network_hosts() as $aliases ) {
        $hosts = array_merge( $hosts, $aliases );
    }
    return array_values( array_unique( $hosts ) );
}

/**
 * Whether a referring host is a social network.
 *
 * @param string $host Host name.
 * @return bool
 */
function sfran_referrer_is_social( $host ) {
    return sfran_referrer_is_host( $host, sfran_get_social_referrer_hosts() );
}

/**
 * Whether a referring host is a search engine.
 *
 * @param string $host Host name.
 * @return bool
 */
function sfran_referrer_is_search( $host ) {
    $host = sfran_normalize_referrer_host( $host );
    $engines = array(
        'google.com',
        'google.co.uk',
        'google.ca',
        'google.com.au',
        'google.de',
        'google.fr',
        'google.es',
        'google.it',
        'google.nl',
        'google.ie',
        'google.co.nz',
        'google.co.in',
        'bing.com',
        'yahoo.com',
        'duckduckgo.com',
        'yandex.com',
        'yandex.ru',
        'baidu.com',
        'search.brave.com',
        'ecosia.org',
    );
    if ( sfran_referrer_is_host( $host, $engines ) ) {
        return true;
    }
    // google.co.uk-style hosts not listed above.
    if ( preg_match( '/(^|\.)google\.(com\.[a-z]{2}|co\.[a-z]{2}|[a-z]{2,3})$/', $host ) ) {
        return true;
    }
    return false;
}

/**
 * Hosts treated as AI assistants for referring-domain icons.
 *
 * @return string[]
 */
function sfran_get_ai_referrer_hosts() {
    return array(
        'chatgpt.com',
        'openai.com',
        'perplexity.ai',
        'claude.ai',
        'anthropic.com',
        'gemini.google.com',
        'bard.google.com',
        'copilot.microsoft.com',
        'grok.com',
        'x.ai',
        'deepseek.com',
        'mistral.ai',
        'poe.com',
        'you.com',
        'character.ai',
        'meta.ai',
        'phind.com',
    );
}

/**
 * Whether a referring host is a known AI assistant.
 *
 * @param string $host Host name.
 * @return bool
 */
function sfran_referrer_is_ai( $host ) {
    return sfran_referrer_is_host( $host, sfran_get_ai_referrer_hosts() );
}

/**
 * Dashicon class for a referring domain.
 *
 * @param string $domain Referring host.
 * @return string Dashicon CSS class.
 */
function sfran_get_referrer_icon( $domain ) {
    $domain = strtolower( (string) $domain );

    if ( sfran_referrer_is_ai( $domain ) ) {
        return 'dashicons-format-chat';
    }
    if ( false !== strpos( $domain, 'google' ) ) {
        return 'dashicons-google';
    }
    if ( sfran_referrer_is_host( $domain, array( 'facebook.com', 'fb.com', 'fb.me' ) ) || false !== strpos( $domain, 'facebook' ) ) {
        return 'dashicons-facebook-alt';
    }
    if ( sfran_referrer_is_host( $domain, array( 'twitter.com', 'x.com', 't.co' ) ) || false !== strpos( $domain, 'twitter' ) ) {
        return 'dashicons-twitter';
    }
    if ( false !== strpos( $domain, 'instagram' ) ) {
        return 'dashicons-instagram';
    }
    if ( false !== strpos( $domain, 'youtube' ) || sfran_referrer_is_host( $domain, array( 'youtu.be' ) ) ) {
        return 'dashicons-video-alt3';
    }
    if ( false !== strpos( $domain, 'linkedin' ) ) {
        return 'dashicons-linkedin';
    }
    if ( false !== strpos( $domain, 'reddit' ) ) {
        return 'dashicons-reddit';
    }
    if ( false !== strpos( $domain, 'pinterest' ) || sfran_referrer_is_host( $domain, array( 'pin.it' ) ) ) {
        return 'dashicons-pinterest';
    }
    if ( false !== strpos( $domain, 'bing' ) ) {
        return 'dashicons-search';
    }
    if ( false !== strpos( $domain, 'yahoo' ) ) {
        return 'dashicons-search';
    }
    if ( false !== strpos( $domain, 'duckduckgo' ) ) {
        return 'dashicons-search';
    }
    if ( false !== strpos( $domain, 'outlook' ) || sfran_referrer_is_host( $domain, array( 'gmail.com', 'mail.google.com', 'mail.yahoo.com' ) ) ) {
        return 'dashicons-email-alt';
    }
    if ( false !== strpos( $domain, 'wordpress' ) ) {
        return 'dashicons-wordpress';
    }

    return 'dashicons-admin-site-alt3';
}

/**
 * Whether the analytics table is large enough to suggest optional cleanup.
 *
 * Uses SHOW TABLE STATUS only (no full-table COUNT) so the admin notice stays cheap.
 *
 * @return bool
 */
function sfran_storage_looks_heavy() {
    global $wpdb;
    $table = $wpdb->prefix . 'sfran_analytics';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table status for optional admin notice
    $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $table ), ARRAY_A );
    if ( empty( $status ) ) {
        return false;
    }

    $data  = isset( $status['Data_length'] ) ? absint( $status['Data_length'] ) : 0;
    $index = isset( $status['Index_length'] ) ? absint( $status['Index_length'] ) : 0;
    $free  = isset( $status['Data_free'] ) ? absint( $status['Data_free'] ) : 0;

    return ( ( $data + $index + $free ) >= ( 20 * MB_IN_BYTES ) ) || ( $free >= ( 5 * MB_IN_BYTES ) );
}

/**
 * Get analytics table disk usage and row breakdown for the settings UI.
 *
 * @param bool $force_refresh Skip the short-lived cache (after cleanup).
 * @return array {
 *     @type int    $data_bytes
 *     @type int    $index_bytes
 *     @type int    $overhead_bytes
 *     @type int    $total_bytes
 *     @type int    $total_rows
 *     @type int    $verified_rows
 *     @type int    $bot_rows
 *     @type int    $unverified_rows
 *     @type int    $auto_increment
 *     @type string $engine
 *     @type string $largest_share  bots|indexes|verified|unverified|empty
 * }
 */
function sfran_get_storage_stats( $force_refresh = false ) {
    if ( ! $force_refresh ) {
        $cached = get_transient( 'sfran_storage_stats' );
        if ( is_array( $cached ) ) {
            return $cached;
        }
    } else {
        delete_transient( 'sfran_storage_stats' );
    }

    global $wpdb;
    $table = $wpdb->prefix . 'sfran_analytics';

    $stats = [
        'data_bytes'       => 0,
        'index_bytes'      => 0,
        'overhead_bytes'   => 0,
        'total_bytes'      => 0,
        'total_rows'       => 0,
        'verified_rows'    => 0,
        'bot_rows'         => 0,
        'unverified_rows'  => 0,
        'auto_increment'   => 0,
        'engine'           => '',
        'largest_share'    => 'empty',
    ];

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table status for admin storage UI
    $status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $table ), ARRAY_A );
    if ( empty( $status ) ) {
        set_transient( 'sfran_storage_stats', $stats, 5 * MINUTE_IN_SECONDS );
        return $stats;
    }

    $stats['data_bytes']     = isset( $status['Data_length'] ) ? absint( $status['Data_length'] ) : 0;
    $stats['index_bytes']    = isset( $status['Index_length'] ) ? absint( $status['Index_length'] ) : 0;
    $stats['overhead_bytes'] = isset( $status['Data_free'] ) ? absint( $status['Data_free'] ) : 0;
    $stats['total_bytes']    = $stats['data_bytes'] + $stats['index_bytes'] + $stats['overhead_bytes'];
    $stats['auto_increment'] = isset( $status['Auto_increment'] ) ? absint( $status['Auto_increment'] ) : 0;
    $stats['engine']         = isset( $status['Engine'] ) ? sanitize_text_field( $status['Engine'] ) : '';

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix
    $counts = $wpdb->get_row(
        "SELECT
            COUNT(*) AS total_rows,
            SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS verified_rows,
            SUM(CASE WHEN is_bot = 1 THEN 1 ELSE 0 END) AS bot_rows,
            SUM(CASE WHEN is_verified = 0 AND is_bot = 0 THEN 1 ELSE 0 END) AS unverified_rows
        FROM {$table}"
    );
    // phpcs:enable

    $stats['total_rows']      = intval( $counts->total_rows ?? 0 );
    $stats['verified_rows']   = intval( $counts->verified_rows ?? 0 );
    $stats['bot_rows']        = intval( $counts->bot_rows ?? 0 );
    $stats['unverified_rows'] = intval( $counts->unverified_rows ?? 0 );

    $live_bytes = $stats['data_bytes'] + $stats['index_bytes'];
    $shares     = [
        'indexes'    => $stats['index_bytes'],
        'bots'       => ( $stats['total_rows'] > 0 ) ? (int) round( ( $stats['bot_rows'] / $stats['total_rows'] ) * $live_bytes ) : 0,
        'unverified' => ( $stats['total_rows'] > 0 ) ? (int) round( ( $stats['unverified_rows'] / $stats['total_rows'] ) * $live_bytes ) : 0,
        'verified'   => ( $stats['total_rows'] > 0 ) ? (int) round( ( $stats['verified_rows'] / $stats['total_rows'] ) * $live_bytes ) : 0,
    ];
    arsort( $shares );
    $top = (string) array_key_first( $shares );
    $stats['largest_share'] = ( $stats['total_rows'] === 0 && $stats['total_bytes'] === 0 ) ? 'empty' : $top;

    set_transient( 'sfran_storage_stats', $stats, 5 * MINUTE_IN_SECONDS );

    return $stats;
}
