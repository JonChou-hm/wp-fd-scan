<?php

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Backups stream multi-gigabyte files with seek/append/resume, which WP_Filesystem does not support. All paths are inside the plugin's protected backup folder or files being backed up.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A backup must read live, uncached data (and take locks); caching would be wrong here.

/**
 * Dumps the database to a .sql.gz file in small, resumable steps.
 *
 * Each call appends one gzip member to the output file; concatenated gzip members
 * are a valid .gz file that gunzip, 7-Zip, phpMyAdmin and PHP's zlib all read.
 *
 * State shape (kept in the job between requests):
 *   tables: [ ['name','kind'(table|view),'rows','avg','pk'(string|''),'cols'=>[...],'bin'=>[...]] ]
 *   ti: current table index, phase: 'create'|'rows', last_pk, offset, rows_done, rows_total
 */
final class SWPB_Db_Dumper
{
    private const MAX_STATEMENT_BYTES = 512000;

    /**
     * Rows where WordPress keeps its authentication keys and salts when wp-config.php does
     * not define them (options table, or sitemeta on multisite). They are left out of the
     * dump so they never leave the server; a restored site generates new ones by itself.
     */
    private const SECRET_OPTION_NAMES = [
        'auth_key', 'auth_salt', 'secure_auth_key', 'secure_auth_salt',
        'logged_in_key', 'logged_in_salt', 'nonce_key', 'nonce_salt', 'secret_key',
    ];

    /**
     * Build the initial state: which tables and views to dump.
     */
    public static function init_state(bool $all_tables, array $exclude): array
    {
        global $wpdb;

        $rows = $wpdb->get_results('SHOW FULL TABLES', ARRAY_N);
        $stats = [];
        $info = $wpdb->get_results($wpdb->prepare(
            'SELECT TABLE_NAME, TABLE_ROWS, AVG_ROW_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s',
            DB_NAME
        ), ARRAY_A);
        foreach ((array)$info as $row) {
            $stats[(string)$row['TABLE_NAME']] = [(int)$row['TABLE_ROWS'], (int)$row['AVG_ROW_LENGTH']];
        }

        $tables = [];
        $views = [];
        $total = 0;
        foreach ((array)$rows as $row) {
            $name = (string)$row[0];
            $kind = strtoupper((string)($row[1] ?? 'BASE TABLE')) === 'VIEW' ? 'view' : 'table';

            if (!$all_tables && strpos($name, $wpdb->base_prefix) !== 0) {
                continue;
            }
            if (in_array($name, $exclude, true)) {
                continue;
            }

            $entry = [
                'name' => $name,
                'kind' => $kind,
                'rows' => $stats[$name][0] ?? 0,
                'avg' => $stats[$name][1] ?? 0,
            ];
            if ($kind === 'view') {
                $views[] = $entry;
            } else {
                $tables[] = $entry;
                $total += (int)$entry['rows'];
            }
        }

        return [
            // Views go last so the tables they reference already exist on import.
            'tables' => array_merge($tables, $views),
            'ti' => 0,
            'phase' => 'create',
            'last_pk' => null,
            'offset' => 0,
            'rows_done' => 0,
            'rows_total' => max(1, $total),
            'header_written' => false,
            'gzip' => SWPB_Gzip_Writer::new_state(),
            'done' => false,
        ];
    }

    /**
     * Continue dumping until done or the deadline passes. Returns true when finished.
     */
    public static function run(array &$state, string $out_path, float $deadline, SWPB_Log $log, float $batch_factor = 1.0): bool
    {
        global $wpdb;

        // One continuous gzip stream across requests; output written by a request that died
        // before its progress was saved is discarded when the writer reopens the file.
        $gz = new SWPB_Gzip_Writer($out_path, $state['gzip'] ?? SWPB_Gzip_Writer::new_state());
        $finished = false;

        try {
            if (empty($state['header_written'])) {
                $gz->write(self::header());
                $state['header_written'] = true;
            }

            while ($state['ti'] < count($state['tables'])) {
                if (microtime(true) >= $deadline) {
                    return false;
                }

                $table = &$state['tables'][$state['ti']];
                $name = (string)$table['name'];

                if ($state['phase'] === 'create') {
                    self::write_create($gz, $table);
                    if ($table['kind'] === 'view') {
                        self::next_table($state);
                        continue;
                    }
                    self::describe($table);
                    $state['phase'] = 'rows';
                    $state['last_pk'] = null;
                    $state['offset'] = 0;
                    $log->line(sprintf('Dumping table %s (~%d rows)', $name, (int)$table['rows']));
                }

                $limit = self::batch_size((int)$table['avg'], $batch_factor);
                $fetched = self::dump_batch($gz, $table, $state, $limit);

                if ($fetched < $limit) {
                    self::next_table($state);
                }
                unset($table);
            }

            $gz->write("\nSET FOREIGN_KEY_CHECKS = 1;\n-- Dump completed " . gmdate('Y-m-d H:i:s') . " UTC\n");
            $state['done'] = true;
            $finished = true;
            return true;
        } finally {
            $state['gzip'] = $finished ? $gz->finish() : $gz->commit();
            $wpdb->flush();
        }
    }

