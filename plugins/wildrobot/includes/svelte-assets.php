<?php

/**
 * Svelte assets loader for the plugin.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles loading Svelte bundles and shared styles.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Svelte_Assets
{
    /**
     * Track if shared styles have been enqueued.
     *
     * @var bool
     */
    private static $styles_enqueued = false;

    /**
     * Get the dist path for Svelte bundles.
     *
     * @return string
     */
    public static function get_dist_path()
    {
        return plugin_dir_path(__DIR__) . 'app/dist/';
    }

    /**
     * Get the dist URL for Svelte bundles.
     *
     * @return string
     */
    public static function get_dist_url()
    {
        return plugin_dir_url(__DIR__) . 'app/dist/';
    }

    /**
     * Enqueue a Svelte bundle.
     *
     * @param string $bundle The bundle name (e.g., 'admin/admin-page').
     */
    public static function enqueue_bundle($bundle)
    {
        $dist_path = self::get_dist_path();
        $dist_url = self::get_dist_url();

        $js_file = $bundle . '.js';
        $handle = 'wildrobot-' . str_replace('/', '-', $bundle);

        if (file_exists($dist_path . $js_file)) {
            wp_enqueue_script(
                $handle,
                $dist_url . $js_file,
                [],
                filemtime($dist_path . $js_file),
                true
            );

            // Add type="module" to the script tag
            add_filter(
                'script_loader_tag',
                function ($tag, $script_handle) use ($handle) {
                    if ($script_handle === $handle) {
                        return str_replace(' src=', ' type="module" src=', $tag);
                    }
                    return $tag;
                },
                10,
                2
            );
        }

        // Enqueue shared Tailwind/DaisyUI CSS (scoped to .wildrobot-app via PostCSS)
        self::enqueue_shared_styles();
    }

    /**
     * Enqueue shared Tailwind/DaisyUI styles (only loads once).
     */
    public static function enqueue_shared_styles()
    {
        if (self::$styles_enqueued) {
            return;
        }

        $dist_path = self::get_dist_path();
        $dist_url = self::get_dist_url();

        // Check for tailwind.css in root
        if (file_exists($dist_path . 'tailwind.css')) {
            wp_enqueue_style(
                'wildrobot-styles',
                $dist_url . 'tailwind.css',
                [],
                filemtime($dist_path . 'tailwind.css')
            );
            self::$styles_enqueued = true;
            return;
        }

        // Fallback: find CSS in assets folder
        $css_files = glob($dist_path . 'assets/*.css');
        if (!empty($css_files)) {
            $css_file = basename($css_files[0]);
            wp_enqueue_style(
                'wildrobot-styles',
                $dist_url . 'assets/' . $css_file,
                [],
                filemtime($css_files[0])
            );
            self::$styles_enqueued = true;
        }
    }
}
