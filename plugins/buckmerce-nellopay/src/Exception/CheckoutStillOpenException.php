<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Exception;

/**
 * The customer started a bank payment for the order that may still be approved at the bank.
 * A second payment is not created until that one has ended.
 */
final class CheckoutStillOpenException extends PaymentAttemptBusyException
{
    public function __construct(public readonly int $retry_after_seconds)
    {
        parent::__construct('A bank payment for this order is still waiting for approval.');
    }
}
