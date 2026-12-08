<?php

namespace SoftminalCache\App\Audit;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Cache\ServerRules;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Images\Formats;
use SoftminalCache\App\PageSpeed\PageSpeed;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The audit: which pages to look at, how fast the server answers a visitor, and putting the browser's
 * measurements together into a stored run with a score and the fixes still open.
 *
 * The browser half measures a hidden frame per page (see resources/admin/audit.js). The frame is loaded
 * as the signed-in administrator, who never gets a cached page, so the server's own answer time is
 * measured here as an anonymous visitor, and the page load is the server answer plus the browser's
 * time from first byte to the load event.
 */
final class Runner
{
    const STATE_KEY = 'audit_intro_dismissed';

    /** Files that only exist because an administrator is looking (the admin bar) never count. */
    const IGNORED_FILES = ['admin-bar', 'dashicons'];

    /**
     * The pages to measure.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function pages(): array
    {
        $pages = [['key' => 'home', 'label' => __('Homepage', 'softminal-cache'), 'url' => home_url('/')]];

        foreach (['post', 'page'] as $type) {
            $ids  = get_posts(['post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true]);
            $link = $ids ? get_permalink((int) $ids[0]) : false;
            if (is_string($link) && $link !== '') {
                $pages[] = ['key' => 'post', 'label' => $type === 'post' ? __('A post', 'softminal-cache') : __('A page', 'softminal-cache'), 'url' => $link];
                break;
            }
        }

        $terms = get_terms(['taxonomy' => 'category', 'number' => 1, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => true]);
        if (is_array($terms) && isset($terms[0])) {
            $link = get_term_link($terms[0]);
            if (is_string($link)) {
                $pages[] = ['key' => 'archive', 'label' => __('An archive', 'softminal-cache'), 'url' => $link];
            }
        }

        if (function_exists('wc_get_page_permalink')) {
            $shop = wc_get_page_permalink('shop');
            if (is_string($shop) && $shop !== '') {
                $pages[] = ['key' => 'shop', 'label' => __('Shop page', 'softminal-cache'), 'url' => $shop];
            }
        }

        $own = [];
        foreach ($pages as $page) {
            if (!isset($own[$page['url']]) && in_array(strtolower((string) wp_parse_url($page['url'], PHP_URL_HOST)), array_map('strtolower', Config::hosts()), true)) {
                $own[$page['url']] = $page;
            }
        }

        return array_values($own);
    }

    /**
     * How long the server takes to start answering a visitor who is not logged in, in milliseconds.
     * The first request may build the page; the second shows what a visitor gets from the cache.
     *
     * @return array{first: int, second: int}
     */
    public static function serverResponse(): array
    {
        $times = [];
        for ($i = 0; $i < 2; ++$i) {
            $times[] = self::timeToFirstByte(home_url('/'));
        }

        return ['first' => $times[0], 'second' => $times[1]];
    }

    /**
     * Put the browser's measurements together into one stored run.
     *
     * @param array<int, mixed> $pages   Per page: loadMs (first byte to load event), weight (bytes), requests, lcp (ms).
     * @param mixed             $signals What the homepage showed (see Findings::cleanSignals()).
     * @return array<string, mixed> The run.
     */
    public static function finish(array $pages, $signals): array
    {
        $server = self::serverResponse();
        $load   = [];
        $weight = [];
        $reqs   = [];
        $lcp    = [];
        foreach (array_slice($pages, 0, 6) as $page) {
            if (!is_array($page)) {
                continue;
            }
            $loadMs = self::number($page['loadMs'] ?? 0, 120000);
            if ($loadMs > 0) {
                $load[]   = $server['second'] + $loadMs;
                $weight[] = self::number($page['weight'] ?? 0, 200000000);
                $reqs[]   = self::number($page['requests'] ?? 0, 5000);
                $lcp[]    = self::number($page['lcp'] ?? 0, 120000);
            }
        }

        $average = static fn(array $values): int => $values === [] ? 0 : (int) round(array_sum($values) / count($values));
        $signals = array_merge(Findings::cleanSignals($signals), self::serverSignals());

        $measured = ['server' => $server['second'], 'load' => $average($load), 'weight' => $average($weight), 'requests' => $average($reqs)];
        $found    = self::evaluate($signals);
        $score    = Score::total($measured, $found['applicable'], $found['passed']);

        $run = [
            'at'       => time(),
            'score'    => $score,
            'label'    => self::label(),
            'server'   => $server['second'],
            'load'     => $measured['load'],
            'weight'   => $measured['weight'],
            'requests' => $measured['requests'],
            'lcp'      => $average($lcp),
            'signals'  => $signals,
        ];
        History::add($run);

        return $run;
    }

