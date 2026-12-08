<?php
/**
 * Hotspot widget: an image with positioned points and tooltips (widgets/hotspot/frontend.ts shows them).
 *
 * x / y are percentages from the image's physical top-left corner (images do not mirror in RTL), so
 * style.css uses `left` / `top` for the points on purpose.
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
$image = is_array($settings['image'] ?? null) ? $settings['image'] : [];
$image_url = is_string($image['url'] ?? null) ? trim($image['url']) : '';
$image_id = (int) ($image['id'] ?? 0);
if ($image_url === '' && $image_id <= 0) {
    return; // No image: nothing to annotate (the editor shows a placeholder).
}
$alt_override = trim((string) ($settings['image_alt'] ?? ''));
$alt = $alt_override !== '' ? $alt_override : (is_string($image['alt'] ?? null) ? $image['alt'] : '');

$img = '';
if ($image_id > 0 && function_exists('wp_get_attachment_image')) {
    $img = (string) wp_get_attachment_image($image_id, 'full', false, ['class' => 'zx-hotspot__image', 'alt' => $alt, 'loading' => 'lazy', 'decoding' => 'async']);
}
if ($img === '') {
    $safe = esc_url($image_url);
    if ($safe === '') {
        return;
    }
    $img = '<img class="zx-hotspot__image" src="' . $safe . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async">';
}

$trigger = ($settings['trigger'] ?? 'hover') === 'click' ? 'click' : 'hover';
$show_label = !empty($settings['show_label']);
$animation = is_string($settings['animation'] ?? null) ? $settings['animation'] : 'pulse';
$animation = in_array($animation, ['none', 'pulse', 'ripple', 'bounce'], true) ? $animation : 'pulse';

$classes = trim(($animation !== 'none' ? 'zx-hotspot--' . $animation : '') . ($show_label ? ' zx-hotspot--labels' : ''));
if ($classes !== '') {
    $attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);
}
$attrs .= ' data-zx-trigger="' . esc_attr($trigger) . '"';

$percent = static function ($v): string {
    $n = is_numeric($v) ? (float) $v : 50.0;
    $n = round(max(0.0, min(100.0, $n)), 1);
    $zx_s = rtrim(rtrim(sprintf('%.1f', $n), '0'), '.');
    return ($zx_s === '' || $zx_s === '-0') ? '0' : $zx_s;
};

$spots = '';
$hotspots = is_array($settings['hotspots'] ?? null) ? array_values(array_filter($settings['hotspots'], 'is_array')) : [];
foreach ($hotspots as $i => $spot) {
    $label = is_string($spot['label'] ?? null) ? $spot['label'] : '';
    $tooltip = is_string($spot['tooltip'] ?? null) ? $spot['tooltip'] : '';
    $placement = is_string($spot['position'] ?? null) ? $spot['position'] : 'top';
    $placement = in_array($placement, ['top', 'bottom', 'start', 'end'], true) ? $placement : 'top';
    $tip_id = $tooltip !== '' ? 'zx-hs-' . $element_id . '-' . $i : '';

    $icon = is_array($spot['icon'] ?? null) ? $spot['icon'] : [];
    if (!empty($icon['svg'])) {
        $glyph = '<span class="zx-hotspot__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</span>';
    } elseif (!empty($icon['value']) && is_string($icon['value'])) {
        $glyph = '<span class="zx-hotspot__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></span>';
    } else {
        $glyph = '<span class="zx-hotspot__dot" aria-hidden="true"></span>';
    }
    $inner = $glyph . ($label !== '' ? '<span class="zx-hotspot__label' . ($show_label ? '' : ' zx-hotspot__label--sr') . '">' . esc_html($label) . '</span>' : '');
    $described = $tip_id !== '' ? ' aria-describedby="' . esc_attr($tip_id) . '"' : '';
    $named = $label === '' ? ' aria-label="' . esc_attr__('Hotspot', 'zadex') . '"' : '';

    $zx_link = is_array($spot['link'] ?? null) ? $spot['link'] : [];
    $href = is_string($zx_link['url'] ?? null) ? esc_url(trim($zx_link['url'])) : '';
    if ($href !== '') {
        $blank = ($zx_link['target'] ?? '') === '_blank';
        $rel = [];
        if (!empty($zx_link['nofollow'])) {
            $rel[] = 'nofollow';
        }
        if ($blank) {
            $rel[] = 'noopener';
        }
        $point = '<a class="zx-hotspot__point" href="' . $href . '"' . ($blank ? ' target="_blank"' : '') . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '') . $described . $named . '>' . $inner . '</a>';
    } else {
        $point = '<button type="button" class="zx-hotspot__point has-text-color has-background" aria-expanded="false"' . $described . $named . '>' . $inner . '</button>';
    }
    $tip = $tip_id !== '' ? '<div id="' . esc_attr($tip_id) . '" role="tooltip" class="zx-hotspot__tooltip" data-zx-placement="' . esc_attr($placement) . '" data-placement="' . esc_attr($placement) . '" hidden>' . esc_html($tooltip) . '</div>' : '';

    $spots .= '<div class="zx-hotspot__spot" style="--zx-hs-x:' . esc_attr($percent($spot['x'] ?? 50)) . '%;--zx-hs-y:' . esc_attr($percent($spot['y'] ?? 50)) . '%">' . $point . $tip . '</div>';
}

$zx_html = '<div ' . $attrs . '>' . $img . $spots . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
