<?php
if (!defined('ABSPATH')) exit;

class WPMM_Core_Integrity {

    public static function init() {
        add_action('admin_post_wpmm_repair_core_file', [__CLASS__, 'handle_repair_core_file']);
        add_action('admin_post_wpmm_check_plugin_integrity', [__CLASS__, 'handle_check_plugins']);
    }

public static function check() {
        global $wp_version;

        $locale = 'en_US';
        $url = "https://api.wordpress.org/core/checksums/1.0/?version=" . rawurlencode($wp_version) . "&locale=" . rawurlencode($locale);

        $response = wp_remote_get($url, ['timeout' => 20]);
        if (is_wp_error($response)) {
            return ['ok' => false, 'error' => $response->get_error_message()];
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['checksums']) || !is_array($data['checksums'])) {
            return ['ok' => false, 'error' => 'Could not retrieve official checksums for this WordPress version.'];
        }

        $modified = [];
        $missing = [];

        foreach ($data['checksums'] as $relative_path => $official_md5) {

$full_path = ABSPATH . $relative_path;

            if (!is_file($full_path)) {
                if (class_exists('WPMM_Hardening') && WPMM_Hardening::is_enabled('remove_readme_license_files') && in_array($relative_path, WPMM_Hardening::version_disclosure_files(), true)) continue;
                $missing[] = $relative_path;
                continue;
            }

            $local_md5 = md5_file($full_path);
            if ($local_md5 !== $official_md5) {
                $modified[] = $relative_path;
            }
        }

        return ['ok' => true, 'modified' => $modified, 'missing' => $missing, 'version' => $wp_version, 'checked_count' => count($data['checksums'])];
    }

public static function repair_file($relative_path) {
        // Writing official core files back into place happens in the Pro add-on, because
        // WordPress.org plugins must not write to core directories. This plugin detects and
        // reports core-file changes; the add-on performs the repair when installed.
        $result = apply_filters('wpmm_repair_core_file', null, $relative_path);
        if (is_array($result)) return $result;
        return ['ok' => false, 'error' => 'Core-file repair is available in the Silent Threads Security Pro add-on. This plugin reports the change; install the add-on to restore the official file, or reinstall WordPress from Dashboard > Updates.'];
    }

    protected static function cleanup_dir($dir) {
        if (!is_dir($dir)) return;
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : wp_delete_file($item->getPathname()); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes this plugin's own temporary download folder.
        }
        @rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes this plugin's own temporary download folder.
    }

public static function check_plugins() {
        if (!function_exists('get_plugins')) require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $all_plugins = get_plugins();
        $results = ['checked' => 0, 'skipped' => 0, 'extra_files' => [], 'modified_files' => []];

        foreach ($all_plugins as $plugin_path => $data) {
            $slug = strtok($plugin_path, '/'); 
            $version = $data['Version'];
            if (!$slug || !$version) { $results['skipped']++; continue; }

            $checksum_url = "https://downloads.wordpress.org/plugin-checksums/{$slug}/{$version}.json";
            $response = wp_remote_get($checksum_url, ['timeout' => 10]);
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {

$results['skipped']++;
                continue;
            }

            $data_json = json_decode(wp_remote_retrieve_body($response), true);
            if (empty($data_json['files']) || !is_array($data_json['files'])) {
                $results['skipped']++;
                continue;
            }

            $results['checked']++;
            $plugin_dir = WP_PLUGIN_DIR . '/' . $slug;
            $official_files = $data_json['files']; 

if (is_dir($plugin_dir)) {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin_dir, FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    if (!$file->isFile()) continue;
                    $relative = ltrim(str_replace($plugin_dir, '', $file->getPathname()), '/\\');
                    $relative = str_replace('\\', '/', $relative);

                    if (!isset($official_files[$relative])) {

$results['extra_files'][] = "$slug/$relative";
                        continue;
                    }
                    $local_md5 = @md5_file($file->getPathname());
                    if ($local_md5 && isset($official_files[$relative]['md5']) && $local_md5 !== $official_files[$relative]['md5']) {
                        $results['modified_files'][] = "$slug/$relative";
                    }
                }
            }
        }

        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('plugin_integrity_checked', 'site',
                "Checked {$results['checked']} WordPress.org plugin(s): " . count($results['extra_files']) . ' extra file(s), ' . count($results['modified_files']) . ' modified file(s)');
        }

        return $results;
    }

    public static function handle_check_plugins() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_check_plugin_integrity');
        $result = self::check_plugins();
        set_transient('wpmm_plugin_integrity_result', $result, HOUR_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=core-integrity&plugin_checked=1'));
        exit;
    }

    public static function handle_repair_core_file() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_repair_core_file');

        $path = isset($_POST['file_path']) ? sanitize_text_field(wp_unslash($_POST['file_path'])) : '';
        self::repair_file($path);

        wp_safe_redirect(admin_url('admin.php?page=wpmm-security-hub&tab=core-integrity&checked=1'));
        exit;
    }
}
