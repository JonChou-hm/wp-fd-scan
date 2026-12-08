<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Unified request observer: decides whether to track, captures the data,
 * sanitises it, and pushes it to the buffer.
 *
 * This single class replaces the typical "filter + logger + helpers" trio
 * found in most analytics plugins. Keeping observation logic in one place
 * avoids scattered static calls and makes the data flow easy to follow.
 */
class Tracker {

    /** @var EventBuffer */
    private $buffer;

    /** @var Configuration */
    private $cfg;

    // -- Exclusion rules ------------------------------------------------

    /** Paths that should never leave the site. */
    private static $blocked_paths = [
        '/wp-admin',
        '/wp-login.php',
        '/wp-cron.php',
        '/admin-ajax.php',
        '/xmlrpc.php',
        '/wp-json/wp/v2/users',
        '/wp-trackback.php',
    ];

    /** IP headers ordered by trustworthiness (CDN → proxy → direct). */
    private static $ip_headers = [
        'HTTP_CF_CONNECTING_IP' => false,
        'HTTP_TRUE_CLIENT_IP'   => false,
        'HTTP_X_REAL_IP'        => false,
        'HTTP_X_FORWARDED_FOR'  => true,  // chain — take first
        'REMOTE_ADDR'           => false,
    ];


    const MAX_EVENT_BYTES   = 8192;
    const MAX_QUERY_PARAMS  = 20;

    /** Config flag → detection method for context-based skips. */
    private static $skip_rules = [
        'ignore_dashboard' => 'is_dashboard',
        'ignore_scheduled' => 'is_cron',
        'ignore_xhr'       => 'is_xhr',
        'ignore_api'       => 'is_rest',
    ];

    // -------------------------------------------------------------------

    public function __construct( EventBuffer $buffer, Configuration $cfg ) {
        $this->buffer = $buffer;
        $this->cfg    = $cfg;
    }

    // ===================================================================
    //  WordPress hooks
    // ===================================================================

    /**
     * Called on `shutdown` (priority PHP_INT_MAX) to capture and enqueue the event.
     */
    public function commit() {
        try {
            if ( ! $this->cfg->option( 'active' ) || get_option( 'limy_analytics_capture_source', 'php' ) !== 'php' || ! $this->qualifies() ) {
                return;
            }

            $event = $this->snapshot();
            if ( $event === null ) {
                return;
            }

            $event = self::force_utf8( $event );
            $json  = wp_json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

            if ( $json !== false && strlen( $json ) > self::MAX_EVENT_BYTES ) {
                unset( $event['query_params'], $event['referer'] );
                $json = wp_json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
            }

            if ( $json !== false ) {
                $this->buffer->enqueue( $json );
            }
        } catch ( \Throwable $ex ) {
            // Analytics must never break the host site.
        }
    }

    // ===================================================================
    //  Qualification — should this request be recorded?
    // ===================================================================

    private function qualifies() {
        // Hard exclusions first (cheapest checks).
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }
        if ( $this->server_var( 'HTTP_USER_AGENT' ) === 'limy-log-probe' ) {
            return false;
        }

        // Config-driven context exclusions.
        foreach ( self::$skip_rules as $flag => $detector ) {
            if ( $this->cfg->option( $flag ) && $this->$detector() ) {
                return false;
            }
        }

