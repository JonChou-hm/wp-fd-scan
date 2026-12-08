<?php
if (!defined('ABSPATH')) exit;

class WPMM_WAF_Confidence_Scorer {

    public static function score($rule, WPMM_WAF_Match_Result $match, WPMM_WAF_Request_Context $ctx) {
        $base = [
            'critical' => 0.90,
            'high' => 0.75,
            'medium' => 0.55,
            'low' => 0.35,
        ][$rule['severity']] ?? 0.5;

if ($ctx->current_user_id === 0) {
            $base = min(1.0, $base + 0.05);
        } elseif (in_array('manage_options', $ctx->capabilities, true) && strpos($ctx->endpoint, 'admin:') === 0) {
            $base = max(0.0, $base - 0.10);
        }

if (class_exists('WPMM_IP_Reputation') && !empty($ctx->ip)) {
            $base = max(0.0, min(1.0, $base + WPMM_IP_Reputation::confidence_adjustment($ctx->ip)));
        }

        return round($base, 2);
    }

    public static function confidence_band($score) {
        if ($score >= 0.85) return 'critical';
        if ($score >= 0.65) return 'high';
        if ($score >= 0.40) return 'medium';
        return 'low';
    }
}

class WPMM_WAF_False_Positive_Manager {
    const OPTION_KEY = 'wpmm_waf_exceptions';

    public static function get_exceptions() {
        return get_option(self::OPTION_KEY, []);
    }

public static function add_exception($rule_id, array $scope, $reason, $created_by, $expires_in_days = 30) {
        if (empty(array_filter($scope))) {
            return new WP_Error('scope_required', 'An exception must be scoped to at least one of: route, parameter, IP, or user - a completely unscoped exception would disable the rule everywhere, which is never allowed.');
        }
        $exceptions = self::get_exceptions();
        $exceptions[] = [
            'rule_id' => $rule_id,
            'scope' => $scope,
            'reason' => $reason,
            'created_by' => $created_by,
            'created_at' => current_time('mysql', true),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + ($expires_in_days * DAY_IN_SECONDS)),
        ];
        update_option(self::OPTION_KEY, $exceptions);
        return true;
    }

public static function is_excepted($rule_id, WPMM_WAF_Request_Context $ctx) {
        $now = current_time('mysql', true);
        foreach (self::get_exceptions() as $ex) {
            if ($ex['rule_id'] !== $rule_id) continue;
            if ($ex['expires_at'] < $now) continue;
            $scope = $ex['scope'];
            if (!empty($scope['route']) && strpos($ctx->endpoint, $scope['route']) === false) continue;
            if (!empty($scope['user_id']) && (int) $scope['user_id'] !== (int) $ctx->current_user_id) continue;
            return true;
        }
        return false;
    }

    public static function prune_expired() {
        $now = current_time('mysql', true);
        $exceptions = array_values(array_filter(self::get_exceptions(), function ($ex) use ($now) {
            return $ex['expires_at'] >= $now;
        }));
        update_option(self::OPTION_KEY, $exceptions);
    }
}

class WPMM_WAF_Event_Logger {
    const TABLE = 'wpmm_waf_events';

    public static function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . self::TABLE;
        $sql = "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id VARCHAR(40) NOT NULL,
            correlation_id VARCHAR(40) NULL,
            rule_id VARCHAR(20) NOT NULL,
            rule_name VARCHAR(191) NOT NULL,
            method VARCHAR(10) NOT NULL,
            route TEXT NULL,
            matched_field VARCHAR(191) NULL,
            reason TEXT NULL,
            confidence DECIMAL(3,2) NOT NULL DEFAULT 0,
            severity VARCHAR(20) NOT NULL,
            action VARCHAR(20) NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY rule_idx (rule_id),
            KEY created_idx (created_at)
        ) $charset_collate;";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    protected static function redact($value) {
        if (!is_string($value)) return $value;

$value = preg_replace('/([\'"]?password[\'"]?\s*[:=]\s*)[\'"][^\'"]+[\'"]/i', '$1"[REDACTED]"', $value);
        $value = preg_replace('/([\'"]?(api[_-]?key|token|secret)[\'"]?\s*[:=]\s*)[\'"][^\'"]+[\'"]/i', '$1"[REDACTED]"', $value);
        return mb_substr($value, 0, 500); 
    }

    public static function log($rule, WPMM_WAF_Match_Result $match, $confidence, $action, WPMM_WAF_Request_Context $ctx, $correlation_id = null) {
        global $wpdb;
        $ip = class_exists('WPMM_Firewall') ? WPMM_Firewall::get_client_ip() : sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? 'unknown'));

        $wpdb->insert($wpdb->prefix . self::TABLE, [
            'event_id' => wp_generate_password(16, false, false),
            'correlation_id' => $correlation_id,
            'rule_id' => sanitize_text_field((string) $rule['rule_id']),
            'rule_name' => sanitize_text_field((string) $rule['name']),
            'method' => sanitize_text_field((string) $ctx->method),
            'route' => esc_url_raw((string) $ctx->endpoint),
            'matched_field' => sanitize_text_field((string) $match->field),
            'reason' => self::redact($match->reason),
            'confidence' => $confidence,
            'severity' => $rule['severity'],
            'action' => $action,
            'user_id' => $ctx->current_user_id ?: null,
            'ip_address' => $ip,
            'created_at' => current_time('mysql', true),
        ]);

        if (class_exists('WPMM_Activity_Log') && in_array($action, ['block', 'rate_limit'], true)) {
            WPMM_Activity_Log::log('waf_rule_triggered', $rule['rule_id'], "{$rule['name']} ({$rule['rule_id']}) - {$match->reason} - action: {$action}");
        }
    }

    public static function get_recent($limit = 50) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM %i ORDER BY id DESC LIMIT %d", $wpdb->prefix . self::TABLE, $limit), ARRAY_A);
    }
}

class WPMM_WAF_Action_Manager {

    public static function decide($confidence_band) {
        return [
            'critical' => 'block',
            'high' => 'block',
            'medium' => 'log',
            'low' => 'log',
        ][$confidence_band] ?? 'log';
    }

    public static function execute($action, $rule, WPMM_WAF_Match_Result $match) {
        if ($action !== 'block') return; 

        status_header(403);
        nocache_headers();
        header('X-WPMM-WAF-Rule: ' . $rule['rule_id']);
        exit('Forbidden');
    }
}
