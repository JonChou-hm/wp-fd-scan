<?php
/**
 * Lesuto Chameleon Commerce - product breadcrumb trail
 *
 * One trail for a product route: Home > Collection > Product. The collection is the first of the
 * product's collections that this store lists and that has products, linked to its collection
 * route. Without one (collection routes off, or no listed collection) the shop page stands in,
 * and without a shop page the trail is Home > Product.
 *
 * Lesuto prints the trail as BreadcrumbList JSON-LD. When Yoast SEO is active, Yoast already
 * prints a BreadcrumbList in its schema graph, so Lesuto hands Yoast this trail instead
 * (wpseo_breadcrumb_links feeds both Yoast's breadcrumb schema piece and its visible
 * breadcrumbs) and prints none of its own: one BreadcrumbList per page. Rank Math works the
 * same way through rank_math/frontend/breadcrumb/items when its breadcrumbs are on.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Breadcrumb_Trail {

    /**
     * @param array<string, mixed> $product Catalog product (name, slug, collections).
     * @return array<int, array{name: string, url: string}>
     */
    public static function for_product( array $product, string $product_url ): array {
        $trail = [
            [
                'name' => __( 'Home', 'lesuto-chameleon-commerce' ),
                'url'  => home_url( '/' ),
            ],
        ];
        $middle = self::collection_crumb( $product );
        if ( ! $middle ) {
            $middle = self::shop_crumb();
        }
        if ( $middle ) {
            $trail[] = $middle;
        }
        $name    = trim( (string) ( $product['name'] ?? '' ) );
        $trail[] = [
            'name' => $name !== '' ? $name : __( 'Product', 'lesuto-chameleon-commerce' ),
            'url'  => $product_url,
        ];
        return $trail;
    }

    /** Whether Yoast's schema graph on this page held a BreadcrumbList; null until seen. */
    private static $yoast_graph_breadcrumb = null;

    /**
     * wpseo_schema_graph: record whether Yoast's graph carries a BreadcrumbList. Yoast prints
     * its graph from wpseo_head (wp_head priority 1), before Lesuto's JSON-LD (priority 2).
     *
     * @param mixed $graph
     * @return mixed The graph, unchanged.
     */
    public static function observe_yoast_graph( $graph ) {
        $found = false;
        foreach ( is_array( $graph ) ? $graph : [] as $piece ) {
            $type = is_array( $piece ) ? ( $piece['@type'] ?? '' ) : '';
            if ( in_array( 'BreadcrumbList', (array) $type, true ) ) {
                $found = true;
                break;
            }
        }
        self::$yoast_graph_breadcrumb = $found;
        return $graph;
    }

    /**
     * Yoast prints the page's BreadcrumbList only when its schema output is on and its graph
     * keeps the breadcrumb piece. Seen graph: trust it. Yoast's head already ran without a
     * graph: its schema is off. Not run yet: its own switch (wpseo_json_ld_output) decides.
     * In every other case Lesuto prints its own.
     */
    public static function yoast_owns_breadcrumbs(): bool {
        if ( ! defined( 'WPSEO_VERSION' ) ) {
            return false;
        }
        if ( self::$yoast_graph_breadcrumb !== null ) {
            return self::$yoast_graph_breadcrumb;
        }
        if ( did_action( 'wpseo_head' ) ) {
            return false;
        }
        return (bool) apply_filters( 'wpseo_json_ld_output', true );
    }

    /**
     * Rank Math prints a BreadcrumbList from its own crumb trail when its breadcrumbs are on
     * (setting or theme support) and its Schema module is active. Its trail passes through
     * rank_math/frontend/breadcrumb/items, so Lesuto hands it this trail and prints none.
     */
    public static function rank_math_owns_breadcrumbs(): bool {
        if ( ! class_exists( '\RankMath\Helper' ) ) {
            return false;
        }
        if ( ! method_exists( '\RankMath\Helper', 'is_breadcrumbs_enabled' ) || ! \RankMath\Helper::is_breadcrumbs_enabled() ) {
            return false;
        }
        return method_exists( '\RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'rich-snippet' );
    }

    /**
     * The trail in Rank Math's crumb shape: [ name, url, 'hide_in_schema' => bool ].
     *
     * @param array<int, array{name: string, url: string}> $trail
     * @return array<int, array<int|string, mixed>>
     */
    public static function to_rank_math_items( array $trail ): array {
        $items = [];
        foreach ( $trail as $crumb ) {
            $items[] = [ $crumb['name'], $crumb['url'], 'hide_in_schema' => false ];
        }
        return $items;
    }

    /**
     * The trail in Yoast's crumb shape.
     *
     * @param array<int, array{name: string, url: string}> $trail
     * @return array<int, array{url: string, text: string}>
     */
    public static function to_yoast_links( array $trail ): array {
        $links = [];
        foreach ( $trail as $crumb ) {
            $links[] = [
                'url'  => $crumb['url'],
                'text' => $crumb['name'],
            ];
        }
        return $links;
    }

    /**
     * BreadcrumbList JSON-LD. The last crumb is the page itself and carries no item URL.
     *
     * @param array<int, array{name: string, url: string}> $trail
     * @return array<string, mixed>
     */
    public static function to_schema( array $trail ): array {
        $items = [];
        $last  = count( $trail ) - 1;
        foreach ( $trail as $i => $crumb ) {
            $item = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $crumb['name'],
            ];
            if ( $i < $last && $crumb['url'] !== '' ) {
                $item['item'] = $crumb['url'];
            }
            $items[] = $item;
        }
        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @param array<string, mixed> $product
     * @return array{name: string, url: string}|null
     */
    private static function collection_crumb( array $product ): ?array {
        $mine = is_array( $product['collections'] ?? null ) ? $product['collections'] : [];
        if ( ! $mine || ! class_exists( 'Lesuto_Routes' ) || ! Lesuto_Routes::serves( 'collection' ) ) {
            return null;
        }
        // Every page of the tree: the product's collection can sit past the first 100 rows.
        $listed = Lesuto_API::get_all_collections();
        if ( ! is_array( $listed ) ) {
            return null;
        }
        $catalog = array_values( array_filter( (array) ( $listed['items'] ?? [] ), 'is_array' ) );
        $by_slug = [];
        foreach ( $catalog as $row ) {
            $by_slug[ strtolower( (string) ( $row['slug'] ?? '' ) ) ] = $row;
        }
        foreach ( $mine as $col ) {
            $slug = sanitize_title( (string) ( is_array( $col ) ? ( $col['slug'] ?? '' ) : '' ) );
            $row  = $by_slug[ $slug ] ?? null;
            if ( $slug === '' || ! is_array( $row ) || Lesuto_API::collection_has_products( $row, $catalog ) === false ) {
                continue;
            }
            $name = trim( (string) ( $row['name'] ?? $col['name'] ?? '' ) );
            if ( $name === '' ) {
                continue;
            }
            return [
                'name' => $name,
                'url'  => Lesuto_Routes::url( 'collection', $slug ),
            ];
        }
        return null;
    }

    /**
     * A real shop page so the middle crumb never 404s: common slugs first, then any page that
     * holds the [lesuto_products] shortcode.
     *
     * @return array{name: string, url: string}|null
     */
    private static function shop_crumb(): ?array {
        foreach ( [ 'discover', 'shop', 'search', 'products', 'store', 'catalog' ] as $candidate ) {
            $page = get_page_by_path( $candidate );
            if ( $page instanceof \WP_Post ) {
                return [
                    'name' => $page->post_title ?: __( 'Products', 'lesuto-chameleon-commerce' ),
                    'url'  => (string) get_permalink( $page ),
                ];
            }
        }
        $found = get_posts( [
            'post_type'      => 'page',
            'posts_per_page' => 1,
            's'              => '[lesuto_products',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ] );
        if ( ! empty( $found ) ) {
            return [
                'name' => get_the_title( $found[0] ) ?: __( 'Products', 'lesuto-chameleon-commerce' ),
                'url'  => (string) get_permalink( $found[0] ),
            ];
        }
        return null;
    }
}
