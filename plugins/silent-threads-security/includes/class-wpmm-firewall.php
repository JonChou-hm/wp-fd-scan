<?php
if (!defined('ABSPATH')) exit;

class WPMM_Firewall {

    const TABLE = 'wpmm_blocked_ips';
    const TABLE_EVENTS = 'wpmm_firewall_events';
    const TABLE_LOGIN_ATTEMPTS = 'wpmm_login_attempts';
    const TABLE_ENDPOINT_HITS = 'wpmm_endpoint_hits';

    const BRUTE_FORCE_WINDOW = 15 * MINUTE_IN_SECONDS;
    const BRUTE_FORCE_THRESHOLD = 5;
    const WAF_BLOCK_THRESHOLD = 4;

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        $table = $wpdb->prefix . self::TABLE;
        $sql1 = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_address VARCHAR(45) NOT NULL,
            reason TEXT NOT NULL,
            category VARCHAR(20) NOT NULL DEFAULT 'complex',
            blocked_by VARCHAR(20) NOT NULL DEFAULT 'manual',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY ip_unique (ip_address),
            KEY status_idx (status)
        ) $charset_collate;";

        $events_table = $wpdb->prefix . self::TABLE_EVENTS;
        $sql2 = "CREATE TABLE $events_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_address VARCHAR(45) NOT NULL,
            category VARCHAR(20) NOT NULL,
            reason TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY ip_idx (ip_address),
            KEY created_idx (created_at)
        ) $charset_collate;";

        $attempts_table = $wpdb->prefix . self::TABLE_LOGIN_ATTEMPTS;
        $sql3 = "CREATE TABLE $attempts_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_address VARCHAR(45) NOT NULL,
            username VARCHAR(60) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY ip_idx (ip_address),
            KEY created_idx (created_at)
        ) $charset_collate;";

        $hits_table = $wpdb->prefix . self::TABLE_ENDPOINT_HITS;
        $sql4 = "CREATE TABLE $hits_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            ip_address VARCHAR(45) NOT NULL,
            endpoint VARCHAR(50) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY ip_endpoint_idx (ip_address, endpoint),
            KEY created_idx (created_at)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
        dbDelta($sql4);
    }

    public static function init() {

add_action('init', [__CLASS__, 'check_request'], 1);
        add_action('wp_login_failed', [__CLASS__, 'handle_failed_login']);
        add_action('admin_post_wpmm_block_ip', [__CLASS__, 'handle_block_ip']);
        add_action('admin_post_wpmm_unblock_ip', [__CLASS__, 'handle_unblock_ip']);

        add_action('wpmm_cleanup_hits_event', [__CLASS__, 'cleanup_old_hits']);
        if (!wp_next_scheduled('wpmm_cleanup_hits_event')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'wpmm_cleanup_hits_event');
        }
    }

    public static function cleanup_old_hits() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_ENDPOINT_HITS;
        $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created_at < %s", gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)));
    }

