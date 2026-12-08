<?php

namespace SoftminalCache\App\Preload;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * How fast preloading may go without hurting the site it runs on. Preloading is always one
 * page at a time; the speed is the pause between pages and how long one batch may run.
 */
final class HostLimits
{
    const SPEEDS = ['auto', 'slow', 'normal', 'fast'];

    /** Pause between pages, in milliseconds. */
    const DELAYS = ['slow' => 3000, 'normal' => 1000, 'fast' => 250];

    /**
     * @param string $setting       One of SPEEDS.
     * @param int    $maxExecution  PHP max_execution_time in seconds (0 = unlimited).
     * @param int    $memoryBytes   PHP memory limit in bytes (-1 = unlimited).
     * @param int    $averageMs     Average time one page took to build recently (0 = not measured yet).
     * @return array{speed: string, delayMs: int, budget: int, perMinute: int}
     */
    public static function plan(string $setting, int $maxExecution, int $memoryBytes, int $averageMs): array
    {
        $speed = in_array($setting, self::SPEEDS, true) ? $setting : 'auto';

        if ($speed === 'auto') {
            $tight = ($maxExecution > 0 && $maxExecution <= 30)
                || ($memoryBytes > 0 && $memoryBytes < 96 * 1048576)
                || $averageMs > 1500;
            $speed = $tight ? 'slow' : 'normal';
        }

        $delay = self::DELAYS[$speed];
        // A batch must end well inside PHP's own limit, and never run for long on a shared host.
        $budget = $maxExecution > 0 ? (int) floor($maxExecution * 0.6) : 20;
        $budget = max(5, min(20, $budget));
        $perMinute = (int) floor(60000 / max(1, $delay + max(0, $averageMs)));

        return ['speed' => $speed, 'delayMs' => $delay, 'budget' => $budget, 'perMinute' => $perMinute];
    }

    /** Memory limit in bytes from a php.ini style value ("256M", "1G", "-1"). */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;
        switch (strtolower(substr($value, -1))) {
            case 'g':
                return $number * 1073741824;
            case 'm':
                return $number * 1048576;
            case 'k':
                return $number * 1024;
        }

        return $number;
    }
}
