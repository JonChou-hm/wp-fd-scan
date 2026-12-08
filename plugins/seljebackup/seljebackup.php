<?php
/**
 * Plugin Name: seljeBackup
 * Plugin URI: https://wordpress.org/plugins/seljebackup/
 * Description: Simple, reliable backups of your WordPress database and files — on demand or on a schedule — to this server, Google Drive, OneDrive, Dropbox, S3-compatible storage or FTP.
 * Version: 0.9.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: seljebackup
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Author: Tormod Seljenes
 * Author URI: https://seljenes.no
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SWPB_PLUGIN_VERSION', '0.9.0');
define('SWPB_PLUGIN_FILE', __FILE__);
define('SWPB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SWPB_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SWPB_DONATION_URL', 'https://buy.stripe.com/3cI7sL4tagAt4xr7ACbQY0n');
define('SWPB_TEXT_DOMAIN', 'seljebackup');
define('SWPB_ADMIN_SLUG', 'seljebackup');
define('SWPB_REST_NAMESPACE', 'seljebackup/v1');

// Classes are loaded on demand: a normal page view only loads this file and
// includes/class-swpb-plugin.php. Class SWPB_Foo_Bar lives in class-swpb-foo-bar.php
// in includes/, includes/engine/ or includes/storage/.
spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'SWPB_') !== 0) {
        return;
    }
    $file = 'class-' . str_replace('_', '-', strtolower($class)) . '.php';
    foreach (['includes/', 'includes/engine/', 'includes/storage/'] as $dir) {
        if (is_file(SWPB_PLUGIN_DIR . $dir . $file)) {
            require_once SWPB_PLUGIN_DIR . $dir . $file;
            return;
        }
    }
});

if (!function_exists('swpb_plugin_action_links')) {
    function swpb_plugin_action_links($links): array
    {
        if (!current_user_can('manage_options')) {
            return is_array($links) ? $links : [];
        }

        $url = admin_url('admin.php?page=' . SWPB_ADMIN_SLUG);
        $settings = '<a href="' . esc_url($url) . '">' . esc_html__('Backups', 'seljebackup') . '</a>';

        $links = is_array($links) ? $links : [];
        array_unshift($links, $settings);
        return $links;
    }
}

add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'swpb_plugin_action_links');

register_activation_hook(__FILE__, ['SWPB_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['SWPB_Plugin', 'deactivate']);

SWPB_Plugin::boot();