// Cloudflare's published edge ranges (https://www.cloudflare.com/ips/). Filterable: wpmm_cloudflare_ranges.
    const CLOUDFLARE_RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];
    const OPTION_TRUSTED_PROXIES = 'wpmm_trusted_proxies';

    /**
     * The visitor's IP address. Forwarded-IP headers are only believed when the connection itself comes from a
     * proxy we trust, so a visitor can't pick their own IP by sending a header:
     *  - REMOTE_ADDR is a Cloudflare edge address: CF-Connecting-IP (set by Cloudflare);
     *  - REMOTE_ADDR is a trusted proxy (the host's own reverse proxy on a private/loopback address, or an
     *    address listed in Settings > Trusted proxies / the wpmm_trusted_proxies filter): X-Forwarded-For is read
     *    from the right, skipping trusted proxies, and the first address that is not one is the visitor
     *    (the left-most entries are whatever the visitor sent and are never trusted); then X-Real-IP;
     *  - anything else: REMOTE_ADDR, headers ignored.
     */
    public static function get_client_ip() {
        $remote = isset($_SERVER['REMOTE_ADDR']) ? trim(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']))) : '';
        if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) return $remote;

        $cf_ranges = (array) apply_filters('wpmm_cloudflare_ranges', self::CLOUDFLARE_RANGES);
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && self::ip_in_any($remote, $cf_ranges)) {
            $cf = trim(sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP'])));
            if (filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
        }

        if (!self::is_trusted_proxy($remote)) return $remote;

        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $hops = array_reverse(array_map('trim', explode(',', sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])))));
            foreach ($hops as $hop) {
                if (!filter_var($hop, FILTER_VALIDATE_IP)) break; // malformed: stop, don't guess
                if (!self::is_trusted_proxy($hop) && !self::ip_in_any($hop, $cf_ranges)) return $hop;
            }
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $real = trim(sanitize_text_field(wp_unslash($_SERVER['HTTP_X_REAL_IP'])));
            if (filter_var($real, FILTER_VALIDATE_IP)) return $real;
        }
        return $remote;
    }

    /** A proxy whose forwarded headers we believe: private/loopback (the host's own) or configured. */
    public static function is_trusted_proxy($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
        $configured = array_filter(array_map('trim', (array) get_option(self::OPTION_TRUSTED_PROXIES, [])));
        $configured = (array) apply_filters('wpmm_trusted_proxies', $configured);
        return self::ip_in_any($ip, $configured);
    }

    /** Saves the trusted proxy list (IPs or CIDR ranges); invalid entries are dropped. Returns the saved list. */
    public static function set_trusted_proxies($entries) {
        $out = [];
        foreach ((array) $entries as $e) {
            $e = trim((string) $e);
            if ($e === '') continue;
            [$addr, $bits] = array_pad(explode('/', $e, 2), 2, null);
            if (!filter_var($addr, FILTER_VALIDATE_IP)) continue;
            $max = strpos($addr, ':') !== false ? 128 : 32;
            if ($bits !== null && (!ctype_digit($bits) || (int) $bits > $max)) continue;
            $out[] = $e;
        }
        $out = array_values(array_unique($out));
        update_option(self::OPTION_TRUSTED_PROXIES, $out, false);
        return $out;
    }

    public static function ip_in_any($ip, array $ranges) {
        foreach ($ranges as $r) {
            if (self::ip_matches_range($ip, (string) $r)) return true;
        }
        return false;
    }

    /** IPv4 and IPv6, exact address or CIDR. */
    public static function ip_matches_range($ip, $range) {
        [$subnet, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
        $a = @inet_pton($ip);
        $b = @inet_pton($subnet);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
        $max = strlen($a) * 8;
        $bits = $bits === null ? $max : (int) $bits;
        if ($bits < 0 || $bits > $max) return false;
        $bytes = intdiv($bits, 8);
        if ($bytes && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) return false;
        $rest = $bits % 8;
        if ($rest) {
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($a[$bytes]) & $mask) !== (ord($b[$bytes]) & $mask)) return false;
        }
        return true;
    }

    public static function is_blocked($ip) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE ip_address = %s AND status = 'active'",
            $ip
        ));
        return (bool) $row;
    }

const OPTION_TRUSTED_IPS = 'wpmm_trusted_ips';
    const OPTION_RATE_LIMITS = 'wpmm_rate_limits';

