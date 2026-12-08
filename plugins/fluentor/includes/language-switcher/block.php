<?php

/**
 * Language switcher — block (for block themes and the block editor)
 *
 * A server-rendered "Fluentor Language Switcher" block that wraps
 * fluentor_render_language_switcher(), so block-theme users can drop the
 * switcher into a header or footer template part in the Site Editor. The
 * shortcode and the Elementor widget keep working unchanged.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register the language switcher block.
 *
 * @return void
 */
function fluentor_register_language_switcher_block()
{
    if (!function_exists('register_block_type')) {
        return;
    }

    $script_path = FLUENTOR_PLUGIN_DIR . 'assets/js/language-switcher-block.js';
    wp_register_script(
        'fluentor-language-switcher-block',
        FLUENTOR_PLUGIN_URL . 'assets/js/language-switcher-block.js',
        ['wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n'],
        file_exists($script_path) ? (string) filemtime($script_path) : FLUENTOR_VERSION,
        true
    );
    if (function_exists('wp_set_script_translations')) {
        wp_set_script_translations('fluentor-language-switcher-block', 'fluentor', FLUENTOR_PLUGIN_DIR . 'languages');
    }

    register_block_type('fluentor/language-switcher', [
        'api_version' => 3,
        'title' => __('Language Switcher', 'fluentor'),
        'description' => __('Links to this page in every language, from Fluentor.', 'fluentor'),
        'category' => 'widgets',
        'icon' => 'translation',
        'keywords' => ['language', 'multilingual', 'translation', 'fluentor'],
        'editor_script' => 'fluentor-language-switcher-block',
        'render_callback' => 'fluentor_render_language_switcher_block',
        'attributes' => [
            'showFlags' => ['type' => 'boolean', 'default' => true],
            'showNames' => ['type' => 'boolean', 'default' => true],
            'hideCurrent' => ['type' => 'boolean', 'default' => false],
            'layout' => ['type' => 'string', 'default' => 'inline', 'enum' => ['inline', 'stacked', 'dropdown']],
        ],
        'supports' => [
            'html' => false,
            'align' => ['left', 'center', 'right'],
            'spacing' => ['margin' => true, 'padding' => true],
            'typography' => ['fontSize' => true],
        ],
    ]);
}
add_action('init', 'fluentor_register_language_switcher_block');

/**
 * Render callback for the language switcher block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function fluentor_render_language_switcher_block($attributes)
{
    $attributes = is_array($attributes) ? $attributes : [];
    $layout = isset($attributes['layout']) ? (string) $attributes['layout'] : 'inline';

    $html = fluentor_render_language_switcher([
        'show_flags' => !empty($attributes['showFlags']) ? '1' : '0',
        'show_names' => !empty($attributes['showNames']) ? '1' : '0',
        'hide_current' => !empty($attributes['hideCurrent']) ? '1' : '0',
        'layout_mode' => in_array($layout, ['inline', 'stacked', 'dropdown'], true) ? $layout : 'inline',
    ]);

    if ($html === '') {
        return '';
    }

    $wrapper = function_exists('get_block_wrapper_attributes') ? get_block_wrapper_attributes(['class' => 'fluentor-language-switcher-block']) : 'class="fluentor-language-switcher-block"';

    return '<div ' . $wrapper . '>' . $html . '</div>';
}
