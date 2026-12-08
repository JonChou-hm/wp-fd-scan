<?php

namespace SoftminalCache\App\Ai\Handlers;

use SoftminalCache\App\Ai\ActivityLog;
use SoftminalCache\App\Ai\Outcome;
use SoftminalCache\App\Ai\SettingsGuide;
use SoftminalCache\App\Ai\ToolError;
use SoftminalCache\App\Audit\Runner;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\DropIn;
use SoftminalCache\App\Cache\LoopbackTest;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Cache\StaticCopies;
use SoftminalCache\App\Cache\Stats;
use SoftminalCache\App\Cache\WpConfig;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Core\SafeMode;
use SoftminalCache\App\Database\Cleaner;
use SoftminalCache\App\Database\Insights;
use SoftminalCache\App\Database\Settings as DatabaseSettings;
use SoftminalCache\App\Database\Tables;
use SoftminalCache\App\Debug\Log;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\ObjectCache\ObjectCache;
use SoftminalCache\App\PageSpeed\PageSpeed;
use SoftminalCache\App\Preload\Preloader;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The read tools. Each one is a thin call into the services the admin screen's REST controllers use;
 * nothing here changes the site.
 */
final class ReadTools
{
    /** What each page cache mode means, for the AI. */
    const MODES = [
        'dropin'   => 'Full speed: saved pages are served before WordPress loads.',
        'fallback' => 'Saved pages are served from inside WordPress (WP_CACHE is not set, or the site is a multisite). Works, a little slower.',
        'conflict' => 'Another cache plugin, drop-in or host cache handles pages, so this plugin does not save or serve them.',
        'off'      => 'Page cache is turned off.',
    ];

    public static function status(): Outcome
    {
        $settings = Config::get();
        $state    = Config::state();
        $mode     = PageCache::mode();
        $undo     = Snapshots::undoable();
        $edge     = Edge::status();
        $object   = ObjectCache::status();
        $check    = SelfCheck::last();

        $data = [
            'site'           => home_url('/'),
            'plugin_version' => SOFTMINAL_CACHE_VERSION,
            'page_cache'     => [
                'on'                => $settings['enabled'],
                'mode'              => $mode,
                'mode_meaning'      => self::MODES[$mode] ?? '',
                'drop_in'           => DropIn::status(),
                'wp_cache_constant' => WpConfig::isOn(),
                'served_without_php' => StaticCopies::active($settings),
                'lifetime_seconds'  => $settings['lifetime'],
            ],
            'stored'         => Stats::collect(),
            'visits'         => Stats::visits(),
            'last_purge'     => isset($state['last_purge']) ? self::time((int) $state['last_purge']) : null,
            'preload'        => Preloader::status(),
            'safe_mode'      => ['on' => SafeMode::active(), 'source' => SafeMode::source()],
            'last_change'    => $undo === null ? null : ['history_id' => $undo['id'], 'what' => $undo['label'], 'at' => self::time($undo['at']), 'can_undo' => true],
            'last_self_check' => $check === null ? null : [
                'ok'       => !empty($check['ok']),
                'change'   => (string) ($check['label'] ?? ''),
                'at'       => self::time((int) ($check['at'] ?? 0)),
                'reverted' => !empty($check['reverted']),
                'problems' => array_values((array) ($check['problems'] ?? [])),
            ],
            'conflicts'      => Compat::summary(),
            'module_errors'  => Modules::errors(),
            'config_file'    => ConfigFile::summary(),
            'object_cache'   => ['drop_in' => $object['dropIn'], 'connected' => is_array($object['live']) ? $object['live']['connected'] : null],
            'edge'           => [
                'cloudflare' => $edge['cloudflare']['connected'],
                'bunny'      => $edge['bunny']['connected'],
                'varnish'    => !empty($edge['varnish']['enabled']),
            ],
            'multisite'      => is_multisite(),
        ];

        $summary = sprintf(
            /* translators: 1: page cache mode, e.g. "dropin", 2: number of stored pages */
            __('Status read: mode %1$s, %2$d pages stored.', 'softminal-cache'),
            $mode,
            $data['stored']['pages']
        );

        return new Outcome($data, $summary);
    }

