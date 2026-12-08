<?php
if (!defined('ABSPATH')) exit;

class WPMM_Incident {

    const TABLE_INCIDENTS = 'wpmm_incidents';
    const TABLE_EVENTS = 'wpmm_incident_events';
    const TABLE_SNAPSHOTS = 'wpmm_incident_snapshots';

const CORRELATION_WINDOW = 1800; 

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        $incidents = $wpdb->prefix . self::TABLE_INCIDENTS;
        $sql1 = "CREATE TABLE $incidents (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            severity VARCHAR(20) NOT NULL,
            risk_score INT UNSIGNED NOT NULL DEFAULT 0,
            confidence VARCHAR(20) NOT NULL DEFAULT 'medium',
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            source_ips TEXT NULL,
            users TEXT NULL,
            files TEXT NULL,
            domains TEXT NULL,
            signal_types TEXT NULL,
            kill_chain_stages TEXT NULL,
            first_seen DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status_idx (status),
            KEY severity_idx (severity)
        ) $charset_collate;";

        $events = $wpdb->prefix . self::TABLE_EVENTS;
        $sql2 = "CREATE TABLE $events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            incident_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(50) NOT NULL,
            event_source VARCHAR(50) NOT NULL,
            event_time DATETIME NOT NULL,
            description TEXT NOT NULL,
            ip_address VARCHAR(45) NULL,
            PRIMARY KEY (id),
            KEY incident_idx (incident_id)
        ) $charset_collate;";

        $snapshots = $wpdb->prefix . self::TABLE_SNAPSHOTS;
        $sql3 = "CREATE TABLE $snapshots (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            incident_id BIGINT UNSIGNED NULL,
            website VARCHAR(255) NOT NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'medium',
            snapshot_data LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY incident_idx (incident_id)
        ) $charset_collate;";

        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }

    public static function init() {
        add_action('admin_post_wpmm_run_correlation', [__CLASS__, 'handle_run_correlation']);
        add_action('admin_post_wpmm_update_incident_status', [__CLASS__, 'handle_update_status']);
        add_action('admin_post_wpmm_incident_action', [__CLASS__, 'handle_action']);
        add_action('admin_post_wpmm_save_auto_block_setting', [__CLASS__, 'handle_save_auto_block_setting']);

        add_action('wpmm_correlation_event', [__CLASS__, 'run_correlation']);
        if (!wp_next_scheduled('wpmm_correlation_event')) {
            wp_schedule_event(time() + 900, 'wpmm_15min', 'wpmm_correlation_event');
        }
    }

    public static function handle_save_auto_block_setting() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_save_auto_block_setting');
        update_option('wpmm_incident_auto_block_critical', isset($_POST['enabled']));
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=overview&saved=1'));
        exit;
    }

protected static function gather_recent_events($since) {
        global $wpdb;
        $events = [];

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_firewall_events'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_firewall_events WHERE created_at >= %s ORDER BY id DESC LIMIT 500", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'firewall_' . $r['category'], 'source' => 'firewall', 'time' => $r['created_at'], 'description' => $r['reason'], 'ip' => $r['ip_address']];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_login_activity'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_login_activity WHERE created_at >= %s AND status = 'failed' ORDER BY id DESC LIMIT 500", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'failed_login', 'source' => 'user_security', 'time' => $r['created_at'], 'description' => "Failed login for '{$r['user_login']}'", 'ip' => $r['ip_address']];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_user_security_events'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_user_security_events WHERE created_at >= %s ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => $r['event_type'], 'source' => 'user_security', 'time' => $r['created_at'], 'description' => $r['details'], 'ip' => null, 'user_id' => (int) $r['user_id']];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_fim_events'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_fim_events WHERE detected_at >= %s AND status = 'unattributed' ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'file_' . $r['event_type'], 'source' => 'file_integrity', 'time' => $r['detected_at'], 'description' => "Unattributed file change: {$r['file_path']}", 'ip' => null];
            }
        }

