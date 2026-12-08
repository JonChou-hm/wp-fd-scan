<?php
/**
 * Plugin Name: Serge Popup Control for Telegram
 * Plugin URI:  https://gitlab.com/sergeyonny/popup-control-for-telegram
 * Description: Remote-controllable popups for WordPress. Manage popups locally in wp-admin for free, or optionally control them via Telegram using our external AWS-hosted backend (free 30-day trial, then €2.49/month).
 * Version:     1.3.12
 * Requires at least: 6.2
 * Requires PHP: 8.2
 * Author:      Serge Rotärmel
 * Author URI:  https://profiles.wordpress.org/serge2addplugin/
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: serge-popup-control-telegram
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('POPUP_CONTROL_VERSION', '1.3.12');
define('POPUP_CONTROL_FILE', __FILE__);
define('POPUP_CONTROL_DIR', plugin_dir_path(__FILE__));
define('POPUP_CONTROL_URL', plugin_dir_url(__FILE__));

/**
 * Minimal PSR-4-ish autoloader for the PopupControl\ namespace.
 * Avoids a Composer dependency for this initial scaffold.
 */
spl_autoload_register(function ($class) {
    $prefix = 'PopupControl\\';

    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }

    $relative_class = substr($class, strlen($prefix));
    $file = POPUP_CONTROL_DIR . 'src/' . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

register_activation_hook(__FILE__, function () {
    \PopupControl\Database\Schema::install();
    set_transient('popup_control_activation_redirect', 1, 30);

    // The REST API routes this plugin exposes (/wp-json/popup-control/v1/...)
    // rely on WordPress's rewrite rules. Flushing here ensures they work
    // immediately after activation instead of only after the admin happens
    // to visit Settings -> Permalinks. See Plugin::maybe_render_permalink_notice
    // for the remaining case (permalink structure set to "Plain"), which
    // flushing alone cannot fix.
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('popup_control_disable_expired_popups');
    flush_rewrite_rules();
});


add_action('plugins_loaded', function () {
    \PopupControl\Plugin::instance()->init();
});
