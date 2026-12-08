<?php
/**
 * PayPal button (T193): a PayPal Standard form (Buy now / Donate / Subscribe) posted to paypal.com or the sandbox.
 * The root element is the form; the button inside reuses the Button widget's classes (zx-button, size presets).
 * No API credentials: the form only carries the receiving account and the item details.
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

$page_id = function_exists('get_the_ID') ? (int) get_the_ID() : 0;
$page_url = $page_id > 0 && function_exists('get_permalink') ? (string) get_permalink($page_id) : '';
$form = \Zadex\Payments\PayPal::form($settings, $page_url);
$size = in_array($settings['size'] ?? 'md', ['sm', 'md', 'lg', 'xl'], true) ? $settings['size'] : 'md';
$icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
$icon_html = '';
if (!empty($icon['svg'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
} elseif (!empty($icon['value'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
}
$button_class = 'zx-button zx-button--' . $size . ' zx-paypal-button__button';
$inner = $icon_html . '<span class="zx-button__text">' . esc_html((string) ($settings['text'] ?? '')) . '</span>';

if ($form === null) {
    $zx_html = '<form ' . $attrs . ' data-zx-unconfigured><button type="button" class="has-text-color has-background ' . esc_attr($button_class) . '" disabled title="' . esc_attr__('PayPal account or amount missing', 'zadex') . '">' . $inner . '</button></form>';
} else {
    $zx_html = '<form ' . $attrs . ' action="' . esc_url($form['action']) . '" method="post"' . (!empty($settings['new_tab']) ? ' target="_blank"' : '') . ">\n";
    foreach ($form['fields'] as $zx_name => $value) {
        $zx_html .= '<input type="hidden" name="' . esc_attr($zx_name) . '" value="' . esc_attr($value) . "\">\n";
    }
    $zx_html .= '<button type="submit" class="has-text-color has-background ' . esc_attr($button_class) . '">' . $inner . "</button>\n</form>";
}
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";

