<?php
/*
Plugin Name: To8Slider Lite
Description: Simple image/video slider with shortcode and transition options and speed.
Version: 1.1.1
Author: to8gal
Text Domain: to8slider-lite
License: GPLv2 or later
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// Register Custom Post Type for sliders
function proslider_register_cpt() {
    register_post_type('proslider', [
        'label' => 'Sliders',
        'public' => false,
        'show_ui' => true,
        'supports' => ['title'],
    ]);
}
add_action('init', 'proslider_register_cpt');

// Enqueue front-end scripts/styles
function proslider_enqueue_scripts() {
    wp_enqueue_style('proslider-css', plugins_url('/assets/css/slider.css', __FILE__));
    wp_enqueue_script('proslider-js', plugins_url('/assets/js/slider.js', __FILE__), ['jquery'], null, true);
}
add_action('wp_enqueue_scripts', 'proslider_enqueue_scripts');

// Enqueue admin scripts for Media Library
function proslider_enqueue_admin_scripts($hook) {
    global $post;
    if (($hook === 'post-new.php' || $hook === 'post.php') && isset($post->post_type) && $post->post_type === 'proslider') {
        wp_enqueue_media();
        wp_enqueue_script('proslider-admin-js', plugins_url('admin/js/admin.js', __FILE__), ['jquery'], null, true);
    }
}
add_action('admin_enqueue_scripts', 'proslider_enqueue_admin_scripts');

// Include admin page
require_once plugin_dir_path(__FILE__) . 'admin/admin-page.php';

// Shortcode [proslider id="123"]
function proslider_shortcode($atts) {
    $atts = shortcode_atts(['id' => 0], $atts, 'proslider');
    $id = intval($atts['id']);
    if (!$id) return '';

    $slides = get_post_meta($id, 'proslider_slides', true);
    if (empty($slides)) return '';

    $settings = get_post_meta($id, 'proslider_settings', true);
    $effect   = isset($settings['effect']) ? $settings['effect'] : 'fade';
    $speed    = isset($settings['speed']) ? intval($settings['speed']) : 4000;
    $autoplay = isset($settings['autoplay']) ? boolval($settings['autoplay']) : true;
    $controls = isset($settings['controls']) ? boolval($settings['controls']) : false;

    // Slider container with data attributes for JS
    $html = '<div class="proslider-container" data-effect="'.esc_attr($effect).'" data-speed="'.esc_attr($speed).'" data-autoplay="'.($autoplay ? '1' : '0').'">';

    // Slides
    foreach ($slides as $slide) {
    $html .= '<div class="proslider-slide">';

    // Media
    if (!empty($slide['id'])) {
        $url = wp_get_attachment_url($slide['id']);
    } else { $url = ''; }

    if ($slide['type'] === 'video' && $url) {
        $html .= '<video src="'.esc_url($url).'" autoplay muted loop></video>';
    } elseif ($url) {
        $html .= '<img src="'.esc_url($url).'" alt="">';
    }

    // Content overlay
    //$html .= '<div class="proslider-content">';
    //if (!empty($slide['title'])) $html .= '<h2 class="proslider-title">'.esc_html($slide['title']).'</h2>';
    //if (!empty($slide['description'])) $html .= '<p class="proslider-description">'.esc_html($slide['description']).'</p>';
    //if (!empty($slide['cta_text']) && !empty($slide['cta_url'])) {
    //    $html .= '<a class="proslider-cta" href="'.esc_url($slide['cta_url']).'">'.esc_html($slide['cta_text']).'</a>';
    //}
    //$html .= '</div>'; // .proslider-content

    $html .= '</div>'; // .proslider-slide
}
    $plugin_url = plugin_dir_url(__FILE__);
    $prev_icon = $plugin_url . 'assets/icons/chevron-left.svg';
    $next_icon = $plugin_url . 'assets/icons/chevron-right.svg';

    // Navigation controls (if enabled)
    if ($controls) {
    $html .= '
    <div class="proslider-nav">
        <button class="proslider-prev" aria-label="Previous slide">'
            . file_get_contents(__DIR__ . '/assets/icons/chevron-left.svg') .
        '</button>
        <button class="proslider-next" aria-label="Next slide">'
            . file_get_contents(__DIR__ . '/assets/icons/chevron-right.svg') .
        '</button>
    </div>';
    }


    $html .= '</div>';

    return $html;
}

add_shortcode('proslider', 'proslider_shortcode');

// Add Shortcode column to CPT list
function proslider_add_shortcode_column($columns) {
    $columns['proslider_shortcode'] = 'Shortcode';
    return $columns;
}
add_filter('manage_proslider_posts_columns', 'proslider_add_shortcode_column');

function proslider_show_shortcode_column($column, $post_id) {
    if ($column === 'proslider_shortcode') {
        $shortcode = '[proslider id=\'' . intval($post_id) . '\']';
        echo '<input type="text" readonly value="' . esc_attr($shortcode) . '" style="width:150px;" onclick="this.select();">';
    }
}

add_action('manage_proslider_posts_custom_column', 'proslider_show_shortcode_column', 10, 2);


