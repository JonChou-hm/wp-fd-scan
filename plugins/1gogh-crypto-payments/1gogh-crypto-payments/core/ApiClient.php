<?php

namespace OneGoghPay\Core;

/**
 * Minimal client for the 1GOGH Business acquiring API: create an invoice, read it back.
 */
class ApiClient
{
    const DEFAULT_BASE_URL = 'https://exchange.1gogh.io';
    const INVOICES_PATH = '/api/v1/business/acquiring/invoices';

    /** @var string */
    private $baseUrl;

    /** @var string */
    private $apiKey;

    /** @var string */
    private $apiSecret;

    /** @var HttpTransport */
    private $transport;

    /** @var callable(): int */
    private $clock;

    /**
     * @param string $baseUrl
     * @param string $apiKey
     * @param string $apiSecret
     * @param HttpTransport $transport
     * @param callable|null $clock returns the unix time to sign with; injectable for tests
     */
    public function __construct(string $baseUrl, string $apiKey, string $apiSecret, HttpTransport $transport, ?callable $clock = null)
    {
        $this->baseUrl = rtrim($baseUrl ?: self::DEFAULT_BASE_URL, '/');
        $this->apiKey = trim($apiKey);
        $this->apiSecret = trim($apiSecret);
        $this->transport = $transport;
        $this->clock = $clock ?: 'time';
    }

    /**
     * Create a USD invoice. A repeated idempotency key returns the invoice created first.
     *
     * @param array<string, mixed> $fields amount, external_id, redirect_url, cancel_url, webhook_url, ...
     * @param string $idempotencyKey
     * @return array{invoice: array<string, mixed>, checkout_url: string}
     *
     * @throws ApiException
     */
    public function createInvoice(array $fields, string $idempotencyKey): array
    {
        $data = $this->request('POST', self::INVOICES_PATH, $fields + ['currency' => 'USD'], [
            'Idempotency-Key' => $idempotencyKey,
        ]);

        if (empty($data['invoice']['id']) || empty($data['checkout_url'])) {
            throw new ApiException('Payment service returned an invoice without an id or checkout link', 0, 'MALFORMED_RESPONSE');
        }

        return $data;
    }

    /**
     * Read an invoice — the authoritative status, never taken from a webhook body alone.
     *
     * @param string $invoiceId
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    public function getInvoice(string $invoiceId): array
    {
        $data = $this->request('GET', self::INVOICES_PATH . '/' . rawurlencode($invoiceId), null);

        if (empty($data['id'])) {
            throw new ApiException('Payment service returned an invoice without an id', 0, 'MALFORMED_RESPONSE');
        }

        return $data;
    }

    /**
     * @param string $method
     * @param string $path
     * @param array<string, mixed>|null $payload
     * @param array<string, string> $extraHeaders
     * @return array<string, mixed> the envelope's `data`
     *
     * @throws ApiException
     */
    private function request(string $method, string $path, $payload, array $extraHeaders = []): array
    {
        if (!$this->apiKey || !$this->apiSecret) {
            throw new ApiException('API key and API secret are not configured', 0, 'NOT_CONFIGURED');
        }

        $url = $this->baseUrl . $path;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- shared with OpenCart, where wp_json_encode() does not exist.
        $body = $payload === null ? '' : (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (int) call_user_func($this->clock);

        $headers = $extraHeaders + [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-API-Key' => $this->apiKey,
            'X-Timestamp' => (string) $timestamp,
            'X-Nonce' => bin2hex(random_bytes(16)),
            'X-Signature' => RequestSigner::sign($this->apiSecret, $timestamp, $method, $url, $body),
        ];

        $response = $this->transport->send($method, $url, $headers, $body);
        $decoded = json_decode($response['body'], true);
        $status = (int) $response['status'];

        if ($status >= 200 && $status < 300 && is_array($decoded) && !empty($decoded['success']) && isset($decoded['data']) && is_array($decoded['data'])) {
            return $decoded['data'];
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain-text message, escaped by the platform where it is shown.
        throw new ApiException(self::errorMessage($decoded, $status), $status, isset($decoded['error']['code']) ? (string) $decoded['error']['code'] : '');
    }

    /**
     * The API answers `{"error": {"code", "message"}}`; a validation failure answers
     * `{"message", "errors": {field: [..]}}` — the first field error is the useful one.
     *
     * @param mixed $decoded
     * @param int $status
     * @return string
     */
    private static function errorMessage($decoded, int $status): string
    {
        if (isset($decoded['errors']) && is_array($decoded['errors'])) {
            $first = reset($decoded['errors']);

            return is_array($first) ? (string) reset($first) : (string) $first;
        }

        if (isset($decoded['error']['message'])) {
            return (string) $decoded['error']['message'];
        }

        if (isset($decoded['message'])) {
            return (string) $decoded['message'];
        }

        return 'Payment service answered HTTP ' . $status;
    }
}
