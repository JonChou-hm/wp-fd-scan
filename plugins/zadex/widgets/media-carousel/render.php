<?php
/**
 * Media carousel (T188): image and video slides over the shared slider runtime with skins carousel |
 * slideshow (one slide + a thumbnail strip) | coverflow (centred active slide, rotated neighbours), and the
 * site lightbox (videos play in it through `data-zx-lightbox-video`). Mirrors widgets/media-carousel/Preview.vue.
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

use Zadex\Frontend\Slider;

if (!function_exists('zadex_media_carousel_embed')) {
    /** Player URL of a video slide (mirrors widgets/media-carousel/embed.ts). */
    function zadex_media_carousel_embed(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|v/|live/)|youtu\.be/)([\w-]{11})#i', $url, $zx_m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $zx_m[1] . '?rel=0&autoplay=1';
        }
        if (preg_match('#vimeo\.com/(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d+)#i', $url, $zx_m)) {
            return 'https://player.vimeo.com/video/' . $zx_m[1] . '?dnt=1&autoplay=1';
        }
        if (preg_match('#^https?://#i', $url) || (strpos($url, '/') === 0 && strpos($url, '//') !== 0)) {
            return $url;
        }
        return '';
    }
}

$prefix = 'zx-media-carousel';
$element_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($element['id'] ?? '')) ?? '';
$skin = in_array($settings['skin'] ?? 'carousel', ['carousel', 'slideshow', 'coverflow'], true) ? $settings['skin'] : 'carousel';
$lightbox = !empty($settings['lightbox']);
$size = in_array($settings['image_size'] ?? 'large', ['thumbnail', 'medium', 'large', 'full'], true) ? $settings['image_size'] : 'large';

$classes = [$prefix . '--skin-' . $skin];
if (($settings['arrow_position'] ?? 'inside') === 'outside') {
    $classes[] = $prefix . '--arrows-outside';
}
$opts = ['classes' => $classes, 'extra' => ['data-zx-skin' => $skin]];
if ($skin === 'slideshow') {
    $opts['slides'] = ['desktop' => 1];
}
$attrs = Slider::attrs($attrs, $settings, $opts);

$play = '<span class="' . esc_attr($prefix) . '__play"><svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg><span class="' . esc_attr($prefix) . '__sr">' . esc_html__('Play video', 'zadex') . '</span></span>';

