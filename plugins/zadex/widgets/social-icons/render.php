<?php
/**
 * Social icons widget. Network metadata (icon class + brand colour) is shared with the editor through networks.json.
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

static $zx_networks = null;
if ($zx_networks === null) {
    $decoded = wp_json_file_decode(__DIR__ . '/networks.json', ['associative' => true]);
    $zx_networks = is_array($decoded) ? $decoded : [];
}
$fallback = ['label' => 'Website', 'library' => 'fa-solid', 'icon' => 'fa-globe', 'color' => '#334155'];

$items = is_array($settings['items'] ?? null) ? array_filter($settings['items'], 'is_array') : [];
$shape = in_array($settings['shape'] ?? 'rounded', ['rounded', 'square', 'circle'], true) ? $settings['shape'] : 'rounded';
$scheme = ($settings['scheme'] ?? 'official') === 'custom' ? 'custom' : 'official';
$anim = in_array($settings['hover_animation'] ?? 'grow', ['none', 'grow', 'shrink', 'rotate', 'float', 'pulse'], true) ? $settings['hover_animation'] : 'grow';

$classes = 'zx-social-icons--' . $shape . ' zx-social-icons--' . $scheme . ($anim !== 'none' ? ' zx-social-icons--anim-' . $anim : '');
$attrs = preg_replace('/class="/', 'class="' . $classes . ' ', $attrs, 1);

$links = '';
foreach ($items as $item) {
    $key = isset($item['network']) && is_string($item['network']) ? $item['network'] : '';
    $network = isset($zx_networks[$key]) && is_array($zx_networks[$key]) ? array_merge($fallback, $zx_networks[$key]) : $fallback;
    $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower($key !== '' ? $key : 'website')) ?: 'website';
    $zx_link = is_array($item['link'] ?? null) ? $item['link'] : [];
    $href = isset($zx_link['url']) && is_string($zx_link['url']) && $zx_link['url'] !== '' ? $zx_link['url'] : '#';
    $label = isset($item['label']) && is_string($item['label']) && trim($item['label']) !== '' ? trim($item['label']) : (string) $network['label'];
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $links .= '<a class="zx-social-icons__link zx-social-icons__link--' . esc_attr($slug) . '" href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . ' aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"'
        . ' style="--zx-brand:' . esc_attr((string) $network['color']) . '">'
        . '<i class="' . esc_attr(trim($network['library'] . ' ' . $network['icon'])) . '" aria-hidden="true"></i></a>';
}
echo wp_kses('<div ' . $attrs . '>' . $links . '</div>', \Zadex\Frontend\Kses::allowed_html());
