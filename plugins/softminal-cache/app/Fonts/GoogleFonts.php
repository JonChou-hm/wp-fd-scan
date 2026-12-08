<?php

namespace SoftminalCache\App\Fonts;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hosting Google Fonts on this site.
 *
 * A stylesheet from fonts.googleapis.com is downloaded once, together with the font files it lists
 * (only from fonts.gstatic.com), and saved in the public assets folder with the addresses rewritten
 * to the local copies. Nothing is downloaded while a page is being built: the page asks for the
 * download (a queue plus one WP-Cron event), keeps Google's link until the copy exists, and the page
 * cache is emptied when it does.
 *
 * Everything that decides what may be downloaded or written is plain functions here, so it can be
 * tested without a network. Only these two hosts, only `.woff2` paths, at most a few megabytes,
 * no redirects, and every file must really be a woff2 file.
 *
 * @phpstan-type Info array{url: string, preload: list<string>}
 * @phpstan-type Got array{body: string, type: string}
 * @phpstan-type Io array{get: callable(string, int): (array{body: string, type: string}|null), write: callable(string, string): bool, exists: callable(string): bool, dir: string, url: string}
 * @phpstan-type State array{queue: list<string>, failed: array<string, int>, error: string}
 */
final class GoogleFonts
{
    const CSS_HOST   = 'fonts.googleapis.com';
    const FILE_HOST  = 'fonts.gstatic.com';
    const FETCH_HOOK = 'softminal_cache_fonts_fetch';
    const LOCK       = 'softminal_cache_fonts_lock';
    const STATE_KEY  = 'fonts';

    /** Bump when the way copies are produced changes, so old ones are not reused. */
    const VERSION = 1;

    const MAX_CSS     = 262144;
    const MAX_FONT    = 2097152;
    const MAX_FILES   = 80;
    const PER_RUN     = 5;
    const QUEUE_MAX   = 20;
    const RETRY_AFTER = 3600;

    /** How many fonts are preloaded at most. */
    const MAX_PRELOAD = 3;

    /** A current browser, so Google answers with woff2 files. */
    const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    // ---------------------------------------------------------------------------------------
    // Plain functions (no WordPress)
    // ---------------------------------------------------------------------------------------

    /**
     * The one address a Google Fonts stylesheet is fetched from, or null when this is not one.
     * Only fonts.googleapis.com, only /css and /css2, no port or login part, plain characters.
     */
    public static function canonical(string $url): ?string
    {
        $url = trim(str_replace('&amp;', '&', $url));
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        if ($url === '' || strlen($url) > 2100) {
            return null;
        }

        $parts = parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This helper is plain PHP with no WordPress calls, so it can run anywhere and be tested alone
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'], $parts['path'])) {
            return null;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || strtolower($parts['host']) !== self::CSS_HOST
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || !in_array($parts['path'], ['/css', '/css2'], true)) {
            return null;
        }

        $query = $parts['query'] ?? '';
        if ($query === '' || preg_match('/[\x00-\x20"\'<>\\\\]/', $query) === 1) {
            return null;
        }

