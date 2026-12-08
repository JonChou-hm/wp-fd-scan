<?php

/**
 * Plugin Name: Pagemetrics for Matomo
 * Description: Server-side Matomo tracking integration for WordPress powered by pagemachine/matomo-tracking.
 * Version: 1.1.2
 * Requires at least: 6.1
 * Tested up to: 7.1
 * Requires PHP: 8.1
 * Author: Pagemachine AG
 * Plugin URI: https://wordpress.org/plugins/pagemetrics-for-matomo/
 * Author URI: https://pagemachine.de
 * License: GPL-2.0-or-later
 * Text Domain: pagemetrics-for-matomo
 * Domain Path: /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('PAGEMETRICS_FOR_MATOMO_PLUGIN_FILE')) {
    define('PAGEMETRICS_FOR_MATOMO_PLUGIN_FILE', __FILE__);
}

if (!defined('PAGEMETRICS_FOR_MATOMO_PLUGIN_DIR')) {
    define('PAGEMETRICS_FOR_MATOMO_PLUGIN_DIR', __DIR__);
}

if (!defined('PAGEMETRICS_FOR_MATOMO_PLUGIN_BASENAME')) {
    define('PAGEMETRICS_FOR_MATOMO_PLUGIN_BASENAME', plugin_basename(__FILE__));
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Pagemachine\\WordPress\\MatomoTracking\\')) {
        $relative = substr($class, strlen('Pagemachine\\WordPress\\MatomoTracking\\'));
        $file = PAGEMETRICS_FOR_MATOMO_PLUGIN_DIR . '/src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_readable($file)) {
            require $file;
        }
    }
});

$autoloadPath = PAGEMETRICS_FOR_MATOMO_PLUGIN_DIR . '/vendor/autoload.php';
if (is_readable($autoloadPath)) {
    require $autoloadPath;
} else {
    add_action('admin_notices', static function (): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        echo '<div class="notice notice-error"><p>';
        echo esc_html__('Pagemetrics for Matomo requires Composer dependencies. Run composer install inside the plugin directory.', 'pagemetrics-for-matomo');
        echo '</p></div>';
    });
}

use Pagemachine\WordPress\MatomoTracking\Plugin;

if (!function_exists('pm_matomo_tracking')) {
    /**
     * Retrieve the plugin instance.
     */
    function pm_matomo_tracking(): Plugin
    {
        static $instance;

        if (!$instance instanceof Plugin) {
            $instance = new Plugin();
        }

        return $instance;
    }
}

add_action('plugins_loaded', static function (): void {
    pm_matomo_tracking()->bootstrap();
});
