<?php
/**
 * Plugin Name:       DominoPost - Advanced Post Editor & SEO Suite
 * Plugin URI:        https://dominopress.com/plugin/dominopost
 * Description:       Advanced Post Editor, Free AI Writer, Autonomous AI Connector (MCP Server) for ChatGPT & Claude, Complete SEO Suite (Sitemaps, Schema, 404 Auto-Redirects), and Image SEO.
 * Version:           3.5.5
 * Author:            DominoPress
 * Author URI:        https://dominopress.com
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dominopost-advanced-post-editor
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Define plugin constants.
/**
 * Currently plugin version.
 */
if (!defined('DOMINOPOST_VERSION')) {
    define('DOMINOPOST_VERSION', '3.5.5');
}
define('DOMINOPOST_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DOMINOPOST_PLUGIN_URL', plugin_dir_url(__FILE__));
/**
 * The core plugin class.
 */
require DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost.php';

/**
 * Begins execution of the plugin.
 */
function dominopost_run()
{
    $plugin = new DominoPost();
    $plugin->run();
}
dominopost_run();

// Add Action links beside Deactivate
function dominopost_add_action_links($links)
{
    // AI Writer shortcut
    $ai_writer_link = '<a href="admin.php?page=dominopost-ai-writer" style="font-weight: bold;">AI Writer</a>';
    array_unshift($links, $ai_writer_link);

    // Only show promotional Upgrade CTA to free / non-PRO users
    $is_pro = defined('DOMINOPOST_PRO_VERSION') && (!function_exists('dp_fs') || dp_fs()->can_use_premium_code());
    if (!$is_pro) {
        $ref_url = esc_url('https://dominopress.com/plugin/dominopost?ref=' . urlencode(wp_parse_url(home_url(), PHP_URL_HOST)));
        $upgrade_link = '<a href="' . $ref_url . '" target="_blank" rel="noopener noreferrer" style="color: #7c3aed; font-weight: 700;">Upgrade PRO &mdash; 50% OFF Year Ending Sale ⚡</a>';
        $links[] = $upgrade_link;
    }

    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'dominopost_add_action_links');

// --- ACTIVATION & DEACTIVATION HOOKS --- //

// Activation Hook
register_activation_hook(__FILE__, 'dominopost_activate');
function dominopost_activate()
{
    // Set flag for insights tracking
    update_option('dominopost_just_activated', 'yes');

    // Create interlinker table
    if (!class_exists('DominoPost_Interlinker')) {
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-interlinker.php';
    }
    DominoPost_Interlinker::create_table();

    // Initialize XML Sitemap
    if (!class_exists('DominoPost_Sitemap')) {
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-sitemap.php';
    }
    DominoPost_Sitemap::activate();

    // Initialize AI Connector (MCP) & Auto-generate default API access token
    if (!class_exists('DominoPost_MCP_Auth')) {
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/mcp/class-dominopost-mcp-auth.php';
    }
    DominoPost_MCP_Auth::activate();
}

// Deactivation Hook
register_deactivation_hook(__FILE__, 'dominopost_deactivate');
function dominopost_deactivate()
{
    // Track deactivation event if consented
    if (get_option('dominopost_insights_consent') === 'yes') {
        if (!class_exists('DominoPost_Insights')) {
            require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-insights.php';
        }
        $insights = new DominoPost_Insights();
        $insights->track_deactivation();
    }
}
