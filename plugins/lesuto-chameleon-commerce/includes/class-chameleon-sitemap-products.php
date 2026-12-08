<?php
/**
 * Lesuto Chameleon Commerce - product sitemap pages
 *
 * The products sitemap is split into numbered child sitemaps of URLS_PER_SITEMAP products each
 * (lesuto-sitemap-products.xml, lesuto-sitemap-products-2.xml, ...), so a catalog of any size is
 * listed in full and every file stays far inside the protocol limits (50,000 URLs, 50 MB).
 *
 * The catalog is read in name order, so the order is stable between requests and regional
 * copies of one product (slug, slug-ca, slug-uk, slug-au) sit next to each other. A family
 * belongs to the child holding its first member: a child skips families that already started on
 * the page before it and looks one page ahead to prefer the unsuffixed slug of a family that
 * continues.
 *
 * Paging: by cursor (Lesuto_API::product_rows, chameleonSearch search_after), which has no depth
 * limit. Child N reads ROWS_PER_SITEMAP rows (variants) from where child N-1 ended; that start
 * is cached, and a child whose start is not cached walks forward from the nearest one that is.
 * Against an API without cursor paging, the offset path stands in: child N reads product pages
 * (N-1)*K+1 .. N*K by skip/take, which stops at the API's 10,000-row window.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Sitemap_Products {

    /** chameleonSearch returns at most 100 items per request. */
    const PRODUCT_TAKE = 100;

    /** Products per child sitemap. */
    const URLS_PER_SITEMAP = 1000;

    /** Protocol ceiling for one sitemap file. Only the last child can grow toward it. */
    const PROTOCOL_MAX_URLS = 50000;

    /** Stable order for paging: product name, then product id (chameleonSearch tie-break). */
    const SORT = 'name-asc';

    /** Cursor rows (variants) per child sitemap; a child lists at most this many products. */
    const ROWS_PER_SITEMAP = 1000;

    /** Children the index advertises at most (one million rows). */
    const MAX_CURSOR_CHILDREN = 1000;

    /** Cached start of each cursor child: [ cursor, families of the page before it ]. */
    const CURSOR_START_PREFIX = 'lesuto_smc1_';

    /** How long a child's start stays cached (the child itself is cached as long). */
    const CURSOR_START_TTL = 6 * HOUR_IN_SECONDS;

    /**
     * Rows the catalog API can page to by offset. chameleonSearch pages Elasticsearch with
     * from/size (chameleon-admin chameleon-search/services/chameleon-query.service.ts) and the
     * product index keeps the default index.max_result_window of 10,000, so any request with
     * skip + take above it errors. Sitemaps stop there and advertise no child past it, until the
     * API offers cursor paging (search_after) for a full export.
     */
    const SEARCH_RESULT_WINDOW = 10000;

    /**
     * Child sitemaps needed for this catalog. Null when the catalog could not be read.
     */
    public static function page_count( string $country ): ?int {
        $probe = Lesuto_API::product_rows( '', $country, 1 );
        if ( $probe === Lesuto_API::CURSOR_UNSUPPORTED ) {
            return self::offset_page_count( $country );
        }
        if ( ! is_array( $probe ) ) {
            return null;
        }
        return max( 1, min( self::MAX_CURSOR_CHILDREN, (int) ceil( $probe['total'] / self::ROWS_PER_SITEMAP ) ) );
    }

    /**
     * Product slugs (one per family) for child sitemap `$page`.
     *
     * @return string[]
     * @throws \RuntimeException When a catalog page cannot be read (never cache a partial file).
     */
    public static function slugs( int $page, string $country ): array {
        $probe = Lesuto_API::product_rows( '', $country, 1 );
        if ( $probe === Lesuto_API::CURSOR_UNSUPPORTED ) {
            return self::offset_slugs( $page, $country );
        }
        if ( ! is_array( $probe ) ) {
            throw new \RuntimeException( 'catalog unavailable' );
        }
        $count = max( 1, min( self::MAX_CURSOR_CHILDREN, (int) ceil( $probe['total'] / self::ROWS_PER_SITEMAP ) ) );
        if ( $page < 1 || $page > $count ) {
            return [];
        }

        // Walk forward from the nearest cached start: each child's end is the next one's start.
        $start = [ 'cursor' => '', 'before' => [] ];
        $from  = 1;
        for ( $p = $page; $p > 1; $p-- ) {
            $known = get_transient( self::cursor_start_key( $country, $p ) );
            if ( is_array( $known ) && is_string( $known['cursor'] ?? null ) && $known['cursor'] !== '' ) {
                $start = $known;
                $from  = $p;
                break;
            }
        }
        for ( $p = $from; ; $p++ ) {
            [ $slugs, $next ] = self::cursor_child( $start, $country, $p >= $count );
            if ( $next !== null ) {
                set_transient( self::cursor_start_key( $country, $p + 1 ), $next, self::CURSOR_START_TTL );
            }
            if ( $p === $page ) {
                return $slugs;
            }
            if ( $next === null ) {
                return []; // The catalog ended before this child.
            }
            $start = $next;
        }
    }

    /**
     * One cursor child: its family slugs and where the next child starts (null at the end).
     *
     * @param array{cursor: string, before: string[]} $start
     * @return array{0: string[], 1: array{cursor: string, before: string[]}|null}
     */
    private static function cursor_child( array $start, string $country, bool $is_last ): array {
        $before    = array_fill_keys( array_map( 'strval', (array) ( $start['before'] ?? [] ) ), true );
        $cursor    = (string) $start['cursor'];
        $by_family = [];
        $pages     = (int) ( self::ROWS_PER_SITEMAP / self::PRODUCT_TAKE );
        $last_page = [];
        for ( $read = 1; ; $read++ ) {
            $rows = Lesuto_API::product_rows( $cursor, $country, self::PRODUCT_TAKE );
            if ( ! is_array( $rows ) ) {
                throw new \RuntimeException( 'catalog unavailable' );
            }
            $last_page = [];
            foreach ( $rows['slugs'] as $slug ) {
                self::keep( $by_family, $before, $slug, true );
                $last_page[ self::canonical_family( $slug ) ] = true;
            }
            if ( $rows['next'] === null ) {
                return [ array_values( $by_family ), null ];
            }
            $cursor = $rows['next'];
            if ( $read >= $pages ) {
                // The last child keeps reading while rows remain, so a total that was low (the
                // catalog grew after the probe was cached) never drops the tail.
                if ( ! $is_last || count( $by_family ) >= self::PROTOCOL_MAX_URLS - self::PRODUCT_TAKE ) {
                    break;
                }
            }
        }
        // Look ahead: a family that continues into the next child keeps its unsuffixed slug.
        $peek = Lesuto_API::product_rows( $cursor, $country, self::PRODUCT_TAKE );
        foreach ( is_array( $peek ) ? $peek['slugs'] : [] as $slug ) {
            self::keep( $by_family, $before, $slug, false );
        }
        return [ array_values( $by_family ), [ 'cursor' => $cursor, 'before' => array_keys( $last_page ) ] ];
    }

    private static function cursor_start_key( string $country, int $page ): string {
        return self::CURSOR_START_PREFIX . md5( strtoupper( $country ) . '|' . (string) get_option( 'lesuto_site_key', '' ) ) . '_' . $page;
    }

    /**
     * Offset path (API without cursor paging): child sitemaps from the API's product total,
     * up to the search window. Null when the catalog could not be read.
     */
    private static function offset_page_count( string $country ): ?int {
        $first = self::api_page( 1, $country );
        if ( $first === null ) {
            return null;
        }
        $total = min( (int) ( $first['totalItems'] ?? 0 ), self::SEARCH_RESULT_WINDOW );
        return max( 1, (int) ceil( $total / self::URLS_PER_SITEMAP ) );
    }

    /** API page `$api_page` lies inside the window the search API can serve. */
    public static function within_window( int $api_page ): bool {
        return $api_page >= 1 && $api_page * self::PRODUCT_TAKE <= self::SEARCH_RESULT_WINDOW;
    }

    /**
     * Offset path: product slugs (one per family) for child sitemap `$page`.
     *
     * @return string[]
     * @throws \RuntimeException When a catalog page cannot be read (never cache a partial file).
     */
    private static function offset_slugs( int $page, string $country ): array {
        $per_child = (int) ( self::URLS_PER_SITEMAP / self::PRODUCT_TAKE );
        $first     = ( $page - 1 ) * $per_child + 1;
        $last      = $page * $per_child;
        $is_last   = $page >= (int) self::offset_page_count_or_fail( $country );

        $before = [];
        if ( $first > 1 ) {
            foreach ( self::items_or_fail( $first - 1, $country )[0] as $slug ) {
                $before[ self::canonical_family( $slug ) ] = true;
            }
        }

        $by_family = [];
        $api_page  = $first;
        while ( true ) {
            [ $slugs, $returned ] = self::items_or_fail( $api_page, $country );
            foreach ( $slugs as $slug ) {
                self::keep( $by_family, $before, $slug, true );
            }
            if ( $returned < self::PRODUCT_TAKE || ! self::within_window( $api_page + 1 ) ) {
                // End of the catalog (or of what the API serves): nothing to look ahead to.
                return array_values( $by_family );
            }
            if ( $api_page >= $last ) {
                // The last child keeps reading while pages come back full, so a total that was
                // low (the catalog grew after page 1 was cached) never drops the tail.
                if ( ! $is_last || count( $by_family ) >= self::PROTOCOL_MAX_URLS - self::PRODUCT_TAKE ) {
                    break;
                }
            }
            $api_page++;
        }

        // Look ahead: a family that continues on the next page keeps its unsuffixed slug. Best
        // effort: when that page cannot be read (an outage, or the end of what the search API
        // serves by offset) this child is still complete, only a straddling family may keep
        // its regional slug.
        $next = self::api_page( $api_page + 1, $country );
        foreach ( (array) ( $next['items'] ?? [] ) as $product ) {
            $slug = sanitize_title( (string) ( is_array( $product ) ? ( $product['slug'] ?? '' ) : '' ) );
            if ( $slug !== '' ) {
                self::keep( $by_family, $before, $slug, false );
            }
        }
        return array_values( $by_family );
    }

    /**
     * Regional copies (slug-ca / slug-uk / slug-au) share one sitemap loc.
     * Prefer the unsuffixed family slug when it exists.
     */
    public static function canonical_family( string $slug ): string {
        $trimmed = sanitize_title( $slug );
        return (string) preg_replace( '/-(ca|uk|au)$/', '', $trimmed );
    }

    /**
     * @param array<string, string> $by_family
     * @param array<string, bool>   $before    Families that started on the previous child.
     */
    private static function keep( array &$by_family, array $before, string $slug, bool $may_add ): void {
        $family = self::canonical_family( $slug );
        if ( isset( $before[ $family ] ) ) {
            return;
        }
        if ( ! isset( $by_family[ $family ] ) ) {
            if ( $may_add ) {
                $by_family[ $family ] = $slug;
            }
            return;
        }
        if ( $slug === $family ) {
            $by_family[ $family ] = $slug;
        }
    }

    private static function offset_page_count_or_fail( string $country ): int {
        $count = self::offset_page_count( $country );
        if ( $count === null ) {
            throw new \RuntimeException( 'catalog unavailable' );
        }
        return $count;
    }

    /**
     * Sanitized slugs on one API page, and how many items the API returned (a full page means
     * the catalog may continue).
     *
     * @return array{0: string[], 1: int}
     */
    private static function items_or_fail( int $api_page, string $country ): array {
        $data = self::api_page( $api_page, $country );
        if ( $data === null ) {
            throw new \RuntimeException( 'catalog unavailable' );
        }
        $items = is_array( $data['items'] ?? null ) ? $data['items'] : [];
        $out   = [];
        foreach ( $items as $product ) {
            $slug = sanitize_title( (string) ( is_array( $product ) ? ( $product['slug'] ?? '' ) : '' ) );
            if ( $slug !== '' ) {
                $out[] = $slug;
            }
        }
        return [ $out, count( $items ) ];
    }

    private static function api_page( int $api_page, string $country ): ?array {
        $data = Lesuto_API::get_products( $api_page, self::PRODUCT_TAKE, null, '', self::SORT, '', $country );
        return is_array( $data ) ? $data : null;
    }
}
