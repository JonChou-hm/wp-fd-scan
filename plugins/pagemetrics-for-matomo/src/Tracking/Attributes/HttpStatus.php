<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking\Attributes;

use Pagemachine\MatomoTracking\Tracking\AttributeInterface;

final class HttpStatus implements AttributeInterface
{
    public function __construct(private readonly int $statusCode)
    {
    }

    public function toParameters(): array
    {
        return ['http_status' => $this->statusCode];
    }
}
