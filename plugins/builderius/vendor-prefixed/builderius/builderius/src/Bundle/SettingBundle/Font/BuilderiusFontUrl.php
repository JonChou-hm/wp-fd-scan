<?php

namespace Builderius\Bundle\SettingBundle\Font;

/**
 * What a Font Manager entry's URL is, and what that makes the entry.
 *
 * An entry is one URL, and the URL alone decides how the entry behaves: which
 * fields are editable, what the toggle beside it is called, which notice sits
 * under it, and what reaches the page. Three kinds:
 *
 *   LOCAL_FILE         a relative path, or a URL on this site
 *   REMOTE_FILE        a font file on another domain
 *   REMOTE_STYLESHEET  anything else on another domain
 *
 * The kind is DERIVED, never stored. An entry that kept its own `type` field
 * would be wrong the moment someone edited the URL and the two disagreed -
 * which is the state a user would reach by pasting over a path, the commonest
 * edit there is.
 *
 * Both halves of the builder ask these questions: the panel to decide what to
 * disable, the registration listeners to decide what to emit. They must answer
 * identically, so there is one implementation and it lives in free.
 */
final class BuilderiusFontUrl
{
    public const LOCAL_FILE = 'local_file';
    public const REMOTE_FILE = 'remote_file';
    public const REMOTE_STYLESHEET = 'remote_stylesheet';

    /**
     * Extension => [the `format()` a @font-face names it by, the preload `type`].
     *
     * These two are not interchangeable and neither is guessable: `ttf` is
     * `truetype` to CSS and `font/ttf` to a preload, and `otf` is `opentype`
     * and `font/otf`. Getting either wrong is silent - the browser simply does
     * not use the file.
     */
    private const FORMATS = [
        'woff2' => ['woff2', 'font/woff2'],
        'woff' => ['woff', 'font/woff'],
        'ttf' => ['truetype', 'font/ttf'],
        'otf' => ['opentype', 'font/otf'],
    ];

    /**
     * Stylesheet host => the host its font FILES come from.
     *
     * Google is the one provider that splits them, and it is also the one
     * everybody uses: the CSS is served from fonts.googleapis.com and every
     * .woff2 it names from fonts.gstatic.com. A preconnect to the first alone
     * warms the wrong connection. Bunny, Typekit and Fontshare serve both from
     * one host, so they need no entry here.
     */
    private const FONT_HOSTS = [
        'fonts.googleapis.com' => 'fonts.gstatic.com',
    ];

    public static function classify(string $url, ?string $siteUrl = null): string
    {
        $url = trim($url);
        if ($url === '') {
            return self::LOCAL_FILE;
        }

        $host = self::hostOf($url);
        if ($host === '' || $host === self::hostOf($siteUrl ?? (string) home_url())) {
            return self::LOCAL_FILE;
        }

        return self::isFontFile($url) ? self::REMOTE_FILE : self::REMOTE_STYLESHEET;
    }

    /** Whether the URL names a font file, by its path's extension. */
    public static function isFontFile(string $url): bool
    {
        return isset(self::FORMATS[self::extension($url)]);
    }

    /** The path's extension, lowercased, with any query or fragment ignored. */
    public static function extension(string $url): string
    {
        $path = (string) preg_replace('/[?#].*$/', '', trim($url));

        return strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    }

    /** What `src: url(...) format(...)` should say, or null if the URL names no font file. */
    public static function format(string $url): ?string
    {
        return self::FORMATS[self::extension($url)][0] ?? null;
    }

    /** What `<link rel=preload type=...>` should say, or null. */
    public static function mimeType(string $url): ?string
    {
        return self::FORMATS[self::extension($url)][1] ?? null;
    }

    /** `scheme://host` for a preconnect, or '' when there is no host to connect to. */
    public static function origin(string $url): string
    {
        $parts = wp_parse_url(trim($url));
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $scheme = $parts['scheme'] ?? 'https';

        return $scheme . '://' . $parts['host'];
    }

    /**
     * Every origin worth warming for this URL, and whether each will be used to
     * fetch FONTS.
     *
     * The distinction is what decides `crossorigin`: a font is always fetched
     * in CORS mode, a stylesheet is not, and a preconnect whose mode does not
     * match the request it is warming opens a connection that goes unused.
     *
     * @return array<string, bool> origin => needs crossorigin
     */
    public static function preconnectOrigins(string $url): array
    {
        $origin = self::origin($url);
        if ($origin === '') {
            return [];
        }

        if (self::isFontFile($url)) {
            return [$origin => true];
        }

        $origins = [$origin => false];
        $host = self::hostOf($url);
        if (isset(self::FONT_HOSTS[$host])) {
            $scheme = wp_parse_url($url, PHP_URL_SCHEME) ?: 'https';
            $origins[$scheme . '://' . self::FONT_HOSTS[$host]] = true;
        }

        return $origins;
    }

    private static function hostOf(string $url): string
    {
        $host = wp_parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : '';
    }
}
