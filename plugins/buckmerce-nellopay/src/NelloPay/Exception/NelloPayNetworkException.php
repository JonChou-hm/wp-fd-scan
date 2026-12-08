<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Exception;

/** Transport failure or timeout: Nello Pay may or may not have processed the request. */
final class NelloPayNetworkException extends NelloPayException
{
    public function safe_code(): string
    {
        return 'nellopay_network_error';
    }
}
