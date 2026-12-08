<?php

namespace SoftminalCache\App\Audit;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The score, from what an audit measured and which of its checks pass. Plain arithmetic, so the same
 * numbers always give the same score and the thresholds are easy to read and change.
 *
 * Measured part (60 points): server response 20, page load 20, page weight 10, requests 10.
 * Checks part (40 points): the share of the applicable checks that pass, weighted by how much they matter.
 * A number that was not measured does not count for or against.
 */
final class Score
{
    /** [full marks up to, no marks from], in the unit of each measure. */
    const LIMITS = [
        'server'   => [200, 1200],
        'load'     => [1500, 6000],
        'weight'   => [1048576, 5242880],
        'requests' => [40, 150],
    ];

    const POINTS = ['server' => 20, 'load' => 20, 'weight' => 10, 'requests' => 10];

    const CHECK_POINTS = 40;

    /** 1 up to the good limit, 0 from the bad limit, a straight line between. */
    public static function scale(float $value, float $good, float $bad): float
    {
        if ($value <= $good) {
            return 1.0;
        }
        if ($value >= $bad) {
            return 0.0;
        }

        return 1.0 - ($value - $good) / ($bad - $good);
    }

    /**
     * @param array<string, int|float|null> $measured server (ms), load (ms), weight (bytes), requests.
     * @param array<string, int>            $checks   weights of the checks that apply, by id.
     * @param list<string>                  $passed   ids of the checks that pass.
     */
    public static function total(array $measured, array $checks, array $passed): int
    {
        $got = 0.0;
        $max = 0.0;
        foreach (self::POINTS as $key => $points) {
            if (!isset($measured[$key]) || $measured[$key] <= 0) {
                continue;
            }
            [$good, $bad] = self::LIMITS[$key];
            $got += $points * self::scale((float) $measured[$key], (float) $good, (float) $bad);
            $max += $points;
        }

        $weights = array_sum($checks);
        if ($weights > 0) {
            $won = 0;
            foreach ($checks as $id => $weight) {
                if (in_array($id, $passed, true)) {
                    $won += $weight;
                }
            }
            $got += self::CHECK_POINTS * $won / $weights;
            $max += self::CHECK_POINTS;
        }

        return $max > 0 ? (int) round(100 * $got / $max) : 0;
    }

    /** Which headline fits the score: fast, good or slow. */
    public static function level(int $score): string
    {
        if ($score >= 90) {
            return 'fast';
        }

        return $score >= 70 ? 'good' : 'slow';
    }
}
