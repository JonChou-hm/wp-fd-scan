<?php
/**
 * Gallery widget: CSS grid of images.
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

$element_id = (string) ($element['id'] ?? '');
$images = is_array($settings['images'] ?? null) ? array_values(array_filter($settings['images'], 'is_array')) : [];
$size = in_array($settings['image_size'] ?? 'large', ['thumbnail', 'medium', 'large', 'full'], true) ? $settings['image_size'] : 'large';
$captions = in_array($settings['captions'] ?? 'none', ['none', 'title', 'caption', 'alt'], true) ? $settings['captions'] : 'none';
$zx_link = ($settings['link'] ?? 'none') === 'file' ? 'file' : 'none';
$lazy = !isset($settings['lazy']) || !empty($settings['lazy']);
$hover = in_array($settings['hover_effect'] ?? 'zoom', ['none', 'zoom', 'fade'], true) ? $settings['hover_effect'] : 'zoom';

$classes = 'zx-gallery--hover-' . $hover . ($captions !== 'none' ? ' zx-gallery--captions' : '');
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);

$items = '';
foreach ($images as $image) {
    $zx_id = (int) ($image['id'] ?? 0);
    $url = isset($image['url']) && is_string($image['url']) ? $image['url'] : '';
    $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
    $img = '';
    $full = $url;
    $caption = '';
    if ($zx_id > 0 && function_exists('wp_get_attachment_image')) {
        $img = (string) wp_get_attachment_image($zx_id, $size, false, ['class' => 'zx-gallery__img', 'loading' => $lazy ? 'lazy' : 'eager', 'decoding' => 'async']);
        if (function_exists('wp_get_attachment_image_url')) {
            $full = (string) (wp_get_attachment_image_url($zx_id, 'full') ?: $url);
        }
        if ($captions === 'title' && function_exists('get_the_title')) {
            $caption = (string) get_the_title($zx_id);
        } elseif ($captions === 'caption' && function_exists('wp_get_attachment_caption')) {
            $caption = (string) wp_get_attachment_caption($zx_id);
        } elseif ($captions === 'alt' && function_exists('get_post_meta')) {
            $caption = (string) get_post_meta($zx_id, '_wp_attachment_image_alt', true);
        }
    }
    $fallback = \Zadex\Frontend\Media::fallback_url($image, $size);
    $src = $fallback !== '' ? esc_url($fallback) : '';
    if ($img === '' && $src !== '') {
        $img = '<img class="zx-gallery__img" src="' . $src . '" alt="' . esc_attr($alt) . '" loading="' . esc_attr($lazy ? 'lazy' : 'eager') . '" decoding="async">';
    }
    if ($img === '') {
        continue;
    }
    if ($captions !== 'none' && $caption === '') {
        $caption = $alt;
    }
    $inner = $img;
    $full = $full !== '' ? esc_url($full) : '';
    if ($zx_link === 'file' && $full !== '') {
        $inner = '<a class="zx-gallery__link" href="' . $full . '" data-zx-lightbox="' . esc_attr($element_id) . '">' . $img . '</a>';
    }
    $items .= '<figure class="zx-gallery__item">' . $inner;
    if ($captions !== 'none' && $caption !== '') {
        $items .= '<figcaption class="zx-gallery__caption">' . esc_html($caption) . '</figcaption>';
    }
    $items .= '</figure>';
}

$zx_html = '<div ' . $attrs . '>' . $items . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
