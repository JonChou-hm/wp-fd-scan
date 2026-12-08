<?php
if (!defined('ABSPATH')) exit;

class WPMM_Risk_Engine {

    const DECAY_WINDOW_DAYS = 30;

protected static function decay_weight($days_ago) {
        if ($days_ago <= 0) return 1.0;
        if ($days_ago >= self::DECAY_WINDOW_DAYS) return 0.0;
        return 1.0 - ($days_ago / self::DECAY_WINDOW_DAYS);
    }

    protected static function days_ago($mysql_datetime) {
        $ts = strtotime($mysql_datetime . ' UTC');
        if (!$ts) return self::DECAY_WINDOW_DAYS;
        return max(0, (time() - $ts) / DAY_IN_SECONDS);
    }

public static function get_ip_risk_score($ip) {
        global $wpdb;
        $score = 0.0;
        $signals = [];

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_firewall_events'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT created_at FROM {$wpdb->prefix}wpmm_firewall_events WHERE ip_address = %s ORDER BY id DESC LIMIT 100", $ip
            ), ARRAY_A);
            $contribution = 0.0;
            foreach ($rows as $r) {
                $contribution += 8 * self::decay_weight(self::days_ago($r['created_at']));
            }
            if ($contribution > 0) {
                $score += $contribution;
                $signals['firewall_events'] = ['count' => count($rows), 'contribution' => round($contribution, 1)];
            }
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_honeypot_hits'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT created_at FROM {$wpdb->prefix}wpmm_honeypot_hits WHERE ip_address = %s ORDER BY id DESC LIMIT 20", $ip
            ), ARRAY_A);
            $contribution = 0.0;
            foreach ($rows as $r) {
                $contribution += 40 * self::decay_weight(self::days_ago($r['created_at']));
            }
            if ($contribution > 0) {
                $score += $contribution;
                $signals['honeypot_hits'] = ['count' => count($rows), 'contribution' => round($contribution, 1)];
            }
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_login_activity'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT created_at FROM {$wpdb->prefix}wpmm_login_activity WHERE ip_address = %s AND status = 'failed' ORDER BY id DESC LIMIT 50", $ip
            ), ARRAY_A);
            $contribution = 0.0;
            foreach ($rows as $r) {
                $contribution += 3 * self::decay_weight(self::days_ago($r['created_at']));
            }
            if ($contribution > 0) {
                $score += $contribution;
                $signals['failed_logins'] = ['count' => count($rows), 'contribution' => round($contribution, 1)];
            }
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_incidents'")) {
            $incident_rows = $wpdb->get_results("SELECT source_ips, severity, last_seen FROM {$wpdb->prefix}wpmm_incidents WHERE status IN ('open','investigating')", ARRAY_A);
            $matched = 0;
            foreach ($incident_rows as $inc) {
                $ips = json_decode($inc['source_ips'], true) ?: [];
                if (in_array($ip, $ips, true)) {
                    $weight = self::decay_weight(self::days_ago($inc['last_seen']));
                    $bonus = ($inc['severity'] === 'critical' ? 35 : ($inc['severity'] === 'high' ? 20 : 10)) * $weight;
                    $score += $bonus;
                    $matched++;
                }
            }
            if ($matched > 0) {
                $signals['open_incidents'] = ['count' => $matched];
            }
        }

        if (class_exists('WPMM_Firewall') && WPMM_Firewall::is_blocked($ip)) {
            $score += 25;
            $signals['currently_blocked'] = true;
        }

        if (class_exists('WPMM_IP_Reputation')) {
            $reputation = WPMM_IP_Reputation::lookup($ip);
            if ($reputation !== null && (int) $reputation['score'] >= 50) {
                $score += 15;
                $signals['external_reputation'] = $reputation['score'];
            }
        }

        return ['ip' => $ip, 'score' => (int) min(100, round($score)), 'signals' => $signals];
    }

