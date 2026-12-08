<?php
/**
 * Icon widget.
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

$icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
$glyph = '';
if (!empty($icon['svg'])) {
    $glyph = \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']);
} elseif (!empty($icon['value'])) {
    $glyph = '<i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i>';
}
if ($glyph === '') {
    return;
}

$view = in_array($settings['view'] ?? 'default', ['default', 'stacked', 'framed'], true) ? $settings['view'] : 'default';
$shape = ($settings['shape'] ?? 'circle') === 'square' ? 'square' : 'circle';
$classes = '';
if ($view !== 'default') {
    $classes = 'zx-icon--' . $view . ' zx-icon--' . $shape . ' ';
    $attrs = preg_replace('/class="/', 'class="' . esc_attr($classes), $attrs, 1);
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
    $wrap = '<a class="zx-icon__wrap" href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . '>' . $glyph . '</a>';
} else {
    $wrap = '<span class="zx-icon__wrap">' . $glyph . '</span>';
}

$zx_html = '<div ' . $attrs . '>' . $wrap . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
