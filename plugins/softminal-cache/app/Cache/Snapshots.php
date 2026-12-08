<?php

namespace SoftminalCache\App\Cache;

use SoftminalCache\App\Core\Modules;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings history. Every settings save stores the values before and after in
 * {prefix}smch_snapshots, so the last change can be undone for 24 hours and
 * older ones restored from Tools → Settings history.
 */
final class Snapshots
{
    const TABLE = 'snapshots';

    /** A change can be undone from the navbar for this long. */
    const UNDO_WINDOW = DAY_IN_SECONDS;

    /** Rows kept; older ones are pruned on every save. */
    const KEEP = 50;

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . SOFTMINAL_CACHE_TABLE_PREFIX . self::TABLE;
    }

    /** CREATE TABLE statement for dbDelta (strict formatting: see the db-migration skill). */
    public static function schema(string $charset): string
    {
        $table = self::table();

        return "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(190) NOT NULL DEFAULT '',
  before_json longtext NOT NULL,
  after_json longtext NOT NULL,
  undone tinyint(1) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$charset};";
    }

    /**
     * Plain-language name for what changed between two settings arrays.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function describe(array $before, array $after): string
    {
        if (($before['safe_mode'] ?? false) !== ($after['safe_mode'] ?? false)) {
            return !empty($after['safe_mode'])
                ? __('Safe Mode turned on', 'softminal-cache')
                : __('Safe Mode turned off', 'softminal-cache');
        }
        if (($before['enabled'] ?? null) !== ($after['enabled'] ?? null)) {
            return !empty($after['enabled'])
                ? __('Page cache turned on', 'softminal-cache')
                : __('Page cache turned off', 'softminal-cache');
        }
        if (($before['mobile_cache'] ?? false) !== ($after['mobile_cache'] ?? false)) {
            return !empty($after['mobile_cache'])
                ? __('Separate phone copy turned on', 'softminal-cache')
                : __('Separate phone copy turned off', 'softminal-cache');
        }
        if (($before['stale_while_revalidate'] ?? false) !== ($after['stale_while_revalidate'] ?? false)) {
            return !empty($after['stale_while_revalidate'])
                ? __('Serve-old-copy-while-rebuilding turned on', 'softminal-cache')
                : __('Serve-old-copy-while-rebuilding turned off', 'softminal-cache');
        }
        if (($before['cache_404_feeds'] ?? false) !== ($after['cache_404_feeds'] ?? false)) {
            return !empty($after['cache_404_feeds'])
                ? __('Caching 404 pages and feeds turned on', 'softminal-cache')
                : __('Caching 404 pages and feeds turned off', 'softminal-cache');
        }
        if (($before['logged_in_cache'] ?? false) !== ($after['logged_in_cache'] ?? false)) {
            return !empty($after['logged_in_cache'])
                ? __('Caching for logged-in users turned on', 'softminal-cache')
                : __('Caching for logged-in users turned off', 'softminal-cache');
        }
        $toggles = [
            'browser_cache' => [__('Browser caching turned on', 'softminal-cache'), __('Browser caching turned off', 'softminal-cache')],
            'compression'   => [__('Compression turned on', 'softminal-cache'), __('Compression turned off', 'softminal-cache')],
            'static_serving' => [__('Serving pages without PHP turned on', 'softminal-cache'), __('Serving pages without PHP turned off', 'softminal-cache')],
            'status_header' => [__('Cache status header turned on', 'softminal-cache'), __('Cache status header turned off', 'softminal-cache')],
        ];
        foreach ($toggles as $key => $labels) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null) && isset($after[$key])) {
                return $after[$key] ? $labels[0] : $labels[1];
            }
        }
        if (($before['preload_after_purge'] ?? false) !== ($after['preload_after_purge'] ?? false)) {
            return !empty($after['preload_after_purge'])
                ? __('Preload after clearing turned on', 'softminal-cache')
                : __('Preload after clearing turned off', 'softminal-cache');
        }
        if (($before['preload_speed'] ?? null) !== ($after['preload_speed'] ?? null) && isset($after['preload_speed'])) {
            return __('Preload speed changed', 'softminal-cache');
        }
        if (($before['lifetime'] ?? null) !== ($after['lifetime'] ?? null)) {
            return __('Cache lifetime changed', 'softminal-cache');
        }
        $rules = [
            'exclusions'     => __('Never-cache list changed', 'softminal-cache'),
            'cookies'        => __('Never-cache cookies changed', 'softminal-cache'),
            'ignored_params' => __('Tracking parameters changed', 'softminal-cache'),
        ];
        $changed = array_filter($rules, static fn(string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null), ARRAY_FILTER_USE_KEY);
        if (count($changed) > 1) {
            return __('Exclusions changed', 'softminal-cache');
        }
        if ($changed) {
            return (string) reset($changed);
        }

        return Modules::describe($before, $after) ?? __('Settings saved', 'softminal-cache');
    }

    /**
     * Store a change. Saves that change nothing are not recorded.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function record(array $before, array $after, ?string $label = null): void
    {
        if ($before === $after) {
            return;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned history table
        $wpdb->insert(
            self::table(),
            [
                'created_at'  => gmdate('Y-m-d H:i:s'),
                'user_id'     => get_current_user_id(),
                'label'       => mb_substr($label ?? self::describe($before, $after), 0, 190),
                'before_json' => (string) wp_json_encode($before),
                'after_json'  => (string) wp_json_encode($after),
            ],
            ['%s', '%d', '%s', '%s', '%s']
        );

        self::prune();
    }

    /**
     * The newest change that is still inside the undo window and not yet undone.
     *
     * @return array{id: int, label: string, at: int, before: array<string, mixed>}|null
     */
    public static function undoable(): ?array
    {
        global $wpdb;

        $since = gmdate('Y-m-d H:i:s', time() - self::UNDO_WINDOW);
        $table = self::table();

        // One level only: the newest change, while it is recent and not undone yet. Older changes are
        // restored from Tools → Settings history, never by pressing Undo again.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT id, label, created_at, before_json, undone FROM %i ORDER BY id DESC LIMIT 1', $table), ARRAY_A);
        if (!is_array($row) || !empty($row['undone']) || (string) ($row['created_at'] ?? '') < $since) {
            return null;
        }

        return self::shape($row);
    }

    /**
     * Restore the settings from before the newest undoable change.
     *
     * @return array<string, mixed>|null The restored settings, or null when there is nothing to undo.
     */
    public static function undo(): ?array
    {
        $change = self::undoable();
        if ($change === null) {
            return null;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned history table
        $wpdb->update(self::table(), ['undone' => 1], ['id' => $change['id']], ['%d'], ['%d']);

        return $change['before'];
    }

    /**
     * Newest first, for Tools → Settings history.
     *
     * @return list<array{id: int, label: string, at: int, before: array<string, mixed>, undone: bool}>
     */
    public static function recent(int $limit = 20, int $offset = 0): array
    {
        global $wpdb;

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, label, created_at, before_json, undone FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, max(0, $offset)), ARRAY_A);

        return array_values(array_map(
            static fn(array $row): array => self::shape($row) + ['undone' => !empty($row['undone'])],
            is_array($rows) ? $rows : []
        ));
    }

    /** How many history entries there are (at most KEEP). */
    public static function count(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', self::table()));
    }

    /**
     * One history entry with the settings as they were right after that change (what "Restore" goes back to).
     *
     * @return array{id: int, label: string, after: array<string, mixed>}|null
     */
    public static function find(int $id): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT id, label, after_json FROM %i WHERE id = %d', self::table(), $id), ARRAY_A);
        if (!is_array($row)) {
            return null;
        }
        $after = json_decode((string) ($row['after_json'] ?? ''), true);

        return ['id' => (int) $row['id'], 'label' => (string) $row['label'], 'after' => is_array($after) ? $after : []];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, label: string, at: int, before: array<string, mixed>}
     */
    private static function shape(array $row): array
    {
        $before = json_decode((string) ($row['before_json'] ?? ''), true);

        return [
            'id'     => (int) $row['id'],
            'label'  => (string) $row['label'],
            'at'     => (int) strtotime((string) $row['created_at'] . ' UTC'),
            'before' => is_array($before) ? $before : [],
        ];
    }

    private static function prune(): void
    {
        global $wpdb;

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id <= (SELECT id FROM (SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d) AS keep)', $table, $table, self::KEEP));
    }
}
