<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Debug\Log;
use SoftminalCache\App\Multilingual\Multilingual;
use SoftminalCache\App\Preload\Preloader;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Removes stored pages: everything, one URL, or the URLs a post appears on.
 */
final class Purger
{
    public static function all(): void
    {
        Files::deleteTree(Config::root() . 'pages');
        Files::deleteTree(Config::root() . '404');
        Files::deleteTree(Config::root() . 'feeds');
        StaticCopies::purgeAll();
        UserCopies::purgeAll();
        Config::updateState(['last_purge' => time()]);
        Preloader::afterPurge();
        Log::purgedAll();

        do_action('softminal_cache_purged_all');
    }

    /**
     * Remove the cached copies of one URL (every scheme and slash variant).
     *
     * @param bool $paged Also remove /page/N/ copies under it (home, archives).
     */
    public static function url(string $url, bool $paged = false): void
    {
        // A logged-in user's private copy of any page may embed what changed, so those all go.
        if (Config::get()['logged_in_cache']) {
            UserCopies::purgeAll();
        }

        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $port = wp_parse_url($url, PHP_URL_PORT);
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if ($host === '') {
            return;
        }
        $host = $port ? $host . ':' . $port : $host;

        // First, and on its own: the web server sends this file without asking anything else.
        StaticCopies::deleteFor($host, $path, $paged);

        $file = Rules::cacheFile(Config::root(), $host, $path === '' ? '/' : $path, false);
        if ($file === null) {
            return;
        }

        $dir = dirname($file);
        Files::deletePagesIn($dir);
        // A URL that was cached as a 404 (or as a feed) must not keep that copy once it has content.
        foreach (Rules::sideFiles(Config::root(), $host, $path === '' ? '/' : $path) as $side) {
            Files::delete($side);
        }
        if ($paged) {
            Files::deleteTree($dir . '/page');
        }

        Log::purgedUrl($url);

        do_action('softminal_cache_purged_url', $url);
    }

    /** The post's page, the homepage, and the archives it is listed in. */
    public static function post(int $postId): void
    {
        $post = get_post($postId);
        if (!$post instanceof \WP_Post || !is_post_type_viewable($post->post_type) || wp_is_post_revision($post)) {
            return;
        }

        Log::beginPurge();
        $permalink = (string) get_permalink($post);
        if ($permalink !== '') {
            self::url($permalink);
        }

        self::url(home_url('/'), true);

        $postsPage = (int) get_option('page_for_posts');
        if ($postsPage) {
            $link = get_permalink($postsPage);
            if (is_string($link)) {
                self::url($link, true);
            }
        }

        $archive = get_post_type_archive_link($post->post_type);
        if (is_string($archive)) {
            self::url($archive, true);
        }

        foreach (get_object_taxonomies($post->post_type, 'objects') as $taxonomy) {
            if (!$taxonomy->public) {
                continue;
            }
            $terms = get_the_terms($post, $taxonomy->name);
            foreach (is_array($terms) ? $terms : [] as $term) {
                $link = get_term_link($term);
                if (is_string($link)) {
                    self::url($link, true);
                }
            }
        }

        self::url(get_author_posts_url((int) $post->post_author), true);

        // Pages the owner listed under Cache rules (a page that shows posts in a block, say).
        foreach (Config::get()['purge_urls'] as $path) {
            self::url(home_url($path));
        }
        // The same post in the other languages (its language switcher links here) and every language's homepage.
        foreach (Multilingual::purgeUrls($post) as $url) {
            self::url($url, true);
        }
        // Any feed (site, comments, category, author) can list this post; feed copies are opt-in and few.
        Files::deleteTree(Config::root() . 'feeds');
        Log::endPurge('post #' . $post->ID);

        // The pages that were just emptied are the ones visitors will ask for next.
        Preloader::prioritize(array_values(array_filter([$permalink, home_url('/')])));
    }
}
