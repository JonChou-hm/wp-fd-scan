<?php
/**
 * Progress bar widget. Renders the final width (works without JS); frontend.ts animates it when visible.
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

$percent = is_numeric($settings['percent'] ?? null) ? (float) $settings['percent'] : 50.0;
$percent = max(0, min(100, $percent));
$percent_label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
$zx_title = (string) ($settings['title'] ?? '');
$inner = (string) ($settings['inner_text'] ?? '');
$show_percent = !isset($settings['show_percent']) || !empty($settings['show_percent']);
$zx_html = '<div ' . $attrs . ' data-zx-percent="' . esc_attr($percent_label) . '">'
    . ($zx_title !== '' ? '<div class="zx-progress-bar__title">' . esc_html($zx_title) . '</div>' : '')
    . '<div class="zx-progress-bar__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr($percent_label) . '"'
    . ($zx_title !== '' ? ' aria-label="' . esc_attr($zx_title) . '"' : '') . '>'
    . '<div class="zx-progress-bar__fill" style="width:' . esc_attr($percent_label) . '%">'
    . ($inner !== '' ? '<span class="zx-progress-bar__inner">' . esc_html($inner) . '</span>' : '')
    . ($show_percent ? '<span class="zx-progress-bar__percent">' . esc_html($percent_label) . '%</span>' : '')
    . '</div></div></div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
