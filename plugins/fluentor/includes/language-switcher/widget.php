<?php

/**
 * Language switcher shortcode and Elementor widget integration.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Language Switcher — Elementor widget, placeholders, assets, output buffering
 *
 * @package Fluentor
 */


/**
 * Parse one HTML-widget placeholder attribute string.
 *
 * @param string $attribute_string Raw placeholder attribute string.
 * @return array
 */
function fluentor_parse_language_switcher_placeholder_attributes($attribute_string)
{
    $attribute_string = trim((string) $attribute_string);
    if ($attribute_string === '') {
        return [];
    }

    $attributes = shortcode_parse_atts($attribute_string);

    return is_array($attributes) ? $attributes : [];
}

/**
 * Replace HTML-widget language-switcher placeholders with rendered markup.
 *
 * Supported format:
 * {{fluentor_language_switcher}}
 * {{fluentor_language_switcher show_names="0" class="smk-lang"}}
 *
 * @param string $content Widget HTML content.
 * @return string
 */
function fluentor_replace_language_switcher_placeholders($content)
{
    $content = (string) $content;
    if ($content === '' || strpos($content, 'fluentor_language_switcher') === false) {
        return $content;
    }

    return preg_replace_callback(
        '/\{\{\s*fluentor_language_switcher\b([^}]*)\}\}/',
        static function ($matches) {
            $attributes = [];

            if (!empty($matches[1])) {
                $attributes = fluentor_parse_language_switcher_placeholder_attributes($matches[1]);
            }

            return fluentor_render_language_switcher($attributes);
        },
        $content
    );
}

/**
 * Render language-switcher placeholders inside Elementor HTML widgets.
 *
 * @param string $widget_content Widget HTML output.
 * @param mixed  $widget         Elementor widget instance.
 * @return string
 */
function fluentor_render_language_switcher_html_widget_placeholders($widget_content, $widget)
{
    return $widget_content;
}
add_filter('elementor/widget/render_content', 'fluentor_render_language_switcher_html_widget_placeholders', 10, 2);

/**
 * Replace language-switcher placeholders in broader content render paths.
 *
 * Covers Elementor frontend content, normal post content, and text widgets
 * when the HTML-widget-specific hook is bypassed.
 *
 * @param string $content Rendered content.
 * @return string
 */
function fluentor_render_language_switcher_content_placeholders($content)
{
    return $content;
}
add_filter('elementor/frontend/the_content', 'fluentor_render_language_switcher_content_placeholders', 10);
add_filter('the_content', 'fluentor_render_language_switcher_content_placeholders', 10);
add_filter('widget_text', 'fluentor_render_language_switcher_content_placeholders', 10);

/**
 * Return whether frontend output buffering can safely replace placeholders.
 *
 * @return bool
 */
