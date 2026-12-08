<?php
/**
 * Lesuto Chameleon Commerce — Catalog sitemaps
 *
 * Registers product, collection, brand, and type URLs with WordPress core
 * sitemaps, Yoast, and Rank Math. Visitor Geo-IP and leftover country cookies
 * are never used; entries use the merchant store default country.
 *
 * Large catalogs are split into numbered child sitemaps: /lesuto-sitemap-products.xml is page 1
 * (the URL every existing install already submitted), /lesuto-sitemap-products-2.xml page 2,
 * and so on. /lesuto-sitemap.xml is the index of every child; Yoast, Rank Math and the core
 * sitemap index list every child too.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Sitemap {

    const CACHE_TTL     = 6 * HOUR_IN_SECONDS;
    const KINDS         = [ 'products', 'collections', 'brands', 'types' ];

    /** Collections per child sitemap (products: Lesuto_Sitemap_Products::URLS_PER_SITEMAP). */
    const URLS_PER_SITEMAP = 1000;

    /** Bump when the rewrite rules below change, so installed sites flush them once. */
    const REWRITE_VERSION = '3';

    /** Seconds a crawler is told to wait when the catalog could not be read. */
    const RETRY_AFTER = 300;

    public static function instance(): void {
        add_action( 'init', [ __CLASS__, 'register_core_providers' ], 20 );
        add_action( 'init', [ __CLASS__, 'register_public_rewrites' ], 20 );
        add_filter( 'query_vars', [ __CLASS__, 'query_vars' ] );
        add_action( 'template_redirect', [ __CLASS__, 'maybe_render_xml' ] );
        add_filter( 'wpseo_sitemap_index', [ __CLASS__, 'yoast_index' ] );
        add_action( 'init', [ __CLASS__, 'register_yoast_sitemap' ], 30 );
        add_filter( 'rank_math/sitemap/providers', [ __CLASS__, 'rank_math_providers' ] );
        add_filter( 'rewrite_rules_array', [ __CLASS__, 'sitemap_rules_first' ], PHP_INT_MAX );
    }

    /**
     * Rank Math and Yoast register a catch-all ([^/]+?)-sitemap([0-9]+)?\.xml$ ahead of ours, which
     * claimed /lesuto-sitemap.xml as their own (404). Our sitemap rules go first in the stored set.
     *
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public static function sitemap_rules_first( $rules ) {
        if ( ! is_array( $rules ) ) {
            return $rules;
        }
        $ours = [];
        foreach ( $rules as $regex => $query ) {
            if ( is_string( $query ) && strpos( $query, 'lesuto_sitemap=' ) !== false ) {
                $ours[ $regex ] = $query;
                unset( $rules[ $regex ] );
            }
        }
        return $ours + $rules;
    }

    public static function is_available(): bool {
        return class_exists( 'Lesuto_Settings' ) && Lesuto_Settings::is_connected();
    }

    public static function register_core_providers(): void {
        if ( ! self::is_available() ) {
            return;
        }
        if ( ! function_exists( 'wp_register_sitemap_provider' ) ) {
            return;
        }
        if ( ! class_exists( 'Lesuto_Catalog_Sitemap_Provider' ) ) {
            return;
        }
        wp_register_sitemap_provider( 'lesuto-catalog', new Lesuto_Catalog_Sitemap_Provider() );
    }

    public static function register_public_rewrites(): void {
        add_rewrite_rule(
            '^lesuto-sitemap\.xml/?$',
            'index.php?lesuto_sitemap=index',
            'top'
        );
        add_rewrite_rule(
            '^lesuto-sitemap-(products|collections|brands|types)(?:-([0-9]+))?\.xml/?$',
            'index.php?lesuto_sitemap=$matches[1]&lesuto_sitemap_page=$matches[2]',
            'top'
        );
        add_filter( 'redirect_canonical', [ __CLASS__, 'keep_xml_extension' ], 10, 2 );
    }

    public static function keep_xml_extension( $redirect, $requested ) {
        if ( is_string( $requested ) && preg_match( '#lesuto-sitemap(-(products|collections|brands|types)(-[0-9]+)?)?\.xml#', $requested ) ) {
            return false;
        }
        return $redirect;
    }

    public static function query_vars( array $vars ): array {
        $vars[] = 'lesuto_sitemap';
        $vars[] = 'lesuto_sitemap_page';
        return $vars;
    }

    public static function maybe_render_xml(): void {
        $kind = sanitize_key( (string) get_query_var( 'lesuto_sitemap', '' ) );
        if ( $kind === '' ) {
            return;
        }
        if ( $kind !== 'index' && ! in_array( $kind, self::KINDS, true ) ) {
            return;
        }
        if ( ! self::is_available() ) {
            status_header( 404 );
            exit;
        }
        if ( $kind === 'index' ) {
            self::render_index();
        }
        self::render_xml( $kind, max( 1, (int) get_query_var( 'lesuto_sitemap_page', 1 ) ) );
    }

    /**
     * Public URL of one child sitemap. Page 1 keeps the original unnumbered path.
     */
    public static function child_url( string $kind, int $page = 1 ): string {
        return home_url( '/lesuto-sitemap-' . $kind . ( $page > 1 ? '-' . $page : '' ) . '.xml' );
    }

    /**
     * Child sitemaps of one kind. Brands and types always fit one file. Null when the catalog
     * could not be read to count them.
     */
    public static function page_count( string $kind ): ?int {
        if ( ! in_array( $kind, self::KINDS, true ) || ! self::is_available() ) {
            return null;
        }
        if ( $kind === 'products' ) {
            if ( ! Lesuto_Chameleon_Commerce::has_product_route() ) {
                return 1;
            }
            return Lesuto_Sitemap_Products::page_count( self::country() );
        }
        if ( $kind === 'collections' ) {
            $all = self::all_collection_entries();
            return $all === null ? null : max( 1, (int) ceil( count( $all ) / self::URLS_PER_SITEMAP ) );
        }
        return 1;
    }

    /**
     * Every child sitemap URL, in kind order. A kind that could not be counted lists its first
     * page, so the index never loses the URL search engines already know.
     *
     * @return string[]
     */
    public static function child_urls(): array {
        $urls = [];
        foreach ( self::KINDS as $kind ) {
            $pages = self::page_count( $kind ) ?? 1;
            for ( $page = 1; $page <= $pages; $page++ ) {
                $urls[] = self::child_url( $kind, $page );
            }
        }
        return $urls;
    }

    public static function index_xml(): string {
        $lastmod = gmdate( 'c' );
        $xml     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml    .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ( self::child_urls() as $url ) {
            $xml .= '<sitemap><loc>' . esc_url( $url ) . '</loc><lastmod>' . esc_html( $lastmod ) . '</lastmod></sitemap>' . "\n";
        }
        $xml .= '</sitemapindex>';
        return $xml;
    }

    private static function render_index(): void {
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'Cache-Control: public, max-age=21600' );
        header( 'X-Content-Type-Options: nosniff' );
        echo self::index_xml(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in index_xml().
        exit;
    }

    public static function yoast_index( $sitemap_index ) {
        if ( ! self::is_available() ) {
            return $sitemap_index;
        }
        $xml = '';
        foreach ( self::child_urls() as $url ) {
            $xml .= '<sitemap><loc>' . esc_url( $url ) . '</loc>';
            $xml .= '<lastmod>' . esc_html( gmdate( 'c' ) ) . '</lastmod></sitemap>';
        }
        return $sitemap_index . $xml;
    }

    public static function register_yoast_sitemap(): void {
        if ( ! self::is_available() ) {
            return;
        }
        global $wpseo_sitemaps;
        if ( ! isset( $wpseo_sitemaps ) || ! is_object( $wpseo_sitemaps ) ) {
            return;
        }
        if ( ! method_exists( $wpseo_sitemaps, 'register_sitemap' ) ) {
            return;
        }
        foreach ( self::KINDS as $kind ) {
            $wpseo_sitemaps->register_sitemap(
                'lesuto-' . $kind,
                static function () use ( $kind ) {
                    // Yoast's own paged URL (lesuto-products-sitemap2.xml) carries the page in sitemap_n.
                    self::render_xml( $kind, max( 1, (int) get_query_var( 'sitemap_n', 1 ) ) );
                }
            );
        }
    }

    public static function rank_math_providers( $providers ) {
        if ( ! is_array( $providers ) ) {
            return $providers;
        }
        if ( ! self::is_available() ) {
            return $providers;
        }
        $providers['lesuto-catalog'] = new Lesuto_Rank_Math_Sitemap_Provider();
        return $providers;
    }

    /**
     * Entries of one child sitemap; empty when it does not exist or the catalog could not be read.
     *
     * @return array<int, array{loc: string, lastmod: string, alternates?: array<string, string>}>
     */
    public static function catalog_entries( string $kind = 'products', int $page = 1 ): array {
        return self::child_entries( $kind, $page ) ?? [];
    }

    /**
     * Entries of one child sitemap, cached for CACHE_TTL. [] for a page past the end; null when
     * the catalog could not be read (or another request is building this page), so nothing
     * partial is cached and the crawler is told to come back.
     *
     * @return array<int, array{loc: string, lastmod: string, alternates?: array<string, string>}>|null
     */
    public static function child_entries( string $kind, int $page = 1 ): ?array {
        if ( ! in_array( $kind, self::KINDS, true ) || $page < 1 || ! self::is_available() ) {
            return [];
        }
        if ( $page > 1 && in_array( $kind, [ 'brands', 'types' ], true ) ) {
            return [];
        }
        // A page past the end is answered before any cache or lock: anyone can request
        // ?page=N, and caching each empty answer would let a script fill wp_options.
        if ( $page > 1 ) {
            $pages = self::page_count( $kind );
            if ( $pages === null ) {
                return null;
            }
            if ( $page > $pages ) {
                return [];
            }
        }

        // Crawlers get the store's own catalog. Never the visitor's cookie or Geo-IP country:
        // the result is cached for everyone, so the first visitor would decide it.
        $country   = self::country();
        $cache_key = 'lesuto_sm3_' . $kind . '_' . $page . '_' . md5( $country . '|' . self::cache_scope( $kind ) );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $lock_key = 'lesuto_sm_lock_' . $kind . '_' . $page;
        if ( get_transient( $lock_key ) ) {
            return null;
        }
        set_transient( $lock_key, 1, 20 );

        try {
            $urls = self::with_alternates( self::build_entries( $kind, $country, $page ), $kind );
        } catch ( \Throwable $e ) {
            delete_transient( $lock_key );
            return null;
        }
        delete_transient( $lock_key );

        set_transient( $cache_key, $urls, self::CACHE_TTL );
        return $urls;
    }

    private static function country(): string {
        return class_exists( 'Lesuto_Country' ) ? Lesuto_Country::store_default() : '';
    }

    /**
     * Every listable collection URL (the descendant check needs the whole tree), cached for
     * CACHE_TTL; child sitemaps slice it. Null when the catalog could not be read.
     *
     * @return array<int, array{loc: string, lastmod: string}>|null
     */
    private static function all_collection_entries(): ?array {
        if ( ! Lesuto_Routes::serves( 'collection' ) ) {
            return [];
        }
        $cache_key = 'lesuto_sm3_collections_all_' . md5( self::cache_scope( 'collections' ) );
        $cached    = get_transient( $cache_key );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        $collections = Lesuto_API::get_all_collections();
        if ( $collections === null ) {
            return null;
        }
        $today = gmdate( 'Y-m-d' );
        $items = array_values( array_filter( (array) ( $collections['items'] ?? [] ), 'is_array' ) );
        $urls  = [];
        foreach ( $items as $col ) {
            if ( ! self::include_collection( $col, $items ) ) {
                continue;
            }
            $urls[] = [
                'loc'     => Lesuto_Routes::url( 'collection', sanitize_title( (string) ( $col['slug'] ?? '' ) ) ),
                'lastmod' => $today,
            ];
        }
        set_transient( $cache_key, $urls, self::CACHE_TTL );
        return $urls;
    }

    /**
     * Settings a cached sitemap depends on besides the country: hidden collections and the
     * site's language setup (hreflang alternates).
     */
    private static function cache_scope( string $kind ): string {
        $scope = class_exists( 'Lesuto_Sitemap_Hreflang' ) ? Lesuto_Sitemap_Hreflang::signature() : '';
        if ( $kind === 'collections' && class_exists( 'Lesuto_Collection_Settings' ) ) {
            $scope .= '|' . implode( ',', Lesuto_Collection_Settings::sitemap_hidden() );
        }
        return $scope;
    }

    /**
     * Should this collection row be listed? Not when it holds no products (its own or any
     * descendant's, per the catalog's productCount) and not when the merchant hid it.
     * Internal channel collections (supplier feeds, platform groupings) hold no products on a
     * merchant store, so they drop out here without guessing from their slugs.
     *
     * @param array<string, mixed>   $col
     * @param array<int, mixed>      $catalog Full collection list (for descendants).
     */
    public static function include_collection( array $col, array $catalog ): bool {
        $slug = sanitize_title( (string) ( $col['slug'] ?? '' ) );
        if ( $slug === '' ) {
            return false;
        }
        $include = Lesuto_API::collection_has_products( $col, $catalog ) !== false;
        if ( $include && class_exists( 'Lesuto_Collection_Settings' ) && in_array( $slug, Lesuto_Collection_Settings::sitemap_hidden(), true ) ) {
            $include = false;
        }
        return (bool) apply_filters( 'lesuto_sitemap_include_collection', $include, $col );
    }

    /**
     * @param array<int, array{loc: string, lastmod: string}> $entries
     * @return array<int, array{loc: string, lastmod: string, alternates?: array<string, string>}>
     */
    private static function with_alternates( array $entries, string $kind ): array {
        if ( ! class_exists( 'Lesuto_Sitemap_Hreflang' ) ) {
            return $entries;
        }
        foreach ( $entries as $i => $entry ) {
            $alternates = Lesuto_Sitemap_Hreflang::alternates( (string) $entry['loc'], $kind );
            if ( $alternates ) {
                $entries[ $i ]['alternates'] = $alternates;
            }
        }
        return $entries;
    }

    /**
     * @return array<int, array{loc: string, lastmod: string}>
     */
    private static function build_entries( string $kind, string $country, int $page = 1 ): array {
        $today = gmdate( 'Y-m-d' );
        $urls  = [];
        if ( $kind === 'products' ) {
            if ( ! Lesuto_Chameleon_Commerce::has_product_route() ) {
                return $urls;
            }
            $pages = Lesuto_Sitemap_Products::page_count( $country );
            if ( $pages === null ) {
                throw new \RuntimeException( 'catalog unavailable' );
            }
            if ( $page > $pages ) {
                return $urls;
            }
            foreach ( Lesuto_Sitemap_Products::slugs( $page, $country ) as $slug ) {
                $urls[] = [
                    'loc'     => Lesuto_Chameleon_Commerce::resolve_product_url( $slug ),
                    'lastmod' => $today,
                ];
            }
            return $urls;
        }
        if ( $kind === 'collections' ) {
            $all = self::all_collection_entries();
            if ( $all === null ) {
                throw new \RuntimeException( 'catalog unavailable' );
            }
            return array_slice( $all, ( $page - 1 ) * self::URLS_PER_SITEMAP, self::URLS_PER_SITEMAP );
        }
        if ( $kind === 'brands' ) {
            if ( Lesuto_Routes::serves( 'brand' ) ) {
                $urls[] = [
                    'loc'     => Lesuto_Routes::index_url( 'brand' ),
                    'lastmod' => $today,
                ];
            }
            return $urls;
        }
        foreach ( Lesuto_API::get_product_types() as $group ) {
            $code = sanitize_title( (string) ( $group['code'] ?? '' ) );
            if ( $code === '' ) {
                continue;
            }
            if ( self::is_published_page( $code ) ) {
                $urls[] = [
                    'loc'     => home_url( '/' . $code . '/' ),
                    'lastmod' => $today,
                ];
            }
            foreach ( (array) ( $group['children'] ?? [] ) as $child ) {
                $child_code = sanitize_title( (string) ( $child['code'] ?? '' ) );
                if ( $child_code === '' ) {
                    continue;
                }
                $child_path = $code . '/' . $child_code;
                if ( ! self::is_published_page( $child_path ) && ! self::is_published_page( $child_code ) ) {
                    continue;
                }
                $urls[] = [
                    'loc'     => home_url( '/' . $child_path . '/' ),
                    'lastmod' => $today,
                ];
            }
        }
        return $urls;
    }

    /**
     * True only for a published page at this path. get_page_by_path() also returns drafts,
     * private and pending pages, and a sitemap that listed those would send crawlers to 404s.
     */
    private static function is_published_page( string $path ): bool {
        $page = get_page_by_path( $path );
        return $page instanceof WP_Post && $page->post_status === 'publish';
    }

    public static function render_xml( string $kind, int $page = 1 ): void {
        if ( ! self::is_available() ) {
            status_header( 404 );
            exit;
        }
        $pages = $page > 1 ? self::page_count( $kind ) : 1;
        if ( $pages !== null && $page > $pages ) {
            status_header( 404 );
            exit;
        }
        $entries = $pages === null ? null : self::child_entries( $kind, $page );
        if ( $entries === null ) {
            // The catalog could not be read: an empty urlset would tell crawlers the pages are gone.
            status_header( 503 );
            header( 'Retry-After: ' . self::RETRY_AFTER );
            exit;
        }
        header( 'Content-Type: application/xml; charset=UTF-8' );
        header( 'Cache-Control: public, max-age=21600' );
        header( 'X-Content-Type-Options: nosniff' );
        echo self::urlset_xml( $entries ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped in urlset_xml().
        exit;
    }

    /**
     * The urlset document. The xhtml namespace and xhtml:link alternates appear only when an
     * entry has alternates, so single-language sites keep the exact output they had.
     *
     * @param array<int, array{loc: string, lastmod: string, alternates?: array<string, string>}> $entries
     */
    public static function urlset_xml( array $entries ): string {
        $has_alternates = false;
        foreach ( $entries as $entry ) {
            if ( ! empty( $entry['alternates'] ) ) {
                $has_alternates = true;
                break;
            }
        }
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= $has_alternates
            ? '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n"
            : '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ( $entries as $entry ) {
            $xml .= '<url><loc>' . esc_url( $entry['loc'] ) . '</loc>';
            $xml .= '<lastmod>' . esc_html( $entry['lastmod'] ) . '</lastmod>';
            foreach ( (array) ( $entry['alternates'] ?? [] ) as $hreflang => $href ) {
                $xml .= '<xhtml:link rel="alternate" hreflang="' . esc_attr( (string) $hreflang ) . '" href="' . esc_url( (string) $href ) . '"/>';
            }
            $xml .= '</url>' . "\n";
        }
        $xml .= '</urlset>';
        return $xml;
    }
}

