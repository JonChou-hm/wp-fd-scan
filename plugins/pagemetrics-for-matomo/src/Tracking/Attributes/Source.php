<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking\Attributes;

use Pagemachine\MatomoTracking\Tracking\AttributeInterface;

final class Source implements AttributeInterface
{
    public function __construct(private readonly string $source)
    {
    }

    public function toParameters(): array
    {
        return ['source' => $this->source];
    }
}
