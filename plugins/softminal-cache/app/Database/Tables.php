<?php

namespace SoftminalCache\App\Database;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Table upkeep: reclaim the space tables waste after many deletes (optimise), and move old
 * MyISAM tables to InnoDB. Both are expert actions and both begin with a dry run that only lists
 * what would happen.
 *
 * Only this site's own tables are ever touched (the site prefix; on a network, never another site's
 * tables), and table names always come from the database itself, never from the request.
 *
 * @phpstan-type Row array{name: string, engine: string, bytes: int, free: int}
 */
final class Tables
{
    const OPS = ['optimise', 'innodb'];

    /** A table is worth optimising when it wastes at least this much space. */
    const MIN_FREE = 262144;

    /** Seconds one optimise call may work. A conversion handles one table per call. */
    const RUN_SECONDS = 15;

    // ---------------------------------------------------------------------------------------
    // Plain functions (no WordPress)
    // ---------------------------------------------------------------------------------------

    /**
     * Whether a table belongs to this site. On a network, the main site's prefix (`wp_`) is also the
     * start of every other site's prefix (`wp_2_`), so those are told apart.
     */
    public static function owned(string $name, string $prefix, bool $multisite, bool $mainSite): bool
    {
        if ($prefix === '' || strpos($name, $prefix) !== 0) {
            return false;
        }
        if ($multisite && $mainSite && preg_match('/^' . preg_quote($prefix, '/') . '\d+_/', $name) === 1) {
            return false;
        }

        return true;
    }

    /**
     * Whether this site's administrator may see and touch a table: this site's own, and on a network the
     * shared tables (users, sites…) only for a super admin.
     */
    public static function visible(string $name): bool
    {
        global $wpdb;

        if (!self::owned($name, $wpdb->prefix, is_multisite(), is_main_site())) {
            return false;
        }
        if (is_multisite() && !is_super_admin() && in_array($name, array_values((array) $wpdb->tables('global', true)), true)) {
            return false;
        }

        return true;
    }

