<?php

namespace SoftminalCache\App\Ai\OAuth;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clients and grants in {prefix}smch_ai_clients and {prefix}smch_ai_grants (DB 1.6.0). Per site on
 * multisite, like every plugin table. Times are Unix seconds.
 *
 * Grants are found by the keyed hash of a code or token through an index; the hash is then compared
 * again with hash_equals. Nobody can make a matching hash without the site's secret key, so the
 * lookup time tells an attacker nothing.
 *
 * @phpstan-import-type Client from Store
 * @phpstan-import-type Grant from Store
 */
final class DbStore implements Store
{
    const CLIENTS = 'ai_clients';
    const GRANTS  = 'ai_grants';

    /** Earlier refresh tokens remembered per connection, to catch a reused one. */
    const OLD_REFRESH_KEEP = 50;

    const GRANT_COLUMNS = ['grant_id', 'client_id', 'user_id', 'level', 'status', 'resource', 'redirect_uri', 'redirect_given', 'code_challenge', 'code_hash', 'code_expires', 'access_hash', 'access_expires', 'refresh_hash', 'refresh_expires', 'old_refresh', 'ends', 'created', 'last_used'];

    public static function clientsTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . SOFTMINAL_CACHE_TABLE_PREFIX . self::CLIENTS;
    }

    public static function grantsTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . SOFTMINAL_CACHE_TABLE_PREFIX . self::GRANTS;
    }

    /**
     * CREATE TABLE statements for dbDelta (strict formatting: see the db-migration skill).
     *
     * @return list<string>
     */
    public static function schema(string $charset): array
    {
        $clients = self::clientsTable();
        $grants  = self::grantsTable();

        return [
            "CREATE TABLE {$clients} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id varchar(64) NOT NULL,
  secret_hash char(64) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  redirect_uris text NOT NULL,
  auth_method varchar(20) NOT NULL DEFAULT 'none',
  created bigint(20) unsigned NOT NULL DEFAULT 0,
  last_used bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY client_id (client_id),
  KEY created (created)
) {$charset};",
            "CREATE TABLE {$grants} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  grant_id varchar(32) NOT NULL,
  client_id varchar(64) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  level varchar(10) NOT NULL DEFAULT 'read',
  status varchar(10) NOT NULL DEFAULT 'pending',
  resource varchar(255) NOT NULL DEFAULT '',
  redirect_uri text NOT NULL,
  redirect_given tinyint(1) unsigned NOT NULL DEFAULT 1,
  code_challenge varchar(128) NOT NULL DEFAULT '',
  code_hash char(64) NOT NULL DEFAULT '',
  code_expires bigint(20) unsigned NOT NULL DEFAULT 0,
  access_hash char(64) NOT NULL DEFAULT '',
  access_expires bigint(20) unsigned NOT NULL DEFAULT 0,
  refresh_hash char(64) NOT NULL DEFAULT '',
  refresh_expires bigint(20) unsigned NOT NULL DEFAULT 0,
  old_refresh text NOT NULL,
  ends bigint(20) unsigned NOT NULL DEFAULT 0,
  created bigint(20) unsigned NOT NULL DEFAULT 0,
  last_used bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY grant_id (grant_id),
  KEY client_id (client_id),
  KEY code_hash (code_hash),
  KEY access_hash (access_hash),
  KEY refresh_hash (refresh_hash)
) {$charset};",
        ];
    }

    public function addClient(array $client): void
    {
        global $wpdb;

        $row                  = $client;
        $row['redirect_uris'] = (string) wp_json_encode($client['redirect_uris'], JSON_UNESCAPED_SLASHES);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table
        $wpdb->insert(self::clientsTable(), $row, ['%s', '%s', '%s', '%s', '%s', '%d', '%d']);
    }

    public function client(string $clientId): ?array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE client_id = %s', self::clientsTable(), $clientId), ARRAY_A);

        return is_array($row) && hash_equals((string) $row['client_id'], $clientId) ? self::clientShape($row) : null;
    }

    public function touchClient(string $clientId, int $now): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table
        $wpdb->update(self::clientsTable(), ['last_used' => $now], ['client_id' => $clientId], ['%d'], ['%s']);
    }

    public function countClients(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', self::clientsTable()));
    }

    public function oldestUnusedClient(int $createdBefore): ?string
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned tables; %i quotes the table names
        $id = $wpdb->get_var($wpdb->prepare('SELECT c.client_id FROM %i c WHERE c.last_used = 0 AND c.created < %d AND NOT EXISTS (SELECT 1 FROM %i g WHERE g.client_id = c.client_id) ORDER BY c.created ASC LIMIT 1', self::clientsTable(), $createdBefore, self::grantsTable()));

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function deleteClient(string $clientId): void
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table
        $wpdb->delete(self::grantsTable(), ['client_id' => $clientId], ['%s']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table
        $wpdb->delete(self::clientsTable(), ['client_id' => $clientId], ['%s']);
    }

    public function addGrant(array $grant): void
    {
        global $wpdb;

        $row = self::grantRow($grant);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table
        $wpdb->insert(self::grantsTable(), $row, self::formats($row));
    }

    public function grantBy(string $column, string $hash): ?array
    {
        // $column is one of three fixed names (the interface's type); the hash must look like one of ours.
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
            return null;
        }
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table and the allowlisted column
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE %i = %s LIMIT 1', self::grantsTable(), $column, $hash), ARRAY_A);
        if (!is_array($row) || !hash_equals((string) $row[$column], $hash)) {
            return null;
        }

        return self::grantShape($row);
    }

    public function grantWithOldRefresh(string $hash): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
            return null;
        }
        global $wpdb;

        // The hash is 64 hex characters (checked above), so it needs no LIKE escaping beyond esc_like.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE old_refresh LIKE %s LIMIT 1', self::grantsTable(), '%' . $wpdb->esc_like('"' . $hash . '"') . '%'), ARRAY_A);
        if (!is_array($row)) {
            return null;
        }
        $grant = self::grantShape($row);
        foreach ($grant['old_refresh'] as $old) {
            if (hash_equals($old, $hash)) {
                return $grant;
            }
        }

        return null;
    }

    public function updateGrant(string $grantId, array $fields, array $expect = []): bool
    {
        global $wpdb;

        $row   = self::grantRow($fields);
        $where = ['grant_id' => $grantId] + $expect;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table
        $changed = $wpdb->update(self::grantsTable(), $row, $where, self::formats($row), array_fill(0, count($where), '%s'));

        return is_int($changed) && $changed > 0;
    }

    public function deleteGrant(string $grantId): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table
        $deleted = $wpdb->delete(self::grantsTable(), ['grant_id' => $grantId], ['%s']);

        return is_int($deleted) && $deleted > 0;
    }

    public function activeGrants(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table; %i quotes the table name
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status = 'active' ORDER BY id ASC LIMIT 200", self::grantsTable()), ARRAY_A);

        return array_values(array_map([self::class, 'grantShape'], is_array($rows) ? $rows : []));
    }

    public function prune(int $now, int $unusedFor, int $idleFor): void
    {
        global $wpdb;

        $grants  = self::grantsTable();
        $clients = self::clientsTable();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned tables; %i quotes the table names
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE status = 'pending' AND code_expires < %d", $grants, $now));
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE status = 'active' AND ((ends > 0 AND ends < %d) OR (refresh_expires < %d AND access_expires < %d))", $grants, $now, $now, $now));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE last_used = 0 AND created < %d', $clients, $now - $unusedFor));
        $wpdb->query($wpdb->prepare('DELETE c FROM %i c LEFT JOIN %i g ON g.client_id = c.client_id WHERE g.id IS NULL AND c.last_used > 0 AND c.last_used < %d', $clients, $grants, $now - $idleFor));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * @param array<string, mixed> $row
     * @return Client
     */
    private static function clientShape(array $row): array
    {
        $uris = json_decode((string) $row['redirect_uris'], true);

        return [
            'client_id'     => (string) $row['client_id'],
            'secret_hash'   => (string) $row['secret_hash'],
            'name'          => (string) $row['name'],
            'redirect_uris' => is_array($uris) ? array_values(array_map('strval', $uris)) : [],
            'auth_method'   => (string) $row['auth_method'],
            'created'       => (int) $row['created'],
            'last_used'     => (int) $row['last_used'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return Grant
     */
    private static function grantShape(array $row): array
    {
        $old = json_decode((string) $row['old_refresh'], true);

        return [
            'grant_id'        => (string) $row['grant_id'],
            'client_id'       => (string) $row['client_id'],
            'user_id'         => (int) $row['user_id'],
            'level'           => (string) $row['level'],
            'status'          => (string) $row['status'],
            'resource'        => (string) $row['resource'],
            'redirect_uri'    => (string) $row['redirect_uri'],
            'redirect_given'  => !empty($row['redirect_given']),
            'code_challenge'  => (string) $row['code_challenge'],
            'code_hash'       => (string) $row['code_hash'],
            'code_expires'    => (int) $row['code_expires'],
            'access_hash'     => (string) $row['access_hash'],
            'access_expires'  => (int) $row['access_expires'],
            'refresh_hash'    => (string) $row['refresh_hash'],
            'refresh_expires' => (int) $row['refresh_expires'],
            'old_refresh'     => is_array($old) ? array_values(array_map('strval', $old)) : [],
            'ends'            => (int) $row['ends'],
            'created'         => (int) $row['created'],
            'last_used'       => (int) $row['last_used'],
        ];
    }

    /**
     * Grant fields as table columns (lists as JSON, booleans as 0/1); unknown keys are dropped.
     *
     * @param array<string, mixed> $fields
     * @return array<string, int|string>
     */
    private static function grantRow(array $fields): array
    {
        $row = [];
        foreach ($fields as $key => $value) {
            if (!in_array($key, self::GRANT_COLUMNS, true)) {
                continue;
            }
            if ($key === 'old_refresh') {
                $list  = is_array($value) ? array_slice(array_values(array_map('strval', $value)), -self::OLD_REFRESH_KEEP) : [];
                $value = (string) wp_json_encode($list);
            }
            $row[$key] = is_bool($value) ? (int) $value : (is_int($value) ? $value : (string) (is_scalar($value) ? $value : ''));
        }

        return $row;
    }

    /**
     * @param array<string, int|string> $row
     * @return list<string>
     */
    private static function formats(array $row): array
    {
        return array_values(array_map(static fn($value): string => is_int($value) ? '%d' : '%s', $row));
    }
}
