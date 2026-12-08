<?php
/**
 * Loop grid (server rendered, T118): the posts of the query, each rendered with a loop-item template in its own
 * context (Zadex\Loop\LoopRenderer). frontend.ts adds AJAX pagination, load more, infinite scroll and the
 * Taxonomy filter re-render through GET zadex/v1/loop/{postId}/{elementId}.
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

$loop = \Zadex\Loop\LoopRenderer::for_widget($renderer, $element, $settings);
$classes = [];
if (!empty($settings['masonry'])) {
    $classes[] = 'zx-loop-grid--masonry';
} elseif (!empty($settings['equal_height'])) {
    $classes[] = 'zx-loop-grid--equal';
}
if ($classes) {
    $attrs = preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1);
}
if ($loop['config']) {
    $attrs .= ' data-zx-loop="' . esc_attr((string) wp_json_encode($loop['config'])) . '"';
}

$zx_html = '<div ' . $attrs . '>';
if ($loop['notice'] !== '') {
    $zx_html .= '<div class="zx-loop__notice">' . esc_html($loop['notice']) . '</div>';
} elseif ($loop['ready']) {
    $zx_html .= '<div class="zx-loop__items zx-loop-grid__items">' . $loop['items'] . '</div>' . $loop['empty'] . $loop['pagination'];
}
$zx_html .= '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