public static function get_rate_limits() {
        $defaults = [
            'login'      => ['limit' => 10,  'window' => 5 * MINUTE_IN_SECONDS],
            'comments'   => ['limit' => 10,  'window' => 5 * MINUTE_IN_SECONDS],
            'rest_api'   => ['limit' => 100, 'window' => MINUTE_IN_SECONDS],
            'xmlrpc'     => ['limit' => 10,  'window' => MINUTE_IN_SECONDS],
            'admin_ajax' => ['limit' => 200, 'window' => MINUTE_IN_SECONDS],
        ];
        $saved = get_option(self::OPTION_RATE_LIMITS, []);
        if (!is_array($saved)) $saved = [];
        foreach ($defaults as $key => $default) {
            if (isset($saved[$key]['limit'])) $defaults[$key]['limit'] = max(1, (int) $saved[$key]['limit']);
            if (isset($saved[$key]['window'])) $defaults[$key]['window'] = max(10, (int) $saved[$key]['window']);
        }
        return $defaults;
    }

    public static function save_rate_limits($limits) {
        $clean = [];
        foreach (['login', 'comments', 'rest_api', 'xmlrpc', 'admin_ajax'] as $key) {
            $clean[$key] = [
                'limit'  => isset($limits[$key]['limit']) ? max(1, (int) $limits[$key]['limit']) : 10,
                'window' => isset($limits[$key]['window']) ? max(10, (int) $limits[$key]['window']) : 60,
            ];
        }
        update_option(self::OPTION_RATE_LIMITS, $clean);
    }

    public static function check_request() {

if (is_admin() || (defined('WP_CLI') && WP_CLI) || wp_doing_cron()) {
            return;
        }

        $ip = self::get_client_ip();
        if ($ip === '') return;

if (self::is_trusted_ip($ip)) return;

        self::check_country_block($ip);

        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

$is_logout_request = (strpos($uri, 'wp-login.php') !== false)
            && isset($_GET['action']) && $_GET['action'] === 'logout';
        if ($is_logout_request) {
            return;
        }

        if (self::is_blocked($ip)) {
            self::record_event($ip, self::get_ip_category($ip), 'Blocked IP attempted to access the site again');
            self::deny();
        }

        self::check_fake_crawler($ip);

        if (preg_match('#/wp-content/uploads/.*\.(php\d?|phtml|phar)(\?|$)#i', $uri)) {
            $safe_uri = function_exists('mb_substr') ? mb_substr($uri, 0, 300) : substr($uri, 0, 300);
            $reason = "Attempted to access a PHP file inside wp-content/uploads/ (PHP execution should never happen there) - requested: $safe_uri";
            self::record_event($ip, 'complex', $reason);
            self::block_ip($ip, $reason, 'auto', 'complex');
            self::deny();
        }

        if (preg_match('/FilesMan|c99shell|r57shell|b374k|wso[_\s-]*shell|wp-vcd|shell\.php|wso\.php|c99\.php|r57\.php/i', $uri)) {
            $safe_uri = function_exists('mb_substr') ? mb_substr($uri, 0, 300) : substr($uri, 0, 300);
            $reason = "Requested a URL matching a known webshell filename/signature - requested: $safe_uri";
            self::record_event($ip, 'complex', $reason);
            self::block_ip($ip, $reason, 'auto', 'complex');
            self::deny();
        }

self::run_waf_check($ip, $uri);

$rl = self::get_rate_limits();
        if (strpos($uri, 'wp-login.php') !== false && (isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '') === 'POST') {
            self::check_rate_limit($ip, 'login', $rl['login']['limit'], $rl['login']['window']);
        }
        if (strpos($uri, 'wp-comments-post.php') !== false) {
            self::check_rate_limit($ip, 'comments', $rl['comments']['limit'], $rl['comments']['window']);
        }
        if (strpos($uri, '/wp-json/') !== false || strpos($uri, 'rest_route=') !== false) {
            self::check_rate_limit($ip, 'rest_api', $rl['rest_api']['limit'], $rl['rest_api']['window']);
        }
        if (strpos($uri, 'admin-ajax.php') !== false) {
            self::check_rate_limit($ip, 'admin_ajax', $rl['admin_ajax']['limit'], $rl['admin_ajax']['window']);
        }
        if (strpos($uri, 'xmlrpc.php') !== false) {
            self::check_rate_limit($ip, 'xmlrpc', $rl['xmlrpc']['limit'], $rl['xmlrpc']['window']);

$body = file_get_contents('php://input');
            if ($body && substr_count($body, '<methodName>') > 10) {
                $reason = 'xmlrpc.php request with an unusually large system.multicall batch (known abuse pattern)';
                self::record_event($ip, 'xmlrpc_abuse', $reason);
                self::block_ip($ip, $reason, 'auto', 'xmlrpc_abuse');
                self::deny();
            }
        }
    }

