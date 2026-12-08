<?php
/**
 * Tab panel (child of the tabs widget). The parent sets `$element['_zx_active']`; standalone tabs are visible.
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

$is_active = !array_key_exists('_zx_active', $element) || !empty($element['_zx_active']);
if ($is_active) {
    $attrs = preg_replace('/class="/', 'class="is-active ', $attrs, 1);
}
$zx_id = (string) ($element['id'] ?? '');
if (empty($settings['_css_id'])) {
    $attrs .= ' id="zx-tab-' . esc_attr($zx_id) . '"';
}
echo wp_kses(
    '<div ' . $attrs . ' role="tabpanel" aria-labelledby="zx-tab-title-' . esc_attr($zx_id) . '">' . $renderer->render_children($element) . '</div>',
    \Zadex\Frontend\Kses::allowed_html()
);
