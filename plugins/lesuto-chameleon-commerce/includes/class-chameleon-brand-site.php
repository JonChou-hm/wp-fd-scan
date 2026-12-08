<?php
/**
 * Lesuto Chameleon Commerce — One brand website, many countries
 *
 * Multi-country plan, Phase 6 (D6). A brand's WordPress site is connected to one store (its
 * home country). Each visitor shops in the brand's store for their own country: catalog and
 * cart calls use that store's channel token, while the site itself (site key, pages, blog,
 * analytics website id) stays the connected store's.
 *
 * The country list comes from the Shop API (`brandSiteCountries`); `choose()` ports
 * chooseBrandSiteChannel from shared/contracts/brand-site-country.ts, and the cases in
 * tests/brand-site-harness.php mirror that contract's tests.
 *
 * Also: hreflang per country (`?country=` urls), the fallback notice for visitors whose
 * country has no store, and page caches that vary by the country cookie.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Brand_Site {

    const TRANSIENT_PREFIX = 'lesuto_brand_site_';
    const TTL              = 60;
    const COUNTRY_PARAM    = 'country';

    /** @var array<string, mixed>|null|false Per request: false = not loaded yet. */
    private static $site = false;
    /** @var array<string, string>|null|false */
    private static $choice = false;

    public static function register(): void {
        add_action( 'init', [ __CLASS__, 'apply_country_param' ], 1 );
        add_action( 'send_headers', [ __CLASS__, 'send_cache_headers' ] );
        add_action( 'wp_head', [ __CLASS__, 'render_hreflang' ], 2 );
        add_action( 'wp_body_open', [ __CLASS__, 'render_notice' ] );
        add_filter( 'rocket_cache_dynamic_cookies', [ __CLASS__, 'vary_cookies' ] );
        add_filter( 'litespeed_vary_cookies', [ __CLASS__, 'vary_cookies' ] );
    }

    /** Forget the per-request state (tests, and after the country changes mid-request). */
    public static function reset(): void {
        self::$site   = false;
        self::$choice = false;
    }

    /**
     * The brand's country stores for the connected store, or null when it is not a brand
     * country. Cached for a minute; a failed lookup is not cached and reads as null, so the
     * visitor stays on the connected store.
     *
     * @return array<string, mixed>|null
     */
    public static function countries(): ?array {
        if ( self::$site !== false ) {
            return self::$site;
        }
        $token = Lesuto_API::site_channel_token();
        if ( $token === '' ) {
            return self::$site = null;
        }
        $key    = self::TRANSIENT_PREFIX . md5( $token );
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) {
            return self::$site = ( ! empty( $cached['none'] ) ? null : $cached );
        }
        $data = Lesuto_API::graphql(
            'query { brandSiteCountries { homeCountryCode homeChannelToken closedCountryCodes exclusiveCountryCodes
                countries { countryCode channelToken currencyCode languageCode status } } }',
            [],
            $token
        );
        if ( ! is_array( $data ) || ! array_key_exists( 'brandSiteCountries', $data ) ) {
            return self::$site = null;
        }
        $site = self::valid_site( $data['brandSiteCountries'] ) ? $data['brandSiteCountries'] : null;
        set_transient( $key, $site ?? [ 'none' => true ], self::TTL );
        return self::$site = $site;
    }

    private static function valid_site( $site ): bool {
        return is_array( $site ) && is_string( $site['homeChannelToken'] ?? null )
            && is_array( $site['countries'] ?? null ) && is_array( $site['closedCountryCodes'] ?? null )
            && is_array( $site['exclusiveCountryCodes'] ?? null );
    }

    /**
     * The store a visitor from $visitor shops in: channelToken, storeCountryCode,
     * visitorCountryCode and outcome (home | country | not_sold | closed | exclusive).
     *
     * @param array<string, mixed> $site
     * @return array<string, string>
     */
    public static function choose( array $site, string $visitor ): array {
        $visitor = Lesuto_Country::normalize( $visitor );
        $home    = static function ( string $outcome ) use ( $site, $visitor ): array {
            return [
                'channelToken'       => (string) $site['homeChannelToken'],
                'storeCountryCode'   => (string) $site['homeCountryCode'],
                'visitorCountryCode' => $visitor,
                'outcome'            => $outcome,
            ];
        };
        if ( $visitor === '' ) {
            return $home( 'home' );
        }
        if ( in_array( $visitor, $site['exclusiveCountryCodes'], true ) ) {
            return $home( 'exclusive' );
        }
        if ( in_array( $visitor, $site['closedCountryCodes'], true ) ) {
            return $home( 'closed' );
        }
        foreach ( $site['countries'] as $store ) {
            if ( ( $store['countryCode'] ?? '' ) !== $visitor ) {
                continue;
            }
            if ( ( $store['status'] ?? '' ) !== 'open' ) {
                break;
            }
            if ( $store['channelToken'] === $site['homeChannelToken'] ) {
                return $home( 'home' );
            }
            return [
                'channelToken'       => (string) $store['channelToken'],
                'storeCountryCode'   => (string) $store['countryCode'],
                'visitorCountryCode' => $visitor,
                'outcome'            => 'country',
            ];
        }
        return $home( $visitor === $site['homeCountryCode'] ? 'home' : 'not_sold' );
    }

    /** This visitor's store on a brand website, null elsewhere. @return array<string, string>|null */
    public static function choice(): ?array {
        if ( self::$choice !== false ) {
            return self::$choice;
        }
        $site = self::countries();
        return self::$choice = $site ? self::choose( $site, Lesuto_Country::detect() ) : null;
    }

    /** Countries the brand sells in. @return string[] */
    public static function open_countries( array $site ): array {
        $codes = [];
        foreach ( $site['countries'] as $store ) {
            if ( ( $store['status'] ?? '' ) === 'open' ) {
                $codes[] = (string) $store['countryCode'];
            }
        }
        sort( $codes );
        return $codes;
    }

    /**
     * hreflang links for one page: one per country the brand sells in plus x-default.
     *
     * @return array<int, array{hreflang: string, href: string}>
     */
    public static function hreflang_links( array $site, string $page_url ): array {
        $links = [];
        foreach ( $site['countries'] as $store ) {
            if ( ( $store['status'] ?? '' ) !== 'open' ) {
                continue;
            }
            $lang = strtolower( preg_split( '/[-_]/', (string) ( $store['languageCode'] ?? 'en' ) )[0] );
            if ( ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
                $lang = 'en';
            }
            $links[ $store['countryCode'] ] = [
                'hreflang' => $lang . '-' . $store['countryCode'],
                'href'     => self::with_country( $page_url, (string) $store['countryCode'] ),
            ];
        }
        if ( count( $links ) < 2 ) {
            return [];
        }
        ksort( $links );
        $links   = array_values( $links );
        $links[] = [ 'hreflang' => 'x-default', 'href' => self::with_country( $page_url, '' ) ];
        return $links;
    }

    /** $url with ?country= set to $code ('' removes it); other parameters kept. */
    public static function with_country( string $url, string $code ): string {
        $parts = wp_parse_url( $url );
        $query = [];
        if ( ! empty( $parts['query'] ) ) {
            parse_str( $parts['query'], $query );
        }
        unset( $query[ self::COUNTRY_PARAM ] );
        if ( $code !== '' ) {
            $query[ self::COUNTRY_PARAM ] = $code;
        }
        $base = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' )
            . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . ( $parts['path'] ?? '/' );
        return $query ? $base . '?' . http_build_query( $query ) : $base;
    }

    /** The fallback notice text, null when the visitor shops in their own country's store. */
    public static function notice_text( array $choice ): ?string {
        if ( in_array( $choice['outcome'], [ 'home', 'country' ], true ) || $choice['visitorCountryCode'] === '' ) {
            return null;
        }
        $visitor = self::country_name( $choice['visitorCountryCode'] );
        $store   = self::country_name( $choice['storeCountryCode'] );
        switch ( $choice['outcome'] ) {
            case 'exclusive':
                return "Our products are sold in {$visitor} by a local distributor. You're viewing our {$store} store, which doesn't sell to {$visitor}.";
            case 'closed':
                return "Orders from {$visitor} aren't open yet. You're viewing our {$store} store.";
            default:
                return "We don't ship to {$visitor} yet. You're viewing our {$store} store.";
        }
    }

    public static function country_name( string $code ): string {
        if ( class_exists( 'Locale' ) ) {
            $name = \Locale::getDisplayRegion( '-' . $code, 'en' );
            if ( is_string( $name ) && $name !== '' && $name !== $code ) {
                return $name;
            }
        }
        return $code;
    }

    /** `?country=KE` (hreflang and notice links) is a shopper pick, like the SDK's selector. */
    public static function apply_country_param(): void {
        $code = Lesuto_Country::normalize( isset( $_GET[ self::COUNTRY_PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::COUNTRY_PARAM ] ) ) : '' );
        if ( $code !== '' ) {
            Lesuto_Country::set_preference( $code );
            self::reset();
        }
    }

    /**
     * A brand website's pages depend on the visitor's country. Page caches key on the country
     * cookie (WP Rocket and LiteSpeed through their filters, others through Vary), so a page is
     * cached only when the cookie names the country it was rendered for (detect()). A visitor
     * without the cookie, or with a leftover cookie that live Geo-IP overrode, gets an uncached
     * page and the cookie of the country they see, so the next page is keyed right.
     */
    public static function send_cache_headers(): void {
        if ( ! self::countries() ) {
            return;
        }
        header( 'Vary: Cookie', false );
        $country = Lesuto_Country::detect();
        $keyed   = isset( $_COOKIE[ Lesuto_Country::COOKIE_NAME ] )
            ? Lesuto_Country::normalize( sanitize_text_field( wp_unslash( $_COOKIE[ Lesuto_Country::COOKIE_NAME ] ) ) )
            : '';
        if ( $keyed === '' || $keyed !== $country ) {
            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                define( 'DONOTCACHEPAGE', true );
            }
            if ( $country !== '' ) {
                Lesuto_Country::remember( $country );
            }
        }
    }

    /** @param string[] $cookies */
    public static function vary_cookies( $cookies ): array {
        $cookies   = is_array( $cookies ) ? $cookies : [];
        $cookies[] = Lesuto_Country::COOKIE_NAME;
        return array_values( array_unique( $cookies ) );
    }

    /**
     * This page's url: the site's scheme and host with the request's path and query.
     * REQUEST_URI already holds a subdirectory install's path, so home_url( REQUEST_URI ) would
     * print it twice (/blog/blog/shop/).
     */
    private static function current_url(): string {
        $home = wp_parse_url( home_url( '/' ) );
        $path = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
        return ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' )
            . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $path, '/' );
    }

    public static function render_hreflang(): void {
        $site = self::countries();
        if ( ! $site ) {
            return;
        }
        foreach ( self::hreflang_links( $site, self::current_url() ) as $link ) {
            echo '<link rel="alternate" hreflang="' . esc_attr( $link['hreflang'] ) . '" href="' . esc_url( $link['href'] ) . '" />' . "\n";
        }
    }

    public static function render_notice(): void {
        $site   = self::countries();
        $choice = self::choice();
        $text   = $choice ? self::notice_text( $choice ) : null;
        if ( ! $site || ! $text ) {
            return;
        }
        $links = [];
        $open  = self::open_countries( $site );
        if ( count( $open ) > 1 ) {
            $page = self::current_url();
            foreach ( $open as $code ) {
                // This page with the rest of its query kept (a bare `?country=` drops it).
                $links[] = '<a href="' . esc_url( self::with_country( $page, $code ) ) . '" style="color:inherit;text-decoration:underline">'
                    . esc_html( self::country_name( $code ) ) . '</a>';
            }
        }
        echo '<div role="status" data-brand-site-notice="' . esc_attr( $choice['outcome'] ) . '" style="padding:8px 16px;text-align:center;font-size:14px;background:#fffbeb;color:#78350f;border-bottom:1px solid #fcd34d">'
            . esc_html( $text )
            . ( $links ? ' ' . esc_html__( 'Shop in:', 'lesuto-chameleon-commerce' ) . ' ' . implode( ', ', $links ) : '' )
            . '</div>';
    }
}
