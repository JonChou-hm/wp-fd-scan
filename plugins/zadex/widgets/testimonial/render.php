<?php
/**
 * Testimonial widget.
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

$positions = ['above', 'inside', 'aside'];
$position = in_array($settings['image_position'] ?? 'above', $positions, true) ? $settings['image_position'] : 'above';
$attrs = preg_replace('/class="/', 'class="zx-testimonial--image-' . esc_attr($position) . ' ', $attrs, 1);

$image = is_array($settings['image'] ?? null) ? $settings['image'] : [];
$image_html = '';
if (!empty($image['url']) && is_string($image['url'])) {
    $image_html = '<div class="zx-testimonial__image"><img src="' . esc_url($image['url']) . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '"></div>';
}
$content = wp_kses_post((string) ($settings['content'] ?? ''));
$zx_name = esc_html((string) ($settings['name'] ?? ''));
$zx_role = esc_html((string) ($settings['role'] ?? ''));
$has_meta = $zx_name !== '' || $zx_role !== '' || ($image_html !== '' && $position === 'inside');
$zx_html = '<div ' . $attrs . '>'
    . ($image_html !== '' && $position !== 'inside' ? $image_html : '')
    . '<div class="zx-testimonial__body"><blockquote class="zx-testimonial__content">' . $content . '</blockquote>';
if ($has_meta) {
    $zx_html .= '<div class="zx-testimonial__meta">'
        . ($image_html !== '' && $position === 'inside' ? $image_html : '')
        . '<div class="zx-testimonial__details">'
        . ($zx_name !== '' ? '<cite class="zx-testimonial__name">' . $zx_name . '</cite>' : '')
        . ($zx_role !== '' ? '<span class="zx-testimonial__role">' . $zx_role . '</span>' : '')
        . '</div></div>';
}
$zx_html .= '</div></div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
