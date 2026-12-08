<?php
/**
 * Shortcode widget (server rendered).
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

$shortcode = trim((string) ($settings['shortcode'] ?? ''));
$output = '';
if ($shortcode !== '') {
    $output = function_exists('do_shortcode') ? (string) do_shortcode(wp_kses_post($shortcode)) : wp_kses_post($shortcode);
} elseif (defined('REST_REQUEST') && REST_REQUEST) {
    // Editor preview only: give the empty widget a visible footprint.
    $output = '<span class="zx-shortcode__empty">' . esc_html__('Enter a shortcode.', 'zadex') . '</span>';
}
// Shortcode output is third-party HTML: kept as WordPress prints it (Kses::protect token, restored at the output boundary).
echo wp_kses('<div ' . $attrs . '>' . \Zadex\Frontend\Kses::protect($output) . '</div>', \Zadex\Frontend\Kses::allowed_html());
