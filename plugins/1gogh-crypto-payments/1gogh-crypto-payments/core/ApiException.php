<?php

namespace OneGoghPay\Core;

/**
 * A request to the 1GOGH Business API failed: transport error, non-2xx answer or a malformed body.
 */
class ApiException extends \RuntimeException
{
    /** @var int */
    private $httpStatus;

    /** @var string */
    private $errorCode;

    /**
     * @param string $message
     * @param int $httpStatus 0 when the request never got an answer
     * @param string $errorCode the API's `error.code`, or a local code for transport failures
     */
    public function __construct(string $message, int $httpStatus = 0, string $errorCode = '')
    {
        parent::__construct($message, $httpStatus);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
    }

    /**
     * @return int
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * @return string
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
