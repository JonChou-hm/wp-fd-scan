<?php
namespace OwnerTrail\Http;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class HttpResponse
{
    /** @var int|null */
    public $status;
    /** @var string */
    public $body;
    /** @var string|null */
    public $error;
    /** @var array<string, string> lower-case header name => value; only those a caller asked to keep */
    public $headers;

    public function __construct(?int $status, string $body = '', ?string $error = null, array $headers = array())
    {
        $this->status = $status;
        $this->body = $body;
        $this->error = $error;
        $this->headers = $headers;
    }

    public function isOk(): bool
    {
        return $this->error === null && $this->status !== null && $this->status >= 200 && $this->status < 300;
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}
