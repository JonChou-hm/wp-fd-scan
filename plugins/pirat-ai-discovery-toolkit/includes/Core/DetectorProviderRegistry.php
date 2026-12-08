<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class DetectorProviderRegistry
{
    /** @var array<mixed> */
    private static array $providers = [];

    public static function register(string $id, callable $observer): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Detector provider ID must not be empty.');
        }
        self::$providers[$id] = $observer;
    }

    /**
     * @param array<mixed> $detected
     */
    public static function observe(array $detected, string $uri): void
    {
        foreach (self::$providers as $observer) {
            $observer($detected, $uri);
        }
    }

    /**
     * @return array<mixed>
     */
    public static function provider_ids(): array
    {
        return array_keys(self::$providers);
    }
}
