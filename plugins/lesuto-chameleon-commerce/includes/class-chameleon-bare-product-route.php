<?php
/**
 * Lesuto Chameleon Commerce - the product landing page without a product
 *
 * /product/<slug>/ is served by one WordPress page (the product landing). Opened bare, with no
 * slug and no legacy ?product= / ?plan_id=, it can only say "Product not found", yet it was
 * indexable and listed in the page sitemap. Merchants could not fix it: a Yoast noindex on that
 * page would noindex every product page, because they all render through it.
 *
 * Bare landing:
 *   - with a shop page (Pages tab "Shop", or a published page at its default slug): 301 there;
 *   - without one: noindex, follow (core robots, Yoast, Rank Math).
 * The landing page is left out of the core, Yoast and Rank Math page sitemaps. Product pages
 * themselves never pass through here, so their robots stay as they are.
 *
 * The collection and brand bases are not "bare": without a slug they render the collections
 * index and the brand directory, which are real pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Bare_Product_Route {

    public static function instance(): void {
        // Before Lesuto_Prerender (priority 1), so crawlers are redirected too.
        add_action( 'template_redirect', [ __CLASS__, 'maybe_redirect' ], 0 );
        add_filter( 'wp_robots', [ __CLASS__, 'filter_wp_robots' ], 99 );
        add_filter( 'wpseo_robots_array', [ __CLASS__, 'filter_seo_plugin_robots' ] );
        add_filter( 'rank_math/frontend/robots', [ __CLASS__, 'filter_seo_plugin_robots' ] );
        add_filter( 'wp_sitemaps_posts_query_args', [ __CLASS__, 'exclude_from_core_sitemap' ], 10, 2 );
        add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', [ __CLASS__, 'exclude_from_yoast_sitemap' ] );
        add_filter( 'rank_math/sitemap/entry', [ __CLASS__, 'exclude_from_rank_math_sitemap' ], 10, 3 );
    }

    /** The published product landing page, or null when there is none. */
    public static function landing_page(): ?\WP_Post {
        if ( ! class_exists( 'Lesuto_Routes' ) ) {
            return null;
        }
        $path = (string) ( Lesuto_Routes::landings()['product'] ?? '' );
        $page = $path !== '' ? get_page_by_path( $path ) : null;
        return $page instanceof \WP_Post && $page->post_status === 'publish' ? $page : null;
    }

    /** This request shows the product landing page with no product to show. */
    public static function is_bare_request(): bool {
        if ( (string) get_query_var( 'lesuto_product_slug', '' ) !== '' ) {
            return false;
        }
        foreach ( [ 'product', 'plan_id', 'planId' ] as $legacy ) {
            if ( isset( $_GET[ $legacy ] ) && trim( (string) wp_unslash( $_GET[ $legacy ] ) ) !== '' ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                return false;
            }
        }
        $landing = self::landing_page();
        return $landing !== null && (int) get_queried_object_id() === (int) $landing->ID;
    }

    /** Shop page URL, or '' when the store has none (the landing itself never counts). */
    public static function shop_url(): string {
        $landing = self::landing_page();
        $shop    = null;
        foreach ( (array) get_option( 'lesuto_created_page_ids', [] ) as $id ) {
            $id = (int) $id;
            if ( $id > 0 && get_post_meta( $id, '_lesuto_page_type', true ) === 'shop' ) {
                $shop = get_post( $id );
                break;
            }
        }
        if ( ! $shop instanceof \WP_Post && class_exists( 'Lesuto_Settings' ) ) {
            $slug = (string) ( Lesuto_Settings::get_page_definitions()['shop']['default_slug'] ?? '' );
            $shop = $slug !== '' ? get_page_by_path( $slug ) : null;
        }
        if ( ! $shop instanceof \WP_Post || $shop->post_status !== 'publish' ) {
            return '';
        }
        if ( $landing && (int) $shop->ID === (int) $landing->ID ) {
            return '';
        }
        return (string) get_permalink( $shop );
    }

    public static function maybe_redirect(): void {
        if ( ! self::is_bare_request() ) {
            return;
        }
        $shop = self::shop_url();
        if ( $shop === '' ) {
            return;
        }
        wp_safe_redirect( $shop, 301, 'Lesuto' );
        exit;
    }

    /**
     * @param mixed $robots
     * @return mixed
     */
    public static function filter_wp_robots( $robots ) {
        if ( ! is_array( $robots ) || ! self::is_bare_request() ) {
            return $robots;
        }
        unset( $robots['index'] );
        $robots['noindex'] = true;
        $robots['follow']  = true;
        return $robots;
    }

    /**
     * @param mixed $robots
     * @return mixed
     */
    public static function filter_seo_plugin_robots( $robots ) {
        if ( ! is_array( $robots ) || ! self::is_bare_request() ) {
            return $robots;
        }
        $robots['index'] = 'noindex';
        return $robots;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public static function exclude_from_core_sitemap( $args, $post_type = '' ) {
        $landing = self::landing_page();
        if ( ! is_array( $args ) || $post_type !== 'page' || ! $landing ) {
            return $args;
        }
        $args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? [] ), [ (int) $landing->ID ] ) ) );
        return $args;
    }

    /**
     * @param mixed $ids
     * @return mixed
     */
    public static function exclude_from_yoast_sitemap( $ids ) {
        $landing = self::landing_page();
        if ( ! $landing ) {
            return $ids;
        }
        $ids   = is_array( $ids ) ? $ids : [];
        $ids[] = (int) $landing->ID;
        return array_values( array_unique( array_map( 'intval', $ids ) ) );
    }

    /**
     * @param mixed  $url
     * @param string $type
     * @param mixed  $object
     * @return mixed false drops the entry.
     */
    public static function exclude_from_rank_math_sitemap( $url, $type = '', $object = null ) {
        $landing = self::landing_page();
        if ( $landing && $type === 'post' && is_object( $object ) && (int) ( $object->ID ?? 0 ) === (int) $landing->ID ) {
            return false;
        }
        return $url;
    }
}
