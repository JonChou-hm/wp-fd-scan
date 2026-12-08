<?php
/**
 * Plugin Name: Maildroppa
 * Description: Email marketing for WordPress with hosted and native signup forms, subscriber tools, RSS newsletters, and signed integrations.
 * Version: 1.4.1
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Maildroppa
 * Author URI: https://maildroppa.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: maildroppa
 * Domain Path: /languages
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('MAILDROPPA_PLUGIN_FILE', __FILE__);
define('MAILDROPPA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MAILDROPPA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MAILDROPPA_VERSION', '1.4.1');
define('MAILDROPPA_PLUGIN_SLUG', 'maildroppa');

spl_autoload_register(static function (string $class): void {
    $prefix = 'Maildroppa\\Plugin\\';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $shortClass = substr($class, strlen($prefix));
    if (! is_string($shortClass) || $shortClass === '') {
        return;
    }

    $normalized = strtolower(str_replace('_', '-', $shortClass));
    $file       = MAILDROPPA_PLUGIN_DIR . 'includes/class-' . $normalized . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

register_activation_hook(MAILDROPPA_PLUGIN_FILE, [\Maildroppa\Plugin\Plugin::class, 'activate']);
register_deactivation_hook(MAILDROPPA_PLUGIN_FILE, [\Maildroppa\Plugin\Plugin::class, 'deactivate']);
add_action('wp_initialize_site', [\Maildroppa\Plugin\Plugin::class, 'initialize_site'], 20);

add_action('plugins_loaded', static function (): void {
    \Maildroppa\Plugin\Plugin::instance()->init();
});
