<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;
use SoftminalCache\App\Import\Source;
use SoftminalCache\App\Cdn\Cdn;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared parts of the sources: reading a stored array safely and writing the common labels, so the
 * wording people see is the same whichever plugin it came from.
 */
abstract class Base implements Source
{
    /**
     * An option that is an array, or a JSON string holding one; null for anything else.
     *
     * @param mixed $value
     * @return array<string, mixed>|null
     */
    protected static function arrayOf($value): ?array
    {
        if (is_string($value) && $value !== '' && strlen($value) <= 1048576) {
            $decoded = json_decode($value, true);
            $value   = is_array($decoded) ? $decoded : null;
        }

        return is_array($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $from
     * @return mixed
     */
    protected static function at(array $from, string $key)
    {
        return $from[$key] ?? null;
    }

    protected static function lifetime(Result $result, int $seconds): void
    {
        if ($seconds > 0) {
            $result->value('lifetime', Mapping::lifetime($seconds), __('How long pages are kept', 'softminal-cache'));
        }
    }

    /** @param list<string> $lines */
    protected static function exclusions(Result $result, array $lines): void
    {
        if ($lines !== []) {
            $result->value('exclusions', $lines, __('Pages that are never cached', 'softminal-cache'));
        }
    }

    /** @param list<string> $names */
    protected static function cookies(Result $result, array $names): void
    {
        if ($names !== []) {
            $result->value('cookies', $names, __('Cookies that skip the cache', 'softminal-cache'));
        }
    }

    /** @param list<string> $files */
    protected static function files(Result $result, string $module, array $files, string $label): void
    {
        if ($files !== []) {
            $result->value('modules.' . $module . '.exclusions', $files, $label);
        }
    }

    // Labels for the switches that most sources have.

    protected static function loggedIn(Result $result, bool $on): void
    {
        $result->flag('logged_in_cache', $on, __('Cache for logged-in users', 'softminal-cache'));
    }

    protected static function mobile(Result $result, bool $on): void
    {
        $result->flag('mobile_cache', $on, __('Separate copy for phones', 'softminal-cache'));
    }

    protected static function preload(Result $result, bool $on): void
    {
        $result->flag('preload_after_purge', $on, __('Preload after clearing the cache', 'softminal-cache'));
    }

    protected static function browserCache(Result $result, bool $on): void
    {
        $result->flag('browser_cache', $on, __('Browser caching', 'softminal-cache'));
    }

    protected static function compression(Result $result, bool $on): void
    {
        $result->flag('compression', $on, __('Compression', 'softminal-cache'));
    }

    protected static function minifyCss(Result $result, bool $on): void
    {
        $result->flag('modules.css.minify', $on, __('Make style files smaller', 'softminal-cache'));
    }

    protected static function minifyJs(Result $result, bool $on): void
    {
        $result->flag('modules.js.minify', $on, __('Make script files smaller', 'softminal-cache'));
    }

    protected static function minifyHtml(Result $result, bool $on): void
    {
        $result->flag('modules.html.minify', $on, __('Make the page code smaller', 'softminal-cache'));
    }

    /**
     * A pull-zone CDN: its addresses and the files kept off it. Without an address there is nothing to turn on.
     *
     * @param list<string> $urls
     * @param list<string> $exclusions
     */
    protected static function cdn(Result $result, bool $on, array $urls, array $exclusions = []): void
    {
        if (!$on) {
            return;
        }
        $clean = array_values(array_unique(array_filter(array_map(static fn(string $url): ?string => Cdn::cleanUrl($url), $urls))));
        if ($clean === []) {
            $result->skip(__('CDN (no CDN address to carry over)', 'softminal-cache'));

            return;
        }
        $result->value('modules.cdn.urls', array_slice($clean, 0, Cdn::MAX_URLS), __('CDN address', 'softminal-cache'));
        $result->flag('modules.cdn.enabled', true, __('Serve files from a CDN', 'softminal-cache'));
        if ($exclusions !== []) {
            $result->value('modules.cdn.exclusions', $exclusions, __('Files kept off the CDN', 'softminal-cache'));
        }
    }

    protected static function combine(Result $result, bool $css, bool $js): void
    {
        $result->flag('modules.css.combine', $css, __('Combine style files into one', 'softminal-cache'));
        $result->flag('modules.js.combine', $js, __('Combine scripts into one file', 'softminal-cache'));
    }

    protected static function deferJs(Result $result, bool $on): void
    {
        $result->flag('modules.js.defer', $on, __('Load scripts after the page is visible', 'softminal-cache'));
    }

    protected static function lazyImages(Result $result, bool $on): void
    {
        $result->flag('modules.images.lazy', $on, __('Lazy-load images', 'softminal-cache'));
    }

    protected static function lazyFrames(Result $result, bool $on): void
    {
        $result->flag('modules.images.iframes', $on, __('Lazy-load videos and embeds', 'softminal-cache'));
    }

    protected static function dimensions(Result $result, bool $on): void
    {
        $result->flag('modules.images.dimensions', $on, __('Add missing image sizes', 'softminal-cache'));
    }

    protected static function emoji(Result $result, bool $on): void
    {
        $result->flag('modules.bloat.emoji', $on, __('Remove the emoji script', 'softminal-cache'));
    }

    protected static function embeds(Result $result, bool $on): void
    {
        $result->flag('modules.bloat.embeds', $on, __('Remove the embeds script', 'softminal-cache'));
    }

    protected static function queryStrings(Result $result, bool $on): void
    {
        $result->flag('modules.bloat.query_strings', $on, __('Remove version numbers from file addresses', 'softminal-cache'));
    }

    protected static function localFonts(Result $result, bool $on): void
    {
        $result->flag('modules.fonts.local_google', $on, __('Host Google Fonts on your site', 'softminal-cache'));
    }

    protected static function fontSwap(Result $result, bool $on): void
    {
        $result->flag('modules.fonts.swap', $on, __('Show text while fonts load', 'softminal-cache'));
    }

    protected static function jqueryMigrate(Result $result, bool $on): void
    {
        $result->flag('modules.js.jquery_migrate', $on, __('Remove jQuery Migrate', 'softminal-cache'));
    }

    protected static function delay(Result $result, bool $on): void
    {
        $result->flag('modules.js.delay', $on, __('Wait for the visitor before running scripts', 'softminal-cache'));
    }
}
