<?php
/**
 * Merchant-controlled URL bases for Lesuto product, collection, and brand views.
 *
 * Owns: option names and defaults, base validation, the one-time upgrade-safe migration,
 * rewrite rules, the "never override a real WordPress page" request filter, and the
 * routing entries handed to the SDK. Nothing else in the plugin hard-codes
 * /product/, /collections/, or /brands/.
 *
 * @package Lesuto_Chameleon_Commerce
 */

defined( 'ABSPATH' ) || exit;

final class Lesuto_Routes {

    /** Route types. Each has lesuto_{type}_base and lesuto_{type}_routes_enabled. */
    public const TYPES = [ 'product', 'collection', 'brand' ];

    /** @var array<string, string> */
    public const DEFAULT_BASES = [
        'product'    => 'product',
        'collection' => 'collections',
        'brand'      => 'brands',
    ];

    /** Pages tab page key whose WordPress page is the landing for each type. */
    public const PAGE_KEYS = [
        'product'    => 'product',
        'collection' => 'collections',
        'brand'      => 'brands',
    ];

    public const SETTINGS_GROUP        = 'lesuto_settings';
    public const MIGRATED_OPTION       = 'lesuto_routes_migrated';
    public const AUTO_DISABLED_OPTION  = 'lesuto_routes_auto_disabled';
    private const LANDING_TRANSIENT    = 'lesuto_route_landings';
    private const MAX_BASE_LENGTH      = 64;
    private const MAX_BASE_SEGMENTS    = 3;

    /** Slugs that /product/{slug} must never treat as a catalog product. */
    private const PRODUCT_RESERVED = [ 'cart', 'login', 'checkout', 'account', 'addresses', 'search', 'product', 'collections', 'wishlist', 'favorites', 'sign-in' ];

    /** First path segments WordPress or the plugin already owns. */
    private const RESERVED_FIRST_SEGMENTS = [
        'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'wp-login-php', 'wp-signup', 'wp-activate',
        'feed', 'feeds', 'rss', 'rss-xml', 'comments', 'comment-page', 'embed', 'author', 'attachment', 'trackback',
        'xmlrpc-php', 'sitemap', 'sitemap-xml', 'robots-txt', 'page', 'search', 'cart', 'checkout', 'account',
        'login', 'sign-in', 'register', 'logout',
    ];

    public static function init(): void {
        add_filter( 'request', [ __CLASS__, 'filter_request' ], 5 );
        add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
        add_action( 'save_post_page', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'deleted_post', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'trashed_post', [ __CLASS__, 'bust_landing_cache' ] );
        add_action( 'updated_post_meta', [ __CLASS__, 'bust_landing_cache_on_meta' ], 10, 3 );
        add_action( 'added_post_meta', [ __CLASS__, 'bust_landing_cache_on_meta' ], 10, 3 );
        if ( class_exists( 'Lesuto_Blog_Route' ) ) {
            Lesuto_Blog_Route::init();
        }
    }

    // ---- Options ---------------------------------------------------------

    public static function option_base( string $type ): string {
        return 'lesuto_' . $type . '_base';
    }

    public static function option_enabled( string $type ): string {
        return 'lesuto_' . $type . '_routes_enabled';
    }

    public static function is_type( string $type ): bool {
        return in_array( $type, self::TYPES, true );
    }

    /**
     * Configured base path for a route type. Falls back to the default when the stored
     * value is missing or no longer valid.
     */
    public static function base( string $type ): string {
        if ( ! self::is_type( $type ) ) {
            return '';
        }
        $stored = self::normalize_base( (string) get_option( self::option_base( $type ), '' ) );
        if ( $stored !== '' && self::validate_base( $stored ) === '' ) {
            return $stored;
        }
        return self::DEFAULT_BASES[ $type ];
    }

    public static function enabled( string $type ): bool {
        if ( ! self::is_type( $type ) ) {
            return false;
        }
        return (string) get_option( self::option_enabled( $type ), '1' ) !== '0';
    }

    /**
     * URL path for one item (no host), or '' when the route is switched off.
     */
    public static function path( string $type, string $slug ): string {
        $slug = sanitize_title( $slug );
        if ( $slug === '' || ! self::enabled( $type ) ) {
            return '';
        }
        return '/' . self::base( $type ) . '/' . $slug;
    }

