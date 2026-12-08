<?php
if (!defined('ABSPATH') ) exit;

class WPMM_DNS_Monitor {

    const OPTION_BASELINE = 'wpmm_dns_baseline';
    const OPTION_LAST_CHECK = 'wpmm_dns_last_check';

    public static function init() {
        add_action('wpmm_dns_check_event', [__CLASS__, 'check']);
        add_action('admin_post_wpmm_dns_create_baseline', [__CLASS__, 'handle_create_baseline']);
        add_action('admin_post_wpmm_dns_check_now', [__CLASS__, 'handle_check_now']);

        if (!wp_next_scheduled('wpmm_dns_check_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'wpmm_weekly', 'wpmm_dns_check_event');
        }
    }

    protected static function get_domain() {
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        return $host ?: '';
    }

public static function resolve_records() {
        $domain = self::get_domain();
        if (!$domain || !function_exists('dns_get_record')) {
            return new WP_Error('dns_unavailable', 'Could not resolve DNS - either this domain is invalid, or dns_get_record() is disabled on this server.');
        }

        $result = [];
        foreach (['A' => DNS_A, 'AAAA' => DNS_AAAA, 'MX' => DNS_MX, 'NS' => DNS_NS] as $label => $type) {
            $records = @dns_get_record($domain, $type);
            if ($records === false) { $result[$label] = []; continue; }

            $values = array_map(function ($r) use ($label) {
                if ($label === 'A') return $r['ip'] ?? '';
                if ($label === 'AAAA') return $r['ipv6'] ?? '';
                if ($label === 'MX') return ($r['target'] ?? '') . ' (priority ' . ($r['pri'] ?? '?') . ')';
                if ($label === 'NS') return $r['target'] ?? '';
                return '';
            }, $records);
            sort($values); 
            $result[$label] = array_values(array_filter($values));
        }
        return $result;
    }

    public static function get_baseline() {
        return get_option(self::OPTION_BASELINE, null);
    }

    public static function create_baseline() {
        $records = self::resolve_records();
        if (is_wp_error($records)) return $records;
        update_option(self::OPTION_BASELINE, $records);
        update_option(self::OPTION_LAST_CHECK, current_time('mysql', true));
        return $records;
    }

public static function check() {
        $baseline = self::get_baseline();
        if (!$baseline) return null; 

        $current = self::resolve_records();
        if (is_wp_error($current)) return null;

        update_option(self::OPTION_LAST_CHECK, current_time('mysql', true));

        $changes = [];
        foreach ($baseline as $type => $old_values) {
            $new_values = $current[$type] ?? [];
            $added = array_diff($new_values, $old_values);
            $removed = array_diff($old_values, $new_values);
            if (!empty($added) || !empty($removed)) {
                $changes[$type] = ['added' => array_values($added), 'removed' => array_values($removed)];
            }
        }

        if (!empty($changes)) {
            $summary = [];
            foreach ($changes as $type => $c) {
                $summary[] = "$type: " . (!empty($c['added']) ? 'added ' . implode(', ', $c['added']) . ' ' : '') . (!empty($c['removed']) ? 'removed ' . implode(', ', $c['removed']) : '');
            }
            $message = 'DNS records changed since the last known-good baseline - ' . implode('; ', $summary) . '. If you didn\'t make this change yourself (e.g. through your DNS provider), this could indicate your domain\'s DNS has been hijacked.';

            if (class_exists('WPMM_Activity_Log')) {
                WPMM_Activity_Log::log('dns_records_changed', self::get_domain(), $message);
            }
            if (class_exists('WPMM_Notifications')) {
                WPMM_Notifications::notify('dns_change', $message, 'high');
            }
        }

        return $changes;
    }

    public static function handle_create_baseline() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_dns_create_baseline');
        $result = self::create_baseline();
        $param = is_wp_error($result) ? 'dns_error=' . urlencode($result->get_error_message()) : 'dns_baselined=1';
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-baseline&' . $param));
        exit;
    }

    public static function handle_check_now() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_dns_check_now');
        self::check();
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=security-baseline&dns_checked=1'));
        exit;
    }
}
