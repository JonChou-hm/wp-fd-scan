<?php
/**
 * Icon list widget.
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

$items = is_array($settings['items'] ?? null) ? array_values(array_filter($settings['items'], 'is_array')) : [];
$divider = !empty($settings['divider']);
if ($divider) {
    $attrs = preg_replace('/class="/', 'class="zx-icon-list--divider ', $attrs, 1);
}
$count = count($items);
$html = '';
foreach ($items as $i => $item) {
    $text = esc_html((string) ($item['text'] ?? ''));
    $icon = is_array($item['icon'] ?? null) ? $item['icon'] : [];
    $icon_html = '';
    if (!empty($icon['svg'])) {
        $icon_html = '<span class="zx-icon-list__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
    } elseif (!empty($icon['value'])) {
        $icon_html = '<span class="zx-icon-list__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
    }
    $inner = $icon_html . '<span class="zx-icon-list__text">' . $text . '</span>';
    $zx_link = is_array($item['link'] ?? null) ? $item['link'] : [];
    $href = isset($zx_link['url']) && is_string($zx_link['url']) ? $zx_link['url'] : '';
    if ($href !== '') {
        $rel = [];
        if (!empty($zx_link['nofollow'])) {
            $rel[] = 'nofollow';
        }
        if (($zx_link['target'] ?? '') === '_blank') {
            $rel[] = 'noopener';
        }
        $inner = '<a class="zx-icon-list__link" href="' . esc_url($href) . '"'
            . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
            . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
            . '>' . $inner . '</a>';
    }
    $html .= '<li class="zx-icon-list__item">' . $inner . '</li>';
    if ($divider && $i < $count - 1) {
        $html .= '<li class="zx-icon-list__divider" role="presentation" aria-hidden="true"></li>';
    }
}

$zx_html = '<ul ' . $attrs . '>' . $html . '</ul>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
