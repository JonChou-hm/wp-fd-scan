<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * `wp_remote_get()` üzerinden çekim.
 *
 * **Yön önemlidir:** bu istek müşteri sitesinden **WordPress.org'a** gider (panele ya da
 * siteye değil); mimari sözleşme "panel müşteri sitesine bağlanmaz" der ve bu adım onu
 * korur (karar A-04: haritayı **ajan** indirir).
 *
 * Gizli değer taşımaz: uç ücretsizdir ve anahtarsızdır.
 */
final class WpHttpFetcher implements HttpFetcher
{
    public function get($url, $timeoutSeconds)
    {
        if (! function_exists('wp_remote_get')) {
            return null;
        }

        $response = wp_remote_get((string) $url, array(
            'timeout' => (int) $timeoutSeconds,
            'redirection' => 3,
            'user-agent' => 'remotera',
        ));

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            return null;
        }

        if (! is_array($response)) {
            return null;
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;

        $body = function_exists('wp_remote_retrieve_body')
            ? (string) wp_remote_retrieve_body($response)
            : '';

        return array('status' => $status, 'body' => $body);
    }
}
