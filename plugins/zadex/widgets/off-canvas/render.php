<?php
/**
 * Off-canvas (T120): a nested container panel opened by its button or any link to `#zx-off-canvas:<id>`.
 * frontend.ts moves the layer to <body> (so transformed ancestors such as carousels cannot trap `position: fixed`),
 * traps focus, closes on Escape / overlay / close button and locks the page scroll. Inside a loop item
 * Zadex\Loop\LoopRenderer suffixes the runtime id with the post id (`<id>-<post>`), so each item opens its own panel.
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

$element_id = (string) ($element['id'] ?? '');
$side = in_array($settings['side'] ?? 'right', ['left', 'right', 'top', 'bottom'], true) ? (string) $settings['side'] : 'right';
$animation = in_array($settings['animation'] ?? 'slide', ['slide', 'fade', 'none'], true) ? (string) $settings['animation'] : 'slide';
$overlay = !empty($settings['overlay']);
$label = trim((string) ($settings['panel_label'] ?? '')) !== '' ? (string) $settings['panel_label'] : __('Panel', 'zadex');
$text = trim((string) ($settings['button_text'] ?? '')) !== '' ? (string) $settings['button_text'] : __('Open', 'zadex');

$attrs .= ' data-zx-offcanvas="' . esc_attr($element_id) . '"';
$attrs .= ' data-zx-scroll-lock="' . esc_attr(!empty($settings['prevent_scroll']) ? 'true' : 'false') . '"';
$attrs .= ' data-zx-overlay-close="' . esc_attr($overlay && !empty($settings['close_on_overlay']) ? 'true' : 'false') . '"';

$zx_html = '<div ' . $attrs . ">\n";
if (($settings['trigger'] ?? 'button') === 'button') {
    $zx_html .= '<button type="button" class="zx-off-canvas__trigger has-text-color has-background" data-zx-offcanvas-open aria-controls="zx-oc-' . esc_attr($element_id) . '" aria-expanded="false">' . esc_html($text) . "</button>\n";
}
$zx_html .= '<div class="zx-off-canvas__layer zx-off-canvas__layer--' . esc_attr($side) . ' zx-off-canvas__layer--' . esc_attr($animation) . "\" data-zx-offcanvas-layer>\n";
if ($overlay) {
    $zx_html .= '<div class="zx-off-canvas__overlay" data-zx-offcanvas-overlay></div>';
}
$zx_html .= '<div class="zx-off-canvas__panel" id="zx-oc-' . esc_attr($element_id) . '" role="dialog" aria-modal="true" aria-label="' . esc_attr($label) . "\" tabindex=\"-1\" aria-hidden=\"true\" inert>\n";
if (!empty($settings['close_button'])) {
    $zx_html .= '<button type="button" class="zx-off-canvas__close has-text-color has-background" data-zx-offcanvas-close aria-label="' . esc_attr__('Close', 'zadex') . '"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>' . "\n";
}
$zx_html .= '<div class="zx-off-canvas__content">' . $renderer->render_children($element) . "</div>\n</div>\n</div>\n</div>";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
