<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Tracking\Attributes;

use Pagemachine\MatomoTracking\Tracking\AttributeInterface;

final class RecordingMode implements AttributeInterface
{
    public function __construct(private readonly int $mode)
    {
    }

    public function toParameters(): array
    {
        return ['recMode' => $this->mode];
    }
}
