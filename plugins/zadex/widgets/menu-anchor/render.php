<?php
/**
 * Menu anchor widget: an empty, invisible target for in-page links.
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

$anchor = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($settings['anchor_id'] ?? '')) ?? '';
if ($anchor !== '') {
    // The anchor id wins over a CSS ID set in the Advanced tab.
    $attrs = trim((string) preg_replace('/(^|\s)id="[^"]*"/', '', $attrs)) . ' id="' . esc_attr($anchor) . '"';
}

$zx_html = '<div ' . $attrs . '></div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
