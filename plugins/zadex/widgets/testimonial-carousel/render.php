<?php
/**
 * Testimonial carousel (T188): testimonials as slides of the shared slider runtime (src/frontend/lib/slider.ts,
 * attributes from \Zadex\Frontend\Slider). Skins default | bubble; image inline | stacked | above | left | right.
 * Mirrors widgets/testimonial-carousel/Preview.vue.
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

$prefix = 'zx-testimonial-carousel';
$skin = ($settings['skin'] ?? 'default') === 'bubble' ? 'bubble' : 'default';
$position = in_array($settings['image_position'] ?? 'inline', ['inline', 'stacked', 'above', 'left', 'right'], true) ? $settings['image_position'] : 'inline';
$classes = [$prefix . '--skin-' . $skin, $prefix . '--image-' . $position];
if (($settings['arrow_position'] ?? 'inside') === 'outside') {
    $classes[] = $prefix . '--arrows-outside';
}
$attrs = Slider::attrs($attrs, $settings, ['classes' => $classes]);

$slides = is_array($settings['slides'] ?? null) ? array_values(array_filter($settings['slides'], 'is_array')) : [];
$html = '';
foreach ($slides as $i => $slide) {
    $image = is_array($slide['image'] ?? null) ? $slide['image'] : [];
    $image_html = '';
    $url = \Zadex\Frontend\Media::fallback_url($image, 'thumbnail');
    if ($url !== '' && esc_url($url) !== '') {
        $image_html = '<span class="' . esc_attr($prefix) . '__image"><img src="' . esc_url($url) . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '" loading="lazy" decoding="async"></span>';
    }
    $zx_name = esc_html((string) ($slide['name'] ?? ''));
    $zx_title = esc_html((string) ($slide['title'] ?? ''));
    $content = wp_kses_post((string) ($slide['content'] ?? ''));
    $in_footer = in_array($position, ['inline', 'stacked'], true);

    $cite = ($zx_name !== '' || $zx_title !== '')
        ? '<span class="' . esc_attr($prefix) . '__cite">' . ($zx_name !== '' ? '<cite class="' . esc_attr($prefix) . '__name">' . $zx_name . '</cite>' : '') . ($zx_title !== '' ? '<span class="' . esc_attr($prefix) . '__title">' . $zx_title . '</span>' : '') . '</span>'
        : '';
    $footer = ($cite !== '' || ($in_footer && $image_html !== ''))
        ? '<figcaption class="' . esc_attr($prefix) . '__footer">' . ($in_footer ? $image_html : '') . $cite . '</figcaption>'
        : '';
    $body = '<div class="' . esc_attr($prefix) . '__body"><blockquote class="' . esc_attr($prefix) . '__content">' . $content . '</blockquote>' . $footer . '</div>';
    $html .= '<div class="' . esc_attr($prefix) . '__slide zx-slider__slide" data-zx-index="' . (int) $i . '">'
        . '<figure class="' . esc_attr($prefix) . '__testimonial">' . (!$in_footer ? $image_html : '') . $body . '</figure></div>';
}
$zx_html = '<div ' . $attrs . ">\n"
    . '<div class="' . esc_attr($prefix) . '__viewport"><div class="' . esc_attr($prefix) . '__track zx-slider__track">' . $html . "</div></div>\n"
    . (!empty($settings['arrows']) ? Slider::arrows($prefix) : '')
    . (!empty($settings['dots']) ? Slider::dots($prefix) : '')
    . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