if (class_exists('WPMM_Scanner') && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . WPMM_TABLE_FINDINGS)))) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE first_seen >= %s AND severity IN ('critical','high') ORDER BY id DESC LIMIT 200", $wpdb->prefix . WPMM_TABLE_FINDINGS, $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'malware_finding', 'source' => 'scanner', 'time' => $r['first_seen'], 'description' => "{$r['file_path']}: {$r['reason']}", 'ip' => null];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_persistence_findings'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_persistence_findings WHERE created_at >= %s AND status = 'open' ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'persistence_' . $r['category'], 'source' => 'persistence', 'time' => $r['created_at'], 'description' => "{$r['item']}: {$r['evidence']}", 'ip' => null];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_db_findings'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_db_findings WHERE first_seen >= %s AND status = 'new' ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'db_finding_' . $r['table_name'], 'source' => 'db_scanner', 'time' => $r['first_seen'], 'description' => "{$r['table_name']}.{$r['column_name']}: {$r['reason']}", 'ip' => null];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_outbound_connections'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_outbound_connections WHERE first_seen >= %s AND risk_score >= 20 ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'outbound_new_domain', 'source' => 'outbound', 'time' => $r['first_seen'], 'description' => "New outbound connection to {$r['domain']}", 'ip' => null];
            }
        }

if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_js_findings'")) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}wpmm_js_findings WHERE first_seen >= %s AND severity IN ('critical','high') AND status = 'new' ORDER BY id DESC LIMIT 200", $since
            ), ARRAY_A);
            foreach ($rows as $r) {
                $events[] = ['type' => 'js_malware_' . $r['category'], 'source' => 'js_scanner', 'time' => $r['first_seen'], 'description' => "{$r['file_path']}: {$r['reason']}", 'ip' => null];
            }
        }

        usort($events, function ($a, $b) { return strtotime($a['time']) <=> strtotime($b['time']); });
        return $events;
    }

public static function run_correlation() {
        $since = gmdate('Y-m-d H:i:s', time() - (7 * DAY_IN_SECONDS));
        $events = self::gather_recent_events($since);
        if (count($events) < 2) return ['created' => 0, 'updated' => 0];

        $clusters = [];
        $current_cluster = [];
        $cluster_start = null;

        foreach ($events as $e) {
            $t = strtotime($e['time']);
            if ($cluster_start === null || ($t - $cluster_start) <= self::CORRELATION_WINDOW) {
                if ($cluster_start === null) $cluster_start = $t;
                $current_cluster[] = $e;
            } else {
                if (count($current_cluster) > 0) $clusters[] = $current_cluster;
                $current_cluster = [$e];
                $cluster_start = $t;
            }
        }
        if (count($current_cluster) > 0) $clusters[] = $current_cluster;

        $created = 0;
        $updated = 0;

        foreach ($clusters as $cluster) {
            $sources = array_unique(array_column($cluster, 'source'));
            if (count($sources) < 2) continue; 

            $result = self::create_or_update_incident($cluster, $sources);
            if ($result === 'created') $created++;
            elseif ($result === 'updated') $updated++;
        }

        return ['created' => $created, 'updated' => $updated];
    }

    protected static function create_or_update_incident($cluster, $sources) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_INCIDENTS;

        $ips = array_values(array_unique(array_filter(array_column($cluster, 'ip'))));
        $users = array_values(array_unique(array_filter(array_column($cluster, 'user_id'))));
        $types = array_values(array_unique(array_column($cluster, 'type')));
        $times = array_map('strtotime', array_column($cluster, 'time'));
        $first_seen = gmdate('Y-m-d H:i:s', min($times));
        $last_seen = gmdate('Y-m-d H:i:s', max($times));

$score = count($sources) * 15;
        $high_value_types = ['malware_finding', 'new_admin_created', 'privilege_escalation', 'persistence_hidden_component', 'persistence_cron'];
        foreach ($types as $t) {
            foreach ($high_value_types as $hv) {
                if (strpos($t, $hv) !== false) { $score += 20; break; }
            }
        }
        $score = min(100, $score);

        $additive_score = self::calculate_additive_signal_score($types);
        $score = max($score, $additive_score);

        $kill_chain_stages = self::map_types_to_kill_chain_stages($types);

