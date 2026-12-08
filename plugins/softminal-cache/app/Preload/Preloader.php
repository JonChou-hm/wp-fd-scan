<?php

namespace SoftminalCache\App\Preload;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\Rules;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Multilingual\Multilingual;
use SoftminalCache\App\Rewriter\Html\Document;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Warms the page cache: requests the site's pages one at a time, as an anonymous visitor,
 * so the first real visitor gets a stored copy.
 *
 * `process()` runs one batch and knows nothing about WordPress, so it can be tested with
 * fake requests and a fake clock. The rest of the class is the WordPress side: finding the
 * pages, keeping the state, scheduling batches and handing out the controls.
 *
 * @phpstan-type State array{status: string, total: int, done: int, failed: int, skipped: int, position: int, urgent: list<string>, source: string, avg_ms: int, started: int, updated: int, finished: int, reason: string}
 */
final class Preloader
{
    const STATE_OPTION = 'softminal_cache_preload';
    const TICK_HOOK    = 'softminal_cache_preload_tick';
    const START_HOOK   = 'softminal_cache_preload_start';

    const IDLE    = 'idle';
    const RUNNING = 'running';
    const PAUSED  = 'paused';
    const DONE    = 'done';

    /** Addresses taken from the homepage when there is no sitemap. */
    const CRAWL_LIMIT = 200;

    /** Urgent addresses (just-updated pages) kept at most. */
    const URGENT_LIMIT = 100;

    /** A batch that has not finished after this long is assumed dead. */
    const LOCK_TTL = 120;

    const MOBILE_AGENT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    /** @return State */
    public static function emptyState(): array
    {
        return [
            'status' => self::IDLE, 'total' => 0, 'done' => 0, 'failed' => 0, 'skipped' => 0, 'position' => 0,
            'urgent' => [], 'source' => '', 'avg_ms' => 0, 'started' => 0, 'updated' => 0, 'finished' => 0, 'reason' => '',
        ];
    }

    /**
     * Run one batch: take addresses off the queue until it is empty or the time budget is used.
     *
     * @param State $state
     * @param array{fetch: callable(string, bool): array{ok: bool, status: int, ms: int}, cached: callable(string, bool): bool, now: callable(): float, sleep: callable(int): void, budget: int, delayMs: int, mobile: bool, progress?: callable(array<string, mixed>): (bool|void)} $env
     * @param list<string> $lines The long list, in order.
     * @return State
     */
    public static function process(array $state, array $lines, array $env): array
    {
        if ($state['status'] !== self::RUNNING) {
            return $state;
        }

        $queue = new Queue($state['urgent'], $lines, $state['position']);
        $start = ($env['now'])();

        while (($env['now'])() - $start < $env['budget']) {
            $url = $queue->next();
            if ($url === null) {
                $state['status']   = self::DONE;
                $state['finished'] = time();
                break;
            }

            ++$state['done'];

            // Each copy (desktop, and phone when that is on) is requested only if it is not stored yet.
            $requested = 0;
            $ok = true;
            foreach ($env['mobile'] ? [false, true] : [false] as $mobile) {
                if (($env['cached'])($url, $mobile)) {
                    continue;
                }
                if ($requested > 0) {
                    ($env['sleep'])($env['delayMs']);
                }
                $result = ($env['fetch'])($url, $mobile);
                $ok = $ok && $result['ok'];
                ++$requested;
                // A moving average, so one slow page does not slow everything down for long.
                $state['avg_ms'] = $state['avg_ms'] > 0 ? (int) round($state['avg_ms'] * 0.7 + $result['ms'] * 0.3) : $result['ms'];
            }

            if ($requested === 0) {
                ++$state['skipped'];
                continue;
            }
            if (!$ok) {
                ++$state['failed'];
            }
            // Progress is saved after every page, so the screen moves smoothly instead of in jumps.
            if (isset($env['progress'])) {
                $state['position'] = $queue->position();
                $state['urgent']   = $queue->urgent();
                $state['updated']  = time();
                // The caller may say "stop here" (the run was paused or stopped meanwhile).
                if (($env['progress'])($state) === false) {
                    break;
                }
            }
            ($env['sleep'])($env['delayMs']);
        }

        $state['position'] = $queue->position();
        $state['urgent']   = $queue->urgent();
        $state['updated']  = time();

        return $state;
    }