    public static function progress(array $state): float
    {
        if (!empty($state['done'])) {
            return 1.0;
        }
        return min(0.99, (int)($state['rows_done'] ?? 0) / max(1, (int)($state['rows_total'] ?? 1)));
    }

    private static function next_table(array &$state): void
    {
        $state['ti']++;
        $state['phase'] = 'create';
        $state['last_pk'] = null;
        $state['offset'] = 0;
    }

    private static function header(): string
    {
        global $wpdb;
        return "-- seljeBackup database dump\n"
            . '-- Site: ' . home_url() . "\n"
            . '-- Created: ' . gmdate('Y-m-d H:i:s') . " UTC\n"
            . '-- WordPress: ' . get_bloginfo('version') . ' | Table prefix: ' . $wpdb->prefix . "\n"
            . '-- Plugin version: ' . SWPB_PLUGIN_VERSION . "\n\n"
            . "/*!40101 SET NAMES utf8mb4 */;\n"
            . "SET FOREIGN_KEY_CHECKS = 0;\n"
            . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
            . "SET time_zone = '+00:00';\n\n";
    }

    private static function write_create($gz, array $table): void
    {
        global $wpdb;
        $name = (string)$table['name'];
        $quoted = self::quote_name($name);

        if ($table['kind'] === 'view') {
            $row = $wpdb->get_row($wpdb->prepare('SHOW CREATE VIEW %i', $name), ARRAY_N);
            self::check_db_error();
            $sql = (string)($row[1] ?? '');
            // Definers rarely exist on the destination server; drop them so import works.
            $sql = (string)preg_replace('/\sDEFINER=`[^`]*`@`[^`]*`/', '', $sql);
            $sql = (string)preg_replace('/\sSQL SECURITY DEFINER/', '', $sql);
            $gz->write("\n-- View {$name}\nDROP VIEW IF EXISTS {$quoted};\n{$sql};\n");
            return;
        }

        $row = $wpdb->get_row($wpdb->prepare('SHOW CREATE TABLE %i', $name), ARRAY_N);
        self::check_db_error();
        $sql = (string)($row[1] ?? '');
        $gz->write("\n-- Table {$name}\nDROP TABLE IF EXISTS {$quoted};\n{$sql};\n\n");
    }

    /**
     * Work out insertable columns, binary columns and a usable primary key.
     */
    private static function describe(array &$table): void
    {
        global $wpdb;
        $columns = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i', (string)$table['name']), ARRAY_A);
        self::check_db_error();

        $cols = [];
        $bin = [];
        $pk = [];
        foreach ((array)$columns as $c) {
            $extra = strtolower((string)($c['Extra'] ?? ''));
            if (strpos($extra, 'generated') !== false) {
                continue; // Generated columns cannot be inserted into.
            }
            $field = (string)$c['Field'];
            $type = strtolower((string)$c['Type']);
            $cols[] = $field;
            if (preg_match('/^(tiny|medium|long)?blob|^(var)?binary|^bit|^geometry|^point|^linestring|^polygon|^multi/', $type)) {
                $bin[] = $field;
            }
            if ((string)($c['Key'] ?? '') === 'PRI') {
                $pk[] = ['field' => $field, 'int' => (bool)preg_match('/int\b|int\(/', $type)];
            }
        }

        $table['cols'] = $cols;
        $table['bin'] = $bin;
        $table['pk'] = (count($pk) === 1 && $pk[0]['int']) ? $pk[0]['field'] : '';
        $table['secret_col'] = self::secret_column((string)$table['name'], $cols);
    }

    /**
     * The name column to filter SECRET_OPTION_NAMES on, for this site's options tables
     * (wp_options, and wp_2_options etc. on multisite) and the network's sitemeta table.
     */
    private static function secret_column(string $name, array $cols): string
    {
        global $wpdb;
        if (strpos($name, $wpdb->base_prefix) !== 0) {
            return '';
        }
        $rest = substr($name, strlen($wpdb->base_prefix));
        if (preg_match('/^(\d+_)?options$/', $rest) && in_array('option_name', $cols, true)) {
            return 'option_name';
        }
        if ($rest === 'sitemeta' && in_array('meta_key', $cols, true)) {
            return 'meta_key';
        }
        return '';
    }

