<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\DTO;

use Buckmerce\NelloPay\NelloPay\Exception\WebhookRejectedException;
use Buckmerce\NelloPay\Support\Decimal;

/**
 * One payment status update delivered by the Nello Pay webhook, reduced to the fields
 * the plugin uses. Debtor and creditor names and account numbers are deliberately not kept.
 */
final class WebhookEvent
{
    /** The payload carried an amount that is not a plain decimal with at most two decimals. */
    public const AMOUNT_UNREADABLE = 'unreadable';

    public function __construct(
        public readonly string $checkout_id,
        public readonly string $reference_id,
        public readonly string $status,
        public readonly string $transaction_status,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $abort_reason,
        public readonly string $end_to_end_id,
        public readonly string $created_at,
        public readonly string $modified_at,
        public readonly bool $batch
    ) {
    }

    /**
     * @param array<int|string, mixed> $data Decoded with ExactJson (numbers are strings).
     * @throws WebhookRejectedException
     */
    public static function from_payload(array $data): self
    {
        $checkout_id = Fields::identifier($data, 'id');
        $status = Fields::code($data, 'status');
        if (strlen($checkout_id) < CheckoutSession::MIN_ID_LENGTH || '' === $status) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::INVALID_PAYLOAD);
        }
        $payment = Fields::object($data, 'payment');
        return new self(
            $checkout_id,
            Fields::identifier($data, 'referenceId'),
            $status,
            Fields::code($payment, 'transactionStatus'),
            self::amount($payment['amount'] ?? null),
            Fields::code($payment, 'currency', 3),
            Fields::code($data, 'abortReason'),
            Fields::identifier($data, 'endToEndId'),
            Fields::timestamp($data, 'createdDate'),
            Fields::timestamp($data, 'lastModifiedDate'),
            // Batch checkouts (API v2) list their payments; the plugin never creates one.
            isset($data['payments'])
        );
    }

    /** @return array<string, string|bool> */
    public function to_array(): array
    {
        return array(
            'checkout_id' => $this->checkout_id,
            'reference_id' => $this->reference_id,
            'status' => $this->status,
            'transaction_status' => $this->transaction_status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'abort_reason' => $this->abort_reason,
            'end_to_end_id' => $this->end_to_end_id,
            'created_at' => $this->created_at,
            'modified_at' => $this->modified_at,
            'batch' => $this->batch,
        );
    }

    /** @param array<int|string, mixed> $data A row written by to_array(). */
    public static function from_array(array $data): ?self
    {
        $string = static fn (string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';
        if ('' === $string('checkout_id') || '' === $string('status')) {
            return null;
        }
        return new self(
            $string('checkout_id'),
            $string('reference_id'),
            $string('status'),
            $string('transaction_status'),
            $string('amount'),
            $string('currency'),
            $string('abort_reason'),
            $string('end_to_end_id'),
            $string('created_at'),
            $string('modified_at'),
            true === ($data['batch'] ?? false)
        );
    }

    /**
     * Identity of the update. Nello Pay sends no event ID and delivers at least once, so the
     * same update is recognised by its content.
     */
    public function key(): string
    {
        return hash('sha256', (string) json_encode($this->to_array(), JSON_UNESCAPED_SLASHES));
    }

    public function has_amount(): bool
    {
        return '' !== $this->amount;
    }

    /** @param mixed $value */
    private static function amount($value): string
    {
        if (null === $value || '' === $value) {
            // The bank does not always report the amount.
            return '';
        }
        if (! is_string($value)) {
            return self::AMOUNT_UNREADABLE;
        }
        $normal = Decimal::normalise($value);
        if ('' === $normal || Decimal::scale($normal) > 2 || strlen($normal) > 16) {
            return self::AMOUNT_UNREADABLE;
        }
        [$whole, $fraction] = array_pad(explode('.', $normal, 2), 2, '');
        return $whole . '.' . str_pad($fraction, 2, '0');
    }
}
