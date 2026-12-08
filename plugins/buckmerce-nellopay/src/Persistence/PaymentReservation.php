<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

final class PaymentReservation
{
    public const ACQUIRED = 'acquired';
    public const BUSY = 'busy';
    public const ACTIVE_CHECKOUT = 'active_checkout';
    public const ERROR = 'error';

    public function __construct(public readonly string $status, public readonly string $owner_token = '')
    {
    }
}
