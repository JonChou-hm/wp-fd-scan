<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Client;

use Buckmerce\NelloPay\Exception\ConfigurationException;
use Buckmerce\NelloPay\Logging\Logger;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayApiException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayMalformedResponseException;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayNetworkException;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;
use Buckmerce\NelloPay\Support\ExactJson;

/**
 * The only component that performs HTTP calls to Nello Pay (docs/api/NELLO_PAY_CHECKOUT.md).
 *
 * Authentication is the merchant's API key in a request header, JSON over HTTPS. The official
 * guides name the header "api-key"; the published OpenAPI definition names it "x-api-key".
 * Both carry the same key to the same TLS host, so both are sent (ADR-0004).
 */
final class NelloPayClient implements NelloPayClientInterface
{
    public const TIMEOUT_SECONDS = 30;
    public const CHECKOUT_REQUESTS_PATH = '/api/v1/checkout-requests';
    public const CHECKOUT_BANKS_PATH = '/api/v1/checkout-banks/';

    /** Endpoints the plugin is allowed to call. Anything else is a programming error. */
    private const ALLOWED = array(
        'POST' => '#^/api/v1/checkout-requests$#',
        'GET' => '#^/api/v1/checkout-banks/[A-Z]{2}$#',
    );

    /** @var \Closure(string, array<string, mixed>): array{status:int, body:string, correlation_id?:string} */
    private readonly \Closure $transport;

    /**
     * @param (callable(string, array<string, mixed>): array{status:int, body:string, correlation_id?:string})|null $transport
     */
    public function __construct(
        private readonly NelloPayEnvironment $environment,
        #[\SensitiveParameter] private readonly string $api_key,
        ?callable $transport = null,
        private readonly ?Logger $logger = null
    ) {
        $this->transport = null === $transport ? \Closure::fromCallable(array(self::class, 'wordpress_transport')) : \Closure::fromCallable($transport);
    }

    public function environment(): NelloPayEnvironment
    {
        return $this->environment;
    }

    public function post(string $path, array $body): NelloPayResponse
    {
        try {
            $json = ExactJson::encode($body);
        } catch (\InvalidArgumentException $exception) {
            throw new ConfigurationException('The Nello Pay request could not be encoded as JSON.');
        }
        return $this->request('POST', $path, $json);
    }

    public function get(string $path): NelloPayResponse
    {
        return $this->request('GET', $path, null);
    }

    private function request(string $method, string $path, ?string $json): NelloPayResponse
    {
        if (! isset(self::ALLOWED[$method]) || 1 !== preg_match(self::ALLOWED[$method], $path)) {
            throw new ConfigurationException('Nello Pay endpoint is not allowed: ' . esc_html($method . ' ' . $path));
        }
        if ('' === $this->api_key) {
            throw new ConfigurationException('The Nello Pay API key is not configured.');
        }
        $args = array(
            'method' => $method,
            'timeout' => self::TIMEOUT_SECONDS,
            'redirection' => 0,
            'sslverify' => true,
            'headers' => array(
                'Accept' => 'application/json',
                'api-key' => $this->api_key,
                'x-api-key' => $this->api_key,
                'User-Agent' => 'buckmerce-nellopay/' . (defined('BUCKMERCE_NELLOPAY_VERSION') ? BUCKMERCE_NELLOPAY_VERSION : 'dev'),
            ),
        );
        if (null !== $json) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = $json;
        }
        $started = microtime(true);
        $result = ($this->transport)($this->environment->base_url() . $path, $args);
        $elapsed_ms = (int) round((microtime(true) - $started) * 1000);

        $status = $result['status'];
        $correlation_id = self::identifier((string) ($result['correlation_id'] ?? ''));
        $decoded = ExactJson::decode($result['body']);

        if (in_array($status, array(200, 201), true) && is_array($decoded)) {
            $this->log('debug', 'nellopay_request_succeeded', $method, $path, $status, $correlation_id, $elapsed_ms);
            return new NelloPayResponse($decoded, $status, $correlation_id);
        }
        if ($status >= 400 && is_array($decoded) && (is_string($decoded['type'] ?? null) || is_string($decoded['message'] ?? null))) {
            $type = self::code(is_string($decoded['type'] ?? null) ? $decoded['type'] : '');
            $this->log('warning', 'nellopay_request_failed', $method, $path, $status, $correlation_id, $elapsed_ms, $type);
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Typed properties of the exception (an integer, reduced codes, a markup-free short message) for the caller; nothing is output here.
            throw new NelloPayApiException(
                $status,
                $type,
                self::text(is_string($decoded['message'] ?? null) ? $decoded['message'] : ''),
                self::identifier(is_string($decoded['id'] ?? null) ? $decoded['id'] : ''),
                $correlation_id,
                self::error_fields($decoded['errors'] ?? null),
                self::code(is_string($decoded['errorReason'] ?? null) ? $decoded['errorReason'] : '')
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $this->log('error', 'nellopay_malformed_response', $method, $path, $status, $correlation_id, $elapsed_ms);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A fixed message with an integer and a reduced identifier for the log, never output.
        throw new NelloPayMalformedResponseException(sprintf('Nello Pay returned an unexpected response (HTTP %d).', (int) $status), $correlation_id);
    }

    /**
     * @param array<string, mixed> $args
     * @return array{status:int, body:string, correlation_id:string}
     */
    public static function wordpress_transport(string $url, array $args): array
    {
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            // The request may have reached Nello Pay; callers treat this as ambiguous.
            throw new NelloPayNetworkException('Nello Pay could not be reached: ' . esc_html((string) $response->get_error_code()));
        }
        $correlation_id = wp_remote_retrieve_header($response, 'x-correlation-id');
        return array(
            'status' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
            'correlation_id' => is_string($correlation_id) ? $correlation_id : '',
        );
    }

    /**
     * Names of the request fields Nello Pay rejected (never their values).
     *
     * @param mixed $errors
     * @return list<string>
     */
    private static function error_fields($errors): array
    {
        $fields = array();
        foreach (is_array($errors) ? $errors : array() as $error) {
            if (is_array($error) && is_string($error['field'] ?? null)) {
                $field = substr(preg_replace('/[^A-Za-z0-9_.\[\]]/', '', $error['field']) ?? '', 0, 64);
                if ('' !== $field) {
                    $fields[] = $field;
                }
            }
        }
        return array_slice(array_values(array_unique($fields)), 0, 10);
    }

    private static function code(string $value): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_]/', '', $value) ?? '', 0, 40);
    }

    private static function identifier(string $value): string
    {
        return substr(preg_replace('/[^A-Za-z0-9_\-]/', '', $value) ?? '', 0, 64);
    }

    /** Provider free text reduced to a short, markup-free line. */
    private static function text(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $value) ?? '';
        return trim(substr(trim($value), 0, 300));
    }

    private function log(string $level, string $event, string $method, string $path, int $status, string $correlation_id, int $elapsed_ms, string $error_code = ''): void
    {
        $this->logger?->log($level, $event, array(
            'environment' => $this->environment->name,
            'endpoint' => $method . ' ' . $path,
            'http_status' => $status,
            'correlation_id' => $correlation_id,
            'duration_ms' => $elapsed_ms,
            'error_code' => $error_code,
        ));
    }
}
