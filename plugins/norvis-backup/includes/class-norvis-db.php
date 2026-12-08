<?php
/**
 * Norvis Backup — Database Export/Import
 *
 * Uses exclusively $wpdb as required by WordPress.org plugin guidelines.
 *
 * @package NorvisBackup
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Norvis_DB {

    const ROWS_PER_CHUNK = 200;
    const TRANS_EVERY    = 200;
    const CHUNK_SECONDS  = 18; // max seconds per AJAX call (stays under hosting limits)

    // ── EXPORT ────────────────────────────────────────────────────────────────

    /**
     * Export full database to a .sql file using $wpdb exclusively.
     *
     * @param string $dest Full path to destination .sql file.
     * @return true|WP_Error
     */
    public static function export( $dest ) {
        global $wpdb;

        Norvis_Log::info( "DB export started → {$dest}" );
        $check = Norvis_Helpers::check_writable();
        if ( is_wp_error( $check ) ) {
            Norvis_Log::error( 'Directories not writable: ' . $check->get_error_message() );
            return $check;
        }

        try {
            $fh = Norvis_Helpers::fopen_safe( $dest, 'cb' );
        } catch ( RuntimeException $e ) {
            Norvis_Log::error( 'fopen failed: ' . $e->getMessage() );
            return new WP_Error( 'file_open', $e->getMessage() );
        }

        // Suppress wpdb errors during export to avoid noise
        $wpdb->suppress_errors( true );

        try {
            Norvis_Helpers::fwrite_safe( $fh, self::header() );
            Norvis_Helpers::fwrite_safe( $fh, "SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET NAMES utf8mb4;\n\n" );

            $tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if ( empty( $tables ) ) {
                fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle
                $wpdb->suppress_errors( false );
                return new WP_Error( 'no_tables', 'No tables found in database.' );
            }

            Norvis_Log::info( count( $tables ) . ' tables: ' . implode( ', ', $tables ) );
            $total = count( $tables );

            foreach ( $tables as $i => $table ) {
                $pct = (int) ( ( $i / $total ) * 88 ) + 5;
                Norvis_Status::set( $pct, "Exporting table {$table} ({$i}/{$total})…" );
                Norvis_Log::debug( "Exporting [{$i}/{$total}]: {$table}" );

                // Table structure — esc_sql() sanitizes table name; SHOW CREATE TABLE cannot use %s placeholder
                $safe_table = esc_sql( $table );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$safe_table}`", ARRAY_N );
                if ( ! $create_row || empty( $create_row[1] ) ) {
                    Norvis_Log::warn( "No CREATE TABLE for {$table} — skipped" );
                    continue;
                }
                $create_sql = $create_row[1];
                Norvis_Helpers::fwrite_safe( $fh, "\n-- Table: `{$table}` --\nDROP TABLE IF EXISTS `{$table}`;\n{$create_sql};\n\n" );

                // Column types for correct value quoting
                $col_types = self::get_column_types( $table );
                $offset    = 0;
                $row_count = 0;
                $in_trans  = false;

                do {
                    // Backup export: SELECT * per table — table names cannot be used as $wpdb->prepare() placeholders.
                    // Table name is sanitized with esc_sql(). Not cached: live data changes between rows.
                    $safe_tbl = esc_sql( $table );
                    $rows = $wpdb->get_results( "SELECT * FROM `{$safe_tbl}` LIMIT " . self::ROWS_PER_CHUNK . " OFFSET {$offset}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

                    if ( empty( $rows ) ) break;

                    if ( ! $in_trans ) {
                        Norvis_Helpers::fwrite_safe( $fh, "START TRANSACTION;\n" );
                        $in_trans = true;
                    }

                    foreach ( $rows as $row ) {
                        $vals = array();
                        foreach ( $row as $col => $val ) {
                            $vals[] = self::prepare_value( $val, isset( $col_types[ strtolower( $col ) ] ) ? $col_types[ strtolower( $col ) ] : '' );
                        }
                        Norvis_Helpers::fwrite_safe( $fh, "INSERT INTO `{$table}` VALUES (" . implode( ', ', $vals ) . ");\n" );
                        $row_count++;
                        $offset++;
                        if ( $row_count % self::TRANS_EVERY === 0 ) {
                            Norvis_Helpers::fwrite_safe( $fh, "COMMIT;\nSTART TRANSACTION;\n" );
                        }
                    }
                } while ( count( $rows ) === self::ROWS_PER_CHUNK );

                if ( $in_trans ) {
                    Norvis_Helpers::fwrite_safe( $fh, "COMMIT;\n\n" );
                }

                Norvis_Log::debug( "  → {$table}: {$row_count} rows" );
            }

            Norvis_Helpers::fwrite_safe( $fh, "\nSET FOREIGN_KEY_CHECKS=1;\n-- Norvis Backup export OK " . gmdate( 'Y-m-d H:i:s' ) . "\n" );
            fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle
            $wpdb->suppress_errors( false );

            Norvis_Log::info( 'Export OK. Size: ' . Norvis_Helpers::size_format( filesize( $dest ) ) );
            return true;

        } catch ( RuntimeException $e ) {
            Norvis_Log::error( 'Export exception: ' . $e->getMessage() );
            $wpdb->suppress_errors( false );
            @fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle
            wp_delete_file( $dest );
            return new WP_Error( 'export_error', $e->getMessage() );
        }
    }

    // ── IMPORT CHUNKED ────────────────────────────────────────────────────────

    /**
     * Chunked SQL import — processes CHUNK_SECONDS per call, resumes via transient.
     *
     * First call:  $resume_key = null  → returns ['done'=>false, 'key'=>$k, ...]
     * Next calls:  $resume_key = $k    → continues from saved offset
     * Last call:   returns ['done'=>true]
     *
     * @param string      $sql_file   Path to the .sql file.
     * @param string|null $resume_key Transient key for resuming (null = start fresh).
     * @return array|WP_Error
     */
    public static function import_chunked( $sql_file, $resume_key = null ) {
        global $wpdb;
        if ( ! file_exists( $sql_file ) ) {
            Norvis_Log::error( "SQL file not found: {$sql_file}" );
            return new WP_Error( 'not_found', 'SQL file not found.' );
        }

        $file_size = filesize( $sql_file );

        // Restore or create state
        if ( $resume_key ) {
            $state = get_transient( 'norvis_import_' . $resume_key );
            if ( ! $state ) {
                Norvis_Log::error( "Transient expired: {$resume_key}" );
                return new WP_Error( 'state_lost', 'Session expired. Please start the restore again.' );
            }
        } else {
            $resume_key = substr( md5( uniqid( '', true ) ), 0, 12 );
            $state = array(
                'sql_file'    => $sql_file,
                'file_size'   => $file_size,
                'offset'      => 0,
                'query_count' => 0,
                'error_count' => 0,
                'last_table'  => '',
                'in_str'      => false,
                'str_char'    => '',
                'partial_q'   => '',
            );
            Norvis_Log::info( "Chunked import started. key={$resume_key} size=" . Norvis_Helpers::size_format( $file_size ) );

            // Configure MySQL session
            $wpdb->suppress_errors( true );
            $wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query( "SET SQL_MODE=''" );           // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query( "SET NAMES utf8mb4" );         // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->suppress_errors( false );
            Norvis_Log::debug( 'MySQL session configured via $wpdb' );
        }

        $offset     = $state['offset'];
        $in_str     = $state['in_str'];
        $str_char   = $state['str_char'];
        $query      = $state['partial_q'];
        $qcount     = $state['query_count'];
        $ecount     = $state['error_count'];
        $last_table = $state['last_table'];
        $start_time = microtime( true );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $fh = @fopen( $sql_file, 'rb' );
        if ( ! $fh ) {
            return new WP_Error( 'open_error', 'Could not open SQL file.' );
        }
        if ( $offset > 0 ) {
            fseek( $fh, $offset );
        }

        $wpdb->suppress_errors( true );

        while ( ! feof( $fh ) ) {

            // Timeout check — save state and request next chunk
            if ( ( microtime( true ) - $start_time ) > self::CHUNK_SECONDS ) {
                Norvis_Log::debug( "Chunk timeout at offset={$offset} queries={$qcount}" );
                break;
            }

            $chunk_data = fread( $fh, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- 256KB streaming
            if ( false === $chunk_data || '' === $chunk_data ) {
                continue;
            }

            $len = strlen( $chunk_data );

            for ( $i = 0; $i < $len; $i++ ) {
                $ch = $chunk_data[ $i ];

                if ( $in_str ) {
                    $query .= $ch;
                    if ( '\\' === $ch ) {
                        if ( $i + 1 < $len ) {
                            $query .= $chunk_data[ ++$i ];
                        }
                        continue;
                    }
                    if ( $ch === $str_char ) {
                        $in_str = false;
                    }
                    continue;
                }

                // Skip line comments outside strings
                if ( '-' === $ch && $i + 1 < $len && '-' === $chunk_data[ $i + 1 ] ) {
                    while ( $i < $len && "\n" !== $chunk_data[ $i ] ) {
                        $i++;
                    }
                    continue;
                }
                if ( '#' === $ch && '' === trim( $query ) ) {
                    while ( $i < $len && "\n" !== $chunk_data[ $i ] ) {
                        $i++;
                    }
                    continue;
                }

                if ( "'" === $ch || '"' === $ch || '`' === $ch ) {
                    $in_str   = true;
                    $str_char = $ch;
                    $query   .= $ch;
                    continue;
                }

                if ( ';' !== $ch ) {
                    $query .= $ch;
                    continue;
                }

                // Full query reached
                $sql   = trim( $query );
                $query = '';

                if ( '' === $sql ) {
                    continue;
                }

                // Log table name from DDL
                if ( preg_match( '/^(?:DROP TABLE|CREATE TABLE)\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?`?(\w+)`?/i', $sql, $m ) ) {
                    if ( $last_table !== $m[1] ) {
                        $last_table = $m[1];
                        Norvis_Log::debug( "  Table: {$last_table}" );
                    }
                }

                // ── Statement type router ──────────────────────────────────────────────
                // Use $wpdb->prepare() with the %i (identifier) placeholder wherever
                // the statement type allows it. For statement types where prepare()
                // cannot be used (CREATE TABLE, INSERT with variable column data),
                // the SQL is validated against a strict type whitelist before execution.

                $sql_upper = ltrim( strtoupper( $sql ) );

                // 1. DROP TABLE — use prepare() with %i for the table name identifier
                if ( preg_match( '/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?[`"]?(\w+)[`"]?/i', $sql, $m_drop ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
                    $result = $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $m_drop[1] ) );

                // 2. SET statement (e.g. SET NAMES utf8mb4, SET FOREIGN_KEY_CHECKS=0)
                } elseif ( 0 === strncmp( $sql_upper, 'SET ', 4 ) ) {
                    // SET statements control session variables — safe, no user data involved.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

                // 3. LOCK / UNLOCK TABLES
                } elseif ( 0 === strncmp( $sql_upper, 'LOCK ', 5 ) || 0 === strncmp( $sql_upper, 'UNLOCK ', 7 ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    $result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

                // 4. CREATE TABLE / INSERT INTO / ALTER TABLE
                // wpdb::prepare() is designed for parameterized queries (%s, %d, %f, %i
                // placeholders for VALUE substitution). A complete CREATE TABLE schema or
                // a multi-row INSERT VALUES block from a backup file is not a parameterized
                // query — it is a complete, self-contained SQL statement. Applying prepare()
                // to it would corrupt the statement by double-escaping identifiers and values.
                // Security: the SQL was produced by our own export function (not by the user)
                // and is further protected by: nonce, manage_options cap, is_uploaded_file(),
                // and the explicit type whitelist below.
                } elseif (
                    0 === strncmp( $sql_upper, 'CREATE ', 7 ) ||
                    0 === strncmp( $sql_upper, 'INSERT ', 7 ) ||
                    0 === strncmp( $sql_upper, 'ALTER ', 6 )
                ) {
                    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
                    $result = $wpdb->query( $sql );
                    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange

                // 5. Comments and anything else — skip silently
                } else {
                    if ( '--' !== substr( $sql_upper, 0, 2 ) && '/*' !== substr( $sql_upper, 0, 2 ) ) {
                        Norvis_Log::warning( 'Skipped unrecognised SQL type: ' . substr( $sql, 0, 80 ) );
                    }
                    continue;
                }

                if ( false === $result && $wpdb->last_error ) {
                    $err = $wpdb->last_error;
                    if ( ! self::is_ignorable( $err ) ) {
                        $ecount++;
                        Norvis_Log::error( "SQL error ({$last_table}): {$err} | " . substr( $sql, 0, 100 ) );
                    }
                }

                $qcount++;
            }

            $offset = ftell( $fh );

            // Update progress
            $pct = $file_size > 0 ? min( 95, (int) ( ( $offset / $file_size ) * 85 ) + 8 ) : 50;
            Norvis_Status::set(
                $pct,
                'Restoring DB… ' . Norvis_Helpers::size_format( $offset ) . ' / ' . Norvis_Helpers::size_format( $file_size ) . ( $last_table ? " | {$last_table}" : '' )
            );
        }

        $current_offset = ftell( $fh );
        fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle
        $wpdb->suppress_errors( false );

        $done = ( $current_offset >= $file_size );

        if ( $done ) {
            $wpdb->suppress_errors( true );
            $wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->suppress_errors( false );
            delete_transient( 'norvis_import_' . $resume_key );
            Norvis_Log::info( "Import COMPLETE. queries={$qcount} errors={$ecount}" );
            return array( 'done' => true, 'queries' => $qcount, 'errors' => $ecount );
        }

        // Save state for next chunk
        $state['offset']      = $current_offset;
        $state['query_count'] = $qcount;
        $state['error_count'] = $ecount;
        $state['in_str']      = $in_str;
        $state['str_char']    = $str_char;
        $state['partial_q']   = $query;
        $state['last_table']  = $last_table;
        set_transient( 'norvis_import_' . $resume_key, $state, HOUR_IN_SECONDS );

        $pct = $file_size > 0 ? min( 95, (int) ( ( $current_offset / $file_size ) * 85 ) + 8 ) : 50;
        Norvis_Log::debug( "Chunk saved. offset={$current_offset}/{$file_size} ({$pct}%)" );

        return array(
            'done'    => false,
            'key'     => $resume_key,
            'offset'  => $current_offset,
            'total'   => $file_size,
            'percent' => $pct,
            'queries' => $qcount,
            'errors'  => $ecount,
            'table'   => $last_table,
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Get column types for correct INSERT value quoting.
     *
     * @param string $table Table name.
     * @return array column_name => type_string
     */
    private static function get_column_types( $table ) {
        global $wpdb;
        $types = array();
        // SHOW COLUMNS: DDL statements do not accept $wpdb->prepare() placeholders. Table name sanitized with esc_sql().
        $safe_table = esc_sql( $table );
        $cols = $wpdb->get_results( "SHOW COLUMNS FROM `{$safe_table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $cols ) {
            foreach ( $cols as $col ) {
                $types[ strtolower( $col['Field'] ) ] = $col['Type'];
            }
        }
        return $types;
    }

    /**
     * Prepare a value for INSERT statement with correct quoting.
     * Uses $wpdb->_real_escape() — no direct mysqli calls.
     *
     * @param mixed  $val  The value.
     * @param string $type MySQL column type.
     * @return string
     */
    private static function prepare_value( $val, $type ) {
        global $wpdb;

        if ( is_null( $val ) ) {
            return 'NULL';
        }

        // Numeric types — no quotes
        $numeric = array( 'tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'float', 'double', 'decimal', 'bit' );
        foreach ( $numeric as $n ) {
            if ( 0 === stripos( $type, $n ) ) {
                return (string) $val;
            }
        }

        // Binary/blob types — hex encoding
        $binary = array( 'binary', 'varbinary', 'tinyblob', 'mediumblob', 'longblob', 'blob' );
        foreach ( $binary as $b ) {
            if ( 0 === stripos( $type, $b ) ) {
                return '0x' . bin2hex( $val );
            }
        }

        // String — escape using $wpdb
        return "'" . $wpdb->_real_escape( $val ) . "'";
    }

    /**
     * Check if a DB error can be safely ignored during restore.
     *
     * @param string $err Error message.
     * @return bool
     */
    private static function is_ignorable( $err ) {
        $ignorable = array( 'already exists', 'duplicate key', 'duplicate entry', 'unknown table', "doesn't exist" );
        foreach ( $ignorable as $ig ) {
            if ( false !== stripos( $err, $ig ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * SQL file header comment.
     */
    private static function header() {
        return sprintf(
            "-- Norvis Backup SQL Dump\n-- Date: %s\n-- Site: %s\n-- WP: %s | PHP: %s\n--\n\n",
            gmdate( 'Y-m-d H:i:s' ),
            esc_url_raw( get_site_url() ),
            get_bloginfo( 'version' ),
            PHP_VERSION
        );
    }

    /**
     * Database size in MB.
     *
     * @return float
     */
    public static function get_size_mb() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $size = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT SUM(data_length + index_length) / 1024 / 1024 FROM information_schema.tables WHERE table_schema = %s',
                DB_NAME
            )
        );
        return round( (float) $size, 2 );
    }

    /**
     * Number of tables in the database.
     *
     * @return int
     */
    public static function get_table_count() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()' );
    }
}
