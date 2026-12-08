<?php

namespace SoftminalCache\App\Ai;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Approval requests in {prefix}smch_ai_approvals. A table, not the option: "run once" needs a
 * conditional single-row UPDATE, and a waiting request must never be pushed out by the activity log's
 * row cap. Times are Unix seconds.
 *
 * @phpstan-import-type Request from ApprovalStore
 */
final class ApprovalDbStore implements ApprovalStore
{
    const TABLE = 'ai_approvals';

    /** Columns a request may change after it is filed. */
    const COLUMNS = ['status' => '%s', 'expires' => '%d', 'decided' => '%d', 'decided_by' => '%d', 'used' => '%d', 'result' => '%s', 'token_id' => '%s', 'args_hash' => '%s', 'tool' => '%s'];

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
  created bigint(20) unsigned NOT NULL DEFAULT 0,
  token_id varchar(32) NOT NULL DEFAULT '',
  token_name varchar(100) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  tool varchar(64) NOT NULL DEFAULT '',
  args_hash char(64) NOT NULL DEFAULT '',
  input text NOT NULL,
  summary text NOT NULL,
  details text NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'waiting',
  expires bigint(20) unsigned NOT NULL DEFAULT 0,
  decided bigint(20) unsigned NOT NULL DEFAULT 0,
  decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
  used bigint(20) unsigned NOT NULL DEFAULT 0,
  result varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY status (status),
  KEY token_hash (token_id,args_hash)
) {$charset};";
    }

    public function add(array $row): int
    {
        global $wpdb;

        $data = [
            'created'    => (int) ($row['created'] ?? time()),
            'token_id'   => mb_substr((string) ($row['token_id'] ?? ''), 0, 32),
            'token_name' => mb_substr((string) ($row['token_name'] ?? ''), 0, 100),
            'user_id'    => (int) ($row['user_id'] ?? 0),
            'tool'       => mb_substr((string) ($row['tool'] ?? ''), 0, 64),
            'args_hash'  => (string) ($row['args_hash'] ?? ''),
            'input'      => (string) ($row['input'] ?? '{}'),
            'summary'    => (string) ($row['summary'] ?? ''),
            'details'    => (string) wp_json_encode(array_values((array) ($row['details'] ?? []))),
            'status'     => (string) ($row['status'] ?? Approvals::WAITING),
            'expires'    => (int) ($row['expires'] ?? 0),
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned approvals table
        $done = $wpdb->insert(self::table(), $data, ['%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d']);

        return $done ? (int) $wpdb->insert_id : 0;
    }

    public function find(int $id): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', self::table(), $id), ARRAY_A);

        return is_array($row) ? self::shape($row) : null;
    }

    public function latest(string $tokenId, string $tool, string $hash): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE token_id = %s AND args_hash = %s AND tool = %s ORDER BY id DESC LIMIT 1', self::table(), $tokenId, $hash, $tool), ARRAY_A);

        return is_array($row) ? self::shape($row) : null;
    }

    public function countWaiting(string $tokenId, int $now): int
    {
        global $wpdb;

        if ($tokenId === '') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
            return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE status = %s AND expires > %d', self::table(), Approvals::WAITING, $now));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE token_id = %s AND status = %s AND expires > %d', self::table(), $tokenId, Approvals::WAITING, $now));
    }

    public function countSince(string $tokenId, int $since): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE token_id = %s AND created >= %d', self::table(), $tokenId, $since));
    }

    public function update(int $id, array $fields, array $expect, int $aliveAt = 0): bool
    {
        global $wpdb;

        $set  = [];
        $args = [self::table()];
        foreach ($fields as $column => $value) {
            if (!isset(self::COLUMNS[$column])) {
                continue;
            }
            $set[]  = '%i = ' . self::COLUMNS[$column];
            $args[] = $column;
            $args[] = $value;
        }
        if ($set === []) {
            return false;
        }
        $where  = ['id = %d'];
        $args[] = $id;
        foreach ($expect as $column => $value) {
            if (!isset(self::COLUMNS[$column])) {
                return false;
            }
            $where[] = '%i = ' . self::COLUMNS[$column];
            $args[]  = $column;
            $args[]  = $value;
        }
        if ($aliveAt > 0) {
            $where[] = 'expires > %d';
            $args[]  = $aliveAt;
        }

        // One statement: the check and the change happen together, so only one caller can win.
        $sql = 'UPDATE %i SET ' . implode(', ', $set) . ' WHERE ' . implode(' AND ', $where);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned table; built only from fixed column names (%i) and placeholders
        $changed = $wpdb->query($wpdb->prepare($sql, $args));

        return is_int($changed) && $changed === 1;
    }

    public function expire(int $now): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('UPDATE %i SET status = %s WHERE status IN (%s, %s) AND expires <= %d', self::table(), Approvals::EXPIRED, Approvals::WAITING, Approvals::APPROVED, $now));
        // A run that never reported back (the request was cut off) must not block the same call for ever.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('UPDATE %i SET status = %s, result = %s WHERE status = %s AND used > 0 AND used <= %d', self::table(), Approvals::FAILED, Approvals::STOPPED, Approvals::RUNNING, $now - Approvals::RUN_LIMIT));
    }

    public function list(array $statuses, int $limit): array
    {
        global $wpdb;

        $limit = max(1, min(200, $limit));
        if ($statuses === []) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), $limit), ARRAY_A);
        } else {
            $placeholders = implode(',', array_fill(0, count($statuses), '%s'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Plugin-owned table; the IN list is only %s placeholders, values passed as one array
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status IN ({$placeholders}) ORDER BY id DESC LIMIT %d", array_merge([self::table()], $statuses, [$limit])), ARRAY_A);
        }

        return array_values(array_map([self::class, 'shape'], is_array($rows) ? $rows : []));
    }

    public function prune(int $before, int $keep): void
    {
        global $wpdb;

        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created < %d AND status NOT IN (%s, %s, %s)', $table, $before, Approvals::WAITING, Approvals::APPROVED, Approvals::RUNNING));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE status NOT IN (%s, %s, %s) AND id <= (SELECT id FROM (SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d) AS keep_rows)', $table, Approvals::WAITING, Approvals::APPROVED, Approvals::RUNNING, $table, $keep));
    }

    /**
     * @param array<string, mixed> $row
     * @return Request
     */
    private static function shape(array $row): array
    {
        $details = json_decode((string) ($row['details'] ?? '[]'), true);

        return [
            'id'         => (int) $row['id'],
            'created'    => (int) $row['created'],
            'token_id'   => (string) $row['token_id'],
            'token_name' => (string) $row['token_name'],
            'user_id'    => (int) $row['user_id'],
            'tool'       => (string) $row['tool'],
            'args_hash'  => (string) $row['args_hash'],
            'input'      => (string) $row['input'],
            'summary'    => (string) $row['summary'],
            'details'    => is_array($details) ? array_values(array_map('strval', $details)) : [],
            'status'     => (string) $row['status'],
            'expires'    => (int) $row['expires'],
            'decided'    => (int) $row['decided'],
            'decided_by' => (int) $row['decided_by'],
            'used'       => (int) $row['used'],
            'result'     => (string) $row['result'],
        ];
    }
}
