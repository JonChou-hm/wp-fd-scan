<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Every tool an AI app calls, in {prefix}smch_ai_log: when, which app, which tool, the input with
 * secrets hidden, whether it worked, a short summary, and the history entry a settings change made
 * (so the screen can offer Undo). Kept for 90 days, at most 1,000 rows.
 *
 * `status` is "done" or "failed" for a call that ran. Calls that need the owner's approval (Approvals)
 * tell the whole story in rows linked by `request_id`: "waiting" (the app asked), "approved" or
 * "denied" (the owner's click), then "done" or "failed" when the app ran it.
 *
 * @phpstan-type Entry array{id: int, at: int, token_id: string, app: string, user_id: int, tool: string, input: string, ok: bool, summary: string, snapshot_id: int|null, status: string, request_id: int|null}
 */
final class ActivityLog
{
    const TABLE = 'ai_log';

    const KEEP_DAYS = 90;
    const KEEP_ROWS = 1000;

    const DONE   = 'done';
    const FAILED = 'failed';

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
  token_id varchar(32) NOT NULL DEFAULT '',
  token_name varchar(100) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tool varchar(64) NOT NULL DEFAULT '',
  input text NOT NULL,
  ok tinyint(1) unsigned NOT NULL DEFAULT 0,
  summary varchar(255) NOT NULL DEFAULT '',
  snapshot_id bigint(20) unsigned DEFAULT NULL,
  status varchar(10) NOT NULL DEFAULT 'done',
  request_id bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY snapshot_id (snapshot_id),
  KEY request_id (request_id)
) {$charset};";
    }

    /**
     * Record one call.
     *
     * @param array{id: string, name: string, user_id: int} $token
     * @param array<string, mixed>                          $input
     * @param string                                        $status Empty: "done" or "failed" from $ok.
     */
    public static function add(array $token, string $tool, array $input, bool $ok, string $summary, ?int $snapshotId = null, string $status = '', ?int $requestId = null): void
    {
        global $wpdb;

        $row = [
            'created_at' => gmdate('Y-m-d H:i:s'),
            'token_id'   => mb_substr($token['id'], 0, 32),
            'token_name' => mb_substr($token['name'], 0, 100),
            'user_id'    => $token['user_id'],
            'tool'       => mb_substr($tool, 0, 64),
            'input'      => Redact::forLog($input),
            'ok'         => $ok ? 1 : 0,
            'summary'    => mb_substr(Redact::text($summary), 0, 255),
            'status'     => $status !== '' ? mb_substr($status, 0, 10) : ($ok ? self::DONE : self::FAILED),
        ];
        $formats = ['%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s'];
        if ($snapshotId !== null) {
            $row['snapshot_id'] = $snapshotId;
            $formats[]          = '%d';
        }
        if ($requestId !== null) {
            $row['request_id'] = $requestId;
            $formats[]         = '%d';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned log table
        $wpdb->insert(self::table(), $row, $formats);

        self::prune();
    }

    /**
     * Newest first.
     *
     * @return list<Entry>
     */
    public static function recent(int $limit = 20): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), max(1, min(200, $limit))), ARRAY_A);

        return array_values(array_map([self::class, 'shape'], is_array($rows) ? $rows : []));
    }

    /**
     * Which app made each of these settings history entries.
     *
     * @param list<int> $snapshotIds
     * @return array<int, string> history entry id => app name
     */
    public static function appsFor(array $snapshotIds): array
    {
        $snapshotIds = array_values(array_unique(array_filter(array_map('intval', $snapshotIds))));
        if ($snapshotIds === []) {
            return [];
        }
        global $wpdb;

        $placeholders = implode(',', array_fill(0, count($snapshotIds), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin-owned table; the IN list is only %d placeholders
        $rows = $wpdb->get_results($wpdb->prepare("SELECT snapshot_id, token_name FROM %i WHERE snapshot_id IN ({$placeholders})", array_merge([self::table()], $snapshotIds)), ARRAY_A);

        $apps = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $apps[(int) $row['snapshot_id']] = (string) $row['token_name'];
        }

        return $apps;
    }

    /**
     * @param array<string, mixed> $row
     * @return Entry
     */
    private static function shape(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'at'          => (int) strtotime((string) $row['created_at'] . ' UTC'),
            'token_id'    => (string) $row['token_id'],
            'app'         => (string) $row['token_name'],
            'user_id'     => (int) $row['user_id'],
            'tool'        => (string) $row['tool'],
            'input'       => (string) $row['input'],
            'ok'          => !empty($row['ok']),
            'summary'     => (string) $row['summary'],
            'snapshot_id' => isset($row['snapshot_id']) ? (int) $row['snapshot_id'] : null,
            'status'      => (string) $row['status'],
            'request_id'  => isset($row['request_id']) ? (int) $row['request_id'] : null,
        ];
    }

    /** Older than 90 days, or beyond the newest 1,000 rows, goes. */
    private static function prune(): void
    {
        global $wpdb;

        $table = self::table();
        $since = gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created_at < %s', $table, $since));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id <= (SELECT id FROM (SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d) AS keep_rows)', $table, $table, self::KEEP_ROWS));
    }
}