public static function get_site_risk_score() {
        global $wpdb;
        $score = 0.0;
        $signals = [];

        if (class_exists('WPMM_Incident')) {
            $open = $wpdb->get_results("SELECT severity FROM {$wpdb->prefix}wpmm_incidents WHERE status IN ('open','investigating')", ARRAY_A);
            $counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
            foreach ($open as $o) {
                if (isset($counts[$o['severity']])) $counts[$o['severity']]++;
            }
            $incident_score = $counts['critical'] * 25 + $counts['high'] * 12 + $counts['medium'] * 5 + $counts['low'] * 2;
            if ($incident_score > 0) {
                $score += $incident_score;
                $signals['open_incidents'] = $counts;
            }
        }

        if (class_exists('WPMM_Scanner')) {
            $summary = WPMM_Scanner::get_summary();
            $critical = (int) ($summary['critical_issues'] ?? 0);
            $active = (int) ($summary['active_issues'] ?? 0);
            if ($critical > 0 || $active > 0) {
                $finding_score = $critical * 15 + max(0, $active - $critical) * 3;
                $score += $finding_score;
                $signals['malware_findings'] = ['critical' => $critical, 'active' => $active];
            }
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_blocked_ips'")) {
            $blocked_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_blocked_ips");
            if ($blocked_count > 0) {
                $block_score = min(15, $blocked_count * 0.5);
                $score += $block_score;
                $signals['currently_blocked_ips'] = $blocked_count;
            }
        }

        return ['score' => (int) min(100, round($score)), 'signals' => $signals];
    }

public static function get_endpoint_risk_score($endpoint) {
        global $wpdb;
        $score = 0.0;
        $signals = [];

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_waf_events'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT created_at, ip_address FROM {$wpdb->prefix}wpmm_waf_events WHERE route = %s ORDER BY id DESC LIMIT 200", $endpoint
            ), ARRAY_A);
            $contribution = 0.0;
            $distinct_ips = [];
            foreach ($rows as $r) {
                $contribution += 6 * self::decay_weight(self::days_ago($r['created_at']));
                if (!empty($r['ip_address'])) $distinct_ips[$r['ip_address']] = true;
            }
            if ($contribution > 0) {
                $score += $contribution;
                $signals['waf_matches'] = ['count' => count($rows), 'distinct_ips' => count($distinct_ips), 'contribution' => round($contribution, 1)];

                if (count($distinct_ips) >= 5) {
                    $score += 15;
                    $signals['multiple_attackers'] = count($distinct_ips);
                }
            }
        }

        return ['endpoint' => $endpoint, 'score' => (int) min(100, round($score)), 'signals' => $signals];
    }

public static function get_user_risk_score($user_id) {
        global $wpdb;
        $score = 0.0;
        $signals = [];
        $user = get_userdata($user_id);
        if (!$user) return ['user_id' => $user_id, 'score' => 0, 'signals' => []];

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_login_activity'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT created_at, status FROM {$wpdb->prefix}wpmm_login_activity WHERE user_login = %s ORDER BY id DESC LIMIT 100", $user->user_login
            ), ARRAY_A);
            $contribution = 0.0;
            $failed_count = 0;
            foreach ($rows as $r) {
                if ($r['status'] === 'failed') {
                    $contribution += 4 * self::decay_weight(self::days_ago($r['created_at']));
                    $failed_count++;
                }
            }
            if ($contribution > 0) {
                $score += $contribution;
                $signals['failed_logins'] = ['count' => $failed_count, 'contribution' => round($contribution, 1)];
            }
        }

        if (in_array('administrator', (array) $user->roles, true)) {
            $signals['is_administrator'] = true;
            if (class_exists('WPMM_User_Security')) {
                $admin_risk = WPMM_User_Security::calculate_admin_risk($user_id);
                if (!empty($admin_risk['reasons'])) {
                    $bonus = count($admin_risk['reasons']) * 8;
                    $score += $bonus;
                    $signals['admin_hardening_flags'] = $admin_risk['reasons'];
                }
            }
        }

        return ['user_id' => $user_id, 'user_login' => $user->user_login, 'score' => (int) min(100, round($score)), 'signals' => $signals];
    }
}
