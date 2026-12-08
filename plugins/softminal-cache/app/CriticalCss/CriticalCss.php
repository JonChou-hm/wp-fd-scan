<?php

namespace SoftminalCache\App\CriticalCss;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Css;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Critical CSS and used CSS, generated in the administrator's browser (G6).
 *
 * The CSS card loads sample pages of each kind (home, posts, pages, archives, products…) in hidden
 * frames, as a visitor sees them: a short-lived token in the address switches the request to a
 * logged-out view, with nothing cached and our own CSS changes left out. The browser keeps the rules
 * the page uses (and those on the first screen) and posts them here, per kind of page. This class
 * stores them: the critical CSS privately in the cache folder (it is inlined), the used copy of each
 * stylesheet as a public file.
 *
 * @phpstan-type Sheet array{href: string, file: string, bytes: int, original: int}
 * @phpstan-type Entry array{at: int, urls: list<string>, sheets: array<string, Sheet>, skipped: list<string>, critical: int}
 */
final class CriticalCss
{
    const OPTION = 'softminal_cache_css_data';

    const TOKEN = 'softminal_cache_css_token';

    /** Query argument that asks for the generator's view of a page. */
    const QUERY = 'softminal_cache_css';

    /** How long a generation token works. */
    const TOKEN_TTL = 1800;

    /** Largest critical CSS inlined into a page. */
    const MAX_CRITICAL = 150000;

    /** Sample pages per kind of page. */
    const SAMPLES = 2;

    /** @var bool|null */
    private static ?bool $generating = null;

    /**
     * Called as the plugin file loads: on a generator request, show the page as a visitor gets it.
     * Only ever lowers what the request may see (logged out), so a leaked token reveals nothing.
     */
    public static function beginGeneration(): void
    {
        if (!self::generating()) {
            return;
        }
        // The generator loads pages in frames; some plugins leave parts out of a framed page (FluentCart's
        // cart drawer checks Sec-Fetch-Dest). The generator must see exactly what a visitor's tab gets.
        $_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
        $_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
        add_filter('determine_current_user', static fn() => 0, PHP_INT_MAX);
        add_filter('show_admin_bar', '__return_false', PHP_INT_MAX);
        $logout = static function (): void {
            wp_set_current_user(0);
        };
        add_action('plugins_loaded', $logout, 0);
        add_action('init', $logout, 0);
        // Never stored as a page: it is the generator's view, not a visitor's.
        add_filter('softminal_cache_bypass', static fn() => 'CSS generator');
    }

    /**
     * Whether the current user may store generated CSS. It goes into every page as written, so on a
     * network it needs `unfiltered_html`, like the CDN address (a single site's admin can already add code).
     */
    public static function mayGenerate(): bool
    {
        return !is_multisite() || Edge::serverContext() || current_user_can('unfiltered_html');
    }

    /** Whether this request is the generator loading a page. */
    public static function generating(): bool
    {
        if (self::$generating === null) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token itself is the check
            $given  = isset($_GET[self::QUERY]) ? sanitize_text_field(wp_unslash((string) $_GET[self::QUERY])) : '';
            $stored = $given !== '' ? get_transient(self::TOKEN) : false;

            self::$generating = is_string($stored) && $stored !== '' && hash_equals($stored, $given);
        }

