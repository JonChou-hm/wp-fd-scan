<?php
// Settings: built-in shape packs, defaults, sanitizing, and turning settings into animation options

if (!defined('ABSPATH')) {
    exit;
}

// Built-in shape packs. Each shape is a list of SVG path layers drawn on a 24×24 grid
function falling_shapes_packs() {
    $snowflake = 'M12 12L12 2M14.47 3.53L12 6L9.53 3.53M12 12L20.66 7M20.58 9.91L17.2 9L18.11 5.62M12 12L20.66 17M18.11 18.38L17.2 15L20.58 14.09M12 12L12 22M9.53 20.47L12 18L14.47 20.47M12 12L3.34 17M3.42 14.09L6.8 15L5.89 18.38M12 12L3.34 7M5.89 5.62L6.8 9L3.42 9.91';
    $snow_dot = 'M8 12A4 4 0 1 1 16 12A4 4 0 1 1 8 12Z';
    $heart = 'M12 21C12 21 3 14.5 3 8.5C3 5.5 5.2 3.5 7.8 3.5C9.6 3.5 11.1 4.5 12 6C12.9 4.5 14.4 3.5 16.2 3.5C18.8 3.5 21 5.5 21 8.5C21 14.5 12 21 12 21Z';
    $star = 'M12 2L14.47 8.6L21.51 8.91L15.99 13.3L17.88 20.09L12 16.2L6.12 20.09L8 13.3L2.49 8.91L9.53 8.6Z';
    $leaf = 'M12 2C17 6 20 11.5 17 17C15.6 19.6 13.6 20.8 12 22C10.4 20.8 8.4 19.6 7 17C4 11.5 7 6 12 2Z';
    $leaf_vein = 'M12 5V21M12 10L15 7.5M12 14L8.8 11.2M12 17.5L15.2 14.6';

    // Seven colors over three confetti shapes gives 21 different pieces
    $confetti_colors = ['#f43f5e', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#facc15'];
    $confetti_shapes = [
        ['d' => 'M8 3H16V21H8Z'],
        ['d' => 'M5 12A7 7 0 1 1 19 12A7 7 0 1 1 5 12Z'],
        ['d' => 'M3 15Q7.5 5 12 12T21 9', 'width' => 3.5],
    ];
    $confetti = [];
    for ($i = 0; $i < 21; $i++) {
        $piece = $confetti_shapes[$i % 3];
        $color = $confetti_colors[$i % 7];
        $confetti[] = [isset($piece['width']) ? ['d' => $piece['d'], 'stroke' => $color, 'width' => $piece['width']] : ['d' => $piece['d'], 'fill' => $color]];
    }

    $packs = [
        'snowflakes' => [
            'label' => __('Snowflakes', 'falling-shapes'),
            'shapes' => [
                [['d' => $snowflake, 'stroke' => '#ffffff', 'width' => 1.6]],
                [['d' => $snowflake, 'stroke' => '#e0f2fe', 'width' => 1.3]],
                [['d' => $snow_dot, 'fill' => '#ffffff']],
            ],
            // A soft glow keeps white snow visible on light pages
            'shadow' => 'rgba(30, 64, 110, 0.55)',
        ],
        'hearts' => [
            'label' => __('Hearts', 'falling-shapes'),
            'shapes' => array_map(function ($color) use ($heart) {
                return [['d' => $heart, 'fill' => $color]];
            }, ['#e11d48', '#f43f5e', '#fb7185', '#be123c']),
        ],
        'confetti' => [
            'label' => __('Confetti', 'falling-shapes'),
            'shapes' => $confetti,
            'flip' => true,
        ],
        'leaves' => [
            'label' => __('Leaves', 'falling-shapes'),
            'shapes' => array_map(function ($color) use ($leaf, $leaf_vein) {
                return [['d' => $leaf, 'fill' => $color], ['d' => $leaf_vein, 'stroke' => 'rgba(0, 0, 0, 0.3)', 'width' => 1]];
            }, ['#e8590c', '#c92a2a', '#f08c00', '#a0522d']),
            'flip' => true,
        ],
        'stars' => [
            'label' => __('Stars', 'falling-shapes'),
            'shapes' => array_map(function ($color) use ($star) {
                return [['d' => $star, 'fill' => $color]];
            }, ['#fbbf24', '#fde68a', '#f59e0b']),
            'twinkle' => true,
        ],
    ];

    return apply_filters('falling_shapes_packs', $packs);
}

// Everything that can fall: the packs, the site's own images, and anything add-ons register
function falling_shapes_sources() {
    $sources = [];
    foreach (falling_shapes_packs() as $key => $pack) {
        $sources[$key] = $pack['label'];
    }
    $sources['images'] = __('My images', 'falling-shapes');

    return apply_filters('falling_shapes_sources', $sources);
}

function falling_shapes_densities() {
    return apply_filters('falling_shapes_densities', [
        'light' => __('Light', 'falling-shapes'),
        'medium' => __('Medium', 'falling-shapes'),
        'heavy' => __('Heavy', 'falling-shapes'),
    ]);
}

// Settings for one effect: the main effect here, and each scene in Pro
function falling_shapes_effect_defaults() {
    return apply_filters('falling_shapes_effect_defaults', [
        'source' => 'snowflakes',
        'images' => [],
        'density' => 'medium',
    ]);
}

// Site-wide settings, plus the main effect
function falling_shapes_defaults() {
    return array_merge(falling_shapes_effect_defaults(), [
        'enabled' => 1,
        'hide_on_mobile' => 0,
    ]);
}

function falling_shapes_get_settings() {
    return array_merge(falling_shapes_defaults(), (array) get_option('falling_shapes_settings', []));
}

// 1.x kept only a list of images in its own option; 2.0 keeps every setting together
function falling_shapes_maybe_upgrade() {
    if (get_option('falling_shapes_settings') !== false) {
        return;
    }

    $settings = falling_shapes_defaults();
    $images = falling_shapes_sanitize_image_list(get_option('falling_shapes_images', []));
    if ($images) {
        $settings['source'] = 'images';
        $settings['images'] = $images;
        $settings['density'] = 'heavy'; // 1.x always used the heaviest rate
    }
    add_option('falling_shapes_settings', $settings);
}
add_action('init', 'falling_shapes_maybe_upgrade');

// Sanitization callback for the settings page
function falling_shapes_sanitize_settings($input) {
    $input = is_array($input) ? $input : [];

    // Start from what's saved, so settings this form doesn't show (Pro's, while Pro is inactive) are kept
    $settings = array_merge((array) get_option('falling_shapes_settings', []), falling_shapes_sanitize_effect($input), [
        'enabled' => empty($input['enabled']) ? 0 : 1,
        'hide_on_mobile' => empty($input['hide_on_mobile']) ? 0 : 1,
    ]);

    return apply_filters('falling_shapes_sanitize_settings', $settings, $input);
}

// Sanitize one effect's fields; add-ons sanitize their own fields through the filter
function falling_shapes_sanitize_effect($input) {
    $input = is_array($input) ? $input : [];
    $defaults = falling_shapes_effect_defaults();

    $clean = [
        'source' => isset($input['source']) && array_key_exists($input['source'], falling_shapes_sources()) ? $input['source'] : $defaults['source'],
        'images' => falling_shapes_sanitize_image_list($input['images'] ?? []),
        'density' => isset($input['density']) && array_key_exists($input['density'], falling_shapes_densities()) ? $input['density'] : $defaults['density'],
    ];

    return apply_filters('falling_shapes_sanitize_effect', $clean, $input);
}

// Images are stored as attachment IDs; URLs saved by 1.4 and earlier are converted where possible
function falling_shapes_sanitize_image_list($images) {
    if (!is_array($images)) {
        return [];
    }

    $clean = [];
    foreach ($images as $image) {
        if (is_numeric($image)) {
            $id = absint($image);
            if ($id && wp_attachment_is_image($id)) {
                $clean[] = $id;
            }
        } elseif (is_string($image)) {
            $url = esc_url_raw($image);
            $id = attachment_url_to_postid($url);
            if ($id) {
                $clean[] = $id;
            } elseif ($url) {
                $clean[] = $url; // Image from outside the Media Library
            }
        }
    }
    return $clean;
}

function falling_shapes_image_urls($images) {
    $urls = [];
    foreach ((array) $images as $image) {
        if (is_numeric($image)) {
            // Shapes are small, so a resized copy is plenty; GIFs keep full size so animated ones keep animating
            $size = get_post_mime_type((int) $image) === 'image/gif' ? 'full' : 'medium';
            $url = wp_get_attachment_image_url((int) $image, $size);
        } else {
            $url = $image;
        }

        if ($url) {
            $urls[] = $url;
        }
    }
    return $urls;
}

// Turn one effect's settings into the options the animation script reads
function falling_shapes_effect_config($effect) {
    $effect = array_merge(falling_shapes_effect_defaults(), (array) $effect);
    if (!array_key_exists($effect['source'], falling_shapes_sources())) {
        $effect['source'] = falling_shapes_effect_defaults()['source']; // e.g. a Pro-only source after Pro is deactivated
    }

    $rates = ['light' => 4, 'medium' => 10, 'heavy' => 20];
    $config = [
        'shapes' => [],
        'count' => $rates[$effect['density']] ?? 10,
        'maxShapes' => 150,
        'speed' => 4000,
        'direction' => 'down',
        'sizeMin' => 12,
        'sizeMax' => 28,
        'opacityMin' => 0.6,
        'opacityMax' => 1,
        'rotationSpeed' => 90,
        'sway' => 40,
        'flip' => false,
        'twinkle' => false,
        'shadow' => '',
    ];

    $packs = falling_shapes_packs();
    if ($effect['source'] === 'images') {
        foreach (falling_shapes_image_urls($effect['images']) as $url) {
            $config['shapes'][] = ['type' => 'image', 'src' => $url];
        }
    } elseif (isset($packs[$effect['source']])) {
        $pack = $packs[$effect['source']];
        foreach ($pack['shapes'] as $layers) {
            $config['shapes'][] = ['type' => 'path', 'layers' => $layers];
        }
        $config['flip'] = !empty($pack['flip']);
        $config['twinkle'] = !empty($pack['twinkle']);
        $config['shadow'] = $pack['shadow'] ?? '';
    }

    return apply_filters('falling_shapes_effect_config', $config, $effect);
}
