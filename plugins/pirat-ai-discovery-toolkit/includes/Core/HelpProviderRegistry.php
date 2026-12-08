<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/** Edition-neutral presentation callbacks; registration performs no service work. */
final class HelpProviderRegistry
{
    private const SLOTS = ['after_features', 'after_classic'];

    /** @var array<string,array{translations:callable,features:callable,sections:array<string,callable>}> */
    private static array $providers = [];

    /**
     * @param array<mixed> $sections
     */
    public static function register(string $id, callable $translations, callable $features, array $sections): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Help provider ID must not be empty.');
        }
        foreach ($sections as $slot => $renderer) {
            if (!in_array($slot, self::SLOTS, true) || !is_callable($renderer)) {
                throw new \InvalidArgumentException('Help sections require a known slot and callable renderer.');
            }
        }
        self::$providers[$id] = ['translations' => $translations, 'features' => $features, 'sections' => $sections];
    }

    public static function hasProviders(): bool
    {
        return self::$providers !== [];
    }

    /**
     * @param array<mixed> $base
     * @return array<mixed>
     */
    public static function translations(array $base): array
    {
        foreach (self::$providers as $provider) {
            $base = ($provider['translations'])($base);
            if (!is_array($base)) {
                throw new \UnexpectedValueException('Help translation provider must return an array.');
            }
        }
        return $base;
    }

    /**
     * @param array<mixed> $base
     * @return array<mixed>
     */
    public static function features(array $base): array
    {
        foreach (self::$providers as $provider) {
            $base = ($provider['features'])($base);
            if (!is_array($base)) {
                throw new \UnexpectedValueException('Help feature provider must return an array.');
            }
        }
        return $base;
    }

    public static function render(string $slot, ?callable $fallback = null): void
    {
        if (!in_array($slot, self::SLOTS, true)) {
            throw new \InvalidArgumentException('Unknown help section slot.');
        }
        $rendered = false;
        foreach (self::$providers as $provider) {
            if (isset($provider['sections'][$slot])) {
                $provider['sections'][$slot]();
                $rendered = true;
            }
        }
        if (!$rendered && $fallback !== null) {
            $fallback();
        }
    }
}