if (class_exists('WPMM_Scoring_Engine')) {
            $pseudo_findings = array_map(function ($type) {
                return ['category' => $type, 'rule_id' => $type, 'reason' => str_replace('_', ' ', $type)];
            }, $types);
            $combo_result = WPMM_Scoring_Engine::score_finding_group($pseudo_findings);
            if ($combo_result['named_combination_triggered']) {
                $score = max($score, 85);
            }
        }

        $severity = $score >= 80 ? 'critical' : ($score >= 60 ? 'high' : ($score >= 40 ? 'medium' : 'low'));
        $confidence = count($sources) >= 4 ? 'high' : (count($sources) >= 3 ? 'medium' : 'low');

$existing = null;
        if (!empty($ips)) {
            foreach ($ips as $ip) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM $table WHERE status IN ('open','investigating') AND source_ips LIKE %s ORDER BY id DESC LIMIT 1",
                    '%' . $wpdb->esc_like($ip) . '%'
                ), ARRAY_A);
                if ($row) { $existing = $row; break; }
            }
        }

        $now = current_time('mysql', true);
        $title = self::build_title($types);
        $sequence = self::identify_attack_sequence($types);
        if ($sequence) {
            $title = $sequence['name'] . ' - ' . $title;
        }

        if ($existing) {
            $merged_ips = array_unique(array_merge(json_decode($existing['source_ips'], true) ?: [], $ips));
            $merged_users = array_unique(array_merge(json_decode($existing['users'], true) ?: [], $users));
            $merged_types = array_unique(array_merge(json_decode($existing['signal_types'], true) ?: [], $types));
            $merged_stages = self::map_types_to_kill_chain_stages($merged_types);
            $new_severity = self::higher_severity($existing['severity'], $severity);
            $wpdb->update($table, [
                'risk_score'    => max((int) $existing['risk_score'], $score),
                'severity'      => $new_severity,
                'confidence'    => $confidence,
                'source_ips'    => wp_json_encode(array_values($merged_ips)),
                'users'         => wp_json_encode(array_values($merged_users)),
                'signal_types'  => wp_json_encode(array_values($merged_types)),
                'kill_chain_stages' => wp_json_encode($merged_stages),
                'last_seen'     => $last_seen,
                'updated_at'    => $now,
            ], ['id' => $existing['id']]);
            self::record_incident_events($existing['id'], $cluster);

            if ($new_severity === 'critical') {
                self::auto_block_incident_ips($existing['id'], $merged_ips);
            }
            if (class_exists('WPMM_Incident_Containment') && $new_severity !== $existing['severity']) {
                WPMM_Incident_Containment::contain($existing['id'], $new_severity);
            }
            if ($new_severity === 'critical' && $existing['severity'] !== 'critical' && class_exists('WPMM_Notifications')) {
                WPMM_Notifications::send_critical_incident_email($existing['id']);
            }

            if (class_exists('WPMM_Playbook_Engine')) {
                $updated_incident = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $existing['id']), ARRAY_A);
                if ($updated_incident) WPMM_Playbook_Engine::evaluate_incident($updated_incident);
            }

            return 'updated';
        }

        $wpdb->insert($table, [
            'title'         => $title,
            'severity'      => $severity,
            'risk_score'    => $score,
            'confidence'    => $confidence,
            'status'        => 'open',
            'source_ips'    => wp_json_encode($ips),
            'users'         => wp_json_encode($users),
            'files'         => wp_json_encode([]),
            'domains'       => wp_json_encode([]),
            'signal_types'  => wp_json_encode($types),
            'kill_chain_stages' => wp_json_encode($kill_chain_stages),
            'first_seen'    => $first_seen,
            'last_seen'     => $last_seen,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $incident_id = $wpdb->insert_id;
        self::record_incident_events($incident_id, $cluster);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('incident_created', $title, "Severity: $severity, Risk: $score/100, Sources: " . implode(', ', $sources));
        }
        if ($severity === 'critical' && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', "New critical security incident: $title (risk $score/100)", 'critical');
        }

        if ($severity === 'critical') {
            self::auto_block_incident_ips($incident_id, $ips);
        }
        if (class_exists('WPMM_Incident_Containment')) {
            WPMM_Incident_Containment::contain($incident_id, $severity);
        }
        if ($severity === 'critical' && class_exists('WPMM_Notifications')) {
            WPMM_Notifications::send_critical_incident_email($incident_id);
        }

        if (class_exists('WPMM_Playbook_Engine')) {
            $new_incident = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $incident_id), ARRAY_A);
            if ($new_incident) WPMM_Playbook_Engine::evaluate_incident($new_incident);
        }

        return 'created';
    }

