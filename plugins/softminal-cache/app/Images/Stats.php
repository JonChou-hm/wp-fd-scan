<?php

namespace SoftminalCache\App\Images;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What the smaller copies have saved, kept per format as byte totals (original size and copy size).
 * The number shown is the best format's saving, because a visitor is served one of them, not both.
 *
 * @phpstan-type Totals array{files: int, orig: int, copy: int}
 */
final class Stats
{
    const OPTION = 'softminal_cache_image_stats';

    /** A copy was made. */
    public static function add(string $format, int $orig, int $copy): void
    {
        self::change($format, $orig, $copy, 1);
    }

    /** A copy was deleted along with its original. */
    public static function remove(string $format, int $orig, int $copy): void
    {
        self::change($format, $orig, $copy, -1);
    }

    /** Forget everything (the copies are gone). */
    public static function reset(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * @return array{files: int, saved: int, percent: int}
     */
    public static function summary(): array
    {
        $best = ['files' => 0, 'saved' => 0, 'percent' => 0];
        foreach (self::all() as $totals) {
            $saved = $totals['orig'] - $totals['copy'];
            if ($saved > $best['saved']) {
                $best = [
                    'files'   => $totals['files'],
                    'saved'   => $saved,
                    'percent' => $totals['orig'] > 0 ? (int) round($saved / $totals['orig'] * 100) : 0,
                ];
            }
        }

        return $best;
    }

    private static function change(string $format, int $orig, int $copy, int $sign): void
    {
        $all    = self::all();
        $totals = $all[$format] ?? ['files' => 0, 'orig' => 0, 'copy' => 0];

        $all[$format] = [
            'files' => max(0, $totals['files'] + $sign),
            'orig'  => max(0, $totals['orig'] + $sign * $orig),
            'copy'  => max(0, $totals['copy'] + $sign * $copy),
        ];
        update_option(self::OPTION, $all, false);
    }

    /** @return array<string, Totals> */
    private static function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $all    = [];
        foreach (is_array($stored) ? $stored : [] as $format => $totals) {
            if (is_array($totals)) {
                $all[(string) $format] = [
                    'files' => (int) ($totals['files'] ?? 0),
                    'orig'  => (int) ($totals['orig'] ?? 0),
                    'copy'  => (int) ($totals['copy'] ?? 0),
                ];
            }
        }

        return $all;
    }
}
