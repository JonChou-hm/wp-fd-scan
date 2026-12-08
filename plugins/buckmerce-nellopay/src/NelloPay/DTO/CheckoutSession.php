<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\DTO;

use Buckmerce\NelloPay\NelloPay\Client\NelloPayResponse;
use Buckmerce\NelloPay\NelloPay\Exception\NelloPayMalformedResponseException;
use Buckmerce\NelloPay\NelloPay\NelloPayEnvironment;

/**
 * A created checkout request: its ID (the key of every later webhook) and the hosted page the
 * customer must open. The page stays available for 15 minutes.
 */
final class CheckoutSession
{
    /** Checkout IDs are UUIDs; anything much shorter is not one. */
    public const MIN_ID_LENGTH = 8;

    /** Verification of Payee statuses that need the merchant's attention. */
    public const PAYEE_ATTENTION = array('NOTICE', 'INVALID', 'WARNING', 'FAILED');

    /** @param list<string> $payee_reasons */
    public function __construct(
        public readonly string $id,
        public readonly string $redirect_url,
        public readonly string $payee_status,
        public readonly array $payee_reasons,
        public readonly string $correlation_id
    ) {
    }

    /** @throws NelloPayMalformedResponseException */
    public static function from_response(NelloPayResponse $response): self
    {
        $id = Fields::identifier($response->data, 'id');
        if (strlen($id) < self::MIN_ID_LENGTH) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A fixed message and a reduced identifier for the log, never output.
            throw new NelloPayMalformedResponseException('Nello Pay did not return a checkout ID.', $response->correlation_id);
        }
        $url = $response->data['redirectUrl'] ?? null;
        if (! is_string($url) || ! NelloPayEnvironment::is_checkout_url($url)) {
            // Never send a customer to an address that is not a Nello Pay checkout page.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A fixed message and a reduced identifier for the log, never output.
            throw new NelloPayMalformedResponseException('Nello Pay did not return a usable checkout address.', $response->correlation_id);
        }
        $verification = Fields::object($response->data, 'payeeVerification');
        $reasons = array();
        foreach (Fields::object($verification, 'reasons') as $reason) {
            $code = is_array($reason) ? Fields::code($reason, 'code', 64) : '';
            if ('' !== $code) {
                $reasons[] = $code;
            }
        }
        return new self($id, $url, Fields::code($verification, 'status'), array_slice($reasons, 0, 5), $response->correlation_id);
    }

    public function payee_needs_attention(): bool
    {
        return in_array($this->payee_status, self::PAYEE_ATTENTION, true);
    }
}
