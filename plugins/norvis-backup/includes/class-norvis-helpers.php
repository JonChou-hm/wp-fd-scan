<?php
/**
 * Norvis Backup — Helper utilities.
 *
 * @package NorvisBackup
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Norvis_Helpers {

    /**
     * Open a file safely for writing (mode cb = create/append binary).
     *
     * Note: WP_Filesystem does not support streaming large files.
     * Direct fopen/fwrite is required for memory-efficient backup operations.
     * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen
     * phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
     *
     * @param string $path File path.
     * @param string $mode File mode.
     * @return resource
     * @throws RuntimeException If file cannot be opened.
     */
    public static function fopen_safe( $path, $mode = 'cb' ) {
        $dir = dirname( $path );
        if ( ! file_exists( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $fh = @fopen( $path, $mode );
        if ( false === $fh ) {
            throw new RuntimeException( 'Cannot open file for writing: ' . esc_html( $path ) );
        }
        return $fh;
    }

    /**
     * Write data to a file handle safely.
     *
     * @param resource $fh   File handle.
     * @param string   $data Data to write.
     * @return int Bytes written.
     * @throws RuntimeException On write failure.
     */
    public static function fwrite_safe( $fh, $data ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        $bytes = @fwrite( $fh, $data );
        if ( false === $bytes ) {
            throw new RuntimeException( 'Backup file write error.' );
        }
        return $bytes;
    }

    /**
     * Generate a filename for a new backup.
     *
     * @param string $type  Backup type (full, database, files).
     * @param string $label Optional label.
     * @return string
     */
    public static function filename( $type, $label = '' ) {
        $slug = $label ? '-' . sanitize_file_name( $label ) : '';
        return 'norvis-' . $type . $slug . '-' . gmdate( 'Y-m-d_H-i-s' );
    }

    /**
     * Human-readable file size.
     *
     * @param int $bytes Bytes.
     * @return string
     */
    public static function size_format( $bytes ) {
        if ( $bytes >= 1073741824 ) return number_format( $bytes / 1073741824, 2 ) . ' GB';
        if ( $bytes >= 1048576    ) return number_format( $bytes / 1048576,    2 ) . ' MB';
        if ( $bytes >= 1024       ) return number_format( $bytes / 1024,       2 ) . ' KB';
        return $bytes . ' B';
    }

    /**
     * List all backup files sorted newest first.
     *
     * @return string[]
     */
    public static function list_backups() {
        $files = array_merge(
            glob( NORVIS_BACKUP_DIR . 'norvis-*.zip' ) ?: array(),
            glob( NORVIS_BACKUP_DIR . 'norvis-*.sql' ) ?: array()
        );
        usort( $files, function( $a, $b ) { return filemtime( $b ) - filemtime( $a ); } );
        return $files;
    }

    /**
     * Delete old backups exceeding retention limits.
     */
    public static function cleanup_old_backups() {
        $days   = (int) get_option( 'norvis_retention_days', 30 );
        $max    = (int) get_option( 'norvis_max_backups',    5  );
        $cutoff = time() - ( $days * DAY_IN_SECONDS );
        $files  = self::list_backups();

        foreach ( $files as $i => $file ) {
            if ( filemtime( $file ) < $cutoff || $i >= $max ) {
                wp_delete_file( $file );
            }
        }
    }

    /**
     * Directories always excluded from file backups.
     *
     * @return string[]
     */
    public static function default_excludes() {
        return array(
            NORVIS_BACKUP_DIR,
            NORVIS_STORAGE_DIR,
            // Derive wp-content path using plugin_dir_path() as recommended by WP.org
            // wp-content = dirname( dirname( plugin_dir_path( our_plugin ) ) )
            plugin_dir_path( NORVIS_FILE ) . '../../cache',
            plugin_dir_path( NORVIS_FILE ) . '../../upgrade',
            // Old locations - kept for migration compatibility
        );
    }

    /**
     * Check that backup directories are writable.
     *
     * @return true|WP_Error
     */
    public static function check_writable() {
        $dirs = array( NORVIS_BACKUP_DIR, NORVIS_STORAGE_DIR );
        foreach ( $dirs as $dir ) {
            if ( ! file_exists( $dir ) ) {
                wp_mkdir_p( $dir );
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
            if ( ! is_writable( $dir ) ) {
                return new WP_Error( 'not_writable', 'Directory not writable: ' . esc_html( $dir ) );
            }
        }
        return true;
    }

    /**
     * Extend PHP time and memory limits for backup/restore operations.
     *
     * IMPORTANT: This function is NEVER called on plugin load, init, or any global hook.
     * It is called ONLY inside: Norvis_DB::export(), Norvis_DB::import_chunked(),
     * Norvis_Files::export(), Norvis_Files::export_full(), Norvis_Restore::restore_chunked(),
     * Norvis_Scheduler::run() — i.e. only when a backup/restore operation is actively running.
     *
     * Without these limits, backups of large sites fail on hosts with default 30s timeouts.
     */

    /**
     * Append an entry to the activity log.
     *
     * @param string $type    Operation type.
     * @param string $status  success|error.
     * @param string $message Message.
     * @param int    $size    File size in bytes.
     */
    public static function log( $type, $status, $message, $size = 0 ) {
        $log = get_option( 'norvis_activity_log', array() );
        array_unshift( $log, array(
            'date'    => gmdate( 'Y-m-d H:i:s' ),
            'type'    => $type,
            'status'  => $status,
            'message' => $message,
            'size'    => $size,
        ) );
        update_option( 'norvis_activity_log', array_slice( $log, 0, 50 ) );
    }
}