    /**
     * What the dashboard shows: the latest score, the fixes still open now, and the history.
     *
     * @return array<string, mixed>
     */
    public static function state(): array
    {
        $runs   = History::all();
        $latest = $runs === [] ? null : end($runs);
        $before = null;
        if (count($runs) > 1) {
            $first  = $runs[0];
            $before = ['at' => $first['at'], 'score' => $first['score'], 'server' => $first['server'], 'load' => $first['load'], 'weight' => $first['weight'], 'requests' => $first['requests'], 'lcp' => $first['lcp']];
        }

        $found = null;
        if ($latest !== null) {
            $found = self::evaluate(Findings::cleanSignals($latest['signals']));
        }

        $fixes = $found === null ? [] : self::withGoogle($found['open']);

        $chart = [];
        foreach (array_slice($runs, -8) as $run) {
            $chart[] = ['at' => $run['at'], 'score' => $run['score'], 'label' => $run['label']];
        }

        return [
            'latest'    => $latest === null ? null : [
                'at' => $latest['at'], 'score' => $latest['score'], 'level' => Score::level($latest['score']),
                'server' => $latest['server'], 'load' => $latest['load'], 'weight' => $latest['weight'], 'requests' => $latest['requests'], 'lcp' => $latest['lcp'],
            ],
            'before'    => $before,
            'fixes'     => $fixes,
            'done'      => $found === null ? [] : $found['done'],
            'handled'   => $found === null ? [] : $found['handled'],
            'history'   => $chart,
            'dismissed' => (bool) (Config::state()[self::STATE_KEY] ?? false),
            'now'       => time(),
        ];
    }

    /**
     * Recommended fixes with Google's word on them: each open fix Google's newest result also flagged
     * gets its saving, and fixes only Google found (the local audit saw nothing) join the list under
     * Google's title, so there is one list to act on.
     *
     * @param list<array<string, mixed>> $open
     * @return list<array<string, mixed>>
     */
    private static function withGoogle(array $open): array
    {
        $google = PageSpeed::flagged();
        if ($google === []) {
            return $open;
        }
        $fixes = [];
        foreach ($open as $fix) {
            $fixes[] = $fix + ['google' => $google[$fix['id']] ?? null];
        }
        $listed = array_column($open, 'id');
        foreach (self::evaluate(Findings::allSignals())['open'] as $fix) {
            if (isset($google[$fix['id']]) && !in_array($fix['id'], $listed, true)) {
                $fixes[] = ['title' => $google[$fix['id']]['title']] + $fix + ['google' => $google[$fix['id']]];
            }
        }

        return $fixes;
    }

    /**
     * The checks for this site now (settings, what other plugins handle, what the server can do).
     *
     * @param array<string, mixed> $signals Cleaned signals (Findings::cleanSignals()).
     * @return array{open: list<array<string, mixed>>, done: list<string>, handled: list<array{id: string, title: string, by: string}>, applicable: array<string, int>, passed: list<string>}
     */
    public static function evaluate(array $signals): array
    {
        /** @var array{renderBlockingScripts: int, unminifiedScripts: int, unminifiedStyles: int, imagesNotLazy: int, imagesNoSize: int, googleFonts: int, emoji: bool, origins: list<string>, staticCached: bool|null, compressed: bool|null, cacheOpen: bool|null} $signals */
        return Findings::evaluate(Config::get(), $signals, self::canWebp(), self::locked(), ServerRules::canWrite());
    }

