<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Pulls queued events and delivers them to the analytics API in batches.
 *
 * Features:
 *  - Gzip compression when the server supports it (saves 60-80% bandwidth).
 *  - Size-aware chunking: estimates per-event size to avoid trial-and-error halving.
 *  - Jittered circuit breaker recovery to prevent thundering-herd reconnects.
 */
class Dispatcher {

    /** @var EventBuffer */
    private $buffer;

    /** @var Configuration */
    private $cfg;

    /** @var int Maximum POST body size in bytes (4 MB). */
    const MAX_PAYLOAD_BYTES = 4194304;

    const TIME_BUDGET_SECONDS = 20;

    // Transient keys.
    const MUTEX_KEY   = 'limy_analytics_dispatch_lock';
    const CIRCUIT_KEY = 'limy_analytics_breaker';
    const SENT_AT_KEY = 'limy_analytics_last_dispatch';
    const ERROR_KEY   = 'limy_analytics_last_failure';

    public function __construct( $buffer, $cfg ) {
        $this->buffer = $buffer;
        $this->cfg    = $cfg;
    }

    // ------------------------------------------------------------------
    //  Main entry point
    // ------------------------------------------------------------------

    /**
     * @param callable|null $before_send Runs while the dispatch lock is held.
     */
    public function run( $before_send = null ) {
        try {
            $this->cfg->refresh();

            if ( ! $this->cfg->option( 'active' ) || ! $this->acquire_lock() ) {
                return false;
            }

            if ( $before_send ) {
                $before_send();
            }
            $result = $this->preflight_check() ? $this->send_queued_events() : false;
            $this->release_lock();
            return $result;
        } catch ( \Throwable $ex ) {
            $this->release_lock();
            return false;
        }
    }

    // ------------------------------------------------------------------
    //  Pre-conditions & locking
    // ------------------------------------------------------------------

    private function preflight_check() {
        return $this->cfg->option( 'active' )
            && $this->cfg->api_key_configured()
            && ! $this->is_circuit_open();
    }

