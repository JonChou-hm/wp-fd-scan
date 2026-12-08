<?php
/**
 * Video playlist widget: player frame + vertical tab list of videos. Mirrors widgets/video-playlist/playlist.ts
 * (which reuses widgets/video/embed.ts); widgets/video-playlist/frontend.ts switches videos.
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

if (!function_exists('zadex_playlist_embed_url')) {
    /**
     * Player url without autoplay (mirrors embedUrl() in widgets/video/embed.ts for the playlist's needs).
     * Returns '' when the url is not recognised.
     */
    function zadex_playlist_embed_url(string $source, string $url, bool $privacy = true, bool $jsapi = false): string
    {
        $url = trim($url);
        if ($source === 'youtube') {
            $zx_id = zadex_playlist_youtube_id($url);
            if ($zx_id === '') {
                return '';
            }
            $host = $privacy ? 'www.youtube-nocookie.com' : 'www.youtube.com';
            return 'https://' . $host . '/embed/' . $zx_id . '?rel=0' . ($jsapi ? '&enablejsapi=1' : '');
        }
        if ($source === 'vimeo') {
            $zx_id = '';
            if (preg_match('/^\d+$/', $url)) {
                $zx_id = $url;
            } elseif (preg_match('#vimeo\.com/(?:video/|channels/[\w-]+/|groups/[\w-]+/videos/)?(\d+)#i', $url, $zx_m)) {
                $zx_id = $zx_m[1];
            }
            return $zx_id === '' ? '' : 'https://player.vimeo.com/video/' . $zx_id . '?dnt=1';
        }
        if (!preg_match('#^https?://#i', $url) && !str_starts_with($url, '/')) {
            return '';
        }
        return $url;
    }

    function zadex_playlist_youtube_id(string $url): string
    {
        $url = trim($url);
        if (preg_match('/^[\w-]{11}$/', $url)) {
            return $url;
        }
        if (preg_match('#(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|v/|live/)|youtu\.be/)([\w-]{11})#i', $url, $zx_m)) {
            return $zx_m[1];
        }
        return '';
    }
}

$element_id = (string) ($element['id'] ?? '');
$privacy = !isset($settings['privacy']) || !empty($settings['privacy']);
$autoplay_next = !isset($settings['autoplay_next']) || !empty($settings['autoplay_next']);
$show_thumbs = !isset($settings['show_thumbnails']) || !empty($settings['show_thumbnails']);
$show_duration = !isset($settings['show_duration']) || !empty($settings['show_duration']);
$heading = trim((string) ($settings['heading'] ?? ''));
$position = ($settings['list_position'] ?? 'end') === 'start' ? 'start' : 'end';

$items = [];
foreach (is_array($settings['videos'] ?? null) ? $settings['videos'] : [] as $video) {
    if (!is_array($video)) {
        continue;
    }
    $source = is_string($video['source'] ?? null) && in_array($video['source'], ['youtube', 'vimeo', 'hosted'], true) ? $video['source'] : 'youtube';
    $url = is_string($video['url'] ?? null) ? $video['url'] : '';
    $src = zadex_playlist_embed_url($source, $url, $privacy, $autoplay_next);
    if ($src === '') {
        continue; // Unrecognised or unsafe url.
    }
    $thumb = is_array($video['thumbnail'] ?? null) && is_string($video['thumbnail']['url'] ?? null) ? trim($video['thumbnail']['url']) : '';
    if ($thumb !== '' && !preg_match('#^https?://#i', $thumb) && !str_starts_with($thumb, '/')) {
        $thumb = '';
    }
    if ($thumb === '' && $source === 'youtube') {
        $thumb = 'https://i.ytimg.com/vi/' . zadex_playlist_youtube_id($url) . '/hqdefault.jpg';
    }
    $items[] = [
        'title'    => is_string($video['title'] ?? null) ? $video['title'] : '',
        'source'   => $source,
        'src'      => $src,
        'duration' => is_string($video['duration'] ?? null) ? trim($video['duration']) : '',
        'thumb'    => $thumb,
    ];
}
if (!$items) {
    return; // No valid video.
}

