<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Exception;

use Buckmerce\NelloPay\Exception\PluginException;

/** Base class for Nello Pay API failures. Messages never contain credentials. */
class NelloPayException extends PluginException
{
    public function __construct(string $message, private readonly string $correlation_id = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** Value of the x-correlation-id response header, for Neonomics support. */
    public function correlation_id(): string
    {
        return $this->correlation_id;
    }

    /**
     * True when the request may have been processed by Nello Pay even though no usable
     * response was received. Create operations must not assume that nothing happened.
     */
    public function is_ambiguous(): bool
    {
        return true;
    }

    /** Short, non-sensitive code suitable for logs and order meta. */
    public function safe_code(): string
    {
        return 'nellopay_error';
    }
}
