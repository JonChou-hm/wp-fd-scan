<?php
/**
 * Video widget (YouTube / Vimeo / self hosted). Mirrors widgets/video/embed.ts.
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

if (!function_exists('zadex_video_embed_url')) {
    /**
     * @param array{autoplay?:bool,mute?:bool,loop?:bool,controls?:bool,start?:int,end?:int,privacy?:bool} $o
     */
    function zadex_video_embed_url(string $source, string $url, array $o = []): string
    {
        $url = trim($url);
        $start = max(0, (int) ($o['start'] ?? 0));
        $end = max(0, (int) ($o['end'] ?? 0));
        if ($source === 'youtube') {
            $zx_id = '';
            if (preg_match('/^[\w-]{11}$/', $url)) {
                $zx_id = $url;
            } elseif (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|v/|live/)|youtu\.be/)([\w-]{11})#i', $url, $zx_m)) {
                $zx_id = $zx_m[1];
            }
            if ($zx_id === '') {
                return '';
            }
            $zx_p = ['rel=0'];
            if (isset($o['controls']) && $o['controls'] === false) {
                $zx_p[] = 'controls=0';
            }
            if (!empty($o['autoplay'])) {
                $zx_p[] = 'autoplay=1';
            }
            if (!empty($o['mute'])) {
                $zx_p[] = 'mute=1';
            }
            if (!empty($o['loop'])) {
                $zx_p[] = 'loop=1';
                $zx_p[] = 'playlist=' . $zx_id;
            }
            if ($start) {
                $zx_p[] = 'start=' . $start;
            }
            if ($end) {
                $zx_p[] = 'end=' . $end;
            }
            $host = (isset($o['privacy']) && $o['privacy'] === false) ? 'www.youtube.com' : 'www.youtube-nocookie.com';
            return 'https://' . $host . '/embed/' . $zx_id . '?' . implode('&', $zx_p);
        }
        if ($source === 'vimeo') {
            $zx_id = '';
            if (preg_match('/^\d+$/', $url)) {
                $zx_id = $url;
            } elseif (preg_match('#vimeo\.com/(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d+)#i', $url, $zx_m)) {
                $zx_id = $zx_m[1];
            }
            if ($zx_id === '') {
                return '';
            }
            $zx_p = ['dnt=1'];
            if (!empty($o['autoplay'])) {
                $zx_p[] = 'autoplay=1';
            }
            if (!empty($o['mute'])) {
                $zx_p[] = 'muted=1';
            }
            if (!empty($o['loop'])) {
                $zx_p[] = 'loop=1';
            }
            if (isset($o['controls']) && $o['controls'] === false) {
                $zx_p[] = 'controls=0';
            }
            return 'https://player.vimeo.com/video/' . $zx_id . '?' . implode('&', $zx_p) . ($start ? '#t=' . $start . 's' : '');
        }
        if (!preg_match('#^https?://#i', $url) && !str_starts_with($url, '/')) {
            return '';
        }
        $frag = ($start || $end) ? '#t=' . $start . ($end ? ',' . $end : '') : '';
        return $url . $frag;
    }
}

$sources = ['youtube', 'vimeo', 'hosted'];
$source = in_array($settings['source'] ?? 'youtube', $sources, true) ? $settings['source'] : 'youtube';
$url = (string) ($settings[$source . '_url'] ?? '');
$opts = [
    'autoplay' => !empty($settings['autoplay']),
    'mute'     => !empty($settings['mute']),
    'loop'     => !empty($settings['loop']),
    'controls' => !isset($settings['controls']) || !empty($settings['controls']),
    'start'    => (int) ($settings['start'] ?? 0),
    'end'      => (int) ($settings['end'] ?? 0),
    'privacy'  => !isset($settings['privacy']) || !empty($settings['privacy']),
];
$embed = zadex_video_embed_url($source, $url, $opts);
if ($embed === '') {
    return; // No valid video.
}
$poster = is_array($settings['poster'] ?? null) && !empty($settings['poster']['url']) && is_string($settings['poster']['url']) ? $settings['poster']['url'] : '';
$lazy = !isset($settings['lazy']) || !empty($settings['lazy']);
$play_icon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"></path></svg>';

$inner = '';
$root_extra = ' data-zx-source="' . esc_attr($source) . '"';
if ($source === 'hosted') {
    $inner = '<video class="zx-video__player" src="' . esc_url($embed) . '"'
        . ($poster !== '' ? ' poster="' . esc_url($poster) . '"' : '')
        . ($opts['controls'] ? ' controls' : '')
        . ($opts['autoplay'] ? ' autoplay' : '')
        . ($opts['mute'] || $opts['autoplay'] ? ' muted' : '')
        . ($opts['loop'] ? ' loop' : '')
        . ' playsinline preload="metadata"></video>';
} elseif ($poster !== '') {
    // Facade: the iframe is created by the runtime when the poster is clicked (autoplay forced).
    $root_extra .= ' data-zx-embed="' . esc_url(zadex_video_embed_url($source, $url, ['autoplay' => true] + $opts)) . '"';
    $inner = '<div class="zx-video__poster" role="button" tabindex="0" aria-label="' . esc_attr__('Play video', 'zadex') . '" style="background-image:url(\'' . esc_url($poster) . '\')"><span class="zx-video__play" aria-hidden="true">' . $play_icon . '</span></div>';
} else {
    $inner = '<iframe class="zx-video__iframe" src="' . esc_url($embed) . '" title="' . esc_attr__('Video', 'zadex') . '"'
        . ($lazy ? ' loading="lazy"' : '')
        . ' allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
}
echo wp_kses('<div ' . $attrs . $root_extra . '><div class="zx-video__frame">' . $inner . '</div></div>', \Zadex\Frontend\Kses::allowed_html());
