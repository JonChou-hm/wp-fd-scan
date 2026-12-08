<?php

namespace SoftminalCache\App\Check;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Debug\Log;
use SoftminalCache\App\Rewriter\Assets;
use SoftminalCache\App\Rewriter\Html\Document;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks the site after a risky change and undoes the change if the site got worse.
 *
 * The server loads the homepage and the latest post as an anonymous visitor (is the page whole, did
 * every file we produce download). The admin screen loads the same pages in a hidden frame with a
 * small error collector (Probe) and reports what the browser saw. Errors the site already had before
 * the change are not held against it: a page that shows errors is loaded again with Safe Mode on
 * and only the new ones count.
 */
final class SelfCheck
{
    const NONCE      = 'softminal_cache_check';
    const QUERY_ARG  = 'softminal_cache_check';
    const STATE_KEY  = 'last_check';
    const TRANSIENT  = 'softminal_cache_check_';

    /** Text that means PHP itself failed while building the page. */
    const FATAL_MARKERS = ['Fatal error:', 'Parse error:', 'There has been a critical error on this website', 'Uncaught Error', 'Stack trace:'];

    /** Files we produced that are looked at per page. */
    const MAX_ASSETS = 30;

    /**
     * Whether this change should be checked: any module says so.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function needed(array $before, array $after): bool
    {
        return Modules::needsCheck($before, $after);
    }

    /** True for the self-check's own page loads: a valid one-time token and an administrator. */
    public static function probeToken(): ?string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is verified below with wp_verify_nonce()
        $given = isset($_GET[self::QUERY_ARG]) ? sanitize_text_field(wp_unslash((string) $_GET[self::QUERY_ARG])) : '';
        if ($given === '' || !current_user_can('manage_options') || !wp_verify_nonce($given, self::NONCE)) {
            return null;
        }
        // A nonce lives for hours; the check itself is what start() stored and finish() deletes.
        if (get_transient(self::TRANSIENT . $given) === false) {
            return null;
        }

