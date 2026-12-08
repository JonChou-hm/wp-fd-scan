<?php
/**
 * Alert widget.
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

$types = ['info', 'success', 'warning', 'danger'];
$zx_type = in_array($settings['type'] ?? 'info', $types, true) ? $settings['type'] : 'info';
$attrs = preg_replace('/class="/', 'class="zx-alert--' . esc_attr($zx_type) . ' ', $attrs, 1);
$zx_title = (string) ($settings['title'] ?? '');
$description = wp_kses_post((string) ($settings['description'] ?? ''));
$dismiss = !isset($settings['dismiss']) || !empty($settings['dismiss']);

$zx_html = '<div ' . $attrs . ' role="alert"><div class="zx-alert__body">'
    . ($zx_title !== '' ? '<span class="zx-alert__title">' . esc_html($zx_title) . '</span>' : '')
    . ($description !== '' ? '<p class="zx-alert__description">' . $description . '</p>' : '')
    . '</div>'
    . ($dismiss ? '<button type="button" class="zx-alert__dismiss has-text-color has-background" aria-label="' . esc_attr__('Dismiss this alert', 'zadex') . '"><span aria-hidden="true">&times;</span></button>' : '')
    . "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
