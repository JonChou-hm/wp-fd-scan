<?php
/**
 * Reviews widget (T188): review cards (name, title, image, star rating, text, source mark) as slides of the
 * shared slider runtime. Mirrors widgets/reviews/Preview.vue; the source marks are the paths of sources.ts.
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

$prefix = 'zx-reviews';
$sources = [
    'google'     => ['Google', '#4285F4', 'M12.48 10.92v3.28h7.84c-.24 1.84-.853 3.187-1.787 4.133-1.147 1.147-2.933 2.4-6.053 2.4-4.827 0-8.6-3.893-8.6-8.72s3.773-8.72 8.6-8.72c2.6 0 4.507 1.027 5.907 2.347l2.307-2.307C18.747 1.44 16.133 0 12.48 0 5.867 0 .307 5.387.307 12s5.56 12 12.173 12c3.573 0 6.267-1.173 8.373-3.36 2.16-2.16 2.84-5.213 2.84-7.667 0-.76-.053-1.467-.173-2.053H12.48z'],
    'facebook'   => ['Facebook', '#1877F2', 'M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.49h-2.8V24C19.62 23.1 24 18.1 24 12.07z'],
    'x'          => ['X', '#000000', 'M18.9 1.15h3.68l-8.04 9.19L24 22.85h-7.41l-5.8-7.58-6.64 7.58H.47l8.6-9.83L0 1.15h7.59l5.24 6.93 6.07-6.93zm-1.29 19.5h2.04L6.49 3.24H4.3l13.31 17.41z'],
    'trustpilot' => ['Trustpilot', '#00B67A', 'M12 17.96l5.21-1.32 2.18 6.72L12 17.96zM24 9.28h-9.18L12 .64 9.18 9.28H0l7.43 5.35-2.82 8.64 7.43-5.35 4.57-3.29L24 9.28z'],
];

$header_layout = ($settings['header_layout'] ?? 'inline') === 'stacked' ? 'stacked' : 'inline';
$rating_in_header = ($settings['rating_position'] ?? 'header') !== 'content';
$show_image = !empty($settings['show_image']);
$show_source = !empty($settings['show_source']);
$classes = [$prefix . '--header-' . $header_layout];
if ($show_source && ($settings['source_colors'] ?? 'brand') !== 'custom') {
    $classes[] = $prefix . '--brand-colors';
}
if (!empty($settings['header_divider'])) {
    $classes[] = $prefix . '--header-divider';
}
if (($settings['arrow_position'] ?? 'inside') === 'outside') {
    $classes[] = $prefix . '--arrows-outside';
}
$attrs = Slider::attrs($attrs, $settings, ['classes' => $classes]);

$stars = static function (float $rating) use ($prefix): string {
    $rating = max(0.0, min(5.0, round($rating, 1)));
    $html = '';
    for ($i = 0; $i < 5; $i++) {
        $fill = (int) round(max(0.0, min(1.0, $rating - $i)) * 100);
        $html .= '<span class="' . $prefix . '__star">&#9733;<span class="' . $prefix . '__fill" style="width:' . $fill . '%">&#9733;</span></span>';
    }
    /* translators: %s: rating out of 5 */
    $label = sprintf(__('Rated %s out of 5', 'zadex'), rtrim(rtrim(number_format($rating, 1, '.', ''), '0'), '.'));
    return '<div class="' . $prefix . '__rating" role="img" aria-label="' . esc_attr($label) . '">' . $html . '</div>';
};

$slides = is_array($settings['slides'] ?? null) ? array_values(array_filter($settings['slides'], 'is_array')) : [];
$html = '';
foreach ($slides as $i => $slide) {
    $image_html = '';
    if ($show_image) {
        $image = is_array($slide['image'] ?? null) ? $slide['image'] : [];
        $url = \Zadex\Frontend\Media::fallback_url($image, 'thumbnail');
        if ($url !== '' && esc_url($url) !== '') {
            $image_html = '<span class="' . $prefix . '__image"><img src="' . esc_url($url) . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '" loading="lazy" decoding="async"></span>';
        }
    }
    $zx_name = esc_html((string) ($slide['name'] ?? ''));
    $zx_link = is_array($slide['link'] ?? null) ? $slide['link'] : [];
    $href = isset($zx_link['url']) && is_string($zx_link['url']) ? esc_url($zx_link['url']) : '';
    if ($zx_name !== '' && $href !== '') {
        $blank = ($zx_link['target'] ?? '') === '_blank';
        $rel = array_filter([!empty($zx_link['nofollow']) ? 'nofollow' : '', $blank ? 'noopener' : '']);
        $name_html = '<a class="' . $prefix . '__name" href="' . $href . '"' . ($blank ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . '>' . $zx_name . '</a>';
    } else {
        $name_html = $zx_name !== '' ? '<span class="' . $prefix . '__name">' . $zx_name . '</span>' : '';
    }
    $zx_title = esc_html((string) ($slide['title'] ?? ''));
    $rating = is_numeric($slide['rating'] ?? null) ? (float) $slide['rating'] : 0.0;
    $rating_html = $rating > 0 ? $stars($rating) : '';

    $source_html = '';
    $source = (string) ($slide['source'] ?? 'none');
    if ($show_source && isset($sources[$source])) {
        [$label, $color, $zx_path] = $sources[$source];
        $source_html = '<span class="' . $prefix . '__source ' . $prefix . '__source--' . esc_attr($source) . '" style="--zx-source-brand:' . esc_attr($color) . '" role="img" aria-label="' . esc_attr($label) . '">'
            . '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="' . esc_attr($zx_path) . '"/></svg></span>';
    } elseif ($show_source && $source === 'custom') {
        $icon = is_array($slide['source_icon'] ?? null) ? $slide['source_icon'] : [];
        $inner = '';
        if (!empty($icon['svg'])) {
            $inner = \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']);
        } elseif (!empty($icon['value']) && is_string($icon['value'])) {
            $inner = '<i class="' . esc_attr(trim(((string) ($icon['library'] ?? '')) . ' ' . $icon['value'])) . '"></i>';
        }
        if ($inner !== '') {
            $source_html = '<span class="' . $prefix . '__source ' . $prefix . '__source--custom" aria-hidden="true">' . $inner . '</span>';
        }
    }

    $header = '<header class="' . $prefix . '__header">' . $image_html
        . '<div class="' . $prefix . '__cite">' . $name_html . ($zx_title !== '' ? '<span class="' . $prefix . '__title">' . $zx_title . '</span>' : '') . ($rating_in_header ? $rating_html : '') . '</div>'
        . $source_html . '</header>';
    $content = wp_kses_post((string) ($slide['content'] ?? ''));
    $html .= '<div class="' . $prefix . '__slide zx-slider__slide" data-zx-index="' . (int) $i . '"><article class="' . $prefix . '__review">'
        . $header . (!$rating_in_header ? $rating_html : '')
        . ($content !== '' ? '<div class="' . $prefix . '__content">' . $content . '</div>' : '')
        . '</article></div>';
}
$zx_html = '<div ' . $attrs . '>' . "\n"
    . '<div class="' . esc_attr($prefix) . '__viewport"><div class="' . esc_attr($prefix) . '__track zx-slider__track">' . $html . '</div></div>' . "\n"
    . (!empty($settings['arrows']) ? Slider::arrows($prefix) : '')
    . (!empty($settings['dots']) ? Slider::dots($prefix) : '')
    . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