        return $given;
    }

    /**
     * The pages to check: the homepage and the latest post (or page).
     *
     * @return list<string>
     */
    public static function urls(): array
    {
        $urls = [home_url('/')];
        foreach (['post', 'page'] as $type) {
            $ids = get_posts(['post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true]);
            $link = $ids ? get_permalink((int) $ids[0]) : false;
            if (is_string($link) && $link !== '' && !in_array($link, $urls, true)) {
                $urls[] = $link;
                break;
            }
        }

        return $urls;
    }

    /**
     * Step one: check the pages from the server's side and hand back what the browser needs.
     *
     * @return array{token: string, urls: list<string>, server: list<array<string, mixed>>}
     */
    public static function start(): array
    {
        $token  = wp_create_nonce(self::NONCE);
        $urls   = self::urls();
        $server = [];
        foreach ($urls as $index => $url) {
            $server[] = self::inspect($url, $index === 0 ? 'home' : 'post');
        }
        set_transient(self::TRANSIENT . $token, $server, 10 * MINUTE_IN_SECONDS);

        return ['token' => $token, 'urls' => $urls, 'server' => $server, 'origin' => self::origin(home_url('/'))];
    }

    /** scheme://host[:port] of an address, what postMessage compares. */
    public static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }

        return (string) ($parts['scheme'] ?? 'https') . '://' . strtolower((string) $parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    /**
     * Step two: put what the browser saw together with what the server saw, and undo the change if it broke something.
     *
     * @param list<array<string, mixed>> $browser What the admin screen saw per page: url, loaded, errors, baseline (errors with the optimisations off, when it looked).
     * @return array<string, mixed> The result, also stored as the latest.
     */
    public static function finish(int $snapshotId, string $token, array $browser): array
    {
        $server = get_transient(self::TRANSIENT . $token);
        delete_transient(self::TRANSIENT . $token);
        $server = is_array($server) ? array_values($server) : [];

        // One report per page we asked about, with addresses kept short; nothing else is stored.
        $browser = array_slice($browser, 0, max(2, count($server)));
        foreach ($browser as $index => $page) {
            if (isset($page['url'])) {
                $browser[$index]['url'] = substr((string) $page['url'], 0, 300);
            }
        }

        $undoable = Snapshots::undoable();
        $label    = $undoable !== null && $undoable['id'] === $snapshotId ? $undoable['label'] : '';

        $result = self::decide($server, $browser);
        $result['label']    = $label;
        $result['at']       = time();
        $result['reverted'] = false;

        if (!$result['ok'] && $undoable !== null && $undoable['id'] === $snapshotId) {
            $before = Snapshots::undo();
            if ($before !== null) {
                Config::restore($before);
                Purger::all();
                $result['reverted'] = true;
            }
        }

        Config::updateState([self::STATE_KEY => $result]);
        Log::check($result);

        return $result;
    }

    /**
     * The latest result, for the screen.
     *
     * @return array<string, mixed>|null
     */
    public static function last(): ?array
    {
        $last = Config::state()[self::STATE_KEY] ?? null;

        return is_array($last) ? $last : null;
    }

    /**
     * Judge the two sides.
     *
     * @param list<array<string, mixed>> $server
     * @param list<array<string, mixed>> $browser
     * @return array{ok: bool, checks: list<array<string, mixed>>, errors: list<array{url: string, message: string}>, problems: list<string>}
     */
    public static function decide(array $server, array $browser): array
    {
        $checks   = [];
        $problems = [];
        $errors   = [];

        foreach ($server as $page) {
            $checks[] = ['name' => (string) ($page['name'] ?? ''), 'url' => (string) ($page['url'] ?? ''), 'status' => (int) ($page['status'] ?? 0), 'ok' => (bool) ($page['ok'] ?? false), 'problems' => array_values((array) ($page['problems'] ?? []))];
            foreach ((array) ($page['problems'] ?? []) as $problem) {
                $problems[] = (string) $problem;
            }
        }

        foreach ($browser as $seen) {
            $url = (string) ($seen['url'] ?? '');
            if (empty($seen['loaded'])) {
                $problems[] = 'The page did not finish loading in the browser: ' . $url;
                continue;
            }
            $new = self::newErrors((array) ($seen['errors'] ?? []), (array) ($seen['baseline'] ?? []));
            foreach ($new as $error) {
                $errors[] = ['url' => $url, 'message' => $error['message']];
            }
        }

        return ['ok' => $problems === [] && $errors === [], 'checks' => $checks, 'errors' => $errors, 'problems' => $problems];
    }

    /**
     * Errors in the first list that are not in the second (the site as it was before the change).
     * Two errors are the same when their text and file match, ignoring query strings and line numbers.
     *
     * @param array<int|string, mixed> $errors
     * @param array<int|string, mixed> $baseline
     * @return list<array{message: string, source: string}>
     */
    public static function newErrors(array $errors, array $baseline): array
    {
        $known = [];
        foreach ($baseline as $error) {
            $known[self::fingerprint($error)] = true;
        }

        $new = [];
        foreach ($errors as $error) {
            if (!is_array($error) || isset($known[self::fingerprint($error)])) {
                continue;
            }
            $new[] = ['message' => mb_substr((string) ($error['message'] ?? ''), 0, 300), 'source' => mb_substr((string) ($error['source'] ?? ''), 0, 300)];
        }

        return $new;
    }

    /** @param mixed $error */
    private static function fingerprint($error): string
    {
        $error = is_array($error) ? $error : [];
        $source = (string) strtok((string) ($error['source'] ?? ''), '?#');

        return strtolower(trim((string) ($error['message'] ?? ''))) . '|' . $source;
    }

    /**
     * Load one page as an anonymous visitor and judge it.
     *
     * @return array{name: string, url: string, status: int, ok: bool, problems: list<string>}
     */
    public static function inspect(string $url, string $name): array
    {
        $response = self::fetch($url);
        if ($response === null) {
            return ['name' => $name, 'url' => $url, 'status' => 0, 'ok' => false, 'problems' => ['The page could not be loaded from the server.']];
        }

        $assets = [];
        foreach (self::ownAssets($response['body']) as $assetUrl) {
            $got = self::fetch($assetUrl);
            $assets[$assetUrl] = $got === null ? ['status' => 0, 'type' => '', 'bytes' => 0] : ['status' => $got['status'], 'type' => $got['type'], 'bytes' => strlen($got['body'])];
        }

        $problems = self::judge($response['status'], $response['body'], $assets);

        return ['name' => $name, 'url' => $url, 'status' => $response['status'], 'ok' => $problems === [], 'problems' => $problems];
    }

    /**
     * What is wrong with a page, from what the server got back.
     *
     * @param array<string, array{status: int, type: string, bytes: int}> $assets Our produced files the page uses, with how each downloaded.
     * @return list<string>
     */
    public static function judge(int $status, string $body, array $assets): array
    {
        $problems = [];
        if ($status !== 200) {
            $problems[] = 'The page answered ' . $status . ' instead of 200.';
        }
        if (stripos($body, '</html>') === false) {
            $problems[] = 'The page is cut short (no closing html tag).';
        }
        foreach (self::FATAL_MARKERS as $marker) {
            if (stripos($body, $marker) !== false) {
                $problems[] = 'The page contains a PHP error ("' . trim($marker, ': ') . '").';
                break;
            }
        }
        foreach ($assets as $url => $got) {
            $name = basename((string) strtok($url, '?'));
            if ($got['status'] !== 200) {
                $problems[] = 'A file we made could not be downloaded (' . $name . ', status ' . $got['status'] . ').';
            } elseif ($got['bytes'] === 0) {
                $problems[] = 'A file we made is empty (' . $name . ').';
            } elseif (!self::rightType($name, $got['type'])) {
                $problems[] = 'A file we made has the wrong content type (' . $name . ': ' . $got['type'] . ').';
            }
        }

        return $problems;
    }

    /** Whether a produced file was served as what its extension says. */
    public static function rightType(string $name, string $type): bool
    {
        $type = strtolower($type);
        if (substr($name, -3) === '.js') {
            return strpos($type, 'javascript') !== false || strpos($type, 'ecmascript') !== false;
        }
        if (substr($name, -4) === '.css') {
            return strpos($type, 'text/css') !== false;
        }

        return true;
    }

    /**
     * Addresses of our own produced scripts and styles that a page uses.
     *
     * @return list<string>
     */
    public static function ownAssets(string $html): array
    {
        $prefix = Assets::url();
        $found  = [];
        foreach (Document::parse($html)->tags('script', 'link') as $tag) {
            $url = $tag->name() === 'script' ? $tag->attr('src') : (strtolower((string) $tag->attr('rel')) === 'stylesheet' || strtolower((string) $tag->attr('rel')) === 'preload' ? $tag->attr('href') : null);
            if (is_string($url) && strpos($url, $prefix) === 0) {
                $found[$url] = true;
            }
            if (count($found) >= self::MAX_ASSETS) {
                break;
            }
        }

        return array_keys($found);
    }

    /**
     * One request as an anonymous visitor (never following redirects, retrying once for the cron redirect).
     *
     * @return array{status: int, type: string, body: string}|null
     */
    private static function fetch(string $url): ?array
    {
        $args = [
            'timeout'     => 20,
            'redirection' => 0,
            'sslverify'   => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
            'cookies'     => [],
            'user-agent'  => 'Softminal-Cache-Check/' . SOFTMINAL_CACHE_VERSION,
        ];
        $response = wp_remote_get($url, $args);
        if (!is_wp_error($response)) {
            $location = wp_remote_retrieve_header($response, 'location');
            $location = is_array($location) ? (string) reset($location) : (string) $location;
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code >= 300 && $code < 400 && strpos($location, 'doing_wp_cron') !== false) {
                $response = wp_remote_get($url, $args);
            }
        }
        if (is_wp_error($response)) {
            return null;
        }

        $type = wp_remote_retrieve_header($response, 'content-type');

        return [
            'status' => (int) wp_remote_retrieve_response_code($response),
            'type'   => is_array($type) ? (string) reset($type) : (string) $type,
            'body'   => (string) wp_remote_retrieve_body($response),
        ];
    }
}
