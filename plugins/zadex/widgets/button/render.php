<?php
/**
 * Button widget.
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

$text = (string) ($settings['text'] ?? '');
$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? $zx_link['url'] : '';
$icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
$icon_html = '';
if (!empty($icon['svg'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
} elseif (!empty($icon['value'])) {
    $icon_html = '<span class="zx-button__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
}
$after = ($settings['icon_position'] ?? 'before') === 'after';

// Size preset as a zero-specificity class (style.css `:where(.zx-button--lg)`), so the Padding / Typography
// controls' generated `.zx-<id>` rules always win (T217). Legacy padding values map to their preset.
$size_aliases = ['8px 16px' => 'sm', '12px 24px' => 'md', '16px 32px' => 'lg', '20px 40px' => 'xl'];
$size = (string) ($settings['size'] ?? 'md');
$size = $size_aliases[$size] ?? $size;
if (!in_array($size, ['sm', 'md', 'lg', 'xl'], true)) {
    $size = 'md';
}
$attrs = (string) preg_replace('/class="([^"]*)"/', 'class="$1 zx-button--' . esc_attr($size) . '"', $attrs, 1);
if (!empty($settings['button_id'])) {
    // The Button ID wins over a CSS ID set in the Advanced tab (never print two id attributes; mirrors Preview.vue).
    $attrs = trim((string) preg_replace('/(^|\s)id="[^"]*"/', '', $attrs)) . ' id="' . esc_attr((string) $settings['button_id']) . '"';
}

$rel = [];
if (!empty($zx_link['nofollow'])) {
    $rel[] = 'nofollow';
}
if (($zx_link['target'] ?? '') === '_blank') {
    $rel[] = 'noopener';
}
$inner = ($after ? '' : $icon_html) . '<span class="zx-button__text">' . esc_html($text) . '</span>' . ($after ? $icon_html : '');

if ($href !== '') {
    $zx_html = '<a ' . $attrs . ' href="' . esc_url($href) . '"' . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . '>' . $inner . "</a>\n";
} else {
    // has-* classes: themes skip their `button:not(.has-text-color)` colour rules (docs/WIDGET-GUIDE.md).
    $zx_html = '<button type="button" ' . (string) preg_replace('/class="([^"]*)"/', 'class="$1 has-text-color has-background"', $attrs, 1) . '>' . $inner . "</button>\n";
}
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