protected static function auto_block_incident_ips($incident_id, $ips) {
        if (!get_option('wpmm_incident_auto_block_critical', true)) return;
        if (!class_exists('WPMM_Firewall') || empty($ips)) return;

        $blocked_now = [];
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) continue;

if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) continue;
            if (WPMM_Firewall::is_blocked($ip)) continue;

            WPMM_Firewall::block_ip($ip, "Automated response: IP involved in Critical Incident #$incident_id", 'auto', 'incident_response');
            $blocked_now[] = $ip;
        }

        if (empty($blocked_now)) return;

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('incident_auto_block', "Incident #$incident_id", 'Automatically blocked ' . count($blocked_now) . ' IP(s): ' . implode(', ', $blocked_now));
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('brute_force_attack', "Automated response: blocked " . count($blocked_now) . " IP(s) involved in Critical Incident #$incident_id (" . implode(', ', $blocked_now) . ')', 'high');
        }
    }

protected static function identify_attack_sequence($types) {
        $has = function ($needle) use ($types) {
            foreach ($types as $t) {
                if (strpos($t, $needle) !== false) return true;
            }
            return false;
        };

$compromise = $has('privilege_escalation') || $has('new_admin_created') || $has('unusual_login_pattern') || $has('session_hijacked');
        $persistence = $has('persistence_') || $has('new_admin_created') || $has('privilege_escalation');
        $malware = $has('malware_finding') || $has('db_finding');
        $exfil = $has('outbound_new_domain');
        $file_change = $has('file_');

        if ($compromise && $persistence && $malware) {
            return ['name' => 'COMPROMISE + PERSISTENCE + MALWARE', 'stage' => 'Active compromise with a persistence mechanism installed - this is a full attack chain, not an isolated event. Treat as a confirmed breach.'];
        }
        if ($compromise && $persistence) {
            return ['name' => 'COMPROMISE + PERSISTENCE', 'stage' => 'An account was compromised or escalated AND a persistence mechanism appeared - the attacker is trying to maintain access beyond this session.'];
        }
        if ($malware && $exfil) {
            return ['name' => 'MALWARE + EXFILTRATION', 'stage' => 'Malicious code was found alongside a new outbound connection - possible data exfiltration or command-and-control activity.'];
        }
        if ($compromise && $file_change) {
            return ['name' => 'COMPROMISE + FILE TAMPERING', 'stage' => 'Account compromise coincided with unattributed file changes - the attacker may have used their access to modify site files.'];
        }
        if ($compromise) {
            return ['name' => 'COMPROMISE', 'stage' => 'Signs of account compromise (failed-then-successful logins, privilege changes) without yet-confirmed persistence or malware - investigate promptly before it progresses further.'];
        }

        return null;
    }