    /**
     * What the server really sends for a static file every site has (core's jQuery), asked as a visitor
     * would: whether browsers are told to keep it for at least a week, and whether it comes compressed.
     * Null for each when the file could not be fetched.
     *
     * @return array{staticCached: bool|null, compressed: bool|null, cacheOpen: bool|null}
     */
    public static function serverSignals(): array
    {
        $open = self::cacheFolderOpen();
        $verify   = apply_filters('https_local_ssl_verify', false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
        $response = wp_safe_remote_get(includes_url('js/jquery/jquery.min.js'), [
            'timeout'     => 10,
            'redirection' => 2,
            'sslverify'   => $verify,
            'decompress'  => false,
            'headers'     => ['Accept-Encoding' => 'gzip, br'],
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return ['staticCached' => null, 'compressed' => null, 'cacheOpen' => $open];
        }

        $header = static function (string $name) use ($response): string {
            $value = wp_remote_retrieve_header($response, $name);

            return is_array($value) ? implode(', ', $value) : (string) $value;
        };

        return self::readHeaders($header('cache-control'), $header('expires'), $header('content-encoding'), time()) + ['cacheOpen' => $open];
    }

    /** A small text file in the cache folder, asked for as a visitor: it must not open. */
    const DENY_CHECK_FILE = 'deny-check.txt';

    /**
     * Whether the cache folder can be read from the web: true when the test file comes back, false when
     * the server refuses it, null when it could not be tested (folder outside wp-content, file not written,
     * no clear answer).
     */
    public static function cacheFolderOpen(): ?bool
    {
        $content = untrailingslashit((string) WP_CONTENT_DIR);
        $root    = Config::root();
        if (strpos($root, $content . '/') !== 0) {
            return null;
        }
        $token = 'softminal-cache deny check ' . substr(md5((string) wp_salt('auth')), 0, 12);
        if (!Files::write($root . self::DENY_CHECK_FILE, $token)) {
            return null;
        }
        $url      = content_url(ltrim(substr($root, strlen($content)), '/') . self::DENY_CHECK_FILE);
        $verify   = apply_filters('https_local_ssl_verify', false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
        $response = wp_safe_remote_get($url, ['timeout' => 10, 'redirection' => 2, 'sslverify' => $verify]);
        if (is_wp_error($response)) {
            return null;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 200) {
            return trim((string) wp_remote_retrieve_body($response)) === $token ? true : null;
        }

        return in_array($code, [401, 403, 404], true) ? false : null;
    }

    /**
     * @return array{staticCached: bool, compressed: bool}
     */
    public static function readHeaders(string $cacheControl, string $expires, string $encoding, int $now): array
    {
        $week   = 7 * DAY_IN_SECONDS;
        $cached = false;
        if (preg_match('/(?:^|[,\s])max-age\s*=\s*(\d+)/i', $cacheControl, $match) === 1) {
            $cached = (int) $match[1] >= $week;
        } elseif ($expires !== '' && stripos($cacheControl, 'no-') === false) {
            $at     = strtotime($expires);
            $cached = $at !== false && $at - $now >= $week;
        }
        if (preg_match('/no-store|no-cache/i', $cacheControl) === 1) {
            $cached = false;
        }

        return ['staticCached' => $cached, 'compressed' => preg_match('/\b(gzip|br|zstd|deflate)\b/i', $encoding) === 1];
    }

    public static function dismissIntro(): void
    {
        Config::updateState([self::STATE_KEY => true]);
    }

    /**
     * Areas no fix may be offered for: ones another plugin or the host already handles, and everything
     * that needs the page cache while another cache keeps it off.
     *
     * @return array<string, string> Area => name of what handles it.
     */
    public static function locked(): array
    {
        $locked = [];
        foreach (['js', 'css', 'images', 'image-formats', 'fonts', 'bloat'] as $area) {
            $by = Compat::overlaps($area);
            if ($by !== null) {
                $locked[$area] = $by;
            }
        }
        $blocker = Compat::pageCacheBlocker();
        if ($blocker !== null) {
            $locked['page-cache'] = (string) $blocker['name'];
        }

        return $locked;
    }

    /** Whether this server can make WebP copies (the check is skipped when it cannot). */
    public static function canWebp(): bool
    {
        return !empty(Formats::supported()['webp']);
    }

    /** What changed since the last audit, as a short label for the chart; the first run is "First audit". */
    private static function label(): string
    {
        $last = History::latest();
        if ($last === null) {
            return __('First audit', 'softminal-cache');
        }
        foreach (Snapshots::recent(5) as $change) {
            if ($change['at'] > $last['at']) {
                return mb_substr($change['label'], 0, 40);
            }
        }

        return '';
    }

    /** @param mixed $value */
    private static function number($value, int $max): int
    {
        return is_numeric($value) ? max(0, min($max, (int) round((float) $value))) : 0;
    }

    private static function timeToFirstByte(string $url): int
    {
        $start   = 0.0;
        $capture = static function ($handle) use (&$start): void {
            // Only cURL can say when the first byte arrived; other transports fall back to the whole request time.
            $info  = function_exists('curl_getinfo') ? curl_getinfo($handle) : []; // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- WordPress hands the cURL handle to this action; it is the only way to read when the first byte arrived
            $start = isset($info['starttransfer_time']) ? (float) $info['starttransfer_time'] : 0.0;
        };

        $began = microtime(true);
        add_action('http_api_curl', $capture, 99);
        // Same as WordPress core's own loopback requests (Site Health, cron).
        $verify   = apply_filters('https_local_ssl_verify', false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
        $response = wp_safe_remote_get($url, ['timeout' => 15, 'redirection' => 3, 'sslverify' => $verify]);
        remove_action('http_api_curl', $capture, 99);
        $elapsed = microtime(true) - $began;

        if (is_wp_error($response)) {
            return 0;
        }

        return (int) round(1000 * ($start > 0 ? $start : $elapsed));
    }
}
