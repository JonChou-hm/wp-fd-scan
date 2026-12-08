<?php
/**
 * Plugin Name: ARIWEB Event Invitations & RSVP
 * Description: Create elegant event invitations and RSVP forms in Spanish or English. Upload your own PDF invitation and share guest links with clickable RSVP access.
 * Version: 1.10.3
 * Author: Ariweb
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ariweb-event-invitations-rsvp
 * Domain Path: /languages
 * Requires at least: 6.4
 * Tested up to: 6.9
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

define('ARIWEVIN_PLUGIN_FILE', __FILE__);
define('ARIWEVIN_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('ARIWEVIN_PLUGIN_URL', plugin_dir_url(__FILE__));
define('ARIWEVIN_PLUGIN_VERSION', '1.10.3');
define('ARIWEVIN_DB_VERSION', '1.10.3');

require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-db.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-utils.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-mailer.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-admin.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-frontend.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-privacy.php';
require_once ARIWEVIN_PLUGIN_PATH . 'includes/class-ariwevin-plugin.php';


function ariwevin_filter_plugin_locale($locale, $domain)
{
    if ('ariweb-event-invitations-rsvp' !== $domain) {
        return $locale;
    }

    return ARIWEVIN_Utils::determine_plugin_locale($locale);
}
add_filter('plugin_locale', 'ariwevin_filter_plugin_locale', 10, 2);

function ariwevin_load_plugin_textdomain()
{
    ARIWEVIN_Utils::reload_plugin_textdomain();
}
add_action('init', 'ariwevin_load_plugin_textdomain', 0);

function ariwevin_refresh_admin_textdomain()
{
    if (is_admin()) {
        ARIWEVIN_Utils::reload_plugin_textdomain(ARIWEVIN_Utils::determine_plugin_locale());
    }
}
add_action('admin_init', 'ariwevin_refresh_admin_textdomain', 0);

register_activation_hook(__FILE__, ['ARIWEVIN_DB', 'activate']);
register_deactivation_hook(__FILE__, ['ARIWEVIN_DB', 'deactivate']);

function ariwevin_boot_plugin()
{
    ARIWEVIN_DB::maybe_upgrade();
    ARIWEVIN_Plugin::instance();
}
add_action('plugins_loaded', 'ariwevin_boot_plugin');
