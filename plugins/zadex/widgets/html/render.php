<?php
/**
 * HTML widget: custom markup, limited to the tags and attributes allowed in post content. The value is
 * sanitized with wp_kses_post() on save (Documents\Sanitizer) and again on output, so script and style elements,
 * event-handler attributes and javascript: URLs are never printed.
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

$html = is_scalar($settings['html'] ?? null) ? wp_kses_post((string) $settings['html']) : '';

$zx_html = '<div ' . $attrs . '>' . $html . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