        // WordPress core REST routes — always internal.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['rest_route'] ) ) {
            $route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) );
            if ( strpos( $route, '/wp/' ) === 0 ) {
                return false;
            }
        }

        $uri = $this->server_var( 'REQUEST_URI' );
        if ( strpos( $uri, '/wp-json/wp/' ) !== false ) {
            return false;
        }

        // Dashboard-originated requests.
        $ref = $this->server_var( 'HTTP_REFERER' );
        if ( $ref !== '' && strpos( $ref, 'wp-admin' ) !== false ) {
            return false;
        }

        // Custom + hardcoded deny lists.
        return ! $this->path_is_denied( $this->request_path() );
    }

    // ===================================================================
    //  Snapshot — capture the request as a data record
    // ===================================================================

    private function snapshot() {
        try {
            $started = (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) );
            $elapsed = round( ( microtime( true ) - $started ) * 1000 );

            $event = [
                'timestamp'   => gmdate( 'c', (int) $started ),
                'method'      => strtoupper( substr( $this->server_var( 'REQUEST_METHOD', 'GET' ), 0, 10 ) ),
                'host'        => $this->hostname(),
                'path'        => $this->request_path(),
                'status_code' => $this->response_code(),
                'ip'          => $this->client_ip(),
                'peer_ip'     => $this->peer_ip(),
                'user_agent'  => $this->clean_ua( $this->server_var( 'HTTP_USER_AGENT' ) ),
            ];

            // Conditional fields — keep payload lean.
            if ( ! empty( $_GET ) ) {
                $qs = $this->query_params_from( $_GET );
                if ( $qs ) {
                    $event['query_params'] = $qs;
                }
            }

            $ref = $this->raw_server_var( 'HTTP_REFERER' );
            if ( $ref !== '' && filter_var( $ref, FILTER_VALIDATE_URL ) ) {
                $event['referer'] = substr( $ref, 0, 2000 );
            }

            $bytes = $this->bytes_out();
            if ( $bytes !== null ) {
                $event['bytes_sent'] = $bytes;
            }

            if ( $elapsed > 0 ) {
                $event['duration_ms'] = $elapsed;
            }

            return $event;
        } catch ( \Throwable $ex ) {
            return null;
        }
    }

    // ===================================================================
    //  Request introspection helpers (private — no standalone Utilities)
    // ===================================================================

    private function server_var( $key, $default = '' ) {
        if ( ! isset( $_SERVER[ $key ] ) ) {
            return $default;
        }
        return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
    }

    // sanitize_text_field() strips %XX sequences, which breaks non-ASCII paths.
    private function raw_server_var( $key ) {
        if ( ! isset( $_SERVER[ $key ] ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return preg_replace( '/[\x00-\x1F\x7F]/', '', wp_unslash( (string) $_SERVER[ $key ] ) );
    }

    private function is_dashboard() {
        return is_admin() && ! $this->is_xhr();
    }

    private function is_cron() {
        return defined( 'DOING_CRON' ) && DOING_CRON;
    }

    private function is_xhr() {
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return true;
        }
        return wp_doing_ajax()
            || strtolower( $this->server_var( 'HTTP_X_REQUESTED_WITH' ) ) === 'xmlhttprequest';
    }

    private function is_rest() {
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return true;
        }
        return strpos( $this->server_var( 'REQUEST_URI' ), '/' . rest_get_url_prefix() . '/' ) !== false;
    }

    private function response_code() {
        $code = http_response_code();
        return ( $code !== false && $code >= 100 && $code <= 599 ) ? $code : 200;
    }

    private function bytes_out() {
        // Content-Length header takes priority.
        foreach ( headers_list() as $h ) {
            if ( stripos( $h, 'content-length:' ) === 0 ) {
                $val = (int) trim( explode( ':', $h, 2 )[1] ?? '' );
                if ( $val > 0 ) {
                    return $val;
                }
            }
        }
        // Fall back to output buffer.
        if ( ob_get_level() > 0 ) {
            $len = ob_get_length();
            return ( $len !== false && $len > 0 ) ? $len : null;
        }
        return null;
    }

    // ===================================================================
    //  Network helpers
    // ===================================================================

    public function peer_ip() {
        $peer = $this->server_var( 'REMOTE_ADDR' );
        return filter_var( $peer, FILTER_VALIDATE_IP ) !== false ? substr( $peer, 0, 46 ) : '0.0.0.0';
    }

    /**
     * Resolve client IP from trusted headers.
     */
    public function client_ip() {
        foreach ( self::$ip_headers as $header => $is_chain ) {
            $raw = $this->server_var( $header );
            if ( $raw === '' ) {
                continue;
            }

            $candidate = $is_chain ? trim( explode( ',', $raw )[0] ) : $raw;

            if ( filter_var( $candidate, FILTER_VALIDATE_IP ) !== false ) {
                return substr( $candidate, 0, 46 );
            }
        }
        return '0.0.0.0';
    }

    /**
     * The site's public host. A proxy or CDN in front of WordPress often forwards
     * with the origin's host name (e.g. *.wpengine.com), so the configured home
     * host is reported instead of the Host header.
     */
    public function hostname() {
        $home = (string) wp_parse_url( get_option( 'home' ), PHP_URL_HOST );
        $host = $home !== '' ? $home : $this->server_var( 'HTTP_HOST' );
        $host = strtolower( $host );
        $host = preg_replace( '/:\d+$/', '', $host );
        $host = preg_replace( '/[^a-z0-9.\-]/', '', $host );
        return $host !== '' ? substr( $host, 0, 253 ) : 'localhost';
    }

    /**
     * Parse and normalise the request path.
     */
    public function request_path() {
        return $this->normalize_path( $this->raw_server_var( 'REQUEST_URI' ) );
    }

    public function normalize_path( $uri ) {
        $raw = '/';
        if ( $uri !== '' ) {
            $parts = wp_parse_url( $uri );
            $raw   = $parts['path'] ?? '/';
        }
        // Restore the home base path when a path-routing proxy stripped it before PHP.
        $base = rtrim( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ), '/' );
        if ( $base !== '' && stripos( $raw . '/', $base . '/' ) !== 0 ) {
            $raw = $base . '/' . ltrim( $raw, '/' );
        }

        $path = '/' . trim( $raw, '/' );
        if ( $path !== '/' ) {
            $path = rtrim( $path, '/' );
        }
        return substr( $path, 0, 2000 );
    }

    // ===================================================================
    //  Deny-list matching
    // ===================================================================

    public function is_reportable_path( $path ) {
        return ! $this->path_is_denied( $path );
    }

    public function query_params_from( array $params ) {
        return $this->redact_params( $this->sanitize_deep( array_slice( $params, 0, self::MAX_QUERY_PARAMS, true ) ) );
    }

    private function path_is_denied( $path ) {
        foreach ( self::$blocked_paths as $frag ) {
            if ( strpos( $path, $frag ) !== false ) {
                return true;
            }
        }

        $custom = $this->cfg->option( 'excluded_routes', '' );
        if ( $custom === '' ) {
            return false;
        }

        foreach ( explode( "\n", $custom ) as $line ) {
            $line = trim( $line );
            if ( $line === '' ) {
                continue;
            }
            $re = str_replace( '\*', '.*', preg_quote( $line, '#' ) );
            if ( preg_match( '#' . $re . '#i', $path ) ) {
                return true;
            }
        }
        return false;
    }

    // ===================================================================
    //  Data sanitisation
    // ===================================================================

    private function redact_params( $params ) {
        if ( empty( $params ) || ! is_array( $params ) ) {
            return [];
        }

        $csv = $this->cfg->option( 'masked_params', '' );
        if ( $csv === '' ) {
            return $this->clean_params( $params );
        }

        $keywords = explode( ',', strtolower( $csv ) );
        $out      = [];

        foreach ( $params as $key => $value ) {
            $safe  = substr( sanitize_key( wp_unslash( (string) $key ) ), 0, 128 );
            $lower = strtolower( (string) $key );

            $sensitive = false;
            foreach ( $keywords as $kw ) {
                $kw = trim( $kw );
                if ( $kw !== '' && strpos( $lower, $kw ) !== false ) {
                    $sensitive = true;
                    break;
                }
            }

            if ( $sensitive ) {
                $out[ $safe ] = '[FILTERED]';
            } elseif ( is_array( $value ) ) {
                $out[ $safe ] = '[NESTED]';
            } else {
                $out[ $safe ] = substr( sanitize_text_field( wp_unslash( (string) $value ) ), 0, 512 );
            }
        }
        return $out;
    }

    private function clean_params( $params ) {
        $out = [];
        foreach ( $params as $k => $v ) {
            $safe        = substr( sanitize_key( wp_unslash( (string) $k ) ), 0, 128 );
            $out[ $safe ] = is_array( $v )
                ? '[NESTED]'
                : substr( sanitize_text_field( wp_unslash( (string) $v ) ), 0, 512 );
        }
        return $out;
    }

    private function clean_ua( $ua ) {
        return $ua === '' ? '' : substr( preg_replace( '/[\x00-\x1F\x7F]/', '', $ua ), 0, 512 );
    }

    private function sanitize_deep( $value ) {
        if ( is_array( $value ) ) {
            return array_map( [ $this, 'sanitize_deep' ], $value );
        }
        return sanitize_text_field( is_string( $value ) ? wp_unslash( $value ) : (string) $value );
    }

    // ===================================================================
    //  Encoding helpers
    // ===================================================================

    public static function force_utf8( $data ) {
        if ( is_string( $data ) ) {
            return function_exists( 'mb_convert_encoding' )
                ? mb_convert_encoding( $data, 'UTF-8', 'UTF-8' )
                : iconv( 'UTF-8', 'UTF-8//IGNORE', $data );
        }
        if ( is_array( $data ) ) {
            return array_map( [ __CLASS__, 'force_utf8' ], $data );
        }
        return $data;
    }

}
