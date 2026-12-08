<?php

namespace SoftminalCache\App\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What the Database tab remembers: how many revisions to keep, which kinds of leftovers a cleanup
 * removes, how often it runs by itself, and what the last automatic run did. One option, cleaned
 * on every read and write.
 *
 * @phpstan-type Stored array{keep: int, schedule: string, types: list<string>, last_at: int, last_rows: int, running: bool}
 */
final class Settings
{
    const OPTION = 'softminal_cache_database';

    /** Revisions kept per post. */
    const KEEP = [1, 3, 5, 10, 20];

    const SCHEDULES = ['off', 'daily', 'weekly', 'monthly'];

    /** @return Stored */
    public static function defaults(): array
    {
        return [
            'keep'      => 5,
            'schedule'  => 'off',
            'types'     => Cleaner::defaultTypes(),
            'last_at'   => 0,
            'last_rows' => 0,
            'running'   => false,
        ];
    }

    /**
     * Clean whatever came in, falling back to what is already stored for anything missing or wrong.
     *
     * @param mixed  $input
     * @param Stored $base
     * @return Stored
     */
    public static function sanitize($input, array $base): array
    {
        $input = is_array($input) ? $input : [];
        $clean = $base;

        if (isset($input['keep']) && is_numeric($input['keep']) && in_array((int) $input['keep'], self::KEEP, true)) {
            $clean['keep'] = (int) $input['keep'];
        }
        if (isset($input['schedule']) && is_string($input['schedule']) && in_array($input['schedule'], self::SCHEDULES, true)) {
            $clean['schedule'] = $input['schedule'];
        }
        if (array_key_exists('types', $input)) {
            $clean['types'] = Cleaner::cleanTypes($input['types']);
        }
        if (isset($input['last_at']) && is_numeric($input['last_at'])) {
            $clean['last_at'] = max(0, (int) $input['last_at']);
        }
        if (isset($input['last_rows']) && is_numeric($input['last_rows'])) {
            $clean['last_rows'] = max(0, (int) $input['last_rows']);
        }
        if (array_key_exists('running', $input)) {
            $clean['running'] = (bool) $input['running'];
        }

        return $clean;
    }

    /** @return Stored */
    public static function get(): array
    {
        return self::sanitize(get_option(self::OPTION, []), self::defaults());
    }

    /**
     * Save a change and keep the automatic run in step with it.
     *
     * @param array<string, mixed> $input
     * @return Stored
     */
    public static function save(array $input): array
    {
        $new = self::sanitize($input, self::get());
        update_option(self::OPTION, $new, false);
        Schedule::sync();

        return $new;
    }

    /**
     * Note what an automatic run did. A long cleanup is split over several runs a minute apart: each one
     * adds its rows to the count until the last says it is done.
     */
    public static function recordRun(int $rows, bool $done = true): void
    {
        $new              = self::get();
        $new['last_at']   = time();
        $new['last_rows'] = (!empty($new['running']) ? $new['last_rows'] : 0) + max(0, $rows);
        $new['running']   = !$done;
        update_option(self::OPTION, $new, false);
    }
}