protected static function check_fake_crawler($ip) {
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        if (!$ua) return;

        $crawlers = [
            'Googlebot'   => '#\.google(bot)?\.com$#i',
            'bingbot'     => '#\.search\.msn\.com$#i',
        ];

        $matched_name = null;
        foreach (array_keys($crawlers) as $name) {
            if (stripos($ua, $name) !== false) { $matched_name = $name; break; }
        }
        if (!$matched_name) return; 

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return; 
        }

        $cache_key = 'wpmm_crawler_verify_' . md5($ip . $matched_name);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            if ($cached === 'fake') self::flag_fake_crawler($ip, $matched_name);
            return;
        }

        $hostname = @gethostbyaddr($ip);
        $is_genuine = false;

        if ($hostname && $hostname !== $ip && preg_match($crawlers[$matched_name], $hostname)) {
            $forward_ip = @gethostbyname($hostname);
            $is_genuine = ($forward_ip === $ip);
        }

        set_transient($cache_key, $is_genuine ? 'genuine' : 'fake', DAY_IN_SECONDS);

        if (!$is_genuine) {
            self::flag_fake_crawler($ip, $matched_name);
        }
    }

    protected static function flag_fake_crawler($ip, $claimed_name) {
        $reason = "Request claimed to be $claimed_name via its User-Agent, but reverse-DNS verification failed - this is a common technique for scrapers/spammers to impersonate a trusted search engine and evade rules that treat real crawler traffic more leniently";
        self::record_event($ip, 'fake_crawler', $reason);
        self::block_ip($ip, $reason, 'auto', 'fake_crawler');
        self::deny();
    }

const OPTION_BLOCKED_COUNTRIES = 'wpmm_blocked_countries';
    const OPTION_COUNTRY_BLOCK_MODE = 'wpmm_country_block_mode'; 

    public static function get_blocked_countries() {
        $countries = get_option(self::OPTION_BLOCKED_COUNTRIES, []);
        return is_array($countries) ? $countries : [];
    }

    public static function get_country_block_mode() {
        $mode = get_option(self::OPTION_COUNTRY_BLOCK_MODE, 'blocklist');
        return in_array($mode, ['blocklist', 'allowlist'], true) ? $mode : 'blocklist';
    }

    protected static function check_country_block($ip) {
        if (!class_exists('WPMM_Premium_Gate') || !WPMM_Premium_Gate::has_access('country_blocking')) return;
        $countries = self::get_blocked_countries();
        if (empty($countries)) return; 

if (is_user_logged_in()) return;

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return; 
        }

        $geo = class_exists('WPMM_GeoIP') ? WPMM_GeoIP::lookup($ip) : ['country_code' => ''];
        $country_code = strtoupper($geo['country_code'] ?? '');
        if (!$country_code) return; 

        $mode = self::get_country_block_mode();
        $in_list = in_array($country_code, $countries, true);

$should_block = ($mode === 'blocklist') ? $in_list : !$in_list;
        if (!$should_block) return;

        $reason = ($mode === 'blocklist')
            ? "Request from {$geo['country']} ($country_code), which is on this site's country blocklist"
            : "Request from {$geo['country']} ($country_code), which is not on this site's country allowlist (only specifically permitted countries can reach this site)";

        self::record_event($ip, 'country_block', $reason);
        self::deny();

}

public static function get_trusted_ips() {
        $ips = get_option(self::OPTION_TRUSTED_IPS, []);
        return is_array($ips) ? $ips : [];
    }

    public static function is_trusted_ip($ip) {
        foreach (array_keys(self::get_trusted_ips()) as $entry) {
            if (strpos($entry, '/') !== false) {
                if (self::ip_in_cidr($ip, $entry)) return true;
            } elseif ($entry === $ip) {
                return true;
            }
        }
        return false;
    }

    protected static function ip_in_cidr($ip, $cidr) {
        if (strpos($ip, ':') !== false) return false; 
        [$subnet, $bits] = array_pad(explode('/', $cidr), 2, 32);
        $bits = (int) $bits;
        if ($bits < 0 || $bits > 32) return false;

        $ip_long = ip2long($ip);
        $subnet_long = ip2long($subnet);
        if ($ip_long === false || $subnet_long === false) return false;

        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));
        return ($ip_long & $mask) === ($subnet_long & $mask);
    }

    public static function add_trusted_ip($entry, $label = '') {
        $entry = trim($entry);
        if (!$entry) return new WP_Error('empty', 'Please enter an IP address or CIDR range.');

        $ip_part = strtok($entry, '/');
        if (!filter_var($ip_part, FILTER_VALIDATE_IP)) {
            return new WP_Error('invalid', "\"$entry\" doesn't look like a valid IP address or CIDR range (e.g. 203.0.113.5 or 203.0.113.0/24).");
        }

        $ips = self::get_trusted_ips();
        $ips[$entry] = ['label' => sanitize_text_field($label), 'added_at' => current_time('mysql', true)];
        update_option(self::OPTION_TRUSTED_IPS, $ips);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('trusted_ip_added', $entry, 'Added to the firewall trust list - this source now bypasses all firewall checks' . ($label ? " ($label)" : ''));
        }
        return true;
    }

    public static function remove_trusted_ip($entry) {
        $ips = self::get_trusted_ips();
        unset($ips[$entry]);
        update_option(self::OPTION_TRUSTED_IPS, $ips);
    }

