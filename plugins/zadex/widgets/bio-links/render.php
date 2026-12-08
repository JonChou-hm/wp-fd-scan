<?php
/**
 * Link in bio widget: a list (or grid) of large link buttons with an optional icon and sub-label.
 * Mirrors Preview.vue.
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

$items = is_array($settings['items'] ?? null) ? array_filter($settings['items'], 'is_array') : [];
$layout = ($settings['layout'] ?? 'list') === 'grid' ? 'grid' : 'list';
$style = in_array($settings['button_style'] ?? 'filled', ['filled', 'outline', 'soft'], true) ? $settings['button_style'] : 'filled';
$anim = in_array($settings['hover_animation'] ?? 'lift', ['none', 'lift', 'grow', 'shrink', 'pulse'], true) ? $settings['hover_animation'] : 'lift';
$after = ($settings['icon_position'] ?? 'before') === 'after';

$classes = 'zx-bio-links--' . $layout . ' zx-bio-links--' . $style . ($anim !== 'none' ? ' zx-bio-links--anim-' . $anim : '');
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);

$links = '';
foreach ($items as $item) {
    $label = isset($item['label']) && is_scalar($item['label']) ? (string) $item['label'] : '';
    $sub = isset($item['sub_label']) && is_scalar($item['sub_label']) ? trim((string) $item['sub_label']) : '';
    $zx_link = is_array($item['link'] ?? null) ? $item['link'] : [];
    $href = isset($zx_link['url']) && is_string($zx_link['url']) && $zx_link['url'] !== '' ? $zx_link['url'] : '#';
    $blank = ($zx_link['target'] ?? '') === '_blank';
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if ($blank) {
        $rel[] = 'noopener';
    }
    $icon = is_array($item['icon'] ?? null) ? $item['icon'] : [];
    $icon_html = '';
    if (!empty($icon['svg']) && is_string($icon['svg'])) {
        $icon_html = '<span class="zx-bio-links__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg($icon['svg']) . '</span>';
    } elseif (!empty($icon['value']) && is_string($icon['value'])) {
        $icon_html = '<span class="zx-bio-links__icon" aria-hidden="true"><i class="' . esc_attr(trim((is_string($icon['library'] ?? null) ? $icon['library'] : '') . ' ' . $icon['value'])) . '"></i></span>';
    }
    $text = '<span class="zx-bio-links__text"><span class="zx-bio-links__label">' . esc_html($label) . '</span>'
        . ($sub !== '' ? '<span class="zx-bio-links__sub">' . esc_html($sub) . '</span>' : '')
        . '</span>';
    $links .= '<a class="zx-bio-links__link" href="' . esc_url($href) . '"'
        . ($blank ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . '>' . ($after ? $text . $icon_html : $icon_html . $text) . '</a>';
}

echo wp_kses('<div ' . $attrs . '>' . $links . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
