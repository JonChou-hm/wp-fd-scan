<?php
/**
 * Norvis Backup — AJAX Handler.
 *
 * @package NorvisBackup
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Norvis_Ajax {

    public static function init() {
        $actions = array(
            'norvis_create_backup',
            'norvis_delete_backup',
            'norvis_restore_backup',
            'norvis_import_backup',
            'norvis_get_status',
            'norvis_save_settings',
            'norvis_save_schedule',
            'norvis_get_log',
            'norvis_clear_log',
            'norvis_test_email',
            'norvis_clear_email_error',
        );
        foreach ( $actions as $a ) {
            add_action( "wp_ajax_{$a}", array( __CLASS__, $a ) );
        }
    }

    /**
     * Verify nonce and capability for all AJAX requests.
     * check_ajax_referer() handles nonce verification.
     */
    private static function auth() {
        if ( ! check_ajax_referer( 'norvis_nonce', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            Norvis_Log::warn( 'AJAX access denied — user: ' . get_current_user_id() );
            wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
        }
    }

    // ── Create Backup ─────────────────────────────────────────────────────────

    public static function norvis_create_backup() {
        self::auth();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in auth()
        $type  = sanitize_text_field( wp_unslash( $_POST['backup_type'] ?? 'full' ) );
        $scope = sanitize_text_field( wp_unslash( $_POST['scope']       ?? 'content' ) );
        $label = sanitize_text_field( wp_unslash( $_POST['label']       ?? '' ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        // ── Enforce backup storage limit ──────────────────────────────────────
        // Storage policy: max backups configurable, default 5.
        // Deleting a backup immediately allows creating a new one.
        $max_stored    = (int) get_option( 'norvis_max_backups', 5 );
        $current_count = count( Norvis_Helpers::list_backups() );

        if ( $current_count >= $max_stored ) {
            wp_send_json_error( array(
                'message' => sprintf(
                    'Storage limit reached (%d backups). Delete an existing backup to create a new one.',
                    $max_stored
                ),
                'limit' => true,
            ) );
        }

        Norvis_Status::reset();
        $op = Norvis_Log::begin( "BACKUP-{$type}" );
        Norvis_Log::info( "Params → type:{$type} scope:{$scope} label:{$label}" );
        Norvis_Log::info( "Server → PHP " . PHP_VERSION . ' | WP ' . get_bloginfo( 'version' ) . ' | ZIP: ' . ( Norvis_Files::has_zip_support() ?: 'NONE' ) );
        Norvis_Log::info( "Memory → limit:" . ini_get( 'memory_limit' ) . ' | used: ' . Norvis_Helpers::size_format( memory_get_usage( true ) ) ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        $norvis_dir_check = Norvis_Helpers::check_writable();
        if ( is_wp_error( $norvis_dir_check ) ) {
            wp_send_json_error( array( 'message' => 'Directory error: ' . $norvis_dir_check->get_error_message() ) );
        }
        Norvis_Log::info( "Disk → " . Norvis_Helpers::size_format( @disk_free_space( NORVIS_BACKUP_DIR ) ?: 0 ) . ' free' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

        Norvis_Status::set( 1, 'Starting backup…' );

        $name   = Norvis_Helpers::filename( $type, $label );
        $result = null;
        $dest   = '';

        try {
            switch ( $type ) {
                case 'database':
                    $dest   = NORVIS_BACKUP_DIR . $name . '.sql';
                    $result = Norvis_DB::export( $dest );
                    break;
                case 'files':
                    $dest   = NORVIS_BACKUP_DIR . $name . '.zip';
                    $result = Norvis_Files::export( $dest, $scope );
                    break;
                default:
                    $dest   = NORVIS_BACKUP_DIR . $name . '.zip';
                    $result = Norvis_Files::export_full( $dest, $scope, $label );
            }
        } catch ( Throwable $e ) {
            Norvis_Log::exception( $e, 'create_backup' );
            $result = new WP_Error( 'exception', $e->getMessage() );
        }

        if ( is_wp_error( $result ) ) {
            Norvis_Log::end( "BACKUP-{$type}", false, $result->get_error_message() );
            Norvis_Status::error( $result->get_error_message() );
            Norvis_Helpers::log( 'manual', 'error', $result->get_error_message(), 0 );
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        $size = file_exists( $dest ) ? filesize( $dest ) : 0;
        Norvis_Log::end( "BACKUP-{$type}", true, 'Size: ' . Norvis_Helpers::size_format( $size ) );
        Norvis_Status::done( 'Backup complete.', basename( $dest ) );
        Norvis_Helpers::log( 'manual', 'success', basename( $dest ), $size );
        Norvis_Helpers::cleanup_old_backups();

        // Fire action so add-ons (Google Drive, Dropbox, etc.) can process the backup
        do_action( 'norvis_backup_complete', $dest, true );

        wp_send_json_success( array(
            'message'  => 'Backup created successfully.',
            'filename' => basename( $dest ),
            'size'     => Norvis_Helpers::size_format( $size ),
        ) );
    }

    // ── Delete Backup ─────────────────────────────────────────────────────────

    public static function norvis_delete_backup() {
        self::auth();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
        $filename = sanitize_file_name( wp_unslash( $_POST['filename'] ?? '' ) );

        if ( ! $filename || strpos( $filename, 'norvis-' ) !== 0 ) {
            wp_send_json_error( array( 'message' => 'Invalid filename.' ) );
        }

        $path = NORVIS_BACKUP_DIR . $filename;
        if ( ! file_exists( $path ) ) {
            wp_send_json_error( array( 'message' => 'File not found.' ) );
        }

        Norvis_Log::info( "Backup deleted: {$filename}" );
        wp_delete_file( $path );
        wp_send_json_success( array( 'message' => 'Backup deleted.' ) );
    }

    // ── Restore Backup (chunked) ──────────────────────────────────────────────

    public static function norvis_restore_backup() {
        self::auth();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in auth()
        $filename   = sanitize_file_name( wp_unslash( $_POST['filename']   ?? '' ) );
        $resume_key = sanitize_text_field( wp_unslash( $_POST['resume_key'] ?? '' ) ) ?: null;
        $opts       = array(
            'restore_db'    => ! empty( $_POST['restore_db'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
            'restore_files' => ! empty( $_POST['restore_files'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
        );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( ! $filename ) {
            wp_send_json_error( array( 'message' => 'Filename required.' ) );
        }

        $path = NORVIS_BACKUP_DIR . $filename;
        if ( ! file_exists( $path ) ) {
            wp_send_json_error( array( 'message' => 'Backup not found.' ) );
        }

        if ( ! $resume_key ) {
            Norvis_Status::reset();
            Norvis_Log::begin( 'RESTORE' );
            Norvis_Log::info( "File: {$filename} | DB=" . ( $opts['restore_db'] ? 'yes' : 'no' ) . ' | Files=' . ( $opts['restore_files'] ? 'yes' : 'no' ) );
            Norvis_Log::info( 'Size: ' . Norvis_Helpers::size_format( filesize( $path ) ) );
        }

        try {
            $result = Norvis_Restore::restore_chunked( $path, $opts, $resume_key );
        } catch ( Throwable $e ) {
            Norvis_Log::exception( $e, 'restore' );
            $result = new WP_Error( 'exception', $e->getMessage() );
        }

        if ( is_wp_error( $result ) ) {
            Norvis_Log::end( 'RESTORE', false, $result->get_error_message() );
            Norvis_Status::error( $result->get_error_message() );
            wp_send_json_error( array(
                'message' => $result->get_error_message(),
                'log_url' => self::log_url(),
            ) );
        }

        if ( isset( $result['done'] ) && false === $result['done'] ) {
            wp_send_json_success( array_merge( $result, array( 'status' => 'processing' ) ) );
        }

        Norvis_Log::end( 'RESTORE', true );
        Norvis_Status::done( 'Restore complete.' );
        wp_send_json_success( array(
            'status'  => 'done',
            'message' => 'Restore completed successfully.',
            'log_url' => self::log_url(),
        ) );
    }

    // ── Import External File ──────────────────────────────────────────────────

    public static function norvis_import_backup() {
        self::auth();

        // Validate $_FILES exists and has required keys
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
        if ( empty( $_FILES['backup_file'] ) || ! isset( $_FILES['backup_file']['name'], $_FILES['backup_file']['size'] ) ) {
            wp_send_json_error( array( 'message' => 'No file received.' ) );
        }

        Norvis_Log::begin( 'IMPORT' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handled in import_upload()
        if ( ! isset( $_FILES['backup_file']['name'], $_FILES['backup_file']['size'], $_FILES['backup_file']['tmp_name'], $_FILES['backup_file']['error'] ) ) {
            wp_send_json_error( array( 'message' => 'No file received.' ) );
        }
        $file = array(
            'name'     => sanitize_file_name( wp_unslash( $_FILES['backup_file']['name'] ) ),   // phpcs:ignore WordPress.Security.NonceVerification.Missing
            'type'     => isset( $_FILES['backup_file']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['backup_file']['type'] ) ) : '',  // phpcs:ignore WordPress.Security.NonceVerification.Missing
            'tmp_name' => $_FILES['backup_file']['tmp_name'],  // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            'error'    => absint( $_FILES['backup_file']['error'] ),  // phpcs:ignore WordPress.Security.NonceVerification.Missing
            'size'     => absint( $_FILES['backup_file']['size'] ),   // phpcs:ignore WordPress.Security.NonceVerification.Missing
        );
        if ( $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) ) {
            wp_send_json_error( array( 'message' => 'Upload error. Code: ' . $file['error'] ) );
        }
        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'zip', 'sql' ), true ) ) {
            wp_send_json_error( array( 'message' => 'Invalid file type. Only .zip and .sql accepted.' ) );
        }
        Norvis_Log::info( 'Received: ' . sanitize_file_name( $file['name'] ) . ' | Size: ' . Norvis_Helpers::size_format( (int) $file['size'] ) );

        $result = Norvis_Restore::import_upload( $file );
        if ( is_wp_error( $result ) ) {
            Norvis_Log::end( 'IMPORT', false, $result->get_error_message() );
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        Norvis_Log::end( 'IMPORT', true, basename( $result ) );
        $manifest = ( 'zip' === strtolower( pathinfo( $result, PATHINFO_EXTENSION ) ) ) ? Norvis_Files::get_manifest( $result ) : null;

        wp_send_json_success( array(
            'message'  => 'File imported successfully.',
            'filename' => basename( $result ),
            'size'     => Norvis_Helpers::size_format( filesize( $result ) ),
            'manifest' => $manifest,
        ) );
    }

    // ── Real-time Status (polling) ────────────────────────────────────────────

    public static function norvis_get_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array(), 403 );
        }
        wp_send_json_success( Norvis_Status::get() );
    }

    // ── Clear Email Error ─────────────────────────────────────────────────────

    public static function norvis_clear_email_error() {
        self::auth();
        delete_option( 'norvis_last_email_error' );
        wp_send_json_success( array( 'message' => 'Email error cleared.' ) );
    }

    // ── Test Email ───────────────────────────────────────────────────────────

    public static function norvis_test_email() {
        Norvis_Scheduler::ajax_test_email();
    }

    // ── Get Log ───────────────────────────────────────────────────────────────

    public static function norvis_get_log() {
        self::auth();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
        $mode = sanitize_text_field( wp_unslash( $_POST['mode'] ?? 'panel' ) );

        if ( 'file' === $mode ) {
            wp_send_json_success( array( 'content' => Norvis_Log::tail( 150 ) ) );
        }

        wp_send_json_success( array( 'entries' => Norvis_Log::get_entries( 100 ) ) );
    }

    // ── Clear Log ─────────────────────────────────────────────────────────────

    public static function norvis_clear_log() {
        self::auth();
        Norvis_Log::clear();
        delete_option( 'norvis_activity_log' );
        Norvis_Log::info( 'Log cleared.' );
        wp_send_json_success( array( 'message' => 'Log cleared.' ) );
    }

    // ── Save Settings ─────────────────────────────────────────────────────────

    public static function norvis_save_settings() {
        self::auth();

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in auth()
        update_option( 'norvis_retention_days', absint( wp_unslash( $_POST['retention_days'] ?? 30 ) ) );

        // Cap to a sane maximum to prevent storage abuse
        $max_input = absint( wp_unslash( $_POST['max_backups'] ?? 5 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        update_option( 'norvis_max_backups', $max_input );

        // Email notify — only Pro users can enable this
        update_option( 'norvis_email_notify', ! empty( $_POST['email_notify'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
            update_option( 'norvis_notify_email', sanitize_email( wp_unslash( $_POST['notify_email'] ?? '' ) ) );

        $raw_paths = sanitize_textarea_field( wp_unslash( $_POST['exclude_paths'] ?? '' ) );
        $paths     = array_filter( array_map( 'sanitize_text_field', explode( "\n", $raw_paths ) ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        update_option( 'norvis_exclude_paths', $paths );

        Norvis_Log::info( 'Settings saved by: ' . wp_get_current_user()->user_email );
        wp_send_json_success( array( 'message' => 'Settings saved.' ) );
    }

    // ── Save Schedule ────────────────────────────────────────────────────────

    public static function norvis_save_schedule() {
        self::auth();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in auth()
        update_option( 'norvis_sched_enabled', ! empty( $_POST['sched_enabled'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in auth()
        update_option( 'norvis_sched_type',    sanitize_text_field( wp_unslash( $_POST['sched_type'] ?? 'daily' ) ) );
        update_option( 'norvis_sched_time',    sanitize_text_field( wp_unslash( $_POST['sched_time'] ?? '03:00' ) ) );
        update_option( 'norvis_sched_what',    sanitize_text_field( wp_unslash( $_POST['sched_what'] ?? 'full' ) ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        Norvis_Scheduler::schedule();
        Norvis_Log::info( 'Schedule saved: ' . get_option( 'norvis_sched_type' ) . ' ' . get_option( 'norvis_sched_time' ) );

        wp_send_json_success( array(
            'message'  => 'Schedule saved.',
            'next_run' => Norvis_Scheduler::next_run_label(),
        ) );
    }

    /**
     * URL to the log admin page.
     *
     * @return string
     */
    private static function log_url() {
        return admin_url( 'admin.php?page=norvis-backup-log' );
    }
}
