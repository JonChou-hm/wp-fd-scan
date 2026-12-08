<?php

namespace SoftminalCache\App\Import;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/** Small helpers shared by the sources. All pure. */
final class Mapping
{
    const MAX_ITEMS  = 100;
    const MAX_LENGTH = 200;

    /**
     * Whether a stored value means "on" (1, "1", true, "on", "yes", "true").
     *
     * @param mixed $value
     */
    public static function on($value): bool
    {
        if (is_array($value)) {
            return false;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'on', 'yes', 'true', 'enabled'], true);
        }

        return $value === true || $value === 1;
    }

    /** The lifetime we offer that is closest to a number of seconds. */
    public static function lifetime(int $seconds): int
    {
        $best = Config::LIFETIMES[0];
        foreach (Config::LIFETIMES as $candidate) {
            if (abs($candidate - $seconds) < abs($best - $seconds)) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * A list of strings from a list or from text with one entry per line (or separated by commas).
     * Control characters are removed, long entries dropped and the list capped.
     *
     * @param mixed $value
     * @return list<string>
     */
    public static function list($value, bool $commas = false): array
    {
        if (is_string($value)) {
            $value = preg_split($commas ? '/[\r\n,]+/' : '/\R/', $value) ?: [];
        }
        $out = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if (!is_string($item) && !is_numeric($item)) {
                continue;
            }
            $item = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) $item));
            if ($item !== '' && strlen($item) <= self::MAX_LENGTH) {
                $out[] = $item;
            }
        }

        return array_slice(array_values(array_unique($out)), 0, self::MAX_ITEMS);
    }

    /**
     * One "do not cache this address" entry in our format. A plain path stays a path (a trailing
     * `(.*)` becomes `*`); anything that is a regular expression gets the `~` marker.
     */
    public static function exclusion(string $entry): string
    {
        $entry = trim($entry);
        if ($entry === '') {
            return '';
        }
        $entry = (string) preg_replace('~\(\.\*\)$~', '*', $entry);
        if ($entry[0] === '~') {
            return $entry;
        }
        if (preg_match('/[()\[\]\\\\^$+?|{}]/', $entry) === 1) {
            return '~' . ltrim($entry, '^');
        }

        return $entry;
    }

    /**
     * A LiteSpeed "do not cache" entry: a plain string matches anywhere in the path, `$` at the end
     * means exact, `^` at the start means a regular expression.
     */
    public static function containsExclusion(string $entry): string
    {
        $entry = trim($entry);
        if ($entry === '') {
            return '';
        }
        if ($entry[0] === '^') {
            return '~' . $entry;
        }
        if (substr($entry, -1) === '$') {
            return self::exclusion(substr($entry, 0, -1));
        }
        if (strpos($entry, '*') !== false || $entry[0] === '~') {
            return self::exclusion($entry);
        }

        return '*' . $entry . '*';
    }

    /** A W3 Total Cache "reject URI" entry: always an unanchored regular expression. */
    public static function regexExclusion(string $entry): string
    {
        $entry = trim($entry);
        if ($entry === '' || $entry[0] === '~') {
            return $entry;
        }

        return '~' . $entry;
    }

    /**
     * @param mixed    $value
     * @param callable $one   How one entry is read, defaults to a plain path.
     * @return list<string>
     */
    public static function exclusionsWith($value, callable $one): array
    {
        return array_values(array_filter(array_map($one, self::list($value)), static fn(string $line): bool => $line !== ''));
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    public static function exclusions($value): array
    {
        return array_values(array_filter(array_map([self::class, 'exclusion'], self::list($value)), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Cookie names (a trailing `*` or regex tail is cut; our cookie rules are prefixes).
     *
     * @param mixed $value
     * @return list<string>
     */
    public static function cookies($value): array
    {
        $names = [];
        foreach (self::list($value, true) as $cookie) {
            $cookie = rtrim((string) preg_replace('/(?:\(\.\*\)|\.\*|\*)$/', '', $cookie), '^$');
            if (preg_match('/^[A-Za-z0-9_.-]{1,60}$/', $cookie) === 1) {
                $names[] = $cookie;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Files left out of minifying. Ours are plain substrings, so only plain file names, handles and
     * path pieces are kept (anything with regex characters is dropped).
     *
     * @param mixed $value
     * @return list<string>
     */
    public static function assets($value): array
    {
        $out = [];
        foreach (self::list($value, true) as $item) {
            if (preg_match('/^[A-Za-z0-9_.\/@:%-]+$/', $item) === 1) {
                $out[] = $item;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Seconds from a number and a unit word (`HOUR_IN_SECONDS`, `hours`, `days`…).
     *
     * @param mixed $number
     */
    public static function seconds($number, string $unit): int
    {
        $n    = max(0, (int) $number);
        $unit = strtoupper($unit);
        if (strpos($unit, 'MINUTE') !== false) {
            return $n * 60;
        }
        if (strpos($unit, 'HOUR') !== false) {
            return $n * 3600;
        }
        if (strpos($unit, 'DAY') !== false) {
            return $n * 86400;
        }
        if (strpos($unit, 'WEEK') !== false) {
            return $n * 604800;
        }

        return $n;
    }
}