    private static function batch_size(int $avg_row_bytes, float $factor): int
    {
        $size = $avg_row_bytes > 0 ? (int)floor(2 * 1024 * 1024 / $avg_row_bytes) : 1000;
        $size = (int)floor(max(10, min(2000, $size)) * max(0.1, $factor));
        return max(5, $size);
    }

    private static function dump_batch($gz, array $table, array &$state, int $limit): int
    {
        global $wpdb;

        $name = self::quote_name((string)$table['name']);
        $cols = (array)$table['cols'];
        if (!$cols) {
            return 0;
        }
        $select = implode(', ', array_map([self::class, 'quote_name'], $cols));
        $pk = (string)$table['pk'];

        $table_name = (string)$table['name'];
        if ($pk !== '') {
            $pk_index = array_search($pk, $cols, true);
            if ($state['last_pk'] === null) {
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %i per column, passed as an array.
                $sql = $wpdb->prepare(
                    'SELECT ' . implode(', ', array_fill(0, count($cols), '%i')) . ' FROM %i ORDER BY %i ASC LIMIT %d',
                    array_merge($cols, [$table_name, $pk, $limit])
                );
            } else {
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %i per column, passed as an array.
                $sql = $wpdb->prepare(
                    'SELECT ' . implode(', ', array_fill(0, count($cols), '%i')) . ' FROM %i WHERE %i > %d ORDER BY %i ASC LIMIT %d',
                    array_merge($cols, [$table_name, $pk, (int)$state['last_pk'], $pk, $limit])
                );
            }
        } else {
            $pk_index = false;
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %i per column, passed as an array.
            $sql = $wpdb->prepare(
                'SELECT ' . implode(', ', array_fill(0, count($cols), '%i')) . ' FROM %i LIMIT %d OFFSET %d',
                array_merge($cols, [$table_name, $limit, (int)$state['offset']])
            );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above with %i identifier placeholders.
        $rows = $wpdb->get_results($sql, ARRAY_N);
        self::check_db_error();
        $rows = is_array($rows) ? $rows : [];
        if (!$rows) {
            return 0;
        }

        $bin_index = [];
        foreach ((array)$table['bin'] as $b) {
            $i = array_search($b, $cols, true);
            if ($i !== false) {
                $bin_index[$i] = true;
            }
        }
        $secret_index = !empty($table['secret_col']) ? array_search($table['secret_col'], $cols, true) : false;

        $prefix = 'INSERT INTO ' . $name . ' (' . $select . ") VALUES\n";
        $buffer = '';
        foreach ($rows as $row) {
            if ($secret_index !== false && in_array(strtolower((string)$row[$secret_index]), self::SECRET_OPTION_NAMES, true)) {
                continue;
            }
            $values = [];
            foreach ($row as $i => $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (isset($bin_index[$i])) {
                    $values[] = $value === '' ? "''" : '0x' . bin2hex((string)$value);
                } else {
                    $values[] = "'" . self::escape((string)$value) . "'";
                }
            }
            $tuple = '(' . implode(',', $values) . ')';

            if ($buffer !== '' && strlen($buffer) + strlen($tuple) > self::MAX_STATEMENT_BYTES) {
                $gz->write($prefix . $buffer . ";\n");
                $buffer = '';
            }
            $buffer .= ($buffer === '' ? '' : ",\n") . $tuple;
        }
        if ($buffer !== '') {
            $gz->write($prefix . $buffer . ";\n");
        }

        $count = count($rows);
        $state['rows_done'] += $count;
        if ($pk_index !== false) {
            $last = end($rows);
            $state['last_pk'] = (int)$last[$pk_index];
        } else {
            $state['offset'] += $count;
        }
        return $count;
    }

    /**
     * Same escaping as mysqldump. Safe for utf8mb4 because no multibyte sequence contains 0x5C.
     */
    public static function escape(string $value): string
    {
        return strtr($value, [
            '\\' => '\\\\',
            "\0" => '\\0',
            "\n" => '\\n',
            "\r" => '\\r',
            "'" => "\\'",
            '"' => '\\"',
            "\x1a" => '\\Z',
        ]);
    }

    public static function quote_name(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    private static function check_db_error(): void
    {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            /* translators: %s: database error message */
            throw new SWPB_Exception(esc_html(sprintf(__('Database error while creating the backup: %s', 'seljebackup'), $wpdb->last_error)));
        }
    }
}
