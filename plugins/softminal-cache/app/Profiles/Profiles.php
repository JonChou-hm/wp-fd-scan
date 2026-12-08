<?php

namespace SoftminalCache\App\Profiles;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The profiles (Safe, Balanced, Aggressive) as data, and what to do with them: which one is active,
 * what switching to one changes, and the table that compares them.
 *
 * A profile is a flat list of setting paths (`modules.js.minify`) and their values. Only the paths in
 * `PATHS` belong to profiles; everything else (exclusions, quality, Safe Mode, the cache on/off switch)
 * is left as the person set it. Safe is what a new install gets (`Config::fresh()`), Balanced and
 * Aggressive add to it. A path the server cannot honour (defer on WordPress before 6.3, AVIF without
 * support) is left out of every profile, so it never keeps a profile from being recognised.
 *
 * This class is plain PHP: the callers pass in the fresh settings and what the server supports.
 *
 * @phpstan-type Flat array<string, bool|int|string>
 * @phpstan-type Supports array{defer: bool, webp: bool, avif: bool}
 */
final class Profiles
{
    const SAFE       = 'safe';
    const BALANCED   = 'balanced';
    const AGGRESSIVE = 'aggressive';
    const CUSTOM     = 'custom';

    const IDS = [self::SAFE, self::BALANCED, self::AGGRESSIVE];

    /** Every path a profile controls. */
    const PATHS = [
        'preload_after_purge',
        'browser_cache',
        'compression',
        'modules.js.minify',
        'modules.js.defer',
        'modules.js.jquery_migrate',
        'modules.js.delay',
        'modules.js.combine',
        'modules.css.combine',
        'modules.css.minify',
        'modules.css.critical',
        'modules.css.unused',
        'modules.images.lazy',
        'modules.images.iframes',
        'modules.images.dimensions',
        'modules.images.webp',
        'modules.images.avif',
        'modules.images.youtube',
        'modules.images.backgrounds',
        'modules.images.preload_lcp',
        'modules.images.lazy_render',
        'modules.fonts.local_google',
        'modules.fonts.swap',
        'modules.fonts.preload',
        'modules.bloat.emoji',
        'modules.bloat.embeds',
        'modules.bloat.dashicons',
        'modules.bloat.xmlrpc',
        'modules.bloat.head_links',
        'modules.bloat.self_pingbacks',
        'modules.bloat.query_strings',
        'modules.bloat.heartbeat',
    ];

    /** What Balanced adds to Safe. */
    const BALANCED_ADDS = [
        'modules.js.minify'            => true,
        'modules.js.defer'             => true,
        'modules.css.minify'           => true,
        'modules.css.critical'         => true,
        'modules.images.webp'          => true,
        'modules.images.youtube'       => true,
        'modules.images.preload_lcp'   => true,
        'modules.fonts.local_google'   => true,
        'modules.fonts.swap'           => true,
        'modules.bloat.head_links'     => true,
        'modules.bloat.self_pingbacks' => true,
        'modules.bloat.query_strings'  => true,
    ];

    /** What Aggressive adds to Balanced. */
    const AGGRESSIVE_ADDS = [
        'modules.js.jquery_migrate' => true,
        'modules.js.delay'          => true,
        'modules.js.combine'        => true,
        'modules.css.combine'       => true,
        'modules.css.unused'        => true,
        'modules.images.avif'       => true,
        'modules.images.backgrounds' => true,
        'modules.images.lazy_render' => true,
        'modules.fonts.preload'     => true,
        'modules.bloat.embeds'      => true,
        'modules.bloat.dashicons'   => true,
        'modules.bloat.xmlrpc'      => true,
        'modules.bloat.heartbeat'   => '60',
    ];

