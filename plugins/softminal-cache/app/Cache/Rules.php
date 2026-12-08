<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Request rules shared by the advanced-cache.php drop-in and the plugin.
 *
 * Pure PHP on purpose: the drop-in runs before WordPress loads, so nothing
 * here may call a WordPress function. Store and serve must agree exactly, so
 * both build the cache file path through cacheFile().
 */
final class Rules
{
    /** Tracking parameters that don't change the page; URLs differing only by these share a copy. */
    const IGNORED_QUERY = ['utm_*', 'fbclid', 'gclid', 'gbraid', 'wbraid', 'msclkid', 'mc_cid', 'mc_eid', '_ga', '_gl'];

    /** A request carrying any cookie starting with one of these gets a live page. */
    const BYPASS_COOKIES = [
        'wordpress_logged_in_',
        'wp-postpass_',
        'comment_author_',
        'wordpress_no_cache',
        'woocommerce_items_in_cart',
        'woocommerce_cart_hash',
        'wp_woocommerce_session_',
        'fct_cart_hash',
        'edd_items_in_cart',
    ];

    /** What marks a phone in a user agent, as in core's wp_is_mobile(). */
    const MOBILE_MARKERS = ['Mobile', 'Android', 'Silk/', 'Kindle', 'BlackBerry', 'Opera Mini', 'Opera Mobi'];

    /** Logged-in users' copies live at most this long, so the nonces on the page stay valid (they last 12 to 24 hours). */
    const USER_LIFETIME = 21600;

