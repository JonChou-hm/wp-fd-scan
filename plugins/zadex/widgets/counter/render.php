<?php
/**
 * Counter widget. The final value is rendered server-side; frontend.ts animates it when visible.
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

$num = static function ($v, float $fallback): float {
    return is_numeric($v) ? (float) $v : $fallback;
};
$decimals = static function (float $n): int {
    $zx_s = rtrim(rtrim(sprintf('%.6F', $n), '0'), '.');
    $pos = strpos($zx_s, '.');
    return $pos === false ? 0 : strlen($zx_s) - $pos - 1;
};
$start = $num($settings['start'] ?? 0, 0.0);
$end = $num($settings['end'] ?? 100, 100.0);
$duration = max(0, (int) $num($settings['duration'] ?? 2000, 2000.0));
$separator = (string) ($settings['separator'] ?? ',');
$places = max($decimals($start), $decimals($end));
$value = number_format($end, $places, '.', $separator);
$prefix = (string) ($settings['prefix'] ?? '');
$suffix = (string) ($settings['suffix'] ?? '');
$zx_title = (string) ($settings['title'] ?? '');

$zx_html = '<div ' . $attrs . ' data-zx-start="' . esc_attr((string) ($start + 0)) . '" data-zx-end="' . esc_attr((string) ($end + 0)) . '" data-zx-duration="' . esc_attr((string) (int) $duration) . '" data-zx-separator="' . esc_attr($separator) . '">'
    . '<div class="zx-counter__number">'
    . ($prefix !== '' ? '<span class="zx-counter__prefix">' . esc_html($prefix) . '</span>' : '')
    . '<span class="zx-counter__value">' . esc_html($value) . '</span>'
    . ($suffix !== '' ? '<span class="zx-counter__suffix">' . esc_html($suffix) . '</span>' : '')
    . '</div>'
    . ($zx_title !== '' ? '<div class="zx-counter__title">' . esc_html($zx_title) . '</div>' : '')
    . "</div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
