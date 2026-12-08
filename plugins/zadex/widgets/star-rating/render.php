<?php
/**
 * Star rating widget. Partial stars are drawn with an inner span whose width is the fill percentage.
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

$scale = (string) ($settings['scale'] ?? '5') === '10' ? 10 : 5;
$rating = is_numeric($settings['rating'] ?? null) ? (float) $settings['rating'] : 5.0;
$rating = max(0.0, min((float) $scale, round($rating, 1)));
$outline = ($settings['icon_style'] ?? 'solid') === 'outline';
$zx_title = (string) ($settings['title'] ?? '');

$stars = '';
for ($i = 0; $i < $scale; $i++) {
    $fill = (int) round(max(0.0, min(1.0, $rating - $i)) * 100);
    $stars .= '<span class="zx-star-rating__star">' . ($outline ? '&#9734;' : '&#9733;')
        . '<span class="zx-star-rating__fill" style="width:' . esc_attr((string) $fill) . '%">&#9733;</span></span>';
}
/* translators: 1: rating 2: scale */
$label = sprintf(__('Rated %1$s out of %2$s', 'zadex'), rtrim(rtrim(number_format($rating, 1, '.', ''), '0'), '.'), $scale);
echo wp_kses(
    '<div ' . $attrs . '>'
    . ($zx_title !== '' ? '<span class="zx-star-rating__title">' . esc_html($zx_title) . '</span>' : '')
    . '<span class="zx-star-rating__stars" role="img" aria-label="' . esc_attr($label) . '">' . $stars . '</span></div>',
    \Zadex\Frontend\Kses::allowed_html()
);
