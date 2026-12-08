<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Serves a stored page and stops the request (HIT), or returns so WordPress
 * builds the page (MISS / BYPASS). Pure PHP: runs from the drop-in before
 * WordPress loads, and from the plugin when the drop-in isn't available.
 *
 * With "serve the old copy while rebuilding" on, an expired copy that is not
 * too old is sent to the visitor first (STALE); the response is then finished
 * so the visitor is released, and WordPress carries on to build the new copy.
 */
final class Server
{
    /** How long past its lifetime a copy may still be served while it is rebuilt. */
    const STALE_GRACE = 86400;

    /** A rebuild that has not finished after this long is assumed dead and may be retried. */
    const LOCK_TTL = 60;

    /**
     * @param array<string, mixed> $config  Runtime config.
     * @param array<string, mixed> $server  $_SERVER
     * @param array<string, mixed> $cookies $_COOKIE
     * @param array{finish?: (callable(): mixed)|null, terminate?: callable(): mixed} $env Replacements for the
     *        server's own "end the response early" and "stop the request" (tests pass their own).
     * @return string Why nothing was served: "disabled", "BYPASS: reason", "MISS", or "STALE" (served; the caller carries on
     *         so Revalidator can rebuild the page).
     */
    public static function serve(array $config, array $server, array $cookies, array $env = []): string
    {
        if (empty($config['enabled']) || empty($config['root'])) {
            return 'disabled';
        }

        $reason = Rules::bypassReason($server, $cookies, $config);
        if ($reason !== null) {
            return 'BYPASS: ' . $reason;
        }

        // Revalidator's own request: let WordPress build the page (and Store judge it).
        if (Rules::isRebuild($server, $config)) {
            return 'MISS';
        }

        $root = (string) $config['root'];

        // A logged-in visitor with the feature on gets only their own session's copies.
        $userKey = !empty($config['logged_in_cache']) ? Rules::userKey($cookies, $config) : null;
        $private = $userKey !== null;
        $file = Rules::cacheFile($private ? Rules::userRoot($root, (string) $userKey) : $root, Rules::host($server), Rules::path($server), Rules::isHttps($server), Rules::wantsMobileCopy($server, $config));
        if ($file === null) {
            return 'BYPASS: path';
        }

        // Opt-in kinds: feeds have their own copy, and a 404 page is looked up when there is no real page.
        $kind = 'page';
        if (!$private && !empty($config['cache_404_feeds'])) {
            if (Rules::isFeedPath(Rules::path($server))) {
                $kind = 'feed';
                $file = Rules::sideFile($root, 'feeds', $file);
            } elseif (!is_file($file)) {
                $notFound = Rules::sideFile($root, '404', $file);
                if (is_file($notFound)) {
                    $kind = '404';
                    $file = $notFound;
                }
            }
        }
        if (!is_file($file)) {
            return 'MISS';
        }

        $modified = (int) filemtime($file);
        $lifetime = Rules::lifetimeFor(Rules::path($server), $config);
        if ($private) {
            // Short-lived, so the nonces on a user's page stay valid.
            $lifetime = $lifetime > 0 ? min($lifetime, Rules::USER_LIFETIME) : Rules::USER_LIFETIME;
        }
        $head     = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')) === 'HEAD';
        $state    = 'HIT';
        $lock     = null;
        $finish   = null;

        if ($lifetime > 0 && $modified + $lifetime < time()) {
            $finish = array_key_exists('finish', $env) ? $env['finish'] : self::finisher();
            $canServeStale = !$private && !empty($config['stale_while_revalidate']) && !$head && $finish !== null
                && $modified + $lifetime + self::STALE_GRACE >= time();
            if (!$canServeStale) {
                return 'MISS';
            }
            $state = 'STALE';
            $lock  = Rules::lockFile($root, $file);
        }

        // Only one visitor per page starts the rebuild; the others get the old copy and carry on.
        $rebuild = $lock !== null && self::acquire($lock);

        if (!Rules::isOwnVisit($server)) {
            Rules::count($root, 'h');
        }
        self::send($file, $modified, $state, $config, $head, $kind, $private);

        if ($state === 'HIT' || !$rebuild) {
            if (isset($env['terminate'])) {
                ($env['terminate'])();

                return $state;
            }
            exit;
        }

        // Release the visitor; Revalidator then rebuilds the page with a request of its own.
        ignore_user_abort(true);
        $finish();
        if (!defined('SOFTMINAL_CACHE_REVALIDATING')) {
            define('SOFTMINAL_CACHE_REVALIDATING', ['lock' => $lock, 'file' => $file, 'modified' => $modified]);
        }

        return 'STALE';
    }

    /**
     * @param array<string, mixed> $config
     * @param 'page'|'404'|'feed' $kind
     */
    private static function send(string $file, int $modified, string $state, array $config, bool $head, string $kind, bool $private): void
    {
        $type = 'text/html; charset=' . (string) ($config['charset'] ?? 'UTF-8');

        $handle = null;
        if ($kind === 'feed') {
            // Feed copies start with one "Content-Type: …" line, then the feed itself.
            $handle = fopen($file, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a cached feed before WordPress loads
            $first  = $handle ? (string) fgets($handle) : '';
            if (preg_match('#^Content-Type: ([a-z0-9.+/-]+(; ?charset=[A-Za-z0-9_-]+)?)\r?\n$#i', $first, $match)) {
                $type = $match[1];
            }
        }

        if (!headers_sent()) {
            if ($kind === '404') {
                http_response_code(404);
            }
            header('Content-Type: ' . $type);
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
            if ($config['status_header'] ?? true) {
                header('X-Softminal-Cache: ' . $state);
                // Which layer answered: "php" here, "static" when the web server sends the page itself (StaticCopies).
                header('X-Softminal-Layer: php');
            }
            if (!empty($config['mobile_cache'])) {
                header('Vary: User-Agent, Sec-CH-UA-Mobile', false);
            }
            if (!$private) {
                // Browsers and proxies ask again each time, so a purged page is not kept by them.
                header('Cache-Control: no-cache');
                if (!empty($config['logged_in_cache'])) {
                    header('Vary: Cookie', false);
                }
            }
            if ($private) {
                // One person's page: browsers may keep it, shared caches and CDNs must not.
                header('Cache-Control: private, max-age=0, must-revalidate');
                header('Vary: Cookie', false);
            }
        }

        if (!$head) {
            if ($handle) {
                fpassthru($handle);
            } elseif ($kind !== 'feed') {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a cached page; runs before WordPress (and WP_Filesystem) is loaded
                readfile($file);
            }
        }
        if ($handle) {
            fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above
        }
    }

    /** The server's way of ending a response while PHP keeps running, or null when it has none. */
    private static function finisher(): ?callable
    {
        if (function_exists('fastcgi_finish_request')) {
            return 'fastcgi_finish_request';
        }
        if (function_exists('litespeed_finish_request')) {
            return 'litespeed_finish_request';
        }

        return null;
    }

    /** Take the rebuild lock; false when another request holds it (and it is not stale). */
    private static function acquire(string $lock): bool
    {
        $dir = dirname($lock);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Before WordPress loads; another request may create it first
            return false;
        }

        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $handle = @fopen($lock, 'x'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Atomic create-or-fail is the lock
            if ($handle !== false) {
                fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above
                return true;
            }
            $age = time() - (int) @filemtime($lock); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Lock may have just been released
            if ($age < self::LOCK_TTL) {
                return false;
            }
            @unlink($lock); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- A dead rebuild's lock
        }

        return false;
    }
}
