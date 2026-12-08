<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Payment;

/** What process_payment() must do next for the order. */
final class StartResult
{
    /** Send the customer to the hosted Nello Pay checkout. */
    public const REDIRECT = 'redirect';
    /** The customer already approved a bank payment for this order: show the order. */
    public const AUTHORIZED = 'authorized';

    public function __construct(public readonly string $outcome, public readonly string $redirect_url = '')
    {
    }
}
