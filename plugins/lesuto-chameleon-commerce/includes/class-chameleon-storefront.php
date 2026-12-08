<?php
/**
 * Shared storefront helpers for every WordPress + Studio merchant:
 * Hub URLs, catalog body classes, and opt-in Divi catalog layout.
 * Page banners and magazine chrome live in the merchant host package, not here.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Storefront {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter( 'body_class', [ $this, 'body_class' ], 99 );
        add_filter( 'render_block_core/post-title', [ $this, 'mark_host_page_title' ], 10, 3 );
        add_filter( 'the_content', [ $this, 'strip_inline_heroes' ], 8 );
        add_filter( 'the_content', [ $this, 'reorder_catalog_content' ], 9 );
        add_filter( 'the_content', [ $this, 'append_cart_page_rails' ], 32 );
        add_filter( 'the_content', [ $this, 'append_account_hub_modules' ], 33 );
        add_filter( 'the_content', [ $this, 'ensure_track_order_form' ], 34 );
        add_action( 'admin_notices', [ $this, 'track_order_override_notice' ] );
        add_action( 'init', [ $this, 'register_shopper_alias_rewrites' ], 5 );
        add_action( 'template_redirect', [ $this, 'redirect_shopper_aliases' ], 0 );
        add_action( 'template_redirect', [ $this, 'redirect_account_order_path' ], 0 );
        add_action( 'template_redirect', [ $this, 'maybe_404_catalog_slug' ], 1 );
        add_action( 'login_init', [ $this, 'redirect_wp_login_alias' ], 0 );
    }

    /**
     * Pretty /login/ and /my-account/ even when the created slugs are /sign-in/ and /account/.
     */
    public function register_shopper_alias_rewrites(): void {
        add_rewrite_rule( '^login/?$', 'index.php?pagename=sign-in', 'top' );
        add_rewrite_rule( '^signin/?$', 'index.php?pagename=sign-in', 'top' );
        add_rewrite_rule( '^my-account/?$', 'index.php?pagename=account', 'top' );
        add_rewrite_rule( '^myaccount/?$', 'index.php?pagename=account', 'top' );
        add_rewrite_rule( '^logout/?$', 'index.php?pagename=logout', 'top' );
        add_rewrite_rule( '^sign-out/?$', 'index.php?pagename=logout', 'top' );
        add_rewrite_rule( '^track-order/?$', 'index.php?pagename=track-order', 'top' );
        add_rewrite_rule( '^trackorder/?$', 'index.php?pagename=track-order', 'top' );
    }

    /**
     * Hosts that rewrite /login/ onto wp-login.php still have REQUEST_URI /login/.
     * Do not hijack a real /wp-login.php visit from wp-admin.
     */
    public function redirect_wp_login_alias(): void {
        $path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
        $slug = trim( $path, '/' );
        if ( ! in_array( $slug, [ 'login', 'signin' ], true ) ) {
            return;
        }
        $this->redirect_shopper_aliases();
    }

    /**
     * /login/ and /my-account/ should reach Lesuto shopper pages, not wp-login.php.
     */
    public function redirect_shopper_aliases(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        $path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
        $slug = trim( $path, '/' );
        $aliases = [
            'login'       => 'login',
            'signin'      => 'login',
            'my-account'  => 'account',
            'myaccount'   => 'account',
            'logout'      => 'logout',
            'sign-out'    => 'logout',
            'signout'     => 'logout',
            'track-order' => 'track-order',
            'trackorder'  => 'track-order',
        ];
        if ( ! isset( $aliases[ $slug ] ) ) {
            return;
        }
        $page_key = $aliases[ $slug ];
        $target   = $this->find_shopper_page( $page_key );
        if ( ! $target instanceof \WP_Post ) {
            return;
        }
        $url = get_permalink( $target );
        if ( ! is_string( $url ) || $url === '' ) {
            return;
        }
        $current = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
        $dest    = (string) wp_parse_url( $url, PHP_URL_PATH );
        if ( untrailingslashit( $current ) === untrailingslashit( $dest ) ) {
            return;
        }
        wp_safe_redirect( $url, 301 );
        exit;
    }

    /**
     * /account/orders/{code} opens the order confirmation (or track-order) page.
     */
    public function redirect_account_order_path(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        $path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
        $slug = trim( $path, '/' );
        if ( ! preg_match( '#^account/orders/([^/]+)$#', $slug, $matches ) ) {
            return;
        }
        $code = sanitize_text_field( rawurldecode( $matches[1] ) );
        if ( $code === '' ) {
            return;
        }
        $target = $this->find_shopper_page( 'order-confirmation' );
        if ( ! $target instanceof \WP_Post ) {
            $target = $this->find_shopper_page( 'track-order' );
        }
        if ( ! $target instanceof \WP_Post ) {
            return;
        }
        $url = get_permalink( $target );
        if ( ! is_string( $url ) || $url === '' ) {
            return;
        }
        wp_safe_redirect( add_query_arg( 'code', $code, $url ), 302 );
        exit;
    }

    /**
     * /product/cart/ and missing catalog slugs must not render an empty Product page.
     */
    public function maybe_404_catalog_slug(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        $slug = sanitize_title( (string) get_query_var( 'lesuto_product_slug', '' ) );
        if ( $slug === '' ) {
            return;
        }
        $reserved = Lesuto_Routes::reserved_slugs();
        if ( in_array( $slug, $reserved, true ) ) {
            $this->serve_product_404();
            return;
        }
        if ( ! class_exists( 'Lesuto_API' ) || ! class_exists( 'Lesuto_Settings' ) || ! Lesuto_Settings::is_connected() ) {
            return;
        }
        $lookup = Lesuto_API::lookup_catalog_product( $slug );
        if ( is_array( $lookup['product'] ) ) {
            $GLOBALS['lesuto_current_product'] = $lookup['product'];
            return;
        }
        if ( $lookup['state'] === Lesuto_API::LOOKUP_UNAVAILABLE ) {
            // The catalog could not answer. A 404 here lets WordPress's canonical guess send a
            // permanent 301 to the product base, which browsers and crawlers keep. Serve the page
            // (the SDK loads the product in the browser) and tell crawlers to come back.
            status_header( 503 );
            header( 'Retry-After: 120' );
            nocache_headers();
            return;
        }
        $this->serve_product_404();
    }

    /**
     * A real 404 for a product URL. The main query already resolved to the product landing
     * page, so WordPress's 404 guess would pick that page and send a permanent 301 to an empty
     * product shell; turn the guess off for this request only.
     */
    private function serve_product_404(): void {
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        nocache_headers();
        add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
    }

    /**
     * Locate the shopper Sign In or Account page by Lesuto meta, then by common slugs.
     */
    private function find_shopper_page( string $page_key ): ?\WP_Post {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $by_meta = get_posts( [
            'post_type'   => 'page',
            'meta_key'    => '_lesuto_page_type',
            'meta_value'  => $page_key,
            'numberposts' => 1,
            'post_status' => 'publish',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        if ( ! empty( $by_meta ) && $by_meta[0] instanceof \WP_Post ) {
            return $by_meta[0];
        }
        $slug_map = [
            'login'              => [ 'sign-in', 'login', 'signin' ],
            'account'            => [ 'account', 'my-account', 'myaccount' ],
            'logout'             => [ 'logout', 'sign-out', 'signout' ],
            'order-confirmation' => [ 'order-confirmation', 'order-confirmed' ],
            'track-order'        => [ 'track-order', 'trackorder', 'order-status' ],
        ];
        $slugs = $slug_map[ $page_key ] ?? [ $page_key ];
        foreach ( $slugs as $candidate ) {
            $page = get_page_by_path( $candidate );
            if ( $page instanceof \WP_Post ) {
                return $page;
            }
        }
        return null;
    }

    public static function hub_url(): string {
        return rtrim( (string) get_option( 'lesuto_hub_url', 'https://hub.lesuto.com' ), '/' );
    }

    public static function ios_url(): string {
        $url = (string) get_option( 'lesuto_ios_url', 'https://apps.apple.com/app/lesuto-hub/id6761260825' );
        return $url !== '' ? $url : 'https://apps.apple.com/app/lesuto-hub/id6761260825';
    }

    public static function android_url(): string {
        $url = (string) get_option( 'lesuto_android_url', 'https://play.google.com/store/apps/details?id=com.lesuto.hub' );
        return $url !== '' ? $url : 'https://play.google.com/store/apps/details?id=com.lesuto.hub';
    }

    public static function is_divi_builder_or_preview(): bool {
        return class_exists( 'Lesuto_Builders' ) && Lesuto_Builders::is_editing_or_preview();
    }

    public static function family( string $code, string $parent = '' ): string {
        $probe = $parent !== '' ? $parent : $code;
        if ( strpos( $code, 'furniture' ) === 0 || strpos( $probe, 'furniture' ) === 0 ) {
            return 'furniture';
        }
        if ( strpos( $code, 'home-plan' ) === 0 || strpos( $probe, 'home-plan' ) === 0 ) {
            return 'home-plans';
        }
        return 'catalog';
    }

    public static function type_nav_includes( string $code ): bool {
        $raw = (string) get_option( 'lesuto_type_nav_parents', '' );
        if ( $raw === '' ) {
            return false;
        }
        $parts = array_map( 'trim', explode( ',', $raw ) );
        return in_array( $code, $parts, true );
    }

    /**
     * Page banners are SDK hero-banner (variant=page) or the merchant host package.
     */
    public static function hero_html( string $code, string $name, string $parent = '' ): string {
        return '';
    }

    public function body_class( array $classes ): array {
        if ( ! Lesuto_Settings::is_connected() ) {
            return $classes;
        }
        if ( class_exists( 'Lesuto_Header' ) && Lesuto_Header::store_chrome_enabled() ) {
            $classes[] = 'lcc-store';
        }
        if ( sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) ) !== '' ) {
            $classes[] = 'lcc-brand-landing';
        }
        if ( self::is_catalog_page() || self::is_story_page() ) {
            $classes[] = 'lcc-catalog-page';
            $classes[] = 'lcc-commerce-page';
        }
        $page_type = is_singular( 'page' ) ? (string) get_post_meta( get_queried_object_id(), '_lesuto_page_type', true ) : '';
        if ( $page_type === 'account' ) {
            $classes[] = 'lcc-account-page';
        }
        if ( sanitize_title( (string) get_query_var( 'lesuto_product_slug', '' ) ) !== '' ) {
            $classes[] = 'lcc-product-pretty';
        }
        return $classes;
    }

    /**
     * Block themes print the page heading with the core/post-title block, which the classic
     * `.entry-title` rule in chameleon-wp.css never matches, so product pages showed the name
     * twice (theme title plus the SDK product heading). Mark the queried page's own title block
     * so the same rule hides it. Titles of other posts (query loops) are left alone.
     *
     * @param string     $html     Rendered block.
     * @param array      $block    Parsed block.
     * @param object|null $instance WP_Block, whose context carries the post being titled.
     */
    public function mark_host_page_title( $html, $block = [], $instance = null ): string {
        $html = (string) $html;
        if ( $html === '' || ! self::sdk_owns_page_heading() ) {
            return $html;
        }
        $queried = (int) get_queried_object_id();
        $context = is_object( $instance ) && isset( $instance->context ) ? (array) $instance->context : [];
        $post_id = isset( $context['postId'] ) ? (int) $context['postId'] : $queried;
        if ( $queried < 1 || $post_id !== $queried ) {
            return $html;
        }
        return self::add_class_to_first_tag( $html, 'lcc-host-page-title' );
    }

    /** Pages where an SDK module prints the visible page heading (body classes lcc-product-pretty, lcc-account-page). */
    private static function sdk_owns_page_heading(): bool {
        if ( ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        if ( sanitize_title( (string) get_query_var( 'lesuto_product_slug', '' ) ) !== '' ) {
            return true;
        }
        return is_singular( 'page' ) && (string) get_post_meta( get_queried_object_id(), '_lesuto_page_type', true ) === 'account';
    }

    private static function add_class_to_first_tag( string $html, string $class ): string {
        if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
            $tags = new WP_HTML_Tag_Processor( $html );
            if ( $tags->next_tag() ) {
                $tags->add_class( $class );
                return $tags->get_updated_html();
            }
            return $html;
        }
        // WordPress 6.0 and 6.1 have no tag processor.
        if ( preg_match( '/^(\s*<[a-zA-Z][a-zA-Z0-9-]*)([^>]*)>/', $html, $m ) !== 1 ) {
            return $html;
        }
        if ( preg_match( '/\sclass=("|\')/', $m[2] ) === 1 ) {
            $attrs = preg_replace( '/(\sclass=("|\'))/', '$1' . $class . ' ', $m[2], 1 );
        } else {
            $attrs = ' class="' . $class . '"' . $m[2];
        }
        return $m[1] . $attrs . '>' . substr( $html, strlen( $m[0] ) );
    }

    public static function is_story_page(): bool {
        return is_page( [ 'live', 'collections', 'boards', 'cart', 'marketplace', 'shop', 'brands', 'discover', 'favorites', 'faq' ] );
    }

    public function strip_inline_heroes( string $content ): string {
        if ( is_admin() || ! is_singular( 'page' ) || self::is_divi_builder_or_preview() ) {
            return $content;
        }
        $content = preg_replace( '~<header class="lcc-dept-head"[^>]*>.*?</header>~s', '', $content );
        $content = preg_replace( '~<section class="lcc-page-hero"[^>]*>.*?</section>~s', '', $content );
        $content = preg_replace( '~<div class="lcc-listing-intro"[^>]*>.*?</div>~s', '', $content );
        return is_string( $content ) ? $content : '';
    }

    /**
     * Catalog pages: search and product modules first, then FAQ / copy / contact.
     */
    public function reorder_catalog_content( string $content ): string {
        if ( is_admin() || ! is_singular( 'page' ) || ! self::is_catalog_page() ) {
            return $content;
        }
        if ( self::is_divi_builder_or_preview() ) {
            return $content;
        }
        if ( ! apply_filters( 'lesuto_reorder_divi_catalog', false ) ) {
            return $content;
        }
        if ( strpos( $content, '[lesuto_' ) === false && strpos( $content, 'data-chameleon' ) === false ) {
            return $content;
        }
        if ( strpos( $content, 'et_pb_section' ) === false && strpos( $content, 'lcc-collection-shop' ) === false ) {
            return $content;
        }

        $shop = '';
        $rest = $content;

        if ( preg_match_all( '~<div class="lcc-collection-shop">.*?</div>~s', $rest, $wrapped ) ) {
            foreach ( $wrapped[0] as $block ) {
                $shop .= $block;
                $rest  = str_replace( $block, '', $rest );
            }
        }
        if ( strpos( $rest, 'et_pb_section' ) === false
            && preg_match_all( '~\[lesuto_[^\]]+\](?:\s*\[lesuto_[^\]]+\])*~s', $rest, $codes )
        ) {
            foreach ( $codes[0] as $block ) {
                $shop .= $block;
                $rest  = str_replace( $block, '', $rest );
            }
        }
        if ( $shop === '' ) {
            return $content;
        }

        $story = self::story_sections_after_search( $rest );
        $out   = '<div class="lcc-catalog-shop">' . $shop . '</div>';
        if ( $story !== '' ) {
            $out .= '<div class="lcc-page-story">' . $story . '</div>';
        }
        return $out;
    }

    /**
     * Keep FAQ / long copy / contact. Drop the photo intro and "search below" rows.
     */
    public static function story_sections_after_search( string $html ): string {
        $parts = preg_split( '/(?=<div class="et_pb_section)/', $html, -1, PREG_SPLIT_NO_EMPTY );
        if ( ! is_array( $parts ) ) {
            return trim( $html );
        }
        $kept          = [];
        $dropped_photo = false;
        foreach ( $parts as $part ) {
            if ( strpos( $part, 'et_pb_section' ) === false ) {
                $tail = trim( $part );
                if ( $tail !== '' ) {
                    $kept[] = $part;
                }
                continue;
            }
            $text = strtolower( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $part ) ) ) );
            if ( $text === '' || strlen( $text ) < 8 ) {
                continue;
            }
            if ( strpos( $text, 'search below' ) !== false || strpos( $text, 'from the search below' ) !== false ) {
                continue;
            }
            $has_photo_module = ( strpos( $part, 'et_pb_image' ) !== false || strpos( $part, 'et_pb_fullwidth_header' ) !== false );
            $has_faq          = ( strpos( $part, 'et_pb_accordion' ) !== false || strpos( $part, 'et_pb_toggle' ) !== false );
            if ( ! $dropped_photo && $has_photo_module && ! $has_faq ) {
                $dropped_photo = true;
                continue;
            }
            $kept[] = $part;
        }
        return trim( implode( '', $kept ) );
    }

    /**
     * Opt-in Divi full-width page layout for catalog templates.
     */
    public static function mark_full_width( int $post_id ): void {
        if ( $post_id < 1 || ! apply_filters( 'lesuto_mark_divi_full_width', false ) ) {
            return;
        }
        update_post_meta( $post_id, '_et_pb_page_layout', 'et_full_width_page' );
    }

    /**
     * /track-order/ must be the guest lookup form even when the WP page still
     * contains [lesuto_account] from an older template.
     */
    public function ensure_track_order_form( string $content ): string {
        if ( is_admin() || self::is_divi_builder_or_preview() || ! $this->is_track_order_page() ) {
            return $content;
        }
        if ( strpos( $content, 'lcc-track-order' ) !== false || has_shortcode( $content, 'lesuto_track_order' ) ) {
            return $content;
        }
        set_transient( 'lesuto_track_order_replaced', (int) get_queried_object_id(), 12 * HOUR_IN_SECONDS );
        return do_shortcode( '[lesuto_track_order]' );
    }

    public function track_order_override_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $post_id = get_transient( 'lesuto_track_order_replaced' );
        if ( ! $post_id ) {
            return;
        }
        $title = function_exists( 'get_the_title' ) ? (string) get_the_title( (int) $post_id ) : '';
        echo '<div class="notice notice-warning is-dismissible"><p>';
        if ( $title !== '' ) {
            echo esc_html(
                sprintf(
                    /* translators: %s: page title */
                    __( 'Lesuto replaced the Track Order page body with the guest lookup form because this page did not already include [lesuto_track_order]. Page: %s', 'lesuto-chameleon-commerce' ),
                    $title
                )
            );
        } else {
            echo esc_html__( 'Lesuto replaced the Track Order page body with the guest lookup form because this page did not already include [lesuto_track_order].', 'lesuto-chameleon-commerce' );
        }
        echo '</p></div>';
    }

    private function is_track_order_page(): bool {
        if ( ! is_singular( 'page' ) ) {
            return false;
        }
        if ( is_page( [ 'track-order', 'trackorder', 'order-status' ] ) ) {
            return true;
        }
        $target = $this->find_shopper_page( 'track-order' );
        return $target instanceof \WP_Post && (int) get_queried_object_id() === (int) $target->ID;
    }

    /**
     * Account page: follow this store + download Lesuto Hub (wallet, boards, follows).
     */
    public function append_account_hub_modules( string $content ): string {
        if ( is_admin() || self::is_divi_builder_or_preview() || ! is_page( 'account' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        if ( strpos( $content, 'lesuto_hub_app_cta' ) !== false || strpos( $content, 'hub-app-cta' ) !== false ) {
            return $content;
        }
        return $content
            . '<div class="lcc-account-signed-in-only">'
            . do_shortcode( '[lesuto_follow_store variant="cta-full"]' )
            . '</div>'
            . do_shortcode( '[lesuto_hub_app_cta variant="banner" headline="Get the Lesuto Hub app" subtext="Orders stay on this site. Wallet, boards, and follows live in the Hub app."]' );
    }

    /**
     * Cart page: recently viewed under the bag.
     */
    public function append_cart_page_rails( string $content ): string {
        if ( is_admin() || self::is_divi_builder_or_preview() || ! is_page( 'cart' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        if ( strpos( $content, 'lesuto_recently_viewed' ) !== false ) {
            return $content;
        }
        return $content . do_shortcode( '[lesuto_recently_viewed limit="8" card_width="180"]' );
    }

    /**
     * Full-width chrome for catalog / search / type pages only.
     * Home, about, blog, and live keep the theme's content width.
     */
    public static function is_catalog_page(): bool {
        if ( ! is_singular( 'page' ) ) {
            return false;
        }
        if ( is_front_page() || is_home() ) {
            return false;
        }
        if ( sanitize_title( (string) get_query_var( 'lesuto_collection_slug', '' ) ) !== '' ) {
            return true;
        }
        if ( sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) ) !== '' ) {
            return true;
        }
        $post = get_post();
        if ( ! $post ) {
            return false;
        }
        if ( get_post_meta( $post->ID, '_lesuto_type_code', true ) ) {
            return true;
        }
        $type = (string) get_post_meta( $post->ID, '_lesuto_page_type', true );
        if ( $type !== '' ) {
            return true;
        }
        $content = (string) $post->post_content;
        foreach ( [ 'lesuto_search', 'lesuto_collections', 'lesuto_products', 'lesuto_brands', 'lesuto_account_desk', 'lesuto_social', 'lesuto_faq' ] as $tag ) {
            if ( has_shortcode( $content, $tag ) ) {
                return true;
            }
        }
        return false;
    }

    public static function is_commerce_page(): bool {
        return self::is_catalog_page();
    }
}
