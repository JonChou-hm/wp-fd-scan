<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Cache\Purger;
use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Works through the library a few images at a time for compression: "Compress existing images"
 * (compress, and resize when that is on), "Resize huge images" from the media audit (resize only)
 * and "Restore originals". Same model as Bulk: the place is remembered, batches run from WP-Cron and
 * from the open admin screen and stop on a time limit, every state change goes through `mutate()`,
 * and it shares Bulk's work lock so the two never edit the same files at once.
 *
 * @phpstan-type State array{status: string, mode: string, total: int, done: int, changed: int, cursor: int, started: int, finished: int, reason: string}
 */
final class CompressBulk
{
    const OPTION    = 'softminal_cache_images_compress';
    const TICK_HOOK = 'softminal_cache_images_compress_tick';
    const MODES     = ['compress', 'resize', 'restore'];
    const PER_BATCH = 3;

    /** @return State */
    public static function state(): array
    {
        wp_cache_delete(self::OPTION, 'options');
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $status = isset($stored['status']) && in_array($stored['status'], ['idle', 'running', 'paused', 'done'], true) ? (string) $stored['status'] : 'idle';
        $mode   = isset($stored['mode']) && in_array($stored['mode'], self::MODES, true) ? (string) $stored['mode'] : 'compress';

        return [
            'status'   => $status,
            'mode'     => $mode,
            'total'    => max(0, (int) ($stored['total'] ?? 0)),
            'done'     => max(0, (int) ($stored['done'] ?? 0)),
            'changed'  => max(0, (int) ($stored['changed'] ?? 0)),
            'cursor'   => max(0, (int) ($stored['cursor'] ?? 0)),
            'started'  => (int) ($stored['started'] ?? 0),
            'finished' => (int) ($stored['finished'] ?? 0),
            'reason'   => (string) ($stored['reason'] ?? ''),
        ];
    }

    /**
     * What the admin screen shows.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        return self::state() + ['saved' => Compress::summary()];
    }

    /**
     * The settings a run uses, or null when the mode cannot run now.
     *
     * @return array{compress: bool, resize: bool, max: int, quality: int}|null
     */
    public static function optionsFor(string $mode): ?array
    {
        $options = Compress::options();
        if ($mode === 'resize') {
            return ['compress' => false, 'resize' => true] + $options;
        }
        if ($mode === 'compress') {
            return $options['compress'] || $options['resize'] ? $options : null;
        }

        return $options;
    }

    public static function start(string $mode): void
    {
        $mode   = in_array($mode, self::MODES, true) ? $mode : 'compress';
        $reason = '';
        if ($mode !== 'restore' && (!Compress::supported() || Compat::overlaps('image-compress') !== null || self::optionsFor($mode) === null)) {
            $reason = 'off';
        }
        $total = $mode === 'restore' ? self::countRecords() : Bulk::countImages();
        if ($reason === '' && $total === 0) {
            $reason = 'none';
        }
        self::mutate(static function () use ($mode, $reason, $total): array {
            $blank = ['mode' => $mode, 'total' => 0, 'done' => 0, 'changed' => 0, 'cursor' => 0, 'started' => 0, 'finished' => 0, 'reason' => $reason];
            if ($reason !== '') {
                return ['status' => 'idle'] + $blank;
            }

            return ['status' => 'running', 'total' => $total, 'started' => time()] + $blank;
        });
        if ($reason === '') {
            self::schedule(2);
        }
    }

    public static function pause(): void
    {
        self::mutate(static fn(array $state): ?array => $state['status'] === 'running' ? ['status' => 'paused'] + $state : null);
    }

    public static function resume(): void
    {
        $resumed = false;
        self::mutate(static function (array $state) use (&$resumed): ?array {
            if ($state['status'] !== 'paused') {
                return null;
            }
            $resumed = true;

            return ['status' => 'running'] + $state;
        });
        if ($resumed) {
            self::schedule(2);
        }
    }

