<?php
/**
 * Gallery Pro (T182): several galleries (repeater: title + images + optional custom links) with a filter bar per
 * gallery, grid / justified / masonry layouts, captions (hover or below), overlay + hover animations, lightbox links
 * (site lightbox, `data-zx-lightbox="<id>"`), lazy loading. frontend.ts filters the items (no reload) and lays out
 * justified rows (widgets/gallery-pro/justified.ts); without JavaScript the justified layout falls back to flex-grow.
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
$pick = static fn(string $key, array $allowed, string $default): string => in_array($settings[$key] ?? $default, $allowed, true) ? (string) ($settings[$key] ?? $default) : $default;
$on = static fn(string $key, bool $default = true): bool => array_key_exists($key, $settings) ? !empty($settings[$key]) : $default;

$layout = $pick('layout', ['grid', 'justified', 'masonry'], 'grid');
$size = $pick('image_size', ['thumbnail', 'medium', 'medium_large', 'large', 'full'], 'large');
$zx_link = $pick('link', ['none', 'file', 'custom'], 'file');
$captions = $pick('caption', ['none', 'title', 'caption', 'alt'], 'none');
$caption_pos = $pick('caption_position', ['hover', 'below'], 'hover');
$hover = $pick('hover_animation', ['none', 'zoom-in', 'zoom-out', 'grayscale', 'lift'], 'zoom-in');
$animation = $pick('animation', ['none', 'fade', 'scale'], 'fade');
$last_row = $pick('last_row', ['natural', 'justify', 'hide'], 'natural');
$lazy = $on('lazy');
$new_tab = $on('link_new_tab', false);

$galleries = [];
foreach ((array) ($settings['galleries'] ?? []) as $gallery) {
    if (is_array($gallery)) {
        $galleries[] = $gallery;
    }
}
$show_filter = $on('show_filter') && count($galleries) > 1;
$show_all = $on('show_all');
$active = $show_filter && !$show_all ? '0' : '';

$items = '';
$buttons = '';
foreach ($galleries as $g => $gallery) {
    $zx_title = trim(wp_strip_all_tags((string) ($gallery['title'] ?? '')));
    /* translators: %d: gallery number */
    $zx_title = $zx_title !== '' ? $zx_title : sprintf(__('Gallery %d', 'zadex'), $g + 1);
    $buttons .= '<button type="button" class="zx-gallery-pro__filter-item has-text-color has-background" data-filter="' . esc_attr((string) $g) . '" aria-pressed="' . esc_attr($active === (string) $g ? 'true' : 'false') . '">' . esc_html($zx_title) . '</button>';
    $links = preg_split('/\r\n|\r|\n/', (string) ($gallery['links'] ?? '')) ?: [];
    $images = is_array($gallery['images'] ?? null) ? array_values(array_filter($gallery['images'], 'is_array')) : [];
    foreach ($images as $i => $image) {
        $zx_id = (int) ($image['id'] ?? 0);
        $url = isset($image['url']) && is_string($image['url']) ? $image['url'] : '';
        $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
        $img_attrs = ['class' => 'zx-gallery-pro__img', 'loading' => $lazy ? 'lazy' : 'eager', 'decoding' => 'async'];
        $img = '';
        $full = $url;
        $caption = '';
        $ratio = 0.0;
        if (!empty($image['width']) && !empty($image['height']) && (float) $image['height'] > 0) {
            $ratio = (float) $image['width'] / (float) $image['height'];
        }
        if ($zx_id > 0 && function_exists('wp_get_attachment_image')) {
            $img = (string) wp_get_attachment_image($zx_id, $size, false, $img_attrs);
            if (function_exists('wp_get_attachment_image_src')) {
                $src = wp_get_attachment_image_src($zx_id, $size);
                if (is_array($src) && !empty($src[1]) && !empty($src[2])) {
                    $ratio = (float) $src[1] / (float) $src[2];
                }
            }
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
        if ($img === '') {
            $fallback = \Zadex\Frontend\Media::fallback_url($image, $size);
            if ($fallback === '') {
                continue;
            }
            $img = '<img class="zx-gallery-pro__img" src="' . esc_url($fallback) . '" alt="' . esc_attr($alt) . '" loading="' . esc_attr($lazy ? 'lazy' : 'eager') . '" decoding="async">';
        }
        if ($captions !== 'none' && $caption === '') {
            $caption = $alt;
        }
        $frame = $img . ($on('overlay') ? '<span class="zx-gallery-pro__overlay" aria-hidden="true"></span>' : '');
        $href = '';
        $extra = '';
        if ($zx_link === 'file') {
            $href = $full;
            $extra = ' data-zx-lightbox="' . esc_attr($element_id) . '"';
        } elseif ($zx_link === 'custom') {
            $href = trim((string) ($links[$i] ?? ''));
            $extra = $new_tab ? ' target="_blank" rel="noopener"' : '';
        }
        $href = $href !== '' ? esc_url($href) : '';
        $frame = $href !== ''
            ? '<a class="zx-gallery-pro__frame zx-gallery-pro__link" href="' . $href . '"' . $extra . '>' . $frame . '</a>'
            : '<div class="zx-gallery-pro__frame">' . $frame . '</div>';
        $hidden = $active !== '' && $active !== (string) $g ? ' hidden' : '';
        $ratio_attr = $ratio > 0 ? ' data-ratio="' . esc_attr((string) round($ratio, 4)) . '" style="--zx-r:' . esc_attr((string) round($ratio, 4)) . '"' : '';
        $items .= '<figure class="zx-gallery-pro__item" data-gallery="' . esc_attr((string) $g) . '"' . $ratio_attr . $hidden . '>' . $frame;
        if ($captions !== 'none' && $caption !== '') {
            $items .= '<figcaption class="zx-gallery-pro__caption">' . esc_html($caption) . '</figcaption>';
        }
        $items .= '</figure>';
    }
}

$filter = '';
if ($show_filter) {
    $all = trim((string) ($settings['all_text'] ?? ''));
    $all_button = $show_all ? '<button type="button" class="zx-gallery-pro__filter-item zx-gallery-pro__filter-item--all has-text-color has-background" data-filter="" aria-pressed="true">' . esc_html($all !== '' ? $all : __('All', 'zadex')) . '</button>' : '';
    $filter = '<div class="zx-gallery-pro__filter" role="toolbar" aria-label="' . esc_attr__('Filter galleries', 'zadex') . '">' . $all_button . $buttons . '</div>';
}

$classes = ['zx-gallery-pro--' . $layout, 'zx-gallery-pro--hover-' . $hover];
if ($captions !== 'none') {
    $classes[] = 'zx-gallery-pro--caption-' . $caption_pos;
}
$attrs = preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1);
$attrs .= ' data-zx-filter-anim="' . esc_attr($animation) . '"';
if ($layout === 'justified') {
    $attrs .= ' data-last-row="' . esc_attr($last_row) . '"';
}

$zx_html = '<div ' . $attrs . '>' . $filter . '<div class="zx-gallery-pro__items">' . $items . '</div></div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
