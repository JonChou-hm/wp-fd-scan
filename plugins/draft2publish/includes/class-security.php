<?php
/**
 * Security Class
 *
 * Implements authentication safeguards for WordPress endpoints:
 * - Rate limiting per IP and per user
 * - Failed attempt logging and blocking
 * - Request validation
 * - Security audit logging
 * - Brute force protection
 *
 * @package AI_Content_Suite
 * @version 2.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class DRAFT2_Security {

    private static $instance = null;

    /**
     * Rate limit configuration
     */
    const RATE_LIMIT_WINDOW = 60; // 60 seconds
    const MAX_REQUESTS_PER_MINUTE = 10;
    const MAX_FAILED_ATTEMPTS = 5;
    const LOCKOUT_DURATION = 900; // 15 minutes
    const MAX_LOCKOUTS_BEFORE_BAN = 3;
    const BAN_DURATION = 86400; // 24 hours

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        // Initialize security tables
        $this->create_security_tables();

        // Add admin notices for locked out users
        add_action('admin_notices', array($this, 'show_security_notices'));
    }

    /**
     * Create database tables for security tracking
     */
    private function create_security_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table_name = $wpdb->prefix . 'draft2_security_log';

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            ip_address varchar(45) NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            endpoint varchar(100) NOT NULL,
            action varchar(50) NOT NULL,
            status varchar(20) NOT NULL,
            message text,
            user_agent varchar(255),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY ip_address (ip_address),
            KEY user_id (user_id),
            KEY created_at (created_at),
            KEY status (status)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Check if request passes security checks
     *
     * @param string $endpoint Endpoint being accessed
     * @return array Status with 'allowed' boolean and 'message' string
     */
    public function check_request($endpoint) {
        $ip = $this->get_client_ip();
        $user_id = get_current_user_id();

        // Check if IP is banned
        if ($this->is_ip_banned($ip)) {
            $this->log_security_event($ip, $user_id, $endpoint, 'access_denied', 'blocked', 'IP address is banned');
            return array(
                'allowed' => false,
                'message' => 'Access denied. Your IP address has been temporarily blocked due to suspicious activity.',
                'retry_after' => $this->get_ban_time_remaining($ip)
            );
        }

        // Check if IP is locked out
        if ($this->is_ip_locked_out($ip)) {
            $this->log_security_event($ip, $user_id, $endpoint, 'access_denied', 'locked', 'IP is locked out');
            return array(
                'allowed' => false,
                'message' => 'Too many failed attempts. Please try again later.',
                'retry_after' => $this->get_lockout_time_remaining($ip)
            );
        }

        // Check rate limit
        if (!$this->check_rate_limit($ip, $endpoint)) {
            $this->log_security_event($ip, $user_id, $endpoint, 'rate_limit', 'blocked', 'Rate limit exceeded');
            return array(
                'allowed' => false,
                'message' => 'Too many requests. Please slow down.',
                'retry_after' => self::RATE_LIMIT_WINDOW
            );
        }

        // All checks passed
        return array('allowed' => true);
    }

    /**
     * Record successful authentication
     *
     * @param string $endpoint Endpoint accessed
     */
    public function record_success($endpoint) {
        $ip = $this->get_client_ip();
        $user_id = get_current_user_id();

        // Reset failed attempt counter
        delete_transient('draft2_failed_attempts_' . md5($ip));
        delete_transient('draft2_lockout_' . md5($ip));

        $this->log_security_event($ip, $user_id, $endpoint, 'access', 'success', 'Request successful');
    }

    /**
     * Record failed authentication attempt
     *
     * @param string $endpoint Endpoint accessed
     * @param string $reason Failure reason
     */
    public function record_failure($endpoint, $reason = 'Authentication failed') {
        $ip = $this->get_client_ip();
        $user_id = get_current_user_id();

        // Increment failed attempt counter
        $attempts_key = 'draft2_failed_attempts_' . md5($ip);
        $attempts = (int) get_transient($attempts_key);
        $attempts++;
        set_transient($attempts_key, $attempts, self::LOCKOUT_DURATION);

        $this->log_security_event($ip, $user_id, $endpoint, 'auth_failed', 'failed', $reason);

        // Check if lockout threshold reached
        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            $this->lockout_ip($ip);
        }
    }

    /**
     * Check rate limit for IP
     *
     * @param string $ip IP address
     * @param string $endpoint Endpoint being accessed
     * @return bool True if within rate limit
     */
    private function check_rate_limit($ip, $endpoint) {
        $key = 'draft2_rate_' . md5($ip . $endpoint);
        $requests = get_transient($key);

        if (false === $requests) {
            // First request in window
            set_transient($key, 1, self::RATE_LIMIT_WINDOW);
            return true;
        }

        if ($requests >= self::MAX_REQUESTS_PER_MINUTE) {
            return false;
        }

        // Increment counter
        set_transient($key, $requests + 1, self::RATE_LIMIT_WINDOW);
        return true;
    }

    /**
     * Check if IP is locked out
     *
     * @param string $ip IP address
     * @return bool True if locked out
     */
    private function is_ip_locked_out($ip) {
        $lockout_key = 'draft2_lockout_' . md5($ip);
        return (bool) get_transient($lockout_key);
    }

    /**
     * Get remaining lockout time
     *
     * @param string $ip IP address
     * @return int Seconds remaining
     */
    private function get_lockout_time_remaining($ip) {
        $lockout_key = 'draft2_lockout_' . md5($ip);
        $lockout_data = get_transient($lockout_key);

        if (!$lockout_data) {
            return 0;
        }

        $remaining = $lockout_data['expires'] - time();
        return max(0, $remaining);
    }

    /**
     * Lockout an IP address
     *
     * @param string $ip IP address
     */
    private function lockout_ip($ip) {
        $lockout_key = 'draft2_lockout_' . md5($ip);
        $lockout_count_key = 'draft2_lockout_count_' . md5($ip);

        // Get lockout count
        $lockout_count = (int) get_transient($lockout_count_key);
        $lockout_count++;
        set_transient($lockout_count_key, $lockout_count, self::BAN_DURATION);

        // Set lockout
        $lockout_data = array(
            'ip' => $ip,
            'count' => $lockout_count,
            'expires' => time() + self::LOCKOUT_DURATION
        );
        set_transient($lockout_key, $lockout_data, self::LOCKOUT_DURATION);

        $this->log_security_event($ip, null, 'system', 'lockout', 'locked', "IP locked out (attempt $lockout_count)");

        // Check if should be banned
        if ($lockout_count >= self::MAX_LOCKOUTS_BEFORE_BAN) {
            $this->ban_ip($ip);
        }
    }

    /**
     * Ban an IP address
     *
     * @param string $ip IP address
     */
    private function ban_ip($ip) {
        $ban_key = 'draft2_banned_' . md5($ip);
        $ban_data = array(
            'ip' => $ip,
            'expires' => time() + self::BAN_DURATION,
            'reason' => 'Multiple lockouts'
        );
        set_transient($ban_key, $ban_data, self::BAN_DURATION);

        $this->log_security_event($ip, null, 'system', 'ban', 'banned', 'IP banned for 24 hours');

        // Send admin notification
        $this->send_security_alert('IP Address Banned', "IP address {$ip} has been banned for 24 hours due to repeated failed attempts.");
    }

    /**
     * Check if IP is banned
     *
     * @param string $ip IP address
     * @return bool True if banned
     */
    private function is_ip_banned($ip) {
        $ban_key = 'draft2_banned_' . md5($ip);
        return (bool) get_transient($ban_key);
    }

    /**
     * Get remaining ban time
     *
     * @param string $ip IP address
     * @return int Seconds remaining
     */
    private function get_ban_time_remaining($ip) {
        $ban_key = 'draft2_banned_' . md5($ip);
        $ban_data = get_transient($ban_key);

        if (!$ban_data) {
            return 0;
        }

        $remaining = $ban_data['expires'] - time();
        return max(0, $remaining);
    }

    /**
     * Log security event to database
     *
     * @param string $ip IP address
     * @param int $user_id User ID
     * @param string $endpoint Endpoint
     * @param string $action Action performed
     * @param string $status Status (success, failed, blocked, etc.)
     * @param string $message Log message
     */
    private function log_security_event($ip, $user_id, $endpoint, $action, $status, $message) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'draft2_security_log';

        $wpdb->insert(
            $table_name,
            array(
                'ip_address' => $ip,
                'user_id' => $user_id,
                'endpoint' => $endpoint,
                'action' => $action,
                'status' => $status,
                'message' => $message,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : '',
                'created_at' => current_time('mysql')
            ),
            array('%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s')
        );

        // Clean old logs (keep 30 days)
        $wpdb->query("DELETE FROM $table_name WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    }

    /**
     * Get client IP address
     *
     * @return string IP address
     */
    private function get_client_ip() {
        $ip = '';

        if (isset($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            // Cloudflare
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
        } elseif (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // Proxy
            $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        } elseif (isset($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        return filter_var(trim($ip), FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Validate request data
     *
     * @param array $data Request data
     * @param array $rules Validation rules
     * @return array Validation result with 'valid' boolean and 'errors' array
     */
    public function validate_request($data, $rules) {
        $errors = array();

        foreach ($rules as $field => $rule) {
            // Check required fields
            if (isset($rule['required']) && $rule['required']) {
                if (!isset($data[$field]) || empty($data[$field])) {
                    $errors[] = ucfirst($field) . ' is required';
                    continue;
                }
            }

            if (!isset($data[$field])) {
                continue;
            }

            $value = $data[$field];

            // Check type
            if (isset($rule['type'])) {
                switch ($rule['type']) {
                    case 'string':
                        if (!is_string($value)) {
                            $errors[] = ucfirst($field) . ' must be a string';
                        }
                        break;
                    case 'int':
                        if (!is_numeric($value)) {
                            $errors[] = ucfirst($field) . ' must be a number';
                        }
                        break;
                    case 'array':
                        if (!is_array($value)) {
                            $errors[] = ucfirst($field) . ' must be an array';
                        }
                        break;
                }
            }

            // Check min length
            if (isset($rule['min_length']) && is_string($value)) {
                if (strlen($value) < $rule['min_length']) {
                    $errors[] = ucfirst($field) . ' must be at least ' . $rule['min_length'] . ' characters';
                }
            }

            // Check max length
            if (isset($rule['max_length']) && is_string($value)) {
                if (strlen($value) > $rule['max_length']) {
                    $errors[] = ucfirst($field) . ' must not exceed ' . $rule['max_length'] . ' characters';
                }
            }

            // Check pattern
            if (isset($rule['pattern'])) {
                if (!preg_match($rule['pattern'], $value)) {
                    $errors[] = ucfirst($field) . ' has invalid format';
                }
            }

            // Check enum values
            if (isset($rule['enum'])) {
                if (!in_array($value, $rule['enum'])) {
                    $errors[] = ucfirst($field) . ' must be one of: ' . implode(', ', $rule['enum']);
                }
            }

            // Check for suspicious patterns.
            // Some fields intentionally accept natural-language prompts that may contain
            // SQL-like words (for example: "create", "update"), so allow per-field opt-out.
            $allow_natural_text = isset($rule['allow_natural_text']) && $rule['allow_natural_text'];
            if (!$allow_natural_text && $this->contains_suspicious_patterns($value)) {
                $errors[] = ucfirst($field) . ' contains invalid characters or patterns';
                $this->log_security_event(
                    $this->get_client_ip(),
                    get_current_user_id(),
                    'validation',
                    'suspicious_input',
                    'blocked',
                    "Suspicious pattern detected in {$field}"
                );
            }
        }

        return array(
            'valid' => empty($errors),
            'errors' => $errors
        );
    }

    /**
     * Check for suspicious patterns (SQL injection, XSS)
     *
     * @param mixed $value Value to check
     * @return bool True if suspicious patterns found
     */
    private function contains_suspicious_patterns($value) {
        if (!is_string($value)) {
            return false;
        }

        $suspicious_patterns = array(
            // SQL injection
            '/\b(SELECT|INSERT|UPDATE|DELETE|DROP|CREATE|ALTER|EXEC|EXECUTE|UNION)\b/i',
            '/(--|;|\/\*|\*\/|xp_|sp_)/i',

            // XSS
            '/(<script|<iframe|<object|<embed|javascript:|onerror=|onload=)/i',
            '/(eval\(|alert\(|confirm\(|prompt\()/i',

            // Command injection
            '/(\||&&|\$\(|`)/',

            // Path traversal
            '/(\.\.\/|\.\.\\\\)/',
        );

        foreach ($suspicious_patterns as $pattern) {
            if (preg_match($pattern, $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Send security alert to admin
     *
     * @param string $subject Email subject
     * @param string $message Email message
     */
    private function send_security_alert($subject, $message) {
        $admin_email = get_option('admin_email');
        $site_name = get_bloginfo('name');

        $subject = "[{$site_name}] Security Alert: {$subject}";
        $message = "Security Alert from Draft2Publish\n\n{$message}\n\nTime: " . current_time('mysql');

        wp_mail($admin_email, $subject, $message);
    }

    /**
     * Show security notices to admin
     */
    public function show_security_notices() {
        $ip = $this->get_client_ip();

        if ($this->is_ip_locked_out($ip)) {
            $remaining = $this->get_lockout_time_remaining($ip);
            $minutes = ceil($remaining / 60);

            echo '<div class="notice notice-error"><p>';
            echo '<strong>Security Notice:</strong> Your IP address is temporarily locked out due to multiple failed attempts. ';
            echo "Please try again in {$minutes} minutes.";
            echo '</p></div>';
        }
    }

    /**
     * Get security statistics
     *
     * @param int $days Number of days to look back
     * @return array Statistics
     */
    public function get_security_stats($days = 7) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'draft2_security_log';

        $stats = array(
            'total_requests' => 0,
            'failed_attempts' => 0,
            'blocked_requests' => 0,
            'unique_ips' => 0,
            'recent_events' => array()
        );

        $since = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Total requests
        $stats['total_requests'] = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE created_at >= %s", $since)
        );

        // Failed attempts
        $stats['failed_attempts'] = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE status = 'failed' AND created_at >= %s", $since)
        );

        // Blocked requests
        $stats['blocked_requests'] = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE status IN ('blocked', 'locked', 'banned') AND created_at >= %s", $since)
        );

        // Unique IPs
        $stats['unique_ips'] = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT ip_address) FROM $table_name WHERE created_at >= %s", $since)
        );

        // Recent events
        $stats['recent_events'] = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table_name WHERE created_at >= %s ORDER BY created_at DESC LIMIT 10",
                $since
            ),
            ARRAY_A
        );

        return $stats;
    }

    /**
     * Manually unblock an IP address
     *
     * @param string $ip IP address to unblock
     */
    public function unblock_ip($ip) {
        $ip_hash = md5($ip);

        delete_transient('draft2_failed_attempts_' . $ip_hash);
        delete_transient('draft2_lockout_' . $ip_hash);
        delete_transient('draft2_lockout_count_' . $ip_hash);
        delete_transient('draft2_banned_' . $ip_hash);

        $this->log_security_event($ip, get_current_user_id(), 'admin', 'unblock', 'success', 'IP manually unblocked by admin');
    }
}

// Initialize security class
function draft2_security() {
    return DRAFT2_Security::get_instance();
}