    private function acquire_lock( $ttl = 60 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $wpdb->prefix . self::MUTEX_KEY ) );
        if ( $got !== null ) {
            return (int) $got === 1;
        }

        if ( get_transient( self::MUTEX_KEY ) !== false ) {
            return false;
        }
        set_transient( self::MUTEX_KEY, time(), $ttl );
        return true;
    }

    private function release_lock() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $wpdb->prefix . self::MUTEX_KEY ) );
        delete_transient( self::MUTEX_KEY );
    }

    // ------------------------------------------------------------------
    //  Batch transmission
    // ------------------------------------------------------------------

    private function send_queued_events() {
        $limit    = (int) $this->cfg->option( 'dispatch_limit', 400 );
        $deadline = microtime( true ) + self::TIME_BUDGET_SECONDS;

        do {
            $rows = $this->buffer->dequeue_batch( $limit );
            if ( empty( $rows ) ) {
                return true;
            }
            if ( ! $this->send_rows( $rows ) ) {
                return false;
            }
        } while ( count( $rows ) === $limit && microtime( true ) < $deadline );

        return true;
    }

    private function send_rows( array $rows ) {
        $chunks = $this->chunk_by_size( $rows );

        foreach ( $chunks as $i => $chunk ) {
            if ( ! $this->handle_result( $this->http_post( $chunk['body'] ), $chunk['ids'] ) ) {
                $unsent = array_column( array_slice( $chunks, $i + 1 ), 'ids' );
                $this->buffer->reschedule( $unsent ? array_merge( ...$unsent ) : [] );
                return false;
            }
        }
        return true;
    }

    private function chunk_by_size( array $rows ) {
        $chunks = [];
        $ids    = [];
        $parts  = [];
        $size   = 2;

        foreach ( $rows as $row ) {
            $len = strlen( $row['event_data'] ) + 1;
            if ( $parts && $size + $len > self::MAX_PAYLOAD_BYTES ) {
                $chunks[] = [ 'ids' => $ids, 'body' => '[' . implode( ',', $parts ) . ']' ];
                $ids      = [];
                $parts    = [];
                $size     = 2;
            }
            $ids[]   = (int) $row['entry_id'];
            $parts[] = $row['event_data'];
            $size   += $len;
        }
        $chunks[] = [ 'ids' => $ids, 'body' => '[' . implode( ',', $parts ) . ']' ];

        return $chunks;
    }

    // ------------------------------------------------------------------
    //  HTTP transport with optional gzip
    // ------------------------------------------------------------------

    private function http_post( $body ) {
        $url     = $this->cfg->option( 'collector_url', LIMY_AGENTIC_ANALYTICS_API_ENDPOINT );
        $key     = $this->cfg->fetch_api_credential();
        $headers = [
            'Content-Type' => 'application/json',
            'X-API-KEY'    => $key,
        ];

        // Compress payload when gzip is available and body is large enough to benefit.
        $compressed = false;
        if ( function_exists( 'gzencode' ) && strlen( $body ) > 1024 ) {
            $gz = gzencode( $body, 6 );
            if ( $gz !== false && strlen( $gz ) < strlen( $body ) ) {
                $body       = $gz;
                $compressed = true;
                $headers['Content-Encoding'] = 'gzip';
            }
        }

        return wp_remote_post( $url, [
            'method'          => 'POST',
            'headers'         => $headers,
            'body'            => $body,
            'timeout'         => 5,
            'connect_timeout' => 2,
            'blocking'        => true,
            'sslverify'       => true,
            'data_format'     => 'body',
            'user-agent'      => 'limy-wordpress-plugin-HTTP/1.0',
        ] );
    }

    // ------------------------------------------------------------------
    //  Response handling
    // ------------------------------------------------------------------

    private function classify_status( $code ) {
        if ( $code >= 200 && $code < 300 ) {
            return 'success';
        }
        if ( $code === 401 || $code === 403 ) {
            return 'auth_failure';
        }
        if ( $code === 400 || $code === 422 ) {
            return 'rejected';
        }
        return 'upstream_error';
    }

    private function handle_result( $response, $ids ) {
        if ( is_wp_error( $response ) ) {
            $this->record_error( 'Transport failure: ' . $response->get_error_message() );
            $this->increment_fault_count();
            $this->buffer->reschedule( $ids );
            return false;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        set_transient( self::SENT_AT_KEY, time(), 3600 );

        switch ( $this->classify_status( $code ) ) {
            case 'success':
                $this->buffer->acknowledge( $ids );
                $this->reset_circuit();
                return true;

            case 'auth_failure':
                $this->record_error( "Credential rejected (HTTP {$code})" );
                $this->trip_circuit( 'Credential rejected' );
                $this->buffer->reschedule( $ids, 480 );
                return false;

            case 'upstream_error':
                $this->record_error( "Upstream error (HTTP {$code})" );
                $this->increment_fault_count();
                $this->buffer->reschedule( $ids );
                return false;

            default:
                $this->record_error( "Rejected (HTTP {$code}): " . substr( $body, 0, 200 ) );
                $this->buffer->acknowledge( $ids );
                return false;
        }
    }

    // ------------------------------------------------------------------
    //  Circuit breaker with jittered recovery
    // ------------------------------------------------------------------

    private function is_circuit_open() {
        $data = get_transient( self::CIRCUIT_KEY );
        return is_array( $data ) && ( $data['state'] ?? '' ) === 'tripped';
    }

    private function trip_circuit( $cause = '' ) {
        $base_cooldown = 900; // 15 minutes.
        // Add 0-20% jitter so multiple sites don't all retry at the same second.
        $jitter   = (int) ( $base_cooldown * ( wp_rand( 0, 20 ) / 100 ) );
        $cooldown = $base_cooldown + $jitter;

        set_transient( self::CIRCUIT_KEY, [
            'state'      => 'tripped',
            'cause'      => $cause,
            'tripped_at' => time(),
        ], $cooldown );
    }

    private function increment_fault_count() {
        $data = get_transient( self::CIRCUIT_KEY );
        if ( ! is_array( $data ) ) {
            $data = [ 'faults' => 0 ];
        }

        $data['faults'] = ( $data['faults'] ?? 0 ) + 1;
        $limit = 3; // Trip circuit after 3 consecutive failures.

        if ( $data['faults'] >= $limit ) {
            $this->trip_circuit( "Exceeded {$limit} consecutive failures" );
        } else {
            set_transient( self::CIRCUIT_KEY, $data, 300 );
        }
    }

    private function reset_circuit() {
        delete_transient( self::CIRCUIT_KEY );
    }

    private function record_error( $message ) {
        set_transient( self::ERROR_KEY, [
            'message' => $message,
            'time'    => time(),
        ], 3600 );
    }

    // ------------------------------------------------------------------
    //  Status reporting
    // ------------------------------------------------------------------

    public function current_state() {
        $last_send = get_transient( self::SENT_AT_KEY );
        $last_err  = get_transient( self::ERROR_KEY );
        $breaker   = get_transient( self::CIRCUIT_KEY );

        $state = [
            'queue_size'      => $this->buffer->pending_count(),
            'last_send'       => $last_send ? wp_date( 'Y-m-d H:i:s', $last_send ) : 'Never',
            'last_error'      => $last_err ? $last_err['message'] : null,
            'last_error_time' => $last_err ? wp_date( 'Y-m-d H:i:s', $last_err['time'] ) : null,
            'circuit_breaker' => 'closed',
        ];

        if ( is_array( $breaker ) && ( $breaker['state'] ?? '' ) === 'tripped' ) {
            $state['circuit_breaker']        = 'open';
            $state['circuit_breaker_reason'] = $breaker['cause'] ?? 'Unknown';
        }

        $age = $this->buffer->stalest_record_age();
        if ( $age > 0 ) {
            $state['oldest_entry_age'] = human_time_diff( time() - $age, time() ) . ' ago';
        }

        return $state;
    }

    /**
     * Send a single synthetic event directly to the API (bypassing the queue).
     */
    public function test_connectivity() {
        try {
            if ( ! $this->cfg->api_key_configured() ) {
                return [ 'success' => false, 'message' => 'API key not configured' ];
            }

            // Build a minimal test event with the current hostname.
            $host = '';
            if ( ! empty( $_SERVER['HTTP_HOST'] ) ) {
                $host = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) );
                $host = preg_replace( '/:\d+$/', '', $host );
            }
            if ( $host === '' ) {
                $host = wp_parse_url( home_url(), PHP_URL_HOST ) ?? 'localhost';
            }

            $event = [
                'timestamp'   => gmdate( 'c' ),
                'method'      => 'GET',
                'host'        => $host,
                'path'        => '/limy-test-event',
                'status_code' => 200,
                'ip'          => '127.0.0.1',
                'user_agent'  => 'Limy Agent Analytics Test',
                'duration_ms' => 5,
            ];

            $response = $this->http_post( wp_json_encode( [ $event ] ) );

            if ( is_wp_error( $response ) ) {
                return [
                    'success' => false,
                    'message' => 'Network error: ' . $response->get_error_message(),
                ];
            }

            $code = wp_remote_retrieve_response_code( $response );

            if ( $code >= 200 && $code < 300 ) {
                return [ 'success' => true, 'message' => 'Test event sent successfully' ];
            }

            return [
                'success' => false,
                'message' => "Server responded with HTTP {$code}",
                'details' => substr( wp_remote_retrieve_body( $response ), 0, 500 ),
            ];
        } catch ( \Throwable $ex ) {
            return [ 'success' => false, 'message' => 'Error: ' . $ex->getMessage() ];
        }
    }
}
