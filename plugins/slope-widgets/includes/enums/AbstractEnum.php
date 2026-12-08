<?php
declare(strict_types=1);

namespace SlopeWidgets\Enums;

/**
 * Base class for creating enumerations with value objects whose validity is guaranteed.
 */
abstract class AbstractEnum
{
    final private function __construct()
    {
    }

    public static function all(): array
    {
        $reflection = new \ReflectionClass(static::class);
        return $reflection->getConstants();
    }
}
