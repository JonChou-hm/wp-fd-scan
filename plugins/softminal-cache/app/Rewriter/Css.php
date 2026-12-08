<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Rewriter\CssMinifier as Minifier;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helpers for moving and shrinking stylesheets. Pure PHP, no WordPress calls.
 */
final class Css
{
    /**
     * Make every relative address inside a stylesheet absolute, so the stylesheet can be saved
     * somewhere else without its images, fonts and imports breaking.
     *
     * Addresses that already work from anywhere are left alone: absolute (`https://…`),
     * protocol-relative (`//…`), root-relative (`/…`), `data:` URIs and `#fragments`.
     */
    public static function absolutize(string $css, string $baseUrl): string
    {
        $css = (string) preg_replace_callback(
            '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\s"\']+))\s*\)/i',
            static function (array $m) use ($baseUrl): string {
                // Whichever form matched: bare is group 3, single quotes group 2, double quotes group 1 (groups after the match are absent).
                $ref = $m[3] ?? $m[2] ?? $m[1];

                return 'url("' . str_replace('"', '%22', self::resolve($ref, $baseUrl)) . '")';
            },
            $css
        );

        return (string) preg_replace_callback(
            '/@import\s+(?:"([^"]+)"|\'([^\']+)\')/i',
            static function (array $m) use ($baseUrl): string {
                $ref = $m[2] ?? $m[1];

                return '@import "' . str_replace('"', '%22', self::resolve($ref, $baseUrl)) . '"';
            },
            $css
        );
    }

    /**
     * The full address of a stylesheet as a browser on $pageUrl would request it, including
     * protocol-relative (`//host/…`) and root-relative (`/wp-content/…`) ones, which resolve() keeps as they are.
     */
    public static function absoluteUrl(string $href, string $pageUrl): string
    {
        $page = parse_url($pageUrl); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP, see resolve()
        if (!is_array($page) || !isset($page['scheme'], $page['host'])) {
            return $href;
        }
        if (strpos($href, '//') === 0) {
            return $page['scheme'] . ':' . $href;
        }
        if ($href !== '' && $href[0] === '/') {
            return $page['scheme'] . '://' . $page['host'] . (isset($page['port']) ? ':' . $page['port'] : '') . $href;
        }

        return self::resolve($href, $pageUrl);
    }

    /**
     * One address, resolved against the address of the stylesheet that contains it.
     */
    public static function resolve(string $ref, string $baseUrl): string
    {
        $ref = trim($ref);
        if ($ref === '' || $ref[0] === '#' || $ref[0] === '/' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref)) {
            return $ref;
        }

        $base = parse_url($baseUrl); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This helper is plain PHP with no WordPress calls, so it can run anywhere and be tested alone
        if (!is_array($base) || !isset($base['scheme'], $base['host'])) {
            return $ref;
        }

        // Keep ?query and #fragment (fonts use "font.eot?#iefix") out of the path arithmetic.
        $cut    = strcspn($ref, '?#');
        $path   = substr($ref, 0, $cut);
        $suffix = substr($ref, $cut);

        $dir      = substr((string) ($base['path'] ?? '/'), 0, (int) strrpos((string) ($base['path'] ?? '/'), '/') + 1);
        $segments = [];
        foreach (explode('/', $dir . $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }
        $resolved = implode('/', $segments);
        if ($resolved === '' || $resolved[0] !== '/') {
            $resolved = '/' . $resolved;
        }

        return $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '') . $resolved . $suffix;
    }

    /**
     * Minified CSS, or null when the minifier gave up. Small images and fonts are not embedded
     * into the stylesheet: that would make it bigger and stop them being cached on their own.
     */
    public static function minify(string $css): ?string
    {
        try {
            $minifier = new Minifier($css);
            $minifier->setImportExtensions([]);

            return $minifier->minify();
        } catch (\Throwable $error) {
            return null;
        }
    }
}
