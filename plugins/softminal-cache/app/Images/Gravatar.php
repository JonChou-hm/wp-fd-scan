<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Files;
use SoftminalCache\App\Rewriter\Assets;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps Gravatar pictures on this site, so pages with comments do not wait for gravatar.com and
 * visitors' browsers never contact it.
 *
 * WordPress's avatar address goes through `get_avatar_url`: when a local copy exists it is used,
 * otherwise the address stays and the picture is queued. Nothing is downloaded while a page is being
 * built; a WP-Cron job downloads queued pictures from secure.gravatar.com only (the address is
 * rebuilt from the hash and the known size/default/rating settings, never fetched as given), with no
 * redirects, a size limit, and a check that the answer really is a picture. A copy is refreshed after
 * REFRESH seconds, copies nobody asked for in a while are deleted daily, and at most MAX_FILES are kept.
 * Files live in this site's public assets folder (per site on a network).
 *
 * @phpstan-type State array{queue: list<string>, failed: array<string, int>}
 */
final class Gravatar
{
    const FETCH_HOOK = 'softminal_cache_gravatar_fetch';
    const LOCK       = 'softminal_cache_gravatar_lock';
    const STATE_KEY  = 'gravatar';

    /** Hosts WordPress and themes use for Gravatar pictures. */
    const HOSTS = ['gravatar.com', 'www.gravatar.com', 'secure.gravatar.com', '0.gravatar.com', '1.gravatar.com', '2.gravatar.com'];

    /** The only host we download from. */
    const FETCH_HOST = 'secure.gravatar.com';

    /** Picture types we keep, by mime type. */
    const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    const REFRESH     = 7 * 86400;
    const RETRY_AFTER = 86400;
    const MAX_BYTES   = 262144;
    const MAX_SIZE    = 512;
    const MAX_FILES   = 2000;
    const QUEUE_MAX   = 100;
    const PER_RUN     = 20;

    /** @var array<string, true> Addresses queued during this request, written once at shutdown. */
    private static array $pending = [];

    public function init(): void
    {
        // Downloads that were asked for finish even if the switch is turned off meanwhile.
        add_action(self::FETCH_HOOK, [self::class, 'run']);
        add_action('softminal_cache_remove_expired', [self::class, 'removeStale']);
    }

    // ---------------------------------------------------------------------------------------
    // Plain functions (no WordPress)
    // ---------------------------------------------------------------------------------------

