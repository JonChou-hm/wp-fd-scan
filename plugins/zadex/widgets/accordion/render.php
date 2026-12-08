<?php
/**
 * Accordion widget (also included by widgets/toggle/render.php). Children are `accordion-item` elements;
 * this template tells each one whether it starts open and exposes the runtime options as data attributes.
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

$is_toggle = (string) ($element['type'] ?? 'accordion') === 'toggle';
$multiple = $is_toggle || !empty($settings['multiple']);
$duration = max(0, (int) ($settings['duration'] ?? 300));
$default_open = $is_toggle ? 0 : max(0, (int) ($settings['default_open'] ?? 1));

$index = 0;
foreach ($element['children'] ?? [] as $k => $child) {
    if (!is_array($child) || !empty($child['hidden']) || ($child['type'] ?? '') !== 'accordion-item') {
        continue;
    }
    $index++;
    $element['children'][$k]['_zx_open'] = $index === $default_open;
}

$zx_html = '<div ' . $attrs . ' data-zx-multiple="' . ($multiple ? 'true' : 'false') . '" data-zx-duration="' . esc_attr((string) (int) $duration) . '">'
    . $renderer->render_children($element) . "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
