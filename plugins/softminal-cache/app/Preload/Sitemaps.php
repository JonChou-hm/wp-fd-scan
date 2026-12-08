<?php

namespace SoftminalCache\App\Preload;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds the site's XML sitemap and reads the page addresses out of it.
 *
 * Sitemaps are fetched from the site itself, but they are still input: a plugin or a
 * misconfiguration could serve something huge or hostile, so parsing refuses DOCTYPEs and
 * entities, limits sizes and counts, and only ever keeps addresses on the site's own hosts.
 */
final class Sitemaps
{
    /** Biggest sitemap file read, in bytes. */
    const MAX_BYTES = 2097152;

    /** Sitemap files followed from an index. */
    const MAX_FILES = 50;

    /** Addresses kept in total. */
    const MAX_URLS = 2000;

    /**
     * Places a sitemap usually lives, most specific first. The key is the label shown to the user.
     *
     * @return list<array{0: string, 1: string}> [label, path]
     */
    public static function candidates(): array
    {
        return [
            ['Yoast sitemap', '/sitemap_index.xml'],
            ['Rank Math sitemap', '/sitemap_index.xml'],
            ['All in One SEO sitemap', '/sitemap.xml'],
            ['WordPress sitemap', '/wp-sitemap.xml'],
        ];
    }

    /**
     * Name for the sitemap at one of the usual paths, using what is installed to tell Yoast and
     * Rank Math apart (they share a path).
     *
     * @param list<string> $activeFolders Folders of the active plugins.
     */
    public static function label(string $path, array $activeFolders): string
    {
        if ($path === '/sitemap_index.xml') {
            if (in_array('wordpress-seo', $activeFolders, true) || in_array('wordpress-seo-premium', $activeFolders, true)) {
                return 'Yoast sitemap';
            }
            if (in_array('seo-by-rank-math', $activeFolders, true) || in_array('seo-by-rank-math-pro', $activeFolders, true)) {
                return 'Rank Math sitemap';
            }

            return 'Sitemap';
        }
        if ($path === '/sitemap.xml') {
            return in_array('all-in-one-seo-pack', $activeFolders, true) ? 'All in One SEO sitemap' : 'Sitemap';
        }

        return 'WordPress sitemap';
    }

    /**
     * Read one sitemap or sitemap index.
     *
     * @param list<string> $hosts Hosts the site answers on (lower case, with port when not default).
     * @return array{urls: list<string>, sitemaps: list<string>}|null Null when it is not a usable sitemap.
     */
    public static function parse(string $xml, array $hosts): ?array
    {
        if ($xml === '' || strlen($xml) > self::MAX_BYTES) {
            return null;
        }
        // No DOCTYPE means no entity tricks (billion laughs, external entities).
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        if (PHP_VERSION_ID < 80000) {
            libxml_disable_entity_loader(true); // phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated,PHPCompatibility.FunctionUse.RemovedFunctions.libxml_disable_entity_loaderDeprecated -- Needed on PHP 7.4 only; PHP 8 never loads external entities
        }
        $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            return null;
        }

        $root = strtolower($doc->getName());
        if ($root !== 'urlset' && $root !== 'sitemapindex') {
            return null;
        }

        $urls = [];
        $sitemaps = [];
        foreach ($doc->children() as $entry) {
            $loc = trim((string) ($entry->loc ?? ''));
            $clean = self::ownUrl($loc, $hosts);
            if ($clean === null) {
                continue;
            }
            if ($root === 'urlset') {
                $urls[] = $clean;
            } else {
                $sitemaps[] = $clean;
            }
            if (count($urls) >= self::MAX_URLS || count($sitemaps) >= self::MAX_FILES) {
                break;
            }
        }

        return ['urls' => array_values(array_unique($urls)), 'sitemaps' => array_values(array_unique($sitemaps))];
    }

    /**
     * An address only when it is a plain http(s) URL on one of the site's own hosts,
     * without credentials, fragments or odd characters.
     *
     * @param list<string> $hosts
     */
    public static function ownUrl(string $url, array $hosts): ?string
    {
        if ($url === '' || strlen($url) > 500 || preg_match('/[\x00-\x20\x7F"<>\\\\^`{|}]/', $url)) {
            return null;
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (!in_array($host, $hosts, true)) {
            return null;
        }

        return $url;
    }
}
