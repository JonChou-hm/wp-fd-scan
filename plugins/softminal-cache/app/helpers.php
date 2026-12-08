<?php
/**
 * Public helpers for theme and plugin code.
 *
 * @package softminal-cache
 */

use SoftminalCache\App\Fragments\FragmentCache;

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('softminal_cache_fragment')) {
    /**
     * Keep the output of an expensive piece of a page and reuse it, also on pages the page cache can't
     * serve (logged-in users, carts, the admin). Emptied whenever the page cache is purged and when posts,
     * comments, menus or widgets change.
     *
     *     echo softminal_cache_fragment( 'popular-posts', function () {
     *         my_theme_popular_posts(); // Prints, or returns a string.
     *     }, array( 'ttl' => HOUR_IN_SECONDS ) );
     *
     * @param string               $key      A name for this piece, unique within the site.
     * @param callable             $callback Prints the piece, or returns it as a string.
     * @param array<string, mixed> $args {
     *     @type int    $ttl  Seconds to keep it, 60 to a week. Default an hour.
     *     @type string $vary Who shares a copy: 'none' (everyone), 'role' (guests share one, logged-in users
     *                        one per set of roles), 'user' (each user their own). Default 'role'.
     *     @type bool   $echo Also print it. Default false.
     * }
     * @return string The piece's HTML.
     */
    function softminal_cache_fragment(string $key, callable $callback, array $args = []): string
    {
        $html = FragmentCache::remember($key, $callback, $args);
        if (!empty($args['echo'])) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The callback's own output, as it printed it
        }

        return $html;
    }
}

if (!function_exists('softminal_cache_purge_fragments')) {
    /** Empty every stored fragment and widget of this site. */
    function softminal_cache_purge_fragments(): void
    {
        FragmentCache::purgeAll();
    }
}