    /**
     * The tables an action would work on, from the status rows of this site's tables.
     *
     * @param 'optimise'|'innodb' $op
     * @param list<Row>           $rows
     * @return list<Row> Sorted by name.
     */
    public static function plan(string $op, array $rows): array
    {
        $plan = [];
        foreach ($rows as $row) {
            if ($op === 'innodb' && strtolower($row['engine']) === 'myisam') {
                $plan[] = $row;
            } elseif ($op === 'optimise' && in_array(strtolower($row['engine']), ['innodb', 'myisam', 'aria'], true) && $row['free'] >= self::MIN_FREE) {
                $plan[] = $row;
            }
        }
        usort($plan, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $plan;
    }

    /**
     * What is left to do after a table: the planned tables that sort after it.
     *
     * @param list<Row> $plan
     * @return list<Row>
     */
    public static function remaining(array $plan, string $after): array
    {
        return array_values(array_filter($plan, static fn(array $row): bool => $after === '' || strcmp($row['name'], $after) > 0));
    }

    // ---------------------------------------------------------------------------------------
    // WordPress side
    // ---------------------------------------------------------------------------------------

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from SHOW TABLE STATUS and are checked against this site's prefix; every statement goes through $wpdb->prepare() with %i

    /**
     * This site's tables with their engine, size and wasted space.
     *
     * @return list<Row>
     */
    public static function status(): array
    {
        global $wpdb;

        $found  = (array) $wpdb->get_results($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($wpdb->prefix) . '%'), ARRAY_A);
        $shared = self::sharedTablespace();
        $rows   = [];
        foreach ($found as $table) {
            if (!is_array($table) || empty($table['Name']) || !is_string($table['Name']) || empty($table['Engine']) || !is_string($table['Engine'])) {
                continue; // Views have no engine.
            }
            if (!self::visible($table['Name'])) {
                continue;
            }
            $rows[] = [
                'name'   => $table['Name'],
                'engine' => $table['Engine'],
                'bytes'  => (int) ($table['Data_length'] ?? 0) + (int) ($table['Index_length'] ?? 0),
                // In a shared tablespace every InnoDB table reports the whole file's free space, and optimising frees none of it.
                'free'   => $shared && strtolower($table['Engine']) === 'innodb' ? 0 : (int) ($table['Data_free'] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * What an action would do, without doing it.
     *
     * @param 'optimise'|'innodb' $op
     * @return array{tables: list<Row>, reclaim: int, innodb: bool, shared: bool}
     */
    public static function dryRun(string $op): array
    {
        $plan    = self::plan($op, self::status());
        $reclaim = 0;
        foreach ($plan as $row) {
            $reclaim += $row['free'];
        }

        return ['tables' => $plan, 'reclaim' => $op === 'optimise' ? $reclaim : 0, 'innodb' => self::innodbAvailable(), 'shared' => self::sharedTablespace()];
    }

    /**
     * Do an action on the planned tables that sort after `$after`, for a limited time.
     *
     * @param 'optimise'|'innodb' $op
     * @return array{done: list<string>, errors: list<array{name: string, error: string}>, next: string, finished: bool}
     */
    public static function run(string $op, string $after): array
    {
        global $wpdb;

        $todo     = self::remaining(self::plan($op, self::status()), $after);
        $done     = [];
        $errors   = [];
        $last     = $after;
        $deadline = microtime(true) + self::RUN_SECONDS;

        if ($op === 'innodb' && !self::innodbAvailable()) {
            return ['done' => [], 'errors' => [['name' => '', 'error' => 'InnoDB is not available on this database server.']], 'next' => $after, 'finished' => true];
        }

        foreach ($todo as $row) {
            if ($done !== [] || $errors !== []) {
                if ($op === 'innodb' || microtime(true) >= $deadline) {
                    break; // One conversion per call, and a time limit for optimising.
                }
            }
            $error = '';
            if ($op === 'optimise') {
                $result = (array) $wpdb->get_results($wpdb->prepare('OPTIMIZE TABLE %i', $row['name']), ARRAY_A);
                foreach ($result as $line) {
                    if (is_array($line) && isset($line['Msg_type']) && strtolower((string) $line['Msg_type']) === 'error') {
                        $error = substr((string) ($line['Msg_text'] ?? 'error'), 0, 200);
                    }
                }
            } else {
                $wpdb->suppress_errors(true);
                $wpdb->query($wpdb->prepare('ALTER TABLE %i ENGINE=InnoDB', $row['name']));
                $error = (string) $wpdb->last_error;
                $wpdb->suppress_errors(false);
                $error = substr($error, 0, 200);
            }

            $last = $row['name'];
            if ($error === '') {
                $done[] = $row['name'];
            } else {
                $errors[] = ['name' => $row['name'], 'error' => $error];
            }
        }

        return ['done' => $done, 'errors' => $errors, 'next' => $last, 'finished' => self::remaining($todo, $last) === []];
    }

    /** Whether the server can make InnoDB tables. */
    /** Whether InnoDB keeps every table in one shared file (innodb_file_per_table off). */
    private static function sharedTablespace(): bool
    {
        global $wpdb;

        $value = $wpdb->get_var('SELECT @@innodb_file_per_table');

        return $value !== null && in_array(strtolower((string) $value), ['0', 'off'], true);
    }

    private static function innodbAvailable(): bool
    {
        global $wpdb;

        foreach ((array) $wpdb->get_results('SHOW ENGINES', ARRAY_A) as $engine) {
            if (is_array($engine) && isset($engine['Engine'], $engine['Support']) && strtolower((string) $engine['Engine']) === 'innodb') {
                return in_array(strtolower((string) $engine['Support']), ['yes', 'default'], true);
            }
        }

        return false;
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
