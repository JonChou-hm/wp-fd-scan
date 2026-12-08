<?php
if (!defined('ABSPATH')) exit;

class WPMM_Network_Blocklist {

    const TABLE           = 'wpmm_network_blocklist';
    const OPTION          = 'wpmm_netbl_state';
    const OPTION_SHARE    = 'wpmm_network_share';
    const OPTION_ADMINIPS = 'wpmm_admin_recent_ips';
    const SYNC_HOOK       = 'wpmm_netbl_sync';
    const SHARE_HOOK      = 'wpmm_netbl_share';
    const MAX_ENTRIES     = 50000;

    public static function create_table() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = $wpdb->prefix . self::TABLE;
        dbDelta("CREATE TABLE $t (
            ip VARBINARY(16) NOT NULL,
            mode VARCHAR(10) NOT NULL DEFAULT 'monitor',
            expires_at INT UNSIGNED NOT NULL,
            PRIMARY KEY  (ip)
        ) " . $wpdb->get_charset_collate() . ";");
        update_option('wpmm_netbl_table_ok', WPMM_VERSION, false);
    }

    public static function init() {
        add_action(self::SYNC_HOOK, [__CLASS__, 'sync']);
        add_action(self::SHARE_HOOK, [__CLASS__, 'share']);
        add_action('wp_login', [__CLASS__, 'remember_admin_ip'], 10, 2);
        add_action('admin_post_wpmm_netbl_settings', [__CLASS__, 'handle_settings']);
        add_action('init', [__CLASS__, 'maybe_block'], 1);
        if (did_action('init')) self::ensure_scheduled(); else add_action('init', [__CLASS__, 'ensure_scheduled'], 20);
    }

    public static function ensure_scheduled() {
        if (self::has_access() && !wp_next_scheduled(self::SYNC_HOOK)) wp_schedule_event(time() + 9 * MINUTE_IN_SECONDS, 'hourly', self::SYNC_HOOK);
        if (self::sharing_enabled() && !wp_next_scheduled(self::SHARE_HOOK)) wp_schedule_event(time() + 11 * MINUTE_IN_SECONDS, 'hourly', self::SHARE_HOOK);
        if (!self::sharing_enabled() && wp_next_scheduled(self::SHARE_HOOK)) wp_clear_scheduled_hook(self::SHARE_HOOK);
    }

    public static function has_access() {
        return class_exists('WPMM_Premium_Gate') && WPMM_Premium_Gate::has_access('network_blocklist');
    }

    public static function sharing_enabled() {
        return get_option(self::OPTION_SHARE, '0') === '1';
    }

    public static function status() {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    public static function remember_admin_ip($login, $user) {
        if (!$user instanceof WP_User || !user_can($user, 'manage_options') || !class_exists('WPMM_Firewall')) return;
        $ip = WPMM_Firewall::get_client_ip();
        if (!$ip) return;
        $list = (array) get_option(self::OPTION_ADMINIPS, []);
        $list[$ip] = time();
        foreach ($list as $k => $t) if ($t < time() - 30 * DAY_IN_SECONDS) unset($list[$k]);
        arsort($list);
        update_option(self::OPTION_ADMINIPS, array_slice($list, 0, 20, true), false);
    }

    public static function is_protected_ip($ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
        if (!empty($_SERVER['SERVER_ADDR']) && $ip === $_SERVER['SERVER_ADDR']) return true;
        if (class_exists('WPMM_Firewall') && WPMM_Firewall::is_trusted_ip($ip)) return true;
        if (isset(((array) get_option(self::OPTION_ADMINIPS, []))[$ip])) return true;
        return false;
    }

    public static function lookup($ip) {
        global $wpdb;
        if (!get_option('wpmm_netbl_table_ok')) return null;
        $bin = @inet_pton($ip);
        if ($bin === false) return null;
        $t = $wpdb->prefix . self::TABLE;
        $row = $wpdb->get_row($wpdb->prepare("SELECT mode, expires_at FROM $t WHERE ip = %s AND expires_at > %d", $bin, time()), ARRAY_A);
        return $row ?: null;
    }

    // False only while the server's kill switch is on (the last synced feed said enforcement "off").
    public static function enforcement_enabled() {
        $s = self::status();
        return ($s['enforcement'] ?? 'on') !== 'off';
    }

    // 'block', 'monitor' or null for this IP. Never blocks while enforcement is off, for a
    // protected IP (private/reserved, this server, the firewall's trusted IPs, recent admins)
    // or for an expired entry.
    public static function decision($ip) {
        if (!self::enforcement_enabled() || !$ip || self::is_protected_ip($ip)) return null;
        $hit = self::lookup($ip);
        if (!$hit) return null;
        return $hit['mode'] === 'block' ? 'block' : 'monitor';
    }

    public static function maybe_block() {
        if (!self::has_access() || !class_exists('WPMM_Firewall')) return;
        if (is_user_logged_in() && current_user_can('manage_options')) return;
        $ip = WPMM_Firewall::get_client_ip();
        $decision = self::decision($ip);
        if (!$decision) return;

        $blocking = $decision === 'block';
        $once = 'wpmm_netbl_seen_' . md5($ip);
        if (!get_transient($once)) {
            set_transient($once, 1, HOUR_IN_SECONDS);
            if (class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log($blocking ? 'network_blocklist_block' : 'network_blocklist_monitor', $ip, $blocking ? "Blocked: this IP attacked other sites in the network." : "Seen: this IP is on the network watch list (monitor only, not blocked).");
        }
        if (!$blocking) return;
        status_header(403);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Access denied.';
        exit;
    }

    // A failed sync keeps the current local list (and the rest of the firewall) exactly as it
    // was; the next hourly run retries. A new error message is written to the activity log once.
    protected static function fail($message) {
        $s = self::status();
        $is_new = ($s['last_error'] ?? '') !== $message;
        $s['last_error'] = $message; $s['checked_at'] = time();
        update_option(self::OPTION, $s, false);
        if ($is_new && class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log('network_blocklist_sync_failed', 'network blocklist', $message);
        return new WP_Error('wpmm_netbl', $message);
    }

    public static function sync() {
        if (!self::has_access()) return self::fail('The network blocklist is available on the Pro and Agency plans.');
        if (!class_exists('WPMM_Feed_Client')) return self::fail('Feed client missing.');
        $cur = self::status();
        $data = WPMM_Feed_Client::fetch('ip-blocklist', (int) ($cur['version'] ?? 0), true);
        if (is_wp_error($data)) return self::fail($data->get_error_message());
        if (!empty($data['up_to_date'])) { $cur['checked_at'] = time(); $cur['last_error'] = ''; update_option(self::OPTION, $cur, false); return true; }

        $entries = isset($data['entries']) && is_array($data['entries']) ? $data['entries'] : null;
        if ($entries === null) return self::fail('The blocklist format was not recognised.');
        // The server's kill switch: enforcement "off" empties the local list and stops blocking.
        $enforcement = (($data['enforcement'] ?? 'on') === 'off') ? 'off' : 'on';
        if ($enforcement === 'off') $entries = [];
        if (count($entries) > self::MAX_ENTRIES) return self::fail('The blocklist contained too many entries.');

        global $wpdb;
        $t = $wpdb->prefix . self::TABLE;
        $rows = []; $skipped = 0; $now = time();
        foreach ($entries as $e) {
            $ip = is_array($e) ? (string) ($e['ip'] ?? '') : '';
            $exp = is_array($e) ? (int) ($e['expires_at'] ?? 0) : 0;
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || $exp <= $now || $exp > $now + 90 * DAY_IN_SECONDS) { $skipped++; continue; }
            $mode = ($e['mode'] ?? '') === 'block' ? 'block' : 'monitor';
            $rows[] = $wpdb->prepare('(%s,%s,%d)', inet_pton($ip), $mode, $exp);
        }
        $wpdb->query('START TRANSACTION');
        $wpdb->query("DELETE FROM $t");
        foreach (array_chunk($rows, 500) as $chunk) $wpdb->query("INSERT IGNORE INTO $t (ip, mode, expires_at) VALUES " . implode(',', $chunk)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- every row in $chunk was built with $wpdb->prepare() above; $t is $wpdb->prefix plus a class constant.
        $wpdb->query('COMMIT');

        update_option(self::OPTION, ['version' => (int) $data['version'], 'fetched_at' => $now, 'checked_at' => $now, 'count' => count($rows), 'skipped' => $skipped, 'last_error' => '', 'enforcement' => $enforcement], false);
        if (class_exists('WPMM_Activity_Log')) WPMM_Activity_Log::log('network_blocklist_updated', 'version ' . (int) $data['version'], count($rows) . ' IP(s) loaded' . ($skipped ? ", $skipped skipped" : '') . '.');
        return true;
    }

    public static function share() {
        if (!self::sharing_enabled() || !class_exists('WPMM_License') || !WPMM_License::is_valid()) return false;
        global $wpdb;
        $t = $wpdb->prefix . 'wpmm_waf_events';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return false;
        $since = (int) get_option('wpmm_netbl_share_cursor', 0);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, ip_address, rule_id, created_at FROM $t WHERE id > %d AND action = 'block' ORDER BY id ASC LIMIT 2000", $since), ARRAY_A);
        if (!$rows) return true;
        $agg = [];
        foreach ($rows as $r) {
            $ip = (string) $r['ip_address'];
            if (self::is_protected_ip($ip)) continue;
            if (!isset($agg[$ip])) $agg[$ip] = ['ip' => $ip, 'hits' => 0, 'rules' => [], 'first_seen' => $r['created_at'], 'last_seen' => $r['created_at']];
            $agg[$ip]['hits']++; $agg[$ip]['rules'][$r['rule_id']] = true; $agg[$ip]['last_seen'] = $r['created_at'];
        }
        $reports = array_values(array_map(function ($a) { $a['rules'] = array_slice(array_keys($a['rules']), 0, 10); return $a; }, array_slice($agg, 0, 500)));
        $last_id = (int) end($rows)['id'];
        if ($reports) {
            $res = WPMM_License::api_request('/telemetry/attacks', ['reports' => $reports]);
            if (is_wp_error($res)) return false;
        }
        update_option('wpmm_netbl_share_cursor', $last_id, false);
        return true;
    }

    public static function handle_settings() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_netbl_settings');
        update_option(self::OPTION_SHARE, isset($_POST['share']) ? '1' : '0', false);
        if (!empty($_POST['sync_now'])) { self::sync(); if (class_exists('WPMM_WAF_Feed')) WPMM_WAF_Feed::sync(); }
        self::ensure_scheduled();
        wp_safe_redirect(add_query_arg(['page' => 'wpmm-dashboard', 'view' => 'firewall', 'wpmm_net' => 'saved'], admin_url('admin.php')));
        exit;
    }

    public static function render_card() {
        if (!current_user_can('manage_options')) return;
        $s = self::status();
        $waf = class_exists('WPMM_WAF_Feed') ? WPMM_WAF_Feed::status() : [];
        $live_rules = class_exists('WPMM_WAF_Feed') ? count(WPMM_WAF_Feed::rules()) : 0;
        $paid = self::has_access();
        $ago = function ($t) { return $t ? human_time_diff((int) $t, time()) . ' ago' : 'not yet'; };
        ?>
        <div class="wpmm2-card">
            <div class="wpmm2-card-title">Cloud protection</div>
            <div class="wpmm2-text-secondary wpmm-s-4cc06bf">
                <strong>Live WAF rules:</strong> <?php echo (int) $live_rules; ?> active<?php echo !empty($waf['version']) ? ' (version ' . (int) $waf['version'] . ', updated ' . esc_html($ago($waf['fetched_at'] ?? 0)) . ')' : ' - none received yet'; ?>, on top of the built-in rules.<?php if (!$paid): ?> Your plan receives new rules 30 days after release.<?php endif; ?><br>
                <strong>Network blocklist:</strong>
                <?php if ($paid): ?>
                    <?php echo (int) ($s['count'] ?? 0); ?> attacking IP(s)<?php echo !empty($s['fetched_at']) ? ', updated ' . esc_html($ago($s['fetched_at'])) : ''; ?>. Your own login IPs, trusted IPs and logged-in administrators are never blocked.
                <?php else: ?>
                    blocks IPs that attacked other sites in the network..
                <?php endif; ?>
                <?php foreach ([$waf['last_error'] ?? '', $s['last_error'] ?? ''] as $err): if ($err && !($err === 'The network blocklist is available on the Pro and Agency plans.' && !$paid)): ?><br><span class="wpmm-s-0c118ea">Last update attempt: <?php echo esc_html($err); ?></span><?php endif; endforeach; ?>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
                <?php wp_nonce_field('wpmm_netbl_settings'); ?>
                <input type="hidden" name="action" value="wpmm_netbl_settings">
                <label class="wpmm-s-df4378f">
                    <input type="checkbox" name="share" value="1" <?php checked(self::sharing_enabled()); ?> style="margin-top:3px;">
                    <span><strong>Help protect other sites</strong> - share the IP addresses this site blocks, with the rule that blocked them. No visitor data, page content or personal details are sent. Off by default; you can turn it off at any time.</span>
                </label>
                <div class="wpmm-s-a3e85ae">
                    <button type="submit" class="wpmm2-btn">Save</button>
                    <button type="submit" name="sync_now" value="1" class="wpmm2-btn">Save and check for updates</button>
                </div>
            </form>
        </div>
        <?php
    }
}
