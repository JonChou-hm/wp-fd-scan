<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

/** Durable lifecycle of one order's checkout creation fence. */
final class PaymentLockStatus
{
    /** Reserved; no Nello Pay call can have happened yet. */
    public const PREPARING = 'preparing';
    /** POST /api/v1/checkout-requests may have reached Nello Pay. */
    public const CREATING = 'creating';
    /** Nello Pay returned a checkout and its ID is durably recorded in this row. */
    public const CREATED = 'created';
    /** Outcome unknown. Safe to replace: the address of an unknown checkout was never given to the customer. */
    public const UNCERTAIN = 'uncertain';
    /** Nello Pay definitively rejected the create request. */
    public const FAILED = 'failed';
    /** The checkout of the row was retired (ended or unusable) so a new attempt may start. */
    public const RETIRED = 'retired';

    private function __construct()
    {
    }
}
