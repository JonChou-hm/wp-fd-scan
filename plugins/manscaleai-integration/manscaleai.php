<?php
/**
 * Plugin Name: ManscaleAI Integration
 * Description: Connect your WordPress site to ManscaleAI for seamless article publishing
 * Version: 1.2.0
 * Author: Max Iwert - Manscale GmbH
 * Author URI: https://manscale.ai
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: manscaleai-integration
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MANSCALEAI_VERSION', '1.2.0');
define('MANSCALEAI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MANSCALEAI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MANSCALEAI_PLUGIN_BASENAME', plugin_basename(__FILE__));

require_once MANSCALEAI_PLUGIN_DIR . 'includes/class-auth.php';
require_once MANSCALEAI_PLUGIN_DIR . 'includes/class-authors.php';
require_once MANSCALEAI_PLUGIN_DIR . 'includes/class-avatar.php';
require_once MANSCALEAI_PLUGIN_DIR . 'includes/class-api.php';
require_once MANSCALEAI_PLUGIN_DIR . 'includes/class-publisher.php';
require_once MANSCALEAI_PLUGIN_DIR . 'admin/class-admin.php';

function manscaleai_wp_plugin_bootstrap(): void
{
    ManscaleAI_Auth::init();
    ManscaleAI_Authors::init();
    ManscaleAI_Avatar::init();
    ManscaleAI_API::init();

    if (is_admin()) {
        ManscaleAI_Admin::init();
    }
}
add_action('plugins_loaded', 'manscaleai_wp_plugin_bootstrap');

function manscaleai_wp_plugin_activate(): void
{
    ManscaleAI_Auth::generate_api_key();
    set_transient('manscaleai_activation_redirect', true, 30);
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'manscaleai_wp_plugin_activate');

function manscaleai_wp_plugin_deactivate(): void
{
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'manscaleai_wp_plugin_deactivate');
