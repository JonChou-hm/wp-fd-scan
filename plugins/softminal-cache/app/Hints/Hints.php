<?php

namespace SoftminalCache\App\Hints;

use SoftminalCache\App\Audit\History;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Speed hints: connect early to other sites (preconnect, DNS prefetch), load chosen files first
 * (preload), and open the next page before the click (speculative loading).
 *
 * Everything goes through core: the hints through `wp_resource_hints` and `wp_preload_resources`, the
 * next-page rules through core's speculative loading (WordPress 6.8+), which this only configures. Older
 * WordPress gets a small hover-prefetch script instead. Nothing is on until chosen.
 */
final class Hints implements Module
{
    /** Most entries in each list. Too many hints compete with what the page really needs. */
    const MAX = 10;

    const MODES = ['auto', 'off', 'prefetch', 'prerender'];

    const EAGERNESS = ['auto', 'conservative', 'moderate', 'eager'];

    /** Hosts that serve fonts: a font is a CORS download, so their early connection needs `crossorigin`. */
    const FONT_HOSTS = ['fonts.gstatic.com', 'fonts.bunny.net'];

    /** What a preloaded file is, by extension: [as, type]. Anything else is not preloaded. */
    const FILE_TYPES = [
        'css'   => ['style', ''],
        'js'    => ['script', ''],
        'mjs'   => ['script', ''],
        'woff2' => ['font', 'font/woff2'],
        'woff'  => ['font', 'font/woff'],
        'ttf'   => ['font', 'font/ttf'],
        'otf'   => ['font', 'font/otf'],
        'jpg'   => ['image', ''],
        'jpeg'  => ['image', ''],
        'png'   => ['image', ''],
        'gif'   => ['image', ''],
        'webp'  => ['image', 'image/webp'],
        'avif'  => ['image', 'image/avif'],
        'svg'   => ['image', ''],
    ];

    public function id(): string
    {
        return 'hints';
    }