    /**
     * Rows of the comparison table. `paths` makes the row computed from the profiles themselves;
     * `external` rows are real but are not set by a profile.
     */
    const ROWS = [
        ['id' => 'page-cache',   'label' => 'Page cache + preload',                                'paths' => ['preload_after_purge']],
        ['id' => 'browser',      'label' => 'Browser cache, GZIP/Brotli',                          'paths' => ['browser_cache', 'compression']],
        ['id' => 'minify',       'label' => 'Minify CSS and JS',                                   'paths' => ['modules.css.minify', 'modules.js.minify']],
        ['id' => 'combine',      'label' => 'Combine CSS and JS',                                  'paths' => ['modules.css.combine', 'modules.js.combine']],
        ['id' => 'defer',        'label' => 'Load scripts after the page is visible (defer JS)',   'paths' => ['modules.js.defer']],
        ['id' => 'delay',        'label' => 'Delay scripts until someone interacts',               'paths' => ['modules.js.delay']],
        ['id' => 'unused-css',   'label' => 'Remove unused CSS',                                   'paths' => ['modules.css.unused']],
        ['id' => 'critical',     'label' => 'Critical CSS',                                        'paths' => ['modules.css.critical']],
        ['id' => 'lazy',         'label' => 'Lazy-load images and iframes',                        'paths' => ['modules.images.lazy', 'modules.images.iframes']],
        ['id' => 'lazy-bg',      'label' => 'Lazy-load background images',                         'paths' => ['modules.images.backgrounds']],
        ['id' => 'youtube',      'label' => 'YouTube preview instead of the player',               'paths' => ['modules.images.youtube']],
        ['id' => 'lcp',          'label' => 'Preload the main image',                              'paths' => ['modules.images.preload_lcp']],
        ['id' => 'lazy-render',  'label' => 'Lazy-render content below the fold',                  'paths' => ['modules.images.lazy_render']],
        ['id' => 'webp',         'label' => 'WebP/AVIF on upload',                                 'paths' => ['modules.images.webp', 'modules.images.avif']],
        ['id' => 'fonts',        'label' => 'Host Google Fonts locally',                           'paths' => ['modules.fonts.local_google']],
        ['id' => 'database',     'label' => 'Weekly database cleanup',                             'external' => 'database'],
        ['id' => 'bloat',        'label' => 'Heartbeat and bloat removal',                         'paths' => [
            'modules.bloat.emoji', 'modules.bloat.embeds', 'modules.bloat.dashicons', 'modules.bloat.xmlrpc',
            'modules.bloat.head_links', 'modules.bloat.self_pingbacks', 'modules.bloat.query_strings', 'modules.bloat.heartbeat',
        ]],
        ['id' => 'object-cache', 'label' => 'Object cache (Redis)',                                'external' => 'object-cache'],
    ];

    /**
     * The paths this server can honour.
     *
     * @param Supports $supports
     * @return list<string>
     */
    public static function paths(array $supports): array
    {
        $skip = [];
        if (!$supports['defer']) {
            $skip[] = 'modules.js.defer';
        }
        if (!$supports['webp']) {
            $skip[] = 'modules.images.webp';
        }
        if (!$supports['avif']) {
            $skip[] = 'modules.images.avif';
        }

        return array_values(array_diff(self::PATHS, $skip));
    }

