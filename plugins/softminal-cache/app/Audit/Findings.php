<?php

namespace SoftminalCache\App\Audit;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What an audit can tell you to fix, and how: each finding is a sentence, a one-click fix (a settings
 * change the normal save path applies, checks and can undo) and a risk line. Only things this plugin can
 * really change are listed.
 *
 * @phpstan-type Signals array{renderBlockingScripts: int, unminifiedScripts: int, unminifiedStyles: int, imagesNotLazy: int, imagesNoSize: int, googleFonts: int, emoji: bool, origins: list<string>, staticCached: bool|null, compressed: bool|null, cacheOpen: bool|null}
 * @phpstan-type Open array{id: string, title: string, fix: string, risk: string, safe: bool, patch: array<string, mixed>, manual: bool}
 * @phpstan-type Handled array{id: string, title: string, by: string}
 */
final class Findings
{
    /** Which area of the site each check belongs to; a check is skipped when another plugin handles that area. */
    const AREAS = [
        'page-cache'    => 'page-cache',
        'js-defer'      => 'js',
        'browser-cache' => 'server',
        'compression'   => 'server',
        'cache-folder'  => 'server',
        'js-minify'     => 'js',
        'css-minify'    => 'css',
        'lazy'          => 'images',
        'webp'          => 'image-formats',
        'fonts'         => 'fonts',
        'dimensions'    => 'images',
        'preload'       => 'page-cache',
        'emoji'         => 'bloat',
    ];

    /** How much each check matters for the score. */
    const WEIGHTS = [
        'page-cache'    => 10,
        'js-defer'      => 6,
        'browser-cache' => 4,
        'compression'   => 4,
        'cache-folder'  => 2,
        'js-minify'     => 4,
        'css-minify'    => 4,
        'lazy'          => 4,
        'webp'          => 4,
        'fonts'         => 3,
        'dimensions'    => 2,
        'preload'       => 2,
        'emoji'         => 1,
    ];

    /**
     * @param mixed $raw What the browser sent.
     * @return Signals
     */
    public static function cleanSignals($raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $count = static fn(string $key): int => isset($raw[$key]) && is_numeric($raw[$key]) ? max(0, min(10000, (int) $raw[$key])) : 0;

        return [
            'renderBlockingScripts' => $count('renderBlockingScripts'),
            'unminifiedScripts'     => $count('unminifiedScripts'),
            'unminifiedStyles'      => $count('unminifiedStyles'),
            'imagesNotLazy'         => $count('imagesNotLazy'),
            'imagesNoSize'          => $count('imagesNoSize'),
            'googleFonts'           => $count('googleFonts'),
            'emoji'                 => !empty($raw['emoji']),
            'origins'               => self::cleanOrigins($raw['origins'] ?? []),
            // Measured by the server on a real file (Runner::serverSignals()); null when not measured.
            'staticCached'          => isset($raw['staticCached']) && is_bool($raw['staticCached']) ? $raw['staticCached'] : null,
            'compressed'            => isset($raw['compressed']) && is_bool($raw['compressed']) ? $raw['compressed'] : null,
            'cacheOpen'             => isset($raw['cacheOpen']) && is_bool($raw['cacheOpen']) ? $raw['cacheOpen'] : null,
        ];
    }

    /**
     * Other sites the homepage loaded files from (most used first), for the speed hints suggestions.
     *
     * @param mixed $raw
     * @return list<string>
     */
    private static function cleanOrigins($raw): array
    {
        $kept = [];
        foreach (is_array($raw) ? $raw : [] as $origin) {
            if (is_string($origin) && strlen($origin) <= 200 && preg_match('#^https?://[a-z0-9.-]+(:[0-9]{1,5})?$#i', $origin)) {
                $kept[] = strtolower($origin);
            }
        }

        return array_slice(array_values(array_unique($kept)), 0, 8);
    }

    /**
     * Signals that make every check apply, for when Google (not the local audit) says what a page needs.
     *
     * @return Signals
     */
    public static function allSignals(): array
    {
        return self::cleanSignals(['renderBlockingScripts' => 1, 'unminifiedScripts' => 1, 'unminifiedStyles' => 1, 'imagesNotLazy' => 1, 'imagesNoSize' => 1, 'googleFonts' => 1, 'emoji' => true]);
    }

