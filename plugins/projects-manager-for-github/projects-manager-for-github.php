<?php
/**
 * Plugin Name:       Projects Manager for GitHub
 * Description:       Effortlessly fetch public GitHub repositories and showcase them as projects on your WordPress site via the GitHub API.
 * Version:           1.0.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Umer Ali
 * Author URI:        https://github.com/umerwebdev
 * License:           GPLv2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       projects-manager-for-github
 * Domain Path:       /languages
 */

if (! defined('ABSPATH' )) {
    exit;
}

define('PROJMAFO_PLUGIN_VERSION', '1.0.0');

if (! defined('PROJMAFO_PLUGIN_DIR')) {
    define('PROJMAFO_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

if (! defined('PROJMAFO_PLUGIN_URL')) {
    define('PROJMAFO_PLUGIN_URL', plugin_dir_url(__FILE__));
}

require_once PROJMAFO_PLUGIN_DIR . 'inc/plugin.php';

/**
 * Flush rewrite rules on plugin activation
 * This ensures CPT permalinks work correctly
 */
function projmafo_activate_plugin() {
    // Ensure CPT is registered before flushing
    require_once PROJMAFO_PLUGIN_DIR . 'inc/admin-menu.php';
    
    // Flush rewrite rules
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'projmafo_activate_plugin');

/**
 * Flush rewrite rules on plugin deactivation
 */
function projmafo_deactivate_plugin() {
    flush_rewrite_rules();
}
register_deactivation_hook(__FILE__, 'projmafo_deactivate_plugin');