    /**
     * Count one visit for the Dashboard's hit ratio: one byte appended to an hourly file, so the count is
     * the file size and nothing has to be read or locked. Pure PHP: this runs before WordPress loads.
     *
     * @param string $root Cache root.
     * @param string $kind `h` for a page served from the cache, `m` for one WordPress had to build.
     */
    public static function count(string $root, string $kind): void
    {
        $dir = rtrim($root, '/\\') . '/stats/';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Runs before WordPress; a failure must never stop the page
            return;
        }
        @file_put_contents($dir . $kind . '-' . gmdate('YmdH'), '1', FILE_APPEND); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- See above
    }

    /**
     * Whether a request comes from this plugin's own preloader, which is not a visitor.
     *
     * @param array<string, mixed> $server
     */
    public static function isOwnVisit(array $server): bool
    {
        $agent = isset($server['HTTP_USER_AGENT']) && is_string($server['HTTP_USER_AGENT']) ? $server['HTTP_USER_AGENT'] : '';

        return strpos($agent, 'Softminal-Cache-Preload') === 0;
    }

    /** Cookie prefix WordPress uses for the logged-in session. */
    const LOGIN_COOKIE_PREFIX = 'wordpress_logged_in_';

    /** Path segments that are never pages (any `.php` segment is never a page either). */
    const BYPASS_PATHS = ['wp-admin', 'wp-json'];

    /**
     * Why this request must not be served from or stored to the cache, or null.
     *
     * @param array<string, mixed> $server  $_SERVER
     * @param array<string, mixed> $cookies $_COOKIE
     * @param array<string, mixed> $config  Runtime config (Config::runtime()).
     */
    public static function bypassReason(array $server, array $cookies, array $config): ?string
    {
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET' && $method !== 'HEAD') {
            return 'method';
        }

        $host = self::host($server);
        if ($host === '' || !in_array($host, (array) ($config['hosts'] ?? []), true)) {
            return 'host';
        }

        [$path, $query] = self::splitUri((string) ($server['REQUEST_URI'] ?? '/'));

        $ignored = array_key_exists('ignored_params', $config) ? (array) $config['ignored_params'] : self::IGNORED_QUERY;
        if ($query !== '' && !self::onlyIgnoredQuery($query, $ignored)) {
            return 'query';
        }

        $lower = strtolower($path);
        // Whole segments only: /blog/wp-admin/ and /index.php/post/ stay live, /blog/wp-admin-guide/ is a page.
        foreach (explode('/', strtolower(rawurldecode($path))) as $segment) {
            if (in_array($segment, self::BYPASS_PATHS, true) || substr($segment, -4) === '.php') {
                return 'path';
            }
        }
        if (self::isFeedPath($lower) && empty($config['cache_404_feeds'])) {
            return 'path';
        }
        $last = (string) substr($lower, (int) strrpos($lower, '/') + 1);
        if (strpos($last, '.') !== false && preg_match('/\.html?$/', $last) !== 1) {
            return 'file';
        }

        $prefixes = array_merge(self::BYPASS_COOKIES, array_map('strval', (array) ($config['cookies'] ?? [])));
        if (!empty($config['logged_in_cache'])) {
            // The logged-in cookie no longer means "live page": it selects that user's own copies,
            // but only if it is this site's cookie and looks like a real, unexpired session.
            $prefixes = array_values(array_diff($prefixes, [self::LOGIN_COOKIE_PREFIX]));
            foreach (array_keys($cookies) as $name) {
                if (strpos((string) $name, self::LOGIN_COOKIE_PREFIX) === 0 && ($name !== (string) ($config['login_cookie'] ?? '') || self::userKey($cookies, $config) === null)) {
                    return 'cookie';
                }
            }
        }
        foreach (array_keys($cookies) as $name) {
            foreach ($prefixes as $prefix) {
                if ($prefix !== '' && strpos((string) $name, $prefix) === 0) {
                    return 'cookie';
                }
            }
        }

        foreach ((array) ($config['exclusions'] ?? []) as $pattern) {
            if (self::matches($path, (string) $pattern)) {
                return 'excluded';
            }
        }

        $agent = isset($server['HTTP_USER_AGENT']) && is_string($server['HTTP_USER_AGENT']) ? $server['HTTP_USER_AGENT'] : '';
        if ($agent !== '') {
            foreach ((array) ($config['user_agents'] ?? []) as $part) {
                if ((string) $part !== '' && stripos($agent, (string) $part) !== false) {
                    return 'agent';
                }
            }
        }

        return null;
    }

    /**
     * How long a page's copy stays fresh: the first lifetime rule whose pattern matches the path,
     * otherwise the site's lifetime. Patterns work like exclusions.
     *
     * @param array<string, mixed> $config
     */
    public static function lifetimeFor(string $path, array $config): int
    {
        foreach ((array) ($config['lifetime_rules'] ?? []) as $rule) {
            if (is_array($rule) && isset($rule['pattern'], $rule['lifetime']) && self::matches($path, (string) $rule['pattern'])) {
                return max(0, (int) $rule['lifetime']);
            }
        }

        return (int) ($config['lifetime'] ?? 0);
    }

    /**
     * Absolute path of the cached copy for a request, or null when the URL
     * can't be mapped safely (odd characters, traversal, too deep).
     */
    public static function cacheFile(string $root, string $host, string $path, bool $https, bool $mobile = false): ?string
    {
        // Labels must start and end with a letter or digit: no "..", no leading dot.
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:[0-9]{1,5})?$/', $host)) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/')), static function (string $s): bool {
            return $s !== '';
        }));
        if (count($segments) > 20) {
            return null;
        }
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || !preg_match('/^[A-Za-z0-9._~%-]{1,150}$/', $segment)) {
                return null;
            }
        }

        // "%e2%82%ac" (what WordPress prints in links) and "%E2%82%AC" (what a browser types) are the same address:
        // one spelling, or a purge would miss the copy stored under the other.
        $segments = array_map(static function (string $segment): string {
            return (string) preg_replace_callback('/%[0-9a-f]{2}/i', static fn(array $m): string => strtoupper($m[0]), $segment);
        }, $segments);

        // "/foo/index.html" would otherwise name the folder that "/foo/" stores its copy in; a comma cannot appear in a segment.
        $last = count($segments) - 1;
        if ($last >= 0 && preg_match('/\.html?$/i', $segments[$last]) === 1) {
            $segments[$last] .= ',d';
        }

        $dir = rtrim($root, '/') . '/pages/' . str_replace(':', '_', $host);
        if ($segments) {
            $dir .= '/' . implode('/', $segments);
        }

        $noSlash = $path !== '' && $path !== '/' && substr($path, -1) !== '/';
        $name = 'index' . ($https ? '-https' : '') . ($noSlash ? '-ns' : '') . ($mobile ? '-mobile' : '') . '.html';

        return $dir . '/' . $name;
    }

    /**
     * Whether this is Revalidator's own request, which must reach WordPress instead of
     * being answered from the cache. Needs the secret from the runtime config.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $config Runtime config.
     */
    public static function isRebuild(array $server, array $config): bool
    {
        $key   = (string) ($config['rebuild_key'] ?? '');
        $given = $server['HTTP_X_SOFTMINAL_REBUILD'] ?? null;

        return strlen($key) >= 32 && is_string($given) && hash_equals($key, $given);
    }

    /**
     * The key that selects one logged-in session's private copies: a hash of the whole
     * logged-in cookie, which only that session's browser holds. Null when there is no
     * usable cookie (missing, malformed or past its own expiry).
     *
     * The drop-in cannot check the cookie's signature (WordPress isn't loaded), so a forged
     * cookie yields a key for which no copies exist; copies are only ever created for
     * sessions WordPress has validated (see Store).
     *
     * @param array<string, mixed> $cookies $_COOKIE
     * @param array<string, mixed> $config  Runtime config.
     */
    public static function userKey(array $cookies, array $config, ?int $now = null): ?string
    {
        $name  = (string) ($config['login_cookie'] ?? '');
        $value = $name !== '' ? ($cookies[$name] ?? null) : null;
        if (!is_string($value) || strlen($value) > 500) {
            return null;
        }

        // username|expiration|token|hmac, as WordPress writes it.
        if (!preg_match('/^[^|]{1,60}\|(\d{9,12})\|[A-Za-z0-9]{10,64}\|[a-f0-9]{64}$/', $value, $m) || (int) $m[1] < ($now ?? time())) {
            return null;
        }

        // Keyed with a secret derived from WordPress's salts (Config::userSalt()), so rotating the salts orphans
        // every stored copy. A runtime file written before that secret existed falls back to a plain hash.
        $salt = (string) ($config['user_salt'] ?? '');

        return $salt !== '' ? hash_hmac('sha256', $value, $salt) : hash('sha256', $value);
    }

    /** The cache root that holds one logged-in session's copies. */
    public static function userRoot(string $root, string $key): string
    {
        return rtrim($root, '/') . '/users/' . $key;
    }

    /** Paths like /feed/, /feed/atom/, /category/news/feed/ or /comments/feed/. */
    public static function isFeedPath(string $path): bool
    {
        return (bool) preg_match('#/feed(/|$)#i', $path);
    }

    /** Folder (inside the cache root) for copies that are not ordinary pages. */
    const SIDE_FOLDERS = ['404' => '.html', 'feeds' => '.xml'];

    /**
     * Where the 404 copy or the feed copy of a request is kept: one flat folder per
     * kind, named by a hash of the matching page path, so random URLs can never
     * create folder trees and the 404 folder can be capped.
     *
     * @param '404'|'feeds' $kind
     */
    public static function sideFile(string $root, string $kind, string $pageFile): string
    {
        return rtrim($root, '/') . '/' . $kind . '/' . sha1($pageFile) . self::SIDE_FOLDERS[$kind];
    }

    /**
     * Every file a URL's 404 or feed copy could be stored in (both schemes, with
     * and without the trailing slash, phone and desktop), to remove them all.
     *
     * @return list<string>
     */
    public static function sideFiles(string $root, string $host, string $path): array
    {
        $paths = array_unique([rtrim($path, '/') . '/', rtrim($path, '/') === '' ? '/' : rtrim($path, '/')]);
        $files = [];
        foreach ($paths as $variant) {
            foreach ([true, false] as $https) {
                foreach ([true, false] as $mobile) {
                    $page = self::cacheFile($root, $host, $variant, $https, $mobile);
                    if ($page !== null) {
                        $files[] = self::sideFile($root, '404', $page);
                        $files[] = self::sideFile($root, 'feeds', $page);
                    }
                }
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * The lock that marks a copy as "being rebuilt". Kept in one flat folder so
     * clean-up is trivial and nothing ever lands next to the pages.
     */
    public static function lockFile(string $root, string $cacheFile): string
    {
        return rtrim($root, '/') . '/locks/' . sha1($cacheFile) . '.lock';
    }

    /**
     * Lower-case host (with port) from the request. *
     * @param array<string, mixed> $server
     */
    public static function host(array $server): string
    {
        return strtolower(trim((string) ($server['HTTP_HOST'] ?? '')));
    }

    /**
     * Same test as WordPress's is_ssl(), so store and serve agree. *
     * @param array<string, mixed> $server
     */
    public static function isHttps(array $server): bool
    {
        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        if ($https === 'on' || $https === '1') {
            return true;
        }

        return (string) ($server['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * Same test as WordPress's wp_is_mobile() (minus its `wp_is_mobile` filter,
     * which cannot run before WordPress loads): the `Sec-CH-UA-Mobile` client hint
     * when the browser sends one, otherwise markers in the user agent. Store and
     * serve must agree with what WordPress builds the page for, so the plugin
     * also refuses to store a page when the two disagree (see Store).
     *
     * @param array<string, mixed> $server
     */
    public static function isMobile(array $server): bool
    {
        if (isset($server['HTTP_SEC_CH_UA_MOBILE'])) {
            return $server['HTTP_SEC_CH_UA_MOBILE'] === '?1';
        }

        $agent = (string) ($server['HTTP_USER_AGENT'] ?? '');
        if ($agent === '') {
            return false;
        }
        foreach (self::MOBILE_MARKERS as $marker) {
            if (strpos($agent, $marker) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Which copy of a page this request uses.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $config Runtime config.
     */
    public static function wantsMobileCopy(array $server, array $config): bool
    {
        return !empty($config['mobile_cache']) && self::isMobile($server);
    }

    /**
     * Path part of REQUEST_URI. *
     * @param array<string, mixed> $server
     */
    public static function path(array $server): string
    {
        return self::splitUri((string) ($server['REQUEST_URI'] ?? '/'))[0];
    }

    /**
     * Whether a path matches an exclusion. `*` is a wildcard and a trailing
     * slash is optional on both sides; a pattern starting with `~` is a regular
     * expression (case-insensitive, run against the path).
     *
     * A regular expression that cannot run (an error, or too much backtracking)
     * counts as a match: when unsure, the page is not cached.
     */
    public static function matches(string $path, string $pattern): bool
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return false;
        }

        if ($pattern[0] === '~') {
            $result = @preg_match(self::regex(substr($pattern, 1)), $path); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken saved pattern must not print warnings on every page view

            return $result !== 0;
        }

        $regex = '#^' . str_replace('\*', '.*', preg_quote(rtrim($pattern, '/'), '#')) . '/?$#i';
        // "/members/*" covers "/members" itself too.
        $base = substr($pattern, -2) === '/*' ? substr($pattern, 0, -2) : '';

        return (bool) preg_match($regex, rtrim($path, '/') === '' ? '/' : rtrim($path, '/'))
            || (bool) preg_match($regex, $path)
            || ($base !== '' && self::matches($path, $base));
    }

    /**
     * The PCRE pattern for the body of a `~regex` exclusion. A control character
     * is the delimiter because it cannot appear in a URL path or a saved pattern,
     * so the pattern needs no escaping.
     */
    public static function regex(string $body): string
    {
        return "\x01" . $body . "\x01i";
    }

    /** @return array{0: string, 1: string} path, query */
    private static function splitUri(string $uri): array
    {
        $parts = explode('?', $uri, 2);
        $path = $parts[0] === '' ? '/' : $parts[0];

        return [$path, $parts[1] ?? ''];
    }

    /**
     * When a request's query is made only of ignored parameters (`?utm_source=…`), the stored copy will be
     * served at the clean address to everyone, so WordPress must build it as if the query were absent:
     * nothing a theme echoes from the request can end up in the shared copy. Pure PHP, for the drop-in.
     *
     * @param array<string, mixed> $config
     */
    public static function forgetIgnoredQuery(array $config): void
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pure PHP before WordPress loads; only the parameter names are compared with a fixed list
        $query = isset($_SERVER['QUERY_STRING']) && is_string($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
        if ($query === '') {
            return;
        }
        $ignored = array_key_exists('ignored_params', $config) ? (array) $config['ignored_params'] : self::IGNORED_QUERY;
        if (!self::onlyIgnoredQuery($query, $ignored)) {
            return;
        }
        foreach (array_keys($_GET) as $name) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the names, to drop them
            unset($_REQUEST[$name]);
        }
        $_GET = [];
        $_SERVER['QUERY_STRING'] = '';
        if (isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only cut at the first "?"; nothing is read from it
            $_SERVER['REQUEST_URI'] = (string) strtok($_SERVER['REQUEST_URI'], '?');
        }
    }

    /** @param array<int|string, mixed> $ignoredParams Names, with a trailing `*` as prefix wildcard. */
    private static function onlyIgnoredQuery(string $query, array $ignoredParams): bool
    {
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $name = strtolower(rawurldecode(explode('=', $pair, 2)[0]));
            $ignored = false;
            foreach ($ignoredParams as $param) {
                $param = (string) $param;
                if ($name === $param || (substr($param, -1) === '*' && strpos($name, substr($param, 0, -1)) === 0)) {
                    $ignored = true;
                    break;
                }
            }
            if (!$ignored) {
                return false;
            }
        }

        return true;
    }
}
