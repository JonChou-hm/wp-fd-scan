<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Exception;

/**
 * Nello Pay returned its documented error object (status, type, message).
 *
 * Observed in the Sandbox (docs/api/NELLO_PAY_CHECKOUT.md §9): an unknown key is HTTP 401 with
 * type AUTHORIZATION; a known key that may not use a service is HTTP 401 with type FAILURE;
 * a request that breaks a rule is HTTP 412 with type VALIDATION.
 */
final class NelloPayApiException extends NelloPayException
{
    public const TYPE_VALIDATION = 'VALIDATION';
    public const TYPE_FAILURE = 'FAILURE';
    public const TYPE_TIMEOUT = 'TIMEOUT';
    public const TYPE_AUTHORIZATION = 'AUTHORIZATION';

    /** @param list<string> $fields Names of rejected request fields. */
    public function __construct(
        public readonly int $http_status,
        public readonly string $error_type,
        public readonly string $error_message,
        public readonly string $error_id = '',
        string $correlation_id = '',
        public readonly array $fields = array(),
        public readonly string $error_reason = ''
    ) {
        parent::__construct(sprintf('Nello Pay API error %s (HTTP %d): %s', '' === $error_type ? 'UNKNOWN' : $error_type, $http_status, $error_message), $correlation_id);
    }

    public function is_ambiguous(): bool
    {
        // A server-side failure or a timeout does not prove that the request was rejected before
        // it was performed. A 4xx answer is a refusal, whatever its type.
        return $this->http_status >= 500 || 408 === $this->http_status || self::TYPE_TIMEOUT === $this->error_type;
    }

    /** Nello Pay does not know the key. */
    public function is_authorization_failure(): bool
    {
        if (self::TYPE_AUTHORIZATION === $this->error_type) {
            return true;
        }
        // A known key that may not use the requested service is answered with type FAILURE.
        return in_array($this->http_status, array(401, 403), true) && self::TYPE_FAILURE !== $this->error_type;
    }

    /** The key is known, but the account may not use the requested service. */
    public function is_service_not_enabled(): bool
    {
        return in_array($this->http_status, array(401, 403), true) && self::TYPE_FAILURE === $this->error_type;
    }

    public function safe_code(): string
    {
        $type = strtolower(preg_replace('/[^A-Za-z0-9_]/', '', $this->error_type) ?? '');
        return 'nellopay_' . ('' === $type ? 'api_error' : $type) . '_' . $this->http_status;
    }
}
