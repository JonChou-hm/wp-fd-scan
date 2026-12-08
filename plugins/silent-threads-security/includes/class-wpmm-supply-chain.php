<?php
if (!defined('ABSPATH')) exit;

class WPMM_Supply_Chain_Guard {

    public static function init() {
        add_action('upgrader_process_complete', [__CLASS__, 'on_update_complete'], 10, 2);
        add_action('wpmm_supply_chain_periodic_check_event', [__CLASS__, 'run_periodic_check']);
        if (!wp_next_scheduled('wpmm_supply_chain_periodic_check_event')) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'wpmm_weekly', 'wpmm_supply_chain_periodic_check_event');
        }
    }

public static function run_periodic_check() {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $active_plugins = get_option('active_plugins', []);
        $slugs = [];
        foreach ((array) $active_plugins as $plugin_path) {
            $slugs[strtok($plugin_path, '/')] = true;
        }
        foreach (array_keys($slugs) as $slug) {
            if (!$slug) continue;
            self::verify_plugin_after_update($slug);
        }
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('supply_chain_periodic_check_ran', 'site', 'Weekly supply-chain integrity check ran against ' . count($slugs) . ' active plugin(s).');
        }
    }

    public static function on_update_complete($upgrader, $data) {
        if (empty($data['type']) || $data['type'] !== 'plugin' || empty($data['action']) || $data['action'] !== 'update') {
            return;
        }

        $slugs = [];
        if (!empty($data['plugins']) && is_array($data['plugins'])) {
            foreach ($data['plugins'] as $plugin_path) {
                $slugs[] = strtok($plugin_path, '/');
            }
        } elseif (!empty($data['plugin'])) {
            $slugs[] = strtok($data['plugin'], '/');
        }

        foreach (array_unique($slugs) as $slug) {
            self::verify_plugin_after_update($slug);
        }
    }

protected static function verify_plugin_after_update($slug) {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $all_plugins = get_plugins();

        $version = null;
        foreach ($all_plugins as $plugin_path => $data) {
            if (strtok($plugin_path, '/') === $slug) {
                $version = $data['Version'];
                break;
            }
        }
        if (!$slug || !$version) return;

        $checksum_url = "https://downloads.wordpress.org/plugin-checksums/{$slug}/{$version}.json";
        $response = wp_remote_get($checksum_url, ['timeout' => 15]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {

self::check_vendor_baseline_after_update($slug);
            return;
        }

        $data_json = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data_json['files']) || !is_array($data_json['files'])) return;

        $plugin_dir = WP_PLUGIN_DIR . '/' . $slug;
        if (!is_dir($plugin_dir)) return;

        $official_files = $data_json['files'];
        $mismatches = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin_dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
            $relative = ltrim(str_replace($plugin_dir, '', $file->getPathname()), '/\\');
            $relative = str_replace('\\', '/', $relative);

            if (!isset($official_files[$relative])) {
                $mismatches[] = "$relative (not part of the official release)";
                continue;
            }
            $actual_hash = hash_file('sha256', $file->getPathname());
            if (!empty($official_files[$relative]['sha256']) && $actual_hash !== $official_files[$relative]['sha256']) {
                $mismatches[] = "$relative (content doesn't match the official release)";
            }
        }

        if (!empty($mismatches)) {
            self::raise_alert($slug, $version, $mismatches, 'WordPress.org official release');
        }
    }

    protected static function check_vendor_baseline_after_update($slug) {
        if (!class_exists('WPMM_Vendor_Drift')) return;
        $registered = WPMM_Vendor_Drift::get_registered_plugins();
        if (!isset($registered[$slug])) return; 

        $result = WPMM_Vendor_Drift::check_drift($slug);
        if (is_wp_error($result)) return;

        if (!empty($result['modified']) || !empty($result['added'])) {
            $mismatches = array_merge(
                array_map(function ($f) { return "$f (modified)"; }, $result['modified']),
                array_map(function ($f) { return "$f (new, unexpected file)"; }, $result['added'])
            );
            self::raise_alert($slug, 'current', $mismatches, 'your registered trusted baseline');
        }
    }

    protected static function raise_alert($slug, $version, $mismatches, $compared_against) {
        $message = sprintf(
            'Supply-chain alert: right after updating "%s" (version %s), %d file(s) don\'t match %s - this can mean the update source was compromised or intercepted (MITM). Files: %s',
            $slug, $version, count($mismatches), $compared_against,
            implode(', ', array_slice($mismatches, 0, 5)) . (count($mismatches) > 5 ? '...' : '')
        );

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('supply_chain_alert', $slug, $message);
        }
        if (class_exists('WPMM_Notifications')) {
            WPMM_Notifications::notify('malware_detected', $message, 'critical');
        }

        $alerts = get_option('wpmm_supply_chain_alerts', []);
        array_unshift($alerts, [
            'slug' => $slug, 'version' => $version, 'mismatches' => $mismatches,
            'compared_against' => $compared_against, 'time' => current_time('mysql', true),
        ]);
        update_option('wpmm_supply_chain_alerts', array_slice($alerts, 0, 50));
    }

    public static function get_recent_alerts($limit = 20) {
        $alerts = get_option('wpmm_supply_chain_alerts', []);
        return array_slice(is_array($alerts) ? $alerts : [], 0, $limit);
    }
}