protected static function waf_rules() {
        return [
            '/(\bunion\b(\s|%20|\/\*.*?\*\/)+\bselect\b)|(\bselect\b.{1,60}\bfrom\b.{1,60}\binformation_schema\b)/i' => ['sqli', 4],
            '/\bor\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?(\s|$|--|#)/i' => ['sqli', 3],
            '/[\'"]\s*or\s*[\'"]\s*[\'"]\s*=\s*[\'"]/i' => ['sqli', 4],
            '/\b(sleep|benchmark)\s*\(\s*\d/i' => ['sqli', 3],
            '/<script[^>]*>|javascript\s*:|on(error|load|click|mouseover|focus)\s*=\s*[\'"]/i' => ['xss', 3],
            '/<img[^>]*onerror\s*=/i' => ['xss', 3],
            '/(\.\.\/){2,}|(\.\.\\\\){2,}|\/etc\/passwd|php:\/\/(input|filter|data)/i' => ['lfi', 4],
            '/\b(system|exec|shell_exec|passthru|proc_open)\s*\(/i' => ['php_injection', 3],
            '/\bunion\b.{1,10}\bselect\b.{1,10}\b(null|version|database)\b/i' => ['sqli', 4],
        ];
    }

    protected static function score_value($value) {
        $score = 0;
        $categories = [];
        $value = (string) $value;
        foreach (self::waf_rules() as $pattern => $meta) {
            if (preg_match($pattern, $value)) {
                $score += $meta[1];
                $categories[] = $meta[0];
            }
        }
        return [$score, $categories];
    }

    protected static function run_waf_check($ip, $uri) {
        $total_score = 0;
        $categories = [];

        $inputs = array_merge(
            is_array($_GET) ? $_GET : [],
            is_array($_POST) ? $_POST : [] // phpcs:ignore WordPress.Security.NonceVerification.Missing -- firewall inspection: the raw request is read only to detect attacks, nothing is processed or saved.
        );

        foreach ($inputs as $value) {
            if (!is_string($value)) continue;
            [$score, $cats] = self::score_value(wp_unslash($value));
            $total_score += $score;
            $categories = array_merge($categories, $cats);
        }

        [$uri_score, $uri_cats] = self::score_value(urldecode($uri));
        $total_score += $uri_score;
        $categories = array_merge($categories, $uri_cats);

        if ($total_score <= 0) return;

        $categories = array_unique($categories);
        $safe_uri = function_exists('mb_substr') ? mb_substr($uri, 0, 300) : substr($uri, 0, 300);
        $reason = 'Request matched WAF pattern(s): ' . implode(', ', $categories) . " (risk score $total_score) - requested: $safe_uri";

        if ($total_score >= self::WAF_BLOCK_THRESHOLD) {
            self::record_event($ip, 'waf', $reason);
            self::block_ip($ip, $reason, 'auto', 'waf');
            self::deny();
        } else {

self::record_event($ip, 'waf_suspicious', $reason);
        }
    }

protected static function check_rate_limit($ip, $endpoint, $limit, $window_seconds) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_ENDPOINT_HITS;

        $wpdb->insert($table, [
            'ip_address' => $ip,
            'endpoint'   => $endpoint,
            'created_at' => current_time('mysql', true),
        ]);

        $since = gmdate('Y-m-d H:i:s', time() - $window_seconds);
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE ip_address = %s AND endpoint = %s AND created_at >= %s",
            $ip, $endpoint, $since
        ));

        if ($count > $limit) {
            $reason = "Exceeded rate limit for '$endpoint': $count requests in " . round($window_seconds / 60, 1) . ' minute(s)';
            self::record_event($ip, 'rate_limit', $reason);
            status_header(429);
            nocache_headers();
            wp_die('Too Many Requests. Please slow down and try again shortly.', 'Too Many Requests', ['response' => 429]);
        }
    }

