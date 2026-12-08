<?php
namespace OwnerTrail\Http;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Requests this site makes to its own pages (R11), never to anyone else's:
 * SearchViewCheck builds every URL from home_url(). Redirects are not
 * followed, because where a page sends a crawler is the thing being
 * checked, and the request carries no cookies, so it sees what a stranger
 * sees. Certificate checks follow WordPress's own rule for a site calling
 * itself (the https_local_ssl_verify filter).
 */
final class LoopbackClient implements HttpClientInterface
{
    /** Up to fifteen requests a run inside a 20-second budget: a page slower than this is not waited for. */
    const TIMEOUT = 5;

    public function get(string $url, array $headers = array()): HttpResponse
    {
        return $this->request('GET', $url, $headers, null);
    }

    public function request(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $args = array(
            'method' => $method,
            'timeout' => self::TIMEOUT,
            'redirection' => 0,
            'headers' => $headers,
            'cookies' => array(),
            /** This filter is documented in wp-includes/class-wp-http-streams.php. */
            'sslverify' => (bool) apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, not our own.
            // Enough to read a title and count characters; a spam page is
            // rarely smaller than this, and nothing larger is needed.
            'limit_response_size' => 1048576,
        );
        if ($body !== null) {
            $args['body'] = $body;
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return new HttpResponse(null, '', $response->get_error_message());
        }

        return new HttpResponse(
            (int) wp_remote_retrieve_response_code($response),
            (string) wp_remote_retrieve_body($response),
            null,
            array('location' => (string) wp_remote_retrieve_header($response, 'location'))
        );
    }
}
