<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shows which of the site's own pages a list of never-cache patterns would
 * catch, so a pattern can be checked before it is saved.
 */
final class Exclusions
{
    /** How many recently changed pages are checked. */
    const SCAN = 500;

    /** How many matching URLs are listed. */
    const SHOW = 5;

    /**
     * @param list<string> $patterns Already cleaned with Config::sanitizeExclusions().
     * @return array{matches: int, urls: list<string>, scanned: int}
     */
    public static function preview(array $patterns): array
    {
        $paths = self::paths();

        $matches = 0;
        $urls = [];
        foreach ($paths as $path) {
            foreach ($patterns as $pattern) {
                if (Rules::matches($path, $pattern)) {
                    ++$matches;
                    if (count($urls) < self::SHOW) {
                        $urls[] = $path;
                    }
                    break;
                }
            }
        }

        return ['matches' => $matches, 'urls' => $urls, 'scanned' => count($paths)];
    }

    /**
     * Paths of the homepage and the most recently changed public pages.
     *
     * @return list<string>
     */
    private static function paths(): array
    {
        $paths = [(string) (wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/')];

        $ids = get_posts([
            'post_type'        => array_values(get_post_types(['public' => true])),
            'post_status'      => 'publish',
            'posts_per_page'   => self::SCAN,
            'orderby'          => 'modified',
            'order'            => 'DESC',
            'fields'           => 'ids',
            'no_found_rows'    => true,
        ]);

        foreach ($ids as $id) {
            $path = wp_parse_url((string) get_permalink((int) $id), PHP_URL_PATH);
            if (is_string($path) && $path !== '') {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }
}