public static function handle_failed_login($username) {
        $ip = self::get_client_ip();
        if ($ip === '') return;

        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_LOGIN_ATTEMPTS, [
            'ip_address' => $ip,
            'username'   => sanitize_user($username),
            'created_at' => current_time('mysql', true),
        ]);

        self::record_event($ip, 'brute_force', "Failed login attempt (username attempted: " . sanitize_user($username) . ')');

        $window_start = gmdate('Y-m-d H:i:s', time() - self::BRUTE_FORCE_WINDOW);
        $recent_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE ip_address = %s AND created_at >= %s", $wpdb->prefix . self::TABLE_LOGIN_ATTEMPTS,
            $ip, $window_start
        ));

        if ($recent_count >= self::BRUTE_FORCE_THRESHOLD && !self::is_blocked($ip)) {
            self::block_ip($ip, "$recent_count failed login attempts within 15 minutes (brute-force pattern)", 'auto', 'brute_force');
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('brute_force_attack', "IP $ip blocked after $recent_count failed login attempts in 15 minutes", 'high');
            }
        }
    }

    protected static function deny() {
        status_header(403);
        nocache_headers();
        wp_die('Forbidden.', 'Forbidden', ['response' => 403]);
    }

    protected static function get_ip_category($ip) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $cat = $wpdb->get_var($wpdb->prepare("SELECT category FROM $table WHERE ip_address = %s", $ip));
        return $cat ?: 'complex';
    }

public static function record_event($ip, $category, $reason) {
        global $wpdb;
        $wpdb->insert($wpdb->prefix . self::TABLE_EVENTS, [
            'ip_address' => $ip,
            'category'   => $category,
            'reason'     => $reason,
            'created_at' => current_time('mysql', true),
        ]);

        self::maybe_alert_on_spike();
    }

protected static function maybe_alert_on_spike($threshold = 15, $window_minutes = 10) {
        if (!class_exists('WPMM_Notifications')) return;
        if (get_transient('wpmm_spike_alert_sent')) return;

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        $since = gmdate('Y-m-d H:i:s', time() - $window_minutes * MINUTE_IN_SECONDS);
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE created_at >= %s", $since));

        if ($count >= $threshold) {
            WPMM_Notifications::notify('firewall_block_spike', "$count firewall events recorded in the last $window_minutes minutes - possible coordinated attack", 'high');
            set_transient('wpmm_spike_alert_sent', 1, $window_minutes * MINUTE_IN_SECONDS);
        }
    }

    public static function is_never_auto_block_ip($ip) {
        $ip = (string) $ip;
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
        if (!empty($_SERVER['SERVER_ADDR']) && $ip === $_SERVER['SERVER_ADDR']) return true;
        if (self::is_trusted_ip($ip)) return true;
        return false;
    }

    public static function block_ip($ip, $reason, $by = 'manual', $category = 'manual') {
        if ($by !== 'manual' && self::is_never_auto_block_ip($ip)) {
            $once = 'wpmm_autoblock_skip_' . md5($ip);
            if (!get_transient($once) && class_exists('WPMM_Activity_Log')) {
                set_transient($once, 1, HOUR_IN_SECONDS);
                WPMM_Activity_Log::log('auto_block_skipped', $ip, 'Not blocked automatically: private, loopback, this server or a trusted IP. Reason that would have applied: ' . $reason);
            }
            return false;
        }
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $existing = $wpdb->get_row($wpdb->prepare("SELECT id FROM $table WHERE ip_address = %s", $ip));

        if ($existing) {
            $wpdb->update($table, [
                'status'     => 'active',
                'reason'     => $reason,
                'category'   => $category,
                'blocked_by' => $by,
            ], ['id' => $existing->id]);
        } else {
            $wpdb->insert($table, [
                'ip_address' => $ip,
                'reason'     => $reason,
                'category'   => $category,
                'blocked_by' => $by,
                'status'     => 'active',
                'created_at' => current_time('mysql', true),
            ]);
        }

        WPMM_Activity_Log::log(
            'ip_blocked',
            $ip,
            $reason,
            $by === 'auto' ? 'auto (firewall)' : null
        );

do_action('wpmm_ip_blocked', $ip, $reason);
    }

    public static function unblock_ip($id) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $row = $wpdb->get_row($wpdb->prepare("SELECT ip_address FROM $table WHERE id = %d", $id));
        if (!$row) return false;

        $wpdb->update($table, ['status' => 'removed'], ['id' => (int) $id]);
        WPMM_Activity_Log::log('ip_unblocked', $row->ip_address, 'Manually unblocked from the dashboard');
        return true;
    }

    public static function get_blocked_ips() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        return $wpdb->get_results("SELECT * FROM $table WHERE status = 'active' ORDER BY created_at DESC", ARRAY_A);
    }

