<?php
/**
 * Lesuto Chameleon Commerce — API Client
 *
 * Communicates with the Lesuto Vendure backend via the Shop API
 * for product data, collections, and cart operations.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_API {

    private static $default_api_url = 'https://api.lesuto.com/api/v3/wordpress/graphql';

    /**
     * Get the API base URL.
     */
    public static function get_api_url(): string {
        return get_option( 'lesuto_api_url', self::$default_api_url );
    }

    /**
     * Channel token of the store this WordPress site is connected to: the site itself
     * (pages, blog, CMS content, analytics website id).
     */
    public static function site_channel_token(): string {
        return (string) get_option( 'lesuto_channel_token', '' );
    }

    /**
     * Channel token for catalog and cart calls. On a brand website it is the brand's store for
     * the visitor's country (Lesuto_Brand_Site, Phase 6); elsewhere the connected store's.
     * A merchant catalog stays one channel: its shopper country is passed as region.
     */
    public static function get_channel_token(): string {
        $site_token = self::site_channel_token();
        if ( $site_token === '' ) {
            return '';
        }
        $choice = self::brand_choice();
        return $choice ? $choice['channelToken'] : $site_token;
    }

    /** The visitor's brand store (class-chameleon-brand-site.php), null outside a brand website. */
    private static function brand_choice(): ?array {
        return class_exists( 'Lesuto_Brand_Site' ) ? Lesuto_Brand_Site::choice() : null;
    }

    /**
     * Cache-key suffix for catalog data: the country store on a brand website, '' elsewhere
     * (so existing keys keep working).
     */
    public static function cache_scope(): string {
        $choice = self::brand_choice();
        return $choice ? '_' . strtolower( $choice['storeCountryCode'] ) : '';
    }

    /**
     * Headers for gateway REST calls with the site key: on a brand website the visitor's
     * country, so the gateway serves the same country store (deployments/brand_site.go).
     *
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private static function with_brand_region( array $headers ): array {
        $choice = self::brand_choice();
        if ( $choice && $choice['visitorCountryCode'] !== '' ) {
            $headers['X-Lesuto-Region'] = $choice['visitorCountryCode'];
        }
        return $headers;
    }

    /**
     * Make a GraphQL request to the Vendure Shop API.
     *
     * Returns the `data` field on success, or `null` on:
     *   - missing channel token
     *   - WP HTTP error
     *   - top-level GraphQL `errors` (so callers don't cache partial / empty
     *     responses caused by, e.g., a permission denial or schema mismatch)
     *
     * Callers MUST treat null as "do not cache" — every consumer in this
     * file already gates `set_transient()` on `if ( $data && isset(...) )`,
     * which keeps stale results from being overwritten with empties on a
     * transient backend failure.
     */
    public static function graphql( string $query, array $variables = [], ?string $token = null, bool $site_scoped = false ): ?array {
        $payload = self::graphql_payload( $query, $variables, $token, $site_scoped );
        if ( ! $payload ) {
            return null;
        }

        if ( ! empty( $payload['errors'] ) && is_array( $payload['errors'] ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                $first = $payload['errors'][0]['message'] ?? 'unknown';
                error_log( 'Lesuto API GraphQL error: ' . $first ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return null;
        }

        return $payload['data'] ?? null;
    }

    /**
     * Full GraphQL envelope (data + errors). Null only on transport failure.
     *
     * $site_scoped sends the site key with the channel token so the gateway knows which website
     * is asking, as it does for the SDK: catalog reads narrow to the site's product library and
     * blog reads follow the website's blog scope. Only chameleonSearch and blog reads pass it:
     * the gateway refuses the channel-wide product/collection fields on a site-scoped request.
     *
     * $token overrides the catalog token (get_channel_token): site content (CMS, blog) always
     * reads the connected store with site_channel_token. The site key belongs to that store, so
     * it is sent only with that token: the gateway refuses a site key with another channel's
     * token (WordPressMiddleware), which a brand website's visitor country store is.
     */
    private static function graphql_payload( string $query, array $variables = [], ?string $token = null, bool $site_scoped = false ): ?array {
        $url   = self::get_api_url();
        $token = $token ?? self::get_channel_token();

        if ( empty( $token ) ) {
            return null;
        }

        $body = wp_json_encode( [
            'query'     => $query,
            'variables' => $variables,
        ] );

        $headers = [
            'Content-Type'  => 'application/json',
            'vendure-token' => $token,
        ];
        $site_key = $site_scoped && $token === self::site_channel_token()
            ? (string) get_option( 'lesuto_site_key', '' )
            : '';
        if ( $site_key !== '' ) {
            $headers['X-Site-Key'] = $site_key;
        }

        $response = wp_remote_post( $url, [
            'headers' => $headers,
            'body'    => $body,
            'timeout' => 15,
        ] );

        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto API Error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return null;
        }

        $payload = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( ! is_array( $payload ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto API Error: non-JSON response from gateway' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return null;
        }

        return $payload;
    }

    private static function graphql_unknown_field( ?array $payload, string $field ): bool {
        if ( ! $payload || empty( $payload['errors'] ) || ! is_array( $payload['errors'] ) ) {
            return false;
        }
        foreach ( $payload['errors'] as $err ) {
            $msg = (string) ( $err['message'] ?? '' );
            if (
                strpos( $msg, $field ) !== false
                && (
                    strpos( $msg, 'Cannot query field' ) !== false
                    || strpos( $msg, 'Unknown field' ) !== false
                    || strpos( $msg, 'Unknown argument' ) !== false
                )
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Catalog product from the v2 REST gateway (includes typeAttributes).
     */
    public static function get_catalog_product( string $slug ): ?array {
        return self::lookup_catalog_product( $slug )['product'];
    }

    /**
     * Product lookup that says WHY there is no product: genuinely unknown (missing) or the API
     * could not answer (unavailable). Only a well-formed Shop API answer of `product: null`
     * proves a slug does not exist, plus the REST handler's own 404 miss (is_catalog_miss), which
     * also covers products outside the site's library. Other gateway statuses do not (a bad token
     * is a 400, an outage a 503), so those fall through to the Shop API check.
     *
     * @return array{state: string, product: array<string, mixed>|null}
     */
    public static function lookup_catalog_product( string $slug ): array {
        $slug = sanitize_title( $slug );
        return self::$lookup_memo[ 'product:' . $slug ] ??= self::fetch_catalog_product( $slug );
    }

    /**
     * Lookups already answered in this request, by "type:slug". A page asks for the same
     * product or collection from many filters (title, description, canonical, og, JSON-LD). A
     * slug the catalog does not have is never cached in a transient, and an outage answers after
     * the full timeout, so without this each filter paid for its own round trips.
     *
     * @var array<string, array<string, mixed>>
     */
    private static $lookup_memo = [];

    /**
     * @return array{state: string, product: array<string, mixed>|null}
     */
    private static function fetch_catalog_product( string $slug ): array {
        if ( $slug === '' ) {
            return [ 'state' => self::LOOKUP_MISSING, 'product' => null ];
        }
        $cache_key = 'lesuto_catalog_product_' . md5( $slug ) . self::cache_scope();
        $cached    = get_transient( $cache_key );
        if ( false !== $cached && is_array( $cached ) ) {
            return [ 'state' => self::LOOKUP_FOUND, 'product' => $cached ];
        }

        $site_key = (string) get_option( 'lesuto_site_key', '' );
        $url      = self::get_api_base_url() . '/api/v2/product/' . rawurlencode( $slug );
        $headers  = [
            'Accept' => 'application/json',
            'Origin' => home_url( '/' ),
            'X-Lesuto-Client' => 'wordpress',
        ];
        if ( $site_key !== '' ) {
            $headers['X-Site-Key'] = $site_key;
            $headers = self::with_brand_region( $headers );
        } else {
            $token = self::get_channel_token();
            if ( $token !== '' ) {
                $headers['X-Channel-Token'] = $token;
            }
        }

        $response = wp_remote_get( $url, [
            'timeout' => 12,
            'headers' => $headers,
        ] );
        if ( self::is_catalog_miss( $response ) ) {
            return [ 'state' => self::LOOKUP_MISSING, 'product' => null ];
        }
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return self::lookup_shop_product( $slug );
        }
        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        $product = is_array( $payload ) ? ( $payload['product'] ?? $payload ) : null;
        if ( ! is_array( $product ) || empty( $product['slug'] ) ) {
            return self::lookup_shop_product( $slug );
        }
        $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
        set_transient( $cache_key, $product, $ttl );
        return [ 'state' => self::LOOKUP_FOUND, 'product' => $product ];
    }

    /**
     * The product handler's own "no such product here" answer: 404 with {"error":"not found"}.
     * It covers a slug the channel lacks and a product outside the site's product library, which
     * the channel-wide Shop API fallback cannot see. Other 404s (an unknown site key answers
     * {"errors":[...]}) and every other status prove nothing and keep the fallback.
     *
     * @param array<string, mixed>|\WP_Error $response
     */
    private static function is_catalog_miss( $response ): bool {
        if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 404 ) {
            return false;
        }
        $payload = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return is_array( $payload ) && ( $payload['error'] ?? null ) === 'not found' && ! isset( $payload['errors'] );
    }

    /**
     * GET a v2 REST path with site-key or channel-token auth.
     *
     * @param array<string, scalar> $query
     * @return array<string, mixed>|null
     */
    public static function v2_get( string $path, array $query = [] ): ?array {
        $url = self::get_api_base_url() . '/api/v2/' . ltrim( $path, '/' );
        if ( $query ) {
            $url = add_query_arg( $query, $url );
        }
        $headers = [
            'Accept' => 'application/json',
            'Origin' => home_url( '/' ),
            'X-Lesuto-Client' => 'wordpress',
        ];
        $site_key = (string) get_option( 'lesuto_site_key', '' );
        if ( $site_key !== '' ) {
            $headers['X-Site-Key'] = $site_key;
            $headers = self::with_brand_region( $headers );
        } else {
            $token = self::get_channel_token();
            if ( $token !== '' ) {
                $headers['X-Channel-Token'] = $token;
            }
        }
        $response = wp_remote_get( $url, [
            'timeout' => 15,
            'headers' => $headers,
        ] );
        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return null;
        }
        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        return is_array( $payload ) ? $payload : null;
    }

    /**
     * Marketplace supplier brands for this store's catalog.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_supplier_brands(): array {
        return self::fetch_brand_list( 'lesuto_supplier_brands', 'supplier-brands', [] ) ?? [];
    }

    /**
     * Product-facet brand values for this store's catalog.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function get_product_brands(): array {
        return self::fetch_brand_list( 'lesuto_product_brands', 'brands', [ 'facet' => 'brand' ] ) ?? [];
    }

    /**
     * One brand list from the v2 API, cached for ten minutes. Null when the API call failed.
     * A failure is never cached: caching an empty list would make every real brand look
     * unknown (and 404 on its own URL) for the whole TTL.
     *
     * @param array<string, scalar> $query
     * @return array<int, array<string, mixed>>|null
     */
    private static function fetch_brand_list( string $transient, string $path, array $query ): ?array {
        $cached = get_transient( $transient );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        $payload = self::v2_get( $path, $query );
        if ( $payload === null ) {
            return null;
        }
        $brands = is_array( $payload['brands'] ?? null ) ? $payload['brands'] : [];
        $out    = [];
        foreach ( $brands as $brand ) {
            if ( is_array( $brand ) && (string) ( $brand['name'] ?? '' ) !== '' ) {
                $out[] = $brand;
            }
        }
        set_transient( $transient, $out, 600 );
        return $out;
    }

    public static function brand_slug( array $brand ): string {
        $raw = (string) ( $brand['code'] ?? $brand['facetValueCode'] ?? $brand['name'] ?? $brand['channelCode'] ?? '' );
        $slug = sanitize_title( $raw );
        if ( $slug !== '' && strpos( $slug, 'supplier_' ) === 0 ) {
            $from_name = sanitize_title( (string) ( $brand['name'] ?? '' ) );
            if ( $from_name !== '' ) {
                return $from_name;
            }
        }
        return $slug;
    }

    /**
     * Resolve a /brands/{slug}/ landing from supplier + product-brand catalogs.
     *
     * @return array<string, mixed>|null
     */
    public static function find_brand( string $slug ): ?array {
        return self::lookup_brand( $slug )['brand'];
    }

    public const LOOKUP_FOUND       = 'found';
    public const LOOKUP_MISSING     = 'missing';
    public const LOOKUP_UNAVAILABLE = 'unavailable';

    /**
     * Brand lookup that says WHY there is no brand: genuinely unknown (missing) or the catalog
     * could not be read (unavailable). Callers that change what a URL serves must treat
     * unavailable as "do not know", never as "does not exist".
     *
     * @return array{state: string, brand: array<string, mixed>|null}
     */
    public static function lookup_brand( string $slug ): array {
        $slug = sanitize_title( $slug );
        if ( $slug === '' ) {
            return [ 'state' => self::LOOKUP_MISSING, 'brand' => null ];
        }
        $suppliers_raw = self::fetch_brand_list( 'lesuto_supplier_brands', 'supplier-brands', [] );
        $facets_raw    = self::fetch_brand_list( 'lesuto_product_brands', 'brands', [ 'facet' => 'brand' ] );
        $suppliers     = $suppliers_raw ?? [];
        $facets        = $facets_raw ?? [];
        $hit       = null;
        foreach ( $suppliers as $brand ) {
            if ( self::brand_matches_slug( $brand, $slug ) ) {
                $hit = $brand;
                $hit['source'] = 'supplier';
                break;
            }
        }
        foreach ( $facets as $facet ) {
            if ( ! self::brand_matches_slug( $facet, $slug ) && ! ( $hit && strcasecmp( (string) ( $hit['name'] ?? '' ), (string) ( $facet['name'] ?? '' ) ) === 0 ) ) {
                continue;
            }
            if ( $hit ) {
                $hit['facetValueId']   = (string) ( $facet['id'] ?? '' );
                $hit['facetValueCode'] = (string) ( $facet['code'] ?? '' );
                $hit['count']          = intval( $facet['count'] ?? ( $hit['productCount'] ?? 0 ) );
                return [ 'state' => self::LOOKUP_FOUND, 'brand' => $hit ];
            }
            $facet['source']         = 'product-brand';
            $facet['facetValueId']   = (string) ( $facet['id'] ?? '' );
            $facet['facetValueCode'] = (string) ( $facet['code'] ?? '' );
            $facet['logo']           = '';
            $facet['banner']         = '';
            $facet['productCount']   = intval( $facet['count'] ?? 0 );
            return [ 'state' => self::LOOKUP_FOUND, 'brand' => $facet ];
        }
        if ( $hit ) {
            return [ 'state' => self::LOOKUP_FOUND, 'brand' => $hit ];
        }
        $unreadable = $suppliers_raw === null || $facets_raw === null;
        return [ 'state' => $unreadable ? self::LOOKUP_UNAVAILABLE : self::LOOKUP_MISSING, 'brand' => null ];
    }

    private static function brand_matches_slug( array $brand, string $slug ): bool {
        $candidates = [
            self::brand_slug( $brand ),
            sanitize_title( (string) ( $brand['name'] ?? '' ) ),
            sanitize_title( (string) ( $brand['code'] ?? '' ) ),
            sanitize_title( (string) ( $brand['channelCode'] ?? '' ) ),
        ];
        return in_array( $slug, $candidates, true );
    }

    /**
     * Find a collection by slug. One GraphQL lookup, not the full catalog list.
     */
    public static function find_collection( string $slug ): ?array {
        return self::fetch_collection( $slug );
    }

    /**
     * Shop API lookup by slug. The list query can miss a collection when
     * take is too small or the response is a stale transient.
     */
    public static function fetch_collection( string $slug ): ?array {
        return self::lookup_collection( $slug )['collection'];
    }

    /**
     * Collection lookup that says WHY there is none: genuinely unknown (missing) or the API could
     * not answer (unavailable: transport failure or a GraphQL error).
     *
     * @return array{state: string, collection: array<string, mixed>|null}
     */
    public static function lookup_collection( string $slug ): array {
        $wanted = self::sanitize_collection_slugs( [ $slug ] );
        if ( ! $wanted ) {
            return [ 'state' => self::LOOKUP_MISSING, 'collection' => null ];
        }
        return self::$lookup_memo[ 'collection:' . $wanted[0] ] ??= self::fetch_collection_lookup( $wanted );
    }

    /**
     * @param string[] $wanted One sanitized slug.
     * @return array{state: string, collection: array<string, mixed>|null}
     */
    private static function fetch_collection_lookup( array $wanted ): array {
        $key   = $wanted[0];
        $list  = self::get_collections( $wanted );
        $items = is_array( $list ) && is_array( $list['items'] ?? null ) ? $list['items'] : [];
        $found = self::find_collection_in_nav( $items, $key );
        if ( $found ) {
            return [ 'state' => self::LOOKUP_FOUND, 'collection' => $found ];
        }
        $query = '
            query($slug: String!) {
                collection(slug: $slug) {
                    id
                    name
                    slug
                    description
                    featuredAsset { preview }
                    parent { id name slug }
                    children {
                        id
                        name
                        slug
                        featuredAsset { preview }
                    }
                }
            }
        ';
        $payload = self::graphql_payload( $query, [ 'slug' => $key ] );
        // Only a well-formed answer ({ data: { collection: null } }) proves the slug does not exist.
        if ( ! is_array( $payload ) || ! empty( $payload['errors'] ) || ! is_array( $payload['data'] ?? null ) ) {
            return [ 'state' => self::LOOKUP_UNAVAILABLE, 'collection' => null ];
        }
        $col = $payload['data']['collection'] ?? null;
        return is_array( $col )
            ? [ 'state' => self::LOOKUP_FOUND, 'collection' => $col ]
            : [ 'state' => self::LOOKUP_MISSING, 'collection' => null ];
    }

    /**
     * @param array<int, mixed> $items
     */
    private static function find_collection_in_nav( array $items, string $slug ): ?array {
        foreach ( $items as $col ) {
            if ( ! is_array( $col ) ) {
                continue;
            }
            if ( strtolower( (string) ( $col['slug'] ?? '' ) ) === $slug ) {
                return $col;
            }
            foreach ( (array) ( $col['children'] ?? [] ) as $child ) {
                if ( is_array( $child ) && strtolower( (string) ( $child['slug'] ?? '' ) ) === $slug ) {
                    return $child;
                }
            }
        }
        return null;
    }

    /**
     * Unique products in a collection tile. Never Vendure variant totals.
     *
     * @param mixed $col Collection row from chameleonCollectionNav or a list item.
     */
    public static function collection_product_count( $col ): ?int {
        if ( ! is_array( $col ) || ! array_key_exists( 'productCount', $col ) ) {
            return null;
        }
        if ( ! is_numeric( $col['productCount'] ) ) {
            return null;
        }
        $n = intval( $col['productCount'] );
        return $n < 0 ? null : $n;
    }

    /**
     * Does this collection (or anything under it) hold products? True / false from the catalog's
     * own productCount, null when the API did not send counts (older schema), so callers keep it.
     *
     * A parent with no products of its own still counts when a child or deeper descendant has
     * some: its page lists them. Pass the full collection list to look below the first level
     * (rows carry parent { id }); without it only the row's own children are checked.
     *
     * @param mixed                $col     Collection row from chameleonCollectionNav.
     * @param array<int, mixed>    $catalog Optional full collection list.
     */
    public static function collection_has_products( $col, array $catalog = [] ): ?bool {
        $own = self::collection_product_count( $col );
        if ( $own === null ) {
            return null;
        }
        if ( $own > 0 ) {
            return true;
        }
        foreach ( (array) ( $col['children'] ?? [] ) as $child ) {
            if ( ( self::collection_product_count( $child ) ?? 0 ) > 0 ) {
                return true;
            }
        }
        $id = (string) ( $col['id'] ?? '' );
        if ( $id === '' || ! $catalog ) {
            return false;
        }
        $children_of = [];
        foreach ( $catalog as $row ) {
            if ( is_array( $row ) && isset( $row['parent']['id'] ) ) {
                $children_of[ (string) $row['parent']['id'] ][] = $row;
            }
        }
        $queue = [ $id ];
        $seen  = [ $id => true ];
        while ( $queue ) {
            foreach ( $children_of[ array_shift( $queue ) ] ?? [] as $row ) {
                if ( ( self::collection_product_count( $row ) ?? 0 ) > 0 ) {
                    return true;
                }
                $row_id = (string) ( $row['id'] ?? '' );
                if ( $row_id !== '' && ! isset( $seen[ $row_id ] ) ) {
                    $seen[ $row_id ] = true;
                    $queue[]         = $row_id;
                }
            }
        }
        return false;
    }

    /**
     * Live product-type codes (parents and children) from the catalog API.
     *
     * @return string[]
     */
    public static function product_type_codes(): array {
        $codes = [];
        foreach ( self::get_product_types() as $group ) {
            if ( ! is_array( $group ) ) {
                continue;
            }
            $code = sanitize_title( (string) ( $group['code'] ?? '' ) );
            if ( $code !== '' ) {
                $codes[] = $code;
            }
            foreach ( (array) ( $group['children'] ?? [] ) as $child ) {
                if ( ! is_array( $child ) ) {
                    continue;
                }
                $child_code = sanitize_title( (string) ( $child['code'] ?? '' ) );
                if ( $child_code !== '' ) {
                    $codes[] = $child_code;
                }
            }
        }
        return array_values( array_unique( $codes ) );
    }

    /**
     * Full-size original of a collection's banner (featuredAsset.source). The catalog nav only
     * carries the preview (at most 1,600 px wide, 800 px for older uploads), which a full-width
     * hero shows upscaled and soft; the asset server resizes the original instead. Cached like
     * other catalog reads, including "no banner". '' when there is none or the API failed.
     */
    public static function collection_banner_source( string $slug ): string {
        $wanted = self::sanitize_collection_slugs( [ $slug ] );
        if ( ! $wanted ) {
            return '';
        }
        $cache_key = 'lesuto_collections_source_' . md5( $wanted[0] );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return (string) ( $cached['source'] ?? '' );
        }
        $data = self::graphql( 'query($slug: String!) { collection(slug: $slug) { featuredAsset { source } } }', [ 'slug' => $wanted[0] ] );
        if ( ! is_array( $data ) || ! array_key_exists( 'collection', $data ) ) {
            return '';
        }
        $source = (string) ( $data['collection']['featuredAsset']['source'] ?? '' );
        if ( $source !== '' && ! preg_match( '#^https?://#i', $source ) ) {
            $source = '';
        }
        set_transient( $cache_key, [ 'source' => $source ], intval( get_option( 'lesuto_cache_ttl', 300 ) ) );
        return $source;
    }

    /**
     * Collection banner, or the first product photo when the collection has none.
     */
    public static function collection_hero_image( string $slug ): string {
        static $memo = [];
        if ( $slug === '' ) {
            return '';
        }
        if ( array_key_exists( $slug, $memo ) ) {
            return $memo[ $slug ];
        }
        $memo[ $slug ] = '';
        $col = self::find_collection( $slug );
        $img = is_array( $col ) ? (string) ( $col['featuredAsset']['preview'] ?? '' ) : '';
        if ( $img === '' ) {
            $data  = self::get_products( 1, 1, $slug );
            $items = is_array( $data['items'] ?? null ) ? $data['items'] : [];
            if ( $items ) {
                $img = (string) ( $items[0]['productAsset']['preview'] ?? '' );
            }
        }
        $memo[ $slug ] = $img;
        return $img;
    }

    /**
     * Fetch the deployment config by site key.
     * This also returns the channel token.
     */
    public static function fetch_deployment_config( string $site_key ): ?array {
        $base_url = self::get_api_base_url();
        $url      = $base_url . '/api/v2/config?siteKey=' . urlencode( $site_key );

        $response = wp_remote_get( $url, [
            'timeout' => 15,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ] );

        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Lesuto Connect Error: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
            return null;
        }

        $status = wp_remote_retrieve_response_code( $response );
        if ( $status !== 200 ) {
            return null;
        }

        return json_decode( wp_remote_retrieve_body( $response ), true );
    }

    /**
     * Report this deployment's platform type to the Lesuto backend.
     * Called once during connect so the admin dashboard knows this is a WordPress site.
     */
    public static function report_platform( string $site_key, string $platform ): void {
        $mutation = 'mutation($siteKey: String!, $platform: String!) { reportDeploymentPlatform(siteKey: $siteKey, platform: $platform) { id platform } }';

        $url  = self::get_api_url();
        $body = wp_json_encode( [
            'query'     => $mutation,
            'variables' => [ 'siteKey' => $site_key, 'platform' => $platform ],
        ] );

        wp_remote_post( $url, [
            'headers' => [
                'Content-Type'  => 'application/json',
                'vendure-token' => get_option( 'lesuto_channel_token', '' ),
            ],
            'body'    => $body,
            'timeout' => 10,
        ] );
    }

    /**
     * Extract the API base URL (e.g. https://api.lesuto.com) from the full GraphQL URL.
     */
    public static function get_api_base_url(): string {
        $api_url = self::get_api_url();
        $parsed  = wp_parse_url( $api_url );
        $scheme  = $parsed['scheme'] ?? 'https';
        $host    = $parsed['host'] ?? 'api.lesuto.com';
        $port    = ! empty( $parsed['port'] ) ? ':' . $parsed['port'] : '';
        return $scheme . '://' . $host . $port;
    }

    /**
     * Product type groups with children that currently have products.
     * Uses the gateway /api/v2/product-types endpoint so empty types stay hidden.
     *
     * @return array<int, array{code:string,name:string,children:array}>
     */
    public static function get_product_types(): array {
        $token = self::get_channel_token();
        if ( $token === '' ) {
            return [];
        }

        $cached = get_transient( 'lesuto_product_types' . self::cache_scope() );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $url      = self::get_api_base_url() . '/api/v2/product-types';
        $response = wp_remote_get( $url, [
            'timeout' => 20,
            'headers' => [
                'Accept'           => 'application/json',
                'X-Channel-Token'  => $token,
            ],
        ] );

        if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return [];
        }

        $payload = json_decode( wp_remote_retrieve_body( $response ), true );
        $groups  = is_array( $payload ) && isset( $payload['productTypes'] ) && is_array( $payload['productTypes'] )
            ? $payload['productTypes']
            : [];

        set_transient( 'lesuto_product_types' . self::cache_scope(), $groups, 600 );
        return $groups;
    }

    /**
     * Get per-site product filter (collection IDs) from published AI site config.
     * Returns an array of collection IDs, or null if no filter is active.
     * Cached for 5 minutes to avoid repeated GraphQL calls, per country store on a brand
     * website (it is read from, and its ids belong to, the visitor's store).
     */
    public static function get_site_collection_filter(): ?array {
        $cache_key = 'lesuto_site_collection_filter' . self::cache_scope();
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached ?: null;
        }

        $data = self::graphql( 'query { publishedSiteConfig }' );

        if ( $data && isset( $data['publishedSiteConfig']['_productFilter']['collectionIds'] ) ) {
            $ids = $data['publishedSiteConfig']['_productFilter']['collectionIds'];
            if ( is_array( $ids ) && ! empty( $ids ) ) {
                set_transient( $cache_key, $ids, 300 );
                return $ids;
            }
        }

        // Store empty array in cache so we don't re-fetch constantly
        set_transient( $cache_key, [], 300 );
        return null;
    }

    /**
     * Fetch products with pagination.
     * Uses parameterized GraphQL variables (no string interpolation).
     * Automatically applies per-site product filter (collectionIds) when active.
     *
     * `$country` null means the shopper's country for this request (cookie, Geo-IP, store
     * default). Crawler documents (sitemaps, the product feed) pass the store default instead,
     * so one visitor's country never decides what every crawler sees. Empty means no country filter.
     */
    /** Answer from product_rows() when the API predates chameleonSearch cursor paging. */
    const CURSOR_UNSUPPORTED = 'cursor-unsupported';

    /** Remembers an API without cursor paging for a while, so callers fall back without asking. */
    const CURSOR_UNSUPPORTED_TRANSIENT = 'lesuto_rows_no_cursor';

    /**
     * One page of the catalog in name order by cursor (chameleonSearch `cursor`, admin
     * chameleon-search/lib/search-cursor.ts), for exports past the API's 10,000-row offset
     * window. Rows are variants, so a product can span rows; read through the site's library.
     *
     * @return array{slugs: string[], total: int, next: ?string}|string|null Rows, CURSOR_UNSUPPORTED
     *         when the API has no cursor paging yet, or null when the catalog could not be read.
     */
    public static function product_rows( string $cursor, string $country, int $take = 100 ) {
        if ( get_transient( self::CURSOR_UNSUPPORTED_TRANSIENT ) ) {
            return self::CURSOR_UNSUPPORTED;
        }
        $take      = max( 1, min( 100, $take ) );
        $country   = strtoupper( $country );
        $cache_key = 'lesuto_rows_c1_' . md5( $cursor . '|' . $country . '|' . $take . '|' . (string) get_option( 'lesuto_site_key', '' ) );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        $input = [
            'cursor' => $cursor,
            'take'   => $take,
            'sort'   => [ 'name' => 'ASC' ],
        ];
        if ( $country !== '' ) {
            $input['shippingCountryCode'] = $country;
        }
        $site_filter = self::get_site_collection_filter();
        if ( $site_filter ) {
            $input['collectionIds'] = $site_filter;
        }
        $payload = self::graphql_payload(
            'query($input: ChameleonSearchInput!) { chameleonSearch(input: $input) { totalItems nextCursor items { slug } } }',
            [ 'input' => $input ],
            null,
            true
        );
        if ( self::graphql_unknown_field( $payload, 'nextCursor' ) || self::graphql_undefined_input_field( $payload, 'cursor' ) ) {
            // Checked again after 10 minutes, so an admin deploy switches sites to cursors soon.
            set_transient( self::CURSOR_UNSUPPORTED_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
            return self::CURSOR_UNSUPPORTED;
        }
        $data = is_array( $payload ) && empty( $payload['errors'] ) ? ( $payload['data']['chameleonSearch'] ?? null ) : null;
        if ( ! is_array( $data ) ) {
            return null;
        }
        $slugs = [];
        foreach ( (array) ( $data['items'] ?? [] ) as $item ) {
            $slug = sanitize_title( (string) ( is_array( $item ) ? ( $item['slug'] ?? '' ) : '' ) );
            if ( $slug !== '' ) {
                $slugs[] = $slug;
            }
        }
        $rows = [
            'slugs' => $slugs,
            'total' => (int) ( $data['totalItems'] ?? 0 ),
            'next'  => is_string( $data['nextCursor'] ?? null ) && $data['nextCursor'] !== '' ? $data['nextCursor'] : null,
        ];
        set_transient( $cache_key, $rows, intval( get_option( 'lesuto_cache_ttl', 300 ) ) );
        return $rows;
    }

    /** GraphQL's "Field \"x\" is not defined by type" answer for an input field an older API lacks. */
    private static function graphql_undefined_input_field( ?array $payload, string $field ): bool {
        foreach ( (array) ( $payload['errors'] ?? [] ) as $err ) {
            $msg = (string) ( is_array( $err ) ? ( $err['message'] ?? '' ) : '' );
            if ( strpos( $msg, '"' . $field . '"' ) !== false && strpos( $msg, 'is not defined by type' ) !== false ) {
                return true;
            }
        }
        return false;
    }

    /**
     * The connected channel's own country (ISO 3166-1 alpha-2), cached for 12 hours.
     * '' when the API does not answer or the channel has none.
     */
    public static function channel_country(): string {
        $cache_key = 'lesuto_channel_country_' . md5( (string) get_option( 'lesuto_channel_token', '' ) );
        $cached    = get_transient( $cache_key );
        if ( is_string( $cached ) && $cached !== '' ) {
            return $cached;
        }
        $data = self::graphql( '{ activeChannel { customFields { countryCode } } }' );
        $code = strtoupper( (string) ( $data['activeChannel']['customFields']['countryCode'] ?? '' ) );
        if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) {
            return '';
        }
        set_transient( $cache_key, $code, 12 * HOUR_IN_SECONDS );
        return $code;
    }

    public static function get_products( int $page = 1, int $per_page = 12, ?string $collection_slug = null, string $term = '', string $sort = '', string $product_type = '', ?string $country = null ): ?array {
        $page      = max( 1, $page );
        $per_page  = max( 1, min( 200, $per_page ) );
        $country   = $country === null ? Lesuto_Country::for_catalog() : strtoupper( $country );
        $cache_key = 'lesuto_products_g1_' . md5( $page . $per_page . ( $collection_slug ?? '' ) . $country . $term . $sort . $product_type );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        $skip  = ( $page - 1 ) * $per_page;
        $input = [
            'take'           => $per_page,
            'skip'           => $skip,
            'groupByProduct' => true,
        ];

        if ( $collection_slug ) {
            $input['collectionSlug'] = $collection_slug;
        }
        if ( $term ) {
            $input['term'] = $term;
        }
        if ( $product_type ) {
            $input['productType'] = $product_type;
        }
        if ( $sort ) {
            $sort_map = [
                'price-asc'  => [ 'price' => 'ASC' ],
                'price-desc' => [ 'price' => 'DESC' ],
                'name-asc'   => [ 'name' => 'ASC' ],
                'newest'     => [ 'createdAt' => 'DESC' ],
            ];
            if ( isset( $sort_map[ $sort ] ) ) {
                $input['sort'] = $sort_map[ $sort ];
            }
        }
        if ( $country ) {
            $input['shippingCountryCode'] = $country;
        }

        $site_filter = self::get_site_collection_filter();
        if ( $site_filter ) {
            $input['collectionIds'] = $site_filter;
        }

        $variables = [ 'input' => $input ];

        $query = '
            query($input: ChameleonSearchInput!) {
                chameleonSearch(input: $input) {
                    totalItems
                    facetValues {
                        facetValue { id name facet { id name } }
                        count
                    }
                    items {
                        productId
                        productName
                        slug
                        description
                        brandName
                        productAsset { preview }
                        priceWithTax {
                            ... on SinglePrice { value }
                            ... on PriceRange { min max }
                        }
                        currencyCode
                        channelIds
                        channelTokens
                        collectionIds
                        customProductMappings {
                            productType
                            typeAttributes
                            freeShipping
                            inStock
                            basePrice
                            planDesignerName
                        }
                        customProductVariantMappings {
                            isDigitalDelivery
                            compareAtPrice
                            mapPrice
                        }
                    }
                }
            }
        ';

        $data = self::graphql( $query, $variables, null, true );

        if ( $data && isset( $data['chameleonSearch'] ) ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $data['chameleonSearch'], $ttl );
            return $data['chameleonSearch'];
        }

        return null;
    }

    /**
     * Fetch card field definitions for a product type.
     * Uses the Go gateway REST endpoint with 10-min cache.
     */
    public static function get_card_fields( string $type_code ): ?array {
        if ( empty( $type_code ) ) {
            return null;
        }

        $cache_key = 'lesuto_card_fields_' . md5( $type_code ) . self::cache_scope();
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached ?: null;
        }

        $url = rtrim( get_option( 'lesuto_api_url', 'https://api.lesuto.com' ), '/' );
        $url = preg_replace( '/\/api\/v3\/.*$/', '', $url );
        $endpoint = $url . '/api/v2/card-fields/' . urlencode( $type_code );

        $channel_token = get_option( 'lesuto_channel_token', '' );
        $headers = [];
        if ( $channel_token ) {
            $headers['X-Channel-Token'] = $channel_token;
        }

        $response = wp_remote_get( $endpoint, [ 'timeout' => 10, 'headers' => $headers ] );

        if ( is_wp_error( $response ) ) {
            set_transient( $cache_key, [], 300 );
            return null;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        $fields = is_array( $body ) ? $body : [];

        set_transient( $cache_key, $fields, 600 );
        return $fields ?: null;
    }

    /** Longest legacy plan number accepted; matches MAX_PLAN_ID_CHARS in chameleon-search/plan-id-filter.ts. */
    private const PLAN_LOOKUP_MAX_LENGTH = 64;

    /** Seconds an unknown plan number stays cached as "not found". */
    private const PLAN_LOOKUP_MISS_TTL = 300;

    /**
     * Resolve a legacy HPM plan_id (e.g. 001-4242) to the current Vendure slug.
     *
     * Exact matches only (planId, slug, sku, name), case-insensitive. Never a numeric
     * tail or substring match: 013-3223 must not resolve to the plan whose slug is 3223.
     * Returns '' when nothing matches so callers show a clean "not found".
     *
     * Stage 1 slug lookup, stage 2 exact planId index filter, stage 3 identifier text
     * search (covers admins that do not accept the planId filter yet, and sku/name lookups).
     */
    public static function find_slug_by_plan_id( string $plan_id ): string {
        $plan_id = trim( $plan_id );
        // ?plan_id= is public input: cap it (same limit as the index filter) so an
        // oversized value never fans out to upstream searches.
        if ( $plan_id === '' || strlen( $plan_id ) > self::PLAN_LOOKUP_MAX_LENGTH ) {
            return '';
        }
        $cache_key = 'lesuto_plan_slug_' . md5( $plan_id ) . self::cache_scope();
        $cached    = get_transient( $cache_key );
        // '' is a cached miss: unknown plan numbers must not hit upstream on every request.
        if ( is_string( $cached ) ) {
            return $cached;
        }

        $slug   = '';
        $direct = self::get_product( $plan_id );
        if ( is_array( $direct ) && ! empty( $direct['slug'] ) ) {
            $slug = (string) $direct['slug'];
        }

        if ( $slug === '' ) {
            $exact = self::search_products( '', [], '', 1, 1, null, 'home-plans', $plan_id );
            $slug  = self::slug_for_plan_lookup( $exact, $plan_id );
        }

        if ( $slug === '' ) {
            foreach ( [ 'home-plans', '' ] as $type ) {
                $result = self::search_products( $plan_id, [], '', 1, 12, null, $type );
                $slug   = self::slug_for_plan_lookup( $result, $plan_id );
                if ( $slug !== '' ) {
                    break;
                }
            }
        }

        set_transient( $cache_key, $slug, $slug !== '' ? HOUR_IN_SECONDS : self::PLAN_LOOKUP_MISS_TTL );
        return $slug;
    }

    /**
     * Slug of the search item that exactly matches a plan lookup, or ''.
     * planId wins over slug/sku/name. Mirrors findSlugForPlanLookup in chameleon-modules.
     *
     * @param array<string, mixed>|null $result chameleonSearch payload.
     */
    private static function slug_for_plan_lookup( ?array $result, string $lookup ): string {
        $key   = strtolower( trim( $lookup ) );
        $items = is_array( $result['items'] ?? null ) ? $result['items'] : [];
        if ( $key === '' ) {
            return '';
        }
        $by_identifier = '';
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $slug = trim( (string) ( $item['slug'] ?? '' ) );
            if ( $slug === '' ) {
                continue;
            }
            $attrs_raw = $item['customProductMappings']['typeAttributes'] ?? ( $item['typeAttributes'] ?? '' );
            $attrs     = is_array( $attrs_raw ) ? $attrs_raw : json_decode( (string) $attrs_raw, true );
            $item_plan = is_array( $attrs ) ? strtolower( trim( (string) ( $attrs['planId'] ?? '' ) ) ) : '';
            if ( $item_plan === $key ) {
                return $slug;
            }
            if ( $by_identifier === '' ) {
                $identifiers = [
                    strtolower( $slug ),
                    strtolower( trim( (string) ( $item['sku'] ?? $item['productSku'] ?? '' ) ) ),
                    strtolower( trim( (string) ( $item['productName'] ?? $item['name'] ?? '' ) ) ),
                ];
                if ( in_array( $key, $identifiers, true ) ) {
                    $by_identifier = $slug;
                }
            }
        }
        return $by_identifier;
    }

    /**
     * Fetch a single product by slug.
     */
    public static function get_product( string $slug ): ?array {
        return self::lookup_shop_product( $slug )['product'];
    }

    /**
     * Shop API product lookup with the same found / missing / unavailable states as
     * lookup_collection().
     *
     * @return array{state: string, product: array<string, mixed>|null}
     */
    private static function lookup_shop_product( string $slug ): array {
        $cache_key = 'lesuto_product_' . md5( $slug ) . self::cache_scope();
        $cached    = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return [ 'state' => self::LOOKUP_FOUND, 'product' => $cached ];
        }

        $query = '
            query($slug: String!) {
                product(slug: $slug) {
                    id
                    name
                    slug
                    description
                    featuredAsset { id preview source mimeType }
                    assets { id preview source mimeType }
                    variants {
                        id
                        name
                        sku
                        priceWithTax
                        currencyCode
                        stockLevel
                        assets { id preview source mimeType }
                        options { code name group { code name } }
                    }
                    collections { id name slug }
                    facetValues { id name facet { id name } }
                }
            }
        ';

        $payload = self::graphql_payload( $query, [ 'slug' => $slug ] );
        // Only a well-formed answer ({ data: { product: null } }) proves the slug does not exist.
        if ( ! is_array( $payload ) || ! empty( $payload['errors'] ) || ! is_array( $payload['data'] ?? null ) ) {
            return [ 'state' => self::LOOKUP_UNAVAILABLE, 'product' => null ];
        }
        $product = $payload['data']['product'] ?? null;
        if ( ! is_array( $product ) ) {
            return [ 'state' => self::LOOKUP_MISSING, 'product' => null ];
        }
        $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
        set_transient( $cache_key, $product, $ttl );
        return [ 'state' => self::LOOKUP_FOUND, 'product' => $product ];
    }

    /**
     * Collection slugs from shortcode attrs. Alphanumeric + hyphen, max 32.
     *
     * @param array $raw Raw slug list.
     * @return string[]
     */
    private static function sanitize_collection_slugs( array $raw ): array {
        $out  = [];
        $seen = [];
        foreach ( $raw as $slug ) {
            $s = strtolower( trim( (string) $slug ) );
            if ( $s === '' || strlen( $s ) > 81 ) {
                continue;
            }
            if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,80}$/', $s ) ) {
                continue;
            }
            if ( isset( $seen[ $s ] ) ) {
                continue;
            }
            $seen[ $s ] = true;
            $out[]      = $s;
            if ( count( $out ) >= 32 ) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $vars
     * @return array{items: ?array, envelope: ?array}
     */
    private static function collection_nav_payload( string $fields, array $vars, bool $with_slugs ): array {
        if ( $with_slugs ) {
            $nav = '
                query CollectionNav($take: Int, $skip: Int, $slugs: [String!]) {
                    chameleonCollectionNav(take: $take, skip: $skip, slugs: $slugs) {
                        totalItems
                        items {
                            ' . $fields . '
                        }
                    }
                }
            ';
        } else {
            $nav = '
                query CollectionNav($take: Int, $skip: Int) {
                    chameleonCollectionNav(take: $take, skip: $skip) {
                        totalItems
                        items {
                            ' . $fields . '
                        }
                    }
                }
            ';
        }
        $envelope = self::graphql_payload( $nav, $vars );
        $data     = is_array( $envelope['data'] ?? null ) ? $envelope['data'] : null;
        $items    = is_array( $data['chameleonCollectionNav'] ?? null ) ? $data['chameleonCollectionNav'] : null;
        return [
            'items'    => $items,
            'envelope' => $envelope,
        ];
    }

    /**
     * One GraphQL round-trip of collection(slug:) aliases. Used when
     * chameleonCollectionNav is missing or ignores slugs. Never variant totals.
     *
     * @param string[] $wanted Sanitized slugs.
     * @return array{totalItems: int, items: array}|null
     */
    private static function collections_by_slug_payload( array $wanted ): ?array {
        $n = count( $wanted );
        if ( $n < 1 ) {
            return null;
        }
        if ( $n > 32 ) {
            $wanted = array_slice( $wanted, 0, 32 );
            $n      = 32;
        }
        $defs = [];
        $sels = [];
        $vars = [];
        foreach ( $wanted as $i => $slug ) {
            $defs[]         = '$s' . $i . ': String!';
            $sels[]         = 'c' . $i . ': collection(slug: $s' . $i . ') {
                    id
                    name
                    slug
                    description
                    featuredAsset { preview }
                    parent { id name slug }
                    children { id name slug featuredAsset { preview } }
                }';
            $vars[ 's' . $i ] = $slug;
        }
        $query    = 'query CollectionsBySlug(' . implode( ', ', $defs ) . ') { ' . implode( ' ', $sels ) . ' }';
        $envelope = self::graphql_payload( $query, $vars );
        $data     = is_array( $envelope ) && is_array( $envelope['data'] ?? null ) ? $envelope['data'] : null;
        if ( ! is_array( $data ) ) {
            return null;
        }
        $items = [];
        for ( $i = 0; $i < $n; $i++ ) {
            $row = $data[ 'c' . $i ] ?? null;
            if ( is_array( $row ) ) {
                $items[] = $row;
            }
        }
        if ( ! $items ) {
            return null;
        }
        return [
            'totalItems' => count( $items ),
            'items'      => $items,
        ];
    }

    /** Collections per catalog API call (chameleonCollectionNav returns at most 100). */
    const COLLECTION_PAGE = 100;

    /**
     * Every collection on the channel, read COLLECTION_PAGE at a time (each page cached like
     * get_collections()). Null when any page could not be read, so callers never cache a partial
     * list. Stops when a page comes back short or repeats rows it already returned (the API
     * clamps very large offsets).
     *
     * @return array{totalItems: int, items: array<int, array<string, mixed>>}|null
     */
    public static function get_all_collections(): ?array {
        $items = [];
        $seen  = [];
        for ( $skip = 0; ; $skip += self::COLLECTION_PAGE ) {
            $page = self::get_collections( [], $skip );
            if ( ! is_array( $page ) ) {
                return null;
            }
            $rows  = is_array( $page['items'] ?? null ) ? $page['items'] : [];
            $added = 0;
            foreach ( $rows as $row ) {
                $id = is_array( $row ) ? (string) ( $row['id'] ?? '' ) : '';
                if ( $id === '' || isset( $seen[ $id ] ) ) {
                    continue;
                }
                $seen[ $id ] = true;
                $items[]     = $row;
                $added++;
            }
            $total = (int) ( $page['totalItems'] ?? 0 );
            if ( count( $rows ) < self::COLLECTION_PAGE || $added === 0 || ( $total > 0 && count( $items ) >= $total ) ) {
                break;
            }
        }
        return [
            'totalItems' => count( $items ),
            'items'      => $items,
        ];
    }

    /**
     * Fetch collections. Pass slugs to load only those tiles (collection-nav SSR).
     * Without slugs, `$skip` pages through the channel's collections (see get_all_collections()).
     *
     * @param array $slugs Optional requested slugs.
     */
    public static function get_collections( array $slugs = [], int $skip = 0 ): ?array {
        $wanted    = self::sanitize_collection_slugs( $slugs );
        if ( $slugs && ! $wanted ) {
            return [
                'totalItems' => 0,
                'items'      => [],
            ];
        }
        $skip      = $wanted ? 0 : max( 0, $skip );
        $cache_key = 'lesuto_collections_g4';
        if ( $wanted ) {
            $cache_key .= '_' . md5( implode( ',', $wanted ) );
        } elseif ( $skip > 0 ) {
            $cache_key .= '_s' . $skip;
        }
        // Read from the visitor's country store on a brand website.
        $cache_key .= self::cache_scope();
        $cached = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        $take = $wanted ? min( self::COLLECTION_PAGE, max( count( $wanted ), 1 ) ) : self::COLLECTION_PAGE;
        $nav_core = '
                        id
                        name
                        slug
                        description
                        featuredAsset { preview }
                        parent { id name slug }
        ';
        $nav_fields = $nav_core . '
                        children { id name slug featuredAsset { preview } productCount }
                        productCount
        ';
        $nav_fields_no_count = $nav_core . '
                        children { id name slug featuredAsset { preview } }
        ';
        $nav_vars = [
            'take' => $take,
            'skip' => $skip,
        ];
        if ( $wanted ) {
            $nav_vars['slugs'] = $wanted;
        }

        $nav_try = self::collection_nav_payload( $nav_fields, $nav_vars, (bool) $wanted );
        $payload = $nav_try['items'];
        $nav_payload = $nav_try['envelope'];
        if ( ! $payload && $nav_payload && self::graphql_unknown_field( $nav_payload, 'productCount' ) ) {
            $retry = self::collection_nav_payload( $nav_fields_no_count, $nav_vars, (bool) $wanted );
            $payload = $retry['items'];
        }

        if ( ! $payload && $wanted ) {
            $payload = self::collections_by_slug_payload( $wanted );
        }

        if ( ! $payload && ! $wanted && $nav_payload && (
            self::graphql_unknown_field( $nav_payload, 'chameleonCollectionNav' )
            || self::graphql_unknown_field( $nav_payload, 'productCount' )
        ) ) {
            $options = [
                'take'   => $take,
                'skip'   => $skip,
                'filter' => [ 'slug' => [ 'notEq' => '__root_collection__' ] ],
            ];
            $fallback = '
                query Collections($options: CollectionListOptions) {
                    collections(options: $options) {
                        totalItems
                        items {
                            id
                            name
                            slug
                            description
                            featuredAsset { preview }
                            parent { id name slug }
                        }
                    }
                }
            ';
            $data = self::graphql( $fallback, [ 'options' => $options ] );
            if ( $data && isset( $data['collections'] ) ) {
                $payload = $data['collections'];
            }
        }

        if ( $payload ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $payload, $ttl );
            return $payload;
        }

        return null;
    }

    /**
     * Search products with faceted filtering.
     *
     * `$plan_id` is an exact legacy plan number filter (e.g. 015-1086). It matches the
     * planId index field only, never fuzzy.
     */
    public static function search_products( string $term = '', array $facet_value_ids = [], string $sort = '', int $page = 1, int $per_page = 12, ?string $collection_slug = null, string $product_type = '', string $plan_id = '' ): ?array {
        $page      = max( 1, $page );
        $per_page  = max( 1, min( 200, $per_page ) );
        $country   = Lesuto_Country::for_catalog();
        $cache_key = 'lesuto_search_' . md5( $term . implode( ',', $facet_value_ids ) . $sort . $page . $per_page . ( $collection_slug ?? '' ) . $country . $product_type . '|plan:' . $plan_id );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached;
        }

        $skip      = ( $page - 1 ) * $per_page;
        $variables = [
            'input' => [
                'take'  => $per_page,
                'skip'  => $skip,
                'groupByProduct' => true,
            ],
        ];

        if ( $term ) {
            $variables['input']['term'] = $term;
        }
        if ( $collection_slug ) {
            $variables['input']['collectionSlug'] = $collection_slug;
        }
        if ( $product_type ) {
            $variables['input']['productType'] = $product_type;
        }
        if ( $plan_id !== '' ) {
            $variables['input']['planId'] = $plan_id;
        }
        if ( $country ) {
            $variables['input']['shippingCountryCode'] = $country;
        }
        if ( ! empty( $facet_value_ids ) ) {
            $variables['input']['facetValueIds'] = array_values( $facet_value_ids );
        }
        if ( $sort ) {
            $sort_map = [
                'price-asc'  => [ 'price' => 'ASC' ],
                'price-desc' => [ 'price' => 'DESC' ],
                'name-asc'   => [ 'name' => 'ASC' ],
                'name-desc'  => [ 'name' => 'DESC' ],
            ];
            if ( isset( $sort_map[ $sort ] ) ) {
                $variables['input']['sort'] = $sort_map[ $sort ];
            }
        }

        // Per-site product allocation: inject collectionIds filter
        $site_filter = self::get_site_collection_filter();
        if ( $site_filter ) {
            $variables['input']['collectionIds'] = $site_filter;
        }

        $query = '
            query($input: ChameleonSearchInput!) {
                chameleonSearch(input: $input) {
                    totalItems
                    items {
                        productId
                        productName
                        slug
                        description
                        productAsset { preview }
                        priceWithTax {
                            ... on SinglePrice { value }
                            ... on PriceRange { min max }
                        }
                        currencyCode
                        channelIds
                        channelTokens
                        collectionIds
                        customProductMappings {
                            productType
                            typeAttributes
                            freeShipping
                            inStock
                            basePrice
                        }
                        customProductVariantMappings {
                            isDigitalDelivery
                            compareAtPrice
                            mapPrice
                        }
                    }
                    facetValues {
                        count
                        facetValue {
                            id
                            name
                            facet { id name }
                        }
                    }
                }
            }
        ';

        $data = self::graphql( $query, $variables, null, true );

        if ( $data && isset( $data['chameleonSearch'] ) ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $data['chameleonSearch'], $ttl );
            return $data['chameleonSearch'];
        }

        return null;
    }

    /**
     * Fetch related products by collection IDs.
     */
    public static function get_related_products( array $collection_ids, string $exclude_product_id, int $limit = 6 ): ?array {
        if ( empty( $collection_ids ) ) {
            return null;
        }

        // Use the first collection for related lookup
        $query = '
            query($collectionId: ID!, $take: Int!) {
                collection(id: $collectionId) {
                    productVariants(options: { take: $take }) {
                        items {
                            product {
                                id
                                name
                                slug
                                featuredAsset { preview }
                                variants {
                                    priceWithTax
                                    currencyCode
                                }
                            }
                        }
                    }
                }
            }
        ';

        $data = self::graphql( $query, [
            'collectionId' => $collection_ids[0],
            'take'         => $limit + 5,
        ] );

        if ( ! is_array( $data ) ) {
            return null;
        }

        $variants = $data['collection']['productVariants']['items'] ?? [];
        if ( ! is_array( $variants ) ) {
            return null;
        }
        $products = [];
        $seen_ids = [];

        foreach ( $variants as $v ) {
            if ( ! is_array( $v ) ) {
                continue;
            }
            $p = $v['product'] ?? null;
            if ( ! is_array( $p ) ) {
                continue;
            }
            $pid = $p['id'] ?? null;
            if ( $pid === null || $pid === '' || $pid === $exclude_product_id || in_array( $pid, $seen_ids, true ) ) {
                continue;
            }
            $seen_ids[] = $pid;

            $first_variant = ( ! empty( $p['variants'] ) && isset( $p['variants'][0] ) && is_array( $p['variants'][0] ) )
                ? $p['variants'][0]
                : [];
            $price    = isset( $first_variant['priceWithTax'] ) ? $first_variant['priceWithTax'] : 0;
            $currency = ! empty( $first_variant['currencyCode'] ) ? $first_variant['currencyCode'] : 'USD';

            $products[] = [
                'productId'    => $pid,
                'productName'  => $p['name'] ?? '',
                'slug'         => $p['slug'] ?? '',
                'productAsset' => $p['featuredAsset'] ?? null,
                'priceWithTax' => [ 'value' => $price ],
                'currencyCode' => $currency,
            ];
            if ( count( $products ) >= $limit ) {
                break;
            }
        }

        return $products;
    }

    /**
     * Homepage CMS sections for [lesuto_homepage], from the CMS plugin's `page(slug: "home")`
     * blocks (the storefront's StoreContent). Null when the merchant has no homepage content.
     */
    public static function get_cms_content(): ?array {
        $cache_key = 'lesuto_cms_home_v2';
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return $cached ?: null;
        }

        // Site content: the connected store's own homepage, never a brand visitor's country store.
        $data     = self::graphql( Lesuto_Cms_Home::QUERY, [], self::site_channel_token() );
        $sections = Lesuto_Cms_Home::sections_from_blocks( $data['page']['blocks'] ?? null );

        if ( null !== $data ) {
            // Cache "no content" too (as []), so pages without a homepage don't re-query every view.
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $sections, $ttl );
        }

        return $sections ?: null;
    }

    /**
     * Fetch order by code (for order confirmation).
     */
    public static function get_order_by_code( string $code ): ?array {
        $query = '
            query($code: String!) {
                orderByCode(code: $code) {
                    id
                    code
                    state
                    totalWithTax
                    subTotalWithTax
                    shippingWithTax
                    currencyCode
                    createdAt
                    lines {
                        quantity
                        linePriceWithTax
                        productVariant { name }
                        featuredAsset { preview }
                    }
                    shippingAddress {
                        fullName streetLine1 streetLine2
                        city province postalCode country
                    }
                    shippingLines {
                        shippingMethod { name }
                        priceWithTax
                    }
                    payments {
                        method amount state
                    }
                    customer {
                        emailAddress
                    }
                }
            }
        ';

        $data = self::graphql( $query, [ 'code' => $code ] );
        if ( ! is_array( $data ) ) {
            return null;
        }
        return $data['orderByCode'] ?? null;
    }

    /**
     * Guest order lookup. Verifies email and does not reveal whether the code exists.
     */
    public static function lookup_guest_order( string $code, string $email ): ?array {
        $order = self::get_order_by_code( $code );
        if ( ! is_array( $order ) ) {
            return null;
        }
        $order_email = strtolower( trim( (string) ( $order['customer']['emailAddress'] ?? '' ) ) );
        if ( $order_email === '' || $order_email !== strtolower( trim( $email ) ) ) {
            return null;
        }
        unset( $order['customer'] );
        if ( isset( $order['shippingAddress'] ) && is_array( $order['shippingAddress'] ) ) {
            $street = (string) ( $order['shippingAddress']['streetLine1'] ?? '' );
            $order['shippingAddress']['streetLine1'] = $street !== '' ? preg_replace( '/\d+/', '***', $street ) : '';
            unset( $order['shippingAddress']['streetLine2'] );
        }
        return $order;
    }

    /**
     * Fetch product reviews for a given product slug.
     */
    public static function get_reviews( string $product_slug, int $take = 10, int $skip = 0 ): ?array {
        $cache_key = 'lesuto_reviews_' . md5( $product_slug . $take . $skip ) . self::cache_scope();
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }

        $query = '
            query($slug: String!, $take: Int, $skip: Int) {
                productReviews(productSlug: $slug, options: { take: $take, skip: $skip, sort: { createdAt: DESC } }) {
                    items { id authorName rating body summary createdAt }
                    totalItems
                }
                product(slug: $slug) { name customFields }
            }
        ';
        $data = self::graphql( $query, [ 'slug' => $product_slug, 'take' => $take, 'skip' => $skip ] );
        if ( $data ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $data, $ttl );
            return $data;
        }
        return null;
    }

    /**
     * Fetch blog posts. Site-scoped: this website's blog scope decides which posts it shows.
     */
    public static function get_blog_posts( int $take = 10, int $skip = 0, string $tag = '' ): ?array {
        $cache_key = 'lesuto_blog_' . md5( $take . $skip . $tag . '|' . self::blog_site_key() );
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }

        $query = '
            query($take: Int, $skip: Int, $tag: String) {
                channelBlogPosts(limit: $take, offset: $skip, tag: $tag) {
                    items { id title slug excerpt featuredImageUrl featuredImage publishedAt tags author }
                    totalItems
                }
            }
        ';
        $data = self::graphql( $query, [ 'take' => $take, 'skip' => $skip, 'tag' => $tag ?: null ], self::site_channel_token(), true );
        if ( $data && isset( $data['channelBlogPosts'] ) ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $data['channelBlogPosts'], $ttl );
            return $data['channelBlogPosts'];
        }
        return null;
    }

    /** Site key the blog caches are keyed by, so a reconnect to another website never serves its posts. */
    private static function blog_site_key(): string {
        return (string) get_option( 'lesuto_site_key', '' );
    }

    /**
     * Fetch a single blog post by slug.
     */
    public static function get_blog_post( string $slug ): ?array {
        return self::lookup_blog_post( $slug )['post'];
    }

    /**
     * Blog article lookup with the same found / missing / unavailable states as products: only
     * a well-formed answer of `channelBlogPost: null` proves the article does not exist.
     * Remembered for the request; found articles are cached like other catalog reads.
     *
     * @return array{state: string, post: array<string, mixed>|null}
     */
    public static function lookup_blog_post( string $slug ): array {
        $slug = sanitize_title( $slug );
        if ( $slug === '' ) {
            return [ 'state' => self::LOOKUP_MISSING, 'post' => null ];
        }
        return self::$lookup_memo[ 'blog:' . $slug ] ??= self::fetch_blog_post( $slug );
    }

    /**
     * @return array{state: string, post: array<string, mixed>|null}
     */
    private static function fetch_blog_post( string $slug ): array {
        $cache_key = 'lesuto_blog_post_' . md5( $slug . '|' . self::blog_site_key() );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return [ 'state' => self::LOOKUP_FOUND, 'post' => $cached ];
        }
        $query = '
            query($slug: String!) {
                channelBlogPost(slug: $slug) {
                    id title slug body content excerpt featuredImageUrl featuredImage publishedAt tags author
                }
            }
        ';
        // Site-scoped: an article scoped to another website of this channel is missing here.
        // The connected store's token: a brand website's blog is the site's, not a country store's.
        $payload = self::graphql_payload( $query, [ 'slug' => $slug ], self::site_channel_token(), true );
        if ( ! is_array( $payload ) || ! empty( $payload['errors'] ) || ! is_array( $payload['data'] ?? null ) ) {
            return [ 'state' => self::LOOKUP_UNAVAILABLE, 'post' => null ];
        }
        $post = $payload['data']['channelBlogPost'] ?? null;
        if ( ! is_array( $post ) ) {
            return [ 'state' => self::LOOKUP_MISSING, 'post' => null ];
        }
        set_transient( $cache_key, $post, intval( get_option( 'lesuto_cache_ttl', 300 ) ) );
        return [ 'state' => self::LOOKUP_FOUND, 'post' => $post ];
    }

    /**
     * Fetch feed products (trending, new-arrivals, popular, featured).
     */
    public static function get_feed( string $type = 'trending', int $limit = 8, string $collection = '', string $product_type = '' ): ?array {
        $cache_key = 'lesuto_feed_' . md5( $type . $limit . $collection . $product_type ) . self::cache_scope();
        $cached    = get_transient( $cache_key );
        if ( false !== $cached ) {
            return $cached;
        }

        $input = [ 'take' => $limit ];
        if ( $collection ) {
            $input['collectionSlug'] = $collection;
        }
        if ( $product_type ) {
            $input['productType'] = $product_type;
        }
        $sort = [];
        switch ( $type ) {
            case 'new-arrivals':
                $sort = [ 'createdAt' => 'DESC' ];
                break;
            case 'price-asc':
                $sort = [ 'price' => 'ASC' ];
                break;
            default:
                $sort = [ 'createdAt' => 'DESC' ];
        }
        $input['sort'] = $sort;

        $site_filter = self::get_site_collection_filter();
        if ( $site_filter ) {
            $input['collectionIds'] = $site_filter;
        }

        $query = '
            query($input: ChameleonSearchInput!) {
                chameleonSearch(input: $input) {
                    items {
                        productId productName slug description
                        productAsset { preview }
                        priceWithTax { ... on SinglePrice { value } ... on PriceRange { min max } }
                        currencyCode
                        channelIds
                        channelTokens
                        collectionIds
                        customProductMappings {
                            productType
                            typeAttributes
                            freeShipping
                            inStock
                            basePrice
                        }
                        customProductVariantMappings {
                            isDigitalDelivery
                            compareAtPrice
                            mapPrice
                        }
                    }
                }
            }
        ';
        $data = self::graphql( $query, [ 'input' => $input ], null, true );
        if ( $data && isset( $data['chameleonSearch']['items'] ) ) {
            $ttl = intval( get_option( 'lesuto_cache_ttl', 300 ) );
            set_transient( $cache_key, $data['chameleonSearch']['items'], $ttl );
            return $data['chameleonSearch']['items'];
        }
        return null;
    }

    /**
     * Purge the host site's full-page cache after a layout-affecting config publish.
     *
     * Server-rendered shortcode HTML (promo layers, layout wrappers) is stored by
     * whatever page cache the site runs. Without this a published Studio change
     * stays invisible until that cache expires. Every call is guarded so a missing
     * cache plugin is a no-op, and `lesuto_page_cache_purge` lets a host with a
     * CDN or managed cache hook its own purge.
     */
    public static function purge_page_cache(): void {
        if ( function_exists( 'rocket_clean_domain' ) ) {
            rocket_clean_domain();
        }
        if ( function_exists( 'w3tc_flush_all' ) ) {
            w3tc_flush_all();
        }
        if ( function_exists( 'wp_cache_clear_cache' ) ) {
            wp_cache_clear_cache();
        }
        if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
            sg_cachepress_purge_cache();
        }
        if ( has_action( 'litespeed_purge_all' ) || defined( 'LSCWP_V' ) ) {
            do_action( 'litespeed_purge_all' );
        }
        if ( function_exists( 'wpfc_clear_all_cache' ) ) {
            wpfc_clear_all_cache( true );
        }
        // Breeze (Cloudways default) clears its page cache, minified files and Varnish.
        if ( has_action( 'breeze_clear_all_cache' ) ) {
            do_action( 'breeze_clear_all_cache' );
        }
        do_action( 'lesuto_page_cache_purge' );
    }

    /**
     * Purge all product/collection caches.
     */
    public static function purge_cache(): void {
        global $wpdb;
        self::$lookup_memo = [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_lesuto_' ) . '%'
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_timeout_lesuto_' ) . '%'
            )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_lcc_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_lcc_' ) . '%'
            )
        );
    }
}
