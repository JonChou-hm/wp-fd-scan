<?php
/**
 * Image box widget: image + title + description (+ link).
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

$image = is_array($settings['image'] ?? null) ? $settings['image'] : [];
$zx_id = (int) ($image['id'] ?? 0);
$url = isset($image['url']) && is_string($image['url']) ? $image['url'] : '';
$alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
$size = in_array($settings['image_size'] ?? 'large', ['thumbnail', 'medium', 'large', 'full'], true) ? $settings['image_size'] : 'large';
$img = '';
if ($zx_id > 0) {
    $img = (string) wp_get_attachment_image($zx_id, $size, false, ['class' => 'zx-image-box__img size-' . $size . ' wp-image-' . $zx_id, 'alt' => $alt, 'loading' => 'lazy']);
}
$src = \Zadex\Frontend\Media::fallback_url($image, $size);
if ($img === '' && $src !== '') {
    $img = '<img class="zx-image-box__img" src="' . esc_url($src) . '" alt="' . esc_attr($alt) . '" loading="lazy">';
}

$zx_title = (string) ($settings['title'] ?? '');
$allowed_tags = ['h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span'];
$zx_tag = in_array($settings['title_tag'] ?? 'h3', $allowed_tags, true) ? $settings['title_tag'] : 'h3';
$description = wp_kses_post((string) ($settings['description'] ?? ''));

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? $zx_link['url'] : '';
$link_open = '';
if ($href !== '') {
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $link_open = '<a href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
}

$figure = '';
if ($img !== '') {
    $figure = '<figure class="zx-image-box__figure">' . ($link_open ? str_replace('<a ', '<a class="zx-image-box__link" ', $link_open) . '>' . $img . '</a>' : $img) . '</figure>';
}
$content = '';
if ($zx_title !== '') {
    $content .= '<' . $zx_tag . ' class="zx-image-box__title">' . ($link_open ? $link_open . '>' . esc_html($zx_title) . '</a>' : esc_html($zx_title)) . '</' . $zx_tag . '>';
}
if ($description !== '') {
    $content .= '<p class="zx-image-box__description">' . $description . '</p>';
}

$zx_html = '<div ' . $attrs . '>' . $figure . ($content !== '' ? '<div class="zx-image-box__content">' . $content . '</div>' : '') . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
