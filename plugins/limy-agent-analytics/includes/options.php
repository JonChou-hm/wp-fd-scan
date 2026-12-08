<?php
namespace LimyAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Plugin settings backed by a single WP option row.
 *
 * Implements ArrayAccess so callers can read settings naturally:
 *   $cfg['active']        — read a flag
 *   $cfg['credential']    — auto-decrypts the API key
 *   $cfg->option()        — full settings array
 *   $cfg->save( $input )  — sanitize and persist form data
 */
class Configuration implements \ArrayAccess {

    private $store_key = 'limy_analytics_config';
    private $data;
    private $cached_key;

    public function __construct() {
        $this->reload();
    }

    public function reload() {
        $this->cached_key = null;
        $this->data       = wp_parse_args( get_option( $this->store_key, [] ), self::schema() );
    }

    /**
     * Default settings — the single source of truth.
     */
    public static function schema() {
        return [
            'active'             => false,
            'credential'         => '',
            'collector_url'      => LIMY_AGENTIC_ANALYTICS_API_ENDPOINT,
            'dispatch_limit'     => 400,
            'dispatch_frequency' => 60,
            'masked_params'      => 'password,pass,pwd,token,secret,key,auth,code,session,sid,nonce,otp,email,phone,card,cc,ssn',
            'ignore_dashboard'   => true,
            'ignore_scheduled'   => true,
            'ignore_xhr'         => true,
            'ignore_api'         => false,
            'excluded_routes'    => "wp-admin/*\nwp-login.php\nwp-cron.php\nwp-json/wp/v2/users*\nadmin-ajax.php",
        ];
    }

    // ------------------------------------------------------------------
    //  ArrayAccess — allows $cfg['key'] syntax
    // ------------------------------------------------------------------

    #[\ReturnTypeWillChange]
    public function offsetGet( $key ) {
        if ( $key === 'credential' ) {
            return $this->resolve_credential();
        }
        return $this->data[ $key ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists( $key ): bool {
        return array_key_exists( $key, $this->data );
    }

    #[\ReturnTypeWillChange]
    public function offsetSet( $key, $value ): void {
        $this->data[ $key ] = $value;
        update_option( $this->store_key, $this->data );
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset( $key ): void {
        unset( $this->data[ $key ] );
    }

    // ------------------------------------------------------------------
    //  Convenience accessors (kept for backward compat inside the plugin)
    // ------------------------------------------------------------------

    /**
     * Read a single key or the full array.
     */
    public function option( $key = null, $fallback = null ) {
        if ( $key === null ) {
            return $this->data;
        }
        return $this[ $key ] ?? $fallback;
    }

    /**
     * Refresh from DB — alias kept for Dispatcher.
     */
    public function refresh() {
        $this->reload();
    }

    /**
     * Sanitize form input and persist.
     */
    public function save( array $input ) {
        $clean      = $this->sanitize( $input );
        $this->data = wp_parse_args( $clean, self::schema() );
        return update_option( $this->store_key, $this->data );
    }

    // ------------------------------------------------------------------
    //  API credential — encrypted at rest
    // ------------------------------------------------------------------

    public function resolve_credential() {
        if ( $this->cached_key !== null ) {
            return $this->cached_key;
        }

        if ( defined( 'LIMY_ANALYTICS_API_KEY' ) ) {
            $this->cached_key = LIMY_ANALYTICS_API_KEY;
        } elseif ( defined( 'LIMY_AGENTIC_ANALYTICS_API_KEY' ) ) {
            $this->cached_key = LIMY_AGENTIC_ANALYTICS_API_KEY;
        } else {
            $raw              = $this->data['credential'] ?? '';
            $this->cached_key = $this->is_sealed( $raw ) ? $this->unseal( $raw ) : $raw;
        }

        return $this->cached_key;
    }

    /**
     * Convenience aliases used by other classes.
     */
    public function fetch_api_credential() {
        return $this->resolve_credential();
    }

    public function api_key_configured() {
        return $this->resolve_credential() !== '';
    }

    public function redacted_api_key() {
        $key = $this->resolve_credential();
        if ( $key === '' ) {
            return '';
        }
        $len = strlen( $key );
        return $len <= 4
            ? str_repeat( '*', $len )
            : str_repeat( '*', $len - 4 ) . substr( $key, -4 );
    }

    // ------------------------------------------------------------------
    //  Encryption (libsodium secretbox)
    // ------------------------------------------------------------------

    public function seal( $plaintext ) {
        if ( $this->is_sealed( $plaintext ) ) {
            return $plaintext;
        }
        if ( ! function_exists( 'sodium_crypto_secretbox' ) || ! defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
            return $plaintext;
        }
        try {
            $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->derive_key() );
            return 'lk:' . base64_encode( $nonce . $cipher );
        } catch ( \Exception $e ) {
            return $plaintext;
        }
    }

    private function unseal( $blob ) {
        if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || ! defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
            return $blob;
        }
        try {
            $decoded = base64_decode( substr( $blob, 3 ) );
            $nonce   = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $cipher  = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
            $result  = sodium_crypto_secretbox_open( $cipher, $nonce, $this->derive_key() );
            return $result !== false ? $result : '';
        } catch ( \Exception $e ) {
            return '';
        }
    }

    private function is_sealed( $val ) {
        return is_string( $val ) && strpos( $val, 'lk:' ) === 0;
    }

    private function derive_key() {
        $parts  = array_filter( [
            defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : null,
            defined( 'LOGGED_IN_KEY' )  ? LOGGED_IN_KEY  : null,
            defined( 'AUTH_KEY' )       ? AUTH_KEY        : null,
        ] );
        $secret = implode( '|', $parts ) ?: get_option( 'limy_analytics_site_uuid', 'limy-fallback' );
        $length = defined( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES' ) ? SODIUM_CRYPTO_SECRETBOX_KEYBYTES : 32;

        return substr( hash_hmac( 'sha256', 'limy-analytics-seal', $secret, true ), 0, $length );
    }

    // ------------------------------------------------------------------
    //  Input sanitisation
    // ------------------------------------------------------------------

    private function sanitize( $input ) {
        $out = [];

        // Booleans.
        foreach ( [ 'active', 'ignore_dashboard', 'ignore_scheduled', 'ignore_xhr', 'ignore_api' ] as $flag ) {
            $out[ $flag ] = ! empty( $input[ $flag ] );
        }

        // Strings.
        $text_fields = [
            'credential'      => 'sanitize_text_field',
            'collector_url'   => 'esc_url_raw',
            'masked_params'   => 'sanitize_text_field',
            'excluded_routes' => 'sanitize_textarea_field',
        ];
        foreach ( $text_fields as $field => $sanitizer ) {
            if ( isset( $input[ $field ] ) ) {
                $out[ $field ] = $sanitizer( wp_unslash( $input[ $field ] ) );
            }
        }

        // Integers with bounds.
        $int_fields = [
            'dispatch_limit'     => [ 50, 1000, 400 ],
            'dispatch_frequency' => [ 30, 600, 60 ],
        ];
        foreach ( $int_fields as $field => list( $min, $max, $default ) ) {
            $out[ $field ] = isset( $input[ $field ] )
                ? min( $max, max( $min, (int) wp_unslash( $input[ $field ] ) ) )
                : $default;
        }

        return $out;
    }
}