public static function get_attack_summary() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;

        $periods = [
            'today' => "created_at >= CURDATE()",
            'week'  => "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            'month' => "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
        ];

$categories = ['complex', 'brute_force', 'xmlrpc_abuse', 'waf', 'waf_suspicious', 'rate_limit'];

        $summary = [];
        foreach ($periods as $key => $where) {
            $case_sql = implode(', ', array_map(function ($c) {
                return "SUM(CASE WHEN category = '$c' THEN 1 ELSE 0 END) AS `{$c}_count`";
            }, $categories));

            $row = $wpdb->get_row("SELECT $case_sql, COUNT(*) AS total_count FROM $table WHERE $where", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $case_sql, $table and $where are built only from fixed strings defined in this method.

            $breakdown = [];
            foreach ($categories as $c) {
                $breakdown[$c] = (int) ($row["{$c}_count"] ?? 0);
            }
            $breakdown['total'] = (int) ($row['total_count'] ?? 0);
            $summary[$key] = $breakdown;
        }
        return $summary;
    }

public static function get_event_series($range = '30days') {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        $series = [];

        if ($range === '24hours') {
            $rows = $wpdb->get_results(
                "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS bucket, COUNT(*) AS c
                 FROM $table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 GROUP BY bucket ORDER BY bucket", ARRAY_A
            );
            $lookup = array_column($rows, 'c', 'bucket');
            for ($i = 23; $i >= 0; $i--) {
                $bucket = gmdate('Y-m-d H:00:00', time() - $i * HOUR_IN_SECONDS);
                $series[gmdate('g A', strtotime($bucket))] = (int) ($lookup[$bucket] ?? 0);
            }
        } else {
            $rows = $wpdb->get_results(
                "SELECT DATE(created_at) AS bucket, COUNT(*) AS c
                 FROM $table WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 GROUP BY bucket ORDER BY bucket", ARRAY_A
            );
            $lookup = array_column($rows, 'c', 'bucket');
            for ($i = 29; $i >= 0; $i--) {
                $bucket = gmdate('Y-m-d', time() - $i * DAY_IN_SECONDS);
                $series[gmdate('M j', strtotime($bucket))] = (int) ($lookup[$bucket] ?? 0);
            }
        }

        return $series;
    }

public static function get_top_attacking_ips($range = '24hours', $limit = 10) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;

        $hours = ['24hours' => 24, '7days' => 24 * 7, '30days' => 24 * 30];
        $since = gmdate('Y-m-d H:i:s', time() - ($hours[$range] ?? 24) * HOUR_IN_SECONDS);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ip_address, COUNT(*) AS block_count,
                MIN(created_at) AS first_seen, MAX(created_at) AS last_seen,
                SUM(CASE WHEN category IN ('waf','complex','xmlrpc_abuse') THEN 3 WHEN category = 'brute_force' THEN 2 ELSE 1 END) AS threat_score
             FROM $table WHERE created_at >= %s
             GROUP BY ip_address ORDER BY block_count DESC LIMIT %d",
            $since, $limit
        ), ARRAY_A);

        foreach ($rows as &$row) {
            $geo = WPMM_GeoIP::lookup($row['ip_address']);
            $row['country'] = $geo['country'];
            $row['country_code'] = $geo['country_code'];
            $row['asn'] = isset($geo['asn']) ? $geo['asn'] : '';
        }

        return $rows;
    }

    public static function get_events_for_ip($ip, $limit = 100) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE ip_address = %s ORDER BY id DESC LIMIT %d", $ip, $limit
        ), ARRAY_A);
    }

    public static function handle_block_ip() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_block_ip');

        $ip = isset($_POST['ip_address']) ? sanitize_text_field(wp_unslash($_POST['ip_address'])) : '';
        $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : 'Manually blocked';

        if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) {
            self::block_ip($ip, $reason, 'manual', 'manual');
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall'));
        exit;
    }

    public static function handle_unblock_ip() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_unblock_ip');

        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if ($id) self::unblock_ip($id);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=firewall'));
        exit;
    }
}
