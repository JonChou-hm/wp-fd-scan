<?php
/**
 * Plugin Name: SapientSEO
 * Description: Connect your WordPress site to SapientSEO using secure custom REST API endpoints.
 * Version: 1.0.45
 * Author: SapientSEO
 * Plugin URI: https://sapientseo.ai
 * Text Domain: sapientseo
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

// Load plugin files
require_once plugin_dir_path(__FILE__) . 'inc/api/api-loader.php';
require_once plugin_dir_path(__FILE__) . 'admin/settings-page.php';

// Set up secret key on plugin activation
register_activation_hook(__FILE__, 'sapientseo_init_secret');

// Ensure secret key is initialized even if loaded manually
add_action('init', 'sapientseo_init_secret');

/**
 * Generate the shared API secret key if not already stored.
 */
function sapientseo_init_secret() {
    if (!get_option('sapientseo_secret_header')) {
        update_option('sapientseo_secret_header', wp_generate_password(32, false, false));
    }
}

/**
 * Prevent full-page caching for SapientSEO REST API endpoints (HTML rendering).
 */
add_action('template_redirect', 'sapientseo_template_redirect', 0);
function sapientseo_template_redirect() {
    if (strpos($_SERVER['REQUEST_URI'], '/wp-json/sapientseo/v1/') !== false) {
        header('Cache-Control: no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

/**
 * Prevent REST API response caching for SapientSEO endpoints.
 */
add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if (strpos($request->get_route(), '/sapientseo/v1/') !== false) {
        if (is_object($response) && method_exists($response, 'header')) {
            $response->header('Cache-Control', 'no-cache, must-revalidate, max-age=0');
            $response->header('Pragma', 'no-cache');
            $response->header('Expires', '0');
        }
    }
    return $response;
}, 10, 3);