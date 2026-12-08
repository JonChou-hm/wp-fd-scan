<?php
/**
 * Featured image of the current post (<figure>), with caption and link; the fallback image when the post has none.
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

use Zadex\Theme\Widgets\ThemeData;

$zx_post = ThemeData::post($renderer);
$size = ThemeData::tag($settings['size'] ?? 'large', ['thumbnail', 'medium', 'large', 'full'], 'large');
$thumb_id = $zx_post && function_exists('get_post_thumbnail_id') ? (int) get_post_thumbnail_id($zx_post) : 0;
$img_attrs = ['class' => 'zx-featured-image__img', 'loading' => 'lazy'];
$img = '';
$file_url = '';
if ($thumb_id > 0) {
    $img = (string) wp_get_attachment_image($thumb_id, $size, false, $img_attrs);
    $file_url = (string) wp_get_attachment_url($thumb_id);
}
if ($img === '') {
    $fallback = is_array($settings['fallback'] ?? null) ? $settings['fallback'] : [];
    $fid = (int) ($fallback['id'] ?? 0);
    if ($fid > 0) {
        $img = (string) wp_get_attachment_image($fid, $size, false, $img_attrs + ['alt' => (string) ($fallback['alt'] ?? '')]);
    }
    $src = \Zadex\Frontend\Media::fallback_url($fallback, $size);
    if ($img === '' && $src !== '') {
        $img = '<img class="zx-featured-image__img" src="' . esc_url($src) . '" alt="' . esc_attr((string) ($fallback['alt'] ?? '')) . '" loading="lazy">';
    }
    $thumb_id = 0;
}
if ($img === '') {
    if (ThemeData::is_preview()) {
        echo wp_kses('<figure ' . $attrs . '>' . ThemeData::notice($zx_post ? __('This post has no featured image.', 'zadex') : __('The featured image appears here.', 'zadex')) . '</figure>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}

$zx_link = (string) ($settings['link'] ?? 'none');
$href = '';
if ($zx_link === 'post' && $zx_post) {
    $href = (string) get_permalink($zx_post);
} elseif ($zx_link === 'file' && $file_url !== '') {
    $href = $file_url;
}
if ($href !== '') {
    $img = '<a class="zx-featured-image__link" href="' . esc_url($href) . '">' . $img . '</a>';
}
$caption = '';
if (!empty($settings['caption']) && $thumb_id > 0 && function_exists('wp_get_attachment_caption')) {
    $text = (string) wp_get_attachment_caption($thumb_id);
    if ($text !== '') {
        $caption = '<figcaption class="zx-featured-image__caption">' . wp_kses_post($text) . '</figcaption>';
    }
}

echo wp_kses('<figure ' . $attrs . '>' . $img . $caption . "</figure>\n", \Zadex\Frontend\Kses::allowed_html());
