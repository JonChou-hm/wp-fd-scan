<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/** Edition-neutral, ordered presentation slots. No action or data-access authorization. */
final class AdminViewProviderRegistry
{
    public const DIAGNOSTICS_PANEL = 'diagnostics_panel';
    public const DIAGNOSTICS_LINKS = 'diagnostics_links';
    public const REPORTS_INTRO = 'reports_intro';
    public const REPORTS_EXPORTS = 'reports_exports';
    public const CRAWLER_NOTE = 'crawler_note';
    public const CRAWLER_ACTIONS = 'crawler_actions';

    private const SLOTS = [
        self::DIAGNOSTICS_PANEL,
        self::DIAGNOSTICS_LINKS,
        self::REPORTS_INTRO,
        self::REPORTS_EXPORTS,
        self::CRAWLER_NOTE,
        self::CRAWLER_ACTIONS,
    ];

    /** @var array<string,array<string,callable>> */
    private static array $providers = [];

    /**
     * @param array<mixed> $renderers
     */
    public static function register(string $id, array $renderers): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Admin view provider ID must not be empty.');
        }
        foreach ($renderers as $slot => $renderer) {
            if (!in_array($slot, self::SLOTS, true) || !is_callable($renderer)) {
                throw new \InvalidArgumentException('Admin views require a known slot and callable renderer.');
            }
        }
        self::$providers[$id] = $renderers;
    }

    /**
     * @param array<mixed> $context
     */
    public static function render(string $slot, array $context = [], ?callable $fallback = null): void
    {
        if (!in_array($slot, self::SLOTS, true)) {
            throw new \InvalidArgumentException('Unknown admin view slot.');
        }
        $rendered = false;
        foreach (self::$providers as $renderers) {
            if (isset($renderers[$slot])) {
                $renderers[$slot]($context);
                $rendered = true;
            }
        }
        if (!$rendered && $fallback !== null) {
            $fallback($context);
        }
    }
}