    /**
     * Absolute URL for one item, or '' when the route is switched off.
     */
    public static function url( string $type, string $slug ): string {
        $path = self::path( $type, $slug );
        if ( $path === '' ) {
            return '';
        }
        return user_trailingslashit( home_url( $path ) );
    }

    /**
     * Landing (index) URL for a route type, or '' when the route is off.
     */
    public static function index_url( string $type ): string {
        if ( ! self::enabled( $type ) ) {
            return '';
        }
        return user_trailingslashit( home_url( '/' . self::base( $type ) ) );
    }

    /**
     * Slugs that must never be treated as a catalog slug under any route.
     *
     * @return array<int, string>
     */
    public static function reserved_slugs(): array {
        $bases = [];
        foreach ( self::TYPES as $type ) {
            $bases[] = self::base( $type );
        }
        return array_values( array_unique( array_merge( self::PRODUCT_RESERVED, $bases ) ) );
    }

    // ---- Validation ------------------------------------------------------

    public static function normalize_base( string $raw ): string {
        $raw = strtolower( trim( $raw ) );
        return trim( $raw, "/ \t\n\r\0\x0B" );
    }

    /**
     * Validate a base path. Returns '' when valid, otherwise a short error message.
     */
    public static function validate_base( string $base ): string {
        if ( $base === '' ) {
            return __( 'Base path cannot be empty.', 'lesuto-chameleon-commerce' );
        }
        if ( strlen( $base ) > self::MAX_BASE_LENGTH ) {
            return __( 'Base path is too long.', 'lesuto-chameleon-commerce' );
        }
        $segments = explode( '/', $base );
        if ( count( $segments ) > self::MAX_BASE_SEGMENTS ) {
            return __( 'Base path can have at most three segments.', 'lesuto-chameleon-commerce' );
        }
        foreach ( $segments as $segment ) {
            if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $segment ) ) {
                return __( 'Use lowercase letters, numbers, and hyphens only. Separate segments with a single slash.', 'lesuto-chameleon-commerce' );
            }
        }
        $first = $segments[0];
        if ( in_array( $first, self::reserved_first_segments(), true ) ) {
            return sprintf(
                /* translators: %s: reserved path segment */
                __( '"%s" is reserved by WordPress or this plugin. Pick another base.', 'lesuto-chameleon-commerce' ),
                $first
            );
        }
        return '';
    }

    /**
     * @return array<int, string>
     */
    private static function reserved_first_segments(): array {
        $reserved = self::RESERVED_FIRST_SEGMENTS;
        foreach ( [ 'category_base' => 'category', 'tag_base' => 'tag' ] as $option => $fallback ) {
            $value      = self::normalize_base( (string) get_option( $option, '' ) );
            $reserved[] = $value !== '' ? explode( '/', $value )[0] : $fallback;
        }
        if ( function_exists( 'rest_get_url_prefix' ) ) {
            $reserved[] = rest_get_url_prefix();
        }
        return $reserved;
    }

    // ---- Settings (Pages tab, Permalinks section) ------------------------

    public static function register_settings(): void {
        foreach ( self::TYPES as $type ) {
            register_setting( self::SETTINGS_GROUP, self::option_base( $type ), [
                'type'              => 'string',
                'sanitize_callback' => static function ( $value ) use ( $type ) {
                    return self::sanitize_base_setting( $value, $type );
                },
                'default'           => self::DEFAULT_BASES[ $type ],
            ] );
            register_setting( self::SETTINGS_GROUP, self::option_enabled( $type ), [
                'type'              => 'string',
                'sanitize_callback' => static function ( $value ) {
                    return (string) $value === '0' ? '0' : '1';
                },
                'default'           => '1',
            ] );
        }
    }

    /**
     * Settings sanitizer. Invalid or colliding bases keep the previous value and report why.
     *
     * @param mixed $value
     */
    public static function sanitize_base_setting( $value, string $type ): string {
        $previous = self::base( $type );
        $base     = self::normalize_base( is_string( $value ) ? $value : '' );
        $error    = self::validate_base( $base );
        if ( $error === '' ) {
            foreach ( self::TYPES as $other ) {
                if ( $other !== $type && self::bases_overlap( self::posted_or_stored_base( $other ), $base ) ) {
                    $error = __( 'Each route needs its own base path, and one base cannot sit inside another.', 'lesuto-chameleon-commerce' );
                    break;
                }
            }
        }
        if ( $error !== '' ) {
            add_settings_error(
                self::option_base( $type ),
                self::option_base( $type ) . '_invalid',
                sprintf(
                    /* translators: 1: route type label, 2: reason */
                    __( '%1$s base not saved: %2$s', 'lesuto-chameleon-commerce' ),
                    self::type_label( $type ),
                    $error
                )
            );
            return $previous;
        }
        // A saved base replaces any older custom path override for the same route.
        if ( $type === 'product' ) {
            delete_option( 'lesuto_product_page_path' );
        } elseif ( $type === 'collection' ) {
            delete_option( 'lesuto_collection_page_path' );
        }
        return $base;
    }

    /**
     * Two bases overlap when they are equal or one is a path prefix of the other
     * (shop and shop/brands). A rule for the outer base would otherwise swallow the inner
     * route's landing URL.
     */
    public static function bases_overlap( string $a, string $b ): bool {
        return $a === $b || str_starts_with( $a . '/', $b . '/' ) || str_starts_with( $b . '/', $a . '/' );
    }

    /**
     * Base another route will have after this save (posted value wins over stored).
     */
    private static function posted_or_stored_base( string $type ): string {
        $field = self::option_base( $type );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php verifies the settings nonce before sanitizers run.
        if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $posted = self::normalize_base( wp_unslash( $_POST[ $field ] ) );
            if ( $posted !== '' && self::validate_base( $posted ) === '' ) {
                return $posted;
            }
        }
        return self::base( $type );
    }

    public static function type_label( string $type ): string {
        switch ( $type ) {
            case 'product':
                return __( 'Product', 'lesuto-chameleon-commerce' );
            case 'collection':
                return __( 'Collections', 'lesuto-chameleon-commerce' );
            case 'brand':
                return __( 'Brands', 'lesuto-chameleon-commerce' );
        }
        return $type;
    }

    // ---- Migration (upgrade-safe defaults) -------------------------------

    /**
     * One-time migration: fold the older lesuto_product_page_path / lesuto_collection_page_path
     * values into the new base options.
     *
     * Routes stay on when merchant pages already live under a base. filter_request() lets a
     * published page at <base>/<slug> win on every request, so an update never takes over a
     * merchant page. Switching the whole route off instead broke every catalog collection link
     * on sites whose /collections/ page has a few child pages.
     */
    public static function maybe_migrate(): void {
        // '1': 1.0.78/1.0.79 migration done; '2': routes restore done. Autoloaded, so the
        // steady state costs no query.
        $migrated = (string) get_option( self::MIGRATED_OPTION, '' );
        if ( $migrated === '2' ) {
            return;
        }
        if ( $migrated === '1' ) {
            self::restore_auto_disabled_routes();
            update_option( self::MIGRATED_OPTION, '2' );
            return;
        }

        $legacy = [
            'product'    => 'lesuto_product_page_path',
            'collection' => 'lesuto_collection_page_path',
        ];
        foreach ( $legacy as $type => $option ) {
            $parsed = self::base_from_legacy_path( (string) get_option( $option, '' ) );
            if ( $parsed === '' ) {
                continue;
            }
            if ( get_option( self::option_base( $type ), null ) === null ) {
                update_option( self::option_base( $type ), $parsed );
            }
            delete_option( $option );
        }

        update_option( self::MIGRATED_OPTION, '2' );
    }

    /**
     * Undo the 1.0.78 and 1.0.79 migration that switched a route off because child pages sat
     * under its base. A route still listed in that notice and still off goes back to its
     * default. After a dismissed notice the record is gone, so those routes stay as set; a
     * merchant who confirmed "off" without dismissing cannot be told apart and is restored
     * (their own pages still win at their addresses).
     */
    private static function restore_auto_disabled_routes(): void {
        $types = get_option( self::AUTO_DISABLED_OPTION, [] );
        if ( ! is_array( $types ) || ! $types ) {
            return;
        }
        foreach ( $types as $type ) {
            if ( is_string( $type ) && self::is_type( $type ) && (string) get_option( self::option_enabled( $type ), '' ) === '0' ) {
                delete_option( self::option_enabled( $type ) );
            }
        }
        delete_option( self::AUTO_DISABLED_OPTION );
    }

    /**
     * Base from a legacy path template like "/plans/:slug". Anything else (query strings,
     * absolute URLs, other shapes) stays a custom override and returns ''.
     */
    public static function base_from_legacy_path( string $path ): string {
        if ( ! preg_match( '#^/?([a-z0-9-]+(?:/[a-z0-9-]+){0,2})/:slug/?$#i', trim( $path ), $m ) ) {
            return '';
        }
        $base = self::normalize_base( $m[1] );
        return self::validate_base( $base ) === '' ? $base : '';
    }

    // ---- Rewrites --------------------------------------------------------

    /**
     * Rewrite rules for every enabled route. A rule's pagename is the page assigned to that
     * type on the Pages tab, else the page at the base path.
     */
    public static function register_rewrites(): void {
        add_rewrite_tag( '%lesuto_product_slug%', '([^/]+)' );
        add_rewrite_tag( '%lesuto_collection_slug%', '([^/]+)' );
        add_rewrite_tag( '%lesuto_brand_slug%', '([^/]+)' );

        $landings = self::landings();
        foreach ( self::TYPES as $type ) {
            if ( ! self::enabled( $type ) ) {
                continue;
            }
            $base  = self::base( $type );
            $guard = '';
            if ( $type === 'product' ) {
                $guard = '(?!' . implode( '$|', self::PRODUCT_RESERVED ) . '$)';
            }
            add_rewrite_rule(
                '^' . $base . '/' . $guard . '([^/]+)/?$',
                'index.php?pagename=' . $landings[ $type ] . '&lesuto_' . $type . '_slug=$matches[1]',
                'top'
            );
        }
        // Store blog articles (/<blog page>/<slug>/) register here so every caller gets them.
        if ( class_exists( 'Lesuto_Blog_Route' ) ) {
            Lesuto_Blog_Route::register_rewrites();
        }
    }

    /**
     * Landing pagename per type.
     *
     * @return array<string, string>
     */
    public static function landings(): array {
        $cached = get_transient( self::LANDING_TRANSIENT );
        if ( is_array( $cached ) && count( $cached ) === count( self::TYPES ) ) {
            return $cached;
        }
        $out = [];
        foreach ( self::TYPES as $type ) {
            $out[ $type ] = self::resolve_landing( $type );
        }
        set_transient( self::LANDING_TRANSIENT, $out, HOUR_IN_SECONDS );
        return $out;
    }

    private static function resolve_landing( string $type ): string {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $assigned = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'meta_key'       => '_lesuto_page_type',
            'meta_value'     => self::PAGE_KEYS[ $type ],
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        if ( ! empty( $assigned ) && $assigned[0] instanceof \WP_Post ) {
            $uri = get_page_uri( $assigned[0] );
            if ( is_string( $uri ) && $uri !== '' ) {
                return $uri;
            }
        }
        return self::base( $type );
    }

    /**
     * The route is on AND its landing page is published, so WordPress can serve
     * /<base>/<slug>. Before Set Up Store Pages runs there is no landing page, and
     * advertising the route made every product card link to a 404.
     */
    public static function serves( string $type ): bool {
        if ( ! self::enabled( $type ) ) {
            return false;
        }
        $landing = self::landings()[ $type ] ?? '';
        return $landing !== '' && self::has_published_page( $landing );
    }

    public static function bust_landing_cache(): void {
        delete_transient( self::LANDING_TRANSIENT );
    }

    /**
     * @param int    $meta_id    Unused.
     * @param int    $object_id  Unused.
     * @param string $meta_key
     */
    public static function bust_landing_cache_on_meta( $meta_id, $object_id, $meta_key ): void {
        if ( $meta_key === '_lesuto_page_type' ) {
            self::bust_landing_cache();
        }
    }

    /**
     * Value stored in lesuto_rewrite_version. Any change re-flushes rewrite rules on the next
     * request, so saving a base or switch (or reassigning a landing page) takes effect without
     * flushing mid-request after the rules were already registered.
     */
    public static function rewrite_signature(): string {
        $parts = [ LESUTO_VERSION ];
        $landings = self::landings();
        foreach ( self::TYPES as $type ) {
            $parts[] = $type . '=' . ( self::enabled( $type ) ? '1' : '0' ) . ':' . self::base( $type ) . ':' . $landings[ $type ];
        }
        if ( class_exists( 'Lesuto_Blog_Route' ) ) {
            $parts[] = Lesuto_Blog_Route::signature();
        }
        return LESUTO_VERSION . ':' . md5( implode( '|', $parts ) );
    }

    // ---- Never override a real page --------------------------------------

    /**
     * Runs on the parsed request. When a Lesuto slug var is set:
     *  - a published WordPress page at <base>/<slug> wins (the Lesuto var is dropped);
     *  - a collection or brand slug the catalog CONFIRMS it does not have falls through to
     *    WordPress, which serves a page if one exists and a normal 404 otherwise. Never an empty
     *    Lesuto shell. When the catalog cannot be read (API outage), the Lesuto view is kept:
     *    a failed lookup is not proof the page does not exist, and a 404 here would be cached.
     *
     * @param array<string, mixed> $query_vars
     * @return array<string, mixed>
     */
    public static function filter_request( $query_vars ) {
        if ( ! is_array( $query_vars ) ) {
            return $query_vars;
        }
        foreach ( self::TYPES as $type ) {
            $var = 'lesuto_' . $type . '_slug';
            if ( empty( $query_vars[ $var ] ) || ! is_string( $query_vars[ $var ] ) ) {
                continue;
            }
            $slug = sanitize_title( $query_vars[ $var ] );
            $path = self::base( $type ) . '/' . $slug;

            if ( self::has_published_page( $path ) || ( $type !== 'product' && self::catalog_state( $type, $slug ) === Lesuto_API::LOOKUP_MISSING ) ) {
                unset( $query_vars[ $var ] );
                $query_vars['pagename'] = $path;
            }
        }
        return $query_vars;
    }

    private static function has_published_page( string $path ): bool {
        $page = get_page_by_path( $path );
        return $page instanceof \WP_Post && $page->post_status === 'publish';
    }

    /**
     * Does the Lesuto catalog have this collection or brand? One of Lesuto_API::LOOKUP_*.
     * Missing when the site is not connected, so a disconnected site never serves an empty Lesuto view.
     */
    private static function catalog_state( string $type, string $slug ): string {
        if ( $slug === '' || ! class_exists( 'Lesuto_Settings' ) || ! Lesuto_Settings::is_connected() ) {
            return Lesuto_API::LOOKUP_MISSING;
        }
        if ( $type === 'collection' ) {
            return Lesuto_API::lookup_collection( $slug )['state'];
        }
        if ( $type === 'brand' ) {
            return Lesuto_API::lookup_brand( $slug )['state'];
        }
        return Lesuto_API::LOOKUP_FOUND;
    }

    // ---- SDK routing -----------------------------------------------------

    /**
     * Route entries for the SDK script tag. A route that is switched off is omitted so the
     * SDK keeps its default link behavior instead of linking to a URL WordPress will not serve.
     *
     * @return array<string, string>
     */
    public static function sdk_entries(): array {
        $entries = [];

        $product_custom = (string) get_option( 'lesuto_product_page_path', '' );
        if ( $product_custom !== '' && str_contains( $product_custom, ':slug' ) ) {
            $entries['product-page'] = $product_custom;
        } elseif ( self::serves( 'product' ) ) {
            $entries['product-page'] = '/' . self::base( 'product' ) . '/:slug';
        }

        $collection = Lesuto_Chameleon_Commerce::collection_page_path();
        if ( $collection !== '' ) {
            $entries['collection-page'] = $collection;
        }

        if ( self::serves( 'brand' ) ) {
            $entries['brand-page'] = '/' . self::base( 'brand' ) . '/:slug';
        }
        return $entries;
    }

    // ---- Front-end config ------------------------------------------------

    /**
     * Bases handed to chameleon-wp.js (brand marquee click-through). Under the language home
     * of the page (/th/brands/) so a translated page links to translated brand pages.
     *
     * @return array<string, string>
     */
    public static function js_config(): array {
        $home = class_exists( 'Lesuto_SDK_Host' ) ? Lesuto_SDK_Host::base_path() : '';
        return [
            'brandPath' => self::enabled( 'brand' ) ? $home . '/' . self::base( 'brand' ) . '/' : '',
        ];
    }
}
