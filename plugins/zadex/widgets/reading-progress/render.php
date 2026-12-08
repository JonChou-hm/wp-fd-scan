<?php
/**
 * Reading progress bar (T194): fixed to the top or bottom of the viewport, filled by frontend.ts from the scroll
 * position of the page or of the `target` element.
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

$position = ($settings['position'] ?? 'top') === 'bottom' ? 'bottom' : 'top';
$target = sanitize_text_field((string) ($settings['target'] ?? ''));
$label = trim((string) ($settings['label'] ?? ''));
$label = $label !== '' ? $label : __('Reading progress', 'zadex');
$attrs = \Zadex\Theme\Widgets\ThemeData::add_classes($attrs, ['zx-reading-progress--' . $position]);
$percent = !empty($settings['show_percent']) ? '<span class="zx-reading-progress__percent" aria-hidden="true">0%</span>' : '';
$zx_html = '<div ' . $attrs . ' data-zx-target="' . esc_attr($target) . '">'
    . '<div class="zx-reading-progress__bar" role="progressbar" aria-label="' . esc_attr($label) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="zx-reading-progress__fill"></span></div>'
    . $percent . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