    public function label(): string
    {
        return __('Speed hints', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['preconnect' => [], 'dns_prefetch' => [], 'preload' => [], 'speculation' => 'auto', 'eagerness' => 'auto', 'speculation_exclusions' => []];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();

        $clean['preconnect']   = self::cleanList($input['preconnect'] ?? [], [self::class, 'origin']);
        $clean['dns_prefetch'] = self::cleanList($input['dns_prefetch'] ?? [], static function (string $line): ?string {
            $origin = self::origin($line);

            return $origin === null ? null : (string) substr($origin, (int) strpos($origin, '//') + 2);
        });
        $clean['preload'] = self::cleanList($input['preload'] ?? [], static fn(string $line): ?string => self::fileType($line) === null ? null : $line);
        $clean['speculation_exclusions'] = self::cleanList($input['speculation_exclusions'] ?? [], [self::class, 'pathPattern'], 20);

        foreach (['speculation' => self::MODES, 'eagerness' => self::EAGERNESS] as $key => $allowed) {
            if (isset($input[$key]) && in_array($input[$key], $allowed, true)) {
                $clean[$key] = $input[$key];
            }
        }

        return $clean;
    }

    /** Hints and next-page loading only add work the browser may skip; they cannot break a page. */
    public function needsCheck(array $before, array $after): bool
    {
        return false;
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('hints') === null || Compat::overlaps('speculation') === null;
    }

    public function isEnabled(array $settings): bool
    {
        return $this->options($settings) !== $this->defaults();
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = self::settings();

        if (Compat::overlaps('hints') === null) {
            if ($options['preconnect'] !== [] || $options['dns_prefetch'] !== []) {
                add_filter('wp_resource_hints', [$this, 'resourceHints'], 10, 2);
            }
            if ($options['preload'] !== []) {
                add_filter('wp_preload_resources', [$this, 'preloadResources']);
            }
        }

        if (Compat::overlaps('speculation') !== null) {
            return;
        }
        if (self::coreSpeculation()) {
            add_filter('wp_speculation_rules_configuration', [$this, 'speculationConfig'], 20);
            add_filter('wp_speculation_rules_href_exclude_paths', [$this, 'speculationExclusions']);
        } elseif (in_array($options['speculation'], ['prefetch', 'prerender'], true)) {
            add_action('wp_footer', [$this, 'printFallback'], 20);
        }
    }

    /** Whether this WordPress has speculative loading of its own (6.8+). */
    public static function coreSpeculation(): bool
    {
        return function_exists('wp_get_speculation_rules_configuration');
    }

    /**
     * @param mixed $urls What core and other plugins hint so far.
     * @param mixed $type The kind of hint core is printing.
     * @return array<int, mixed>
     */
    public function resourceHints($urls, $type): array
    {
        $urls    = is_array($urls) ? $urls : [];
        $options = self::settings();
        $own     = self::ownHosts();

        if ($type === 'preconnect') {
            foreach ($options['preconnect'] as $origin) {
                $host = (string) substr($origin, (int) strpos($origin, '//') + 2);
                if (in_array($host, $own, true)) {
                    continue;
                }
                $urls[] = in_array($host, self::FONT_HOSTS, true) ? ['href' => $origin, 'crossorigin'] : $origin;
            }
        } elseif ($type === 'dns-prefetch') {
            foreach ($options['dns_prefetch'] as $host) {
                if (!in_array($host, $own, true)) {
                    $urls[] = '//' . $host;
                }
            }
        }

        return $urls;
    }

    /**
     * @param mixed $resources What core and other plugins preload so far.
     * @return array<int, mixed>
     */
    public function preloadResources($resources): array
    {
        $resources = is_array($resources) ? $resources : [];
        foreach (self::settings()['preload'] as $url) {
            $type = self::fileType($url);
            if ($type === null) {
                continue;
            }
            $resource = ['href' => $url, 'as' => $type[0]];
            if ($type[1] !== '') {
                $resource['type'] = $type[1];
            }
            if ($type[0] === 'font') {
                $resource['crossorigin'] = 'anonymous';
            }
            $resources[] = $resource;
        }

        return $resources;
    }

    /**
     * Core's speculative loading, as chosen. Core's own "not for this visitor" (logged in, no pretty
     * permalinks) stays: a null configuration is never turned back on.
     *
     * @param mixed $config
     * @return array<string, string>|null
     */
    public function speculationConfig($config): ?array
    {
        $options = self::settings();
        if ($options['speculation'] === 'off' || !is_array($config)) {
            return null;
        }
        if ($options['speculation'] !== 'auto') {
            $config['mode'] = $options['speculation'];
        }
        if ($options['eagerness'] !== 'auto') {
            $config['eagerness'] = $options['eagerness'];
        }

        return $config;
    }

    /**
     * The paths never to open early: the chosen ones and the store's cart, checkout and account pages.
     *
     * @param mixed $paths
     * @return array<int, mixed>
     */
    public function speculationExclusions($paths): array
    {
        $paths = is_array($paths) ? $paths : [];

        return array_values(array_unique(array_merge($paths, self::settings()['speculation_exclusions'], self::storePaths())));
    }

    /** The hover-prefetch script for WordPress before 6.8. Never delayed: it is tiny and only reacts to the visitor. */
    public function printFallback(): void
    {
        if (is_user_logged_in()) {
            return;
        }
        $options = self::settings();
        $home    = self::relativePath(home_url('/'));
        $base    = [$home . 'wp-*.php', $home . 'wp-admin/*', self::relativePath(content_url('/')) . '*', self::relativePath(includes_url('/')) . '*'];
        $rules   = [];
        foreach (array_merge($base, $options['speculation_exclusions'], self::storePaths()) as $pattern) {
            // Chosen patterns are relative to the site's home, as with core's filter.
            $pattern = in_array($pattern, $base, true) ? $pattern : rtrim($home, '/') . $pattern;
            $rules[] = self::patternToRegex($pattern);
        }
        $eagerness = $options['eagerness'] === 'auto' ? 'moderate' : $options['eagerness'];

        wp_print_inline_script_tag(self::fallbackScript(array_values(array_unique($rules)), $eagerness), ['id' => 'softminal-cache-prefetch', 'data-no-delay' => true]);
    }

    /**
     * @param list<string> $rules Regular expressions (JavaScript syntax) of paths never fetched.
     */
    public static function fallbackScript(array $rules, string $eagerness): string
    {
        $config = (string) wp_json_encode(['x' => $rules, 'hover' => $eagerness !== 'conservative', 'wait' => $eagerness === 'eager' ? 0 : 65]);

        return '(function(c,d){var n=navigator.connection;if(n&&(n.saveData||/2g/.test(n.effectiveType||"")))return;'
            . 'var l=d.createElement("link");if(!l.relList||!l.relList.supports||!l.relList.supports("prefetch"))return;'
            . 'var x=c.x.map(function(s){return new RegExp(s)}),done={},t;'
            . 'function ok(a){if(a.origin!==location.origin||a.hasAttribute("download")||a.search||(a.target&&a.target!=="_self")||a.pathname===location.pathname)return false;'
            . 'for(var i=0;i<x.length;i++){if(x[i].test(a.pathname))return false}return true}'
            . 'function pick(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;return a&&ok(a)?a:null}'
            . 'function go(a){var u=a.href.split("#")[0];if(done[u])return;done[u]=1;var k=d.createElement("link");k.rel="prefetch";k.href=u;d.head.appendChild(k)}'
            . 'if(c.hover){d.addEventListener("mouseover",function(e){var a=pick(e);clearTimeout(t);if(a)t=setTimeout(function(){go(a)},c.wait)},{passive:true})}'
            . 'else{d.addEventListener("mousedown",function(e){var a=pick(e);if(a)go(a)},{passive:true})}'
            . 'd.addEventListener("touchstart",function(e){var a=pick(e);if(a)go(a)},{passive:true})})(' . $config . ',document);';
    }

    /**
     * Origins other sites that the latest speed audit saw the homepage load from, not chosen yet.
     *
     * @return list<string>
     */
    public static function suggested(): array
    {
        $run     = History::latest();
        $seen    = isset($run['signals']['origins']) && is_array($run['signals']['origins']) ? $run['signals']['origins'] : [];
        $chosen  = self::settings()['preconnect'];
        $own     = self::ownHosts();
        $suggest = [];
        foreach ($seen as $origin) {
            $origin = self::origin((string) $origin);
            if ($origin === null || in_array($origin, $chosen, true) || in_array((string) substr($origin, (int) strpos($origin, '//') + 2), $own, true)) {
                continue;
            }
            $suggest[] = $origin;
        }

        return array_slice(array_values(array_unique($suggest)), 0, 6);
    }

    /**
     * `https://host` from what someone typed: a host, an origin or a full address. Null when it is not
     * a public web host.
     */
    public static function origin(string $line): ?string
    {
        $line = trim($line);
        if ($line === '') {
            return null;
        }
        if (strpos($line, '//') === 0) {
            $line = 'https:' . $line;
        } elseif (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $line)) {
            $line = 'https://' . $line;
        }
        $parts  = parse_url($line); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP helper, also used by unit tests without WordPress
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)) {
            return null;
        }

        return $scheme . '://' . $host;
    }

    /**
     * What a file to preload is ([as, type]), or null when it is not a web address of a known kind.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function fileType(string $url): ?array
    {
        if (strlen($url) > 500 || preg_match('/[\s"\'<>\\\\]/', $url)) {
            return null;
        }
        $isPath = strpos($url, '/') === 0 && strpos($url, '//') !== 0;
        if (!$isPath && !preg_match('#^https?://[^/]+#i', $url)) {
            return null;
        }
        $path      = (string) parse_url($url, PHP_URL_PATH); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP helper, also used by unit tests without WordPress
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return self::FILE_TYPES[$extension] ?? null;
    }

    /** A path pattern for "never open early": starts with `/`, `*` is a wildcard. */
    public static function pathPattern(string $line): ?string
    {
        $line = trim($line);

        return preg_match('#^/[A-Za-z0-9\-._~/*%@!$&()+,;=:]*$#', $line) && strlen($line) <= 200 ? $line : null;
    }

    /** A path pattern (`*` wildcard) as an anchored regular expression for the fallback script. */
    public static function patternToRegex(string $pattern): string
    {
        return '^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$';
    }

    /**
     * The cleaned settings of this module as saved now.
     *
     * @return array{preconnect: list<string>, dns_prefetch: list<string>, preload: list<string>, speculation: string, eagerness: string, speculation_exclusions: list<string>}
     */
    public static function settings(): array
    {
        /** @var array{preconnect: list<string>, dns_prefetch: list<string>, preload: list<string>, speculation: string, eagerness: string, speculation_exclusions: list<string>} */
        return (new self())->options(Config::get());
    }

    /**
     * Cart, checkout and account pages of WooCommerce and Easy Digital Downloads, as patterns relative
     * to the home address. Opening them early can start a session or count a visit that never happened.
     *
     * @return list<string>
     */
    private static function storePaths(): array
    {
        $ids = [];
        if (function_exists('wc_get_page_id')) {
            foreach (['cart', 'checkout', 'myaccount'] as $page) {
                $ids[] = (int) wc_get_page_id($page);
            }
        }
        if (function_exists('edd_get_option')) {
            $ids[] = (int) edd_get_option('purchase_page');
        }

        $home  = rtrim(self::relativePath(home_url('/')), '/');
        $paths = [];
        foreach ($ids as $id) {
            $link = $id > 0 ? get_permalink($id) : false;
            if (!is_string($link)) {
                continue;
            }
            $path = self::relativePath($link);
            if ($home !== '' && strpos($path, $home . '/') === 0) {
                $path = substr($path, strlen($home));
            }
            if ($path !== '/' && $path !== '') {
                $paths[] = rtrim($path, '/') . '/*';
            }
        }

        return $paths;
    }

    /**
     * This site's host names, without ports: hinting at itself is pointless.
     *
     * @return list<string>
     */
    private static function ownHosts(): array
    {
        return array_map(static fn(string $host): string => strtolower((string) preg_replace('/:\d+$/', '', $host)), Config::hosts());
    }

    private static function relativePath(string $url): string
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);

        return $path === '' ? '/' : $path;
    }

    /**
     * @param mixed                     $input Text with a line per entry, or a list.
     * @param callable(string): ?string $clean Returns the cleaned entry, or null to drop it.
     * @return list<string>
     */
    private static function cleanList($input, callable $clean, int $max = self::MAX): array
    {
        $kept = [];
        foreach (ExclusionList::clean($input) as $line) {
            $value = $clean($line);
            if ($value !== null) {
                $kept[] = $value;
            }
        }

        return array_slice(array_values(array_unique($kept)), 0, $max);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function options(array $settings): array
    {
        $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
        $section = isset($modules[$this->id()]) && is_array($modules[$this->id()]) ? $modules[$this->id()] : [];

        return $this->sanitize($section);
    }
}