const KILL_CHAIN_STAGES = [
        'Initial Access', 'Exploitation', 'Execution', 'Persistence',
        'Privilege Escalation', 'Credential Access', 'Command & Control',
        'Exfiltration', 'Impact',
    ];

    protected static function map_types_to_kill_chain_stages($types) {
        $stages = [];
        foreach ($types as $t) {
            if (strpos($t, 'firewall_') === 0 || strpos($t, 'js_malware') === 0) {
                $stages['Initial Access'] = true;
            }
            if (strpos($t, 'db_finding') === 0 || strpos($t, 'file_modified') !== false) {
                $stages['Exploitation'] = true;
            }
            if (strpos($t, 'malware_finding') === 0 || strpos($t, 'file_added') !== false) {
                $stages['Execution'] = true;
            }
            if (strpos($t, 'persistence_') === 0) {
                $stages['Persistence'] = true;
            }
            if (strpos($t, 'privilege_escalation') !== false || strpos($t, 'new_admin_created') !== false) {
                $stages['Privilege Escalation'] = true;
            }
            if ($t === 'failed_login' || strpos($t, 'session_hijacked') !== false || strpos($t, 'unusual_login_pattern') !== false) {
                $stages['Credential Access'] = true;
            }
            if (strpos($t, 'outbound_new_domain') === 0) {
                $stages['Command & Control'] = true;
            }
            if (strpos($t, 'outbound_beacon') !== false || strpos($t, 'exfil') !== false) {
                $stages['Exfiltration'] = true;
            }
            if (strpos($t, 'core_integrity') !== false) {
                $stages['Impact'] = true;
            }
        }

return array_values(array_intersect(self::KILL_CHAIN_STAGES, array_keys($stages)));
    }

protected static function calculate_additive_signal_score($types) {
        $points = [
            'firewall_' => 15,
            'failed_login' => 5,
            'new_admin_created' => 30,
            'privilege_escalation' => 30,
            'session_hijacked' => 25,
            'unusual_login_pattern' => 15,
            'file_' => 20,
            'malware_finding' => 30,
            'persistence_' => 25,
            'db_finding' => 25,
            'outbound_new_domain' => 25,
            'outbound_beacon' => 30,
            'js_malware' => 25,
        ];

        $total = 0;
        foreach ($types as $t) {
            foreach ($points as $needle => $value) {
                if (strpos($t, $needle) === 0 || $t === $needle) {
                    $total += $value;
                    break;
                }
            }
        }
        return min(100, $total);
    }

    protected static function build_title($types) {
        $labels = [
            'failed_login' => 'Failed Login', 'new_admin_created' => 'New Admin', 'privilege_escalation' => 'Privilege Escalation',
            'malware_finding' => 'Malware', 'outbound_new_domain' => 'Outbound Connection',
        ];
        $parts = [];
        foreach ($types as $t) {
            foreach ($labels as $k => $label) {
                if (strpos($t, $k) !== false) { $parts[] = $label; break 1; }
            }
        }
        $parts = array_unique($parts);
        if (empty($parts)) return 'Correlated Security Activity';
        return implode(' + ', array_slice($parts, 0, 4));
    }

    protected static function higher_severity($a, $b) {
        $rank = ['low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];
        return ($rank[$b] ?? 0) > ($rank[$a] ?? 0) ? $b : $a;
    }

    protected static function record_incident_events($incident_id, $cluster) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_EVENTS;
        foreach ($cluster as $e) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE incident_id = %d AND event_type = %s AND event_time = %s AND description = %s",
                $incident_id, $e['type'], $e['time'], $e['description']
            ));
            if ($exists) continue;
            $wpdb->insert($table, [
                'incident_id' => $incident_id, 'event_type' => $e['type'], 'event_source' => $e['source'],
                'event_time' => $e['time'], 'description' => $e['description'], 'ip_address' => $e['ip'],
            ]);
        }
    }

    public static function get_incidents($status = null, $limit = 50) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_INCIDENTS;
        if ($status) {
            return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE status = %s ORDER BY last_seen DESC LIMIT %d", $status, $limit), ARRAY_A);
        }
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY (status='resolved' OR status='false_positive'), last_seen DESC LIMIT %d", $limit), ARRAY_A);
    }

    public static function get_incident($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE_INCIDENTS, $id), ARRAY_A);
    }

    public static function get_incident_timeline($id) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE incident_id = %d ORDER BY event_time ASC", $wpdb->prefix . self::TABLE_EVENTS, $id
        ), ARRAY_A);
    }

    public static function get_summary() {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_INCIDENTS;
        $row = $wpdb->get_row("SELECT
            SUM(status IN ('open','investigating')) as active,
            SUM(status IN ('open','investigating') AND severity = 'critical') as critical
            FROM $table", ARRAY_A);
        return ['active' => (int) ($row['active'] ?? 0), 'critical' => (int) ($row['critical'] ?? 0)];
    }

    public static function update_status($id, $status) {
        global $wpdb;
        $allowed = ['open', 'investigating', 'contained', 'resolved', 'false_positive'];
        if (!in_array($status, $allowed, true)) return false;
        $result = $wpdb->update($wpdb->prefix . self::TABLE_INCIDENTS, ['status' => $status, 'updated_at' => current_time('mysql', true)], ['id' => (int) $id]);
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('incident_status_changed', "Incident #$id", "Status changed to: $status");
        }
        return $result;
    }

    public static function handle_run_correlation() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_run_correlation');
        $result = self::run_correlation();
        wp_safe_redirect(add_query_arg(['correlated' => 1, 'created' => $result['created']], admin_url('admin.php?page=wpmm-security-hub&tab=security-center')));
        exit;
    }

    public static function handle_update_status() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_update_incident_status');
        $id = isset($_POST['incident_id']) ? (int) $_POST['incident_id'] : 0;
        $status = isset($_POST['status']) ? sanitize_key($_POST['status']) : '';
        if ($id && $status) self::update_status($id, $status);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents'));
        exit;
    }

