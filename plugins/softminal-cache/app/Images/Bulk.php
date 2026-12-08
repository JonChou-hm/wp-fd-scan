<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Converts the images that were uploaded before WebP/AVIF was switched on, a few at a time.
 *
 * It walks the library in ID order and remembers where it got to, so it can be paused, resumed
 * and survive a closed browser tab. Batches run from WP-Cron and from the open admin screen; a
 * lock keeps two of them from working at once, and every state change goes through `mutate()`
 * (an exclusive file lock and a cache-free read) so a pause always wins over a running batch.
 *
 * @phpstan-type State array{status: string, total: int, done: int, cursor: int, started: int, finished: int, reason: string}
 */
final class Bulk
{
    const OPTION    = 'softminal_cache_images_bulk';
    const TICK_HOOK = 'softminal_cache_images_bulk_tick';
    const PER_BATCH = 5;

    public function init(): void
    {
        add_action(self::TICK_HOOK, [self::class, 'tick']);
    }

    /** @return State */
    public static function state(): array
    {
        wp_cache_delete(self::OPTION, 'options');
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $status = isset($stored['status']) && in_array($stored['status'], ['idle', 'running', 'paused', 'done'], true) ? (string) $stored['status'] : 'idle';

        return [
            'status'   => $status,
            'total'    => max(0, (int) ($stored['total'] ?? 0)),
            'done'     => max(0, (int) ($stored['done'] ?? 0)),
            'cursor'   => max(0, (int) ($stored['cursor'] ?? 0)),
            'started'  => (int) ($stored['started'] ?? 0),
            'finished' => (int) ($stored['finished'] ?? 0),
            'reason'   => (string) ($stored['reason'] ?? ''),
        ];
    }

    /** @return State */
    public static function status(): array
    {
        return self::state();
    }

    /** JPEG and PNG images in the library. */
    public static function countImages(): int
    {
        $counts = (array) wp_count_attachments();

        return (int) ($counts['image/jpeg'] ?? 0) + (int) ($counts['image/png'] ?? 0);
    }

    /**
     * Formats to make, or an empty list when the feature is off or not possible here.
     *
     * @return list<string>
     */
    public static function formats(): array
    {
        if (Compat::overlaps('image-formats') !== null) {
            return []; // Another plugin makes the WebP/AVIF copies.
        }
        $settings = Config::get();
        $options  = (array) ($settings['modules']['images'] ?? []);
        $on       = Images::formats($options);
        $can      = Formats::supported();

        return array_values(array_filter($on, static fn(string $format): bool => !empty($can[$format])));
    }

    public static function start(): void
    {
        $reason = '';
        if (self::formats() === []) {
            $reason = 'off';
        }
        $total = self::countImages();
        if ($reason === '' && $total === 0) {
            $reason = 'none';
        }
        self::mutate(static function () use ($reason, $total): array {
            $now = time();
            if ($reason !== '') {
                return ['status' => 'idle', 'total' => 0, 'done' => 0, 'cursor' => 0, 'started' => 0, 'finished' => 0, 'reason' => $reason];
            }

            return ['status' => 'running', 'total' => $total, 'done' => 0, 'cursor' => 0, 'started' => $now, 'finished' => 0, 'reason' => ''];
        });
        if ($reason === '') {
            self::schedule(2);
        }
    }

    public static function pause(): void
    {
        self::mutate(static function (array $state): ?array {
            return $state['status'] === 'running' ? ['status' => 'paused'] + $state : null;
        });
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
        self::mutate(static fn(): array => ['status' => 'idle', 'total' => 0, 'done' => 0, 'cursor' => 0, 'started' => 0, 'finished' => 0, 'reason' => '']);
        wp_clear_scheduled_hook(self::TICK_HOOK);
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
        if (self::state()['status'] !== 'running') {
            return;
        }
        $lock = self::lockHandle('images-bulk.lock', LOCK_EX | LOCK_NB);
        if ($lock === null) {
            return;
        }

        try {
            $formats = self::formats();
            $quality = (int) (Config::get()['modules']['images']['quality'] ?? 82);
            $end     = microtime(true) + $seconds;

            while (microtime(true) < $end) {
                $state = self::state();
                if ($state['status'] !== 'running') {
                    return;
                }
                $ids = self::imagesAfter($state['cursor'], self::PER_BATCH);
                if ($ids === [] || $formats === []) {
                    self::mutate(static fn(array $latest): ?array => $latest['status'] === 'running' ? ['status' => 'done', 'finished' => time(), 'done' => $latest['total']] + $latest : null);

                    return;
                }
                foreach ($ids as $id) {
                    $meta = wp_get_attachment_metadata($id);
                    foreach (Formats::files(is_array($meta) ? $meta : [], $id) as $file) {
                        foreach ($formats as $format) {
                            Formats::convert($file, $format, $quality, (int) $id);
                        }
                    }
                    $cursor = $id;
                    self::mutate(static function (array $latest) use ($cursor): ?array {
                        return $latest['status'] === 'running'
                            ? ['cursor' => $cursor, 'done' => min($latest['total'], $latest['done'] + 1)] + $latest
                            : null;
                    });
                }
            }
        } finally {
            self::unlock($lock);
        }

        if (self::state()['status'] === 'running') {
            self::schedule(2);
        }
    }

    /**
     * The next JPEG and PNG image IDs after a cursor, oldest first (also used by CompressBulk).
     *
     * @param array<string, mixed> $extra More WP_Query arguments.
     * @return list<int>
     */
    public static function imagesAfter(int $after, int $limit, array $extra = []): array
    {
        $where = static function (string $sql) use ($after): string {
            global $wpdb;

            return $sql . $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $after); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only core's table name is interpolated
        };
        add_filter('posts_where', $where);
        $query = new \WP_Query($extra + [
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'post_mime_type'   => ['image/jpeg', 'image/png'],
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'posts_per_page'   => $limit,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => false,
        ]);
        remove_filter('posts_where', $where);

        $ids = [];
        foreach ((array) $query->posts as $post) {
            $ids[] = $post instanceof \WP_Post ? $post->ID : (int) $post;
        }

        return $ids;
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
        $handle = self::lockHandle('images-bulk-state.lock', LOCK_EX);

        try {
            $new = $change(self::state());
            if ($new !== null) {
                update_option(self::OPTION, $new, false);
            }
        } finally {
            self::unlock($handle);
        }
    }

    /**
     * @param int<0, 7> $mode
     * @return resource|null
     */
    public static function lockHandle(string $name, int $mode)
    {
        $file = Config::root() . 'locks/' . $name;
        wp_mkdir_p(dirname($file));
        $handle = @fopen($file, 'c'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A lock file; if it cannot be opened the change still goes ahead
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, $mode)) {
            fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above

            return null;
        }

        return $handle;
    }

    /** @param resource|null $handle */
    public static function unlock($handle): void
    {
        if ($handle) {
            flock($handle, LOCK_UN);
            fclose($handle); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above
        }
    }
}
