<?php
// Front end: load the animation script with the effects for this page

if (!defined('ABSPATH')) {
    exit;
}

// Registered everywhere, so the admin preview and Pro's add-on script can depend on it
function falling_shapes_register_assets() {
    wp_register_script('falling-shapes', FALLING_SHAPES_URL . 'falling-shapes.js', [], FALLING_SHAPES_VERSION, true);
}
add_action('init', 'falling_shapes_register_assets');

// Everything the script needs on this page. Pro adds scenes, page targeting and more through the filter
function falling_shapes_page_data($settings) {
    $effects = [];

    $main = falling_shapes_effect_config($settings);
    if (!isset($main['devices'])) {
        $main['devices'] = empty($settings['hide_on_mobile']) ? ['desktop', 'tablet', 'mobile'] : ['desktop', 'tablet'];
    }
    if ($main['shapes']) {
        $effects[] = $main;
    }

    return apply_filters('falling_shapes_page_data', ['effects' => $effects], $settings);
}

function falling_shapes_enqueue_frontend() {
    $settings = falling_shapes_get_settings();
    if (empty($settings['enabled'])) {
        return;
    }

    $data = falling_shapes_page_data($settings);
    wp_add_inline_script('falling-shapes', 'var fallingShapesData = ' . wp_json_encode($data) . ';', 'before');

    if (!empty($data['effects'])) {
        wp_enqueue_script('falling-shapes');
    }
}
add_action('wp_enqueue_scripts', 'falling_shapes_enqueue_frontend');
