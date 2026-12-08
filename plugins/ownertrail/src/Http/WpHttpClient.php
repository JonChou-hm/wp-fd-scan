<?php
namespace OwnerTrail\Http;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Support\HooksInterface;
use OwnerTrail\Support\NullHooks;

final class WpHttpClient implements HttpClientInterface
{
    const TIMEOUT = 15;
    const MIN_TIMEOUT = 1;
    const MAX_TIMEOUT = 60;

    /** @var HooksInterface */
    private $hooks;

    public function __construct(?HooksInterface $hooks = null)
    {
        $this->hooks = $hooks === null ? new NullHooks() : $hooks;
    }

    public function get(string $url, array $headers = array()): HttpResponse
    {
        return $this->request('GET', $url, $headers, null);
    }

    public function request(string $method, string $url, array $headers = array(), ?string $body = null): HttpResponse
    {
        $args = array(
            'method' => $method,
            'timeout' => $this->timeout(),
            'redirection' => 2,
            'headers' => $headers,
            'user-agent' => 'OwnerTrail/' . (defined('OWNERTRAIL_VERSION') ? OWNERTRAIL_VERSION : '1.0.0') . '; ' . home_url('/'),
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
            (string) wp_remote_retrieve_body($response)
        );
    }

    /**
     * Only the timeout is filterable here -- never the URL, the host or
     * the method/headers/body above. ownertrail_scan_http_timeout is the sole
     * network-adjacent hook, and it touches nothing else.
     *
     * @since 1.0.0
     */
    private function timeout(): int
    {
        $timeout = $this->hooks->applyFilters('ownertrail_scan_http_timeout', self::TIMEOUT);

        return is_int($timeout) ? max(self::MIN_TIMEOUT, min(self::MAX_TIMEOUT, $timeout)) : self::TIMEOUT;
    }
}
