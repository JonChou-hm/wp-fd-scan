<?php
/**
 * Lesuto Chameleon Commerce — SEO
 *
 * Handles all SEO output:
 * - JSON-LD structured data (Product, ItemList, BreadcrumbList, Organization)
 * - OpenGraph & Twitter Card meta tags
 * - Canonical URLs
 * - WordPress sitemap integration
 * - Yoast SEO / Rank Math compatibility
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_SEO {

    /** Rank Math Facebook og:image tags (og:image and its og:image:* meta), as filter suffixes. */
    const RANK_MATH_OG_IMAGE_TAGS = [
        'og_image',
        'og_image_secure_url',
        'og_image_width',
        'og_image_height',
        'og_image_alt',
        'og_image_type',
    ];

    /** Yoast's Open Graph image presenter (og:image plus og:image:width / height / type). */
    const YOAST_OG_IMAGE_PRESENTER = 'Yoast\\WP\\SEO\\Presenters\\Open_Graph\\Image_Presenter';

    private static $instance = null;

    /** Highest ?page= the public sitemap REST route accepts (past the end answers [] uncached). */
    const SITEMAP_REST_MAX_PAGE = 1000;

    /** Memo for is_empty_collection_route(): null until computed for this request. */
    private $empty_collection_route = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_head', [ $this, 'output_meta_tags' ], 1 );
        add_action( 'wp_head', [ $this, 'output_json_ld' ], 2 );
        add_filter( 'wp_sitemaps_post_types', [ $this, 'add_to_sitemap' ] );
        add_filter( 'wp_sitemaps_posts_query_args', [ $this, 'sitemap_query_args' ], 10, 2 );
        add_filter( 'pre_get_document_title', [ $this, 'filter_document_title' ], 20 );
        add_filter( 'document_title_parts', [ $this, 'filter_document_title_parts' ] );
        add_filter( 'the_title', [ $this, 'filter_the_title' ], 20, 2 );
        add_filter( 'get_canonical_url', [ $this, 'filter_canonical_url' ] );
        add_action( 'wp_head', [ $this, 'output_rel_canonical' ], 3 );

        // Yoast SEO compatibility
        add_filter( 'wpseo_title', [ $this, 'filter_yoast_title' ] );
        add_filter( 'wpseo_metadesc', [ $this, 'filter_yoast_description' ] );
        add_filter( 'wpseo_canonical', [ $this, 'filter_canonical_url' ] );
        add_filter( 'wpseo_opengraph_title', [ $this, 'filter_yoast_title' ] );
        add_filter( 'wpseo_opengraph_desc', [ $this, 'filter_yoast_description' ] );
        add_filter( 'wpseo_opengraph_url', [ $this, 'filter_opengraph_url' ] );
        add_filter( 'rank_math/opengraph/facebook/og_url', [ $this, 'filter_opengraph_url' ] );
        add_filter( 'rank_math/opengraph/url', [ $this, 'filter_opengraph_url' ] );

        // Product routes print one Lesuto og:type and og:image (see output_meta_tags).
        // Yoast and Rank Math would add a second og:type (article) and a second og:image,
        // so they are silenced on product routes only.
        add_filter( 'wpseo_opengraph_type', [ $this, 'suppress_seo_plugin_og_type' ] );
        add_filter( 'rank_math/opengraph/facebook/og_type', [ $this, 'suppress_seo_plugin_og_type' ] );
        // Yoast: an empty wpseo_opengraph_image keeps the original URL, and width / height /
        // type have their own filters. Removing the Open Graph Image presenter drops og:image
        // and all its og:image:* meta together.
        add_filter( 'wpseo_frontend_presenter_classes', [ $this, 'suppress_yoast_og_image_presenter' ] );
        // Rank Math prints each tag through rank_math/opengraph/facebook/{property with : as _};
        // an empty value skips the tag. rank_math/opengraph/facebook/image only rewrites the
        // URL (empty is ignored), so it cannot remove the image. Silence og:image and every
        // og:image:* sibling so no orphan width / height is left behind.
        foreach ( self::RANK_MATH_OG_IMAGE_TAGS as $og_property ) {
            add_filter( 'rank_math/opengraph/facebook/' . $og_property, [ $this, 'suppress_seo_plugin_og_image' ] );
        }

        // One product BreadcrumbList: Yoast prints it from the Lesuto trail (Home > Collection > Product).
        add_filter( 'wpseo_breadcrumb_links', [ $this, 'filter_yoast_breadcrumb_links' ] );
        add_filter( 'rank_math/frontend/breadcrumb/items', [ $this, 'filter_rank_math_breadcrumb_items' ] );
        add_filter( 'wpseo_schema_graph', [ 'Lesuto_Breadcrumb_Trail', 'observe_yoast_graph' ], PHP_INT_MAX );

        // Collection pages with no products: noindex (core robots, Yoast, Rank Math).
        add_filter( 'wp_robots', [ $this, 'filter_wp_robots' ], 99 );
        add_filter( 'wpseo_robots_array', [ $this, 'filter_seo_plugin_robots' ] );
        add_filter( 'rank_math/frontend/robots', [ $this, 'filter_seo_plugin_robots' ] );

        // Rank Math compatibility
        add_filter( 'rank_math/frontend/title', [ $this, 'filter_yoast_title' ] );
        add_filter( 'rank_math/frontend/description', [ $this, 'filter_yoast_description' ] );
        add_filter( 'rank_math/frontend/canonical', [ $this, 'filter_canonical_url' ] );

        // Register REST endpoint for sitemap data
        add_action( 'rest_api_init', [ $this, 'register_sitemap_endpoint' ] );
    }

    /**
     * Output OpenGraph and Twitter Card meta tags.
     */
    public function output_meta_tags(): void {
        if ( ! Lesuto_Settings::is_connected() ) {
            return;
        }

        $product_data = $this->get_current_product();
        if ( ! $product_data ) {
            $this->output_collection_meta();
            $this->output_brand_meta();
            $this->output_blog_article_meta();
            return;
        }

        $seo_config = get_option( 'lesuto_seo_config', [] );
        $site_name  = get_bloginfo( 'name' );

        if ( ! empty( $seo_config['openGraph'] ) || ! isset( $seo_config['openGraph'] ) ) {
            $title = $this->apply_template(
                $seo_config['titleTemplate'] ?? '{productName} | {siteName}',
                $product_data,
                $site_name
            );
            $description = $this->apply_template(
                $seo_config['descriptionTemplate'] ?? '{productDescription}',
                $product_data,
                $site_name
            );
            $image = $product_data['featuredAsset']['preview'] ?? '';
            $price = $this->get_price( $product_data );

            echo "\n<!-- Lesuto Chameleon Commerce SEO -->\n";
            if ( ! $this->seo_plugin_active() ) {
                echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
                echo '<meta property="og:description" content="' . esc_attr( wp_trim_words( $description, 30 ) ) . '" />' . "\n";
            }
            echo '<meta property="og:type" content="product" />' . "\n";
            if ( ! $this->seo_plugin_active() ) {
                echo '<meta property="og:url" content="' . esc_url( $this->current_product_url( $product_data ) ) . '" />' . "\n";
            }

            if ( $image ) {
                echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . "\n";
            }
            if ( $price ) {
                echo '<meta property="product:price:amount" content="' . esc_attr( $price['amount'] ) . '" />' . "\n";
                echo '<meta property="product:price:currency" content="' . esc_attr( $price['currency'] ) . '" />' . "\n";
            }
            if ( ! $this->seo_plugin_active() ) {
                echo '<meta name="description" content="' . esc_attr( wp_trim_words( $description, 32 ) ) . '" />' . "\n";
                echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
                echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
                echo '<meta name="twitter:description" content="' . esc_attr( wp_trim_words( $description, 30 ) ) . '" />' . "\n";
            }
            if ( $image && ! $this->seo_plugin_active() ) {
                echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . "\n";
            }
            echo "<!-- /Lesuto Chameleon Commerce SEO -->\n\n";
        }
    }

    /**
     * Output JSON-LD structured data.
     */
    public function output_json_ld(): void {
        if ( ! Lesuto_Settings::is_connected() ) {
            return;
        }

        $seo_config = get_option( 'lesuto_seo_config', [] );
        if ( isset( $seo_config['jsonLd'] ) && ! $seo_config['jsonLd'] ) {
            return;
        }

        if ( $this->should_emit_organization_json_ld() ) {
            $this->output_organization_json_ld();
        }

        $product_data = $this->get_current_product();

        if ( $product_data ) {
            $this->output_product_json_ld( $product_data );
            return;
        }

        $collection_slug = sanitize_title( (string) get_query_var( 'lesuto_collection_slug', '' ) );
        if ( $collection_slug !== '' ) {
            $this->output_collection_json_ld( $collection_slug );
            return;
        }

        // Product list page
        $products = $this->get_current_product_list();
        if ( $products ) {
            $this->output_product_list_json_ld( $products );
        }
    }

    /**
     * Output Product schema JSON-LD.
     */
    private function output_product_json_ld( array $product ): void {
        $price = $this->get_price( $product );

        // Google Product snippets require offers, review, or aggregateRating.
        // Skip Product JSON-LD when we do not have a real offer.
        if ( $price ) {
            $schema = [
                '@context'    => 'https://schema.org',
                '@type'       => 'Product',
                'name'        => $product['name'] ?? '',
                'description' => $this->product_json_ld_description( $product ),
                'url'         => $this->current_product_url( $product ),
            ];

            if ( ! empty( $product['featuredAsset']['preview'] ) ) {
                $schema['image'] = $product['featuredAsset']['preview'];
            }

            if ( ! empty( $product['variants'][0]['sku'] ) ) {
                $schema['sku'] = $product['variants'][0]['sku'];
            }

            $brand = trim( (string) ( $product['customFields']['brand'] ?? '' ) );
            if ( $brand !== '' ) {
                $schema['brand'] = [ '@type' => 'Brand', 'name' => $brand ];
            }

            // Google merchant listings compare this offer with the product feed, which says
            // "in stock" when any variant can be bought.
            $schema['offers'] = [
                '@type'         => 'Offer',
                'price'         => $price['amount'],
                'priceCurrency' => $price['currency'],
                'availability'  => self::any_variant_available( $product ) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'url'           => $this->current_product_url( $product ),
            ];

            echo self::json_ld_script( $schema );
        }

        // One BreadcrumbList per page: when Yoast or Rank Math prints one, it is built from this
        // same trail (filter_yoast_breadcrumb_links, filter_rank_math_breadcrumb_items), so
        // Lesuto prints none of its own.
        if ( Lesuto_Breadcrumb_Trail::yoast_owns_breadcrumbs() || Lesuto_Breadcrumb_Trail::rank_math_owns_breadcrumbs() ) {
            return;
        }
        $trail = Lesuto_Breadcrumb_Trail::for_product( $product, $this->current_product_url( $product ) );
        echo self::json_ld_script( Lesuto_Breadcrumb_Trail::to_schema( $trail ) );
    }

    /**
     * Yoast builds its breadcrumb schema piece and its visible breadcrumbs from these links.
     * On a product route they become Home > Collection > Product instead of the landing page's
     * own "Home > Product".
     *
     * @param mixed $links
     * @return mixed
     */
    public function filter_yoast_breadcrumb_links( $links ) {
        if ( ! Lesuto_Settings::is_connected() ) {
            return $links;
        }
        $product = $this->get_current_product();
        if ( ! $product ) {
            return $links;
        }
        return Lesuto_Breadcrumb_Trail::to_yoast_links(
            Lesuto_Breadcrumb_Trail::for_product( $product, $this->current_product_url( $product ) )
        );
    }

    /**
     * Rank Math builds its visible breadcrumbs and its BreadcrumbList from these items. On a
     * product route they become Home > Collection > Product.
     *
     * @param mixed $items
     * @return mixed
     */
    public function filter_rank_math_breadcrumb_items( $items ) {
        if ( ! Lesuto_Settings::is_connected() ) {
            return $items;
        }
        $product = $this->get_current_product();
        if ( ! $product ) {
            return $items;
        }
        return Lesuto_Breadcrumb_Trail::to_rank_math_items(
            Lesuto_Breadcrumb_Trail::for_product( $product, $this->current_product_url( $product ) )
        );
    }

    // ── Empty collection pages: noindex ──

    /**
     * A collection route whose collection holds no products (its own or any descendant's).
     * Unknown counts (older API) and lookups that failed never noindex a page.
     */
    private function is_empty_collection_route(): bool {
        if ( $this->empty_collection_route !== null ) {
            return $this->empty_collection_route;
        }
        $this->empty_collection_route = false;
        if ( ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        $col = $this->get_current_collection();
        if ( ! is_array( $col ) || Lesuto_API::collection_has_products( $col ) !== false ) {
            return false;
        }
        // Own row and first-level children are empty; deeper descendants need the whole tree
        // (every page of it: a descendant can sit past the first 100 rows). If the tree cannot
        // be read, nothing is proven, so the page stays indexable.
        $all = Lesuto_API::get_all_collections();
        if ( ! is_array( $all ) ) {
            return false;
        }
        $catalog = array_values( array_filter( (array) ( $all['items'] ?? [] ), 'is_array' ) );
        $this->empty_collection_route = Lesuto_API::collection_has_products( $col, $catalog ) === false;
        return $this->empty_collection_route;
    }

    /**
     * Core robots (no SEO plugin): keys are directives.
     *
     * @param mixed $robots
     * @return mixed
     */
    public function filter_wp_robots( $robots ) {
        if ( ! is_array( $robots ) || ! $this->is_empty_collection_route() ) {
            return $robots;
        }
        unset( $robots['index'] );
        $robots['noindex'] = true;
        return $robots;
    }

    /**
     * Yoast (wpseo_robots_array) and Rank Math (rank_math/frontend/robots): index => noindex.
     *
     * @param mixed $robots
     * @return mixed
     */
    public function filter_seo_plugin_robots( $robots ) {
        if ( ! is_array( $robots ) || ! $this->is_empty_collection_route() ) {
            return $robots;
        }
        $robots['index'] = 'noindex';
        return $robots;
    }

    /**
     * Output ItemList schema JSON-LD for product grids.
     */
    private function output_product_list_json_ld( array $products ): void {
        $items = [];
        foreach ( array_slice( $products, 0, 20 ) as $index => $product ) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => $index + 1,
                'name'     => $product['productName'] ?? $product['name'] ?? '',
                'url'      => Lesuto_Chameleon_Commerce::resolve_product_url( (string) ( $product['slug'] ?? '' ) ),
            ];
        }

        $schema = [
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'itemListElement' => $items,
        ];

        echo self::json_ld_script( $schema );
    }

    /**
     * Public catalog URL list for sitemaps. Intentionally unauthenticated: only
     * published product permalinks, no credentials or customer data.
     */
    public function register_sitemap_endpoint(): void {
        register_rest_route( 'lesuto-chameleon/v1', '/sitemap-products', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_sitemap_products' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'page' => [
                    'type'              => 'integer',
                    'default'           => 1,
                    'minimum'           => 1,
                    'maximum'           => self::SITEMAP_REST_MAX_PAGE,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ] );
    }

    public function get_sitemap_products( $request = null ): \WP_REST_Response {
        if ( class_exists( 'Lesuto_Sitemap' ) ) {
            // ?page=N reads child sitemap N (the catalog is split like /lesuto-sitemap-products-N.xml).
            $page = $request instanceof \WP_REST_Request ? (int) $request->get_param( 'page' ) : 1;
            $page = max( 1, min( self::SITEMAP_REST_MAX_PAGE, $page ) );
            return new \WP_REST_Response( Lesuto_Sitemap::catalog_entries( 'products', $page ) );
        }
        return new \WP_REST_Response( [] );
    }

    /**
     * Yoast / Rank Math title filter.
     */
    public function filter_yoast_title( string $title ): string {
        $computed = $this->commerce_document_title();
        return $computed !== '' ? $computed : $title;
    }

    /**
     * Core <title> for product and collection pretty URLs.
     */
    public function filter_document_title( string $title ): string {
        $computed = $this->commerce_document_title();
        return $computed !== '' ? $computed : $title;
    }

    /**
     * Replace the WordPress page heading ("Product") with the catalog name.
     * Menus, widgets, and other posts in the loop keep their own titles.
     */
    public function filter_the_title( string $title, $post_id = 0 ): string {
        if ( is_admin() || ! in_the_loop() || ! is_main_query() ) {
            return $title;
        }
        if ( class_exists( 'Lesuto_Builders' ) && Lesuto_Builders::is_editing_or_preview() ) {
            return $title;
        }
        $queried = (int) get_queried_object_id();
        if ( $queried > 0 && (int) $post_id > 0 && $queried !== (int) $post_id ) {
            return $title;
        }
        $product = $this->get_current_product();
        if ( $product && ! empty( $product['name'] ) ) {
            return self::display_catalog_name( (string) $product['name'] );
        }
        $col_name = $this->collection_heading_name();
        if ( $col_name !== '' ) {
            return $col_name;
        }
        $listing = $this->listing_query_title();
        if ( $listing !== '' ) {
            return $listing;
        }
        return $title;
    }

    public function filter_document_title_parts( array $parts ): array {
        $computed = $this->commerce_document_title();
        if ( $computed === '' ) {
            return $parts;
        }
        $site = get_bloginfo( 'name' );
        $parts['title'] = preg_replace( '/\s+\|\s+' . preg_quote( $site, '/' ) . '$/', '', $computed );
        $parts['site']  = $site;
        return $parts;
    }

    private function commerce_document_title(): string {
        $product = $this->get_current_product();
        if ( $product ) {
            $seo_config = get_option( 'lesuto_seo_config', [] );
            $product['name'] = self::display_catalog_name( (string) ( $product['name'] ?? '' ) );
            return $this->apply_template(
                $seo_config['titleTemplate'] ?? '{productName} | {siteName}',
                $product,
                get_bloginfo( 'name' )
            );
        }
        $col_name = $this->collection_heading_name();
        if ( $col_name !== '' ) {
            return $col_name . ' | ' . get_bloginfo( 'name' );
        }
        $listing = $this->listing_query_title();
        if ( $listing !== '' ) {
            return $listing . ' | ' . get_bloginfo( 'name' );
        }
        $brand = $this->get_current_brand();
        if ( $brand ) {
            $name = (string) ( $brand['name'] ?? '' );
            if ( $name !== '' ) {
                return $name . ' | ' . get_bloginfo( 'name' );
            }
        }
        $article = $this->current_blog_article();
        if ( $article ) {
            $title = trim( wp_strip_all_tags( (string) ( $article['title'] ?? '' ) ) );
            if ( $title !== '' ) {
                return $title . ' | ' . get_bloginfo( 'name' );
            }
        }
        return '';
    }

    /** The store blog article this request shows (found through the API), or null. */
    private function current_blog_article(): ?array {
        return class_exists( 'Lesuto_Blog_Route' ) ? Lesuto_Blog_Route::current_post() : null;
    }

    /** Article excerpt (or the start of its text) for the meta description. */
    private function blog_article_description( array $article ): string {
        $text = trim( wp_strip_all_tags( (string) ( $article['excerpt'] ?? '' ) ) );
        if ( $text === '' ) {
            $text = trim( wp_strip_all_tags( (string) ( $article['body'] ?? $article['content'] ?? '' ) ) );
        }
        $collapsed = preg_replace( '/\s+/', ' ', $text );
        return wp_trim_words( is_string( $collapsed ) ? $collapsed : $text, 32 );
    }

    private function output_blog_article_meta(): void {
        $article = $this->current_blog_article();
        if ( ! $article || $this->seo_plugin_active() ) {
            return;
        }
        $title = trim( wp_strip_all_tags( (string) ( $article['title'] ?? '' ) ) );
        $desc  = $this->blog_article_description( $article );
        echo "\n<!-- Lesuto Chameleon Commerce SEO -->\n";
        if ( $title !== '' ) {
            echo '<meta property="og:title" content="' . esc_attr( $title . ' | ' . get_bloginfo( 'name' ) ) . '" />' . "\n";
        }
        if ( $desc !== '' ) {
            echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
            echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
        }
        echo '<meta property="og:type" content="article" />' . "\n";
        echo "<!-- /Lesuto Chameleon Commerce SEO -->\n\n";
    }

    /**
     * Yoast / Rank Math description filter.
     */
    public function filter_yoast_description( string $desc ): string {
        $product = $this->get_current_product();
        if ( $product ) {
            return wp_trim_words( wp_strip_all_tags( $product['description'] ?? '' ), 30 );
        }
        $col = $this->get_current_collection();
        $col_slug = $this->slug_from_request( 'lesuto_collection_slug', 'collection' );
        if ( $col || $col_slug !== '' ) {
            $text = wp_strip_all_tags( (string) ( is_array( $col ) ? ( $col['description'] ?? '' ) : '' ) );
            if ( $text !== '' ) {
                return wp_trim_words( $text, 32 );
            }
            $name = $this->collection_heading_name();
            if ( $name !== '' ) {
                return sprintf(
                    /* translators: 1: collection name, 2: site name */
                    __( '%1$s collection at %2$s', 'lesuto-chameleon-commerce' ),
                    $name,
                    get_bloginfo( 'name' )
                );
            }
        }
        $article = $this->current_blog_article();
        if ( $article ) {
            $text = $this->blog_article_description( $article );
            if ( $text !== '' ) {
                return $text;
            }
        }
        $brand = $this->get_current_brand();
        if ( $brand ) {
            $parts = is_array( $brand['marketSpecialties'] ?? null ) ? $brand['marketSpecialties'] : [];
            $text  = implode( ', ', array_map( 'strval', $parts ) );
            if ( $text !== '' ) {
                return wp_trim_words( $text, 32 );
            }
        }
        return $desc;
    }

    // ── Helpers ──

    private function current_product_url( array $product ): string {
        $slug = sanitize_title( (string) ( $product['slug'] ?? get_query_var( 'lesuto_product_slug', '' ) ) );
        return Lesuto_Chameleon_Commerce::resolve_product_url( $slug );
    }

    /**
     * Google Merchant listings flags a missing/empty Product.description.
     * Use the catalog copy when present, otherwise the product name (visible on the page).
     */
    private function product_json_ld_description( array $product ): string {
        $stripped = wp_strip_all_tags( (string) ( $product['description'] ?? '' ) );
        $collapsed = preg_replace( '/\s+/', ' ', $stripped );
        $text = trim( is_string( $collapsed ) ? $collapsed : $stripped );
        if ( $text !== '' ) {
            return $text;
        }
        return trim( (string) ( $product['name'] ?? '' ) );
    }

    public function filter_canonical_url( $canonical ) {
        $url = $this->commerce_canonical_url();
        return $url !== '' ? $url : $canonical;
    }

    public function filter_opengraph_url( $url ) {
        $canonical = $this->commerce_canonical_url();
        return $canonical !== '' ? $canonical : $url;
    }

    /**
     * The product whose og tags Lesuto prints on this request, or null when
     * Lesuto prints none (not a product route, or OpenGraph disabled in the SEO config).
     * Single source for both output_meta_tags() and the SEO plugin suppression filters.
     */
    private function product_for_og_output(): ?array {
        if ( ! Lesuto_Settings::is_connected() ) {
            return null;
        }
        $seo_config = get_option( 'lesuto_seo_config', [] );
        if ( isset( $seo_config['openGraph'] ) && empty( $seo_config['openGraph'] ) ) {
            return null;
        }
        return $this->get_current_product();
    }

    /** Drop Yoast / Rank Math og:type on product routes: Lesuto prints og:type=product. */
    public function suppress_seo_plugin_og_type( $type ) {
        return $this->product_for_og_output() ? '' : $type;
    }

    /** True on product routes where Lesuto prints its own og:image. */
    private function lesuto_prints_og_image(): bool {
        $product = $this->product_for_og_output();
        return (bool) ( $product && ! empty( $product['featuredAsset']['preview'] ) );
    }

    /** Drop Rank Math og:image and its og:image:* meta on product routes when Lesuto prints its own. */
    public function suppress_seo_plugin_og_image( $image ) {
        return $this->lesuto_prints_og_image() ? '' : $image;
    }

    /** Drop Yoast's Open Graph image presenter on product routes when Lesuto prints its own og:image. */
    public function suppress_yoast_og_image_presenter( $presenters ) {
        if ( ! is_array( $presenters ) || ! $this->lesuto_prints_og_image() ) {
            return $presenters;
        }
        return array_values( array_filter( $presenters, function ( $presenter ) {
            return ltrim( (string) $presenter, '\\' ) !== self::YOAST_OG_IMAGE_PRESENTER;
        } ) );
    }

    private function seo_plugin_active(): bool {
        return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' );
    }

    public function output_rel_canonical(): void {
        if ( $this->seo_plugin_active() ) {
            return;
        }
        $url = $this->commerce_canonical_url();
        if ( $url === '' ) {
            return;
        }
        if ( class_exists( 'Lesuto_Sitemap_Hreflang' ) ) {
            $url = (string) Lesuto_Sitemap_Hreflang::filter_catalog_url( $url );
        }
        echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
    }

    /** This request's catalog URL (product, collection, store blog article), or '' off catalog pages. */
    public function catalog_page_url(): string {
        return $this->commerce_canonical_url();
    }

    private function commerce_canonical_url(): string {
        $product = $this->get_current_product();
        if ( $product ) {
            return $this->current_product_url( $product );
        }
        $col_slug = $this->slug_from_request( 'lesuto_collection_slug', 'collection' );
        if ( $col_slug !== '' ) {
            $col  = $this->get_current_collection();
            $slug = sanitize_title( (string) ( $col['slug'] ?? $col_slug ) );
            if ( $slug !== '' ) {
                return Lesuto_Routes::url( 'collection', $slug );
            }
        }
        // A store blog article is served by the blog page; its canonical is the article URL,
        // never the blog index (which would fold every article into /blog/).
        if ( class_exists( 'Lesuto_Blog_Route' ) ) {
            $article = Lesuto_Blog_Route::current_slug();
            $feed    = Lesuto_Blog_Route::feed_path();
            if ( $article !== '' && $feed !== '' ) {
                return user_trailingslashit( home_url( $feed . '/' . $article ) );
            }
        }
        return '';
    }

    /**
     * First scalar query value. Arrays (collection[]) cannot become "Array".
     */
    private function request_query_scalar( string $key ): string {
        $raw = $_GET[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ( is_array( $raw ) ) {
            $first = reset( $raw );
            $raw   = is_scalar( $first ) ? $first : '';
        }
        if ( ! is_scalar( $raw ) ) {
            return '';
        }
        $text = sanitize_text_field( (string) wp_unslash( $raw ) );
        return strlen( $text ) > 80 ? substr( $text, 0, 80 ) : $text;
    }

    /**
     * Discover query-string views: ?collection=, ?sale=1, ?sort=newest.
     */
    private function listing_query_title(): string {
        $collection = sanitize_title( $this->request_query_scalar( 'collection' ) ?: $this->request_query_scalar( 'collectionSlug' ) );
        $reserved = [ 'cart', 'login', 'checkout', 'account', 'search', 'product', 'collections', 'home-plan', 'marketplace' ];
        if ( $collection !== '' && ! in_array( $collection, $reserved, true ) ) {
            $col  = class_exists( 'Lesuto_API' ) ? Lesuto_API::find_collection( $collection ) : null;
            $name = is_array( $col ) ? trim( (string) ( $col['name'] ?? '' ) ) : '';
            if ( $name === '' ) {
                $name = ucwords( str_replace( '-', ' ', $collection ) );
            }
            return self::display_catalog_name( $name );
        }
        $sale = strtolower( $this->request_query_scalar( 'sale' ) );
        if ( $sale === '1' || $sale === 'true' ) {
            return __( 'On Sale', 'lesuto-chameleon-commerce' );
        }
        $sort = strtolower( $this->request_query_scalar( 'sort' ) );
        if ( $sort === 'newest' || $sort === 'new' ) {
            return __( 'New Arrivals', 'lesuto-chameleon-commerce' );
        }
        return '';
    }

    private function collection_heading_name(): string {
        $slug = $this->slug_from_request( 'lesuto_collection_slug', 'collection' );
        if ( $slug === '' ) {
            return '';
        }
        $col  = $this->get_current_collection();
        $name = is_array( $col ) ? trim( (string) ( $col['name'] ?? '' ) ) : '';
        if ( $name === '' ) {
            $name = ucwords( str_replace( '-', ' ', $slug ) );
        }
        return self::display_catalog_name( $name );
    }

    /**
     * Title-case catalog names that were stored in all caps without rewriting
     * the source product in the database.
     */
    public static function display_catalog_name( string $name ): string {
        $trimmed = trim( $name );
        if ( $trimmed === '' ) {
            return '';
        }
        $letters = preg_replace( '/[^A-Za-z]/', '', $trimmed );
        if ( $letters !== '' && $letters === strtoupper( $letters ) && $letters !== strtolower( $letters ) ) {
            if ( function_exists( 'mb_convert_case' ) ) {
                return mb_convert_case( strtolower( $trimmed ), MB_CASE_TITLE, 'UTF-8' );
            }
            return ucwords( strtolower( $trimmed ) );
        }
        return $trimmed;
    }

    /**
     * Slug of the Lesuto route of `$type` ('product' or 'collection') this request is on.
     *
     * The path fallback only ever reads that type's own base. It used to read the collection base
     * for every type, so on /collections/<slug>/ the collection slug also passed as a product
     * slug: every title, description, canonical and og filter then looked the "product" up
     * (a REST call plus a GraphQL call, never cached because the product does not exist), which
     * made collection pages take several seconds.
     */
    private function slug_from_request( string $query_var, string $type ): string {
        $slug = sanitize_title( (string) get_query_var( $query_var, '' ) );
        if ( $slug === '' && Lesuto_Routes::enabled( $type ) ) {
            // Fallback for requests that reach a route path without the rewrite var (rules not flushed yet).
            // A real WordPress page at that path is never a Lesuto view. Anchored at the site's
            // root (home path, for subdirectory installs): /foo/product/bar/ is not a product URL.
            $path     = trim( (string) ( wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ?: '' ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $home     = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
            if ( $home !== '' ) {
                $path = strpos( $path . '/', $home . '/' ) === 0 ? trim( substr( $path, strlen( $home ) ), '/' ) : '';
            }
            $prefix_q = preg_quote( Lesuto_Routes::base( $type ), '#' );
            if ( preg_match( '#^' . $prefix_q . '/([^/]+)$#', $path, $m ) ) {
                $candidate = sanitize_title( (string) $m[1] );
                $real      = get_page_by_path( Lesuto_Routes::base( $type ) . '/' . $candidate );
                if ( ! ( $real instanceof \WP_Post && $real->post_status === 'publish' ) ) {
                    $slug = $candidate;
                }
            }
        }
        $reserved = array_merge( Lesuto_Routes::reserved_slugs(), [ 'home-plan', 'marketplace' ] );
        if ( $slug === '' || in_array( $slug, $reserved, true ) ) {
            return '';
        }
        return $slug;
    }

    private function get_current_collection(): ?array {
        $slug = $this->slug_from_request( 'lesuto_collection_slug', 'collection' );
        if ( $slug === '' || in_array( $slug, [ 'cart', 'login', 'checkout', 'account' ], true ) ) {
            return null;
        }
        return Lesuto_API::find_collection( $slug );
    }

    private function get_current_brand(): ?array {
        $slug = sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) );
        if ( $slug === '' ) {
            return null;
        }
        return Lesuto_API::find_brand( $slug );
    }

    private function get_current_product(): ?array {
        global $lesuto_current_product;
        if ( is_array( $lesuto_current_product ) ) {
            return $lesuto_current_product;
        }
        $slug = $this->slug_from_request( 'lesuto_product_slug', 'product' );
        if ( $slug === '' ) {
            $slug = sanitize_title( (string) wp_unslash( $_GET['product'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        if ( $slug === '' ) {
            $plan_id = sanitize_text_field( wp_unslash( $_GET['plan_id'] ?? $_GET['planId'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( $plan_id !== '' ) {
                $slug = sanitize_title( Lesuto_API::find_slug_by_plan_id( $plan_id ) );
            }
        }
        if ( $slug === '' || in_array( $slug, [ 'home-plan', 'product', 'marketplace', 'cart', 'login', 'checkout', 'account', 'search' ], true ) ) {
            return null;
        }
        $product = Lesuto_API::get_catalog_product( $slug );
        if ( is_array( $product ) ) {
            $GLOBALS['lesuto_current_product'] = $product;
            return $product;
        }
        return null;
    }

    private function should_emit_organization_json_ld(): bool {
        if ( (bool) get_option( 'lesuto_emit_organization_json_ld', false ) ) {
            return true;
        }
        if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
            return false;
        }
        return true;
    }

    private function output_organization_json_ld(): void {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => get_bloginfo( 'name' ),
            'url'      => home_url( '/' ),
        ];
        $schema = apply_filters( 'lesuto_organization_json_ld_schema', $schema );
        if ( is_array( $schema ) && $schema !== [] ) {
            echo self::json_ld_script( $schema );
        }
    }

    private function output_collection_meta(): void {
        $slug = sanitize_title( (string) get_query_var( 'lesuto_collection_slug', '' ) );
        if ( $slug === '' ) {
            return;
        }
        $col = Lesuto_API::find_collection( $slug );
        if ( ! is_array( $col ) ) {
            return;
        }
        $name = (string) ( $col['name'] ?? $slug );
        $desc = wp_strip_all_tags( (string) ( $col['description'] ?? '' ) );
        $img  = (string) ( $col['featuredAsset']['preview'] ?? '' );
        echo "\n<!-- Lesuto Chameleon Commerce SEO -->\n";
        if ( ! $this->seo_plugin_active() ) {
            echo '<meta property="og:title" content="' . esc_attr( $name . ' | ' . get_bloginfo( 'name' ) ) . '" />' . "\n";
            if ( $desc !== '' ) {
                echo '<meta property="og:description" content="' . esc_attr( wp_trim_words( $desc, 30 ) ) . '" />' . "\n";
                echo '<meta name="description" content="' . esc_attr( wp_trim_words( $desc, 32 ) ) . '" />' . "\n";
            }
            echo '<meta property="og:url" content="' . esc_url( Lesuto_Routes::url( 'collection', $slug ) ) . '" />' . "\n";
        }
        echo '<meta property="og:type" content="website" />' . "\n";
        if ( $img !== '' ) {
            echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
        }
        echo "<!-- /Lesuto Chameleon Commerce SEO -->\n\n";
    }

    private function output_brand_meta(): void {
        $slug = sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) );
        if ( $slug === '' ) {
            return;
        }
        $brand = Lesuto_API::find_brand( $slug );
        if ( ! is_array( $brand ) ) {
            return;
        }
        $name = (string) ( $brand['name'] ?? $slug );
        $img  = (string) ( $brand['banner'] ?? $brand['logo'] ?? '' );
        $parts = is_array( $brand['marketSpecialties'] ?? null ) ? $brand['marketSpecialties'] : [];
        $desc  = implode( ', ', array_map( 'strval', $parts ) );
        echo "\n<!-- Lesuto Chameleon Commerce SEO -->\n";
        if ( ! $this->seo_plugin_active() ) {
            echo '<meta property="og:title" content="' . esc_attr( $name . ' | ' . get_bloginfo( 'name' ) ) . '" />' . "\n";
            if ( $desc !== '' ) {
                echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
                echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
            }
            echo '<meta property="og:url" content="' . esc_url( Lesuto_Routes::url( 'brand', $slug ) ) . '" />' . "\n";
        }
        echo '<meta property="og:type" content="website" />' . "\n";
        if ( $img !== '' ) {
            echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
        }
        echo "<!-- /Lesuto Chameleon Commerce SEO -->\n\n";
    }

    private function output_collection_json_ld( string $slug ): void {
        $col = Lesuto_API::find_collection( $slug );
        if ( ! is_array( $col ) ) {
            return;
        }
        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            'name'        => $col['name'] ?? $slug,
            'description' => wp_strip_all_tags( (string) ( $col['description'] ?? '' ) ),
            'url'         => Lesuto_Routes::url( 'collection', $slug ),
        ];
        if ( ! empty( $col['featuredAsset']['preview'] ) ) {
            $schema['image'] = $col['featuredAsset']['preview'];
        }
        echo self::json_ld_script( $schema );
    }

    private function get_current_product_list(): ?array {
        global $lesuto_current_product_list;
        return $lesuto_current_product_list ?? null;
    }

    /**
     * False only when every variant reports OUT_OF_STOCK. A catalog answer without stock levels
     * stays available, as before.
     *
     * @param array<string, mixed> $product
     */
    /**
     * One JSON-LD <script> tag, the only way this plugin prints structured data. Product names,
     * SKUs, brands and URLs come from suppliers, so the JSON is encoded with JSON_HEX_TAG and
     * JSON_HEX_AMP: "<" and ">" become \u003C / \u003E, so a value such as "</script><script>"
     * can never close the tag early and run on the merchant's page. Parsed as JSON the data is
     * unchanged.
     */
    public static function json_ld_script( array $schema ): string {
        $json = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $json ) ) {
            return '';
        }
        return '<script type="application/ld+json">' . $json . '</script>' . "\n";
    }

    private static function any_variant_available( array $product ): bool {
        $variants = isset( $product['variants'] ) && is_array( $product['variants'] ) ? $product['variants'] : [];
        foreach ( $variants as $variant ) {
            if ( ! is_array( $variant ) || ( $variant['stockLevel'] ?? '' ) !== 'OUT_OF_STOCK' ) {
                return true;
            }
        }
        return $variants === [];
    }

    private function get_price( array $product ): ?array {
        $variants = $product['variants'] ?? [];
        if ( empty( $variants ) ) {
            return null;
        }

        $first = $variants[0];
        $price = $first['priceWithTax'] ?? null;
        if ( ! is_numeric( $price ) || (float) $price < 0 ) {
            return null;
        }
        $currency = $first['currencyCode'] ?? 'USD';

        return [
            'amount'   => number_format( (float) $price / 100, 2, '.', '' ),
            'currency' => $currency,
        ];
    }

    private function apply_template( string $template, array $product, string $site_name ): string {
        $replacements = [
            '{productName}'        => $product['name'] ?? '',
            '{productDescription}' => wp_strip_all_tags( $product['description'] ?? '' ),
            '{siteName}'           => $site_name,
            '{collectionName}'     => $product['collections'][0]['name'] ?? '',
        ];

        return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
    }

    public function add_to_sitemap( array $post_types ): array {
        return $post_types;
    }

    public function sitemap_query_args( array $args, string $post_type ): array {
        return $args;
    }
}