public static function get_evidence($id) {
        $incident = self::get_incident($id);
        $timeline = self::get_incident_timeline($id);
        if (!$incident) return ['files' => [], 'ips' => [], 'users' => [], 'domains' => [], 'hashes' => []];

        $files = [];
        $users = [];
        $domains = [];

        foreach ($timeline as $ev) {
            $desc = $ev['description'];
            if (preg_match('/([\w\-\/\.]+\.php)/i', $desc, $m)) $files[] = $m[1];
            if (preg_match("/'([\w\-\.]+@[\w\-\.]+|[a-zA-Z0-9_\-]{3,})'/", $desc, $m) && strpos($ev['event_type'], 'login') !== false) {
                
                $users[] = $m[1];
            }
            if (preg_match('/created:\s*([a-zA-Z0-9_\-]+)/i', $desc, $m)) $users[] = $m[1];
            if (preg_match('/connection to ([a-zA-Z0-9\.\-]+)/i', $desc, $m)) $domains[] = $m[1];
        }

        return [
            'files'   => array_values(array_unique($files)),
            'ips'     => json_decode($incident['source_ips'], true) ?: [],
            'users'   => array_values(array_unique($users)),
            'domains' => array_values(array_unique($domains)),
        ];
    }

public static function get_attack_path($id) {
        $timeline = self::get_incident_timeline($id);
        $path = [];
        $seen_types = [];
        foreach ($timeline as $ev) {
            $label = ucwords(str_replace('_', ' ', $ev['event_type']));
            if (isset($seen_types[$label])) continue; 
            $seen_types[$label] = true;
            $path[] = ['label' => $label, 'time' => $ev['event_time'], 'ip' => $ev['ip_address']];
        }
        return $path;
    }

