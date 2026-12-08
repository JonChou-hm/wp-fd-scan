<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail\Rest;

use SendigramMail\Api\Client;
use SendigramMail\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the connection resource (sendigram-mail/v1/connection).
 * Thin transport: capability check, sanitize, delegate validation to Api\Client,
 * persist via Settings. The raw key never leaves the server (masked in the payload).
 */
class ConnectionController
{
    /** @var string */
    public const REST_NAMESPACE = 'sendigram-mail/v1';

    /** @var string */
    public const REST_ROUTE = '/connection';

    /** @var string */
    public const REST_ROUTE_BASE_URL = '/connection/base-url';

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE, [
            [
                'methods' => 'GET',
                'callback' => [$this, 'getStatus'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'connect'],
                'permission_callback' => [$this, 'checkPermission'],
                'args' => [
                    'apiKey' => [
                        'type' => 'string',
                        'required' => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'disconnect'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, self::REST_ROUTE_BASE_URL, [
            [
                'methods' => 'POST',
                'callback' => [$this, 'updateBaseUrl'],
                'permission_callback' => [$this, 'checkPermission'],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => true,
                        'sanitize_callback' => 'esc_url_raw',
                    ],
                ],
            ],
        ]);
    }

    public function checkPermission(): bool
    {
        return current_user_can('manage_options');
    }

    public function getStatus(): WP_REST_Response
    {
        $settings = new Settings();

        // Re-validate the stored token so the UI never reports "connected" for a
        // key that was revoked/expired since it was saved. Only an actual auth
        // rejection (401/403) drops the active flag; transport errors and 5xx are
        // treated as transient and leave the connection intact. The key is kept
        // so reconnecting is a single step.
        if ($settings->isConnected() && $settings->getApiKey() !== '') {
            $result = (new Client($settings->getApiBaseUrl(), $settings->getApiKey()))->checkToken();
            if (is_wp_error($result)) {
                $httpStatus = (int) ($result->get_error_data()['http_status'] ?? 0);
                if (in_array($httpStatus, [401, 403], true)) {
                    $settings->save($settings->getApiKey(), false);
                }
            }
        }

        return new WP_REST_Response($this->statusPayload(), 200);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function connect(WP_REST_Request $request)
    {
        $apiKey = trim((string) $request->get_param('apiKey'));

        if ($apiKey === '') {
            return new WP_Error(
                'sendigram_mail_empty_key',
                __('The API key is empty.', 'sendigram-mail'),
                ['status' => 400]
            );
        }

        $settings = new Settings();
        $result = (new Client($settings->getApiBaseUrl(), $apiKey))->checkToken();

        if (is_wp_error($result)) {
            // Do not alter stored settings on failure.
            return new WP_Error(
                'sendigram_mail_invalid_key',
                __('Could not connect: the API key was rejected or the service is unreachable.', 'sendigram-mail'),
                ['status' => 400]
            );
        }

        $settings->save($apiKey, true);

        return new WP_REST_Response($this->statusPayload(), 200);
    }

    public function disconnect(): WP_REST_Response
    {
        (new Settings())->disconnect();

        return new WP_REST_Response($this->statusPayload(), 200);
    }

    /**
     * Saves the API base URL. When already connected, re-validates the stored
     * key against the new endpoint and drops the active flag if it fails.
     * Returns 200 with the (possibly reset) status — saving the URL succeeded
     * regardless; a broken connection is a new state, not an operation error.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function updateBaseUrl(WP_REST_Request $request)
    {
        $url = trim((string) $request->get_param('url'));

        // Structural validation only: require an http(s) scheme and a host.
        // Deliberately not wp_http_validate_url(): it resolves DNS and blocks
        // private IPs, which would reject legitimate internal/staging endpoints.
        $parts = wp_parse_url($url);
        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';

        if ($url === '' || ! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return new WP_Error(
                'sendigram_mail_invalid_url',
                __('The base URL must be a valid http(s) address.', 'sendigram-mail'),
                ['status' => 400]
            );
        }

        $settings = new Settings();
        $wasConnected = $settings->isConnected();
        $apiKey = $settings->getApiKey();
        $settings->saveApiBaseUrl($url);

        // If connected, re-validate the stored key against the new endpoint.
        if ($wasConnected && $apiKey !== '') {
            $result = (new Client($url, $apiKey))->checkToken();
            if (is_wp_error($result)) {
                // Key no longer validates against the new URL: drop the
                // active flag, keep the key so a reconnect is one step.
                $settings->save($apiKey, false);
            }
        }

        return new WP_REST_Response($this->statusPayload(), 200);
    }

    /**
     * The single status shape returned by all three routes.
     *
     * @return array<string,mixed>
     */
    private function statusPayload(): array
    {
        $settings = new Settings();

        return [
            'connected' => $settings->isConnected(),
            'apiKeyMasked' => $settings->getMaskedApiKey(),
            'apiBaseUrl' => $settings->getApiBaseUrl(),
        ];
    }
}
