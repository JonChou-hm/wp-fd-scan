<?php

namespace SoftminalCache\App\Images;

use SoftminalCache\App\Core\Compat;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * A look through the media library for images that cost speed or accessibility: pictures larger
 * than the longest side a screen needs, and pictures with no alt text. It only reads; nothing in
 * the library is changed. The scan keeps its place, so a big library is read over several short
 * requests while the admin screen is open.
 *
 * @phpstan-type State array{status: string, total: int, done: int, cursor: int, finished: int, huge: int, no_alt: int, huge_ids: list<int>, no_alt_ids: list<int>}
 */
final class Audit
{
    const OPTION = 'softminal_cache_image_audit';

    /** Longest side, in pixels, that is not called huge (the same limit WordPress uses when it scales big uploads). */
    const MAX_SIDE = 2560;

    const PER_REQUEST = 50;

    /** How many examples are kept for the "Show" lists. */
    const KEEP = 50;

    /** @return State */
    public static function state(): array
    {
        wp_cache_delete(self::OPTION, 'options');
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $status = isset($stored['status']) && in_array($stored['status'], ['idle', 'running', 'done'], true) ? (string) $stored['status'] : 'idle';

        return [
            'status'     => $status,
            'total'      => max(0, (int) ($stored['total'] ?? 0)),
            'done'       => max(0, (int) ($stored['done'] ?? 0)),
            'cursor'     => max(0, (int) ($stored['cursor'] ?? 0)),
            'finished'   => (int) ($stored['finished'] ?? 0),
            'huge'       => max(0, (int) ($stored['huge'] ?? 0)),
            'no_alt'     => max(0, (int) ($stored['no_alt'] ?? 0)),
            'huge_ids'   => self::ids($stored['huge_ids'] ?? []),
            'no_alt_ids' => self::ids($stored['no_alt_ids'] ?? []),
        ];
    }

    /**
     * What the admin screen shows: the counts and the examples with a title and an edit link.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $state = self::state();

        return [
            'status'   => $state['status'],
            'total'    => $state['total'],
            'done'     => $state['done'],
            'finished' => $state['finished'],
            'maxSide'  => self::MAX_SIDE,
            'imageCraft' => Compat::imageCraftUrl(),
            'huge'     => ['count' => $state['huge'], 'items' => self::items($state['huge_ids'])],
            'noAlt'    => ['count' => $state['no_alt'], 'items' => self::items($state['no_alt_ids'])],
        ];
    }

    public static function start(): void
    {
        $counts = (array) wp_count_attachments();
        $total  = 0;
        foreach ($counts as $mime => $count) {
            if (strpos((string) $mime, 'image/') === 0) {
                $total += (int) $count;
            }
        }
        update_option(self::OPTION, [
            'status' => 'running', 'total' => $total, 'done' => 0, 'cursor' => 0, 'finished' => 0,
            'huge' => 0, 'no_alt' => 0, 'huge_ids' => [], 'no_alt_ids' => [],
        ], false);
    }

    public static function stop(): void
    {
        delete_option(self::OPTION);
    }

    /** Read one slice of the library. Safe to call from several places at once: a lock lets only one work. */
    public static function step(): void
    {
        $lock = Bulk::lockHandle('images-audit.lock', LOCK_EX | LOCK_NB);
        if ($lock === null) {
            return;
        }

        try {
            $state = self::state();
            if ($state['status'] !== 'running') {
                return;
            }
            $ids = self::next($state['cursor']);
            foreach ($ids as $id) {
                $meta   = wp_get_attachment_metadata($id);
                $width  = is_array($meta) ? (int) ($meta['width'] ?? 0) : 0;
                $height = is_array($meta) ? (int) ($meta['height'] ?? 0) : 0;
                if (max($width, $height) > self::MAX_SIDE) {
                    ++$state['huge'];
                    if (count($state['huge_ids']) < self::KEEP) {
                        $state['huge_ids'][] = $id;
                    }
                }
                if (trim((string) get_post_meta($id, '_wp_attachment_image_alt', true)) === '') {
                    ++$state['no_alt'];
                    if (count($state['no_alt_ids']) < self::KEEP) {
                        $state['no_alt_ids'][] = $id;
                    }
                }
                $state['cursor'] = $id;
                ++$state['done'];
            }
            if ($ids === [] || count($ids) < self::PER_REQUEST) {
                $state['status']   = 'done';
                $state['done']     = $state['total'] > 0 ? max($state['done'], min($state['total'], $state['done'])) : $state['done'];
                $state['finished'] = time();
            }
            update_option(self::OPTION, $state, false);
        } finally {
            Bulk::unlock($lock);
        }
    }

    /** Deactivation and uninstall. */
    public static function removeAll(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * @return list<int>
     */
    private static function next(int $after): array
    {
        $where = static function (string $sql) use ($after): string {
            global $wpdb;

            return $sql . $wpdb->prepare(" AND {$wpdb->posts}.ID > %d", $after); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only core's table name is interpolated
        };
        add_filter('posts_where', $where);
        $query = new \WP_Query([
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'post_mime_type'   => 'image',
            'orderby'          => 'ID',
            'order'            => 'ASC',
            'posts_per_page'   => self::PER_REQUEST,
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

    /**
     * @param mixed $value
     * @return list<int>
     */
    private static function ids($value): array
    {
        $ids = [];
        foreach (is_array($value) ? $value : [] as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return array_slice($ids, 0, self::KEEP);
    }

    /**
     * @param list<int> $ids
     * @return list<array{id: int, title: string, link: string}>
     */
    private static function items(array $ids): array
    {
        $items = [];
        foreach ($ids as $id) {
            if (get_post_type($id) !== 'attachment' || !current_user_can('edit_post', $id)) {
                continue;
            }
            $items[] = [
                'id'    => $id,
                'title' => wp_basename((string) get_attached_file($id)),
                'link'  => (string) get_edit_post_link($id, 'raw'),
            ];
        }

        return $items;
    }
}
