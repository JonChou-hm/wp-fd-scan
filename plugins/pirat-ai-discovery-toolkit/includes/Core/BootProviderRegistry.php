<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral boot seam for optional capability providers.
 *
 * Core owns only the ordered boot phases. FULL/PRO providers register
 * callbacks into those phases without making Core depend on optional services.
 */
final class BootProviderRegistry
{
    public const PHASE_AFTER_DETECTOR = 'after_detector';
    public const PHASE_AFTER_ROBOTS = 'after_robots';

    /**
     * @var array<string,array<string,list<callable>>>
     */
    private static array $providers = [];

    public static function register(string $id, string $phase, callable $callback): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Boot provider ID must not be empty.');
        }
        if (!in_array($phase, [self::PHASE_AFTER_DETECTOR, self::PHASE_AFTER_ROBOTS], true)) {
            throw new \InvalidArgumentException('Unknown boot provider phase: ' . esc_html($phase));
        }

        self::$providers[$phase][$id] ??= [];
        self::$providers[$phase][$id][] = $callback;
    }

    public static function boot(string $phase): void
    {
        if (!isset(self::$providers[$phase])) {
            return;
        }

        foreach (self::$providers[$phase] as $callbacks) {
            foreach ($callbacks as $callback) {
                $callback();
            }
        }
    }

    /**
     * @return array<string,list<string>>
     */
    public static function provider_ids_by_phase(): array
    {
        $result = [];
        foreach (self::$providers as $phase => $providers) {
            $result[$phase] = array_keys($providers);
        }
        return $result;
    }
}
