<?php
/**
 * Lottie widget. Mirrors widgets/lottie/Preview.vue; the canvas is created by widgets/lottie/frontend.ts.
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

if (!function_exists('zadex_lottie_safe_src')) {
    /** Only http(s) or site-relative URLs (never protocol-relative, javascript:, data: ...). */
    function zadex_lottie_safe_src($url): string
    {
        $url = is_string($url) ? trim($url) : '';
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }
        return '';
    }
}

$source = ($settings['source'] ?? 'url') === 'file' ? 'file' : 'url';
$src = '';
if ($source === 'file') {
    $file = is_array($settings['file'] ?? null) ? $settings['file'] : [];
    $file_id = (int) ($file['id'] ?? 0);
    if ($file_id > 0 && function_exists('wp_get_attachment_url')) {
        $src = (string) wp_get_attachment_url($file_id);
    }
    if ($src === '' && isset($file['url']) && is_string($file['url'])) {
        $src = $file['url'];
    }
} else {
    $src = (string) ($settings['json_url'] ?? '');
}
$src = zadex_lottie_safe_src($src);
if ($src === '' || esc_url($src) === '') {
    return; // No animation.
}

$triggers = ['autoplay', 'hover', 'click', 'viewport', 'scroll'];
$trigger = in_array($settings['trigger'] ?? 'autoplay', $triggers, true) ? $settings['trigger'] : 'autoplay';
$loop = !isset($settings['loop']) || !empty($settings['loop']);
$speed = is_numeric($settings['speed'] ?? null) ? (float) $settings['speed'] : 1.0;
$speed = $speed > 0 ? min(5.0, max(0.1, $speed)) : 1.0;
$frame = static function ($v): ?float {
    return (is_numeric($v) && (float) $v >= 0) ? (float) $v : null;
};
$config = [
    'src'     => $src,
    'trigger' => $trigger,
    'loop'    => $loop,
    'count'   => $loop ? max(0, (int) ($settings['loop_count'] ?? 0)) : 0,
    'speed'   => $speed,
    'reverse' => !empty($settings['reverse']),
    'start'   => $frame($settings['start_frame'] ?? null),
    'end'     => $frame($settings['end_frame'] ?? null),
];
$label = trim((string) ($settings['aria_label'] ?? ''));
if ($label === '') {
    $label = __('Animation', 'zadex');
}

$stage = '<div class="zx-lottie__stage" role="img" aria-label="' . esc_attr($label) . '"></div>';

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? trim($zx_link['url']) : '';
$href = $href !== '' ? esc_url($href) : '';
if ($href !== '') {
    $target = ($zx_link['target'] ?? '') === '_blank';
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if ($target) {
        $rel[] = 'noopener';
    }
    $stage = '<a class="zx-lottie__link" href="' . $href . '"'
        . ($target ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '')
        . '>' . $stage . '</a>';
}

$zx_html = '<div ' . $attrs . ' data-zx-lottie="' . esc_attr((string) wp_json_encode($config, JSON_UNESCAPED_SLASHES)) . '">' . $stage . '</div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html()) . "\n";
