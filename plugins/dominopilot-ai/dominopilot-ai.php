<?php
/**
 * Plugin Name: DominoPilot – AI Live Chat Assistant
 * Description: An AI-powered live chat assistant that answers customer queries based on website content.
 * Version: 1.4.0
 * Author: DominoPress
 * Author URI:  https://dominopress.com
 * Text Domain: dominopilot-ai
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

define('DOMINOPILOT_AI_VERSION', '1.4.0');
define('DOMINOPILOT_AI_DIR_PATH', plugin_dir_path(__FILE__));
define('DOMINOPILOT_AI_OPTION_GROUP', 'dominopilot_ai_settings');
define('DOMINOPILOT_AI_OPTION_NAME', 'dominopilot_ai_config');

// Require includes files
require_once DOMINOPILOT_AI_DIR_PATH . 'includes/class-dp-settings.php';
require_once DOMINOPILOT_AI_DIR_PATH . 'includes/class-dp-frontend.php';
require_once DOMINOPILOT_AI_DIR_PATH . 'includes/class-dp-api-handler.php';

// Initialize the plugin components
DominoPilot_AI_Settings::init();
DominoPilot_AI_Frontend::init();
DominoPilot_AI_API_Handler::init();

// Add action links to plugins page
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'dominopilot_ai_action_links');
function dominopilot_ai_action_links($links)
{
    $write_link = '<a href="' . esc_url(admin_url('admin.php?page=dominopilot-ai')) . '" style="font-weight:bold;">' . esc_html__('Settings', 'dominopilot-ai') . '</a>';
    array_unshift($links, $write_link);
    return $links;
}
