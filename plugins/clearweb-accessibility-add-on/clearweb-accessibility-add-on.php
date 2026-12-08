<?php
declare(strict_types=1);

/**
 * Plugin Name: Clearweb Accessibility Add-on
 * Plugin URI: https://clearweb.co.il/wp-plugin
 * Description: Accessibility widget for WordPress with Hebrew (עברית) and RTL support — built for Israeli businesses.
 * Version: 1.0.9
 * Author: Clearweb
 * Author URI: https://clearweb.co.il
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: clearweb-accessibility-add-on
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

define('CWAS_VERSION', '1.0.9');
define('CWAS_MIN_WP', '6.2');
define('CWAS_MIN_PHP', '7.4');
define('CWAS_FILE', __FILE__);
define('CWAS_PATH', plugin_dir_path(__FILE__));
define('CWAS_URL', plugin_dir_url(__FILE__));
define('CWAS_BASENAME', plugin_basename(__FILE__));

/**
 * Whether the current PHP and WordPress versions meet plugin requirements.
 *
 * Kept in this file (no typed properties) so PHP 7.1–7.3 can show an admin
 * notice instead of fatalling while parsing later classes.
 */
function cwas_meets_requirements(): bool
{
    if (version_compare(PHP_VERSION, CWAS_MIN_PHP, '<')) {
        return false;
    }

    global $wp_version;

    return isset($wp_version) && version_compare($wp_version, CWAS_MIN_WP, '>=');
}

/**
 * Admin notice when the site is below WordPress 6.2 or PHP 7.4.
 */
function cwas_requirements_notice(): void
{
    if (! current_user_can('activate_plugins')) {
        return;
    }

    global $wp_version;

    echo '<div class="notice notice-error"><p>';
    echo esc_html(
        sprintf(
            'Clearweb Accessibility Add-on requires WordPress %1$s or later and PHP %2$s or later. This site is running WordPress %3$s and PHP %4$s.',
            CWAS_MIN_WP,
            CWAS_MIN_PHP,
            isset($wp_version) ? $wp_version : 'unknown',
            PHP_VERSION
        )
    );
    echo '</p></div>';
}

if (! cwas_meets_requirements()) {
    add_action('admin_notices', 'cwas_requirements_notice');
    return;
}

require_once CWAS_PATH . 'includes/Autoloader.php';
\Clearweb\AccessibilitySuite\Autoloader::register();

register_activation_hook(__FILE__, [\Clearweb\AccessibilitySuite\Lifecycle\Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [\Clearweb\AccessibilitySuite\Lifecycle\Deactivator::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    \Clearweb\AccessibilitySuite\Plugin::instance()->boot();
});
