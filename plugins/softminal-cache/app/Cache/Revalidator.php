<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rebuilds a page that the drop-in just served stale.
 *
 * The visitor's request is already finished (its headers are sent), so it cannot
 * be trusted to judge what WordPress would really answer. Instead the page is
 * requested again from this server as an anonymous visitor, carrying a secret
 * header that tells the drop-in to let this one request through. That request is
 * an ordinary cache miss with a real header state, so Store decides whether to
 * store it exactly as it would for anyone. If the page turns out not to be
 * cacheable any more, the old copy is deleted here.
 */
final class Revalidator
{
    /** Request header that lets a rebuild through the drop-in. */
    const HEADER = 'X-Softminal-Rebuild';

    /** Runs on `init` in the request that served the stale copy. */
    public static function run(): void
    {
        if (!defined('SOFTMINAL_CACHE_REVALIDATING')) {
            return;
        }

        $job = SOFTMINAL_CACHE_REVALIDATING;
        try {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by rebuild() and Rules before use
            self::rebuild($_SERVER, (string) $job['file'], (int) $job['modified'], Config::runtime());
        } finally {
            Files::delete((string) $job['lock']);
        }

        exit;
    }

    /**
     * @param array<string, mixed> $server  $_SERVER of the visitor whose request served the stale copy.
     * @param array<string, mixed> $config  Runtime config.
     * @return string "refreshed", "removed" (no longer cacheable, old copy deleted) or "kept" (could not rebuild).
     */
    public static function rebuild(array $server, string $file, int $modified, array $config): string
    {
        $url = self::url($server, $config);
        if ($url === null) {
            return 'kept';
        }

        $response = self::request($url, $server, (string) ($config['rebuild_key'] ?? ''));
        if ($response !== null && $response['status'] >= 300 && $response['status'] < 400 && strpos($response['location'], 'doing_wp_cron') !== false) {
            // ALTERNATE_WP_CRON answers the first visit with a redirect that runs cron; ask again.
            $response = self::request($url, $server, (string) ($config['rebuild_key'] ?? ''));
        }

        // Could not reach the page, or the server failed: keep serving the old copy rather than nothing.
        if ($response === null || $response['status'] >= 500 || $response['status'] === 0) {
            return 'kept';
        }

        if (is_file($file) && (int) filemtime($file) > $modified) {
            return 'refreshed';
        }

        // The page answered but was not stored (a 404, a redirect, an exclusion added since): drop the old copy.
        Files::delete($file);

        return 'removed';
    }

    /**
     * The address to rebuild, only ever on this site's own hosts.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed> $config
     */
    private static function url(array $server, array $config): ?string
    {
        $host = Rules::host($server);
        $uri  = (string) ($server['REQUEST_URI'] ?? '/');
        if ($host === '' || !in_array($host, (array) ($config['hosts'] ?? []), true) || !preg_match('#^/(?!/)[^\s]*$#', $uri)) {
            return null;
        }

        return (Rules::isHttps($server) ? 'https://' : 'http://') . $host . $uri;
    }

    /**
     * @param array<string, mixed> $server
     * @return array{status: int, location: string}|null
     */
    private static function request(string $url, array $server, string $key): ?array
    {
        // Same headers that decide which copy a visitor gets (phone or desktop, language); no cookies.
        $headers = [self::HEADER => $key, 'Accept' => 'text/html'];
        foreach (['HTTP_SEC_CH_UA_MOBILE' => 'Sec-CH-UA-Mobile', 'HTTP_ACCEPT_LANGUAGE' => 'Accept-Language'] as $from => $name) {
            if (isset($server[$from]) && is_string($server[$from]) && !preg_match('/[\x00-\x1F\x7F]/', $server[$from])) {
                $headers[$name] = substr($server[$from], 0, 200);
            }
        }
        $agent = isset($server['HTTP_USER_AGENT']) && is_string($server['HTTP_USER_AGENT']) ? preg_replace('/[\x00-\x1F\x7F]/', '', $server['HTTP_USER_AGENT']) : '';

        $args = [
            'timeout'     => 30,
            'redirection' => 0,
            // Same as WordPress core's own loopback requests (Site Health, cron).
            'sslverify'   => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
            'headers'     => $headers,
            'cookies'     => [],
        ];
        if ($agent !== null && $agent !== '') {
            $args['user-agent'] = substr($agent, 0, 500);
        }

        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) {
            return null;
        }

        $location = wp_remote_retrieve_header($response, 'location');

        return [
            'status'   => (int) wp_remote_retrieve_response_code($response),
            'location' => is_array($location) ? (string) reset($location) : (string) $location,
        ];
    }
}