    public static function settings(): Outcome
    {
        $settings = Config::get();
        $data     = [
            'managed_by_config_file' => ConfigFile::isManaged(),
            'settings'               => SettingsGuide::describe($settings),
            'how_to_change'          => 'Use update_settings with the same shape: top-level keys, and modules as nested objects ({"modules": {"js": {"defer": true}}}). Lists of lines (exclusions, cookies, ignored_params, user_agents, purge_urls) are sent as one string with one entry per line.',
        ];

        return new Outcome($data, __('Settings read.', 'softminal-cache'));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function checkPage(array $args): Outcome
    {
        $url = self::ownUrl((string) ($args['url'] ?? ''));

        // Two visits as a logged-out visitor: the first may build the page, the second shows what visitors get.
        $first  = LoopbackTest::fetch($url);
        $second = LoopbackTest::fetch($url);
        if (!$first['ok'] && !$second['ok']) {
            throw new ToolError('The page could not be loaded from the server: ' . $second['error']); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        $header = $second['cache'];
        $data   = [
            'url'    => $url,
            'first'  => $first,
            'second' => $second,
            'result' => self::explain($header, Config::get()['status_header']),
        ];

        return new Outcome($data, sprintf(
            /* translators: 1: page address, 2: cache result such as HIT or MISS */
            __('Checked %1$s: %2$s', 'softminal-cache'),
            $url,
            $header === '' ? __('no cache header', 'softminal-cache') : $header
        ));
    }

    public static function audit(): Outcome
    {
        $state = Runner::state();
        $fixes = [];
        foreach ((array) $state['fixes'] as $fix) {
            $fixes[] = [
                'fix_id'      => (string) $fix['id'],
                'problem'     => (string) $fix['title'],
                'fix'         => (string) $fix['fix'],
                'risk'        => (string) $fix['risk'],
                'safe'        => (bool) $fix['safe'],
                'one_click'   => empty($fix['manual']) && !empty($fix['patch']),
                'needs_owner' => !empty($fix['manual']),
                'google'      => $fix['google'] ?? null,
            ];
        }

        $data = [
            'latest'  => $state['latest'],
            'before'  => $state['before'],
            'fixes'   => $fixes,
            'done'    => $state['done'],
            'handled' => $state['handled'],
            'note'    => $state['latest'] === null
                ? 'No audit has been run yet. The audit runs in the owner\'s browser: ask the owner to click "Run audit" on the Softminal Cache Dashboard.'
                : 'Apply a one-click fix with apply_fix and its fix_id. Fixes marked needs_owner are steps for the owner or the host.',
        ];

        return new Outcome($data, sprintf(
            /* translators: %d: number of open fixes */
            _n('Audit read: %d fix open.', 'Audit read: %d fixes open.', count($fixes), 'softminal-cache'),
            count($fixes)
        ));
    }

    public static function pagespeed(): Outcome
    {
        $status = PageSpeed::status();
        unset($status['pages']);

        return new Outcome($status, __('PageSpeed results read.', 'softminal-cache'));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function history(array $args): Outcome
    {
        $limit   = isset($args['limit']) ? max(1, min(50, (int) $args['limit'])) : 20;
        $entries = Snapshots::recent($limit);
        $apps    = ActivityLog::appsFor(array_column($entries, 'id'));
        $undo    = Snapshots::undoable();

        $items = [];
        foreach ($entries as $index => $entry) {
            $items[] = [
                'history_id' => $entry['id'],
                'what'       => $entry['label'],
                'at'         => self::time($entry['at']),
                'by_app'     => $apps[$entry['id']] ?? null,
                'current'    => $index === 0 && !$entry['undone'],
                'undone'     => $entry['undone'],
            ];
        }

        $data = ['items' => $items, 'total' => Snapshots::count(), 'can_undo' => $undo === null ? null : $undo['id']];

        return new Outcome($data, __('Settings history read.', 'softminal-cache'));
    }

    public static function databaseOverview(): Outcome
    {
        $settings = DatabaseSettings::get();
        $tasks    = [];
        foreach (Insights::stuckTasks() as $task) {
            $tasks[] = ['hook' => $task['hook'], 'overdue_seconds' => $task['overdue']];
        }

        $data = [
            'cleanup'         => ['keep_revisions' => $settings['keep'], 'items' => Cleaner::summary($settings['keep'])],
            'size'            => Insights::sizes(),
            'autoload'        => Insights::autoload(),
            'stuck_tasks'     => $tasks,
            'myisam_tables'   => count(Tables::plan('innodb', Tables::status())),
            'note'            => 'Counts only; nothing was deleted. Cleaning up is done by the owner on the Database screen.',
        ];

        return new Outcome($data, __('Database overview read.', 'softminal-cache'));
    }

    /**
     * @param array<string, mixed> $args
     */
    public static function debugLog(array $args): Outcome
    {
        if (!Log::enabled()) {
            return new Outcome(
                ['on' => false, 'lines' => [], 'note' => 'The debug log is off. The owner can switch it on in Tools → Debug log; it switches itself off after 24 hours.'],
                __('Debug log is off.', 'softminal-cache')
            );
        }
        $limit = isset($args['lines']) ? max(1, min(200, (int) $args['lines'])) : 50;
        $view  = Log::view($limit);
        $lines = [];
        foreach ($view['lines'] as $line) {
            $lines[] = ['at' => self::time($line['ts']), 'kind' => $line['kind'], 'path' => $line['path'], 'detail' => $line['detail']];
        }

        return new Outcome(['on' => true, 'until' => self::time($view['until']), 'lines' => $lines], __('Debug log read.', 'softminal-cache'));
    }

    /**
     * An address on this site, from a full address or a path. Anything else is refused.
     */
    public static function ownUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2000) {
            throw new ToolError('Give an address on this site, such as "/" or "' . home_url('/about/') . '".'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }
        if ($url[0] === '/' && (strlen($url) < 2 || $url[1] !== '/')) {
            $url = home_url($url);
        }
        $parts = wp_parse_url($url);
        $host  = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $port  = is_array($parts) && isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])
            || !in_array($host . $port, Config::hosts(), true)) {
            throw new ToolError('Only addresses on this site can be used (' . implode(', ', Config::hosts()) . ').'); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sent to the AI app as JSON text, never printed as HTML
        }

        return $url;
    }

    /**
     * @return array{cached: bool|null, meaning: string}
     */
    private static function explain(string $header, bool $headerOn): array
    {
        if ($header === '') {
            return ['cached' => null, 'meaning' => $headerOn
                ? 'No X-Softminal-Cache header: a saved page may have come from another cache, or this address is not handled by WordPress.'
                : 'The cache status header is turned off (setting status_header), so the result cannot be seen.'];
        }
        $word = strtoupper((string) strtok($header, ':'));
        if ($word === 'HIT') {
            return ['cached' => true, 'meaning' => 'Served from the cache.'];
        }
        if ($word === 'BYPASS') {
            return ['cached' => false, 'meaning' => 'Not cached on purpose. The reason is after "BYPASS:".'];
        }

        return ['cached' => false, 'meaning' => 'Built by WordPress this time (MISS). The next visit should be a HIT if the page can be cached.'];
    }

    /** ISO 8601 time in UTC, or null for "never". */
    private static function time(int $timestamp): ?string
    {
        return $timestamp > 0 ? gmdate('c', $timestamp) : null;
    }
}
