<?php
/**
 * eBay API Exception - framework-agnostic.
 */

namespace LFLister\Api;

class ApiException extends \RuntimeException
{
    public function __construct(string $message, int $ebay_code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $ebay_code, $previous);
    }

    public function getEbayCode(): int
    {
        return $this->getCode();
    }
}
