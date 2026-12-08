<?php
/**
 * Stripe button (T193).
 *  - Payment Link mode: the button is a link to the Stripe Payment Link (https only).
 *  - Checkout mode: the button (frontend.ts) asks POST zadex/v1/payments/stripe/checkout for a Checkout Session
 *    URL; the server reads the product from the saved document and uses the secret key from the settings. Neither
 *    the key nor the price the server charges can be changed from the page.
 * The button reuses the Button widget's classes (zx-button, size presets).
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

$zx_mode = ($settings['mode'] ?? 'link') === 'checkout' ? 'checkout' : 'link';
$text = esc_html((string) ($settings['text'] ?? ''));
$size = in_array($settings['size'] ?? 'md', ['sm', 'md', 'lg', 'xl'], true) ? $settings['size'] : 'md';
$icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
$icon_html = '';
if (!empty($icon['svg'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
} elseif (!empty($icon['value'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
}
$button_class = 'zx-button zx-button--' . $size . ' zx-stripe-button__button';
$inner = $icon_html . '<span class="zx-button__text">' . $text . '</span>';
$zx_link = $zx_mode === 'link' ? \Zadex\Payments\StripeCheckout::payment_link($settings['payment_link'] ?? null) : '';
$target = is_array($settings['payment_link'] ?? null) && ($settings['payment_link']['target'] ?? '') === '_blank';
$endpoint = function_exists('rest_url') ? (string) rest_url('zadex/v1/payments/stripe/checkout') : '';
if ($endpoint === '') {
    $endpoint = '/wp-json/zadex/v1/payments/stripe/checkout';
}
$zx_html = '<div ' . $attrs . ' data-zx-stripe-mode="' . esc_attr($zx_mode) . "\">\n";
if ($zx_mode === 'link' && $zx_link !== '') {
    $zx_html .= '<a class="' . esc_attr($button_class) . '" href="' . esc_url($zx_link) . '"' . ($target ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . "</a>\n";
} elseif ($zx_mode === 'checkout') {
    $zx_html .= '<button type="button" class="has-text-color has-background ' . esc_attr($button_class) . '" data-zx-stripe-checkout data-zx-endpoint="' . esc_url($endpoint) . '" data-zx-error="' . esc_attr((string) ($settings['error_message'] ?? '')) . '">' . $inner . "</button>\n"
        . "<span class=\"zx-stripe-button__msg\" role=\"status\" aria-live=\"polite\"></span>\n";
} else {
    $zx_html .= '<button type="button" class="has-text-color has-background ' . esc_attr($button_class) . '" disabled title="' . esc_attr__('Payment Link missing', 'zadex') . '">' . $inner . "</button>\n";
}
$zx_html .= "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