        return self::$generating;
    }

    /** @internal For tests. */
    public static function reset(): void
    {
        self::$generating = null;
    }

    /**
     * Start a generation: a fresh token and the pages to load with it.
     *
     * @return array{pages: list<array{key: string, label: string, url: string}>}
     */
    public static function start(): array
    {
        $token = wp_generate_password(32, false);
        set_transient(self::TOKEN, $token, self::TOKEN_TTL);

        $pages = [];
        foreach (self::samplePages() as $page) {
            $page['url'] = add_query_arg(self::QUERY, $token, $page['url']);
            $pages[]     = $page;
        }

        return ['pages' => $pages];
    }

    /** The token is no longer needed once every page was read. */
    public static function finish(): void
    {
        delete_transient(self::TOKEN);
    }

    /**
     * Sample pages of each kind this site has, with the key the pass will look them up by.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function samplePages(): array
    {
        $pages = [['key' => 'front', 'label' => __('Homepage', 'softminal-cache'), 'url' => home_url('/')]];

        $blog = (int) get_option('page_for_posts');
        if (get_option('show_on_front') === 'page' && $blog > 0) {
            $pages[] = ['key' => 'blog', 'label' => __('Blog page', 'softminal-cache'), 'url' => (string) get_permalink($blog)];
        }

        $front = (int) get_option('page_on_front');
        $types = ['post' => __('Posts', 'softminal-cache'), 'page' => __('Pages', 'softminal-cache')];
        if (post_type_exists('product')) {
            $types['product'] = __('Products', 'softminal-cache');
        }
        foreach ($types as $type => $label) {
            $ids = get_posts([
                'post_type' => $type, 'post_status' => 'publish', 'numberposts' => self::SAMPLES + 2, 'fields' => 'ids',
                'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true,
            ]);
            // The homepage and blog page are their own kinds.
            $ids = array_slice(array_values(array_diff(array_map('intval', (array) $ids), [$front, $blog])), 0, self::SAMPLES);
            foreach ($ids as $id) {
                $link = get_permalink((int) $id);
                if (is_string($link) && $link !== '') {
                    $pages[] = ['key' => 'single-' . $type, 'label' => $label, 'url' => $link];
                }
            }
        }

        $terms = get_terms(['taxonomy' => 'category', 'number' => self::SAMPLES, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => true]);
        foreach (is_array($terms) ? $terms : [] as $term) {
            $link = get_term_link($term);
            if (is_string($link)) {
                $pages[] = ['key' => 'archive-category', 'label' => __('Category archives', 'softminal-cache'), 'url' => $link];
            }
        }

        if (function_exists('wc_get_page_permalink')) {
            $shop = wc_get_page_permalink('shop');
            if (is_string($shop) && $shop !== '' && $shop !== home_url('/')) {
                $pages[] = ['key' => 'archive-product', 'label' => __('Shop', 'softminal-cache'), 'url' => $shop];
            }
        }

        $hosts = array_map('strtolower', Config::hosts());
        $seen  = [];
        $kept  = [];
        foreach ($pages as $page) {
            $host = strtolower((string) wp_parse_url($page['url'], PHP_URL_HOST));
            if ($page['url'] !== '' && !isset($seen[$page['url']]) && in_array($host, $hosts, true)) {
                $seen[$page['url']] = true;
                $kept[]             = $page;
            }
        }

        return $kept;
    }

    /** The kind of page being built now, as the generator names it, or null for kinds it does not cover. */
    public static function currentTemplate(): ?string
    {
        if (is_front_page()) {
            return 'front';
        }
        if (is_home()) {
            return 'blog';
        }
        if (is_singular()) {
            $type = get_post_type();

            return is_string($type) ? 'single-' . sanitize_key($type) : null;
        }
        if (is_post_type_archive('product') || (function_exists('is_shop') && is_shop())) {
            return 'archive-product';
        }
        if (is_category()) {
            return 'archive-category';
        }

        return null;
    }

    /**
     * Store what the browser found for one kind of page.
     *
     * @param array<string, mixed> $payload {urls, critical, sheets: list<{href, used}>, skipped}
     * @return array{ok: bool, error?: string}
     */
    public static function save(string $key, array $payload): array
    {
        if (!preg_match('/^[a-z0-9_-]{1,60}$/', $key)) {
            return ['ok' => false, 'error' => 'Unknown kind of page.'];
        }
        $hosts = Config::hosts();
        $home  = home_url('/');

        $critical = self::cleanCss((string) ($payload['critical'] ?? ''));
        if (strlen($critical) > self::MAX_CRITICAL) {
            $critical = '';
        }

        $sheets = [];
        foreach (array_slice((array) ($payload['sheets'] ?? []), 0, 60) as $sheet) {
            if (!is_array($sheet)) {
                continue;
            }
            $href = self::normalize((string) ($sheet['href'] ?? ''), $home);
            // Only stylesheets of this site, which the pass can recognise and swap.
            $path = $href !== '' ? Assets::localFile($href, ['css'], $hosts) : null;
            $used = self::cleanCss((string) ($sheet['used'] ?? ''));
            if ($path === null || strlen($used) > Assets::MAX_BYTES) {
                continue;
            }
            $file = self::writeUsed($key, $href, $used);
            if ($file !== null) {
                $sheets[$href] = ['href' => $href, 'file' => $file, 'bytes' => strlen($used), 'original' => (int) filesize($path)];
            }
        }

        $urls = [];
        foreach (array_slice((array) ($payload['urls'] ?? []), 0, self::SAMPLES) as $url) {
            $url = esc_url_raw(remove_query_arg(self::QUERY, (string) $url));
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        $skipped = [];
        foreach (array_slice((array) ($payload['skipped'] ?? []), 0, 30) as $url) {
            $url = esc_url_raw((string) $url);
            if ($url !== '') {
                $skipped[] = $url;
            }
        }

        Files::ensureDir(Config::root() . 'css');
        if ($critical === '' || !Files::write(self::criticalFile($key), $critical)) {
            Files::delete(self::criticalFile($key));
            $critical = '';
        }

        $data            = self::data();
        $data['entries'][$key] = ['at' => time(), 'urls' => $urls, 'sheets' => $sheets, 'skipped' => array_values(array_unique($skipped)), 'critical' => strlen($critical)];
        $data['environment'] = self::environment();
        update_option(self::OPTION, $data, false);
        self::forgetMismatch($key);

        return ['ok' => true];
    }

    /**
     * Everything stored, by kind of page.
     *
     * @return array{entries: array<string, Entry>, environment: string}
     */
    public static function data(): array
    {
        $stored  = get_option(self::OPTION, []);
        $stored  = is_array($stored) ? $stored : [];
        $entries = isset($stored['entries']) && is_array($stored['entries']) ? $stored['entries'] : [];

        /** @var array<string, Entry> $entries */
        return ['entries' => $entries, 'environment' => isset($stored['environment']) ? (string) $stored['environment'] : ''];
    }

    /** @return Entry|null */
    public static function entry(string $key): ?array
    {
        return self::data()['entries'][$key] ?? null;
    }

    /** The critical CSS of a kind of page, or ''. */
    public static function critical(string $key): string
    {
        $file = self::criticalFile($key);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own file in the cache folder
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /** Delete everything generated. */
    public static function clear(): void
    {
        Files::deleteTree(Config::root() . 'css');
        Files::deleteTree(Assets::root() . 'used-css');
        delete_option(self::OPTION);
        Config::updateState(['css_mismatch' => []]);
    }

    /**
     * What the screen shows: each kind of page with when it was made and how much it saves, and whether
     * the theme or plugins changed since (then the screen asks to generate again).
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $data     = self::data();
        $mismatch = Config::state()['css_mismatch'] ?? [];
        $kinds    = [];
        foreach ($data['entries'] as $key => $entry) {
            $used = 0;
            $full = 0;
            foreach ($entry['sheets'] as $sheet) {
                $used += $sheet['bytes'];
                $full += $sheet['original'];
            }
            $kinds[] = [
                'key'      => $key,
                'at'       => $entry['at'],
                'urls'     => $entry['urls'],
                'critical' => $entry['critical'],
                'used'     => $used,
                'full'     => $full,
                'sheets'   => count($entry['sheets']),
                'skipped'  => $entry['skipped'],
                'outdated' => is_array($mismatch) && isset($mismatch[$key]),
            ];
        }

        return [
            'canGenerate' => self::mayGenerate(),
            'kinds'   => $kinds,
            'changed' => $data['entries'] !== [] && $data['environment'] !== self::environment(),
        ];
    }

    /** A page of this kind has a stylesheet the generator never saw: it is left alone, and the screen asks to generate again. */
    public static function noteMismatch(string $key): void
    {
        $mismatch = Config::state()['css_mismatch'] ?? [];
        $mismatch = is_array($mismatch) ? $mismatch : [];
        if (!isset($mismatch[$key])) {
            $mismatch[$key] = time();
            Config::updateState(['css_mismatch' => $mismatch]);
        }
    }

    /** The theme and plugins (with versions): when this changes, the stored CSS may be out of date. */
    public static function environment(): string
    {
        $theme   = wp_get_theme();
        $plugins = (array) get_option('active_plugins', []);
        sort($plugins);

        return md5(implode('|', [get_stylesheet(), get_template(), (string) $theme->get('Version'), implode(',', $plugins)]));
    }

    /** A stylesheet address as the pass and the browser both write it: absolute, no fragment. */
    public static function normalize(string $href, string $home): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES));
        if ($href === '') {
            return '';
        }

        return (string) strtok(Css::absoluteUrl($href, $home), '#');
    }

    /** CSS safe to write into a <style> block or a file: no way to close the block it sits in. */
    public static function cleanCss(string $css): string
    {
        $css = str_replace("\0", '', $css);

        return (string) preg_replace('~</(style)~i', '<\\\\/$1', $css);
    }

    private static function criticalFile(string $key): string
    {
        return Config::root() . 'css/critical-' . $key . '.css';
    }

    /** Write the used copy of one stylesheet for one kind of page; returns its public address. */
    private static function writeUsed(string $key, string $href, string $css): ?string
    {
        $name = $key . '-' . substr(hash('sha256', $href . '|' . $css), 0, 16) . '.css';
        $dir  = Assets::root() . 'used-css';
        Files::ensureDir(Assets::root(), false);
        Files::ensureDir($dir, false);
        // Older copies for the same page kind and stylesheet go; pages are purged after a generation.
        foreach ((array) glob($dir . '/' . $key . '-*.css') as $old) {
            if (is_string($old) && basename($old) !== $name && strpos((string) file_get_contents($old, false, null, 0, 300), '/* ' . md5($href) . ' */') === 0) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Our own produced file
                Files::delete($old);
            }
        }
        $code = '/* ' . md5($href) . ' */' . $css;

        return Files::write($dir . '/' . $name, $code) ? Assets::url() . 'used-css/' . $name : null;
    }

    private static function forgetMismatch(string $key): void
    {
        $mismatch = Config::state()['css_mismatch'] ?? [];
        if (is_array($mismatch) && isset($mismatch[$key])) {
            unset($mismatch[$key]);
            Config::updateState(['css_mismatch' => $mismatch]);
        }
    }
}
