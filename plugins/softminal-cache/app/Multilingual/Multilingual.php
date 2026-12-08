<?php

namespace SoftminalCache\App\Multilingual;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\Rules;
use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps multilingual sites (WPML, Polylang) correct with the page cache (R2, scoped):
 *
 * - Polylang's "Detect the browser language" redirects the bare homepage on the server, by the visitor's
 *   browser language or language cookie. A stored copy would send everyone the default language, so that one
 *   address is never stored (and any old copy is purged when the setting turns on). WPML's browser redirect
 *   runs in the browser, so cached pages keep it.
 * - Updating a post also purges its translations and every language's homepage.
 * - Preload adds every language's homepage, and what each language's own sitemap or homepage lists.
 *
 * Languages in a query (`?lang=fr`) are never cached at all: any query that is not a tracking parameter
 * bypasses the cache. Languages on their own domains are not cached either: the drop-in only serves the
 * site's own hosts.
 */
final class Multilingual
{
    /** Bypass reason sent in X-Softminal-Cache. */
    const REASON = 'language-redirect';

    /** State key that remembers whether the homepage redirect was on, to purge when it changes. */
    const STATE_KEY = 'language_redirect';

    /** Most languages handled; more than any real site has. */
    const MAX_LANGUAGES = 50;

    public function init(): void
    {
        add_filter('softminal_cache_bypass', [$this, 'bypass']);
        add_action('init', [$this, 'sync'], 20);
    }

    /**
     * @param mixed $reason
     * @return mixed
     */
    public function bypass($reason)
    {
        if (is_string($reason) && $reason !== '') {
            return $reason;
        }

        return self::redirectsHome() && self::isHomeRequest() ? self::REASON : $reason;
    }

    /** When the homepage redirect is turned on or off, the stored homepage goes. */
    public function sync(): void
    {
        $now    = self::redirectsHome() ? '1' : '';
        $before = (string) (Config::state()[self::STATE_KEY] ?? '');
        if ($now === $before) {
            return;
        }
        Config::updateState([self::STATE_KEY => $now]);
        Purger::url(home_url('/'));
    }

    /** Whether the multilingual plugin may redirect the bare homepage by browser language or cookie. */
    public static function redirectsHome(): bool
    {
        if (Compat::multilingual() !== 'polylang') {
            return false;
        }
        $options = get_option('polylang', []);

        return is_array($options) && !empty($options['browser']);
    }

    /** This request is for the homepage address itself (not /fr/ or any other page). */
    public static function isHomeRequest(): bool
    {
        $path = Rules::path($_SERVER); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the path is compared
        $home = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);

        return self::trail(rawurldecode($path)) === self::trail($home === '' ? '/' : $home);
    }

    /**
     * Every language's homepage, or nothing on a site with one language.
     *
     * @return list<string>
     */
    public static function languageHomes(): array
    {
        $kind  = Compat::multilingual();
        $homes = [];
        if ($kind === 'polylang' && function_exists('pll_languages_list') && function_exists('pll_home_url')) {
            $slugs = pll_languages_list(['fields' => 'slug']);
            foreach (is_array($slugs) ? $slugs : [] as $slug) {
                $homes[] = pll_home_url((string) $slug);
            }
        } elseif ($kind === 'wpml') {
            $languages = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API
            foreach (is_array($languages) ? array_keys($languages) : [] as $code) {
                $homes[] = apply_filters('wpml_permalink', home_url('/'), (string) $code, true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API
            }
        }

        return self::clean($homes);
    }

    /**
     * Addresses of the same post in the other languages.
     *
     * @return list<string>
     */
    public static function translationUrls(\WP_Post $post): array
    {
        $kind = Compat::multilingual();
        $ids  = [];
        if ($kind === 'polylang' && function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($post->ID);
            $ids = is_array($translations) ? array_values($translations) : [];
        } elseif ($kind === 'wpml') {
            $type = apply_filters('wpml_element_type', $post->post_type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API
            $trid = apply_filters('wpml_element_trid', null, $post->ID, $type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API
            $translations = $trid ? apply_filters('wpml_get_element_translations', null, $trid, $type) : null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public API
            foreach (is_array($translations) ? $translations : [] as $translation) {
                if (is_object($translation) && isset($translation->element_id)) {
                    $ids[] = $translation->element_id;
                }
            }
        }

        $urls = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || $id === (int) $post->ID) {
                continue;
            }
            $link = get_permalink($id);
            if (is_string($link)) {
                $urls[] = $link;
            }
        }

        return self::clean($urls);
    }

    /**
     * What an update to this post must also purge: its translations and every language's homepage.
     *
     * @return list<string>
     */
    public static function purgeUrls(\WP_Post $post): array
    {
        if (Compat::multilingual() === null) {
            return [];
        }

        return self::clean(array_merge(self::translationUrls($post), self::languageHomes()));
    }

    /**
     * @param array<int|string, mixed> $urls
     * @return list<string>
     */
    private static function clean(array $urls): array
    {
        $clean = [];
        foreach ($urls as $url) {
            if (is_string($url) && preg_match('#^https?://#i', $url)) {
                $clean[] = $url;
            }
        }

        return array_slice(array_values(array_unique($clean)), 0, self::MAX_LANGUAGES);
    }

    private static function trail(string $path): string
    {
        return rtrim($path, '/') . '/';
    }
}
