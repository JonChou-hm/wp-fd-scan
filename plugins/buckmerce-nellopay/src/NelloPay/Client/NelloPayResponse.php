<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Client;

/** Successful (HTTP 200/201) decoded Nello Pay response. Numbers are decimal strings (ExactJson). */
final class NelloPayResponse
{
    /** @param array<int|string, mixed> $data */
    public function __construct(public readonly array $data, public readonly int $http_status, public readonly string $correlation_id)
    {
    }
}
