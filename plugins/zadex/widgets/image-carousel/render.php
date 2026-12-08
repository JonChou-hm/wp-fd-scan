<?php
/**
 * Image carousel widget.
 *
 * Outputs the static slider DOM; src/frontend/lib/slider.ts (through widgets/image-carousel/frontend.ts)
 * makes it interactive. Layout is CSS driven through --zx-spv / --zx-gap so the markup is usable before JS.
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

/* ---- breakpoints (guarded so unit tests can run without the full plugin) ---- */
$all_breakpoints = null;
if (class_exists('\Zadex\Plugin') && defined('ZADEX_WIDGETS_PATH')) {
    try {
        $all_breakpoints = \Zadex\Plugin::instance()->settings->breakpoints();
    } catch (\Throwable $e) {
        $all_breakpoints = null;
    }
}
if (!is_array($all_breakpoints)) {
    $all_breakpoints = class_exists('\Zadex\Settings') ? \Zadex\Settings::default_breakpoints() : [];
}
$bp_widths = [];
foreach ($all_breakpoints as $bp_key => $bp) {
    if ($bp_key === 'desktop' || !is_array($bp) || empty($bp['enabled']) || ($bp['direction'] ?? 'max') !== 'max') {
        continue;
    }
    $bp_widths[$bp_key] = (int) ($bp['value'] ?? 0);
}
$slides = ['desktop' => max(1, (int) ($settings['slides_to_show'] ?? 3))];
foreach (array_keys($bp_widths) as $bp_key) {
    $v = $settings['slides_to_show@' . $bp_key] ?? null;
    if (is_numeric($v) && (int) $v > 0) {
        $slides[$bp_key] = (int) $v;
    }
}

$gap_value = $settings['gap'] ?? ['size' => 20, 'unit' => 'px'];
$gap = is_array($gap_value) ? (int) ($gap_value['size'] ?? 0) : (int) $gap_value;
$scroll = max(1, (int) ($settings['slides_to_scroll'] ?? 1));
$speed = max(0, (int) ($settings['speed'] ?? 400));
$arrows = !empty($settings['arrows']);
$dots = !empty($settings['dots']);
$loop = !empty($settings['loop']);
$autoplay = !empty($settings['autoplay']) ? max(500, (int) ($settings['autoplay_speed'] ?? 4000)) : 0;
$pause = !empty($settings['pause_on_hover']);
$captions = !empty($settings['captions']);
$zx_link = (string) ($settings['link'] ?? 'none');
$custom = is_array($settings['custom_link'] ?? null) ? $settings['custom_link'] : [];
$size = in_array($settings['image_size'] ?? 'large', ['thumbnail', 'medium', 'large', 'full'], true) ? $settings['image_size'] : 'large';

$classes = 'zx-slider' . ($captions ? ' zx-image-carousel--captions' : '');
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);
$attrs .= ' data-zx-slides="' . esc_attr(wp_json_encode($slides)) . '"';
$attrs .= ' data-zx-breakpoints="' . esc_attr(wp_json_encode((object) $bp_widths)) . '"';
$attrs .= ' data-zx-scroll="' . esc_attr((string) $scroll) . '" data-zx-gap="' . esc_attr((string) $gap) . '" data-zx-speed="' . esc_attr((string) $speed) . '"';
$attrs .= ' data-zx-loop="' . esc_attr($loop ? 'true' : 'false') . '" data-zx-autoplay="' . esc_attr((string) ($autoplay ?: 'false')) . '" data-zx-pause="' . esc_attr($pause ? 'true' : 'false') . '"';
$attrs .= ' data-zx-arrows="' . esc_attr($arrows ? 'true' : 'false') . '" data-zx-dots="' . esc_attr($dots ? 'true' : 'false') . '"';
$attrs .= ' style="--zx-spv:' . esc_attr((string) $slides['desktop']) . ';--zx-gap:' . esc_attr((string) $gap) . 'px"';

$render_slide = static function (array $image, int $i) use ($captions, $zx_link, $custom, $size, $element_id): string {
    $zx_id = (int) ($image['id'] ?? 0);
    $url = isset($image['url']) && is_string($image['url']) ? $image['url'] : '';
    $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
    $caption = '';
    $full = $url;
    $img = '';
    if ($zx_id > 0 && function_exists('wp_get_attachment_image')) {
        $img = (string) wp_get_attachment_image($zx_id, $size, false, ['class' => 'zx-image-carousel__img', 'loading' => 'lazy', 'decoding' => 'async']);
        if (function_exists('wp_get_attachment_image_url')) {
            $full = (string) (wp_get_attachment_image_url($zx_id, 'full') ?: $url);
        }
        if ($captions && function_exists('wp_get_attachment_caption')) {
            $caption = (string) wp_get_attachment_caption($zx_id);
        }
    }
    $fallback = \Zadex\Frontend\Media::fallback_url($image, $size);
    $src = $fallback !== '' ? esc_url($fallback) : '';
    if ($img === '' && $src !== '') {
        $img = '<img class="zx-image-carousel__img" src="' . $src . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async">';
    }
    if ($img === '') {
        return '';
    }
    if ($captions && $caption === '') {
        $caption = $alt;
    }
    $inner = $img;
    if ($zx_link === 'file' && $full !== '') {
        $inner = '<a class="zx-image-carousel__link" href="' . esc_url($full) . '" data-zx-lightbox="' . esc_attr($element_id) . '">' . $img . '</a>';
    } elseif ($zx_link === 'custom' && !empty($custom['url']) && is_string($custom['url'])) {
        $rel = [];
        if (!empty($custom['nofollow'])) {
            $rel[] = 'nofollow';
        }
        if (($custom['target'] ?? '') === '_blank') {
            $rel[] = 'noopener';
        }
        $inner = '<a class="zx-image-carousel__link" href="' . esc_url($custom['url']) . '"'
            . (($custom['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
            . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
            . '>' . $img . '</a>';
    }
    $html = '<figure class="zx-image-carousel__slide zx-slider__slide" data-zx-index="' . esc_attr((string) $i) . '">' . $inner;
    if ($captions && $caption !== '') {
        $html .= '<figcaption class="zx-image-carousel__caption">' . esc_html($caption) . '</figcaption>';
    }
    return $html . '</figure>';
};

$slides_html = '';
foreach ($images as $i => $image) {
    $slides_html .= $render_slide($image, (int) $i);
}

$zx_html = '<div ' . $attrs . ">\n"
    . '<div class="zx-image-carousel__viewport"><div class="zx-image-carousel__track zx-slider__track">' . $slides_html . "</div></div>\n";
if ($arrows) {
    $zx_html .= '<button type="button" class="zx-image-carousel__arrow zx-image-carousel__arrow--prev zx-slider__prev has-text-color has-background" aria-label="' . esc_attr__('Previous slide', 'zadex') . '"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>' . "\n"
        . '<button type="button" class="zx-image-carousel__arrow zx-image-carousel__arrow--next zx-slider__next has-text-color has-background" aria-label="' . esc_attr__('Next slide', 'zadex') . '"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>' . "\n";
}
if ($dots) {
    $zx_html .= '<div class="zx-image-carousel__dots zx-slider__dots"></div>' . "\n";
}
$zx_html .= '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
