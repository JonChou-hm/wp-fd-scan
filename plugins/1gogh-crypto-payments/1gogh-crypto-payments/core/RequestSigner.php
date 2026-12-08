<?php

namespace OneGoghPay\Core;

/**
 * Signs a Business API request: HMAC-SHA256 over "{timestamp}.{METHOD}.{path}.{body}", raw hex.
 *
 * `path` has no leading slash and no query string — the server signs exactly what Laravel's
 * Request::path() returns, so a query parameter is never covered by the signature.
 */
class RequestSigner
{
    /**
     * @param string $secret
     * @param int $timestamp
     * @param string $method
     * @param string $url full request URL; only its path is signed
     * @param string $body raw body exactly as sent ('' for GET)
     * @return string
     */
    public static function sign(string $secret, int $timestamp, string $method, string $url, string $body): string
    {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- shared with OpenCart, where wp_parse_url() does not exist.
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return hash_hmac('sha256', $timestamp . '.' . strtoupper($method) . '.' . $path . '.' . $body, $secret);
    }
}