        return 'https://' . self::CSS_HOST . $parts['path'] . '?' . $query;
    }

    /** Whether the address has a `display` setting already. */
    public static function hasDisplay(string $url): bool
    {
        return preg_match('/[?&]display=/', $url) === 1;
    }

    /** Name (without extension) of the local copy of a stylesheet, which changes with the swap setting. */
    public static function key(string $canonical, bool $swap): string
    {
        return substr(hash('sha256', $canonical . '|' . ($swap ? 'swap' : 'plain') . '|' . self::VERSION), 0, 16);
    }

    /** Whether an address may be downloaded as a font file. */
    public static function validFontUrl(string $url): bool
    {
        return preg_match('~^https://' . preg_quote(self::FILE_HOST, '~') . '/[A-Za-z0-9/_.-]{1,300}\.woff2$~', $url) === 1 && strpos($url, '..') === false;
    }

    /**
     * Every font file a stylesheet uses, or null when it uses anything else (another host, an
     * embedded file, an odd address): such a stylesheet is not copied at all.
     *
     * @return list<string>|null
     */
    public static function fontFiles(string $css): ?array
    {
        // An @import (with or without url()) would pull in something we did not check.
        if (stripos($css, '@import') !== false || preg_match_all('/url\(\s*([^)]*?)\s*\)/i', $css, $found) === false) {
            return null;
        }
        $files = [];
        foreach ($found[1] as $raw) {
            $url = trim($raw, '\'" ');
            if (!self::validFontUrl($url)) {
                return null;
            }
            $files[$url] = true;
        }

        return array_keys($files);
    }

    /**
     * Point the stylesheet at the local copies, and (when asked) make text show at once.
     *
     * @param array<string, string> $map Google's address => local address.
     */
    public static function rewrite(string $css, array $map, bool $swap): string
    {
        $css = strtr($css, $map);

        return $swap ? self::swap($css) : $css;
    }

    /**
     * Give every `@font-face` that has no `font-display` (or has `auto`) the value `swap`. A choice
     * the author made on purpose (`block`, `fallback`, `optional`) is left alone.
     */
    public static function swap(string $css): string
    {
        return (string) preg_replace_callback('/@font-face\s*\{([^}]*)\}/i', static function (array $m): string {
            $body = $m[1];
            if (preg_match('/font-display\s*:\s*([a-z-]+)/i', $body, $display) === 1) {
                if (strtolower($display[1]) !== 'auto') {
                    return $m[0];
                }

                return '@font-face{' . (string) preg_replace('/font-display\s*:\s*auto/i', 'font-display:swap', $body) . '}';
            }

            return '@font-face{' . rtrim($body, "; \t\r\n") . ';font-display:swap}';
        }, $css);
    }

    /** Whether a style block has an `@font-face` that `swap()` would change. */
    public static function needsSwap(string $css): bool
    {
        return stripos($css, '@font-face') !== false && self::swap($css) !== $css;
    }

    /**
     * The fonts worth preloading: the Latin ones (what most pages show first), at most MAX_PRELOAD.
     * Without subset comments, the first fonts listed.
     *
     * @return list<string>
     */
    public static function preloadUrls(string $css): array
    {
        $latin = [];
        $all   = [];
        if (preg_match_all('~(/\*\s*([a-z0-9 -]+?)\s*\*/\s*)?@font-face\s*\{[^}]*?url\(\s*[\'"]?([^\'")\s]+)[\'"]?\s*\)~i', $css, $blocks, PREG_SET_ORDER) !== false) {
            foreach ($blocks as $block) {
                $all[$block[3]] = true;
                if (strtolower(trim($block[2])) === 'latin') {
                    $latin[$block[3]] = true;
                }
            }
        }
        $chosen = $latin !== [] ? $latin : $all;

        return array_slice(array_map('strval', array_keys($chosen)), 0, self::MAX_PRELOAD);
    }

    /**
     * Download a stylesheet and its fonts into a folder, rewritten to local addresses.
     *
     * The stylesheet is written last, so its existence means the whole set is there.
     *
     * @param Io $io How to fetch and write (the real ones in production, fakes in tests).
     * @return string|null Null on success, otherwise a short code: unreachable, invalid, font or save.
     */
    public static function build(string $canonical, bool $swap, array $io): ?string
    {
        $sheet = ($io['get'])($canonical, self::MAX_CSS);
        if ($sheet === null || stripos($sheet['type'], 'text/css') === false) {
            return 'unreachable';
        }

        $files = self::fontFiles($sheet['body']);
        if ($files === null || $files === [] || count($files) > self::MAX_FILES) {
            return 'invalid';
        }

        $map = [];
        foreach ($files as $remote) {
            $name = substr(hash('sha256', $remote), 0, 16) . '.woff2';
            if (!($io['exists'])($io['dir'] . $name)) {
                $font = ($io['get'])($remote, self::MAX_FONT);
                if ($font === null || substr($font['body'], 0, 4) !== 'wOF2') {
                    return 'font';
                }
                if (!($io['write'])($io['dir'] . $name, $font['body'])) {
                    return 'save';
                }
            }
            $map[$remote] = $io['url'] . $name;
        }

        return ($io['write'])($io['dir'] . self::key($canonical, $swap) . '.css', self::rewrite($sheet['body'], $map, $swap)) ? null : 'save';
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    /** Folder of the local copies, with a trailing slash. */
    public static function dir(): string
    {
        return Assets::root() . 'fonts/';
    }

    /**
     * The local copy of a stylesheet, when it has been made.
     *
     * @return Info|null
     */
    public static function local(string $canonical, bool $swap): ?array
    {
        $key  = self::key($canonical, $swap);
        $file = self::dir() . $key . '.css';
        if (!is_file($file)) {
            return null;
        }
        $css = file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file this plugin wrote in its own folder

        return ['url' => Assets::url() . 'fonts/' . $key . '.css', 'preload' => self::preloadUrls(is_string($css) ? $css : '')];
    }

    /** Ask for a stylesheet to be copied. Safe to call on every page build: it only records the wish. */
    public static function queue(string $canonical): void
    {
        $state = self::state();
        if (in_array($canonical, $state['queue'], true) || count($state['queue']) >= self::QUEUE_MAX) {
            return;
        }
        $failedAt = $state['failed'][sha1($canonical)] ?? 0;
        if ($failedAt > 0 && time() - $failedAt < self::RETRY_AFTER) {
            return;
        }

        $state['queue'][] = $canonical;
        self::save($state);
        self::schedule(5);
    }

    /** WP-Cron callback: copy a few queued stylesheets, then empty the page cache so pages use them. */
    public static function run(): void
    {
        if (get_transient(self::LOCK)) {
            return;
        }
        set_transient(self::LOCK, 1, 2 * MINUTE_IN_SECONDS);

        try {
            $swap  = !empty(Fonts::settings()['swap']);
            $state = self::state();
            $io    = self::io();
            $made  = false;
            $error = '';

            foreach (array_splice($state['queue'], 0, self::PER_RUN) as $canonical) {
                if (self::local($canonical, $swap) !== null) {
                    continue;
                }
                $code = self::build($canonical, $swap, $io);
                if ($code === null) {
                    $made = true;
                } else {
                    $error = $code;
                    $state['failed'][sha1($canonical)] = time();
                }
            }

            $state['failed'] = array_filter($state['failed'], static fn(int $at): bool => time() - $at < self::RETRY_AFTER);
            $state['error']  = $error;
            self::save($state);

            if ($made) {
                Purger::all();
            }
            if ($state['queue'] !== []) {
                self::schedule(10);
            }
        } finally {
            delete_transient(self::LOCK);
        }
    }

    /**
     * What the settings screen shows.
     *
     * @return array{hosted: int, pending: int, error: string}
     */
    public static function status(): array
    {
        $state = self::state();

        return [
            'hosted'  => count((array) glob(self::dir() . '*.css')),
            'pending' => count($state['queue']),
            'error'   => $state['error'],
        ];
    }

    /** @return State */
    private static function state(): array
    {
        $stored = Config::state()[self::STATE_KEY] ?? [];
        $stored = is_array($stored) ? $stored : [];
        $queue  = [];
        foreach (isset($stored['queue']) && is_array($stored['queue']) ? $stored['queue'] : [] as $url) {
            if (is_string($url) && self::canonical($url) === $url) {
                $queue[] = $url;
            }
        }
        $failed = [];
        foreach (isset($stored['failed']) && is_array($stored['failed']) ? $stored['failed'] : [] as $hash => $at) {
            $failed[(string) $hash] = (int) $at;
        }

        return ['queue' => $queue, 'failed' => $failed, 'error' => isset($stored['error']) && is_string($stored['error']) ? substr($stored['error'], 0, 20) : ''];
    }

    /** @param State $state */
    private static function save(array $state): void
    {
        Config::updateState([self::STATE_KEY => $state]);
    }

    private static function schedule(int $delay): void
    {
        if (!wp_next_scheduled(self::FETCH_HOOK)) {
            wp_schedule_single_event(time() + $delay, self::FETCH_HOOK);
        }
    }

    /**
     * The real way of fetching and writing.
     *
     * @return Io
     */
    private static function io(): array
    {
        Files::ensureDir(Assets::root(), false);
        Files::ensureDir(self::dir(), false);

        return [
            'get'    => [self::class, 'download'],
            'write'  => [Files::class, 'write'],
            'exists' => 'is_file',
            'dir'    => self::dir(),
            'url'    => Assets::url() . 'fonts/',
        ];
    }

    /**
     * One download from Google, without redirects and with a size limit. WordPress's "safe" request
     * also refuses addresses that point at this server or a private network.
     *
     * @return Got|null
     */
    public static function download(string $url, int $max): ?array
    {
        $address = self::canonical($url) ?? (self::validFontUrl($url) ? $url : null);
        if ($address === null) {
            return null;
        }

        $response = wp_safe_remote_get($address, [
            'timeout'             => 10,
            'redirection'         => 0,
            'limit_response_size' => $max + 1,
            'user-agent'          => self::USER_AGENT,
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $body = wp_remote_retrieve_body($response);
        if ($body === '' || strlen($body) > $max) {
            return null;
        }

        $type = wp_remote_retrieve_header($response, 'content-type');

        return ['body' => $body, 'type' => is_string($type) ? $type : ''];
    }
}