if ( class_exists( 'WP_Sitemaps_Provider' ) ) {
    class Lesuto_Catalog_Sitemap_Provider extends WP_Sitemaps_Provider {
        public function __construct() {
            $this->name        = 'lesuto-catalog';
            $this->object_type = 'lesuto-catalog';
        }

        public function get_object_subtypes(): array {
            return [
                'products'    => (object) [ 'name' => 'products' ],
                'collections' => (object) [ 'name' => 'collections' ],
                'brands'      => (object) [ 'name' => 'brands' ],
                'types'       => (object) [ 'name' => 'types' ],
            ];
        }

        public function get_max_num_pages( $object_subtype = '' ): int {
            $kind = $object_subtype !== '' ? (string) $object_subtype : 'products';
            return Lesuto_Sitemap::page_count( $kind ) ?? 1;
        }

        public function get_url_list( $page_num, $object_subtype = '' ): array {
            $kind    = $object_subtype !== '' ? (string) $object_subtype : 'products';
            $entries = Lesuto_Sitemap::catalog_entries( $kind, max( 1, (int) $page_num ) );
            $list    = [];
            foreach ( $entries as $entry ) {
                $list[] = [
                    'loc'     => $entry['loc'],
                    'lastmod' => $entry['lastmod'],
                ];
            }
            return $list;
        }
    }
}

class Lesuto_Rank_Math_Sitemap_Provider {
    public function handles_type( $type ): bool {
        return in_array( $type, [ 'lesuto-products', 'lesuto-collections', 'lesuto-brands', 'lesuto-types' ], true );
    }

    public function get_index_links( $max_entries ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
        if ( ! Lesuto_Sitemap::is_available() ) {
            return [];
        }
        $links = [];
        foreach ( Lesuto_Sitemap::child_urls() as $url ) {
            $links[] = [
                'loc'     => $url,
                'lastmod' => gmdate( 'c' ),
            ];
        }
        return $links;
    }

    public function get_sitemap_links( $type, $max_entries, $current_page ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
        $kind  = str_replace( 'lesuto-', '', (string) $type );
        $links = [];
        foreach ( Lesuto_Sitemap::catalog_entries( $kind !== '' ? $kind : 'products', max( 1, (int) $current_page ) ) as $entry ) {
            $links[] = [
                'loc'     => $entry['loc'],
                'lastmod' => $entry['lastmod'],
            ];
        }
        return $links;
    }
}
