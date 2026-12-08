<?php
/**
 * Plugin Name: WorldPulse AI Employee by ChatAgentix - Chat, Web Voice, Phone & Ecommerce
 * Plugin URI: https://chatagentix.com/wordpress-plugin
 * Description: An AI employee for your website: answers visitors by chat and by voice in 100+ languages, and helps WooCommerce shoppers find products and add them to the cart.
 * Version: 1.6.1
 * Author: ChatAgentix
 * Author URI: https://chatagentix.com
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: worldpulse-ai-employee-chat-voice-phone
 * WC requires at least: 5.0
 * WC tested up to: 11.3
 *
 * This plugin connects your site to the ChatAgentix SaaS platform. The chat
 * widget is served from https://chatagentix.com and chat messages entered by
 * visitors are sent to that service to generate AI responses. See readme.txt
 * ("External services") for the full data-handling disclosure.
 *
 * @package ChatAgentix
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Before 1.4.0 the plugin was distributed as "chatai-widget". Both copies
// declare the same functions, so while the old copy is active this one stands
// down and asks the administrator to remove it.
$chatai_legacy_plugin = 'chatai-widget/chatai-widget.php';
if (
    defined('CHATAI_PLUGIN_VERSION')
    || in_array($chatai_legacy_plugin, (array) get_option('active_plugins', array()), true)
    || (is_multisite() && array_key_exists($chatai_legacy_plugin, (array) get_site_option('active_sitewide_plugins', array())))
) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__('ChatAgentix: an older copy of this plugin ("ChatAgentix Widget") is still active. Deactivate and delete the older copy to finish the update. Your settings are kept.', 'worldpulse-ai-employee-chat-voice-phone') . '</p></div>';
    });
    unset($chatai_legacy_plugin);
    return;
}
unset($chatai_legacy_plugin);

// Define plugin constants
define('CHATAI_PLUGIN_FILE', __FILE__);
define('CHATAI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CHATAI_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('CHATAI_PLUGIN_VERSION', '1.6.1');

// The plugin code lives in a separate file so that nothing is declared when
// this file stands down above.
require_once CHATAI_PLUGIN_PATH . 'includes/plugin.php';
