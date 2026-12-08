<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Test cache": clears the homepage, then requests it twice from the server
 * itself as a logged-out visitor. The first visit builds the page (MISS), the
 * second should be served from the cache (HIT).
 */
final class LoopbackTest
{
    /** @return array<string, mixed> */
    public static function run(): array
    {
        $url = home_url('/');
        Purger::url($url);

        $first = self::fetch($url);
        $second = self::fetch($url);

        return ['url' => $url, 'first' => $first, 'second' => $second];
    }

    /**
     * One visit as a logged-out visitor. With ALTERNATE_WP_CRON, WordPress may answer with a redirect
     * to ?doing_wp_cron=… to run cron; that visit is repeated once.
     *
     * @return array{ok: bool, status: int, ms: int, cache: string, error: string}
     */
    public static function fetch(string $url): array
    {
        $result = self::request($url);
        if ($result['status'] >= 300 && $result['status'] < 400 && strpos($result['location'], 'doing_wp_cron') !== false) {
            $result = self::request($url);
        }
        unset($result['location']);

        return $result;
    }

    /** @return array{ok: bool, status: int, ms: int, cache: string, error: string, location: string} */
    private static function request(string $url): array
    {
        $start = microtime(true);
        $response = wp_remote_get($url, [
            'timeout'     => 20,
            'redirection' => 0,
            // Same as WordPress core's own loopback requests (Site Health, cron).
            'sslverify'   => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter
            'headers'     => ['Accept' => 'text/html'],
            'cookies'     => [],
        ]);
        $ms = (int) round((microtime(true) - $start) * 1000);

        if (is_wp_error($response)) {
            return ['ok' => false, 'status' => 0, 'ms' => $ms, 'cache' => '', 'error' => $response->get_error_message(), 'location' => ''];
        }

        $cache = wp_remote_retrieve_header($response, 'x-softminal-cache');
        $location = wp_remote_retrieve_header($response, 'location');

        return [
            'ok'       => true,
            'status'   => (int) wp_remote_retrieve_response_code($response),
            'ms'       => $ms,
            'cache'    => is_array($cache) ? (string) reset($cache) : (string) $cache,
            'error'    => '',
            'location' => is_array($location) ? (string) reset($location) : (string) $location,
        ];
    }
}
