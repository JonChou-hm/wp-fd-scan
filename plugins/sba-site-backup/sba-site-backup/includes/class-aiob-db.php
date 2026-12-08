<?php
/**
 * Batched database dump for SBA Site Backup.
 *
 * Dumps schema + rows table by table. Rows are written in batches so
 * large tables never exhaust memory. Each SQL statement goes on its own
 * line (newlines inside values are escaped) so the importer can replay
 * the file line by line without a full SQL parser.
 */

if (!defined('ABSPATH')) {
    exit;
}

class AIOB_DB {

    const ROWS_PER_BATCH = 500;

    /** All tables belonging to this install (any prefix, includes HPOS etc). */
    public static function get_tables() {
        global $wpdb;
        $tables = $wpdb->get_col("SHOW TABLES");
        if (!is_array($tables)) {
            return array();
        }
        // Keep only tables with this install's prefix.
        $prefix = $wpdb->prefix;
        return array_values(array_filter($tables, function ($t) use ($prefix) {
            return strpos($t, $prefix) === 0;
        }));
    }

    /**
     * Dump one step of a table into $fh.
     *
     * @param string   $table  Table name.
     * @param int      $offset Row offset to continue from.
     * @param resource $fh     Open file handle (append).
     * @return int|WP_Error New offset, or -1 when the table is done.
     */
    /**
     * Write a full string to the dump file, retrying short writes.
     * Returns false when the bytes did not all land (e.g. disk full):
     * an incomplete dump must fail the backup, never be packaged and
     * reported as verified.
     */
    private static function write_all($fh, $data) {
        $len = strlen($data);
        $off = 0;
        while ($off < $len) {
            $w = fwrite($fh, substr($data, $off)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            if ($w === false || $w === 0) {
                return false;
            }
            $off += $w;
        }
        return true;
    }

    public static function dump_table_step($table, $offset, $fh) {
        global $wpdb;

        if ($offset === 0) {
            $create = $wpdb->get_row("SHOW CREATE TABLE `$table`", ARRAY_N);
            if (!$create || !isset($create[1])) {
                /* translators: %s: table name */
                return new WP_Error('aiob_schema', sprintf(__('Could not read schema for %s.', 'sba-site-backup'), $table));
            }
            if (!self::write_all($fh, "DROP TABLE IF EXISTS `$table`;\n")) {
                return new WP_Error('aiob_write', __('Could not write to the database dump file (is the disk full?). Backup stopped.', 'sba-site-backup'));
            }
            // Schema must be a single line for the line-based replay:
            // fold its newlines into escaped \n (replay unescapes them).
            $schema = str_replace(array("\r\n", "\n", "\r"), ' ', $create[1]);
            if (!self::write_all($fh, $schema . ";\n")) {
                return new WP_Error('aiob_write', __('Could not write to the database dump file (is the disk full?). Backup stopped.', 'sba-site-backup'));
            }
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM `$table` LIMIT %d, %d", $offset, self::ROWS_PER_BATCH),
            ARRAY_N
        );
        if ($wpdb->last_error) {
            /* translators: %s: table name */
            return new WP_Error('aiob_rows', sprintf(__('Could not read rows from %s.', 'sba-site-backup'), $table));
        }
        if (empty($rows)) {
            return -1; // table done
        }

        foreach ($rows as $row) {
            $vals = array();
            foreach ($row as $v) {
                if ($v === null) {
                    $vals[] = 'NULL';
                } else {
                    // MySQL escaping doubles as our line format: it folds
                    // real newlines into \n sequences, so every statement
                    // stays on exactly one line for the replay reader.
                    // _real_escape() also swaps '%' for wpdb's placeholder
                    // token, which is only converted back when a query runs
                    // in the SAME request. Written to a file it would bake
                    // the token into the backup and corrupt every '%' on
                    // restore, so strip the placeholder escape here.
                    $vals[] = "'" . $wpdb->remove_placeholder_escape($wpdb->_real_escape($v)) . "'";
                }
            }
            if (!self::write_all($fh, "INSERT INTO `$table` VALUES (" . implode(',', $vals) . ");\n")) {
                return new WP_Error('aiob_write', __('Could not write to the database dump file (is the disk full?). Backup stopped.', 'sba-site-backup'));
            }
        }

        return $offset + count($rows);
    }

    /**
     * Replay a dump file created by dump_table_step().
     *
     * @param string $sql_file  Path to the .sql file.
     * @param int    $offset    Byte offset to resume from.
     * @param float  $time_budget Max seconds (0 = unlimited).
     * @param string $src_prefix Source table prefix in the dump (for remap).
     * @param string $dst_prefix Destination prefix ($wpdb->prefix).
     * @return int|array|WP_Error New byte offset, -1 when done,
     *                           or array('pending'=>true,'offset'=>int).
     */
    public static function replay_step($sql_file, $offset, $time_budget = 0, $src_prefix = null, $dst_prefix = null) {
        global $wpdb;
        $fh = fopen($sql_file, 'rb'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        if (!$fh) {
            return new WP_Error('aiob_sql', __('Could not open SQL dump.', 'sba-site-backup'));
        }
        $remap = ($src_prefix && $dst_prefix && $src_prefix !== $dst_prefix);
        if ($remap && (!preg_match('/^[A-Za-z0-9_]+$/', $src_prefix) || !preg_match('/^[A-Za-z0-9_]+$/', $dst_prefix))) {
            fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
            return new WP_Error('aiob_prefix', __('Unsafe table prefix, cannot remap.', 'sba-site-backup'));
        }
        // Statements are machine-generated (DROP/CREATE/INSERT) with the
        // table name backtick-quoted right after the keyword.
        $prefix_re = $remap
            ? '/^((?:DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `)' . preg_quote($src_prefix, '/') . '/'
            : null;
        fseek($fh, $offset);
        $started = microtime(true);
        $stmt = '';

        while (($line = fgets($fh)) !== false) {
            $line = rtrim($line, "\r\n");
            if ($line === '') {
                continue;
            }
            if ($prefix_re) {
                $line = preg_replace($prefix_re, '$1' . $dst_prefix, $line);
            }
            // Repair backups written by versions before 1.2.0: their dumps
            // baked wpdb placeholder tokens ({64 hex chars}) into the data
            // wherever a '%' belonged. '%' has no special meaning inside a
            // SQL string literal, so swapping the tokens back is safe.
            if (strpos($line, 'INSERT INTO') === 0) {
                $line = preg_replace('/\{[0-9a-f]{64}\}/', '%', $line);
            }
            // Lines carry MySQL escaping from the dump; execute as-is so
            // MySQL itself restores newlines, quotes and backslashes.
            $wpdb->query($line); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
            if ($wpdb->last_error) {
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                /* translators: %s: database error message */
                return new WP_Error('aiob_sql', sprintf(__('SQL error: %s', 'sba-site-backup'), $wpdb->last_error));
            }
            if ($time_budget > 0 && (microtime(true) - $started) >= $time_budget) {
                $pos = ftell($fh);
                fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
                return array('pending' => true, 'offset' => $pos);
            }
        }
        fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary streaming of large archive files; WP_Filesystem cannot stream with HTTP range/resume support.
        return -1;
    }

    /**
     * Drop all tables of this install. Used before replaying a backup.
     */
    public static function drop_all_tables() {
        global $wpdb;
        foreach (self::get_tables() as $table) {
            $wpdb->query("DROP TABLE IF EXISTS `$table`");
        }
    }

    /**
     * Drop tables carrying a foreign (source) prefix. Used to clean up
     * orphans when a previous restore ran without prefix remapping.
     */
    public static function drop_prefixed_tables($prefix) {
        global $wpdb;
        if (!preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            return;
        }
        $tables = $wpdb->get_col('SHOW TABLES');
        if (!is_array($tables)) {
            return;
        }
        foreach ($tables as $table) {
            if (strpos($table, $prefix) === 0) {
                $wpdb->query("DROP TABLE IF EXISTS `$table`");
            }
        }
    }

    /**
     * After a prefix-remapped replay, fix the prefix embedded in data:
     * option_name values (wp_user_roles etc.) and usermeta meta_keys
     * (wp_capabilities etc.).
     */
    public static function remap_prefix_in_data($src_prefix, $dst_prefix) {
        global $wpdb;
        if ($src_prefix === $dst_prefix) {
            return true;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $src_prefix) || !preg_match('/^[A-Za-z0-9_]+$/', $dst_prefix)) {
            return new WP_Error('aiob_prefix', __('Unsafe table prefix, cannot remap.', 'sba-site-backup'));
        }
        // LIKE pattern: escape \, % and _.
        $like = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $src_prefix) . '%';
        $wpdb->query($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
            "UPDATE `{$dst_prefix}options` SET `option_name` = REPLACE(`option_name`, %s, %s) WHERE `option_name` LIKE %s",
            $src_prefix, $dst_prefix, $like
        ));
        if ($wpdb->last_error) {
            /* translators: %s: database error message */
            return new WP_Error('aiob_prefix', sprintf(__('SQL error: %s', 'sba-site-backup'), $wpdb->last_error));
        }
        $wpdb->query($wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
            "UPDATE `{$dst_prefix}usermeta` SET `meta_key` = REPLACE(`meta_key`, %s, %s) WHERE `meta_key` LIKE %s",
            $src_prefix, $dst_prefix, $like
        ));
        if ($wpdb->last_error) {
            /* translators: %s: database error message */
            return new WP_Error('aiob_prefix', sprintf(__('SQL error: %s', 'sba-site-backup'), $wpdb->last_error));
        }
        return true;
    }

    /**
     * Serialization-safe URL replacement across every table.
     * Runs in chunks; persists progress via $state array.
     *
     * @param string $old_url
     * @param string $new_url
     * @param array  $state  Passed by reference: table_idx, offset.
     * @param float  $time_budget
     * @return bool|array true when done, array('pending'=>true) otherwise.
     */
    public static function replace_urls_step($old_url, $new_url, &$state, $time_budget = 0) {
        global $wpdb;
        if ($old_url === $new_url || $old_url === '') {
            return true;
        }
        $tables = self::get_tables();
        $started = microtime(true);
        $like = '%' . $wpdb->esc_like($old_url) . '%';

        for ($ti = $state['table_idx']; $ti < count($tables); $ti++) {
            $table = $tables[$ti];
            $offset = ($ti === $state['table_idx']) ? $state['offset'] : 0;

            // Text-capable columns.
            $cols = $wpdb->get_results("SHOW COLUMNS FROM `$table`", ARRAY_A);
            $text_cols = array();
            foreach ((array) $cols as $c) {
                if (preg_match('/char|text|blob|enum|set/i', $c['Type'])) {
                    $text_cols[] = $c['Field'];
                }
            }
            if (empty($text_cols)) {
                continue;
            }
            // Primary key for targeted updates.
            $pk = null;
            $keys = $wpdb->get_results("SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'", ARRAY_A);
            if (!empty($keys)) {
                $pk = $keys[0]['Column_name'];
            }

            while (true) {
                $select_cols = $pk ? array_merge(array($pk), $text_cols) : $text_cols;
                $col_list = '`' . implode('`,`', $select_cols) . '`';
                $conds = array();
                foreach ($text_cols as $c) {
                    $conds[] = "`$c` LIKE %s";
                }
                $params = array_fill(0, count($text_cols), $like);
                $sql = $wpdb->prepare(
                    "SELECT $col_list FROM `$table` WHERE " . implode(' OR ', $conds) . " LIMIT %d, 500", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                    array_merge($params, array($offset))
                );
                $rows = $wpdb->get_results($sql, ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                if (empty($rows)) {
                    break;
                }
                foreach ($rows as $row) {
                    $sets = array();
                    foreach ($text_cols as $c) {
                        if (isset($row[$c]) && strpos($row[$c], $old_url) !== false) {
                            $new_val = AIOB_Replace::replace($row[$c], $old_url, $new_url);
                            if ($new_val !== $row[$c]) {
                                $sets[$c] = $new_val;
                            }
                        }
                    }
                    if (!empty($sets) && $pk && isset($row[$pk])) {
                        $wpdb->update($table, $sets, array($pk => $row[$pk]));
                    }
                }
                $offset += 500;
                if ($time_budget > 0 && (microtime(true) - $started) >= $time_budget) {
                    $state['table_idx'] = $ti;
                    $state['offset'] = $offset;
                    return array('pending' => true);
                }
            }
            $state['table_idx'] = $ti + 1;
            $state['offset'] = 0;
        }
        return true;
    }

    /**
     * All the forms a site URL can be stored in: plain http/https,
     * JSON-escaped (Elementor and other builders store links as
     * https:\/\/domain), and protocol-relative. Returns [search, replace]
     * pairs ordered so full URLs are replaced before bare //host forms.
     */
    public static function url_variant_pairs($old_url, $new_url) {
        $old_host = wp_parse_url($old_url, PHP_URL_HOST);
        $new_host = wp_parse_url($new_url, PHP_URL_HOST);
        if (!$old_host || !$new_host || $old_host === $new_host) {
            return $old_url === $new_url ? array() : array(array($old_url, $new_url));
        }
        $esc_old = str_replace('/', '\\/', $old_url);
        $esc_new = str_replace('/', '\\/', $new_url);
        return array(
            array($old_url, $new_url),
            array('http://' . $old_host, $new_url),
            array($esc_old, $esc_new),
            array(str_replace('/', '\\/', 'http://' . $old_host), $esc_new),
            array('\\/\\/' . $old_host, '\\/\\/' . $new_host),
            array('//' . $old_host, '//' . $new_host),
        );
    }

    /**
     * Repair data corrupted by pre-1.2.0 backups: wpdb placeholder tokens
     * ({64 hex chars}) sitting where '%' belongs. Scans every text column,
     * swaps tokens back to '%' (serialization-safe), chunked like
     * replace_urls_step. $state: table_idx, offset, fixed (count).
     *
     * @return bool|array true when done, array('pending'=>true) otherwise.
     */
    public static function repair_tokens_step(&$state, $time_budget = 0) {
        global $wpdb;
        $tables = self::get_tables();
        $started = microtime(true);
        $pattern = '/\{[0-9a-f]{64}\}/';

        for ($ti = $state['table_idx']; $ti < count($tables); $ti++) {
            $table = $tables[$ti];
            $offset = ($ti === $state['table_idx']) ? $state['offset'] : 0;

            $cols = $wpdb->get_results("SHOW COLUMNS FROM `$table`", ARRAY_A);
            $text_cols = array();
            foreach ((array) $cols as $c) {
                if (preg_match('/char|text|blob|enum|set/i', $c['Type'])) {
                    $text_cols[] = $c['Field'];
                }
            }
            if (empty($text_cols)) {
                continue;
            }
            $pk = null;
            $keys = $wpdb->get_results("SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'", ARRAY_A);
            if (!empty($keys)) {
                $pk = $keys[0]['Column_name'];
            }
            if (!$pk) {
                continue; // cannot target rows safely
            }

            while (true) {
                $select_cols = array_merge(array($pk), $text_cols);
                $col_list = '`' . implode('`,`', $select_cols) . '`';
                $conds = array();
                foreach ($text_cols as $c) {
                    $conds[] = "`$c` REGEXP " . "'\\\\{[0-9a-f]{64}\\\\}'";
                }
                $rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                    "SELECT $col_list FROM `$table` WHERE " . implode(' OR ', $conds) . " LIMIT $offset, 500", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A backup plugin must dump and restore raw database tables; identifiers come from the site's own schema, never from user input.
                    ARRAY_A
                );
                if (empty($rows)) {
                    break;
                }
                foreach ($rows as $row) {
                    $sets = array();
                    foreach ($text_cols as $c) {
                        if (isset($row[$c]) && is_string($row[$c]) && preg_match_all($pattern, $row[$c], $m)) {
                            $new_val = $row[$c];
                            foreach (array_unique($m[0]) as $token) {
                                $new_val = AIOB_Replace::replace($new_val, $token, '%');
                            }
                            if ($new_val !== $row[$c]) {
                                $sets[$c] = $new_val;
                            }
                        }
                    }
                    if (!empty($sets)) {
                        $wpdb->update($table, $sets, array($pk => $row[$pk]));
                        if (!$wpdb->last_error) {
                            $state['fixed'] = isset($state['fixed']) ? $state['fixed'] + 1 : 1;
                        }
                    }
                }
                $offset += 500;
                if ($time_budget > 0 && (microtime(true) - $started) >= $time_budget) {
                    $state['table_idx'] = $ti;
                    $state['offset'] = $offset;
                    return array('pending' => true);
                }
            }
            $state['table_idx'] = $ti + 1;
            $state['offset'] = 0;
        }
        return true;
    }
}
