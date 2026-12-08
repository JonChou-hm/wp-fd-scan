<?php
/**
 * One clock for the whole plugin.
 *
 * MySQL `NOW()` follows the database server timezone, while
 * `current_time('mysql')` follows the WordPress site setting. When two
 * columns of the same table are written by different clocks, every duration
 * computed between them is wrong, and the size of the gap depends on both
 * the server and the site configuration.
 *
 * The rule, without exception:
 *
 *   1. A datetime in the database is UTC. Always.
 *   2. PHP writes it, never MySQL: `gmdate()`, not
 *      `DEFAULT current_timestamp()`, not `NOW()`.
 *   3. It is not `current_time('mysql')` either. That function follows the
 *      site timezone setting, so the stored value would change meaning with
 *      a display setting.
 *
 * Converting to the merchant's timezone belongs to display (`date_i18n`,
 * `wp_date`), never to storage.
 */

defined('ABSPATH') || exit;

class LFLISTER_Time
{
    /** MySQL datetime format. */
    const FORMAT = 'Y-m-d H:i:s';

    /**
     * Datetime columns the plugin timestamps itself on write.
     *
     * Key = table name without the WordPress prefix. `created` is set on
     * insert only, `updated` on every write. This array is the exhaustive
     * list of the columns whose legacy schema declared
     * `DEFAULT current_timestamp()`: it drives both the timestamping
     * (LFLISTER_DB::insert / update) and the UTC realignment of migration 061.
     */
    const STAMPED = [
        'lflister_templates'                => ['created' => 'created_at', 'updated' => 'updated_at'],
        'lflister_listings'                 => ['created' => 'created_at'],
        'lflister_orders'                   => ['created' => 'created_at', 'updated' => 'updated_at'],
        'lflister_messages'                 => ['created' => 'created_at'],
        'lflister_sync_log'                 => ['created' => 'created_at'],
    ];

    /**
     * Datetime columns whose legacy values come from `current_time('mysql')`,
     * so they are in the site timezone and not in UTC.
     *
     * They are not in STAMPED (they are not automatic timestamps: they mark
     * a business event), but the migration realigns them with the site
     * offset, not the MySQL one.
     */
    const SITE_LOCAL_LEGACY = [
        'lflister_templates'   => ['deleted_at'],
        'lflister_orders'      => ['shipped_at'],
        'lflister_price_rules' => ['created_at'],
    ];

    /**
     * The datetime columns the realignment must never touch, and the reason
     * for each one.
     *
     * With this list, every datetime column of the plugin has a written
     * answer to "is this column covered?". A forgotten column does not report
     * itself: it stays offset from the others, and a partial realignment
     * desynchronises tables against each other, which is worse than no
     * realignment at all: `orders.order_date` would stop being comparable to
     * `orders.created_at`.
     *
     * `LFLISTER_Time::coverage()` compares this list, STAMPED and SITE_LOCAL_LEGACY
     * against what the database really holds (information_schema). A datetime
     * column in none of the three is reported as unclassified.
     */
    const EXTERNAL_UTC = [
        'lflister_orders' => [
            'order_date'        => "eBay Fulfillment `creationDate`, written with gmdate() by LFLISTER_Import::import_order(): already UTC, realigning it would break it.",
            'shipped_date'      => "Original schema column with no writer: `shipped_at` (migration 034) replaces it. Always NULL.",
            'shipping_deadline' => "Added by migration 057 and never written. Always NULL.",
        ],
        'lflister_messages' => [
            'replied_at' => "Written with current_time('mysql', true): the second argument forces GMT, so the value is already UTC.",
        ],
        'lflister_time_calibration' => [
            'applied_at' => "The realignment ledger itself, written in UTC by LFLISTER_Time::now(). Realigning it would shift the record of the shift.",
        ],
    ];

    /**
     * The realignment plan: one entry per column to convert, with the offset
     * that belongs to it.
     *
     * Single source, read by migration 061 and by the time diagnostics, so
     * the merge of STAMPED and SITE_LOCAL_LEGACY lives in one place.
     *
     * @param int $db_offset   MySQL/UTC offset, for the columns written by MySQL
     * @param int $site_offset site/UTC offset, for those written by current_time()
     * @return array<int, array{0:string,1:string,2:int,3:string}> [table, column, offset, origin]
     */
    public static function recalibration_plan(int $db_offset, int $site_offset): array
    {
        $plan = [];
        foreach (self::STAMPED as $key => $cols) {
            foreach ($cols as $col) {
                $plan[] = [$key, $col, $db_offset, 'mysql'];
            }
        }
        foreach (self::SITE_LOCAL_LEGACY as $key => $cols) {
            foreach ($cols as $col) {
                $plan[] = [$key, $col, $site_offset, 'site'];
            }
        }
        return $plan;
    }