    /**
     * The one address a Gravatar picture is downloaded from, or null when this is not a plain Gravatar
     * address. Only the known hosts, path `/avatar/{md5 or sha256 hash}`, and only the size, default,
     * rating and force-default settings (any other setting means we leave the address alone).
     */
    public static function canonical(string $url): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES));
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        if ($url === '' || strlen($url) > 1000) {
            return null;
        }
        $parts = parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP so it can be tested alone
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'], $parts['path'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || !in_array(strtolower($parts['host']), self::HOSTS, true)
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || preg_match('~^/avatar/([a-f0-9]{32}|[a-f0-9]{64})$~', $parts['path'], $hash) !== 1) {
            return null;
        }

        $query = [];
        parse_str($parts['query'] ?? '', $given);
        $aliases = ['s' => 's', 'size' => 's', 'd' => 'd', 'default' => 'd', 'r' => 'r', 'rating' => 'r', 'f' => 'f', 'forcedefault' => 'f'];
        foreach ($given as $key => $value) {
            if (!isset($aliases[$key]) || !is_string($value)) {
                return null;
            }
            $query[$aliases[$key]] = $value;
        }
        if (isset($query['s'])) {
            $size = (int) $query['s'];
            if ((string) $size !== $query['s'] || $size < 1 || $size > self::MAX_SIZE) {
                return null;
            }
        }
        if (isset($query['r']) && !in_array(strtolower($query['r']), ['g', 'pg', 'r', 'x'], true)) {
            return null;
        }
        if (isset($query['f']) && !in_array(strtolower($query['f']), ['y', 'yes', '1'], true)) {
            return null;
        }
        if (isset($query['d']) && (strlen($query['d']) > 300 || preg_match('/[\x00-\x20"\'<>\\\\]/', $query['d']) === 1)) {
            return null;
        }
        ksort($query);

        return 'https://' . self::FETCH_HOST . '/avatar/' . $hash[1] . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    }

    /** File name (without extension) of the local copy. */
    public static function key(string $canonical): string
    {
        return substr(hash('sha256', $canonical), 0, 24);
    }

    /** The file extension for a downloaded picture, or null when it is not one we keep. */
    public static function extension(string $body, string $contentType): ?string
    {
        $type = strtolower(trim(explode(';', $contentType)[0]));
        if (!isset(self::TYPES[$type]) || $body === '' || strlen($body) > self::MAX_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($body); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Garbage in is expected and answered with null
        if (!is_array($info) || $info['mime'] !== $type) {
            return null;
        }

        return self::TYPES[$type];
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    /** Folder of the local copies, with a trailing slash. */
    public static function dir(): string
    {
        return Assets::root() . 'avatars/';
    }

    /**
     * `get_avatar_url` filter: the local copy's address when there is one.
     *
     * @param mixed $url
     * @return mixed
     */
    public static function filterUrl($url)
    {
        if (!is_string($url)) {
            return $url;
        }
        $canonical = self::canonical($url);
        if ($canonical === null) {
            return $url;
        }
        $local = self::local($canonical);
        if ($local === null || $local['stale']) {
            self::queue($canonical);
        }

        return $local === null ? $url : $local['url'];
    }

    /**
     * The local copy of a picture, when it exists.
     *
     * @return array{url: string, stale: bool}|null
     */
    public static function local(string $canonical): ?array
    {
        $key = self::key($canonical);
        foreach (self::TYPES as $ext) {
            $file = self::dir() . $key . '.' . $ext;
            if (is_file($file)) {
                return ['url' => Assets::url() . 'avatars/' . $key . '.' . $ext, 'stale' => time() - (int) filemtime($file) > self::REFRESH];
            }
        }

        return null;
    }

    /** Ask for a picture to be downloaded. Safe on every page build: the queue is written once, at the end of the request. */
    public static function queue(string $canonical): void
    {
        if (isset(self::$pending[$canonical])) {
            return;
        }
        if (self::$pending === []) {
            add_action('shutdown', [self::class, 'flushQueue']);
        }
        self::$pending[$canonical] = true;
    }

    /** Shutdown: add this request's wishes to the stored queue and schedule the download. */
    public static function flushQueue(): void
    {
        $wanted = array_keys(self::$pending);
        self::$pending = [];
        if ($wanted === []) {
            return;
        }
        $state = self::state();
        $added = false;
        foreach ($wanted as $canonical) {
            $failedAt = $state['failed'][self::key($canonical)] ?? 0;
            if (count($state['queue']) >= self::QUEUE_MAX || in_array($canonical, $state['queue'], true) || ($failedAt > 0 && time() - $failedAt < self::RETRY_AFTER)) {
                continue;
            }
            $state['queue'][] = $canonical;
            $added            = true;
        }
        if ($added) {
            self::save($state);
            if (!wp_next_scheduled(self::FETCH_HOOK)) {
                wp_schedule_single_event(time() + 10, self::FETCH_HOOK);
            }
        }
    }

    /** WP-Cron callback: download a few queued pictures. */
    public static function run(): void
    {
        if (get_transient(self::LOCK)) {
            return;
        }
        set_transient(self::LOCK, 1, 2 * MINUTE_IN_SECONDS);

        try {
            $state = self::state();
            $batch = array_splice($state['queue'], 0, self::PER_RUN);
            self::save($state); // Taken off the queue first, so a failing picture cannot block the others.
            Files::ensureDir(Assets::root(), false);
            Files::ensureDir(self::dir(), false);
            $count = count((array) glob(self::dir() . '*.*')) - 1; // Minus index.php.
            $end   = microtime(true) + 15;

            foreach ($batch as $canonical) {
                if (microtime(true) >= $end) {
                    $state['queue'][] = $canonical;
                    continue;
                }
                $existing = self::local($canonical);
                if ($existing !== null && !$existing['stale']) {
                    continue;
                }
                if ($existing === null && $count >= self::MAX_FILES) {
                    continue; // Full: only refresh what is already here.
                }
                if (self::fetch($canonical)) {
                    $count += $existing === null ? 1 : 0;
                } else {
                    $state['failed'][self::key($canonical)] = time();
                }
            }

            $latest           = self::state();
            $latest['queue']  = array_values(array_unique(array_merge($state['queue'], $latest['queue'])));
            $latest['failed'] = array_filter($state['failed'] + $latest['failed'], static fn(int $at): bool => time() - $at < self::RETRY_AFTER);
            self::save($latest);
            if ($latest['queue'] !== [] && !wp_next_scheduled(self::FETCH_HOOK)) {
                wp_schedule_single_event(time() + 10, self::FETCH_HOOK);
            }
        } finally {
            delete_transient(self::LOCK);
        }
    }

    /** Download one picture and write it. */
    public static function fetch(string $canonical): bool
    {
        if (self::canonical($canonical) !== $canonical) {
            return false; // Only an address we built ourselves.
        }
        $response = wp_safe_remote_get($canonical, [
            'timeout'             => 5,
            'redirection'         => 0,
            'limit_response_size' => self::MAX_BYTES + 1,
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }
        $body = (string) wp_remote_retrieve_body($response);
        $type = wp_remote_retrieve_header($response, 'content-type');
        $ext  = self::extension($body, is_string($type) ? $type : '');
        if ($ext === null) {
            return false;
        }
        $key = self::key($canonical);
        if (!Files::write(self::dir() . $key . '.' . $ext, $body)) {
            return false;
        }
        foreach (self::TYPES as $other) {
            if ($other !== $ext) {
                Files::delete(self::dir() . $key . '.' . $other);
            }
        }

        return true;
    }

    /**
     * What the settings screen shows.
     *
     * @return array{hosted: int, pending: int}
     */
    public static function status(): array
    {
        $files = 0;
        foreach (self::TYPES as $ext) {
            $files += count((array) glob(self::dir() . '*.' . $ext));
        }

        return ['hosted' => $files, 'pending' => count(self::state()['queue'])];
    }

    /** Daily: delete copies no page has asked for in a while (pictures in use are refreshed every REFRESH). */
    public static function removeStale(): void
    {
        $cutoff = time() - 3 * self::REFRESH;
        foreach (self::TYPES as $ext) {
            foreach ((array) glob(self::dir() . '*.' . $ext) as $file) {
                if (is_file((string) $file) && (int) filemtime((string) $file) < $cutoff) {
                    Files::delete((string) $file);
                }
            }
        }
    }

    /** Delete every copy and the queue (switched off, deactivate, uninstall). */
    public static function removeAll(): void
    {
        Files::deleteTree(self::dir());
        Config::updateState([self::STATE_KEY => ['queue' => [], 'failed' => []]]);
        wp_clear_scheduled_hook(self::FETCH_HOOK);
    }

    /**
     * After a settings save: switching the cache off deletes the copies (the same save empties the page cache).
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function sync(array $before, array $after): void
    {
        if (!empty($before['modules']['images']['gravatar']) && empty($after['modules']['images']['gravatar'])) {
            self::removeAll();
        }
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
        foreach (isset($stored['failed']) && is_array($stored['failed']) ? $stored['failed'] : [] as $key => $at) {
            $failed[(string) $key] = (int) $at;
        }

        return ['queue' => array_slice($queue, 0, self::QUEUE_MAX), 'failed' => $failed];
    }

    /** @param State $state */
    private static function save(array $state): void
    {
        Config::updateState([self::STATE_KEY => $state]);
    }
}
