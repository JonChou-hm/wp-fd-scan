<?php
/**
 * Plugin Name: SmartParallax – Parallax Scroll Effects & Scroll Animations
 * Plugin URI:  https://smartparallax.com/documentation/
 * Description: Lightweight GPU-accelerated scroll-linked animation system for parallax effects in WordPress.
 * Version:     1.2.2
 * Author:      Achim Schmid
 * Author URI:  https://smartparallax.com/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smartparallax
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ==========================================================
 * Activation & Deactivation Hook – Post Activation Redirect Flag
 * ========================================================== */

 register_activation_hook(__FILE__, function () {

    $plugin_slug = basename(dirname(__FILE__));

    update_option($plugin_slug . '_do_activation_redirect', true);
});

/**
 * Prefix Notice:
 *
 * All options, actions, filters, database keys and internal identifiers
 * are automatically and safely prefixed using the dynamic plugin slug:
 *
 *    $plugin_slug . '_'
 *
 * This guarantees that all stored data and registered hooks are unique,
 * collision-free and fully compliant with WordPress.org prefix guidelines.
 */

(function () {

    $plugin_slug = basename(dirname(__FILE__));
    $plugin_dir  = plugin_dir_url(__FILE__);
    $plugin_path = plugin_dir_path(__FILE__);

    /* === LANGUAGE === */
    add_action('init', function () use ($plugin_slug, $plugin_path) {
        load_plugin_textdomain(
            $plugin_slug,
            false,
            basename($plugin_path) . '/languages'
        );
    }, 0);

    /* === MENU === */
    add_action('init', function() use ($plugin_path) {
        require $plugin_path . 'menu.php';
    }, 99);

    /* === FUNCTIONS LOADER === */
    add_action('init', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        $is_admin_area = is_admin() && !(defined('DOING_AJAX') && DOING_AJAX);
        $is_frontend   = !$is_admin_area;

        $directories = [
            'frontend' => $is_frontend,
            'shared'   => true,
            'admin'    => $is_admin_area
        ];

        foreach ($directories as $dir => $load) {
            if ($load) {
                foreach (glob($plugin_path . "functions/{$dir}/*.php") ?: [] as $file) {
                    require_once $file;
                }
            }
        }

    }, 1);

    /* ==========================================================
     * FRONTEND + SHARED CSS
     * ========================================================== */
    add_action('wp_enqueue_scripts', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        $shared_css = $plugin_path . 'assets/css/shared/all.min.css';
        if (file_exists($shared_css)) {
            wp_enqueue_style(
                "{$plugin_slug}-shared-css",
                $plugin_dir . 'assets/css/shared/all.min.css',
                [],
                filemtime($shared_css)
            );
        }

        if (!is_admin()) {
            $frontend_css = $plugin_path . 'assets/css/frontend/all.min.css';
            if (file_exists($frontend_css)) {
                wp_enqueue_style(
                    "{$plugin_slug}-frontend-css",
                    $plugin_dir . 'assets/css/frontend/all.min.css',
                    [],
                    filemtime($frontend_css)
                );
            }
        }

    }, 10);

    /* ==========================================================
     * ADMIN CSS
     * ========================================================== */
    add_action('admin_enqueue_scripts', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        $admin_css = $plugin_path . 'assets/css/admin/all.min.css';
        if (file_exists($admin_css)) {
            wp_enqueue_style(
                "{$plugin_slug}-admin-css",
                $plugin_dir . 'assets/css/admin/all.min.css',
                [],
                filemtime($admin_css)
            );
        }

    }, 0);

    /* ==========================================================
     * PRELOAD OPTIMIZATION
     * ========================================================== */
    add_filter('style_loader_tag', function ($tag, $handle) use ($plugin_slug) {

        if (strpos($handle, "{$plugin_slug}-") !== false) {
            return str_replace(
                "rel='stylesheet'",
                "rel='preload' as='style' onload=\"this.onload=null;this.rel='stylesheet'\"",
                $tag
            );
        }

        return $tag;

    }, 10, 2);

    /* ==========================================================
     * FRONTEND + SHARED JS
     * ========================================================== */
    add_action('wp_enqueue_scripts', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        $shared_js = $plugin_path . 'assets/js/shared/all.min.js';
        if (file_exists($shared_js)) {
            wp_enqueue_script(
                "{$plugin_slug}-shared",
                $plugin_dir . 'assets/js/shared/all.min.js',
                [],
                filemtime($shared_js),
                true
            );
        }

        if (!is_admin() && !is_customize_preview()) {
            $frontend_js = $plugin_path . 'assets/js/frontend/all.min.js';
            if (file_exists($frontend_js)) {
                wp_enqueue_script(
                    "{$plugin_slug}-frontend",
                    $plugin_dir . 'assets/js/frontend/all.min.js',
                    [],
                    filemtime($frontend_js),
                    true
                );
            }
        }

    });

    /* ==========================================================
     * ADMIN JS
     * ========================================================== */
    add_action('admin_enqueue_scripts', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        $admin_js = $plugin_path . 'assets/js/admin/all.min.js';
        if (file_exists($admin_js)) {
            wp_enqueue_script(
                "{$plugin_slug}-admin",
                $plugin_dir . 'assets/js/admin/all.min.js',
                ['jquery'],
                filemtime($admin_js),
                true
            );
        }

    });

    /* ==========================================================
     * 🔥 INFO PAGE – SHARED PARALLAX ASSETS (WP-CONFORM)
     * ========================================================== */
    add_action('admin_enqueue_scripts', function () use ($plugin_slug, $plugin_dir, $plugin_path) {

        if (
            !isset($_GET['page']) ||
            $_GET['page'] !== $plugin_slug . '_info'
        ) {
            return;
        }

        /* Shared CSS */
        $shared_css = $plugin_path . 'assets/css/shared/all.min.css';
        if (file_exists($shared_css)) {
            wp_enqueue_style(
                "{$plugin_slug}-shared-css",
                $plugin_dir . 'assets/css/shared/all.min.css',
                [],
                filemtime($shared_css)
            );
        }

        /* Shared JS */
        $shared_js = $plugin_path . 'assets/js/shared/all.min.js';
        if (file_exists($shared_js)) {
            wp_enqueue_script(
                "{$plugin_slug}-shared",
                $plugin_dir . 'assets/js/shared/all.min.js',
                [],
                filemtime($shared_js),
                true
            );
        }

    }, 50);

})();