    public static function stop(): void
    {
        $changed = self::state()['changed'];
        self::mutate(static fn(array $state): array => ['status' => 'idle', 'mode' => $state['mode'], 'total' => 0, 'done' => 0, 'changed' => 0, 'cursor' => 0, 'started' => 0, 'finished' => 0, 'reason' => '']);
        wp_clear_scheduled_hook(self::TICK_HOOK);
        if ($changed > 0) {
            Purger::all(); // Pages list image sizes (srcset) that may have changed.
        }
    }

    /** Deactivation and uninstall. */
    public static function removeAll(): void
    {
        wp_clear_scheduled_hook(self::TICK_HOOK);
        delete_option(self::OPTION);
    }

    /** Cron callback. */
    public static function tick(): void
    {
        self::batch(15);
    }

    /** One batch for the admin screen, which asks while it is open in case WP-Cron is not running. */
    public static function step(): void
    {
        self::batch(8);
    }

    /** @param int $seconds How long this batch may take. */
    private static function batch(int $seconds): void
    {
        $state = self::state();
        if ($state['status'] !== 'running') {
            return;
        }
        $lock = Bulk::lockHandle('images-bulk.lock', LOCK_EX | LOCK_NB);
        if ($lock === null) {
            self::schedule(5);

            return;
        }

        $finished = false;
        try {
            $mode    = $state['mode'];
            $options = self::optionsFor($mode);
            $end     = microtime(true) + $seconds;

            while (microtime(true) < $end) {
                $state = self::state();
                if ($state['status'] !== 'running') {
                    return;
                }
                $extra = $mode === 'restore' ? ['meta_key' => Compress::META, 'meta_compare' => 'EXISTS'] : []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only attachments this plugin changed
                $ids   = Bulk::imagesAfter($state['cursor'], self::PER_BATCH, $extra);
                if ($ids === [] || $options === null) {
                    self::mutate(static fn(array $latest): ?array => $latest['status'] === 'running' ? ['status' => 'done', 'finished' => time(), 'done' => $latest['total']] + $latest : null);
                    $finished = true;

                    break;
                }
                foreach ($ids as $id) {
                    $changed = $mode === 'restore' ? Compress::restore($id) : self::compressOne($id, $options);
                    $cursor  = $id;
                    self::mutate(static function (array $latest) use ($cursor, $changed): ?array {
                        return $latest['status'] === 'running'
                            ? ['cursor' => $cursor, 'done' => min($latest['total'], $latest['done'] + 1), 'changed' => $latest['changed'] + ($changed ? 1 : 0)] + $latest
                            : null;
                    });
                    if (microtime(true) >= $end) {
                        break;
                    }
                }
            }
        } finally {
            Bulk::unlock($lock);
        }

        if ($finished) {
            if (self::state()['changed'] > 0) {
                Purger::all(); // Pages list image sizes (srcset) that may have changed.
            }

            return;
        }
        if (self::state()['status'] === 'running') {
            self::schedule(2);
        }
    }

    /** @param array{compress: bool, resize: bool, max: int, quality: int} $options */
    private static function compressOne(int $id, array $options): bool
    {
        $meta = wp_get_attachment_metadata($id);
        if (!is_array($meta)) {
            return false;
        }
        $new = Compress::process($id, $meta, $options, true);
        if ($new === null) {
            return false;
        }
        wp_update_attachment_metadata($id, $new);

        return true;
    }

    /** Attachments with a compression record (what "Restore originals" walks). */
    private static function countRecords(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One count of this plugin's own meta key when a restore starts
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s", Compress::META));
    }

    private static function schedule(int $delay): void
    {
        if (!wp_next_scheduled(self::TICK_HOOK)) {
            wp_schedule_single_event(time() + $delay, self::TICK_HOOK);
        }
    }

    /**
     * Change the state while holding an exclusive lock, so pause and stop are never overwritten.
     *
     * @param callable(State): (array<string, mixed>|null) $change Returns the new state (or a full replacement), or null to leave it.
     */
    private static function mutate(callable $change): void
    {
        $handle = Bulk::lockHandle('images-compress-state.lock', LOCK_EX);

        try {
            $new = $change(self::state());
            if ($new !== null) {
                update_option(self::OPTION, $new, false);
            }
        } finally {
            Bulk::unlock($handle);
        }
    }
}
