<?php
/*
Plugin Name: Origin Layouts Manager
Description: Save reusable SiteOrigin layouts and rows, manage row and column fields, and add custom controls, palettes, and modern full-width layouts.
Version: 2.0.0
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
License: GPL-2.0+
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Author: Kodeala
Author URI: https://www.kodeala.com
Text Domain: origin-layouts-manager
Tags: siteorigin, layout, templates, save, page builder
*/
if ( ! defined( 'ABSPATH' ) ) {
    exit;

}

if (!defined('KODEALA_OLM_FILE')) {
    define('KODEALA_OLM_FILE', __FILE__); // Define the main plugin file constant.
}
if (!defined('KODEALA_OLM_VERSION')) {
    define('KODEALA_OLM_VERSION', '2.0.0'); // Define the plugin version constant.
}

/**
 * Enqueue styles and scripts for the admin interface.
 *
 * @param string $hook The current admin page hook.
 */
function kodeala_olm_style_script_loader($hook)
{

    if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }

    // Enqueue admin styles.
    wp_enqueue_style(
        'kodeala_olm_admin_css',
        plugins_url('css/styles.css', KODEALA_OLM_FILE),
        array(),
        KODEALA_OLM_VERSION
    );

    // Enqueue admin scripts.
    wp_enqueue_script(
        'kodeala_olm_admin_js',
        plugins_url('js/functions.js', KODEALA_OLM_FILE),
        array('jquery'),
        KODEALA_OLM_VERSION,
        true
    );

    $palette_labels = array();
    if (function_exists('kodealaolm_get_layout_settings')) {
        $layout_settings = kodealaolm_get_layout_settings();
        foreach (array_slice($layout_settings['theme_colors'] ?? array(), 0, 16) as $color) {
            $value = isset($color['value']) ? sanitize_hex_color($color['value']) : '';
            if (!$value) continue;
            $palette_labels[] = array(
                'label' => sanitize_text_field($color['label'] ?? ''),
                'value' => $value,
            );
        }
    }

    // Pass localized data to the admin script.
    wp_localize_script(
        'kodeala_olm_admin_js',
        'kodealaAjax',
        array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('kodeala_olm_nonce'),
            'theme_colors' => $palette_labels,

            'templates' => (function () {
                $posts = get_posts(array(
                    'post_type' => 'kodealaolm-templates',
                    'post_status' => 'publish',
                    'posts_per_page' => -1,
                    'orderby' => 'title',
                    'order' => 'ASC',
                    'fields' => 'ids',
                ));

                $out = array();
                foreach ($posts as $pid) {
                    $out[] = array(
                        'id' => (int)$pid,
                        'title' => get_the_title($pid),
                    );
                }
                return $out;
            })(),
        )
    );
}
add_action('admin_enqueue_scripts', 'kodeala_olm_style_script_loader');

/**
 * Enqueue a lock script for SiteOrigin settings page.
 *
 * This function ensures the custom lock JavaScript is loaded only on the
 * SiteOrigin settings page to enforce specific configurations.
 *
 * @param string $hook The current admin page hook.
 */
function kodeala_olm_enqueue_so_lock($hook)
{
    if ('settings_page_siteorigin_panels' !== $hook) {
        return;
    }

    wp_enqueue_script(
        'kodeala-olm-so-lock',
        plugins_url('js/so-lock.js', __FILE__),
        array('jquery'),
        KODEALA_OLM_VERSION,
        true
    );
}

add_action('admin_enqueue_scripts', 'kodeala_olm_enqueue_so_lock');

/**
 * Update SiteOrigin settings with the specified post type.
 *
 * @param string $kodeala_template_posttype The post type to add to the settings.
 */
function kodeala_update_siteorigin_settings($kodeala_template_posttype)
{

    $kodeala_siteorigin_settings = 'siteorigin_panels_settings';
    $kodeala_siteorigin_option = get_option($kodeala_siteorigin_settings);

    if (!isset($kodeala_siteorigin_option['post-types']) || !is_array($kodeala_siteorigin_option['post-types'])) {
        $kodeala_siteorigin_option['post-types'] = array();

    }

    $post_type_options = $kodeala_siteorigin_option['post-types'];

    if (!in_array($kodeala_template_posttype, $post_type_options, true)) {
        $post_type_options[] = $kodeala_template_posttype;

        $kodeala_siteorigin_option['post-types'] = $post_type_options;

        update_option($kodeala_siteorigin_settings, $kodeala_siteorigin_option);
    }
}

register_activation_hook(KODEALA_OLM_FILE, function () {
    // Ensure the custom post type is added to SiteOrigin settings on plugin activation.
    kodeala_update_siteorigin_settings('kodealaolm-templates');
});

add_action('admin_init', function () {
    // Ensure settings are updated if the user has proper permissions.
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }
    kodeala_update_siteorigin_settings('kodealaolm-templates');
});

/**
 * Add saved template layouts to the SiteOrigin prebuilt layouts.
 *
 * @param array $layouts The existing layouts.
 * @return array Updated layouts with saved templates.
 */
function kodeala_olm_template_layouts($layouts)
{
    $args = array(
        'post_type' => 'kodealaolm-templates',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
    );

    $templateloop = new WP_Query($args);

    while ($templateloop->have_posts()) : $templateloop->the_post();
        $templatepostID = get_the_ID();
        $templatepostThumb = get_the_post_thumbnail_url($templatepostID);
        $templateDescription = get_post_meta($templatepostID, 'kodeala_olm_description', true);

        if (!$templatepostThumb) {
            $templatepostThumb = plugins_url('images/templates-placeholder.png', KODEALA_OLM_FILE);
        }

        $templatepostThumb = esc_url($templatepostThumb);

        $panel_template_data = get_post_meta($templatepostID, 'panels_data', true);

        if (!is_array($panel_template_data) && is_string($panel_template_data) && $panel_template_data !== '') {
            $decoded = json_decode($panel_template_data, true);
            $panel_template_data = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : array();
        }

        if (!is_array($panel_template_data)) {
            $panel_template_data = array();
        }
        $layouts[$templatepostID . '-' . sanitize_title(get_the_title())] = wp_parse_args(
            array(
                'name' => sanitize_text_field(get_the_title()),
                'description' => sanitize_text_field($templateDescription),
                'screenshot' => $templatepostThumb,
            ),
            $panel_template_data
        );
    endwhile;

    wp_reset_postdata();
    return $layouts;
}

add_filter('siteorigin_panels_prebuilt_layouts', 'kodeala_olm_template_layouts');

include_once dirname(__FILE__) . '/inc/kodealaolm-cpt.php'; // Include the custom post type definitions.
include_once dirname(__FILE__) . '/inc/kodealaolm-ajax.php'; // Include the AJAX handlers.
include_once dirname(__FILE__) . '/inc/kodealaolm-layout-controls.php'; // Include row and column field controls.
