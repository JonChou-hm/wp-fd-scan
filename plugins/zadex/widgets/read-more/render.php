<?php
/**
 * Read-more widget: an invisible boundary marker. Frontend::render_post truncates the document here on
 * non-singular contexts and appends the link; on singular pages only the empty marker is rendered.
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

$renderer->read_more_at = (string) ($element['id'] ?? '');
$renderer->read_more_text = trim((string) ($settings['text'] ?? ''));
echo wp_kses('<div ' . $attrs . '></div>' . "\n", \Zadex\Frontend\Kses::allowed_html());
