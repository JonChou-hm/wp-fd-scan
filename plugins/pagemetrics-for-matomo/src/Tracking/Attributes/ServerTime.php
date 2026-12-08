<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking\Attributes;

use Pagemachine\MatomoTracking\Tracking\AttributeInterface;

final class ServerTime implements AttributeInterface
{
    public function __construct(private readonly int $milliseconds)
    {
    }

    public function toParameters(): array
    {
        return ['pf_srv' => $this->milliseconds];
    }
}
