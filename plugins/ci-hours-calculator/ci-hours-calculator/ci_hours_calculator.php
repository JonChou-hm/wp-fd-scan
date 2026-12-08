<?php
/*
Plugin Name: CI Hours Calculator
Plugin URI: https://www.calculator.io/hours-calculator/
Description: Hours calculator: enter a start and end time to get the hours between them in hours and minutes, decimal hours, and total minutes.
Requires at least: 5.0
Requires PHP: 7.4
Version: 1.1.1
Author: www.calculator.io / Hours Calculator
Author URI: https://www.calculator.io/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: ci-hours-calculator
*/

if (!defined('ABSPATH')) exit;

if (!function_exists('add_shortcode')) return "No direct call for Hours Calculator by www.calculator.io";

/**
 * Registers the stylesheet and script that live on the WordPress page itself. They are only
 * enqueued from the shortcode callback, so pages without the calculator load nothing extra.
 */
function ci_hours_calculator_register_assets() {
    wp_register_style('ci-hours-calculator-embed', plugins_url('assets/css/ci-embed.css', __FILE__), array(), '1.1.1');
    wp_register_script('ci-hours-calculator-embed', plugins_url('assets/js/ci-embed.js', __FILE__), array(), '1.1.1', true);
}
add_action('wp_enqueue_scripts', 'ci_hours_calculator_register_assets');

/**
 * Shortcode [ci_hours_calculator]
 *
 * Attributes (all optional):
 *   title     1|0                      Show the calculator heading (default 1).
 *   theme     light|dark|auto          Color theme (default light; auto follows the visitor's OS).
 *   accent    #rrggbb                  Accent color of buttons and highlights.
 *   max_width e.g. 720px, 80%, 40rem   Maximum width of the calculator.
 */
function ci_hours_calculator_shortcode($atts = array()) {
    static $widths = array();

    $atts = shortcode_atts(array(
        'title'     => '1',
        'theme'     => 'light',
        'accent'    => '',
        'max_width' => '',
    ), $atts, 'ci_hours_calculator');

    $show_title = !in_array(strtolower(trim((string) $atts['title'])), array('0', 'false', 'no', 'off'), true);

    $theme = strtolower(trim((string) $atts['theme']));
    if (!in_array($theme, array('light', 'dark', 'auto'), true)) {
        $theme = 'light';
    }

    // sanitize_hex_color() wants the leading '#'; accept the value without it as well.
    $accent = sanitize_hex_color((string) $atts['accent']);
    if (!$accent) {
        $accent = sanitize_hex_color('#' . ltrim(trim((string) $atts['accent']), '#'));
    }

    $max_width = strtolower(trim((string) $atts['max_width']));
    if (!preg_match('/^\d{1,5}(\.\d{1,2})?(px|%|rem)$/', $max_width)) {
        $max_width = '';
    }

    $style = 'ci-hours-calculator-embed';
    if (!wp_style_is($style, 'registered')) {
        ci_hours_calculator_register_assets();
    }
    wp_enqueue_style($style);
    wp_enqueue_script($style);

    $wrapper_class = 'ci-calc';
    if ($max_width !== '') {
        // Two classes in the selector: block themes' own layout rules set a max-width on content children.
        $class = 'ci-calc--w' . substr(md5($max_width), 0, 8);
        if (!isset($widths[$class])) {
            $widths[$class] = true;
            wp_add_inline_style($style, '.ci-calc.' . $class . ' { max-width: ' . $max_width . '; margin-left: auto; margin-right: auto; }');
        }
        $wrapper_class .= ' ' . $class;
    }

    $query = array('v' => '1.1.1');
    if ($theme !== 'light') {
        $query['theme'] = $theme;
    }
    if ($accent) {
        $query['accent'] = ltrim($accent, '#');
    }
    $src = add_query_arg($query, plugins_url('index.html', __FILE__));

    $name = 'Hours Calculator';
    $html = '<div class="' . esc_attr($wrapper_class) . '">';
    if ($show_title) {
        $html .= '<h2 class="ci-calc__title"><img class="ci-calc__icon" src="' . esc_url(plugins_url('assets/images/icon-96.png', __FILE__)) . '" width="48" height="48" alt="">' . esc_html($name) . '</h2>';
    }
    $html .= '<iframe class="ci-calc__frame" src="' . esc_url($src) . '" title="' . esc_attr($name) . '" loading="lazy"></iframe>';
    $html .= '</div>';

    return $html;
}


add_shortcode( 'ci_hours_calculator', 'ci_hours_calculator_shortcode' );