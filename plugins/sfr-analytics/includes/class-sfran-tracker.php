<?php
/**
 * Analytics Tracker
 * 
 * Handles pageview tracking with batch processing
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SFRAN_Tracker {
    
    /**
     * Buffer for batch processing
     */
    private static $buffer = [];
    
    /**
     * Buffer size before flush
     */
    private static $buffer_size = 20;
    
    /**
     * Maximum buffer size (safety limit)
     */
    private static $max_buffer_size = 100;
    
    /**
     * Current session hash for JS verification
     */
    private static $current_session = '';
    
    /**
     * Whether we should output the verification script
     */
    private static $should_verify = false;
    
    /**
     * Initialize tracker
     */
    public static function init() {
        add_action('template_redirect', [__CLASS__, 'track_pageview'], 1);
        add_action('shutdown', [__CLASS__, 'flush_buffer']);
        add_action('sfran_process_buffer', [__CLASS__, 'process_buffer']);
        
        // JS verification: output inline script in footer and register AJAX handler
        add_action('wp_footer', [__CLASS__, 'output_verification_script'], 999);
        add_action('wp_ajax_sfran_verify', [__CLASS__, 'ajax_verify_pageview']);
        add_action('wp_ajax_nopriv_sfran_verify', [__CLASS__, 'ajax_verify_pageview']);
    }
    
    /**
     * Track pageview
     */
    public static function track_pageview() {
        // Skip admin, feeds, previews, robots
        if (is_admin() || is_feed() || is_preview() || is_robots()) {
            return;
        }
        
        // Check if user should be tracked
        if (!self::should_track_user()) {
            return;
        }
        
        // Ensure tables are upgraded (in case upgrade didn't run yet)
        self::upgrade_tables();
        
        // Get or create session
        $session_hash = SFRAN_Session::get_session_hash();
        $visitor_hash = SFRAN_Session::get_visitor_hash();
        
        // Detect bots
        $is_bot = self::is_bot();

        // Optional: skip storing known bots to keep the analytics table small.
        if ( $is_bot && ! get_option( 'sfran_store_known_bots', true ) ) {
            return;
        }
        
        // Gather data
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        
        $country_code = self::get_country_code();
        $device_info = self::get_device_info($user_agent);
        $is_entry_page = self::is_entry_page($session_hash);
        $is_exit_page = self::is_exit_page($session_hash);
        
        $data = [
            'post_id' => absint(get_the_ID() ?: 0),
            'post_type' => sanitize_key(get_post_type() ?: 'unknown'),
            'viewed_at' => current_time('mysql'),
            'visitor_hash' => sanitize_text_field($visitor_hash),
            'session_hash' => sanitize_text_field($session_hash),
            'referrer' => self::get_referrer(),
            'utm_source' => self::get_utm('utm_source'),
            'utm_medium' => self::get_utm('utm_medium'),
            'utm_campaign' => self::get_utm('utm_campaign'),
            'country_code' => $country_code,
            'device_type' => $device_info['device_type'],
            'browser' => $device_info['browser'],
            'os' => $device_info['os'],
            'user_agent_hash' => hash('sha256', $user_agent),
            'ip_address' => self::get_tracking_ip(),
            'is_bot' => $is_bot ? 1 : 0,
            'is_entry' => $is_entry_page ? 1 : 0,
            'is_exit' => $is_exit_page ? 1 : 0,
            'is_verified' => 0
        ];
        
        // Store session hash for JS verification script in footer
        self::$current_session = sanitize_text_field($session_hash);
        self::$should_verify = true;
        
        // Add to buffer
        self::$buffer[] = $data;
        
        // Flush if buffer is full
        if (count(self::$buffer) >= self::$buffer_size) {
            self::flush_buffer();
        }
        
        // Safety check - force flush if buffer gets too large
        if (count(self::$buffer) >= self::$max_buffer_size) {
            self::flush_buffer();
        }
    }
    
    /**
     * Flush buffer to database
     */
    public static function flush_buffer() {
        if (empty(self::$buffer)) {
            return;
        }
        
        global $wpdb;
        
        // Build bulk insert query
        $table = $wpdb->prefix . 'sfran_analytics';
        $values = [];
        $placeholders = [];
        
        foreach (self::$buffer as $data) {
            // Handle null country_code specially - wpdb->prepare with %s converts null to empty string
            // We need to use NULL in SQL directly for null values
            $country_placeholder = ($data['country_code'] === null || $data['country_code'] === '') ? 'NULL' : '%s';
            $browser_placeholder = ($data['browser'] === null || $data['browser'] === '') ? 'NULL' : '%s';
            $os_placeholder = ($data['os'] === null || $data['os'] === '') ? 'NULL' : '%s';
            $ip_placeholder = (isset($data['ip_address']) && $data['ip_address'] !== null && $data['ip_address'] !== '') ? '%s' : 'NULL';
            $placeholders[] = "(%d, %s, %s, %s, %s, %s, %s, %s, %s, {$country_placeholder}, %s, {$browser_placeholder}, {$os_placeholder}, %s, {$ip_placeholder}, %d, %d, %d, %d)";
            
            $values[] = $data['post_id'];
            $values[] = $data['post_type'];
            $values[] = $data['viewed_at'];
            $values[] = $data['visitor_hash'];
            $values[] = $data['session_hash'];
            $values[] = $data['referrer'];
            $values[] = $data['utm_source'];
            $values[] = $data['utm_medium'];
            $values[] = $data['utm_campaign'];
            // Only add country_code to values if it's not null (otherwise use NULL in SQL)
            if ($data['country_code'] !== null && $data['country_code'] !== '') {
                $values[] = $data['country_code'];
            }
            $values[] = $data['device_type'];
            // Only add browser to values if it's not null
            if ($data['browser'] !== null && $data['browser'] !== '') {
                $values[] = $data['browser'];
            }
            // Only add os to values if it's not null
            if ($data['os'] !== null && $data['os'] !== '') {
                $values[] = $data['os'];
            }
            $values[] = $data['user_agent_hash'];
            // Only add ip_address to values if it's not null
            if (isset($data['ip_address']) && $data['ip_address'] !== null && $data['ip_address'] !== '') {
                $values[] = $data['ip_address'];
            }
            $values[] = $data['is_bot'];
            $values[] = $data['is_entry'];
            $values[] = $data['is_exit'];
            $values[] = $data['is_verified'];
        }
        
        // Build query - table name is safe (from $wpdb->prefix)
        // Column names are hardcoded, so safe
        $column_list = 'post_id, post_type, viewed_at, visitor_hash, session_hash, referrer, utm_source, utm_medium, utm_campaign, country_code, device_type, browser, os, user_agent_hash, ip_address, is_bot, is_entry, is_exit, is_verified';
        
        $query = "INSERT INTO {$table} ({$column_list}) VALUES " . implode(', ', $placeholders);
        
        // Prepare query with values - table name can't be a placeholder but is safe
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe, query is prepared with values, custom table requires direct query
        $prepared_query = $wpdb->prepare($query, $values);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared above, custom table requires direct query
        $result = $wpdb->query($prepared_query);
        
        if ($result === false) {
            // Fallback: Store in buffer table for later processing
            self::store_in_buffer_table();
        }
        
        // Clear buffer
        self::$buffer = [];
    }
    
    /**
     * Store failed inserts in buffer table
     */
    private static function store_in_buffer_table() {
        global $wpdb;
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table requires direct query, analytics writes
        $wpdb->insert(
            $wpdb->prefix . 'sfran_analytics_buffer',
            [
                'data' => wp_json_encode(self::$buffer),
                'created_at' => current_time('mysql')
            ]
        );
    }
    
    /**
     * Process buffered data from buffer table
     */
    public static function process_buffer() {
        global $wpdb;
        
        $buffer_table = $wpdb->prefix . 'sfran_analytics_buffer';
        
        // Get buffered data (oldest first, limit 100)
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is safe (from $wpdb->prefix), custom table requires direct query
        $buffered = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$buffer_table} ORDER BY created_at ASC LIMIT %d",
                100
            )
        );
        // phpcs:enable
        
        foreach ($buffered as $item) {
            $data = json_decode($item->data, true);
            
            if (is_array($data)) {
                self::$buffer = $data;
                self::flush_buffer();
            }
            
            // Delete processed item
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table requires direct query, analytics writes
            $wpdb->delete($buffer_table, ['id' => $item->id]);
        }
    }
    
    /**
     * Check if user should be tracked
     */
    private static function should_track_user() {
        // Check Do Not Track
        if (get_option('sfran_respect_dnt', true)) {
            if (isset($_SERVER['HTTP_DNT']) && $_SERVER['HTTP_DNT'] === '1') {
                return false;
            }
        }
        
        // Don't track logged-in admins (configurable)
        $exclude_roles = get_option('sfran_exclude_roles', ['administrator']);
        
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            foreach ($exclude_roles as $role) {
                if (in_array($role, $user->roles)) {
                    return false;
                }
            }
        }
        
        // Don't track excluded IPs (supports exact IPs and CIDR ranges)
        $exclude_ips = get_option('sfran_exclude_ips', []);
        $current_ip = sfran_get_client_ip();
        
        if (sfran_is_ip_excluded($current_ip, $exclude_ips)) {
            return false;
        }
        
        // Don't track excluded countries
        $exclude_countries = get_option('sfran_exclude_countries', []);
        if (!empty($exclude_countries)) {
            $country_code = self::get_country_code();
            if (!empty($country_code) && in_array(strtoupper($country_code), $exclude_countries, true)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Output inline verification script in wp_footer
     * 
     * This lightweight script confirms the visitor has a real browser
     * by sending an AJAX ping back to WordPress. Only real browsers
     * that execute JavaScript will trigger this, filtering out bots.
     */
    public static function output_verification_script() {
        // Only output if we tracked a pageview on this request
        if (!self::$should_verify || empty(self::$current_session)) {
            return;
        }
        
        $ajax_url = admin_url('admin-ajax.php');
        $nonce = wp_create_nonce('sfran_verify');
        $session = esc_js(self::$current_session);
        
        // Minimal inline script - uses wp_print_inline_script_tag (WP 5.7+)
        // Uses sendBeacon for non-blocking, falls back to XMLHttpRequest
        $inline_js = '(function(){'
            . 'var d="action=sfran_verify&nonce=' . esc_js( $nonce ) . '&session=' . esc_js( $session ) . '";'
            . 'var u="' . esc_js( $ajax_url ) . '";'
            . 'if(navigator.sendBeacon){navigator.sendBeacon(u,new URLSearchParams(d));}'
            . 'else{var x=new XMLHttpRequest();x.open("POST",u,true);'
            . 'x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");x.send(d);}'
            . '})();';

        wp_print_inline_script_tag( $inline_js );
    }
    
    /**
     * AJAX handler to verify a pageview was from a real browser
     * 
     * When this endpoint is hit, it means JavaScript executed in the visitor's
     * browser, confirming they are not a bot. We mark their recent pageviews
     * as verified.
     */
    public static function ajax_verify_pageview() {
        // Verify nonce
        if (!check_ajax_referer('sfran_verify', 'nonce', false)) {
            wp_send_json_error('Invalid nonce', 403);
            return;
        }
        
        $session_hash = isset($_POST['session']) ? sanitize_text_field(wp_unslash($_POST['session'])) : '';
        
        if (empty($session_hash) || !preg_match('/^[a-f0-9]{64}$/', $session_hash)) {
            wp_send_json_error('Invalid session', 400);
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        
        // Mark all recent unverified rows for this session as verified
        // Limit to last 2 minutes to prevent abuse
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table requires direct query
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET is_verified = 1 WHERE session_hash = %s AND is_verified = 0 AND viewed_at > %s",
            $session_hash,
            gmdate('Y-m-d H:i:s', time() - 120)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        wp_send_json_success();
    }
    
    /**
     * Detect if visitor is a bot
     * 
     * Uses user agent patterns plus heuristic checks. This is a secondary
     * signal -- the primary bot filter is the JS verification system
     * (is_verified column). Bot detection is still useful for analytics
     * about bot traffic volume.
     * 
     * @return bool True if visitor appears to be a bot
     */
    private static function is_bot() {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))) : '';
        
        // Check for missing user agent
        if (empty($ua)) {
            return true;
        }
        
        // Heuristic: no Accept-Language header is a strong bot signal
        if (empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            return true;
        }
        
        // Comprehensive bot patterns (200+ known bots)
        $bot_patterns = [
            // Generic bot identifiers
            'bot', 'crawl', 'spider', 'slurp', 'scraper', 'fetch', 'checker',
            
            // Search engines
            'googlebot', 'bingbot', 'yandexbot', 'baiduspider', 'duckduckbot',
            'sogou', 'exabot', 'ia_archiver', 'archive.org_bot',
            
            // AI crawlers
            'gptbot', 'chatgpt-user', 'claudebot', 'anthropic', 'ccbot',
            'bytespider', 'petalbot', 'cohere-ai', 'diffbot', 'perplexitybot',
            'youbot', 'applebot', 'amazonbot',
            
            // SEO tools
            'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'rogerbot',
            'screaming frog', 'seokicks', 'sistrix', 'blexbot', 'megaindex',
            'serpstatbot', 'seobility', 'linkdexbot', 'mauibot',
            
            // Social media / link previews
            'facebookexternalhit', 'facebot', 'twitterbot', 'linkedinbot',
            'pinterestbot', 'whatsapp', 'telegrambot', 'slackbot',
            'discordbot', 'skypeuripreview', 'embedly', 'quora link preview',
            'redditbot', 'snapchat',
            
            // Monitoring and uptime
            'uptimerobot', 'pingdom', 'statuscake', 'site24x7', 'datadog',
            'newrelicpinger', 'nodeping', 'freshping', 'hetrixtools',
            'montastic', 'gotoassist', 'catchpoint',
            
            // Feed readers
            'feedfetcher', 'feedly', 'newsblur', 'inoreader',
            
            // HTTP libraries and tools
            'curl', 'wget', 'python-requests', 'python-urllib', 'python/',
            'java/', 'apache-httpclient', 'okhttp', 'go-http-client',
            'node-fetch', 'axios', 'http_request', 'libwww-perl', 'lwp-',
            'php/', 'ruby/', 'http.rb', 'faraday', 'rest-client',
            'guzzlehttp', 'dart:', 'aiohttp', 'httpx', 'scrapy',
            
            // Headless browsers and automation
            'phantomjs', 'headlesschrome', 'headless', 'selenium', 'puppeteer',
            'playwright', 'cypress', 'webdriver',
            
            // Security scanners
            'nessus', 'nikto', 'nmap', 'qualys', 'sqlmap', 'zap',
            'burpsuite', 'w3af', 'acunetix', 'netsparker',
            
            // CDN and infrastructure
            'cloudflare', 'fastly', 'varnish',
            
            // Other known bots
            'proximic', 'riddler', 'ltx71', 'masscan', 'zgrab',
            'censys', 'netcraft', 'nimbostratus', 'wappalyzer',
            'builtwith', 'whatcms', 'httpmonitor',
        ];
        
        /**
         * Filter the bot detection patterns
         * 
         * @param array $bot_patterns Array of lowercase strings to match against user agent
         */
        $bot_patterns = apply_filters('sfran_bot_patterns', $bot_patterns);
        
        foreach ($bot_patterns as $pattern) {
            if (strpos($ua, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get referrer
     */
    private static function get_referrer() {
        $referrer = isset($_SERVER['HTTP_REFERER']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        
        if (empty($referrer)) {
            return null;
        }
        
        // Sanitize and limit length
        $referrer = esc_url_raw($referrer);
        $referrer = substr($referrer, 0, 500);
        
        $ref_url_parsed = wp_parse_url($referrer);
        $ref_domain = isset($ref_url_parsed['host']) ? strtolower($ref_url_parsed['host']) : '';
        $ref_domain = preg_replace('/^www\./', '', $ref_domain);

        // Keep on-site referrers (www vs non-www treated as the same host).
        // Previously these were stored as empty, which inflated Direct.

        // Don't track excluded referrer domains (spam filtering)
        $excluded_referrers = get_option('sfran_exclude_referrers', array());
        $builtin_referrers = sfran_get_builtin_spam_referrers();
        $all_excluded = array_merge($builtin_referrers, $excluded_referrers);

        foreach ($all_excluded as $blocked) {
            $blocked = strtolower(trim($blocked));
            if (empty($blocked)) {
                continue;
            }
            if ($ref_domain === $blocked || substr($ref_domain, -(strlen($blocked) + 1)) === '.' . $blocked) {
                return null;
            }
        }
        
        return $referrer;
    }
    
    /**
     * Get UTM parameter
     */
    private static function get_utm($param) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- UTM params from URL are read-only GET params for tracking, no nonce needed
        if (!isset($_GET[$param])) {
            return null;
        }
        $value = sanitize_text_field(wp_unslash($_GET[$param]));
        // phpcs:enable
        return substr($value, 0, 255);
    }
    
    /**
     * Get IP address for storage — respects the anonymize-IP setting.
     *
     * @return string|null IP address (anonymised if setting enabled), or null on failure.
     */
    private static function get_tracking_ip() {
        $ip = sfran_get_client_ip();
        if (empty($ip)) {
            return null;
        }
        if (get_option('sfran_anonymize_ip', false)) {
            // Zero the last octet for IPv4, last 80 bits for IPv6
            if (strpos($ip, ':') !== false) {
                // IPv6 — mask to /48
                $packed = inet_pton($ip);
                if ($packed !== false) {
                    $ip = inet_ntop(substr($packed, 0, 6) . str_repeat("\0", 10));
                }
            } else {
                // IPv4 — mask to /24 (e.g. 1.2.3.4 → 1.2.3.0)
                $ip = preg_replace('/\.\d+$/', '.0', $ip);
            }
        }
        return sanitize_text_field($ip);
    }

    /**
     * Get country code from available sources
     * 
     * Checks in order:
     * 1. CloudFlare header (HTTP_CF_IPCOUNTRY) - most common on live sites
     * 2. Other proxy/CDN headers
     * 3. Returns null if no country data available
     * 
     * @return string|null 2-letter ISO country code or null
     */
    private static function get_country_code() {
        // 1. Check CloudFlare header (most common on live sites)
        if (isset($_SERVER['HTTP_CF_IPCOUNTRY'])) {
            $country = sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_IPCOUNTRY']));
            // CloudFlare returns 2-letter country code, or 'XX' for unknown
            if (!empty($country) && $country !== 'XX' && strlen($country) === 2) {
                return strtoupper($country);
            }
        }
        
        // 2. Check other common proxy/CDN headers
        $headers_to_check = [
            'HTTP_CF_IPCOUNTRY',      // CloudFlare
            'HTTP_CLOUDFRONT_VIEWER_COUNTRY', // AWS CloudFront
            'HTTP_X_COUNTRY_CODE',    // Generic proxy header
        ];
        
        foreach ($headers_to_check as $header) {
            if (isset($_SERVER[$header])) {
                $country = sanitize_text_field(wp_unslash($_SERVER[$header]));
                // Validate: should be 2 uppercase letters
                if (!empty($country) && preg_match('/^[A-Z]{2}$/', $country)) {
                    return strtoupper($country);
                }
            }
        }
        
        // 3. Allow filtering for custom implementations (e.g., MaxMind GeoLite2)
        $country = apply_filters('sfran_get_country_code', null);
        if (!empty($country) && is_string($country) && strlen($country) === 2) {
            return strtoupper($country);
        }
        
        // No country data available
        return null;
    }
    
    /**
     * Get device information (type, browser, OS)
     * 
     * @param string $user_agent User agent string
     * @return array Array with device_type, browser, and os
     */
    private static function get_device_info($user_agent) {
        $ua = strtolower($user_agent);
        
        // Device type
        $device_type = 'desktop';
        if (preg_match('/mobile|android|iphone|ipod/i', $ua)) {
            $device_type = 'mobile';
        } elseif (preg_match('/tablet|ipad/i', $ua)) {
            $device_type = 'tablet';
        }
        
        // Browser detection
        $browser = 'Unknown';
        if (preg_match('/edg/i', $ua)) {
            $browser = 'Edge';
        } elseif (preg_match('/chrome/i', $ua) && !preg_match('/edg/i', $ua)) {
            $browser = 'Chrome';
        } elseif (preg_match('/safari/i', $ua) && !preg_match('/chrome/i', $ua)) {
            $browser = 'Safari';
        } elseif (preg_match('/firefox/i', $ua)) {
            $browser = 'Firefox';
        } elseif (preg_match('/msie|trident/i', $ua)) {
            $browser = 'Internet Explorer';
        } elseif (preg_match('/opera|opr/i', $ua)) {
            $browser = 'Opera';
        }
        
        // OS detection
        $os = 'Unknown';
        if (preg_match('/windows/i', $ua)) {
            $os = 'Windows';
        } elseif (preg_match('/macintosh|mac os x/i', $ua)) {
            $os = 'macOS';
        } elseif (preg_match('/linux/i', $ua)) {
            $os = 'Linux';
        } elseif (preg_match('/android/i', $ua)) {
            $os = 'Android';
        } elseif (preg_match('/iphone|ipad|ipod/i', $ua)) {
            $os = 'iOS';
        }
        
        return [
            'device_type' => $device_type,
            'browser' => $browser,
            'os' => $os
        ];
    }
    
    /**
     * Check if this is the entry page for the session
     * 
     * @param string $session_hash Session hash
     * @return bool True if entry page
     */
    private static function is_entry_page($session_hash) {
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        
        // First check the buffer - if there are any pageviews for this session already in buffer, this is not an entry
        foreach (self::$buffer as $buffered_data) {
            if (isset($buffered_data['session_hash']) && $buffered_data['session_hash'] === $session_hash) {
                return false; // There's already a pageview for this session in the buffer
            }
        }
        
        // Check if column exists before querying
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table, schema check
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SHOW COLUMNS FROM {$table} LIKE %s",
            'is_entry'
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        if (empty($column_exists)) {
            // Column doesn't exist yet, assume this is an entry (will be fixed on upgrade)
            return true;
        }
        
        // Check if there are any previous pageviews for this session in the database
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE session_hash = %s",
            $session_hash
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        return $count === 0 || $count === '0';
    }
    
    /**
     * Check if this is the exit page for the session
     * Note: This is determined at pageview time, so we mark it as potential exit
     * The actual exit is the last pageview before session timeout
     * 
     * @param string $session_hash Session hash
     * @return bool True if this might be exit page (will be updated on next pageview)
     */
    private static function is_exit_page($session_hash) {
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        
        // Check if column exists before trying to update
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table, schema check
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SHOW COLUMNS FROM {$table} LIKE %s",
            'is_exit'
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        if (empty($column_exists)) {
            // Column doesn't exist yet, upgrade will handle it
            // For now, just return true without updating
            return true;
        }
        
        // Mark previous pageviews in this session as non-exit
        // This pageview will be marked as exit until the next one
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET is_exit = 0 WHERE session_hash = %s",
            $session_hash
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        // This pageview is the exit (until next one)
        return true;
    }
    
    /**
     * Create database tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Main analytics table
        $table_analytics = $wpdb->prefix . 'sfran_analytics';
        $sql_analytics = "CREATE TABLE IF NOT EXISTS {$table_analytics} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            post_id BIGINT UNSIGNED,
            post_type VARCHAR(20),
            viewed_at DATETIME NOT NULL,
            visitor_hash VARCHAR(64) NOT NULL,
            session_hash VARCHAR(64) NOT NULL,
            referrer TEXT,
            utm_source VARCHAR(255),
            utm_medium VARCHAR(255),
            utm_campaign VARCHAR(255),
            country_code VARCHAR(2),
            device_type VARCHAR(20),
            browser VARCHAR(50),
            os VARCHAR(50),
            user_agent_hash VARCHAR(64),
            ip_address VARCHAR(45) DEFAULT NULL,
            is_bot TINYINT(1) DEFAULT 0,
            is_entry TINYINT(1) DEFAULT 0,
            is_exit TINYINT(1) DEFAULT 0,
            is_verified TINYINT(1) DEFAULT 0,
            INDEX idx_viewed_at (viewed_at),
            INDEX idx_post_id (post_id),
            INDEX idx_session (session_hash),
            INDEX idx_date_post (viewed_at, post_id),
            INDEX idx_visitor_date (visitor_hash, viewed_at),
            INDEX idx_post_type_date (post_type, viewed_at),
            INDEX idx_bot_filter (is_bot, viewed_at),
            INDEX idx_entry_exit (is_entry, is_exit),
            INDEX idx_browser_os (browser, os),
            INDEX idx_device_type (device_type),
            INDEX idx_verified (is_verified, viewed_at)
        ) {$charset_collate};";
        
        // Meta table
        $table_meta = $wpdb->prefix . 'sfran_analytics_meta';
        $sql_meta = "CREATE TABLE IF NOT EXISTS {$table_meta} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            analytics_id BIGINT UNSIGNED NOT NULL,
            meta_key VARCHAR(255) NOT NULL,
            meta_value LONGTEXT,
            INDEX idx_analytics_id (analytics_id),
            INDEX idx_meta_key (meta_key),
            INDEX idx_analytics_meta (analytics_id, meta_key(191))
        ) {$charset_collate};";
        
        // Buffer table
        $table_buffer = $wpdb->prefix . 'sfran_analytics_buffer';
        $sql_buffer = "CREATE TABLE IF NOT EXISTS {$table_buffer} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            data LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_created (created_at)
        ) {$charset_collate};";
        
        // Campaigns table
        $table_campaigns = $wpdb->prefix . 'sfran_campaigns';
        $sql_campaigns = "CREATE TABLE IF NOT EXISTS {$table_campaigns} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campaign_name VARCHAR(255) NOT NULL,
            note TEXT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_campaign_name (campaign_name(191))
        ) {$charset_collate};";
        
        // UTM saved links table
        $table_utm_links = $wpdb->prefix . 'sfran_utm_links';
        $sql_utm_links = "CREATE TABLE IF NOT EXISTS {$table_utm_links} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campaign_name VARCHAR(255) NOT NULL,
            full_url TEXT NOT NULL,
            page_url TEXT NOT NULL,
            utm_source VARCHAR(255) NOT NULL,
            utm_medium VARCHAR(255) NOT NULL,
            label VARCHAR(255) DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_campaign (campaign_name(191))
        ) {$charset_collate};";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_analytics);
        dbDelta($sql_meta);
        dbDelta($sql_buffer);
        dbDelta($sql_campaigns);
        dbDelta($sql_utm_links);
        
        // Upgrade existing tables if needed (always run to ensure columns exist)
        self::upgrade_tables();
    }
    
    /**
     * Schema version: bump when adding new columns/indexes so upgrade runs again.
     */
    const SCHEMA_VERSION = 3;

    /**
     * Upgrade existing tables to add new columns
     * This should be called whenever tables are checked
     */
    public static function upgrade_tables() {
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';

        // Skip expensive SHOW COLUMNS/INDEX on every request once schema is current (avoids 7 queries per page load).
        $saved_version = (int) get_option('sfran_analytics_schema_version', 0);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table check to skip upgrade
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) === $table;
        if ($saved_version >= self::SCHEMA_VERSION && $table_exists) {
            return;
        }
        if (!$table_exists) {
            return;
        }
        
        // Check if columns exist and add if missing
        $columns_to_add = [
            'browser' => "ALTER TABLE {$table} ADD COLUMN browser VARCHAR(50) AFTER device_type",
            'os' => "ALTER TABLE {$table} ADD COLUMN os VARCHAR(50) AFTER browser",
            'is_entry' => "ALTER TABLE {$table} ADD COLUMN is_entry TINYINT(1) DEFAULT 0 AFTER is_bot",
            'is_exit' => "ALTER TABLE {$table} ADD COLUMN is_exit TINYINT(1) DEFAULT 0 AFTER is_entry",
            'is_verified' => "ALTER TABLE {$table} ADD COLUMN is_verified TINYINT(1) DEFAULT 0 AFTER is_exit",
            'ip_address' => "ALTER TABLE {$table} ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL AFTER user_agent_hash",
        ];
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table, schema migration
        foreach ($columns_to_add as $column => $sql) {
            $column_exists = $wpdb->get_results($wpdb->prepare(
                "SHOW COLUMNS FROM {$table} LIKE %s",
                $column
            ));
            
            if (empty($column_exists)) {
                $wpdb->query($sql);
            }
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        // Add indexes if they don't exist
        $indexes_to_add = [
            'idx_entry_exit' => "ALTER TABLE {$table} ADD INDEX idx_entry_exit (is_entry, is_exit)",
            'idx_browser_os' => "ALTER TABLE {$table} ADD INDEX idx_browser_os (browser, os)",
            'idx_device_type' => "ALTER TABLE {$table} ADD INDEX idx_device_type (device_type)",
            'idx_verified' => "ALTER TABLE {$table} ADD INDEX idx_verified (is_verified, viewed_at)",
            'idx_ip_address' => "ALTER TABLE {$table} ADD INDEX idx_ip_address (ip_address)",
        ];
        
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name safe (from $wpdb->prefix), custom table, schema migration
        foreach ($indexes_to_add as $index_name => $sql) {
            $index_exists = $wpdb->get_results($wpdb->prepare(
                "SHOW INDEX FROM {$table} WHERE Key_name = %s",
                $index_name
            ));
            
            if (empty($index_exists)) {
                $wpdb->query($sql);
            }
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Migration: grandfather existing non-bot data as verified
        // so historical data isn't hidden after the is_verified upgrade
        if ($saved_version < 2) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration query, custom table
            $wpdb->query("UPDATE {$table} SET is_verified = 1 WHERE is_bot = 0 AND is_verified = 0");
        }
        
        update_option('sfran_analytics_schema_version', self::SCHEMA_VERSION);
    }
}
