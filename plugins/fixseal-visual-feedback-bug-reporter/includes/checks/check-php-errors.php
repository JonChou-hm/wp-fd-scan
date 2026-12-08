<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FixSeal_Check_PHP_Errors {

    public $id = 'php_errors';

    public function run() {
        $log_path = $this->find_error_log();

        if ( ! $log_path ) {
            return [
                'check'    => $this->id,
                'status'   => 'skip',
                'score'    => 100,
                'message'  => 'PHP error log not configured — add define(\'WP_DEBUG_LOG\', true) to wp-config.php to enable it',
                'detail'   => [ 'hint' => 'Set WP_DEBUG=true and WP_DEBUG_LOG=true in wp-config.php, or configure error_log in php.ini/php.ini-local.' ],
                'fixed_at' => null,
            ];
        }

        if ( ! is_readable( $log_path ) ) {
            return [
                'check'    => $this->id,
                'status'   => 'skip',
                'score'    => 100,
                'message'  => 'PHP error log exists but is not readable by the web server (check file permissions)',
                'detail'   => [ 'log_path' => basename( $log_path ) ],
                'fixed_at' => null,
            ];
        }

        $lines  = $this->read_tail( $log_path, 500 );
        $cutoff = time() - DAY_IN_SECONDS;
        $fatals  = [];
        $sources = [];

        foreach ( $lines as $line ) {
            if ( ! preg_match( '/Fatal error|Parse error|Uncaught Error/i', $line ) ) {
                continue;
            }

            // Parse timestamp from log line: [dd-Mon-YYYY HH:MM:SS UTC]
            if ( preg_match( '/\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2}[^\]]*)\]/', $line, $m ) ) {
                $ts = strtotime( $m[1] );
                if ( $ts !== false && $ts < $cutoff ) {
                    continue;
                }
            }

            // Extract filename (strip full server path for privacy)
            if ( preg_match( '/in (?:\/[^\/]+)*\/(\w+\.php)/', $line, $fm ) ) {
                $sources[ $fm[1] ] = true;
            }

            // Sanitize: strip paths, limit length
            $clean    = preg_replace( '/\s+in\s+\/[^\s]+/', '', $line );
            $clean    = preg_replace( '/Stack trace:.+$/s', '', $clean );
            $fatals[] = trim( substr( $clean, 0, 200 ) );
        }

        $count       = count( $fatals );
        $source_count = count( $sources );

        if ( $count === 0 ) {
            $status = 'ok';       $score = 100;
            $msg    = 'No PHP fatal errors in the last 24 hours';
        } elseif ( $count >= 4 || $source_count > 1 ) {
            $status = 'critical'; $score = 10;
            $msg    = "{$count} fatal PHP errors from {$source_count} source(s) in the last 24h";
        } else {
            $status = 'warning';  $score = 50;
            $msg    = "{$count} fatal PHP error(s) detected in the last 24h";
        }

        return [
            'check'    => $this->id,
            'status'   => $status,
            'score'    => $score,
            'message'  => $msg,
            'detail'   => [
                'count'   => $count,
                'sources' => array_keys( $sources ),
                'samples' => array_slice( $fatals, 0, 3 ),
            ],
            'fixed_at' => null,
        ];
    }

    private function find_error_log() {
        // 1. WP_DEBUG_LOG constant — may be a path or just true (→ wp-content/debug.log)
        if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            $wp_log = ( is_string( WP_DEBUG_LOG ) && WP_DEBUG_LOG !== '1' )
                ? WP_DEBUG_LOG
                : WP_CONTENT_DIR . '/debug.log';
            if ( file_exists( $wp_log ) ) {
                return $wp_log;
            }
        }

        // 2. php.ini error_log directive
        $ini_log = ini_get( 'error_log' );
        if ( $ini_log && file_exists( $ini_log ) ) {
            return $ini_log;
        }

        // 3. Common fallback locations
        $candidates = [
            WP_CONTENT_DIR . '/debug.log',
            ABSPATH . 'error_log',
            ABSPATH . 'php_error.log',
            dirname( ABSPATH ) . '/error_log',
            sys_get_temp_dir() . '/php_error.log',
        ];
        foreach ( $candidates as $path ) {
            if ( file_exists( $path ) ) {
                return $path;
            }
        }

        return null;
    }

    private function read_tail( $path, $max_lines ) {
        try {
            $file = new SplFileObject( $path, 'r' );
            $file->seek( PHP_INT_MAX );
            $total = $file->key();
            $start = max( 0, $total - $max_lines );
            $file->seek( $start );

            $result = [];
            while ( ! $file->eof() ) {
                $result[] = $file->current();
                $file->next();
            }
            return $result;
        } catch ( Exception $e ) {
            return [];
        }
    }
}