    /**
     * The state to save after a batch (or a page): the fields the runner owns, laid over the latest
     * state, so a pause, a stop or a page added to the urgent list while the batch ran is not undone.
     *
     * @param State        $latest      What is stored right now.
     * @param State        $progress    What the runner has reached.
     * @param list<string> $startUrgent The urgent list the batch started with.
     * @return State
     */
    public static function merge(array $latest, array $progress, array $startUrgent): array
    {
        foreach (['done', 'failed', 'skipped', 'position', 'avg_ms', 'updated'] as $key) {
            $latest[$key] = $progress[$key];
        }
        // Drop the urgent pages the runner took, keep the ones added since the batch began.
        $taken = array_diff($startUrgent, $progress['urgent']);
        $latest['urgent'] = array_values(array_diff($latest['urgent'], $taken));

        return $latest;
    }

    /**
     * Seconds left, from what is left and how long a page has taken; null when it cannot be told.
     *
     * @param State $state
     */
    public static function eta(array $state, int $delayMs): ?int
    {
        $left = max(0, $state['total'] - $state['done']);
        if ($left === 0 || ($state['avg_ms'] <= 0 && $state['done'] === 0)) {
            return null;
        }

        return (int) ceil($left * (max(1, $state['avg_ms']) + $delayMs) / 1000);
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    public function init(): void
    {
        add_action(self::TICK_HOOK, [self::class, 'tick']);
        add_action(self::START_HOOK, [self::class, 'start']);
    }

    /** @return State */
    public static function state(): array
    {
        // Another process (a control click, a cron batch) may have changed it since this request began.
        wp_cache_delete(self::STATE_OPTION, 'options');
        $stored = get_option(self::STATE_OPTION, []);

        return self::normalize(is_array($stored) ? $stored : []);
    }

    /**
     * Turn whatever was stored into a well-formed state, so a damaged option can never break a run.
     *
     * @param array<array-key, mixed> $stored
     * @return State
     */
    private static function normalize(array $stored): array
    {
        $state = self::emptyState();

        foreach (['total', 'done', 'failed', 'skipped', 'position', 'avg_ms', 'started', 'updated', 'finished'] as $key) {
            $state[$key] = isset($stored[$key]) ? (int) $stored[$key] : 0;
        }
        foreach (['status', 'source', 'reason'] as $key) {
            $state[$key] = isset($stored[$key]) && is_string($stored[$key]) ? $stored[$key] : $state[$key];
        }
        $urgent = $stored['urgent'] ?? [];
        $state['urgent'] = is_array($urgent) ? array_values(array_filter($urgent, 'is_string')) : [];

        return $state;
    }

    /**
     * What the screen shows.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $state = self::state();
        $plan  = self::plan($state);
        $sitemap = self::sitemap();

        return [
            'status'    => $state['status'],
            'total'     => $state['total'],
            'done'      => $state['done'],
            'failed'    => $state['failed'],
            'eta'       => $state['status'] === self::RUNNING ? self::eta($state, $plan['delayMs']) : null,
            'source'    => $state['source'] !== '' ? $state['source'] : ($sitemap['label'] ?? ''),
            'speed'     => $plan['speed'],
            'perMinute' => $plan['perMinute'],
            'reason'    => $state['reason'],
            'finished'  => $state['finished'],
        ];
    }

    /**
     * @param State $state
     * @return array{speed: string, delayMs: int, budget: int, perMinute: int}
     */
    public static function plan(array $state): array
    {
        $setting = Config::get()['preload_speed'];

        return HostLimits::plan($setting, (int) ini_get('max_execution_time'), HostLimits::bytes((string) ini_get('memory_limit')), (int) $state['avg_ms']);
    }

    /** Begin a full run: find the pages, write the list, start the batches. */
    public static function start(): void
    {
        if (!PageCache::isActive()) {
            self::mutate(static fn(): array => ['status' => self::IDLE, 'reason' => 'cache-off'] + self::emptyState());

            return;
        }

        $found = self::withLanguages(self::discover());
        $urls  = self::filter($found['urls']);
        if ($urls === []) {
            self::mutate(static fn(): array => ['status' => self::IDLE, 'reason' => 'no-pages'] + self::emptyState());

            return;
        }

        self::writeList($urls);
        self::mutate(static function () use ($urls, $found): array {
            $fresh = self::emptyState();
            $fresh['status']  = self::RUNNING;
            $fresh['total']   = count($urls);
            $fresh['source']  = $found['label'];
            $fresh['started'] = time();

            return $fresh;
        });
        self::schedule(0);
    }

    public static function pause(): void
    {
        self::mutate(static function (array $state): ?array {
            if ($state['status'] !== self::RUNNING) {
                return null;
            }
            $state['status'] = self::PAUSED;

            return $state;
        });
        wp_clear_scheduled_hook(self::TICK_HOOK);
    }

    public static function resume(): void
    {
        $resumed = false;
        self::mutate(static function (array $state) use (&$resumed): ?array {
            if ($state['status'] !== self::PAUSED) {
                return null;
            }
            $state['status'] = self::RUNNING;
            $resumed = true;

            return $state;
        });
        if ($resumed) {
            self::schedule(0);
        }
    }

    public static function stop(): void
    {
        wp_clear_scheduled_hook(self::TICK_HOOK);
        wp_clear_scheduled_hook(self::START_HOOK);
        self::mutate(static fn(): array => self::emptyState());
        Files::delete(self::listFile());
    }

    /** Remove every trace (deactivate, uninstall). */
    public static function removeAll(): void
    {
        self::stop();
        delete_option(self::STATE_OPTION);
    }

    /**
     * Ask for a full run soon, without doing the work in the current request (the cache was just
     * emptied, possibly several times in a row).
     */
    public static function afterPurge(): void
    {
        if (!Config::get()['preload_after_purge'] || !PageCache::isActive() || wp_next_scheduled(self::START_HOOK)) {
            return;
        }
        wp_schedule_single_event(time() + 15, self::START_HOOK);
    }

    /**
     * Put these pages at the front of the queue (a post was just updated and its copy removed).
     *
     * @param list<string> $urls
     */
    public static function prioritize(array $urls): void
    {
        if (!Config::get()['preload_after_purge'] || !PageCache::isActive()) {
            return;
        }

        $hosts = Config::hosts();
        $urls = array_values(array_filter($urls, static fn(string $url): bool => Sitemaps::ownUrl($url, $hosts) !== null && strpos($url, '?') === false));
        if ($urls === []) {
            return;
        }

        $running = false;
        self::mutate(static function (array $state) use ($urls, &$running): array {
            $new = array_values(array_diff(array_unique($urls), $state['urgent']));
            $state['urgent'] = array_slice(array_merge($state['urgent'], $new), 0, self::URGENT_LIMIT);
            $state['total'] += count($new);

            if ($state['status'] !== self::RUNNING && $state['status'] !== self::PAUSED) {
                // Nothing is running: a small run of just these pages.
                $state = ['status' => self::RUNNING, 'total' => count($state['urgent']), 'source' => '', 'started' => time(), 'urgent' => $state['urgent']] + self::emptyState();
            }
            $running = $state['status'] === self::RUNNING;

            return $state;
        });
        if ($running) {
            Files::delete(self::listFile());
            self::schedule(2);
        }
    }

    /** Cron callback: one batch, then the next one is scheduled if there is more to do. */
    public static function tick(): void
    {
        self::batch(0);
    }

    /** One batch for the admin screen (it asks while open, in case WP-Cron is not running). */
    public static function step(): void
    {
        self::batch(8);
    }

    /** @param int $limit Seconds the batch may take; 0 means what the host's limits allow. */
    private static function batch(int $limit): void
    {
        $state = self::state();
        if ($state['status'] !== self::RUNNING) {
            return;
        }
        if (!PageCache::isActive()) {
            self::mutate(static fn(array $latest): array => ['status' => self::IDLE, 'reason' => 'cache-off'] + $latest);

            return;
        }
        if (!self::lock()) {
            return;
        }

        try {
            $plan  = self::plan($state);
            $hosts = Config::hosts();
            $lines = self::readList();
            $startUrgent = $state['urgent'];
            $mobile = Config::get()['mobile_cache'];

            $env = [
                'fetch'   => static fn(string $url, bool $mobile): array => self::fetch($url, $mobile, $hosts),
                'cached'  => static fn(string $url, bool $mobile): bool => self::isCached($url, $mobile),
                'now'     => static fn(): float => microtime(true),
                'sleep'   => static function (int $ms): void {
                    usleep($ms * 1000);
                },
                'budget'  => $limit > 0 ? min($limit, $plan['budget']) : $plan['budget'],
                'delayMs' => $plan['delayMs'],
                'mobile'  => $mobile,
                'progress' => static fn(array $progress): bool => self::onProgress($progress, $startUrgent),
            ];

            $finished = self::process($state, $lines, $env);

            self::mutate(static function (array $latest) use ($finished, $startUrgent): ?array {
                if ($latest['status'] !== self::RUNNING && $latest['status'] !== self::PAUSED) {
                    return null;
                }
                $merged = self::merge($latest, $finished, $startUrgent);
                if ($latest['status'] === self::RUNNING) {
                    $merged['status']   = $finished['status'];
                    $merged['finished'] = $finished['finished'];
                }

                return $merged;
            });
        } finally {
            self::unlock();
        }

        if (self::state()['status'] === self::RUNNING) {
            self::schedule(5);
        }
    }

    /**
     * Save the runner's progress after a page, unless the run was paused or stopped meanwhile.
     *
     * @param array<string, mixed> $progress
     * @param list<string>         $startUrgent
     * @return bool False when the batch must stop.
     */
    private static function onProgress(array $progress, array $startUrgent): bool
    {
        $running = false;
        self::mutate(static function (array $latest) use ($progress, $startUrgent, &$running): ?array {
            if ($latest['status'] !== self::RUNNING) {
                return null;
            }
            $running = true;

            return self::merge($latest, self::normalize($progress), $startUrgent);
        });

        return $running;
    }

    /** @param int $delay Seconds from now. */
    private static function schedule(int $delay): void
    {
        if (!wp_next_scheduled(self::TICK_HOOK)) {
            wp_schedule_single_event(time() + $delay, self::TICK_HOOK);
        }
    }

    /**
     * Where the pages come from: the first sitemap that works, otherwise links on the homepage.
     *
     * @return array{label: string, urls: list<string>}
     */
    public static function discover(): array
    {
        $hosts = Config::hosts();
        $found = self::sitemap();
        if ($found !== null) {
            $urls = self::readSitemap($found['url'], $hosts);
            if ($urls !== []) {
                return ['label' => $found['label'], 'urls' => $urls];
            }
        }

        return ['label' => 'Links on your homepage', 'urls' => self::homepageLinks($hosts)];
    }

    /**
     * On a multilingual site (WPML, Polylang): every language's homepage first, then the pages found, then
     * what each other language's own sitemap (or, without one, its homepage) lists. Addresses already found
     * are not repeated, and other hosts (a language on its own domain) are skipped.
     *
     * @param array{label: string, urls: list<string>} $found
     * @return array{label: string, urls: list<string>}
     */
    private static function withLanguages(array $found): array
    {
        $homes = Multilingual::languageHomes();
        if ($homes === []) {
            return $found;
        }
        $hosts  = Config::hosts();
        $home   = home_url('/');
        $extra  = [];
        $crawled = $found['label'] === 'Links on your homepage';
        foreach ($homes as $languageHome) {
            if (untrailingslashit($languageHome) === untrailingslashit($home) || Sitemaps::ownUrl($languageHome, $hosts) === null) {
                continue;
            }
            $listed = [];
            if (!$crawled) {
                foreach (Sitemaps::candidates() as [$unused, $path]) {
                    $listed = self::readSitemap(trailingslashit($languageHome) . ltrim($path, '/'), $hosts);
                    if ($listed !== []) {
                        break;
                    }
                }
            }
            $extra = array_merge($extra, $listed !== [] ? $listed : self::homepageLinks($hosts, $languageHome));
        }

        return ['label' => $found['label'], 'urls' => array_values(array_unique(array_merge($homes, $found['urls'], $extra)))];
    }

    /**
     * The first usual sitemap address that answers with a real sitemap.
     *
     * @return array{label: string, url: string}|null
     */
    public static function sitemap(): ?array
    {
        $hosts = Config::hosts();
        $active = Compat::activeFolders();
        foreach (Sitemaps::candidates() as [$unused, $path]) {
            $url = home_url($path);
            $xml = self::body($url, $hosts);
            if ($xml !== null && Sitemaps::parse($xml, $hosts) !== null) {
                return ['label' => Sitemaps::label($path, $active), 'url' => $url];
            }
        }

        return null;
    }

    /**
     * @param list<string> $hosts
     * @return list<string>
     */
    private static function readSitemap(string $first, array $hosts): array
    {
        $urls  = [];
        $queue = [$first];
        $seen  = [];
        $files = 0;
        $found = 0;
        while ($queue !== [] && $files < Sitemaps::MAX_FILES && $found < Sitemaps::MAX_URLS) {
            $next = (string) array_shift($queue);
            if (isset($seen[$next])) {
                continue;
            }
            $seen[$next] = true;
            ++$files;

            $xml    = self::body($next, $hosts);
            $parsed = $xml === null ? null : Sitemaps::parse($xml, $hosts);
            if ($parsed === null) {
                continue;
            }
            $urls  = array_merge($urls, $parsed['urls']);
            $found = count($urls);
            $queue = array_merge($queue, $parsed['sitemaps']);
        }

        return array_slice(array_values(array_unique($urls)), 0, Sitemaps::MAX_URLS);
    }

    /**
     * Links on the homepage that lead to the site's own pages.
     *
     * @param list<string> $hosts
     * @return list<string>
     */
    private static function homepageLinks(array $hosts, string $home = ''): array
    {
        $home = $home !== '' ? trailingslashit($home) : home_url('/');
        $html = self::body($home, $hosts);
        if ($html === null) {
            return [];
        }

        $origin = (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', $home);
        $links = [];
        foreach (Document::parse($html)->tags('a') as $tag) {
            $href = $tag->attr('href');
            if ($href === null || $href === '' || $href[0] === '#') {
                continue;
            }
            // A root-relative link joins the scheme and host, not the homepage path (/fr/, a subfolder install).
            $absolute = $href[0] === '/' && substr($href, 0, 2) !== '//' ? $origin . $href : $href;
            $absolute = (string) strtok($absolute, '#');
            $clean = Sitemaps::ownUrl($absolute, $hosts);
            if ($clean !== null) {
                $links[] = $clean;
            }
            if (count($links) >= self::CRAWL_LIMIT * 3) {
                break;
            }
        }

        return array_slice(array_values(array_unique($links)), 0, self::CRAWL_LIMIT);
    }

    /**
     * The homepage first, then the pages in order, minus what must never be cached.
     *
     * @param list<string> $urls
     * @return list<string>
     */
    private static function filter(array $urls): array
    {
        $exclusions = Config::get()['exclusions'];
        $home = home_url('/');
        $out = [$home];

        foreach ($urls as $url) {
            $path = (string) wp_parse_url($url, PHP_URL_PATH);
            if ($url === $home || strpos($url, '?') !== false || self::excluded($path === '' ? '/' : $path, $exclusions)) {
                continue;
            }
            $out[] = $url;
        }

        return array_slice(array_values(array_unique($out)), 0, Sitemaps::MAX_URLS);
    }

    /** @param list<string> $exclusions */
    private static function excluded(string $path, array $exclusions): bool
    {
        foreach ($exclusions as $pattern) {
            if (Rules::matches($path, $pattern)) {
                return true;
            }
        }

        return (bool) preg_match('#(^|/)(wp-admin|wp-json|wp-login\.php|feed)(/|$)#i', $path);
    }

    /**
     * A page's HTML or XML as text, only from the site's own hosts and only on success.
     *
     * @param list<string> $hosts
     */
    private static function body(string $url, array $hosts): ?string
    {
        if (Sitemaps::ownUrl($url, $hosts) === null) {
            return null;
        }
        $response = self::request($url, false);
        if ($response === null || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);

        return strlen($body) <= Sitemaps::MAX_BYTES * 2 ? $body : null;
    }

    /**
     * One visit as an anonymous visitor. With ALTERNATE_WP_CRON a visit may be answered with a redirect
     * that runs cron; it is repeated once.
     *
     * @return array<string, mixed>|null The response, or null when the site could not be reached.
     */
    private static function request(string $url, bool $mobile): ?array
    {
        $args = [
            'timeout'     => 20,
            'redirection' => 0,
            // Same as WordPress core's own loopback requests (Site Health, cron).
            'sslverify'   => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
            'cookies'     => [],
            'user-agent'  => $mobile ? self::MOBILE_AGENT : 'Softminal-Cache-Preload/' . SOFTMINAL_CACHE_VERSION . ' (+' . home_url('/') . ')',
            // WordPress decides "mobile" by this hint first, so send it both ways.
            'headers'     => ['Accept' => 'text/html,application/xml', 'Sec-CH-UA-Mobile' => $mobile ? '?1' : '?0'],
        ];

        $response = wp_remote_get($url, $args);
        if (!is_wp_error($response)) {
            $location = wp_remote_retrieve_header($response, 'location');
            $location = is_array($location) ? (string) reset($location) : (string) $location;
            if ((int) wp_remote_retrieve_response_code($response) >= 300 && (int) wp_remote_retrieve_response_code($response) < 400 && strpos($location, 'doing_wp_cron') !== false) {
                $response = wp_remote_get($url, $args);
            }
        }

        return is_wp_error($response) ? null : $response;
    }

    /**
     * @param list<string> $hosts
     * @return array{ok: bool, status: int, ms: int}
     */
    private static function fetch(string $url, bool $mobile, array $hosts): array
    {
        if (Sitemaps::ownUrl($url, $hosts) === null) {
            return ['ok' => false, 'status' => 0, 'ms' => 0];
        }

        $start    = microtime(true);
        $response = self::request($url, $mobile);
        $ms       = (int) round((microtime(true) - $start) * 1000);
        $status   = $response === null ? 0 : (int) wp_remote_retrieve_response_code($response);

        return ['ok' => $status >= 200 && $status < 400, 'status' => $status, 'ms' => $ms];
    }

    /** Whether a fresh stored copy of this page already exists. */
    private static function isCached(string $url, bool $mobile): bool
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return false;
        }
        $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $file = Rules::cacheFile(Config::root(), $host, (string) ($parts['path'] ?? '/'), ($parts['scheme'] ?? '') === 'https', $mobile);
        if ($file === null || !is_file($file)) {
            return false;
        }

        return (int) filemtime($file) + Rules::lifetimeFor((string) ($parts['path'] ?? '/'), Config::get()) > time();
    }