$panel_id = 'zx-vp-' . $element_id . '-panel';
$tab_id = static fn(int $i): string => 'zx-vp-' . $element_id . '-tab-' . $i;
$play_icon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"></path></svg>';

$attrs = preg_replace('/class="/', 'class="zx-video-playlist--' . esc_attr($position) . ' ', $attrs, 1);
$attrs .= ' data-zx-autoplay-next="' . ($autoplay_next ? 'true' : 'false') . '"';

/* ---- player: first video (hosted <video>, poster facade when a thumbnail exists, else a lazy iframe) ---- */
$first = $items[0];
if ($first['source'] === 'hosted') {
    $player = '<video class="zx-video-playlist__video" src="' . esc_url($first['src']) . '"'
        . ($first['thumb'] !== '' ? ' poster="' . esc_url($first['thumb']) . '"' : '')
        . ' controls playsinline preload="metadata"></video>';
} elseif ($first['thumb'] !== '') {
    $player = '<button type="button" class="zx-video-playlist__poster has-text-color has-background" style="background-image:url(\'' . esc_url($first['thumb']) . '\')" aria-label="' . esc_attr__('Play video', 'zadex') . '">'
        . '<span class="zx-video-playlist__play" aria-hidden="true">' . $play_icon . '</span></button>';
} else {
    $player = '<iframe class="zx-video-playlist__iframe" src="' . esc_url($first['src']) . '" title="' . esc_attr($first['title'] !== '' ? $first['title'] : __('Video', 'zadex')) . '" loading="lazy"'
        . ' allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
}

/* ---- list ---- */
$list = '';
foreach ($items as $i => $item) {
    $active = $i === 0;
    $thumb_html = '';
    if ($show_thumbs) {
        $thumb_html = $item['thumb'] !== ''
            ? '<span class="zx-video-playlist__thumb"><img src="' . esc_url($item['thumb']) . '" alt="" loading="lazy" decoding="async"></span>'
            : '<span class="zx-video-playlist__thumb zx-video-playlist__thumb--empty"><span class="zx-video-playlist__thumb-icon" aria-hidden="true">' . $play_icon . '</span></span>';
    }
    $duration = ($show_duration && $item['duration'] !== '') ? '<span class="zx-video-playlist__duration">' . esc_html($item['duration']) . '</span>' : '';
    $list .= '<button type="button" role="tab" id="' . esc_attr($tab_id($i)) . '"'
        . ' class="zx-video-playlist__item has-text-color has-background' . ($active ? ' is-active' : '') . '"'
        . ' aria-selected="' . ($active ? 'true' : 'false') . '" aria-controls="' . esc_attr($panel_id) . '" tabindex="' . ($active ? '0' : '-1') . '"'
        . ' data-zx-source="' . esc_attr($item['source']) . '" data-zx-src="' . esc_url($item['src']) . '"'
        . ($item['thumb'] !== '' ? ' data-zx-thumb="' . esc_url($item['thumb']) . '"' : '')
        . '>' . $thumb_html
        . '<span class="zx-video-playlist__meta"><span class="zx-video-playlist__title">' . esc_html($item['title']) . '</span>' . $duration . '</span>'
        . '</button>';
}
$list_label = $heading !== '' ? $heading : __('Playlist', 'zadex');
$zx_html = '<div ' . $attrs . '><div class="zx-video-playlist__player"><div id="' . esc_attr($panel_id) . '" class="zx-video-playlist__frame" role="tabpanel" aria-labelledby="' . esc_attr($tab_id(0)) . '">' . $player . '</div></div>'
    . '<div class="zx-video-playlist__side">'
    . ($heading !== '' ? '<div class="zx-video-playlist__heading">' . esc_html($heading) . '</div>' : '')
    . '<div class="zx-video-playlist__list" role="tablist" aria-orientation="vertical" aria-label="' . esc_attr($list_label) . '">' . $list . '</div></div></div>';
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
