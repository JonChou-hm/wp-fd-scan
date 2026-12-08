<?php
/**
 * Share Buttons widget. Hrefs mirror widgets/share-buttons/share.ts (shareUrl) so every link works without
 * JavaScript; icons come from networks.json (shared with icons.ts). frontend.ts adds popups, print, copy and
 * the native share sheet.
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

if (!function_exists('zadex_share_url')) {
    /**
     * Mirrors shareUrl() in share.ts. rawurlencode() == enc() there (RFC 3986).
     *
     * @param array{url?:string,title?:string,text?:string,image?:string} $data
     */
    function zadex_share_url(string $network, array $data): string
    {
        $url = (string) ($data['url'] ?? '');
        $zx_title = (string) ($data['title'] ?? '');
        $text = (string) ($data['text'] ?? '') !== '' ? (string) $data['text'] : $zx_title;
        $with_url = $text !== '' ? $text . ' ' . $url : $url;
        $e = 'rawurlencode';
        switch ($network) {
            case 'facebook':
                return 'https://www.facebook.com/sharer/sharer.php?u=' . $e($url);
            case 'x':
                return 'https://twitter.com/intent/tweet?url=' . $e($url) . '&text=' . $e($text);
            case 'linkedin':
                return 'https://www.linkedin.com/sharing/share-offsite/?url=' . $e($url);
            case 'whatsapp':
                return 'https://api.whatsapp.com/send?text=' . $e($with_url);
            case 'telegram':
                return 'https://t.me/share/url?url=' . $e($url) . '&text=' . $e($text);
            case 'pinterest':
                return 'https://pinterest.com/pin/create/button/?url=' . $e($url) . '&media=' . $e((string) ($data['image'] ?? '')) . '&description=' . $e($text);
            case 'reddit':
                return 'https://reddit.com/submit?url=' . $e($url) . '&title=' . $e($zx_title !== '' ? $zx_title : $text);
            case 'email':
                return 'mailto:?subject=' . $e($zx_title !== '' ? $zx_title : $text) . '&body=' . $e($with_url);
        }
        return '';
    }

    /** Mirrors iconSvg() in icons.ts. */
    function zadex_share_icon(array $meta): string
    {
        $paint = !empty($meta['stroke']) ? 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"' : 'fill="currentColor"';
        return '<svg viewBox="0 0 24 24" width="24" height="24" ' . $paint . ' aria-hidden="true" focusable="false">' . (string) ($meta['svg'] ?? '') . '</svg>';
    }

    /** URL of the page being viewed: the post permalink on singular views, else the request URL on the home host. */
    function zadex_share_current_url(): string
    {
        if (function_exists('is_singular') && function_exists('get_permalink') && is_singular()) {
            $zx_link = get_permalink();
            if (is_string($zx_link) && $zx_link !== '') {
                return $zx_link;
            }
        }
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $uri = '/' . ltrim((string) preg_replace('/[\x00-\x20"<>\\\\^`{|}]/', '', $uri), '/');
        $home = function_exists('home_url') ? home_url('/') : '';
        $parts = is_string($home) && $home !== '' ? wp_parse_url($home) : false;
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $origin = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return $origin . $uri;
    }

    function zadex_share_current_title(): string
    {
        $zx_title = '';
        if (function_exists('is_singular') && function_exists('get_the_title') && is_singular()) {
            $zx_title = get_the_title();
        } elseif (function_exists('wp_get_document_title')) {
            $zx_title = wp_get_document_title();
        }
        return is_string($zx_title) ? trim(html_entity_decode(wp_strip_all_tags($zx_title), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }
}

static $zx_share_networks = null;
if ($zx_share_networks === null) {
    $decoded = wp_json_file_decode(__DIR__ . '/networks.json', ['associative' => true]);
    $zx_share_networks = is_array($decoded) ? $decoded : [];
}
$labels = [
    'email' => __('Email', 'zadex'),
    'print' => __('Print', 'zadex'),
    'copy'  => __('Copy link', 'zadex'),
];

$items = is_array($settings['networks'] ?? null) ? array_filter($settings['networks'], 'is_array') : [];
$view = in_array($settings['view'] ?? 'both', ['both', 'icon', 'text'], true) ? $settings['view'] : 'both';
$skin = in_array($settings['skin'] ?? 'solid', ['solid', 'outline', 'minimal', 'framed'], true) ? $settings['skin'] : 'solid';
$shape = in_array($settings['shape'] ?? 'rounded', ['square', 'rounded', 'circle'], true) ? $settings['shape'] : 'rounded';

$custom = ($settings['share_url'] ?? 'current') === 'custom' && is_scalar($settings['custom_url'] ?? null) ? trim((string) $settings['custom_url']) : '';
$custom = $custom !== '' && preg_match('#^(https?:)?//|^/#i', $custom) ? $custom : '';
$url = $custom !== '' ? $custom : zadex_share_current_url();
$share_text = is_scalar($settings['share_text'] ?? null) ? trim((string) $settings['share_text']) : '';
$zx_title = $share_text !== '' ? $share_text : zadex_share_current_title();
$image = '';
if (function_exists('is_singular') && function_exists('get_the_post_thumbnail_url') && is_singular()) {
    $thumb = get_the_post_thumbnail_url(null, 'large');
    $image = is_string($thumb) ? $thumb : '';
}
$data = ['url' => $url, 'title' => $zx_title, 'text' => $zx_title, 'image' => $image];

$classes = 'zx-share-buttons--' . $skin . ' zx-share-buttons--' . $shape . ' zx-share-buttons--view-' . $view;
$attrs = preg_replace('/class="/', 'class="' . $classes . ' ', $attrs, 1);
$root_extra = ' data-zx-share-url="' . esc_url($url) . '" data-zx-share-title="' . esc_attr($zx_title) . '"'
    . (!empty($settings['native_share']) ? ' data-zx-native-share' : '');

$buttons = '';
foreach ($items as $item) {
    $network = isset($item['network']) && is_string($item['network']) && isset($zx_share_networks[$item['network']]) ? $item['network'] : '';
    if ($network === '') {
        continue;
    }
    $meta = $zx_share_networks[$network];
    $custom_label = isset($item['label']) && is_string($item['label']) ? trim($item['label']) : '';
    $label = $custom_label !== '' ? $custom_label : ($labels[$network] ?? (string) $meta['label']);
    $inner = ($view !== 'text' ? '<span class="zx-share-buttons__icon">' . zadex_share_icon($meta) . '</span>' : '')
        . ($view !== 'icon' ? '<span class="zx-share-buttons__label">' . esc_html($label) . '</span>' : '');
    $aria = $view === 'icon' ? ' aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"' : '';
    $cls = 'zx-share-buttons__btn zx-share-buttons__btn--' . $network;
    if ($network === 'print' || $network === 'copy') {
        $copied = $network === 'copy' ? ' data-zx-copied="' . esc_attr__('Copied', 'zadex') . '"' : '';
        $buttons .= '<button type="button" class="has-text-color has-background ' . esc_attr($cls) . '" data-zx-network="' . esc_attr($network) . '"' . $aria . $copied . '>' . $inner . '</button>';
        continue;
    }
    $href = zadex_share_url($network, $data);
    $target = $network === 'email' ? '' : ' target="_blank" rel="noopener noreferrer nofollow"';
    $buttons .= '<a class="' . esc_attr($cls) . '" href="' . esc_url($href) . '"' . $target . ' data-zx-network="' . esc_attr($network) . '"' . $aria . '>' . $inner . '</a>';
}
if ($buttons === '') {
    return;
}
echo wp_kses(
    '<div ' . $attrs . $root_extra . '>' . $buttons . '<span class="zx-share-buttons__status" role="status" aria-live="polite"></span></div>',
    \Zadex\Frontend\Kses::allowed_html()
);
