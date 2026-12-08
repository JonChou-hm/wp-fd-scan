<?php
/**
 * SVG widget: inline SVG markup. Sanitized on save (Sanitizer, language "svg"); cleaned again here
 * as defense in depth (scripts, event handlers, javascript: links).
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

$svg = \Zadex\Documents\Sanitizer::clean_svg(is_scalar($settings['svg'] ?? null) ? (string) $settings['svg'] : '');
if ($svg === '') {
    return;
}

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? $zx_link['url'] : '';
if ($href !== '') {
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $wrap = '<a class="zx-svg__wrap" href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . '>' . $svg . '</a>';
} else {
    $wrap = '<span class="zx-svg__wrap">' . $svg . '</span>';
}
// $wrap holds Sanitizer::clean_svg() markup: kses (with the SVG elements allowed) at the echo.
echo wp_kses('<div ' . $attrs . '>' . $wrap . '</div>', \Zadex\Frontend\Kses::allowed_html());
