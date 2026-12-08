<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AccessLog {

    const CURSOR_OPTION  = 'limy_analytics_access_log';
    const SOURCE_OPTION  = 'limy_analytics_capture_source';
    const PROBE_ARG      = 'limy_log_probe';
    const PROBE_UA       = 'limy-log-probe';
    const READER_UA      = 'limy-log-reader';
    const WP_ENGINE      = 'wpengine';
    const MAX_FAILURES   = 10;
    const MAX_BAD_RUNS   = 10;
    const HEAD_BYTES     = 1024;
    const MAX_READ_BYTES = 8388608;
    const TAIL_BYTES     = 262144;
    const FRESH_SECONDS  = 172800;

    const SKIPPED_EXTENSIONS = [ 'css', 'js', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'mp4', 'webm', 'mp3' ];

    const LINE_PATTERN = '/^(?:(\S+) )?(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) (\d+|-)(?: "((?:[^"\\\\]|\\\\.)*)" "((?:[^"\\\\]|\\\\.)*)")?/';

    private $buffer;

    private $tracker;

    // A site's own log may name the proxy's origin host on every line, so only shared logs are filtered by host.
    private $match_host_column = false;

    public function __construct( EventBuffer $buffer, Tracker $tracker ) {
        $this->buffer  = $buffer;
        $this->tracker = $tracker;
    }

    public function scan() {
        $candidates = $this->candidates();
        if ( ! $candidates ) {
            return [];
        }

        $token = wp_generate_password( 20, false );
        wp_remote_get( add_query_arg( self::PROBE_ARG, $token, home_url( '/' ) ), [
            'timeout'    => 5,
            'sslverify'  => false,
            'user-agent' => self::PROBE_UA,
        ] );

        return array_map( function ( $path ) use ( $token ) {
            return [
                'path'          => $path,
                'verified'      => strpos( $this->read_tail( $path, self::TAIL_BYTES ), $token ) !== false,
                'site_specific' => $this->is_site_specific( $path ),
            ];
        }, $candidates );
    }

    private function candidates() {
        $site = untrailingslashit( ABSPATH );
        $up1  = dirname( $site );
        $up2  = dirname( $up1 );
        $host = $this->site_host();

        $patterns = [
            "$up1/logs/*access*",
            "$up1/logs/*/*access*",
            "$up1/logs/nginx/*access*",
            "$up1/log/*access*",
            "$up1/access-logs/*",
            "$up1/logs/$host/https/access.log",
            "$up1/logs/$host/http/access.log",
            "$up2/logs/*access*",
            "$up2/logs/nginx/*access*",
            "$up2/var/*/logs/transfer.log",
            "$up2/var/*/logs/*access*",
            "/var/www/vhosts/system/$host/logs/access*_log",
            "/var/log/nginx/$host*access*",
            "/var/log/nginx/access.log",
            "/var/log/apache2/$host*access*",
            "/var/log/apache2/access.log",
            "/var/log/httpd/access_log",
            '/usr/local/lsws/logs/access.log',
        ];

        $found = [];
        foreach ( $patterns as $pattern ) {
            foreach ( (array) @glob( $pattern ) as $path ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir warnings are expected while probing.
                if ( $this->is_usable( $path ) ) {
                    $found[ realpath( $path ) ] = true;
                }
            }
        }
        return array_keys( $found );
    }

    private function is_usable( $path ) {
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return is_string( $path )
            && substr( $path, -3 ) !== '.gz'
            && @is_file( $path )
            && @is_readable( $path )
            && time() - (int) @filemtime( $path ) < self::FRESH_SECONDS;
    }

    private function is_site_specific( $path ) {
        return strpos( $path, dirname( untrailingslashit( ABSPATH ) ) . '/' ) === 0
            || strpos( basename( dirname( $path ) ) . '/' . basename( $path ), $this->site_host() ) !== false;
    }

    public function activate( $path ) {
        if ( ! $this->is_usable( $path ) ) {
            return false;
        }
        $this->buffer->ensure_transactional();
        $sample = $this->parsed_tail_lines( $path );
        if ( ! $sample ) {
            return false;
        }
        if ( ! $this->is_site_specific( $path ) && reset( $sample )[1] === '' ) {
            return false;
        }
        $stat   = stat( $path );
        $cursor = [
            'path'   => $path,
            'inode'  => $stat['ino'],
            'offset' => $stat['size'],
            'shared' => ! $this->is_site_specific( $path ),
            'error'  => '',
            'synced' => time(),
        ];
        self::remember_head( $cursor, $this->read_from( $path, 0, self::HEAD_BYTES ) );
        update_option( self::CURSOR_OPTION, $cursor, false );
        update_option( self::SOURCE_OPTION, 'access_log' );
        return true;
    }

    public static function deactivate() {
        update_option( self::SOURCE_OPTION, 'php' );
    }

    // Same log WP Engine's own mu-plugin links to in wp-admin; it includes Varnish cache hits.
    public static function wp_engine_log_url( $which ) {
        if ( ! defined( 'PWP_NAME' ) || ! defined( 'WPE_APIKEY' ) ) {
            return null;
        }
        return 'https://' . PWP_NAME . '.wpenginepowered.com/' . PWP_NAME . '/' . md5( WPE_APIKEY ) . "/logs/{$which}.log";
    }

    public function activate_wp_engine() {
        $url = self::wp_engine_log_url( 'current' );
        if ( $url === null ) {
            return false;
        }
        $this->buffer->ensure_transactional();
        $head = $this->fetch_range( $url, 0, 16384 );
        if ( $head === null || $head[1] === null || ! preg_grep( self::LINE_PATTERN, array_slice( explode( "\n", $head[0] ), 0, -1 ) ) ) {
            return false;
        }
        $cursor = [
            'path'   => self::WP_ENGINE,
            'offset' => $head[1],
            'shared' => false,
            'error'  => '',
            'synced' => time(),
        ];
        self::remember_head( $cursor, substr( $head[0], 0, self::HEAD_BYTES ) );
        update_option( self::CURSOR_OPTION, $cursor, false );
        update_option( self::SOURCE_OPTION, 'access_log' );
        return true;
    }

    public function ship() {
        $cursor = get_option( self::CURSOR_OPTION );
        if ( ! is_array( $cursor ) || empty( $cursor['path'] ) ) {
            return;
        }

        $this->match_host_column = ! empty( $cursor['shared'] );
        $chunk                   = $cursor['path'] === self::WP_ENGINE ? $this->read_wp_engine( $cursor ) : $this->read_file( $cursor );
        if ( $chunk === null ) {
            return;
        }

        $end = strrpos( $chunk, "\n" );
        if ( $end === false ) {
            if ( strlen( $chunk ) >= self::MAX_READ_BYTES ) {
                $cursor['offset'] += strlen( $chunk );
            }
            update_option( self::CURSOR_OPTION, $cursor, false );
            return;
        }

        $lines  = array_filter( explode( "\n", substr( $chunk, 0, $end ) ), 'strlen' );
        $parsed = preg_grep( self::LINE_PATTERN, $lines );
        if ( $parsed ) {
            $cursor['bad_runs'] = 0;
        } elseif ( $lines ) {
            $cursor['bad_runs'] = ( $cursor['bad_runs'] ?? 0 ) + 1;
            if ( $cursor['bad_runs'] >= self::MAX_BAD_RUNS ) {
                $cursor['error'] = 'The access log format is not recognised (expected Combined Log Format); switched back to plugin capture.';
                update_option( self::CURSOR_OPTION, $cursor, false );
                self::deactivate();
                return;
            }
        }

        $events = array_values( array_filter( array_map( [ $this, 'line_to_json' ], $parsed ) ) );

        if ( $events && ! $this->buffer->enqueue_many( $events ) ) {
            return;
        }

        $cursor['offset'] += $end + 1;
        $cursor['error']   = '';
        $cursor['synced']  = time();
        update_option( self::CURSOR_OPTION, $cursor, false );
    }

    public function line_to_json( $line ) {
        if ( ! preg_match( self::LINE_PATTERN, $line, $m ) ) {
            return null;
        }
        list( , $vhost, $ip, $time, $method, $uri, $status, $bytes ) = $m;
        $referer = stripcslashes( $m[8] ?? '' );
        $ua      = stripcslashes( $m[9] ?? '' );

        $host = $this->tracker->hostname();
        if ( $ua === self::PROBE_UA || $ua === self::READER_UA ) {
            return null;
        }
        if ( $this->match_host_column && strtolower( preg_replace( '/:\d+$/', '', $vhost ) ) !== $host ) {
            return null;
        }

        $path      = $this->tracker->normalize_path( $uri );
        $extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        if ( in_array( $extension, self::SKIPPED_EXTENSIONS, true ) || ! $this->tracker->is_reportable_path( $path ) ) {
            return null;
        }

        $when = \DateTime::createFromFormat( 'd/M/Y:H:i:s O', $time );
        if ( ! $when || filter_var( $ip, FILTER_VALIDATE_IP ) === false ) {
            return null;
        }

        $event = [
            'timestamp'   => $when->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'c' ),
            'method'      => strtoupper( substr( $method, 0, 10 ) ),
            'host'        => $host,
            'path'        => $path,
            'status_code' => (int) $status,
            'ip'          => $ip,
            'user_agent'  => substr( preg_replace( '/[\x00-\x1F\x7F]/', '', $ua ), 0, 512 ),
            'source'      => 'access_log',
        ];

        $query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
        if ( $query !== '' ) {
            parse_str( $query, $params );
            $params = $this->tracker->query_params_from( $params );
            if ( $params ) {
                $event['query_params'] = $params;
            }
        }
        if ( $referer !== '' && $referer !== '-' ) {
            $event['referer'] = substr( $referer, 0, 2000 );
        }
        if ( $bytes !== '-' ) {
            $event['bytes_sent'] = (int) $bytes;
        }

        $json = wp_json_encode( Tracker::force_utf8( $event ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        return $json !== false && strlen( $json ) <= Tracker::MAX_EVENT_BYTES ? $json : null;
    }

    private function read_file( array &$cursor ) {
        clearstatcache();
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if ( ! @is_file( $cursor['path'] ) || ! @is_readable( $cursor['path'] ) ) {
            $cursor['error'] = 'Access log is no longer readable; switched back to plugin capture.';
            update_option( self::CURSOR_OPTION, $cursor, false );
            self::deactivate();
            return null;
        }

        $stat = stat( $cursor['path'] );
        $head = $this->read_from( $cursor['path'], 0, self::HEAD_BYTES );
        if ( empty( $cursor['draining'] ) ) {
            if ( $stat['ino'] !== $cursor['inode'] || $stat['size'] < $cursor['offset'] || self::head_changed( $cursor, $head ) ) {
                $rotated = $cursor['path'] . '.1';
                $old     = @stat( $rotated ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                $renamed = $old && $old['ino'] === $cursor['inode'] && $stat['ino'] !== $cursor['inode'];
                $copied  = $old && self::starts_with_head( $cursor, $this->read_from( $rotated, 0, self::HEAD_BYTES ) );
                if ( $renamed || $copied ) {
                    $cursor['draining'] = $rotated;
                } else {
                    $this->restart( $cursor, $stat['ino'], $head );
                }
            } else {
                self::remember_head( $cursor, $head );
            }
        }

        if ( ! empty( $cursor['draining'] ) ) {
            $rest = $this->read_from( $cursor['draining'], $cursor['offset'] );
            if ( strpos( $rest, "\n" ) !== false ) {
                return $rest;
            }
            $cursor['draining'] = false;
            $this->restart( $cursor, $stat['ino'], $head );
        }
        return $this->read_from( $cursor['path'], $cursor['offset'] );
    }

    private function restart( array &$cursor, $inode, $head ) {
        $cursor['inode']    = $inode;
        $cursor['offset']   = 0;
        $cursor['head_len'] = 0;
        self::remember_head( $cursor, $head );
    }

    // A log keeps its first bytes until it rotates, even when it has regrown past our offset.
    private static function head_changed( array $cursor, $head ) {
        return ! empty( $cursor['head_len'] ) && ! self::starts_with_head( $cursor, $head );
    }

    private static function starts_with_head( array $cursor, $bytes ) {
        $len = (int) ( $cursor['head_len'] ?? 0 );
        return $len > 0 && strlen( $bytes ) >= $len && md5( substr( $bytes, 0, $len ) ) === $cursor['head_md5'];
    }

    private static function remember_head( array &$cursor, $head ) {
        if ( strlen( $head ) > (int) ( $cursor['head_len'] ?? 0 ) ) {
            $cursor['head_len'] = strlen( $head );
            $cursor['head_md5'] = md5( $head );
        }
    }

    private function read_wp_engine( array &$cursor ) {
        $head = $this->fetch_range( self::wp_engine_log_url( 'current' ), 0, 1024 );
        if ( $head === null ) {
            return $this->fetch_failed( $cursor );
        }
        list( $head_bytes, $total ) = $head;

        $rotated = ( $total !== null && $total < $cursor['offset'] ) || self::head_changed( $cursor, $head_bytes );
        if ( empty( $cursor['draining'] ) && $rotated ) {
            $cursor['draining'] = 'previous';
        }

        if ( ! empty( $cursor['draining'] ) ) {
            $previous = $this->fetch_range( self::wp_engine_log_url( 'previous' ), $cursor['offset'], self::MAX_READ_BYTES, true );
            if ( $previous === null ) {
                return $this->fetch_failed( $cursor );
            }
            if ( strpos( $previous[0], "\n" ) !== false ) {
                $cursor['failures'] = 0;
                return $previous[0];
            }
            $cursor['draining'] = false;
            $cursor['offset']   = 0;
            $cursor['head_len'] = 0;
        }
        self::remember_head( $cursor, $head_bytes );

        $fetch = $this->fetch_range( self::wp_engine_log_url( 'current' ), $cursor['offset'], self::MAX_READ_BYTES );
        if ( $fetch === null ) {
            return $this->fetch_failed( $cursor );
        }
        $cursor['failures'] = 0;
        return $fetch[0];
    }

    private function fetch_failed( array &$cursor ) {
        $cursor['failures'] = ( $cursor['failures'] ?? 0 ) + 1;
        if ( $cursor['failures'] >= self::MAX_FAILURES ) {
            $cursor['error'] = 'WP Engine access log could not be fetched; switched back to plugin capture.';
            self::deactivate();
        }
        update_option( self::CURSOR_OPTION, $cursor, false );
        return null;
    }

    private function fetch_range( $url, $offset, $length, $missing_is_empty = false ) {
        $response = wp_remote_get( $url, [
            'timeout'    => 15,
            'user-agent' => self::READER_UA,
            'decompress' => false,
            'headers'    => [
                'Range'           => 'bytes=' . $offset . '-' . ( $offset + $length - 1 ),
                'Accept-Encoding' => 'identity',
            ],
        ] );
        if ( is_wp_error( $response ) ) {
            return null;
        }

        $code  = (int) wp_remote_retrieve_response_code( $response );
        $range = (string) wp_remote_retrieve_header( $response, 'content-range' );
        $total = preg_match( '#/(\d+)$#', $range, $m ) ? (int) $m[1] : null;

        if ( $code === 206 ) {
            return [ wp_remote_retrieve_body( $response ), $total ];
        }
        if ( $code === 416 ) {
            return [ '', $total ];
        }
        if ( $code === 200 ) {
            $body = wp_remote_retrieve_body( $response );
            return [ (string) substr( $body, $offset, $length ), strlen( $body ) ];
        }
        if ( $code === 404 && $missing_is_empty ) {
            return [ '', 0 ];
        }
        return null;
    }

    private function parsed_tail_lines( $path ) {
        $matches = [];
        foreach ( array_slice( explode( "\n", $this->read_tail( $path, 16384 ) ), 1, -1 ) as $line ) {
            if ( preg_match( self::LINE_PATTERN, $line, $m ) ) {
                $matches[] = $m;
            }
        }
        return $matches;
    }

    private function site_host() {
        return strtolower( (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST ) );
    }

    private function read_from( $path, $offset, $length = self::MAX_READ_BYTES ) {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- streaming a server log, not a WP file.
        $fh = fopen( $path, 'rb' );
        if ( ! $fh ) {
            return '';
        }
        fseek( $fh, $offset );
        $data = (string) fread( $fh, $length );
        fclose( $fh );
        // phpcs:enable
        return $data;
    }

    private function read_tail( $path, $bytes ) {
        $size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        return $this->read_from( $path, max( 0, $size - $bytes ) );
    }

    public static function status() {
        $cursor = get_option( self::CURSOR_OPTION );
        return [
            'source' => get_option( self::SOURCE_OPTION, 'php' ),
            'path'   => is_array( $cursor ) ? ( ( $cursor['path'] ?? '' ) === self::WP_ENGINE ? 'WP Engine access log' : ( $cursor['path'] ?? '' ) ) : '',
            'error'  => is_array( $cursor ) ? ( $cursor['error'] ?? '' ) : '',
            'synced' => is_array( $cursor ) ? (int) ( $cursor['synced'] ?? 0 ) : 0,
        ];
    }
}
