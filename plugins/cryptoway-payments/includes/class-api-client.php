<?php
/**
 * HTTP client for the Cryptoway API.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

class ApiClient {

    public const DEFAULT_API_BASE = 'https://api.cryptoway.com';

    /** Clock-skew tolerance the API requires. */
    public const CLOCK_TOLERANCE = 15;

    /** Transient holding the last measured clock skew. */
    public const CLOCK_SKEW_TRANSIENT = 'cryptoway_clock_skew';

    private string $api_key_id;
    private string $api_key_secret;

    public function __construct( string $api_key_id, string $api_key_secret ) {
        $this->api_key_id     = trim( $api_key_id );
        $this->api_key_secret = trim( $api_key_secret );
    }

    public static function from_settings(): self {
        $settings = get_option( 'woocommerce_cryptoway_settings', [] );
        return new self(
            (string) ( $settings['api_key_id'] ?? '' ),
            (string) ( $settings['api_key_secret'] ?? '' )
        );
    }

    private function api_base(): string {
        /**
         * API base URL, for staging environments and tests.
         *
         * @param string $base Base URL without a trailing slash.
         */
        return rtrim( (string) apply_filters( 'cryptoway_api_base', self::DEFAULT_API_BASE ), '/' );
    }

    /**
     * @return array|\WP_Error
     */
    public function get_profile() {
        return $this->get( '/user/profile/' );
    }

    /**
     * @return array|\WP_Error
     */
    public function create_invoice( array $params ) {
        $body = [
            'name'                 => sanitize_text_field( (string) $params['name'] ),
            'target_value_fiat'    => $params['target_value_fiat'],
            'target_currency_fiat' => strtoupper( (string) $params['target_currency_fiat'] ),
            'external_id'          => (string) $params['external_id'],
            'callback_url'         => $params['callback_url'],
        ];

        // Who pays the network fee is set in the Cryptoway project. The field is sent only
        // when a caller passed it explicitly; a default would override the project setting.
        if ( array_key_exists( 'is_payer_fee', $params ) && null !== $params['is_payer_fee'] ) {
            $body['is_payer_fee'] = (bool) $params['is_payer_fee'];
        }

        if ( ! empty( $params['deadline_at'] ) ) {
            $body['deadline_at'] = $params['deadline_at'];
        }

        if ( ! empty( $params['description'] ) ) {
            $body['description'] = sanitize_text_field( (string) $params['description'] );
        }

        // Optional: with symbol_id Cryptoway returns the wallet address at once (target_wallet.value).
        if ( ! empty( $params['symbol_id'] ) ) {
            $body['symbol_id'] = sanitize_text_field( (string) $params['symbol_id'] );
        }

        // redirect_url is not documented as a parameter but is part of the invoice object.
        // It returns the customer to the order page; if it is refused, the request is retried without it.
        $redirect_url = (string) ( $params['redirect_url'] ?? '' );

        if ( '' !== $redirect_url ) {
            $body['redirect_url'] = $redirect_url;
        }

        /**
         * The invoice-creation request body just before it is sent.
         *
         * @param array $body   Request body.
         * @param array $params Original parameters.
         */
        $body = (array) apply_filters( 'cryptoway_invoice_request_body', $body, $params );

        $result = $this->post( '/invoice/', $body );

        if ( ! is_wp_error( $result ) || ! isset( $body['redirect_url'] ) ) {
            return $result;
        }

        // 400/422 usually mean an unknown field. 500 is included too: an unknown
        // undocumented field may make the server fail instead of refusing it.
        $status = (int) ( $result->get_error_data()['status'] ?? 0 );

        if ( ! in_array( $status, [ 400, 422, 500 ], true ) ) {
            return $result;
        }

        unset( $body['redirect_url'] );
        $this->log( sprintf(
            'Invoice rejected (HTTP %d) with redirect_url — retrying without that field.',
            $status
        ) );

        $retry = $this->post( '/invoice/', $body );

        if ( ! is_wp_error( $retry ) ) {
            $this->log( 'Invoice created without redirect_url.' );
        }

        return $retry;
    }

    /**
     * @return array|\WP_Error
     */
    public function get_invoice( string $invoice_id ) {
        $invoice_id = trim( $invoice_id );

        if ( ! preg_match( '/^[A-Za-z0-9._-]{6,64}$/', $invoice_id ) ) {
            return new \WP_Error(
                'cryptoway_bad_invoice_id',
                sprintf(
                    /* translators: %s - invoice identifier */
                    __( 'Unrecognised payment number: %s', 'cryptoway-payments' ),
                    $invoice_id
                )
            );
        }

        return $this->get( '/invoice/my/' . rawurlencode( $invoice_id ) . '/' );
    }

    /** Last measured clock skew against the API server, in seconds. */
    public static function last_clock_skew(): ?int {
        $value = get_transient( self::CLOCK_SKEW_TRANSIENT );
        return false === $value ? null : (int) $value;
    }

    /**
     * @return array|\WP_Error
     */
    private function get( string $path ) {
        $response = $this->request( 'GET', $path );
        return $this->unwrap( $response );
    }

    /**
     * @return array|\WP_Error
     */
    private function post( string $path, array $body ) {
        $response = $this->request( 'POST', $path, $body );
        return $this->unwrap( $response );
    }

    /**
     * Retries after a network error or a 5xx, for GET only: repeating a POST could create
     * a second invoice, and repeating a 4xx gets the same answer.
     */
    private const RETRIES = 2;

    /** Pause before a retry, in microseconds. Doubles on the second attempt. */
    private const RETRY_PAUSE_US = 600000;

    /** Requests sent to Cryptoway in this PHP run. */
    private static int $requests = 0;

    /** Requests sent to Cryptoway in this PHP run (logged per invoice). */
    public static function requests_made(): int {
        return self::$requests;
    }

    /** Send a signed request and return a summary: status, raw, decoded, skew, error, url. */
    private function request( string $method, string $path, array $body = [] ): array {
        $parts      = explode( '?', $path, 2 );
        $clean_path = $parts[0];
        $params     = $parts[1] ?? '';

        $timestamp = time();
        $envelope  = Signature::api_envelope( $clean_path, $params, 'POST' === $method ? $body : [] );
        $signature = Signature::sign( $timestamp, $envelope, $this->api_key_secret );

        $url = $this->api_base() . $path;

        $args = [
            'method'     => $method,
            'timeout'    => 20,
            'user-agent' => 'CryptowayPayments/' . CRYPTOWAY_VERSION . '; ' . home_url( '/' ),
            'headers'    => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                'X-API-KEY-ID' => $this->api_key_id,
                'X-TIMESTAMP'  => (string) $timestamp,
                'X-SIGNATURE'  => $signature,
            ],
        ];

        if ( 'POST' === $method ) {
            // The same canonical string is signed and sent.
            $args['body'] = Signature::canonical( Signature::to_object( $body ) );
        }

        $this->log_debug( self::mask_secrets( sprintf(
            "%s %s\n  signed string: %s%s\n  body: %s",
            $method,
            $url,
            $timestamp,
            Signature::canonical( $envelope ),
            $args['body'] ?? '(none)'
        ) ) );

        ++self::$requests;
        $response    = wp_remote_request( $url, $args );
        $received_at = time();

        $repeatable = 'GET' === $method;
        $attempt    = 0;

        while ( $repeatable && $attempt < self::RETRIES
            && ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 500 ) ) {

            ++$attempt;
            usleep( self::RETRY_PAUSE_US * $attempt );

            $retry_timestamp     = time();
            $args['headers']['X-TIMESTAMP'] = (string) $retry_timestamp;
            $args['headers']['X-SIGNATURE'] = Signature::sign( $retry_timestamp, $envelope, $this->api_key_secret );

            ++self::$requests;
            $response    = wp_remote_request( $url, $args );
            $received_at = time();
            $timestamp   = $retry_timestamp;

            $this->log( sprintf(
                'Retry %d of %d: %s %s -> %s',
                $attempt,
                self::RETRIES,
                $method,
                $url,
                is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response )
            ) );
        }

        $out = [
            'status'  => 0,
            'raw'     => '',
            'decoded' => null,
            'skew'    => null,
            'error'   => null,
            'url'     => $url,
        ];

        if ( is_wp_error( $response ) ) {
            $out['error'] = new \WP_Error(
                'cryptoway_http_error',
                sprintf(
                    /* translators: 1: request URL, 2: error message */
                    __( 'Could not reach Cryptoway at %1$s: %2$s', 'cryptoway-payments' ),
                    $url,
                    $response->get_error_message()
                ),
                [ 'url' => $url ]
            );
            $this->log( sprintf( 'NETWORK ERROR %s %s: %s', $method, $url, $response->get_error_message() ) );
            return $out;
        }

        $out['status']  = (int) wp_remote_retrieve_response_code( $response );
        $out['raw']     = (string) wp_remote_retrieve_body( $response );
        $out['decoded'] = json_decode( $out['raw'], true );
        $out['skew']    = $this->measure_clock_skew( $response, $timestamp, $received_at );

        $shown = self::mask_secrets( $out['raw'] );
        $this->log_debug( sprintf( '%s %s -> HTTP %d: %s', $method, $url, $out['status'], $shown ) );

        if ( $out['status'] < 200 || $out['status'] >= 300 ) {

            // Request ids let Cryptoway support find the request; rate-limit headers explain a 429.
            $trace = '';
            foreach ( [
                'x-request-id', 'x-correlation-id', 'x-trace-id', 'cf-ray', 'request-id',
                'retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset',
            ] as $header ) {
                $value = wp_remote_retrieve_header( $response, $header );
                if ( '' !== $value ) {
                    $trace .= sprintf( "\n  %s: %s", $header, is_array( $value ) ? implode( ', ', $value ) : $value );
                }
            }

            // Errors are logged at info level, unlike the debug exchange lines.
            $this->log( sprintf(
                "API ERROR: %s %s -> HTTP %d\n  response: %s%s%s%s",
                $method,
                $url,
                $out['status'],
                '' === $shown ? '(empty)' : $shown,
                null !== $out['skew'] ? sprintf( "\n  clock skew: %+d s", $out['skew'] ) : '',
                $trace,
                429 === $out['status']
                    ? "\n  rate limited by Cryptoway"
                    : ( $out['status'] >= 500
                        ? "\n  server error on the Cryptoway side"
                        : '' )
            ) );
        }

        return $out;
    }

    /**
     * Request summary -> data array or WP_Error.
     *
     * @return array|\WP_Error
     */
    private function unwrap( array $response ) {
        if ( $response['error'] instanceof \WP_Error ) {
            return $response['error'];
        }

        $status = (int) $response['status'];

        if ( $status >= 200 && $status < 300 ) {
            return is_array( $response['decoded'] ) ? $response['decoded'] : [];
        }

        return new \WP_Error(
            'cryptoway_api_error',
            $this->explain_status( $status, (string) $response['raw'], $response['skew'] ),
            [
                'status' => $status,
                'url'    => $response['url'],
                'body'   => $response['raw'],
            ]
        );
    }

    /** Error message for a non-2xx response: the HTTP code, the API detail and a hint. */
    private function explain_status( int $status, string $raw, ?int $skew ): string {
        $decoded = json_decode( $raw, true );
        $detail  = $decoded['detail'] ?? '';

        if ( is_array( $detail ) ) {
            $detail = wp_json_encode( $detail, JSON_UNESCAPED_UNICODE );
        }

        $detail = (string) $detail;

        // A project's keys are bound to the first IP address they are used from; a request
        // from another address gets the same 401 as a wrong key ("Invalid IP for this API key!").
        $wrong_ip = ( 401 === $status || 403 === $status ) && 1 === preg_match( '/\bip\b/i', $detail );

        $hint = match ( true ) {
            $wrong_ip                        => __( 'Cryptoway rejects the keys from this server\'s IP address. A project\'s keys are bound to the first address they are used from. Use a separate project per store, or clear Allowed IPs in the project settings.', 'cryptoway-payments' ),
            401 === $status, 403 === $status => __( 'Cryptoway did not accept the keys. Check the Project ID and the secret key, and make sure the project is active.', 'cryptoway-payments' ),
            404 === $status                  => __( 'Cryptoway answered "not found". Usually the project is not allowed to accept payments yet — check the project in your Cryptoway account.', 'cryptoway-payments' ),
            422 === $status                  => __( 'Cryptoway did not accept the order details. Check the store currency and the order total.', 'cryptoway-payments' ),
            429 === $status                  => __( 'Too many requests to Cryptoway at once. Please try again in a minute.', 'cryptoway-payments' ),
            $status >= 500                   => __( 'Something went wrong on the Cryptoway side. Please try again later.', 'cryptoway-payments' ),
            default                          => '',
        };

        $parts = [ sprintf( 'HTTP %d', $status ) ];

        if ( '' !== $detail ) {
            $parts[] = $detail;
        }
        if ( '' !== $hint ) {
            $parts[] = $hint;
        }
        if ( null !== $skew && abs( $skew ) > self::CLOCK_TOLERANCE ) {
            $parts[] = sprintf(
                /* translators: 1: skew in seconds, 2: allowed tolerance */
                __( 'The server clock is %1$+d s off from Cryptoway, and only ±%2$d s is allowed. That alone is enough to block payments — correct the server time.', 'cryptoway-payments' ),
                $skew,
                self::CLOCK_TOLERANCE
            );
        }

        return implode( ' — ', $parts );
    }

    /** Clock skew from the response Date header. */
    private function measure_clock_skew( $response, int $sent_at, ?int $received_at = null ): ?int {
        $date = wp_remote_retrieve_header( $response, 'date' );

        if ( is_array( $date ) ) {
            $date = reset( $date );
        }
        if ( ! is_string( $date ) || '' === $date ) {
            return null;
        }

        $server_time = strtotime( $date );
        if ( false === $server_time ) {
            return null;
        }

        // The Date header is stamped between sending and receiving: compare with the
        // midpoint, so a slow response does not look like clock skew.
        $received_at = null === $received_at ? $sent_at : max( $sent_at, $received_at );
        $midpoint    = intdiv( $sent_at + $received_at, 2 );

        $skew = $server_time - $midpoint;

        // A request slower than the tolerance gives no reliable measurement.
        if ( ( $received_at - $sent_at ) > ApiClient::CLOCK_TOLERANCE ) {
            return null;
        }
        set_transient( self::CLOCK_SKEW_TRANSIENT, $skew, DAY_IN_SECONDS );

        return $skew;
    }

    /**
     * Log text with secrets masked: the callback key (the profile response carries it) and
     * the order key in a return URL (?key=wc_order_…). The log is what a merchant sends to support.
     */
    public static function mask_secrets( string $raw ): string {
        $raw = (string) preg_replace(
            '/("(?:callback_key|callback_key_secret|callback_secret)"\s*:\s*")[^"]*(")/',
            '$1***$2',
            $raw
        );

        return (string) preg_replace( '/([?&]key=)[^&"\s#\\\\]+/', '$1***', $raw );
    }

    private function log( string $message ): void {
        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->info( $message, [ 'source' => 'cryptoway-payments' ] );
        }
    }

    /**
     * Log the full request and response, only when WooCommerce's log threshold is Debug
     * (WooCommerce → Status → Logs → Settings, or WC_LOG_THRESHOLD). The default threshold
     * keeps every level, which would pile up request dumps on a busy store.
     */
    private function log_debug( string $message ): void {
        if ( ! function_exists( 'wc_get_logger' ) || ! self::debug_requested() ) {
            return;
        }

        wc_get_logger()->debug( $message, [ 'source' => 'cryptoway-payments' ] );
    }

    /** Whether WooCommerce's log level threshold is explicitly Debug. */
    private static function debug_requested(): bool {
        $threshold = defined( 'WC_LOG_THRESHOLD' )
            ? (string) WC_LOG_THRESHOLD
            : (string) get_option( 'woocommerce_logs_level_threshold', 'none' );

        return 'debug' === strtolower( trim( $threshold ) );
    }
}
