<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Norvis Backup — Sistema de Log Completo
 *
 * Archivo:  wp-content/norvis-backups/norvis-debug.log
 * Panel:    Norvis Backup → Log (últimas 200 entradas en wp_options)
 * Niveles:  DEBUG | INFO | WARN | ERROR
 * Rotación: automática al superar 2 MB
 */
class Norvis_Log {

    const FILE     = 'norvis-debug.log';
    const MAX_DISK = 2097152;  // 2 MB → rota
    const MAX_DB   = 200;      // entradas máx en wp_options

    private static $op_id  = null;   // ID único por operación
    private static $op_ctx = 'BOOT'; // contexto legible

    // ── Inicio / fin de operación ─────────────────────────────────────────────

    public static function begin( $context ) {
        self::$op_id  = substr( md5( uniqid( '', true ) ), 0, 8 );
        self::$op_ctx = strtoupper( $context );
        self::write( 'INFO', "══ INICIO {$context} ══ (op:" . self::$op_id . ')' );
        return self::$op_id;
    }

    public static function end( $context, $ok = true, $detail = '' ) {
        $status = $ok ? '✔ OK' : '✘ FALLO';
        self::write( $ok ? 'INFO' : 'ERROR', "══ FIN {$context} — {$status}" . ( $detail ? " | {$detail}" : '' ) . ' ══' );
        self::$op_id  = null;
        self::$op_ctx = '—';
    }

    // ── Niveles ───────────────────────────────────────────────────────────────

    public static function debug( $msg, $data = null ) { self::write( 'DEBUG', $msg, $data ); }
    public static function info(  $msg, $data = null ) { self::write( 'INFO',  $msg, $data ); }
    public static function warn(  $msg, $data = null ) { self::write( 'WARN',  $msg, $data ); }
    public static function error( $msg, $data = null ) { self::write( 'ERROR', $msg, $data ); }

    /** Captura una excepción con traza completa */
    public static function exception( $e, $context = '' ) {
        $msg = ( $context ? "[{$context}] " : '' )
             . get_class( $e ) . ': ' . $e->getMessage()
             . ' @ ' . $e->getFile() . ':' . $e->getLine();
        self::write( 'ERROR', $msg );
        // Primeras 5 líneas de traza
        $trace = array_slice( explode( "\n", $e->getTraceAsString() ), 0, 5 );
        foreach ( $trace as $line ) {
            if ( trim( $line ) ) self::write( 'ERROR', '  ' . $line );
        }
    }

    /** Captura el último error de PHP */
    public static function php_error( $context = '' ) {
        $e = error_get_last();
        if ( $e ) {
            self::write( 'ERROR', ( $context ? "[{$context}] " : '' )
                . "PHP {$e['type']}: {$e['message']} @ {$e['file']}:{$e['line']}" );
        }
    }

    // ── Escritura central ─────────────────────────────────────────────────────

    private static function write( $level, $msg, $data = null ) {
        $ts     = gmdate( 'Y-m-d H:i:s' );
        $op     = self::$op_id ? '[' . self::$op_id . ']' : '[--------]';
        $ctx    = '[' . str_pad( self::$op_ctx, 12 ) . ']';
        $lvl    = '[' . str_pad( $level, 5 ) . ']';
        $extra  = '';
        if ( $data !== null ) {
            $extra = ' | ' . ( is_string( $data ) ? $data : json_encode( $data, JSON_UNESCAPED_UNICODE ) );
        }
        $line = "{$ts} {$op} {$ctx} {$lvl} {$msg}{$extra}\n";

        // 1) Archivo en disco
        self::write_file( $line );

        // 2) Panel en DB (solo ERROR e INFO para no saturar)
        if ( in_array( $level, [ 'INFO', 'WARN', 'ERROR' ], true ) ) {
            self::write_db( $level, $msg . $extra );
        }
    }

    private static function write_file( $line ) {
        $path = NORVIS_BACKUP_DIR . self::FILE;

        // Rotar si supera límite
        if ( file_exists( $path ) && filesize( $path ) > self::MAX_DISK ) {
            global $wp_filesystem;
            if ( empty( $wp_filesystem ) ) {
                require_once get_home_path() . 'wp-admin/includes/file.php';
                WP_Filesystem();
            }
            $wp_filesystem->move( $path, $path . '.old', true );
        }

        @file_put_contents( $path, $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- streaming append with LOCK_EX, WP_Filesystem does not support this
    }

    private static function write_db( $level, $msg ) {
        $entries = get_option( 'norvis_log_entries', [] );
        array_unshift( $entries, [
            'ts'    => gmdate( 'Y-m-d H:i:s' ),
            'op'    => self::$op_id ?? '—',
            'ctx'   => self::$op_ctx,
            'level' => $level,
            'msg'   => mb_substr( $msg, 0, 300 ),
        ] );
        update_option( 'norvis_log_entries', array_slice( $entries, 0, self::MAX_DB ), false );
    }

    // ── Utilidades ────────────────────────────────────────────────────────────

    /** Devuelve las últimas $n entradas del panel */
    public static function get_entries( $n = 100 ) {
        return array_slice( get_option( 'norvis_log_entries', [] ), 0, $n );
    }

    /** Ruta al archivo de log */
    public static function file_path() {
        return NORVIS_BACKUP_DIR . self::FILE;
    }

    /** Tamaño legible del archivo de log */
    public static function file_size() {
        $p = self::file_path();
        return file_exists( $p ) ? Norvis_Helpers::size_format( filesize( $p ) ) : '0 B';
    }

    /** Borrar log */
    public static function clear() {
        wp_delete_file( self::file_path() );
        wp_delete_file( self::file_path() . '.old' );
        delete_option( 'norvis_log_entries' );
        delete_option( 'norvis_activity_log' );
    }

    /** Últimas N líneas del archivo de log (para tail) */
    public static function tail( $lines = 100 ) {
        $path = self::file_path();
        if ( ! file_exists( $path ) ) return '';

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $fh   = fopen( $path, 'rb' );
        $size = filesize( $path );
        if ( $size === 0 ) { fclose( $fh ); return ''; } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle

        $chunk  = min( $size, 65536 ); // read last 64 KB
        fseek( $fh, -$chunk, SEEK_END );
        $data   = fread( $fh, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- streaming
        fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming handle

        $all  = explode( "\n", $data );
        $tail = array_slice( array_filter( $all ), -$lines );
        return implode( "\n", $tail );
    }
}