public static function create_snapshot($incident_id = null) {
        global $wpdb;

        $data = ['captured_at' => current_time('mysql', true), 'website' => home_url()];

        if (class_exists('WPMM_Hardening')) $data['hardening_score'] = WPMM_Hardening::get_score();
        if (class_exists('WPMM_Scanner')) $data['malware_summary'] = WPMM_Scanner::get_summary();

        $admins = get_users(['role' => 'administrator', 'fields' => ['ID', 'user_login', 'user_email', 'user_registered']]);
        $data['administrators'] = array_map(function ($u) { return ['id' => $u->ID, 'login' => $u->user_login, 'email' => $u->user_email, 'registered' => $u->user_registered]; }, $admins);
        $data['total_users'] = count_users()['total_users'] ?? 0;

        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_fim_baseline'")) {
            $data['file_baseline_count'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_fim_baseline");
        }
        if (class_exists('WPMM_Firewall')) {
            $data['blocked_ips'] = array_map(function ($b) { return ['ip' => $b['ip_address'], 'reason' => $b['reason'], 'category' => $b['category']]; }, WPMM_Firewall::get_blocked_ips());
        }
        if (class_exists('WPMM_Persistence_Scanner')) $data['persistence_findings'] = WPMM_Persistence_Scanner::get_findings('open');
        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wpmm_db_findings'")) {
            $data['db_findings_open'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}wpmm_db_findings WHERE status = 'new'");
        }
        $crons = _get_cron_array();
        $cron_count = 0;
        if (is_array($crons)) foreach ($crons as $hooks) foreach ($hooks as $events) $cron_count += count($events);
        $data['cron_event_count'] = $cron_count;

        if ($incident_id) {
            $data['incident_timeline'] = self::get_incident_timeline($incident_id);
        } else {
            $data['recent_activity'] = class_exists('WPMM_Activity_Log') ? WPMM_Activity_Log::get_recent(50) : [];
        }

        $incident = $incident_id ? self::get_incident($incident_id) : null;
        $severity = $incident ? $incident['severity'] : 'informational';

        $wpdb->insert($wpdb->prefix . self::TABLE_SNAPSHOTS, [
            'incident_id'   => $incident_id,
            'website'       => home_url(),
            'severity'      => $severity,
            'snapshot_data' => wp_json_encode($data),
            'created_at'    => current_time('mysql', true),
        ]);

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('incident_snapshot_created', $incident_id ? "Incident #$incident_id" : 'Standalone', 'A point-in-time security snapshot was captured');
        }

        return $wpdb->insert_id;
    }

    public static function export_forensic_bundle($incident_id) {
        // Provided by the Silent Threads Security Pro add-on.
        if (class_exists('WPMM_Pro_Incident') && WPMM_Plans::allows('forensic_bundle')) return WPMM_Pro_Incident::export_forensic_bundle($incident_id);
        return null;
    }

    public static function get_snapshots($incident_id = null) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_SNAPSHOTS;
        if ($incident_id) {
            return $wpdb->get_results($wpdb->prepare("SELECT id, incident_id, website, severity, created_at FROM $table WHERE incident_id = %d ORDER BY id DESC", $incident_id), ARRAY_A);
        }
        return $wpdb->get_results("SELECT id, incident_id, website, severity, created_at FROM $table ORDER BY id DESC LIMIT 50", ARRAY_A);
    }

    public static function get_snapshot($id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $wpdb->prefix . self::TABLE_SNAPSHOTS, $id), ARRAY_A);
        if ($row) $row['data'] = json_decode($row['snapshot_data'], true);
        return $row;
    }

public static function action_block_ip($ip, $reason = 'Blocked from Incident Investigation') {
        if (!class_exists('WPMM_Firewall')) return false;
        WPMM_Firewall::block_ip($ip, $reason, 'manual', 'manual');
        return true;
    }

    public static function action_quarantine_file($path) {
        if (!class_exists('WPMM_Remediation')) return ['ok' => false, 'error' => 'Remediation module unavailable.'];
        return WPMM_Remediation::quarantine_file($path);
    }

public static function action_disable_cron($hook) {
        $hook = sanitize_text_field($hook);
        if ($hook === '') return false;
        wp_clear_scheduled_hook($hook);
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('cron_disabled', $hook, 'Cron event disabled from Incident Investigation');
        }
        return true;
    }

    public static function handle_action() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_incident_action');

        $incident_id = isset($_POST['incident_id']) ? (int) $_POST['incident_id'] : 0;
        $action = isset($_POST['incident_action']) ? sanitize_key($_POST['incident_action']) : '';
        $target = isset($_POST['target']) ? sanitize_text_field(wp_unslash($_POST['target'])) : '';

        switch ($action) {
            case 'block_ip':
                self::action_block_ip($target, "Blocked from Incident #$incident_id investigation");
                break;
            case 'quarantine_file':
                self::action_quarantine_file($target);
                break;
            case 'disable_cron':
                self::action_disable_cron($target);
                break;
            case 'create_backup':
                if (class_exists('WPMM_Backup')) WPMM_Backup::create_database_backup("Pre-response backup for Incident #$incident_id");
                break;
            case 'create_snapshot':
                self::create_snapshot($incident_id ?: null);
                break;
        }

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-center&subtab=incidents&incident_id=' . $incident_id . '&action_done=1'));
        exit;
    }
}
