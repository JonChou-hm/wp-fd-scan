<?php
/**
 * Post title of the current post (Renderer::context(); a template in the editor stands for its preview post).
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().

use Zadex\Theme\Widgets\ThemeData;

$zx_post = ThemeData::post($renderer);
$zx_tag = ThemeData::tag($settings['tag'] ?? 'h1', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'], 'h1');
if (!$zx_post) {
    if (ThemeData::is_preview()) {
        echo wp_kses('<' . $zx_tag . ' ' . $attrs . '>' . esc_html__('Post title', 'zadex') . '</' . $zx_tag . '>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$zx_title = wp_kses_post((string) get_the_title($zx_post));
if (!empty($settings['link'])) {
    $zx_title = '<a href="' . esc_url((string) get_permalink($zx_post)) . '">' . $zx_title . '</a>';
}
$zx_html = '<' . $zx_tag . ' ' . $attrs . '>' . $zx_title . '</' . $zx_tag . '>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
