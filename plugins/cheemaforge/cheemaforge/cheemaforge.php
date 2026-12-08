<?php
/**
 * Plugin Name:       CheemaForge
 * Description:       Open-source, WordPress-native visual website builder. Create freely. Build without limits.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Anmol Singh
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cheemaforge
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('CHEEMAFORGE_VERSION', '1.0.0');
define('CHEEMAFORGE_FILE', __FILE__);
define('CHEEMAFORGE_DIR', plugin_dir_path(__FILE__));
define('CHEEMAFORGE_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'CheemaForge\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file     = CHEEMAFORGE_DIR . 'includes/' . $relative . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, static function (): void {
    add_option('cheemaforge_version', CHEEMAFORGE_VERSION);
    add_option('cheemaforge_delete_on_uninstall', false);
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, static function (): void {
    flush_rewrite_rules();
});

add_action('plugins_loaded', static function (): void {
    CheemaForge\Core\Plugin::instance()->init();
});