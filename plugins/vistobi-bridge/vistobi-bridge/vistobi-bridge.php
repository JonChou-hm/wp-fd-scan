<?php
/**
 * Plugin Name: Vistobi Bridge
 * Plugin URI: https://app.vistobi.com/about
 * Description: Connects this site to Vistobi: reads posts, pages and products with their Yoast SEO / Rank Math data, and saves the drafts and changes you approve in Vistobi.
 * Version: 1.6.1
 * Author: Vistobi
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vistobi-bridge
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

// Another copy of this plugin is already running (for example an older version in a different
// folder). Nothing else of this file runs then, and no function or class is declared twice.
if (defined('VISTOBI_BRIDGE_VERSION')) {
    add_action('admin_notices', function () {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!current_user_can('activate_plugins') || !$screen || $screen->id !== 'plugins') return;
        echo '<div class="notice notice-error"><p>' . esc_html__('Vistobi Bridge: another copy of this plugin is already active. Deactivate and delete the older one, then activate this one again.', 'vistobi-bridge') . '</p></div>';
    });
    return;
}

define('VISTOBI_BRIDGE_VERSION', '1.6.1');
define('VISTOBI_BRIDGE_DIR', plugin_dir_path(__FILE__));

require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-auth.php';
require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-seo.php';
require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-analysis.php';
require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-posts.php';
require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-api.php';
require_once VISTOBI_BRIDGE_DIR . 'includes/class-wb-settings.php';

register_activation_hook(__FILE__, ['Vistobi_Bridge_Auth', 'activate']);
add_action('rest_api_init', ['Vistobi_Bridge_API', 'register_routes']);
add_action('admin_menu', ['Vistobi_Bridge_Settings', 'admin_menu']);
add_action('admin_enqueue_scripts', ['Vistobi_Bridge_Settings', 'enqueue']);
add_action('plugins_loaded', ['Vistobi_Bridge_Auth', 'migrate_options']);
add_filter('plugin_action_links_' . plugin_basename(__FILE__), ['Vistobi_Bridge_Settings', 'action_links']);

// The old "WordPress Bridge" plugin (before 1.3.1) is still active next to this one.
add_action('plugins_loaded', function () {
    if (class_exists('WB_Auth')) {
        Vistobi_Bridge_Settings::plugin_screen_notice(__('Vistobi Bridge: the old "WordPress Bridge" plugin is still active. Deactivate and delete it, then create a new connection code under Settings > Vistobi Bridge.', 'vistobi-bridge'));
    }
});