    /**
     * Read a setting by path ("modules.js.minify"); null when it is not there.
     *
     * @param array<string, mixed> $settings
     * @return bool|int|string|null
     */
    public static function read(array $settings, string $path)
    {
        $node = $settings;
        foreach (explode('.', $path) as $key) {
            if (!is_array($node) || !array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return is_bool($node) || is_int($node) || is_string($node) ? $node : null;
    }

    /**
     * The three profiles as flat path => value lists.
     *
     * @param array<string, mixed> $fresh    What a new install gets (Config::fresh()).
     * @param Supports             $supports
     * @return array<string, Flat>
     */
    public static function fragments(array $fresh, array $supports): array
    {
        $paths = self::paths($supports);

        $safe = [];
        foreach ($paths as $path) {
            $value = self::read($fresh, $path);
            // A path a new install does not set is off: false, or the plain "default" for heartbeat.
            $safe[$path] = $value ?? ($path === 'modules.bloat.heartbeat' ? 'default' : false);
        }

        $balanced   = array_merge($safe, array_intersect_key(self::BALANCED_ADDS, array_flip($paths)));
        $aggressive = array_merge($balanced, array_intersect_key(self::AGGRESSIVE_ADDS, array_flip($paths)));

        return [self::SAFE => $safe, self::BALANCED => $balanced, self::AGGRESSIVE => $aggressive];
    }

    /**
     * Which profile the settings match, or "custom". When two profiles are equal over the paths this
     * server can honour, the lighter one wins.
     *
     * @param array<string, mixed> $settings
     * @param array<string, Flat>  $fragments
     */
    public static function detect(array $settings, array $fragments): string
    {
        foreach (self::IDS as $id) {
            if (isset($fragments[$id]) && self::matches($settings, $fragments[$id])) {
                return $id;
            }
        }

        return self::CUSTOM;
    }

    /**
     * @param array<string, mixed> $settings
     * @param Flat                 $fragment
     */
    public static function matches(array $settings, array $fragment): bool
    {
        foreach ($fragment as $path => $value) {
            if (!self::same(self::read($settings, $path), $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * What to send to `Config::save()` to switch to a profile: the top-level fields and only the module
     * fields the profile controls (everything else keeps its value).
     *
     * @param Flat $fragment
     * @return array<string, mixed>
     */
    public static function toInput(array $fragment): array
    {
        $input   = [];
        $modules = [];
        foreach ($fragment as $path => $value) {
            $parts = explode('.', $path);
            if (count($parts) === 1) {
                $input[$parts[0]] = $value;
            } else {
                $modules[$parts[1]][$parts[2]] = $value;
            }
        }
        if ($modules !== []) {
            $input['modules'] = $modules;
        }

        return $input;
    }

    /**
     * The values in a profile file, or null when it is not one of ours. Only known paths with plain
     * values of the right kind are kept; anything else in the file is ignored.
     *
     * @param list<string> $allowed Paths this server can honour.
     * @return Flat|null
     */
    public static function parseImport(string $json, string $marker, int $maxBytes, array $allowed): ?array
    {
        if ($json === '' || strlen($json) > $maxBytes) {
            return null;
        }
        $doc = json_decode($json, true);
        if (!is_array($doc) || ($doc['format'] ?? '') !== $marker || !isset($doc['profile']) || !is_array($doc['profile'])) {
            return null;
        }

        $values = [];
        foreach ($allowed as $path) {
            if (!array_key_exists($path, $doc['profile'])) {
                continue;
            }
            $value = $doc['profile'][$path];
            if ($path === 'modules.bloat.heartbeat') {
                if (is_string($value) && in_array($value, ['default', '60', '120', 'frontend'], true)) {
                    $values[$path] = $value;
                }
            } elseif (is_bool($value)) {
                $values[$path] = $value;
            }
        }

        return $values === [] ? null : $values;
    }

    /**
     * The paths a switch would change.
     *
     * @param array<string, mixed> $settings
     * @param Flat                 $fragment
     * @return list<string>
     */
    public static function changes(array $settings, array $fragment): array
    {
        $changed = [];
        foreach ($fragment as $path => $value) {
            if (!self::same(self::read($settings, $path), $value)) {
                $changed[] = $path;
            }
        }

        return $changed;
    }

    /**
     * Whether a value counts as "on" in the comparison table: a switch that is on, or heartbeat slowed or stopped.
     *
     * @param bool|int|string|null $value
     */
    public static function isOn($value): bool
    {
        if (is_string($value)) {
            return $value !== '' && $value !== 'default';
        }

        return (bool) $value;
    }

    /**
     * The comparison table: one row per optimisation, a cell per profile (yes, no, partial, or a word).
     *
     * @param array<string, Flat> $fragments
     * @return list<array{id: string, label: string, available: bool, cells: list<string>, external?: string}>
     */
    public static function table(array $fragments): array
    {
        $rows = [];
        foreach (self::ROWS as $row) {
            if (isset($row['paths'])) {
                $cells = [];
                foreach (self::IDS as $id) {
                    $cells[] = self::cell($row['paths'], $fragments[$id] ?? []);
                }
                $rows[] = ['id' => $row['id'], 'label' => $row['label'], 'available' => true, 'cells' => $cells];
            } else {
                $rows[] = ['id' => $row['id'], 'label' => $row['label'], 'available' => false, 'cells' => ['external', 'external', 'external'], 'external' => (string) $row['external']];
            }
        }

        return $rows;
    }

    /**
     * @param list<string> $paths
     * @param Flat         $fragment
     */
    private static function cell(array $paths, array $fragment): string
    {
        $known = array_values(array_filter($paths, static fn(string $path): bool => array_key_exists($path, $fragment)));
        if ($known === []) {
            return 'no';
        }
        $on = 0;
        foreach ($known as $path) {
            if (self::isOn($fragment[$path])) {
                ++$on;
            }
        }

        if ($on === 0) {
            return 'no';
        }

        return $on === count($known) ? 'yes' : 'partial';
    }

    /**
     * @param bool|int|string|null $a
     * @param bool|int|string      $b
     */
    private static function same($a, $b): bool
    {
        if (is_bool($b)) {
            return (bool) $a === $b;
        }

        return (string) $a === (string) $b;
    }
}
