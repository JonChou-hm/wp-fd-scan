<?php
/**
 * Plugin Name: WebsiteHolidayDecorations
 * Description: Adds a customizable holiday header with 3 image decoration styles and CSS light control.
 * Version: 1.9.3
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Author: AdverGroup
 * Author URI: https://www.advergroup.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: websiteholidaydecorations
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define plugin constants
define('WEBHD_SLUG', 'websiteholidaydecorations');
define('WEBHD_VERSION', '1.9.3');
define('WEBHD_PATH', plugin_dir_path(__FILE__));
define('WEBHD_URL', plugin_dir_url(__FILE__));

// Include admin settings page
require_once WEBHD_PATH . 'admin/settings.php';

/**
 * On activation, copy settings saved by the former "WP-Holiday" plugin (up to v1.8.1) so a
 * site that switches to WebsiteHolidayDecorations keeps its configuration.
 */
function webhd_activate() {
    if (false === get_option('webhd_settings')) {
        $old = get_option('wph_settings');
        if (is_array($old)) {
            add_option('webhd_settings', $old);
        }
    }
}
register_activation_hook(__FILE__, 'webhd_activate');

/**
 * Warn in the admin if the former plugin is still active (it would draw a second header).
 */
function webhd_old_plugin_notice() {
    if (!function_exists('wph_render_header') || !current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-warning"><p>' . esc_html__('WebsiteHolidayDecorations replaces the older WP-Holiday plugin. Please deactivate WP-Holiday so only one holiday header is shown.', 'websiteholidaydecorations') . '</p></div>';
}
add_action('admin_notices', 'webhd_old_plugin_notice');

/**
 * Enqueue front-end styles
 */
function webhd_enqueue_styles() {
    // The version is also part of the FILENAME so cache/minify plugins and CDNs that strip the
    // ?ver= query string can never keep serving an old stylesheet after an update.
    $css_rel = 'assets/css/holiday-header-' . WEBHD_VERSION . '.css';
    if (!file_exists(WEBHD_PATH . $css_rel)) {
        $css_rel = 'assets/css/holiday-header.css'; // Fallback
    }
    wp_enqueue_style(WEBHD_SLUG . '-style', WEBHD_URL . $css_rel, array(), WEBHD_VERSION);
}
add_action('wp_enqueue_scripts', 'webhd_enqueue_styles');

/**
 * Render the holiday header on the front end - FORCED PLACEMENT
 */
function webhd_render_header() {
    // The former WP-Holiday plugin is still active: let it render, so two headers never appear.
    if (function_exists('wph_render_header')) {
        return;
    }

    $options = get_option('webhd_settings');
    if (!is_array($options)) {
        $options = array();
    }

    // Defaults
    $header_style        = $options['header_style'] ?? 'style-1';
    $light_option        = $options['light_option'] ?? 'color-lights';
    $light_style         = $options['light_style'] ?? 'string-small';
    $light_state         = $options['light_state'] ?? 'blinking';
    $position            = 'fixed';
    $motion              = $options['motion'] ?? 'scroll';
    $overlay_pull        = $options['overlay_pull'] ?? 150;
    $overlay_pull_mobile = $options['overlay_pull_mobile'] ?? 90;
    $offset              = $options['offset'] ?? 0;
    $offset_mobile       = $options['offset_mobile'] ?? 0;
    $z_index             = $options['z_index'] ?? 10000;
    $background_fill     = !empty($options['background_fill']) ? $options['background_fill'] : 'transparent';
    $height              = $options['height'] ?? 150;
    $height_mobile       = $options['height_mobile'] ?? 90;

    // Map style slug to the required image filename (using WEBP)
    $image_map = array(
        'style-1' => 'Style-1',
        'style-2' => 'Style-2',
        'style-3' => 'Style-3',
    );

    $image_slug = $image_map[$header_style] ?? 'Style-1';
    $image_url  = WEBHD_URL . 'assets/images/' . $image_slug . '.webp';

    // Base classes for header div
    $header_classes = array(
        'webhd-header',
        'webhd-style-' . sanitize_html_class($header_style),
        'webhd-pos-' . sanitize_html_class($position),
    );

    // Classes for lights div (if lights are enabled)
    $light_classes = array();
    $num_lights    = 0;

    if ('no-lights' !== $light_option) {
        $light_classes = array(
            'webhd-lights-layer',
            'webhd-lights-' . sanitize_html_class($light_option),
            'webhd-bulbs-' . sanitize_html_class($light_style),
            'webhd-state-' . sanitize_html_class($light_state),
        );
        $num_lights = ('large-bulbs' === $light_style) ? 10 : 25;
    }

    // Inline style: z-index, background fill, and the height / overlay values as CSS variables
    // (the stylesheet scales them responsively per breakpoint).
    $inline_style =
        'z-index: ' . intval($z_index) . '; ' .
        'background-color: ' . $background_fill . ' !important; ' .
        '--webhd-height: ' . absint($height) . 'px; ' .
        '--webhd-height-mobile: ' . absint($height_mobile) . 'px; ' .
        '--webhd-pull: ' . absint($overlay_pull) . 'px; ' .
        '--webhd-pull-mobile: ' . absint($overlay_pull_mobile) . 'px; ' .
        '--webhd-offset: ' . intval($offset) . 'px; ' .
        '--webhd-offset-mobile: ' . intval($offset_mobile) . 'px;';

    // Start header output
    echo '<div id="webhd-holiday-header" class="' . esc_attr(implode(' ', $header_classes)) . '" style="' . esc_attr($inline_style) . '">';

    // 1. Decoration Layer (Repeating Image) - Linked to motion setting
    echo '<div class="webhd-decoration-layer webhd-motion-' . esc_attr(sanitize_html_class($motion)) . '" style="background-image: url(' . esc_url($image_url) . ');"></div>';

    // 2. Lights Layer (CSS-only Bulbs on top)
    if ('no-lights' !== $light_option) {
        echo '<div class="' . esc_attr(implode(' ', $light_classes)) . '">';
        for ($i = 0; $i < $num_lights; $i++) {
            if ('blinking' === $light_state) {
                // Slight, staggered delay on each light for the blinking effect
                echo '<span class="webhd-light-bulb" style="animation-delay: ' . esc_attr($i * 0.15) . 's;"></span>';
            } else {
                echo '<span class="webhd-light-bulb"></span>';
            }
        }
        echo '</div>'; // .webhd-lights-layer
    }

    echo '</div>'; // #webhd-holiday-header
}
// FORCED PLACEMENT: Use the wp_head hook to ensure the HTML loads before all content.
add_action('wp_head', 'webhd_render_header');