$slides = is_array($settings['slides'] ?? null) ? array_values(array_filter($settings['slides'], 'is_array')) : [];
$html = '';
$thumbs = '';
$n = 0;
foreach ($slides as $slide) {
    $image = is_array($slide['image'] ?? null) ? $slide['image'] : [];
    $zx_id = (int) ($image['id'] ?? 0);
    $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
    $is_video = ($slide['type'] ?? 'image') === 'video';
    $embed = $is_video ? zadex_media_carousel_embed((string) ($slide['video_url'] ?? '')) : '';
    if ($is_video && $embed === '') {
        continue; // a video slide without a playable URL is skipped (like an image slide without an image)
    }

    $img = '';
    $full = '';
    if ($zx_id > 0 && function_exists('wp_get_attachment_image')) {
        $img = (string) wp_get_attachment_image($zx_id, $size, false, ['class' => $prefix . '__img', 'loading' => 'lazy', 'decoding' => 'async']);
        if (function_exists('wp_get_attachment_image_url')) {
            $full = (string) (wp_get_attachment_image_url($zx_id, 'full') ?: '');
        }
    }
    $src = \Zadex\Frontend\Media::fallback_url($image, $size);
    $src = $src !== '' ? esc_url($src) : '';
    if ($img === '' && $src !== '') {
        $img = '<img class="' . esc_attr($prefix) . '__img" src="' . $src . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async">';
    }
    if ($full === '') {
        $full = isset($image['url']) && is_string($image['url']) ? $image['url'] : '';
    }
    if ($img === '' && !$is_video) {
        continue;
    }
    if ($img === '') {
        $img = '<span class="' . esc_attr($prefix) . '__placeholder" aria-hidden="true"></span>';
    }

    if ($is_video) {
        $video_url = esc_url((string) ($slide['video_url'] ?? '')) ?: esc_url($embed);
        if ($lightbox) {
            $media = '<a class="' . esc_attr($prefix) . '__media ' . esc_attr($prefix) . '__link is-video" href="' . $video_url . '" data-zx-lightbox="' . esc_attr($element_id) . '" data-zx-lightbox-video="' . esc_url($embed) . '"' . ($alt !== '' ? ' data-caption="' . esc_attr($alt) . '"' : '') . '>' . $img . $play . '</a>';
        } else {
            $media = '<button type="button" class="' . esc_attr($prefix) . '__media ' . esc_attr($prefix) . '__video-trigger is-video has-text-color has-background" data-zx-video="' . esc_url($embed) . '">' . $img . $play . '</button>';
        }
    } else {
        $zx_link = is_array($slide['link'] ?? null) ? $slide['link'] : [];
        $custom = isset($zx_link['url']) && is_string($zx_link['url']) ? esc_url($zx_link['url']) : '';
        if ($custom !== '') {
            $blank = ($zx_link['target'] ?? '') === '_blank';
            $rel = array_filter([!empty($zx_link['nofollow']) ? 'nofollow' : '', $blank ? 'noopener' : '']);
            $media = '<a class="' . esc_attr($prefix) . '__media ' . esc_attr($prefix) . '__link" href="' . $custom . '"' . ($blank ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . '>' . $img . '</a>';
        } elseif ($lightbox && $full !== '' && esc_url($full) !== '') {
            $media = '<a class="' . esc_attr($prefix) . '__media ' . esc_attr($prefix) . '__link" href="' . esc_url($full) . '" data-zx-lightbox="' . esc_attr($element_id) . '">' . $img . '</a>';
        } else {
            $media = '<div class="' . esc_attr($prefix) . '__media">' . $img . '</div>';
        }
    }
    $html .= '<div class="' . esc_attr($prefix) . '__slide zx-slider__slide" data-zx-index="' . esc_attr((string) $n) . '">' . $media . '</div>';

    if ($skin === 'slideshow') {
        $thumb_src = \Zadex\Frontend\Media::fallback_url($image, 'thumbnail');
        $thumb_img = $thumb_src !== '' && esc_url($thumb_src) !== '' ? '<img src="' . esc_url($thumb_src) . '" alt="" loading="lazy" decoding="async">' : '';
        /* translators: %d: slide number */
        $label = sprintf(__('Go to slide %d', 'zadex'), $n + 1);
        $thumbs .= '<button type="button" class="' . esc_attr($prefix) . '__thumb has-text-color has-background' . ($n === 0 ? ' is-active' : '') . ($is_video ? ' is-video' : '') . '" data-zx-thumb="' . esc_attr((string) $n) . '" aria-label="' . esc_attr($label) . '"' . ($n === 0 ? ' aria-current="true"' : '') . '>' . $thumb_img . '</button>';
    }
    $n++;
}

$zx_html = '<div ' . $attrs . ">\n"
    . '<div class="' . esc_attr($prefix) . '__stage"><div class="' . esc_attr($prefix) . '__viewport"><div class="' . esc_attr($prefix) . '__track zx-slider__track">' . $html . "</div></div>\n"
    . (!empty($settings['arrows']) ? Slider::arrows($prefix) : '')
    . "</div>\n"
    . (!empty($settings['dots']) ? Slider::dots($prefix) : '');
if ($thumbs !== '') {
    $zx_html .= '<div class="' . esc_attr($prefix) . '__thumbs" role="group" aria-label="' . esc_attr__('Slide thumbnails', 'zadex') . '">' . $thumbs . "</div>\n";
}
$zx_html .= '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
