<?php
/**
 * Plugin Name: Mira LLM Optimizer
 * Plugin URI: https://wordpress.org/plugins/mira-llm-optimizer/
 * Description: Automatically generate and manage LLMS.txt files for LLM/AI content discovery and optimization. Includes search engine integrations, bot visit tracking, and custom per-page markdown optimization.
 * Version: 2.0.1
 * Author: Mira
 * Author URI: https://miiiira.com
 * Text Domain: mira-llm-optimizer
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define plugin constants
define('MIRALLMOPT_VERSION', '2.0.0');
define('MIRALLMOPT_PLUGIN_FILE', __FILE__);
define('MIRALLMOPT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MIRALLMOPT_PLUGIN_URL', plugin_dir_url(__FILE__));

// Load class files
require_once MIRALLMOPT_PLUGIN_DIR . 'includes/class-mira-llm-md.php';
require_once MIRALLMOPT_PLUGIN_DIR . 'includes/class-mira-llm-core.php';

// Initialize the plugin components
function mirallmopt_init() {
    new Mirallmopt_MD();
    new Mirallmopt_Core();
}
add_action('plugins_loaded', 'mirallmopt_init');

// Activation hook
register_activation_hook(__FILE__, function($network_wide = false) {
    if (is_multisite() && $network_wide) {
        foreach (get_sites(array('fields' => 'ids')) as $blog_id) {
            switch_to_blog($blog_id);
            update_option('mirallmopt_flush_rewrite_rules', 1);
            update_option('mirallmopt_pending_initial_generation', 1);
            restore_current_blog();
        }
    } else {
        update_option('mirallmopt_flush_rewrite_rules', 1);
        update_option('mirallmopt_pending_initial_generation', 1);
    }
});

// Deactivation hook
register_deactivation_hook(__FILE__, function() {
    wp_clear_scheduled_hook('mirallmopt_update_file_cron');
    wp_clear_scheduled_hook('mirallmopt_scheduled_update');

    // Clean up uploads copies
    $siteurl = get_option('siteurl');
    if ($siteurl) {
        $domain = wp_parse_url($siteurl, PHP_URL_HOST);
        if ($domain) {
            $upload_dir = wp_upload_dir();
            $basedir = $upload_dir['basedir'] . '/mirallmopt';
            
            $files_to_delete = [
                $basedir . '/' . $domain . '.llms.txt',
                $basedir . '/' . $domain . '.temp.llms.txt',
                $basedir . '/' . $domain . '.llms-full.txt',
                $basedir . '/' . $domain . '.temp.llms-full.txt'
            ];
            
            foreach ($files_to_delete as $file) {
                if (file_exists($file)) {
                    wp_delete_file($file);
                }
            }
        }
    }

    flush_rewrite_rules();
});
