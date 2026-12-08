<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Exception;

/** Nello Pay responded, but the body is not the documented schema. */
final class NelloPayMalformedResponseException extends NelloPayException
{
    public function safe_code(): string
    {
        return 'nellopay_malformed_response';
    }
}
