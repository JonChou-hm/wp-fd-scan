<?php
/**
 * Lesuto Chameleon Commerce — Country Detection
 *
 * Same rule as Hub: only show the shopper's region pool. Artisan US, UK, and
 * AU furniture must not mix on one rail.
 *
 * Priority (the SDK's order, chameleon-modules shared/storefront-country.ts): a marked cookie
 * (shopper pick or profile) > Cloudflare Geo-IP > a leftover cookie > merchant site default.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Country {

    const COOKIE_NAME   = 'lesuto_country';
    /** Why the cookie holds its value: picked | profile | pick (older SDKs); none = leftover. */
    const SOURCE_COOKIE = 'lesuto_country_src';
    const COOKIE_EXPIRY = 30 * DAY_IN_SECONDS; // 30 days

    /**
     * Detect the shopping country for this request.
     *
     * @return string Uppercase ISO 3166-1 alpha-2 code, or empty string.
     */
    public static function detect(): string {
        $cookie = self::cookie_country();
        if ( $cookie !== '' && self::cookie_is_marked() ) {
            return $cookie;
        }

        $geo = self::detect_geo();
        if ( $geo !== '' ) {
            return $geo;
        }

        if ( $cookie !== '' ) {
            return $cookie;
        }

        return self::store_default();
    }

    /** Upper-case ISO alpha-2, or '' (Cloudflare XX / T1 and the like included). */
    public static function normalize( string $raw ): string {
        $code = strtoupper( trim( $raw ) );
        if ( ! preg_match( '/^[A-Z]{2}$/', $code ) || in_array( $code, [ 'XX', 'T1', 'A1', 'A2', 'EU', 'AP' ], true ) ) {
            return '';
        }
        return $code;
    }

    /** The raw country cookie value ('' when unset). */
    public static function cookie_value(): string {
        return self::cookie_country();
    }

    private static function cookie_is_marked(): bool {
        $source = isset( $_COOKIE[ self::SOURCE_COOKIE ] ) ? strtolower( sanitize_text_field( wp_unslash( $_COOKIE[ self::SOURCE_COOKIE ] ) ) ) : '';
        return in_array( $source, [ 'picked', 'profile', 'pick' ], true );
    }

    /**
     * Store the detected country without marking it as a pick (live Geo-IP still beats it),
     * so page caches can key on the cookie from the next page on.
     */
    public static function remember( string $country_code ): void {
        $code = self::normalize( $country_code );
        if ( $code !== '' && ! headers_sent() ) {
            setcookie( self::COOKIE_NAME, $code, time() + self::COOKIE_EXPIRY, '/', '', is_ssl(), false );
            $_COOKIE[ self::COOKIE_NAME ] = $code;
        }
    }

    /**
     * Merchant-configured default (Lightsail / non-Cloudflare hosts).
     * Used for sitemaps and first-visit catalog so bots and new shoppers
     * see the store's own country, not the crawler's.
     */
    public static function store_default(): string {
        $default = strtoupper( sanitize_text_field( (string) get_option( 'lesuto_default_country', '' ) ) );
        if ( strlen( $default ) === 2 && $default !== 'XX' && $default !== 'T1' ) {
            return $default;
        }
        return '';
    }

    /**
     * Live catalog country (shortcodes, search, product grids).
     * Sitemaps stay on store_default() so crawlers see the store catalog.
     */
    public static function for_catalog(): string {
        return self::detect();
    }

    /**
     * Visitor Geo-IP for SDK lesutoConfig.detectedCountry.
     */
    public static function detect_geo(): string {
        $cf_country = '';
        if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
            $cf_country = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) );
        }
        if ( $cf_country && strlen( $cf_country ) === 2 && $cf_country !== 'XX' && $cf_country !== 'T1' ) {
            return strtoupper( $cf_country );
        }
        return '';
    }

    /**
     * Two-letter country from the shopper cookie.
     */
    private static function cookie_country(): string {
        foreach ( [ self::COOKIE_NAME, 'lcc_country' ] as $name ) {
            if ( empty( $_COOKIE[ $name ] ) ) {
                continue;
            }
            $cookie = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
            if ( strlen( $cookie ) === 2 ) {
                $code = strtoupper( $cookie );
                if ( $code !== 'XX' && $code !== 'T1' ) {
                    return $code;
                }
            }
        }
        return '';
    }

    /**
     * Set the customer's country preference cookie.
     * Called via AJAX when user selects a country.
     */
    public static function set_preference( string $country_code ): void {
        $code = self::normalize( sanitize_text_field( $country_code ) );
        if ( $code !== '' ) {
            if ( ! headers_sent() ) {
                setcookie( self::COOKIE_NAME, $code, time() + self::COOKIE_EXPIRY, '/', '', is_ssl(), false );
                // Marked as a pick, so live Geo-IP does not override it (same as the SDK).
                setcookie( self::SOURCE_COOKIE, 'picked', time() + self::COOKIE_EXPIRY, '/', '', is_ssl(), false );
            }
            $_COOKIE[ self::COOKIE_NAME ]   = $code;
            $_COOKIE[ self::SOURCE_COOKIE ] = 'picked';
        }
    }

    /**
     * Clear the country preference (revert to store default).
     */
    public static function clear_preference(): void {
        setcookie( self::COOKIE_NAME, '', time() - 3600, '/' );
        setcookie( self::SOURCE_COOKIE, '', time() - 3600, '/' );
        unset( $_COOKIE[ self::COOKIE_NAME ], $_COOKIE[ self::SOURCE_COOKIE ] );
    }

    /**
     * Register AJAX handlers for the country selector.
     */
    public static function register_ajax(): void {
        add_action( 'wp_ajax_lesuto_set_country', [ __CLASS__, 'ajax_set_country' ] );
        add_action( 'wp_ajax_nopriv_lesuto_set_country', [ __CLASS__, 'ajax_set_country' ] );
    }

    /**
     * AJAX handler for setting country preference.
     */
    public static function ajax_set_country(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        $country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';

        if ( empty( $country ) ) {
            self::clear_preference();
        } else {
            self::set_preference( $country );
        }

        Lesuto_Brand_Site::reset();
        wp_send_json_success( [ 'country' => self::detect() ] );
    }
}
