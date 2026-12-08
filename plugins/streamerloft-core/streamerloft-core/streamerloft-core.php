<?php
/**
 * Plugin Name: StreamerLoft Core
 * Description: Creator profiles, automatic live status, stream schedules and guided WordPress setup.
 * Version: 0.8.2
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: StreamerLoft
 * License: GPL-2.0-or-later
 * Text Domain: streamerloft-core
 */
namespace StreamerLoft\Core;
if (!defined('ABSPATH')) { exit; }
const VERSION = '0.8.2';
define('STREAMERLOFT_CORE_FILE', __FILE__);
define('STREAMERLOFT_CORE_URL', plugin_dir_url(__FILE__));
foreach (['settings', 'setup', 'render', 'admin', 'connection', 'providers', 'live-status', 'live-status-admin'] as $streamerloft_module) { require_once __DIR__ . '/includes/' . $streamerloft_module . '.php'; }
// Loaded on init, not earlier. Since WP 6.7 the core warns via
// _load_textdomain_just_in_time when a domain is requested before then.
add_action('init', function () {
    wp_register_style('streamerloft-core', STREAMERLOFT_CORE_URL . 'assets/frontend.css', [], VERSION);
    wp_register_script('streamerloft-editor', STREAMERLOFT_CORE_URL . 'assets/editor.js', ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n'], VERSION, true);
    wp_set_script_translations('streamerloft-editor', 'streamerloft-core');
    register_block_type(__DIR__ . '/blocks', ['render_callback' => __NAMESPACE__ . '\\render_view']);
    add_shortcode('streamerloft', function ($attrs) { return render_view(shortcode_atts(['view' => 'home'], $attrs)); });
});
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('streamerloft-core', STREAMERLOFT_CORE_URL . 'assets/frontend.css', [], VERSION);
    wp_enqueue_script('streamerloft-core', STREAMERLOFT_CORE_URL . 'assets/frontend.js', ['wp-i18n'], VERSION, true);
    wp_set_script_translations('streamerloft-core', 'streamerloft-core');
    $accent = settings()['accent'];
    $color = sanitize_hex_color(is_string($accent) ? $accent : '') ?: defaults()['accent'];
    wp_add_inline_style('streamerloft-core', ':root{--sl-accent:' . $color . '}');
});
add_action('rest_api_init', function () {
    register_rest_route('streamerloft/v1', '/status', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'callback' => function () {
            $response = new \WP_REST_Response(public_status());
            $response->header('Cache-Control', 'no-store');
            return $response;
        },
    ]);
});

// Link pages created by an extension stay stored but return 404 unless that extension serves them.
add_action('template_redirect', function () {
    if (is_page() && get_post_meta(get_queried_object_id(), '_streamerloft_links_page', true) && !apply_filters('streamerloft_links_enabled', false)) {
        global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers();
    }
});
