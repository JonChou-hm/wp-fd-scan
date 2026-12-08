<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral lifecycle seam for optional capability providers.
 *
 * Core owns orchestration only. FULL/PRO implementations register callbacks
 * without making Activator depend directly on optional service classes.
 */
final class LifecycleProviderRegistry
{
    /**
     * @var array<string,array{defaults:callable,deactivate:callable|null}>
     */
    private static array $providers = [];

    public static function register(string $id, callable $defaults, ?callable $deactivate = null): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Lifecycle provider ID must not be empty.');
        }

        self::$providers[$id] = [
            'defaults' => $defaults,
            'deactivate' => $deactivate,
        ];
    }

    /**
     * Return defaults from all registered providers in registration order.
     * Later providers may intentionally replace an earlier key.
     *
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        $defaults = [];

        foreach (self::$providers as $provider) {
            $provided = ($provider['defaults'])();
            if (!is_array($provided)) {
                throw new \UnexpectedValueException('Lifecycle provider defaults must be an array.');
            }

            foreach ($provided as $option => $value) {
                if (!is_string($option) || $option === '') {
                    throw new \UnexpectedValueException('Lifecycle provider option names must be non-empty strings.');
                }
                $defaults[$option] = $value;
            }
        }

        return $defaults;
    }

    public static function deactivate(): void
    {
        foreach (array_reverse(self::$providers, true) as $provider) {
            if ($provider['deactivate'] !== null) {
                ($provider['deactivate'])();
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function provider_ids(): array
    {
        return array_keys(self::$providers);
    }
}