    // -- The long list: one address per line in a file, so it is never rewritten into the database --

    private static function listFile(): string
    {
        // A .php file with an exit line first: a web server that reaches it runs it and sends nothing.
        return Config::root() . 'preload-queue.php';
    }

    /** @param list<string> $urls */
    private static function writeList(array $urls): void
    {
        Files::ensureDir(Config::root());
        Files::write(self::listFile(), "<?php exit; // Softminal Cache preload queue: data, not code\n" . implode("\n", $urls));
    }

    /** @return list<string> */
    private static function readList(): array
    {
        $file = self::listFile();
        $text = is_file($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own queue file

        return $text === '' ? [] : array_values(array_filter(explode("\n", $text), static fn(string $line): bool => $line !== '' && strpos($line, '<?php') !== 0));
    }

    // -- State and lock --

    /**
     * Change the stored state as one step that no other process can interleave with: an exclusive
     * file lock around read, change and write. The callback gets the latest state and returns the
     * state to save, or null to leave it alone.
     *
     * @param callable(State): (State|null) $change
     * @return State The state after the change.
     */
    private static function mutate(callable $change): array
    {
        $file = Config::root() . 'locks/preload-state.lock';
        wp_mkdir_p(dirname($file));
        $handle = @fopen($file, 'c'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A lock file; if it cannot be opened the change still goes ahead
        if ($handle) {
            flock($handle, LOCK_EX);
        }

        try {
            $state = self::state();
            $new   = $change($state);
            if ($new !== null) {
                self::save($new);

                return $new;
            }

            return $state;
        } finally {
            if ($handle) {
                flock($handle, LOCK_UN);
                fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above
            }
        }
    }

    /** @param array<string, mixed> $state */
    private static function save(array $state): void
    {
        update_option(self::STATE_OPTION, $state, false);
    }

    private static function lockFile(): string
    {
        return Config::root() . 'locks/preload.lock';
    }

    private static function lock(): bool
    {
        $file = self::lockFile();
        wp_mkdir_p(dirname($file));
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $handle = @fopen($file, 'x'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Atomic create-or-fail is the lock
            if ($handle !== false) {
                fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above

                return true;
            }
            if (time() - (int) @filemtime($file) < self::LOCK_TTL) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Lock may have just been released
                return false;
            }
            Files::delete($file);
        }

        return false;
    }

    private static function unlock(): void
    {
        Files::delete(self::lockFile());
    }
}
