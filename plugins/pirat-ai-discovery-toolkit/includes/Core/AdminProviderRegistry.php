<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral admin registration seam for optional capability providers.
 *
 * Core owns only stable registration phases. FULL/PRO providers contribute
 * callbacks without making the Core Admin constructor depend on optional
 * implementation services.
 */
final class AdminProviderRegistry
{
    public const PHASE_AFTER_CRAWLER_STATS = 'after_crawler_stats';
    public const PHASE_AFTER_SUBMISSION = 'after_submission';
    public const PHASE_AFTER_CRAWLER_HISTORY = 'after_crawler_history';
    public const PHASE_AFTER_CRAWLER_BACKUP = 'after_crawler_backup';

    public const MENU_AFTER_SETTINGS = 'after_settings';
    public const MENU_AFTER_CRAWLERS = 'after_crawlers';
    public const MENU_AFTER_AGENT_MONITORING = 'after_agent_monitoring';
    public const MENU_AFTER_AI_INDEX_FEED = 'after_ai_index_feed';

    public const SETTINGS_AFTER_DETECTOR = 'after_detector';
    public const SETTINGS_AFTER_SITEMAP_URLS = 'after_sitemap_urls';
    public const SETTINGS_AFTER_DELETE_DATA = 'after_delete_data';
    public const SETTINGS_AFTER_CLASSIC_SITEMAP = 'after_classic_sitemap';

    /** @var array<string,array<string,list<callable>>> */
    private static array $hookProviders = [];

    /** @var array<string,array<string,list<callable>>> */
    private static array $menuProviders = [];

    /** @var array<string,array<string,list<callable>>> */
    private static array $settingsProviders = [];

    public static function register(string $id, string $phase, callable $hookRegistrar): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Admin provider ID must not be empty.');
        }
        if (!in_array($phase, [
            self::PHASE_AFTER_CRAWLER_STATS,
            self::PHASE_AFTER_SUBMISSION,
            self::PHASE_AFTER_CRAWLER_HISTORY,
            self::PHASE_AFTER_CRAWLER_BACKUP,
        ], true)) {
            throw new \InvalidArgumentException('Unknown admin provider phase: ' . esc_html($phase));
        }

        self::$hookProviders[$phase][$id] ??= [];
        self::$hookProviders[$phase][$id][] = $hookRegistrar;
    }

    public static function register_hooks(string $phase, object $admin): void
    {
        if (!isset(self::$hookProviders[$phase])) {
            return;
        }
        foreach (self::$hookProviders[$phase] as $registrars) {
            foreach ($registrars as $registrar) {
                $registrar($admin);
            }
        }
    }


    public static function register_menu(string $id, string $phase, callable $menuRegistrar): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Admin menu provider ID must not be empty.');
        }
        if (!in_array($phase, [
            self::MENU_AFTER_SETTINGS,
            self::MENU_AFTER_CRAWLERS,
            self::MENU_AFTER_AGENT_MONITORING,
            self::MENU_AFTER_AI_INDEX_FEED,
        ], true)) {
            throw new \InvalidArgumentException('Unknown admin menu provider phase: ' . esc_html($phase));
        }

        self::$menuProviders[$phase][$id] ??= [];
        self::$menuProviders[$phase][$id][] = $menuRegistrar;
    }

    /**
     * @param array<mixed> $labels
     */
    public static function register_menus(string $phase, object $admin, array $labels): void
    {
        if (!isset(self::$menuProviders[$phase])) {
            return;
        }
        foreach (self::$menuProviders[$phase] as $registrars) {
            foreach ($registrars as $registrar) {
                $registrar($admin, $labels);
            }
        }
    }


    public static function register_settings_provider(string $id, string $phase, callable $settingsRegistrar): void
    {
        $id = trim($id);
        if ($id === '') {
            throw new \InvalidArgumentException('Admin settings provider ID must not be empty.');
        }
        if (!in_array($phase, [
            self::SETTINGS_AFTER_DETECTOR,
            self::SETTINGS_AFTER_SITEMAP_URLS,
            self::SETTINGS_AFTER_DELETE_DATA,
            self::SETTINGS_AFTER_CLASSIC_SITEMAP,
        ], true)) {
            throw new \InvalidArgumentException('Unknown admin settings provider phase: ' . esc_html($phase));
        }

        self::$settingsProviders[$phase][$id] ??= [];
        self::$settingsProviders[$phase][$id][] = $settingsRegistrar;
    }

    public static function register_settings(string $phase, object $admin): void
    {
        if (!isset(self::$settingsProviders[$phase])) {
            return;
        }
        foreach (self::$settingsProviders[$phase] as $registrars) {
            foreach ($registrars as $registrar) {
                $registrar($admin);
            }
        }
    }

    /** @return array<string,list<string>> */
    public static function provider_ids_by_phase(): array
    {
        $result = [];
        foreach (self::$hookProviders as $phase => $providers) {
            $result[$phase] = array_keys($providers);
        }
        return $result;
    }

    /** @return array<string,list<string>> */
    public static function menu_provider_ids_by_phase(): array
    {
        $result = [];
        foreach (self::$menuProviders as $phase => $providers) {
            $result[$phase] = array_keys($providers);
        }
        return $result;
    }

    /** @return array<string,list<string>> */
    public static function settings_provider_ids_by_phase(): array
    {
        $result = [];
        foreach (self::$settingsProviders as $phase => $providers) {
            $result[$phase] = array_keys($providers);
        }
        return $result;
    }
}
