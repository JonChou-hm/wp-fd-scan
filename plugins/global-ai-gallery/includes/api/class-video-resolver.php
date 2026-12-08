<?php
namespace GrowthAIWPGallery\API;

defined('ABSPATH') || exit;

/**
 * Pure URL parser → provider metadata.
 * No WP side-effects in parse() — trivially unit-testable.
 */
final class Video_Resolver {

    /**
     * @return array{provider:string,id:string,thumbnail:string,embed:string,aspect:string}|null
     */
    public static function parse(string $url, array $opts = []): ?array {
        $cookieless = !empty($opts['cookieless']);

        // [?&]v= anywhere in the query — URLs like watch?app=desktop&v=ID are valid.
        if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:[^#\s]*&)?v=|embed/|shorts/))([A-Za-z0-9_-]{6,15})~', $url, $m)) {
            $id = $m[1];
            $host = $cookieless ? 'youtube-nocookie.com' : 'youtube.com';
            return [
                'provider'  => 'youtube',
                'id'        => $id,
                'thumbnail' => "https://i.ytimg.com/vi/{$id}/maxresdefault.jpg",
                'embed'     => "https://www.{$host}/embed/{$id}",
                'aspect'    => '16:9',
            ];
        }

        // Pro extension point: lets the Pro plugin add Vimeo and other providers.
        // Filter receives (null, $url, $opts) and may return an array with the
        // same shape as the YouTube result above.
        $external = apply_filters('gawpg_video_resolver_parse', null, $url, $opts);
        if (is_array($external)) {
            return $external;
        }

        return null;
    }

    /**
     * Fetches the YouTube thumbnail URL and caches it 24h.
     */
    public static function cached_youtube_thumbnail(string $id): string {
        $cache_key = 'gawpg_thumb_yt_' . $id;
        $cached = get_transient($cache_key);
        if ($cached !== false) return (string) $cached;

        $url = "https://i.ytimg.com/vi/{$id}/maxresdefault.jpg";
        $resp = wp_remote_head($url, ['timeout' => 5]);
        if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) >= 400) {
            $url = "https://i.ytimg.com/vi/{$id}/hqdefault.jpg";
        }

        set_transient($cache_key, $url, DAY_IN_SECONDS);
        return $url;
    }
}
