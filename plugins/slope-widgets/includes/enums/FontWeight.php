<?php
declare(strict_types=1);

namespace SlopeWidgets\Enums;

/**
 * Values must be valid to be used directly into CSS
 */
final class FontWeight extends AbstractEnum
{
    const LIGHT = '300';
    const REGULAR = '400';
    const MEDIUM = '500';
    const SEMIBOLD = '600';
    const BOLD = '700';
}
