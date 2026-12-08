<?php
/**
 * Icon box widget: icon + title + description (+ link).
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
$view = in_array($settings['view'] ?? 'default', ['default', 'stacked', 'framed'], true) ? $settings['view'] : 'default';
$shape = ($settings['shape'] ?? 'circle') === 'square' ? 'square' : 'circle';
if ($view !== 'default') {
    $attrs = preg_replace('/class="/', 'class="zx-icon-box--' . $view . ' zx-icon-box--' . $shape . ' ', $attrs, 1);
}

$zx_title = (string) ($settings['title'] ?? '');
$allowed_tags = ['h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span'];
$zx_tag = in_array($settings['title_tag'] ?? 'h3', $allowed_tags, true) ? $settings['title_tag'] : 'h3';
$description = wp_kses_post((string) ($settings['description'] ?? ''));

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? $zx_link['url'] : '';
$link_attrs = '';
if ($href !== '') {
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $link_attrs = ' href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
}

$icon_html = '';
if ($glyph !== '') {
    $icon_html = '<div class="zx-icon-box__icon">'
        . ($link_attrs ? '<a class="zx-icon-box__icon-wrap"' . $link_attrs . '>' : '<span class="zx-icon-box__icon-wrap">')
        . $glyph
        . ($link_attrs ? '</a>' : '</span>')
        . '</div>';
}
$content = '';
if ($zx_title !== '') {
    $content .= '<' . $zx_tag . ' class="zx-icon-box__title">' . ($link_attrs ? '<a' . $link_attrs . '>' . esc_html($zx_title) . '</a>' : esc_html($zx_title)) . '</' . $zx_tag . '>';
}
if ($description !== '') {
    $content .= '<p class="zx-icon-box__description">' . $description . '</p>';
}

$zx_html = '<div ' . $attrs . '>' . $icon_html . ($content !== '' ? '<div class="zx-icon-box__content">' . $content . '</div>' : '') . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
