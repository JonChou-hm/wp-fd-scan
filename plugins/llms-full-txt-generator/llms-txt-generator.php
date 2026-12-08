<?php
/*
Plugin Name: LLMS Full TXT Generator
Description: Automatically generates llms.txt and llms-full.txt files in the root directory of your WordPress website. Supports SEO settings from WordPress core, Yoast SEO, Rank Math, SEOPress, and All in One SEO.
Version: 2.1.3
Author: rankth
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: llms-full-txt-generator
Tested up to: 7.0
 WC requires at least: 4.0.0
 WC tested up to: 11.2


*/

if (!defined('ABSPATH')) exit;

define('LLMS_PLUGIN_VERSION', '2.1.3');
define('LLMS_PLUGIN_FILE', __FILE__);
define('LLMS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('LLMS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('LLMS_BUILD_DIR', LLMS_PLUGIN_DIR . 'build');
define('LLMS_BUILD_URL', LLMS_PLUGIN_URL . 'build');

require_once LLMS_PLUGIN_DIR . 'includes/class-llms-loader.php';

register_activation_hook(LLMS_PLUGIN_FILE, ['LLMS_Generator', 'activate_plugin']);
register_deactivation_hook(LLMS_PLUGIN_FILE, ['LLMS_Generator', 'deactivate_plugin']);

add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', LLMS_PLUGIN_FILE, true);
    }
});

new LLMS_Loader();

// Acowebs Feedback API: deactivation feedback modal + newsletter opt-in notice (admin only).
require_once LLMS_PLUGIN_DIR . 'includes/class-llms-feedback.php';
register_deactivation_hook(LLMS_PLUGIN_FILE, ['LLMS_Feedback', 'deactivate']);
new LLMS_Feedback();