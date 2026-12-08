<?php
/**
 * Google Maps widget (keyless embed).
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

$address = trim((string) ($settings['address'] ?? ''));
$zoom = max(1, min(20, (int) ($settings['zoom'] ?? 14)));
$zx_type = in_array($settings['map_type'] ?? 'm', ['m', 'k', 'h', 'p'], true) ? $settings['map_type'] : 'm';
$prevent = !isset($settings['prevent_scroll']) || !empty($settings['prevent_scroll']);

$attrs = preg_replace('/class="/', 'class="' . ($prevent ? 'zx-google-maps--noscroll ' : ''), $attrs, 1);
$src = $address !== '' ? 'https://maps.google.com/maps?q=' . rawurlencode($address) . '&t=' . $zx_type . '&z=' . $zoom . '&output=embed&iwloc=near' : '';

if ($src !== '') {
    $inner = '<iframe class="zx-google-maps__iframe" src="' . esc_url($src) . '" title="' . esc_attr(sprintf(/* translators: address */ __('Google Maps: %s', 'zadex'), $address)) . '" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade" aria-label="' . esc_attr($address) . '"></iframe>';
} else {
    $inner = '<div class="zx-google-maps__empty">' . esc_html__('Enter an address to show the map.', 'zadex') . '</div>';
}
$zx_html = '<div ' . $attrs . '>' . $inner . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
