<?php

defined('ABSPATH') || exit;

use OneGoghPay\Core\ApiException;
use OneGoghPay\Core\HttpTransport;

/**
 * WordPress HTTP API transport — respects the site's proxy and SSL settings.
 */
class OneGogh_WP_Transport implements HttpTransport
{
    const TIMEOUT_SECONDS = 20;

    /**
     * {@inheritdoc}
     */
    public function send(string $method, string $url, array $headers, string $body): array
    {
        $response = wp_remote_request($url, [
            'method' => $method,
            'headers' => $headers,
            'body' => $body === '' ? null : $body,
            'timeout' => self::TIMEOUT_SECONDS,
        ]);

        if (is_wp_error($response)) {
            throw new ApiException(esc_html('Payment service is unreachable: ' . $response->get_error_message()), 0, 'TRANSPORT_ERROR');
        }

        return [
            'status' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        ];
    }
}
