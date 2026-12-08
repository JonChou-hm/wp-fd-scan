<?php
/**
 * Price list widget (T185): menu-style rows of title … price with an optional description, image and link.
 * Mirrors widgets/price-list/Preview.vue.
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

$pick = static function ($value, array $allowed, string $fallback): string {
    $value = is_scalar($value) ? (string) $value : '';
    return in_array($value, $allowed, true) ? $value : $fallback;
};
$layout = $pick($settings['layout'] ?? 'inline', ['inline', 'stacked'], 'inline');
$separator = $pick($settings['separator'] ?? 'dotted', ['dotted', 'dashed', 'solid', 'double', 'none'], 'dotted');
$image_position = $pick($settings['image_position'] ?? 'start', ['start', 'top', 'end'], 'start');
$valign = $pick($settings['vertical_align'] ?? 'top', ['top', 'center', 'bottom'], 'top');

$classes = ['zx-price-list--' . $layout, 'zx-price-list--image-' . $image_position, 'zx-price-list--valign-' . $valign];
if ($layout === 'inline') {
    $classes[] = 'zx-price-list--sep-' . $separator;
}
if (!empty($settings['item_divider'])) {
    $classes[] = 'zx-price-list--divider';
}
$attrs = (string) preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1);

$items = is_array($settings['items'] ?? null) ? array_values(array_filter($settings['items'], 'is_array')) : [];
$html = '';
foreach ($items as $item) {
    $zx_title = esc_html((string) ($item['title'] ?? ''));
    $price = esc_html((string) ($item['price'] ?? ''));
    $description = wp_kses_post((string) ($item['description'] ?? ''));
    $image = is_array($item['image'] ?? null) ? $item['image'] : [];

    $image_html = '';
    $image_id = (int) ($image['id'] ?? 0);
    if ($image_id > 0 && function_exists('wp_get_attachment_image')) {
        $image_html = (string) wp_get_attachment_image($image_id, 'thumbnail', false, ['loading' => 'lazy', 'decoding' => 'async']);
    }
    if ($image_html === '') {
        $src = \Zadex\Frontend\Media::fallback_url($image, 'thumbnail');
        if ($src !== '' && esc_url($src) !== '') {
            $image_html = '<img src="' . esc_url($src) . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '" loading="lazy" decoding="async">';
        }
    }

    $inner = ($image_html !== '' ? '<div class="zx-price-list__image">' . $image_html . '</div>' : '')
        . '<div class="zx-price-list__content"><div class="zx-price-list__header">'
        . '<span class="zx-price-list__title">' . $zx_title . '</span>'
        . ($layout === 'inline' && $separator !== 'none' ? '<span class="zx-price-list__separator" aria-hidden="true"></span>' : '')
        . ($price !== '' ? '<span class="zx-price-list__price">' . $price . '</span>' : '')
        . '</div>'
        . ($description !== '' ? '<p class="zx-price-list__description">' . $description . '</p>' : '')
        . '</div>';

    $zx_link = is_array($item['link'] ?? null) ? $item['link'] : [];
    $href = isset($zx_link['url']) && is_string($zx_link['url']) ? esc_url($zx_link['url']) : '';
    if ($href !== '') {
        $blank = ($zx_link['target'] ?? '') === '_blank';
        $rel = array_filter([!empty($zx_link['nofollow']) ? 'nofollow' : '', $blank ? 'noopener' : '']);
        $inner = '<a class="zx-price-list__inner" href="' . $href . '"' . ($blank ? ' target="_blank"' : '')
            . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . '>' . $inner . '</a>';
    } else {
        $inner = '<div class="zx-price-list__inner">' . $inner . '</div>';
    }
    $html .= '<li class="zx-price-list__item">' . $inner . '</li>';
}
$zx_html = '<ul ' . $attrs . '>' . $html . '</ul>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
