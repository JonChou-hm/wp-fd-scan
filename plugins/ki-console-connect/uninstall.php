<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('kicc_refresh_catalog');
wp_clear_scheduled_hook('kicc_refresh_connect');

// get_home_path() statt der Konstanten ABSPATH: Sie liefert das
// Wurzelverzeichnis der Seite, auch bei einer WordPress-Installation in einem
// Unterverzeichnis. Die Datei wird in derselben Datei bereitgestellt, die auch
// WP_Filesystem mitbringt.
if (!function_exists('get_home_path') || !function_exists('WP_Filesystem')) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
}

$kicc_home_path = function_exists('get_home_path') ? get_home_path() : '';
$kicc_robots_path = '' !== $kicc_home_path ? trailingslashit($kicc_home_path) . 'robots.txt' : '';
if ('' !== $kicc_robots_path && is_file($kicc_robots_path)) {
    try {
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        global $wp_filesystem;

        if (WP_Filesystem() && $wp_filesystem && $wp_filesystem->exists($kicc_robots_path) && $wp_filesystem->is_writable($kicc_robots_path)) {
            $kicc_robots_content = $wp_filesystem->get_contents($kicc_robots_path);
            if (is_string($kicc_robots_content) && false !== strpos($kicc_robots_content, '# BEGIN KI-Console Connect')) {
                $kicc_robots_updated = preg_replace(
                    '/\R*# BEGIN KI\-Console Connect\R.*?# END KI\-Console Connect\R*/s',
                    '',
                    $kicc_robots_content,
                    1
                );

                if (is_string($kicc_robots_updated) && $kicc_robots_updated !== $kicc_robots_content) {
                    $kicc_robots_updated = preg_replace("/\n{3,}/", "\n\n", trim($kicc_robots_updated));
                    $kicc_robots_updated = is_string($kicc_robots_updated) && '' !== $kicc_robots_updated ? $kicc_robots_updated . "\n" : '';
                    $wp_filesystem->put_contents($kicc_robots_path, $kicc_robots_updated, FS_CHMOD_FILE);
                }
            }
        }
    } catch (Throwable $exception) {
        // Uninstall cleanup must never break WordPress.
    }
}

delete_option('kicc_settings');
delete_option('kicc_api_token');
delete_option('kicc_catalog');
delete_option('kicc_local_counts');
delete_option('kicc_seen_catalog_version');
delete_option('kicc_entitlements');
delete_option('kicc_llms_cache');
delete_option('kicc_optimizer');
delete_option('kicc_robots_backup');
delete_transient('kicc_catalog_cache');
