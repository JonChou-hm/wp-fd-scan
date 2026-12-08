<?php
/**
 * Sidebar widget (server rendered): outputs a registered widget area.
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

$sidebar = sanitize_key((string) ($settings['sidebar'] ?? ''));
$attrs .= $sidebar !== '' ? ' data-zx-sidebar="' . esc_attr($sidebar) . '"' : '';
$inner = '';
if ($sidebar !== '' && function_exists('is_active_sidebar') && function_exists('dynamic_sidebar') && is_active_sidebar($sidebar)) {
    // Widget area HTML is printed the way WordPress prints it (Kses::protect, restored at the output boundary).
    ob_start();
    dynamic_sidebar($sidebar);
    $inner = \Zadex\Frontend\Kses::protect((string) ob_get_clean());
} elseif (defined('REST_REQUEST') && REST_REQUEST) {
    $inner = '<span class="zx-sidebar__empty">' . ($sidebar === '' ? esc_html__('Select a widget area.', 'zadex') : esc_html__('This widget area is empty or not registered.', 'zadex')) . '</span>';
}
echo wp_kses('<div ' . $attrs . '>' . $inner . '</div>', \Zadex\Frontend\Kses::allowed_html());
