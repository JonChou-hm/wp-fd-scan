<?php

namespace SoftminalCache\App\Edge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Purges a Varnish cache in front of the site with `PURGE` requests, the way most hosts' Varnish
 * configs (and the Proxy Cache Purge plugin) expect: the site's Host header, and
 * `X-Purge-Method: regex` with `/.*` for everything.
 */
final class Varnish
{
    /**
     * Where Varnish listens: '' (the site's own address), `host`, `host:port` or `http(s)://host[:port]`.
     * Null when it is none of these.
     */
    public static function cleanTarget(string $target): ?string
    {
        $target = trim($target);
        if ($target === '') {
            return '';
        }
        if (preg_match('~^(https?://)?([a-z0-9.-]+|\[[0-9a-f:]+\])(:\d{1,5})?/?$~i', $target, $m) !== 1) {
            return null;
        }

        return strtolower(($m[1] !== '' ? $m[1] : 'http://') . $m[2] . ($m[3] ?? ''));
    }

    /**
     * @param string $target  Cleaned target ('' = the site itself).
     * @param string $siteUrl The site's home URL.
     * @param string $path    Path (and query) to purge; ignored when $all.
     * @return array{ok: bool, error?: string}
     */
    public static function purge(string $target, string $siteUrl, string $path, bool $all): array
    {
        $scheme = (string) wp_parse_url($siteUrl, PHP_URL_SCHEME);
        $host   = (string) wp_parse_url($siteUrl, PHP_URL_HOST);
        $port   = wp_parse_url($siteUrl, PHP_URL_PORT);
        $base   = $target !== '' ? $target : $scheme . '://' . $host . ($port ? ':' . $port : '');

        $response = wp_remote_request($base . ($all ? '/.*' : $path), [
            'method'    => 'PURGE',
            'timeout'   => 5,
            'headers'   => ['Host' => $host . ($port ? ':' . $port : ''), 'X-Purge-Method' => $all ? 'regex' : 'default'],
            /** This filter is documented in wp-includes/class-wp-http-streams.php */
            'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own filter for requests to this server
        ]);
        if (is_wp_error($response)) {
            return ['ok' => false, 'error' => $response->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code >= 200 && $code < 300) {
            return ['ok' => true];
        }
        if ($code === 405 || $code === 403) {
            /* translators: %d: HTTP status code, e.g. 405 */
            $format = __('Varnish refused the purge (error %d). Its config must allow PURGE from this server.', 'softminal-cache');
        } else {
            /* translators: %d: HTTP status code, e.g. 502 */
            $format = __('Varnish answered with error %d.', 'softminal-cache');
        }

        return ['ok' => false, 'error' => sprintf($format, $code)];
    }
}
