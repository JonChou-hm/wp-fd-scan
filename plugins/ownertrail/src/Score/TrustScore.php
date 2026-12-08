<?php
namespace OwnerTrail\Score;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;
use OwnerTrail\Model\Snapshot;

final class TrustScore
{
    const DAY = 86400;
    const FULL_WEIGHT_DAYS = 90;
    const EXPIRY_DAYS = 180;

    // R6/R7 (1.2.0): code changed or unexpected code in a closed area.
    // Only high-severity ones count; open-area notes are info (see score()).
    const EVENT_DEDUCTIONS = array('R1' => 40, 'R2' => 35, 'R3' => 20, 'R6' => 60, 'R7' => 60, 'R10' => 60, 'R12' => 40, 'R13' => 30);

    const STALE_DAYS = 365;
    const VERY_STALE_DAYS = 730;
    const STALE_PENALTY = 15;
    const VERY_STALE_PENALTY = 30;
    const WITHDRAWN_PENALTY = 60;
    const OUTDATED_TESTED_PENALTY = 10;
    const SMALL_INSTALL_PENALTY = 5;
    const POOR_SUPPORT_PENALTY = 5;

    const SMALL_INSTALL_THRESHOLD = 1000;
    const SUPPORT_MIN_THREADS = 10;
    const SUPPORT_MIN_RATIO = 0.3;
    const MAX_MAJORS_BEHIND = 2;

    /**
     * @param Event[]     $events           Events for this slug.
     * @param string|null $currentWpVersion e.g. "6.9"; null skips that check.
     *
     * @return int|null Null when the plugin cannot be monitored at all.
     */
    public static function calculate(Snapshot $snapshot, array $events, int $now, ?string $currentWpVersion = null): ?int
    {
        if ($snapshot->origin !== Snapshot::ORIGIN_DIRECTORY) {
            return null;
        }

        $score = 100;
        $score -= self::eventDeductions($events, $now);
        $score -= self::stateDeductions($snapshot, $now, $currentWpVersion);

        return (int) max(0, min(100, $score));
    }

    public static function band(?int $score): string
    {
        if ($score === null) {
            return 'unknown';
        }
        if ($score >= 80) {
            return 'ok';
        }

        return $score >= 50 ? 'watch' : 'risk';
    }

    /** @param Event[] $events */
    private static function eventDeductions(array $events, int $now): int
    {
        $total = 0;

        foreach ($events as $event) {
            if (!$event instanceof Event || $event->acknowledgedAt !== null) {
                continue;
            }
            if (!isset(self::EVENT_DEDUCTIONS[$event->ruleId])) {
                continue;
            }
            if (in_array($event->ruleId, array('R6', 'R7', 'R10', 'R12', 'R13'), true) && !Event::serious($event->severity)) {
                continue;
            }

            $ageDays = (int) floor(($now - $event->detectedAt) / self::DAY);
            $weight = self::weight($ageDays);
            if ($weight === 0.0) {
                continue;
            }

            $total += (int) round(self::EVENT_DEDUCTIONS[$event->ruleId] * $weight);
        }

        return $total;
    }

    private static function weight(int $ageDays): float
    {
        if ($ageDays < self::FULL_WEIGHT_DAYS) {
            return 1.0;
        }
        if ($ageDays < self::EXPIRY_DAYS) {
            return 0.5;
        }

        return 0.0;
    }

    private static function stateDeductions(Snapshot $snapshot, int $now, ?string $currentWpVersion): int
    {
        $total = 0;

        if (!$snapshot->foundInDirectory) {
            $total += self::WITHDRAWN_PENALTY;
        }

        $updatedAt = self::toTimestamp($snapshot->lastUpdated);
        if ($updatedAt !== null) {
            $days = (int) floor(($now - $updatedAt) / self::DAY);
            if ($days > self::VERY_STALE_DAYS) {
                $total += self::VERY_STALE_PENALTY;
            } elseif ($days > self::STALE_DAYS) {
                $total += self::STALE_PENALTY;
            }
        }

        if (self::majorsBehind($snapshot->testedUpTo, $currentWpVersion) > self::MAX_MAJORS_BEHIND) {
            $total += self::OUTDATED_TESTED_PENALTY;
        }

        if ($snapshot->activeInstalls !== null && $snapshot->activeInstalls < self::SMALL_INSTALL_THRESHOLD) {
            $total += self::SMALL_INSTALL_PENALTY;
        }

        if ($snapshot->supportThreads !== null
            && $snapshot->supportThreads >= self::SUPPORT_MIN_THREADS
            && $snapshot->supportThreadsResolved !== null
            && ($snapshot->supportThreadsResolved / $snapshot->supportThreads) < self::SUPPORT_MIN_RATIO
        ) {
            $total += self::POOR_SUPPORT_PENALTY;
        }

        return $total;
    }

    /** Distance in 0.1 WordPress releases, e.g. 6.9 minus 6.2 is 7. */
    private static function majorsBehind(?string $tested, ?string $current): int
    {
        if ($tested === null || $current === null) {
            return 0;
        }

        $toTenths = static function (string $version): ?int {
            if (preg_match('/^(\d+)\.(\d+)/', $version, $m) !== 1) {
                return null;
            }

            return ((int) $m[1] * 10) + (int) $m[2];
        };

        $a = $toTenths($tested);
        $b = $toTenths($current);

        if ($a === null || $b === null) {
            return 0;
        }

        return max(0, $b - $a);
    }

    private static function toTimestamp(?string $utcDate): ?int
    {
        if ($utcDate === null || $utcDate === '') {
            return null;
        }

        $timestamp = strtotime($utcDate . ' UTC');

        return $timestamp === false ? null : $timestamp;
    }
}