    /**
     * Which checks apply to this site, which pass, and the fixes still open (most useful first).
     *
     * @param array<string, mixed> $settings The plugin's settings now.
     * @param Signals              $signals  What the audit saw on the pages.
     * @param bool                 $canWebp  Whether this server can make WebP copies.
     * @param array<string, string> $locked  Areas another plugin or the host already handles (see AREAS), with its name: no fix is offered for them.
     * @param bool                  $writesRules Whether this plugin can write the server rules itself (Apache, writable .htaccess, not multisite).
     * @return array{open: list<Open>, done: list<string>, handled: list<Handled>, applicable: array<string, int>, passed: list<string>}
     */
    public static function evaluate(array $settings, array $signals, bool $canWebp, array $locked = [], bool $writesRules = true): array
    {
        $module = static function (string $id, string $key) use ($settings): bool {
            $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
            $section = isset($modules[$id]) && is_array($modules[$id]) ? $modules[$id] : [];

            return !empty($section[$key]);
        };

        // Browser cache and compression are server rules. What the server really sends (measured) wins; without a
        // measurement the setting counts only where this plugin writes the rules itself. Where it cannot (Nginx,
        // multisite) or the server ignores them, the fix is a step for the admin, not a switch that changes nothing.
        $server = static function (string $setting, ?bool $measured, string $ignored) use ($settings, $writesRules): array {
            $on     = !empty($settings[$setting]);
            $passes = $measured === true || ($measured === null && $on && $writesRules);
            $manual = !$passes && !($writesRules && !$on);
            $fix    = $manual ? ($writesRules ? $ignored : __('Your server needs these rules added by hand. We turn them on and show you what to copy into its config.', 'softminal-cache')) : '';

            // Where the admin copies the rules, the setting must be on first, or the snippet does not contain them.
            return ['passes' => $passes, 'manual' => $manual, 'fix' => $fix, 'patch' => $manual && !$writesRules && !$on ? [$setting => true] : []];
        };
        $browser  = $server('browser_cache', $signals['staticCached'], __('The rules are written, but your server does not use them. Ask your host to turn on mod_expires and mod_headers.', 'softminal-cache'));
        $compress = $server('compression', $signals['compressed'], __('The rules are written, but your server does not use them. Ask your host to turn on mod_deflate or Brotli.', 'softminal-cache'));
        // The cache folder must not open from the web (Apache reads its .htaccess; Nginx needs the deny rules).
        // Only judged when measured; the fix is always a step for the admin.
        $folder = [
            'passes' => $signals['cacheOpen'] === false,
            'manual' => $signals['cacheOpen'] === true,
            'fix'    => $writesRules
                ? __('Your server ignores the folder’s .htaccess file. Ask your host to allow .htaccess files (AllowOverride).', 'softminal-cache')
                : __('Add the deny rules to your server config. Copy them from Cache → Browser and server.', 'softminal-cache'),
            'patch'  => [],
        ];
        /** @var array<string, array{passes: bool, manual: bool, fix: string, patch: array<string, bool>}> $manual */
        $manual   = ['browser-cache' => $browser, 'compression' => $compress, 'cache-folder' => $folder];

        // [id, applies, passes, title, fix, risk, safe, patch], listed from the most useful check to the least.
        $checks = [
            ['page-cache', true, !empty($settings['enabled']),
                __('Page cache is off', 'softminal-cache'),
                __('Turn on page cache (serve saved pages)', 'softminal-cache'), '', true, ['enabled' => true]],
            ['js-defer', $signals['renderBlockingScripts'] > 0 || $module('js', 'defer'), $module('js', 'defer'),
                /* translators: %d: number of scripts */
                sprintf(_n('%d script holds the page back', '%d scripts hold the page back', $signals['renderBlockingScripts'], 'softminal-cache'), $signals['renderBlockingScripts']),
                __('Load scripts after the page is visible (defer JS)', 'softminal-cache'),
                __('May affect sliders and pop-ups — we check after', 'softminal-cache'), false, ['modules' => ['js' => ['defer' => true]]]],
            ['browser-cache', true, $browser['passes'],
                __('Visitors download the same files on every visit', 'softminal-cache'),
                __('Tell browsers to keep files (browser cache)', 'softminal-cache'), '', true, ['browser_cache' => true]],
            ['compression', true, $compress['passes'],
                __('Files are sent without compression', 'softminal-cache'),
                __('Send smaller files (GZIP/Brotli)', 'softminal-cache'), '', true, ['compression' => true]],
            ['cache-folder', $signals['cacheOpen'] !== null, $folder['passes'],
                __('Your cache folder can be opened from the web', 'softminal-cache'),
                '', '', false, []],
            ['js-minify', $signals['unminifiedScripts'] > 0 || $module('js', 'minify'), $module('js', 'minify'),
                /* translators: %d: number of script files */
                sprintf(_n('%d script file is bigger than it needs to be', '%d script files are bigger than they need to be', $signals['unminifiedScripts'], 'softminal-cache'), $signals['unminifiedScripts']),
                __('Make script files smaller (minify JS)', 'softminal-cache'),
                __('Safe — we check after', 'softminal-cache'), true, ['modules' => ['js' => ['minify' => true]]]],
            ['css-minify', $signals['unminifiedStyles'] > 0 || $module('css', 'minify'), $module('css', 'minify'),
                /* translators: %d: number of style files */
                sprintf(_n('%d style file is bigger than it needs to be', '%d style files are bigger than they need to be', $signals['unminifiedStyles'], 'softminal-cache'), $signals['unminifiedStyles']),
                __('Make style files smaller (minify CSS)', 'softminal-cache'),
                __('Safe — we check after', 'softminal-cache'), true, ['modules' => ['css' => ['minify' => true]]]],
            ['lazy', $signals['imagesNotLazy'] > 0 || $module('images', 'lazy'), $module('images', 'lazy'),
                /* translators: %d: number of images */
                sprintf(_n('%d image loads before it is needed', '%d images load before they are needed', $signals['imagesNotLazy'], 'softminal-cache'), $signals['imagesNotLazy']),
                __('Load images only when they come into view (lazy load)', 'softminal-cache'), '', true, ['modules' => ['images' => ['lazy' => true, 'iframes' => true]]]],
            ['webp', $canWebp, $module('images', 'webp') || $module('images', 'avif'),
                __('Images could be much smaller', 'softminal-cache'),
                __('Make WebP copies of images (new uploads first)', 'softminal-cache'), '', true, ['modules' => ['images' => ['webp' => true]]]],
            ['fonts', $signals['googleFonts'] > 0 || $module('fonts', 'local_google'), $module('fonts', 'local_google'),
                __('Fonts load from Google', 'softminal-cache'),
                __('Host Google Fonts on your site (local fonts)', 'softminal-cache'),
                __('Safe — we check after', 'softminal-cache'), true, ['modules' => ['fonts' => ['local_google' => true, 'swap' => true]]]],
            ['dimensions', $signals['imagesNoSize'] > 0 || $module('images', 'dimensions'), $module('images', 'dimensions'),
                /* translators: %d: number of images */
                sprintf(_n('%d image makes the page jump as it loads', '%d images make the page jump as they load', $signals['imagesNoSize'], 'softminal-cache'), $signals['imagesNoSize']),
                __('Add missing image sizes (width and height)', 'softminal-cache'), '', true, ['modules' => ['images' => ['dimensions' => true]]]],
            ['preload', true, !empty($settings['preload_after_purge']),
                __('Pages are slow for the first visitor after a change', 'softminal-cache'),
                __('Rebuild pages in the background after clearing the cache (preload)', 'softminal-cache'), '', true, ['preload_after_purge' => true]],
            ['emoji', $signals['emoji'] || $module('bloat', 'emoji'), $module('bloat', 'emoji'),
                __('WordPress loads an emoji script on every page', 'softminal-cache'),
                __('Remove the emoji script', 'softminal-cache'), '', true, ['modules' => ['bloat' => ['emoji' => true]]]],
        ];

        $open       = [];
        $done       = [];
        $applicable = [];
        $passed     = [];
        $handled    = [];
        foreach ($checks as [$id, $applies, $passes, $title, $fix, $risk, $safe, $patch]) {
            // A fix that another plugin's module would ignore is no fix: that area is neither open nor done.
            if (!$applies) {
                continue;
            }
            if (isset($locked[self::AREAS[$id]])) {
                // Shown as "Handled by X" without a Fix button, and left out of the score.
                $handled[] = ['id' => $id, 'title' => $title, 'by' => $locked[self::AREAS[$id]]];
                continue;
            }
            $applicable[$id] = self::WEIGHTS[$id];
            if ($passes) {
                $passed[] = $id;
                $done[]   = self::name($id);
                continue;
            }
            if (isset($manual[$id]) && $manual[$id]['manual']) {
                $open[] = ['id' => $id, 'title' => $title, 'fix' => $manual[$id]['fix'], 'risk' => '', 'safe' => false, 'patch' => $manual[$id]['patch'], 'manual' => true];
                continue;
            }
            $open[] = ['id' => $id, 'title' => $title, 'fix' => $fix, 'risk' => $risk, 'safe' => $safe, 'patch' => $patch, 'manual' => false];
        }
        return ['open' => $open, 'done' => $done, 'handled' => $handled, 'applicable' => $applicable, 'passed' => $passed];
    }

    /** Short name of a check, for the "Already done" line. */
    public static function name(string $id): string
    {
        $names = [
            'page-cache'    => __('page cache', 'softminal-cache'),
            'js-defer'      => __('deferred scripts', 'softminal-cache'),
            'browser-cache' => __('browser cache', 'softminal-cache'),
            'compression'   => __('compression', 'softminal-cache'),
            'cache-folder'  => __('cache folder closed', 'softminal-cache'),
            'js-minify'     => __('minified JS', 'softminal-cache'),
            'css-minify'    => __('minified CSS', 'softminal-cache'),
            'lazy'          => __('lazy loading', 'softminal-cache'),
            'webp'          => __('WebP', 'softminal-cache'),
            'fonts'         => __('local fonts', 'softminal-cache'),
            'dimensions'    => __('image sizes', 'softminal-cache'),
            'preload'       => __('preload', 'softminal-cache'),
            'emoji'         => __('no emoji script', 'softminal-cache'),
        ];

        return $names[$id] ?? $id;
    }
}
