<?php
if (!defined('ABSPATH')) exit;

class WPMM_REST_API {

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        register_rest_route('wpmm/v1', '/report', [
            'methods'             => 'GET',
            'callback'            => [__CLASS__, 'handle_report'],
            'permission_callback' => [__CLASS__, 'check_api_key'],
        ]);

        register_rest_route('wpmm/v1', '/scan', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_trigger_scan'],
            'permission_callback' => [__CLASS__, 'check_api_key'],
        ]);

        register_rest_route('wpmm/v1', '/threat-check', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_threat_check'],
            'permission_callback' => [__CLASS__, 'check_api_key'],
        ]);
    }

public static function handle_threat_check(WP_REST_Request $request) {
        $params = $request->get_json_params();
        $ip = isset($params['ip']) ? sanitize_text_field($params['ip']) : '';
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return new WP_Error('wpmm_bad_ip', 'A valid IP address is required.', ['status' => 400]);
        }

        $seen = false;
        $event_count = 0;
        $categories = [];

        if (class_exists('WPMM_Firewall')) {
            global $wpdb;
            $table = $wpdb->prefix . 'wpmm_firewall_events';
            if ($wpdb->get_var("SHOW TABLES LIKE '$table'")) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT category, COUNT(*) as cnt FROM $table WHERE ip_address = %s GROUP BY category", $ip
                ), ARRAY_A);
                foreach ($rows as $r) {
                    $seen = true;
                    $event_count += (int) $r['cnt'];
                    $categories[] = $r['category'];
                }
            }
        }

        return rest_ensure_response([
            'ip'          => $ip,
            'seen'        => $seen,
            'event_count' => $event_count,
            'categories'  => $categories,
            'site_url'    => home_url(),
        ]);
    }

public static function handle_trigger_scan(WP_REST_Request $request) {
        $params = $request->get_json_params();
        $profile = isset($params['profile']) && in_array($params['profile'], ['quick', 'standard', 'deep', 'full'], true)
            ? $params['profile'] : 'standard';

        $result = WPMM_Scanner::run_scan($profile);

        return rest_ensure_response([
            'ok'            => true,
            'profile'       => $profile,
            'files_scanned' => $result['files_scanned'],
            'issues_found'  => $result['issues_found'],
        ]);
    }

public static function check_api_key(WP_REST_Request $request) {
        $provided = $request->get_header('x-wpmm-key');
        $stored = get_option('wpmm_api_key', '');

        if (empty($stored) || empty($provided)) {
            return new WP_Error('wpmm_no_key', 'API key missing.', ['status' => 401]);
        }

        if (!hash_equals($stored, $provided)) {
            return new WP_Error('wpmm_bad_key', 'Invalid API key.', ['status' => 403]);
        }

        return true;
    }

    public static function handle_report(WP_REST_Request $request) {
        $summary = WPMM_Scanner::get_summary();
        $findings = WPMM_Scanner::get_findings();

        $findings_out = array_map(function ($f) {
            return [
                'file_path'  => $f['file_path'],
                'severity'   => $f['severity'],
                'reason'     => $f['reason'],
                'snippet'    => $f['snippet'],
                'first_seen' => $f['first_seen'],
                'last_seen'  => $f['last_seen'],
                'status'     => $f['status'],
            ];
        }, $findings);

        return rest_ensure_response([
            'site_url'        => $summary['site_url'],
            'last_scan'       => $summary['last_scan'],
            'active_issues'   => $summary['active_issues'],
            'critical_issues' => $summary['critical_issues'],
            'findings'        => $findings_out,
            'plugin_version'  => WPMM_VERSION,
        ]);
    }
}