    /**
     * Every datetime column the database really carries, plugin tables only.
     *
     * Read from information_schema and not from the code: a column added by
     * a migration, an import or by hand exists all the same, and that is
     * precisely the one a hand-written list forgets.
     *
     * @return array<int, array{table:string, column:string}> tables WITHOUT prefix
     */
    public static function db_datetime_columns(): array
    {
        global $wpdb;

        $like = $wpdb->esc_like($wpdb->prefix . 'lflister_') . '%';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME LIKE %s
                AND DATA_TYPE IN ('datetime', 'timestamp')
           ORDER BY TABLE_NAME, ORDINAL_POSITION",
            $like
        ), ARRAY_A);

        $out = [];
        foreach ((array)$rows as $r) {
            $out[] = [
                'table'  => self::unprefixed((string)$r['TABLE_NAME']),
                'column' => (string)$r['COLUMN_NAME'],
            ];
        }
        return $out;
    }

    /**
     * Is every datetime column in the database classified?
     *
     * Three valid classifications and one failure:
     * `stamped`     : legacy values written by MySQL, realigned by the
     *                     MySQL offset;
     * `site_local`  : legacy values written by current_time('mysql'),
     *                     realigned by the site offset;
     * `external`    : already UTC (or never written), deliberately left
     *                     alone, with the reason stated;
     * `unclassified`: no classification recorded, reported as a failure.
     *
     * Read only.
     *
     * @return array{stamped:array, site_local:array, external:array, unclassified:array, total:int}
     */
    public static function coverage(): array
    {
        $out = ['stamped' => [], 'site_local' => [], 'external' => [], 'unclassified' => [], 'total' => 0];

        foreach (self::db_datetime_columns() as $c) {
            $t = $c['table'];
            $col = $c['column'];
            $out['total']++;

            if (isset(self::STAMPED[$t]) && in_array($col, self::STAMPED[$t], true)) {
                $out['stamped'][] = ['table' => $t, 'column' => $col, 'reason' => 'written by MySQL (DEFAULT current_timestamp)'];
                continue;
            }
            if (isset(self::SITE_LOCAL_LEGACY[$t]) && in_array($col, self::SITE_LOCAL_LEGACY[$t], true)) {
                $out['site_local'][] = ['table' => $t, 'column' => $col, 'reason' => "PHP wrote it with current_time('mysql'), site timezone"];
                continue;
            }
            if (isset(self::EXTERNAL_UTC[$t][$col])) {
                $out['external'][] = ['table' => $t, 'column' => $col, 'reason' => self::EXTERNAL_UTC[$t][$col]];
                continue;
            }
            $out['unclassified'][] = ['table' => $t, 'column' => $col, 'reason' => 'NOT classified in STAMPED / SITE_LOCAL_LEGACY / EXTERNAL_UTC'];
        }

        return $out;
    }

    /**
     * The present instant, in UTC, ready for a datetime column.
     *
     * `gmdate()` and not `current_time('mysql')`: the second follows the site
     * setting, and two identical merchants would then write different values
     * for the same instant.
     */
    public static function now(): string
    {
        return gmdate(self::FORMAT);
    }

    /** A unix timestamp formatted as a UTC datetime. */
    public static function at(int $ts): string
    {
        return gmdate(self::FORMAT, $ts);
    }

    /**
     * Reads a datetime from the database (UTC) and returns a unix timestamp.
     *
     * `strtotime()` on its own reads the string in PHP's timezone: on a
     * server set to Europe/Paris it shifts the value by one or two hours. We
     * force UTC.
     */
    public static function to_ts(?string $dt): int
    {
        $dt = trim((string)$dt);
        if ($dt === '' || strpos($dt, '0000-00-00') === 0) {
            return 0;
        }
        $ts = strtotime($dt . ' UTC');
        return $ts === false ? 0 : (int)$ts;
    }

    /**
     * The table name without the WordPress prefix, or '' if the table is not
     * a plugin table.
     */
    public static function unprefixed(string $table): string
    {
        global $wpdb;
        $prefix = (string)$wpdb->prefix;
        if ($prefix !== '' && strpos($table, $prefix) === 0) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }

    /**
     * Adds the missing timestamp columns to a row about to be written.
     *
     * @param string $table  PREFIXED table name.
     * @param array  $row    Columns already prepared by the caller.
     * @param bool   $update True for an UPDATE (only `updated` is set).
     * @return array{0:array,1:int} The completed row and the number of columns added.
     */
    public static function stamp(string $table, array $row, bool $update = false): array
    {
        $key = self::unprefixed($table);
        if (!isset(self::STAMPED[$key])) {
            return [$row, 0];
        }

        $cols  = self::STAMPED[$key];
        $now   = self::now();
        $added = 0;

        if (!$update && isset($cols['created']) && !array_key_exists($cols['created'], $row)) {
            $row[$cols['created']] = $now;
            $added++;
        }
        if (isset($cols['updated']) && !array_key_exists($cols['updated'], $row)) {
            $row[$cols['updated']] = $now;
            $added++;
        }

        return [$row, $added];
    }

    /**
     * Offset, in seconds, between the MySQL clock and UTC.
     *
     * Migration 061 uses it as the correction: values written by
     * `DEFAULT current_timestamp()` are shifted back by this much to become
     * UTC.
     */
    public static function db_offset_seconds(): int
    {
        global $wpdb;
        $diff = $wpdb->get_var('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())');
        return $diff === null ? 0 : (int)$diff;
    }

    /**
     * Offset, in seconds, between the WordPress SITE time and UTC.
     *
     * This is the offset `current_time('mysql')` applies, and so the one to
     * remove from the SITE_LOCAL_LEGACY columns. Zero on a UTC site, +7200 in
     * Paris in summer.
     */
    public static function site_offset_seconds(): int
    {
        return (int)round((float)get_option('gmt_offset', 0) * HOUR_IN_SECONDS);
    }
}
