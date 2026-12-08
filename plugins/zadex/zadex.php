<?php
/**
 * Plugin Name:       Zadex Page Builder – Drag & Drop Website Builder
 * Description:       Drag and drop page builder with a live visual editor: build pages, headers, footers, popups, forms and WooCommerce stores without code.
 * Version:           0.1.2
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Zadex
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zadex
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ZADEX_VERSION', '0.1.2');
define('ZADEX_FILE', __FILE__);
define('ZADEX_PATH', plugin_dir_path(__FILE__));
define('ZADEX_URL', plugin_dir_url(__FILE__));
// Overridable from wp-config.php (e.g. a frozen copy of build/ for a review/test site).
if (!defined('ZADEX_BUILD_PATH')) {
    define('ZADEX_BUILD_PATH', ZADEX_PATH . 'build/');
}
if (!defined('ZADEX_BUILD_URL')) {
    define('ZADEX_BUILD_URL', ZADEX_URL . 'build/');
}
define('ZADEX_WIDGETS_PATH', ZADEX_PATH . 'widgets/');
define('ZADEX_MIN_PHP', '8.0');
define('ZADEX_MIN_WP', '6.5');

// Composer autoloader (dev) or the built-in PSR-4 autoloader (production zip).
if (file_exists(ZADEX_PATH . 'vendor/autoload.php') && !class_exists('Zadex\\Plugin')) {
    require_once ZADEX_PATH . 'vendor/autoload.php';
}
if (!class_exists('Zadex\\Plugin')) {
    require_once ZADEX_PATH . 'includes/Autoloader.php';
    \Zadex\Autoloader::register();
}

function zadex_requirements_met(): bool
{
    return version_compare(PHP_VERSION, ZADEX_MIN_PHP, '>=') && version_compare(get_bloginfo('version'), ZADEX_MIN_WP, '>=');
}

/** Shown only on the Plugins screen (where the plugin can be deactivated), to users who manage plugins. */
function zadex_requirements_notice(): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!is_object($screen) || !isset($screen->id) || $screen->id !== 'plugins' || !current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-error"><p>' . esc_html(sprintf(
        /* translators: 1: PHP version 2: WP version */
        __('Zadex requires PHP %1$s+ and WordPress %2$s+.', 'zadex'),
        ZADEX_MIN_PHP,
        ZADEX_MIN_WP
    )) . '</p></div>';
}

if (!zadex_requirements_met()) {
    add_action('admin_notices', 'zadex_requirements_notice');
    return;
}

/**
 * Global accessor.
 */
function zadex(): \Zadex\Plugin
{
    return \Zadex\Plugin::instance();
}

register_activation_hook(__FILE__, ['\\Zadex\\Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['\\Zadex\\Plugin', 'deactivate']);

add_action('plugins_loaded', static function (): void {
    zadex()->boot();
});
