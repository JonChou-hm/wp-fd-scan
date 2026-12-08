<?php
/**
 * Lesuto Chameleon Commerce — Domain Verification
 *
 * Handles automatic domain verification with the Lesuto Admin
 * so merchants don't need to set up DNS records manually for WordPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Domain {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // REST endpoint for health checks from Lesuto Admin
        add_action( 'rest_api_init', [ $this, 'register_endpoints' ] );
    }

    /**
     * Maximum allowed clock skew (seconds) on a verify challenge timestamp.
     * Older challenges are rejected so a leaked Authorization header can't
     * be replayed indefinitely.
     */
    const VERIFY_TIMESTAMP_SKEW_SECONDS = 300;

    /**
     * Register REST API endpoints.
     */
    public function register_endpoints(): void {
        // Health check — public liveness only. Returns no siteKey, webhook secret, or other credentials.
        register_rest_route( 'lesuto-chameleon/v1', '/health', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'health_check' ],
            'permission_callback' => '__return_true',
        ] );

        // Domain verification — HMAC of timestamp with siteKey is required in permission_callback.
        register_rest_route( 'lesuto-chameleon/v1', '/verify', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'verify_callback' ],
            'permission_callback' => [ $this, 'verify_permission' ],
            'args'                => [
                'timestamp' => [
                    'required'          => true,
                    'type'              => 'integer',
                    'sanitize_callback' => 'absint',
                ],
                'signature' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                    'validate_callback' => function ( $value ) {
                        return is_string( $value ) && strlen( $value ) === 64;
                    },
                ],
            ],
        ] );
    }

    /**
     * Health check endpoint.
     * Returns non-sensitive plugin liveness data only. NEVER include the
     * siteKey, webhook secret, or any other credential — this endpoint is
     * public.
     */
    public function health_check(): \WP_REST_Response {
        $is_connected = Lesuto_Settings::is_connected();

        return new \WP_REST_Response( [
            'status'  => $is_connected ? 'active' : 'inactive',
            'version' => LESUTO_VERSION,
            'domain'  => self::get_site_domain(),
        ] );
    }

    /**
     * HMAC permission for /verify. Caller signs unix timestamp with the siteKey:
     * signature = hex(HMAC-SHA256(siteKey, "<timestamp>")).
     */
    public function verify_permission( \WP_REST_Request $request ): bool {
        $timestamp = (int) $request->get_param( 'timestamp' );
        $signature = (string) $request->get_param( 'signature' );
        if ( $timestamp <= 0 || $signature === '' ) {
            return false;
        }

        $site_key = Lesuto_Settings::get_site_key();
        if ( $site_key === '' ) {
            return false;
        }

        $skew = abs( time() - $timestamp );
        if ( $skew > self::VERIFY_TIMESTAMP_SKEW_SECONDS ) {
            return false;
        }

        $expected = hash_hmac( 'sha256', (string) $timestamp, $site_key );
        return hash_equals( $expected, $signature );
    }

    /**
     * Verification callback. Permission already validated HMAC; this records verified state.
     */
    public function verify_callback( \WP_REST_Request $request ): \WP_REST_Response {
        update_option( 'lesuto_domain_verified', true );

        return new \WP_REST_Response( [
            'verified' => true,
            'domain'   => self::get_site_domain(),
        ] );
    }

    /**
     * Attempt domain verification with Lesuto Admin.
     * Called during plugin connection.
     */
    public static function verify_domain( string $site_key ): bool {
        $domain  = self::get_site_domain();
        // Domain verification uses the Shop API via the gateway (deploymentConfig is a Shop API query)
        $api_url = Lesuto_API::get_api_url();

        // Call the Lesuto Admin to verify this domain
        // This is a lightweight ping — the Admin will check if a ChannelDomain
        // with usage=WORDPRESS exists for this domain
        $token = (string) get_option( 'lesuto_channel_token', '' );
        $response = wp_remote_post( $api_url, [
            'headers' => [
                'Content-Type'  => 'application/json',
                'vendure-token' => $token,
            ],
            'body'    => wp_json_encode( [
                'query'     => '
                    query($siteKey: String!) {
                        deploymentConfig(siteKey: $siteKey) {
                            allowedDomains
                        }
                    }
                ',
                'variables' => [ 'siteKey' => $site_key ],
            ] ),
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) {
            update_option( 'lesuto_domain_verified', false );
            return false;
        }

        $data    = json_decode( wp_remote_retrieve_body( $response ), true );
        $domains = $data['data']['deploymentConfig']['allowedDomains'] ?? [];
        if ( ! is_array( $domains ) ) {
            $domains = [];
        }

        $verified = self::host_matches_allowlist( $domain, $domains );

        update_option( 'lesuto_domain_verified', $verified );
        return $verified;
    }

    /**
     * Two-label public suffixes merchants register under, so brand.co.uk is a root domain. Same
     * list as admin TWO_LABEL_SUFFIXES and the Go gateway (shared domain-allowlist sync test).
     */
    private const ROOT_TWO_LABEL_SUFFIXES = [
        'co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk',
        'com.au', 'net.au', 'org.au', 'co.nz', 'net.nz', 'org.nz',
        'co.jp', 'ne.jp', 'or.jp', 'co.kr', 'or.kr', 'co.in', 'net.in', 'org.in', 'firm.in',
        'co.za', 'org.za', 'com.br', 'net.br', 'com.mx', 'com.ar', 'com.co', 'com.pe',
        'com.sg', 'com.my', 'com.hk', 'com.tw', 'com.cn', 'com.ph', 'co.th', 'in.th',
        'co.id', 'co.il', 'com.tr', 'com.sa', 'com.eg', 'com.ng', 'co.ke', 'com.pk',
        'com.vn', 'com.ua', 'com.pl', 'co.at', 'or.at',
    ];

    /** True for brand.com or brand.co.uk, false for shop.brand.com. */
    public static function is_root_domain( string $host ): bool {
        $labels = explode( '.', $host );
        if ( in_array( '', $labels, true ) ) {
            return false;
        }
        if ( count( $labels ) === 2 ) {
            return true;
        }
        return count( $labels ) === 3 && in_array( $labels[1] . '.' . $labels[2], self::ROOT_TWO_LABEL_SUFFIXES, true );
    }

    /**
     * Same host matching as the API gateway: scheme/path/port stripped; each row allows exactly
     * its own host, plus the www twin of a root domain. www.brand.com never allows brand.com and
     * brand.com never allows shop.brand.com. Staff-entered '*' and '*.brand.com' rows stay wildcards.
     *
     * @param string   $host    Bare hostname from this WordPress site.
     * @param string[] $domains Command Center authorized-domain rows.
     */
    public static function host_matches_allowlist( string $host, array $domains ): bool {
        $check = strtolower( trim( $host ) );
        if ( $check === '' ) {
            return false;
        }
        foreach ( $domains as $raw ) {
            $allowed = strtolower( trim( (string) $raw ) );
            if ( $allowed === '' ) {
                continue;
            }
            if ( $allowed === '*' ) {
                return true;
            }
            $allowed = preg_replace( '#^https?://#', '', $allowed );
            $allowed = explode( '/', $allowed )[0];
            $allowed = explode( ':', $allowed )[0];
            if ( $allowed === '' ) {
                continue;
            }
            if ( str_starts_with( $allowed, '*.' ) ) {
                $suffix = substr( $allowed, 2 );
                if ( $suffix !== '' && ( $check === $suffix || str_ends_with( $check, '.' . $suffix ) ) ) {
                    return true;
                }
                continue;
            }
            if ( $check === $allowed ) {
                return true;
            }
            if ( self::is_root_domain( $allowed ) && $check === 'www.' . $allowed ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get the site's domain (without protocol).
     */
    public static function get_site_domain(): string {
        $url = get_site_url();
        return wp_parse_url( $url, PHP_URL_HOST ) ?: '';
    }
}