function fluentor_should_buffer_language_switcher_output()
{
    if (is_admin()) {
        return false;
    }

    if ((function_exists('wp_doing_ajax') && wp_doing_ajax()) || (function_exists('wp_is_json_request') && wp_is_json_request())) {
        return false;
    }

    if ((defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_robots() || is_trackback()) {
        return false;
    }

    // Nothing to switch on a single-language site, so buffering can't help.
    if (function_exists('fluentor_get_languages') && count(fluentor_get_languages()) < 2) {
        return false;
    }

    return true;
}

/**
 * Start a frontend output buffer so placeholders work in custom theme/header HTML.
 *
 * @return void
 */
function fluentor_start_language_switcher_output_buffer()
{
    if (!apply_filters('fluentor_language_switcher_output_buffer_enabled', true)) {
        return;
    }

    if (!fluentor_should_buffer_language_switcher_output()) {
        return;
    }

    ob_start('fluentor_replace_language_switcher_placeholders');
}
add_action('template_redirect', 'fluentor_start_language_switcher_output_buffer', 999);

/**
 * Explicitly close the language-switcher output buffer at shutdown.
 *
 * The buffer is opened on template_redirect and must be flushed explicitly so
 * the placeholder-replacement callback runs and the buffer is never left open
 * on the shared output-buffer stack. Only our own buffer is closed (identified
 * by its callback name), so buffers opened by other components are left alone.
 *
 * @return void
 */
function fluentor_close_language_switcher_output_buffer()
{
    if (!function_exists('ob_get_status')) {
        return;
    }

    $status = ob_get_status();
    if (is_array($status) && isset($status['name']) && $status['name'] === 'fluentor_replace_language_switcher_placeholders') {
        ob_end_flush();
    }
}
add_action('shutdown', 'fluentor_close_language_switcher_output_buffer', 1);

/**
 * Register frontend switcher styles.
 *
 * @return void
 */
function fluentor_register_language_switcher_frontend_assets()
{
    $frontend_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/frontend.css';
    $frontend_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/frontend.js';

    wp_register_style(
        'fluentor-language-switcher-style',
        FLUENTOR_PLUGIN_URL . 'assets/css/frontend.css',
        [],
        file_exists($frontend_css_path) ? (string) filemtime($frontend_css_path) : FLUENTOR_VERSION
    );

    wp_register_script(
        'fluentor-language-switcher-script',
        FLUENTOR_PLUGIN_URL . 'assets/js/frontend.js',
        [],
        file_exists($frontend_js_path) ? (string) filemtime($frontend_js_path) : FLUENTOR_VERSION,
        true
    );
}
add_action('wp_enqueue_scripts', 'fluentor_register_language_switcher_frontend_assets', 1);
add_action('elementor/frontend/after_register_styles', 'fluentor_register_language_switcher_frontend_assets');
add_action('elementor/frontend/after_register_scripts', 'fluentor_register_language_switcher_frontend_assets');

/**
 * Lazily enqueue frontend switcher assets only when a switcher rendered on-page.
 *
 * Runs late (wp_footer) so CSS/JS only load on pages that actually output a
 * language switcher through the render path. Switchers rendered via the
 * output-buffer placeholder path ({{fluentor_language_switcher}} replaced in
 * raw HTML at shutdown) are intentionally not covered here and must enqueue
 * their own assets if needed.
 *
 * @return void
 */
function fluentor_enqueue_language_switcher_frontend_assets()
{
    if (empty($GLOBALS['fluentor_language_switcher_rendered'])) {
        return;
    }

    fluentor_register_language_switcher_frontend_assets();
    wp_enqueue_style('fluentor-language-switcher-style');
    wp_enqueue_script('fluentor-language-switcher-script');

    // The normal style/footer passes may already have run before the assets
    // were enqueued, so print them now if they haven't been printed yet.
    if (!in_array('fluentor-language-switcher-style', wp_styles()->done, true)) {
        wp_print_styles('fluentor-language-switcher-style');
    }

    if (!in_array('fluentor-language-switcher-script', wp_scripts()->done, true)) {
        wp_print_footer_scripts();
    }
}
add_action('wp_footer', 'fluentor_enqueue_language_switcher_frontend_assets', 20);

/**
 * Register the Elementor language switcher widget.
 *
 * @param mixed $widgets_manager Elementor widgets manager.
 * @return void
 */
function fluentor_register_elementor_language_switcher_widget($widgets_manager)
{
    static $registered = false;

    if ($registered) {
        return;
    }

    if (!class_exists('\Elementor\Widget_Base')) {
        return;
    }

    if (!class_exists('FLUENTOR_Elementor_Language_Switcher_Widget')) {
        require_once __DIR__ . '/widget-elementor.php';
    }

    if (is_object($widgets_manager) && method_exists($widgets_manager, 'register')) {
        $widgets_manager->register(new FLUENTOR_Elementor_Language_Switcher_Widget());
        $registered = true;
    }
}
add_action('elementor/widgets/register', 'fluentor_register_elementor_language_switcher_widget');

/**
 * Backward-compatible Elementor widget registration hook.
 *
 * @return void
 */
function fluentor_register_elementor_language_switcher_widget_legacy()
{
    if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->widgets_manager)) {
        fluentor_register_elementor_language_switcher_widget(\Elementor\Plugin::$instance->widgets_manager);
    }
}
add_action('elementor/widgets/widgets_registered', 'fluentor_register_elementor_language_switcher_widget_legacy');
