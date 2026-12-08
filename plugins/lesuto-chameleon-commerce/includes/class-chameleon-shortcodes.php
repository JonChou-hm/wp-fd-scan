<?php
/**
 * Lesuto Chameleon Commerce — Shortcodes
 *
 * SDK-hydrated shortcodes for embedding Lesuto commerce features in WordPress
 * pages. Every shortcode here emits a `data-chameleon` container that is
 * mounted by the Chameleon SDK at runtime — there is no SSR fallback.
 *
 * Two shortcodes still render HTML server-side because they depend on
 * post-purchase or merchant CMS data that the SDK does not currently model:
 *  - [lesuto_homepage]         — pulls AI-generated CMS sections
 *  - [lesuto_order_confirmation] — renders order details from the session
 *
 * SEO metadata is owned by class-chameleon-seo.php; this file is purely about
 * mounting the SDK on the page.
 *
 * @package Lesuto_Chameleon_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Shortcodes {

    private static $instance = null;

    /** Child tile tag: [lesuto_promo_grid][lesuto_promo_tile image="" title=""][/lesuto_promo_grid]. */
    public const TILE_TAG = 'lesuto_promo_tile';

    /** Look of the catalog the collection and brand routes place: host fallbacks, never overrides. */
    private const ROUTE_CATALOG_LOOK = [
        'image_backdrop' => 'blur',
        'image_position' => 'center',
        'limit'          => '24',
        'columns'        => '4',
    ];

    /** @var array<string, bool> */
    private static $mounted = [];

    /** the_content passes currently running (nested passes count once). */
    private static $content_depth = 0;
    /** True while the outermost running the_content pass is the main query loop. */
    private static $content_pass_visible = false;
    /** A hero printed an H1 in the current non-visible pass (share-card, AMP, excerpt render). */
    private static $hero_h1_in_side_pass = false;
    /** A hero printed an H1 in the visible page: the main loop's content or a template outside the_content. */
    private static $hero_h1_visible = false;

    /** @var array<int, array{0: string, 1: string[]}> */
    private $unknown_atts = [];

    /** Keys the merchant passed on the current shortcode. null = emit every att (PHP-built hosts). */
    /** @var array<string, bool>|null */
    private $authored_keys = null;

    public static function page_mounted( string $module ): bool {
        return ! empty( self::$mounted[ $module ] );
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_notices', [ $this, 'unknown_atts_notice' ] );
        // Hero SSR H1 bookkeeping per the_content pass (shortcodes run at priority 11).
        add_filter( 'the_content', [ $this, 'begin_content_pass' ], 1 );
        add_filter( 'the_content', [ $this, 'end_content_pass' ], PHP_INT_MAX );
        add_shortcode( 'lesuto_products', [ $this, 'render_products' ] );
        add_shortcode( 'lesuto_product', [ $this, 'render_product' ] );
        add_shortcode( 'lesuto_collections', [ $this, 'render_collections' ] );
        add_shortcode( 'lesuto_cart', [ $this, 'render_cart' ] );
        add_shortcode( 'lesuto_cart_trigger', [ $this, 'render_cart_trigger' ] );
        add_shortcode( 'lesuto_login', [ $this, 'render_login' ] );
        add_shortcode( 'lesuto_register', [ $this, 'render_register' ] );
        add_shortcode( 'lesuto_account', [ $this, 'render_account' ] );
        add_shortcode( 'lesuto_account_menu', [ $this, 'render_account_menu' ] );
        add_shortcode( 'lesuto_header_actions', [ $this, 'render_header_actions' ] );
        add_shortcode( 'lesuto_checkout', [ $this, 'render_checkout' ] );
        add_shortcode( 'lesuto_search', [ $this, 'render_search' ] );
        add_shortcode( 'lesuto_wishlist', [ $this, 'render_wishlist' ] );
        add_shortcode( 'lesuto_forgot_password', [ $this, 'render_forgot_password' ] );
        add_shortcode( 'lesuto_reset_password', [ $this, 'render_reset_password' ] );
        add_shortcode( 'lesuto_verify_email', [ $this, 'render_verify_email' ] );
        add_shortcode( 'lesuto_homepage', [ $this, 'render_homepage' ] );
        add_shortcode( 'lesuto_order_confirmation', [ $this, 'render_order_confirmation' ] );
        add_shortcode( 'lesuto_track_order', [ $this, 'render_track_order' ] );
        add_shortcode( 'lesuto_logout', [ $this, 'render_logout' ] );
        add_shortcode( 'lesuto_country_selector', [ $this, 'render_country_selector' ] );
        add_shortcode( 'lesuto_booking', [ $this, 'render_booking' ] );
        add_shortcode( 'lesuto_follow_store', [ $this, 'render_follow_store' ] );
        add_shortcode( 'lesuto_faq', [ $this, 'render_faq' ] );
        add_shortcode( 'lesuto_shop_by_room', [ $this, 'render_shop_by_room' ] );
        add_shortcode( 'lesuto_furniture_aisle', [ $this, 'render_furniture_aisle' ] );
        add_shortcode( 'lesuto_brand_slider', [ $this, 'render_brand_slider' ] );
        add_shortcode( 'lesuto_brand_header', [ $this, 'render_brand_header' ] );
        add_shortcode( 'lesuto_reviews', [ $this, 'render_reviews' ] );
        add_shortcode( 'lesuto_blog', [ $this, 'render_blog' ] );
        add_shortcode( 'lesuto_hero_banner', [ $this, 'render_hero_banner' ] );
        add_shortcode( 'lesuto_newsletter', [ $this, 'render_newsletter' ] );
        add_shortcode( 'lesuto_breadcrumbs', [ $this, 'render_breadcrumbs' ] );
        add_shortcode( 'lesuto_product_slider', [ $this, 'render_product_slider' ] );
        add_shortcode( 'lesuto_trust_badges', [ $this, 'render_trust_badges' ] );
        add_shortcode( 'lesuto_announcement_bar', [ $this, 'render_announcement_bar' ] );
        add_shortcode( 'lesuto_recently_viewed', [ $this, 'render_recently_viewed' ] );
        add_shortcode( 'lesuto_promo_banner', [ $this, 'render_promo_banner' ] );
        add_shortcode( 'lesuto_promo_block', [ $this, 'render_promo_block' ] );
        add_shortcode( 'lesuto_promo_grid', [ $this, 'render_promo_grid' ] );
        add_shortcode( self::TILE_TAG, '__return_empty_string' );
        add_shortcode( 'lesuto_video_player', [ $this, 'render_video_player' ] );
        add_shortcode( 'lesuto_collection_nav', [ $this, 'render_collection_nav' ] );
        add_shortcode( 'lesuto_link_nav', [ $this, 'render_link_nav' ] );
        add_shortcode( 'lesuto_cross_sell', [ $this, 'render_cross_sell' ] );
        add_shortcode( 'lesuto_back_to_top', [ $this, 'render_back_to_top' ] );
        add_shortcode( 'lesuto_live_stats', [ $this, 'render_live_stats' ] );
        add_shortcode( 'lesuto_gift_card', [ $this, 'render_gift_card' ] );
        add_shortcode( 'lesuto_shipping_calc', [ $this, 'render_shipping_calc' ] );
        add_shortcode( 'lesuto_size_guide', [ $this, 'render_size_guide' ] );
        add_shortcode( 'lesuto_quick_view', [ $this, 'render_quick_view' ] );
        add_shortcode( 'lesuto_compare', [ $this, 'render_compare' ] );
        add_shortcode( 'lesuto_lookbook', [ $this, 'render_lookbook' ] );
        add_shortcode( 'lesuto_mega_menu', [ $this, 'render_mega_menu' ] );
        add_shortcode( 'lesuto_image_gallery', [ $this, 'render_image_gallery' ] );
        add_shortcode( 'lesuto_currency_selector', [ $this, 'render_currency_selector' ] );
        add_shortcode( 'lesuto_notification_toast', [ $this, 'render_notification_toast' ] );
        add_shortcode( 'lesuto_also_bought', [ $this, 'render_also_bought' ] );
        add_shortcode( 'lesuto_trending', [ $this, 'render_trending' ] );
        add_shortcode( 'lesuto_wishlist_boards', [ $this, 'render_wishlist_boards' ] );
        add_shortcode( 'lesuto_livestream_player', [ $this, 'render_livestream_player' ] );
        add_shortcode( 'lesuto_livestream_schedule', [ $this, 'render_livestream_schedule' ] );
        add_shortcode( 'lesuto_loyalty_program', [ $this, 'render_loyalty_program' ] );
        add_shortcode( 'lesuto_membership_badge', [ $this, 'render_membership_badge' ] );
        add_shortcode( 'lesuto_membership_cta', [ $this, 'render_membership_cta' ] );
        add_shortcode( 'lesuto_store_locator', [ $this, 'render_store_locator' ] );
        add_shortcode( 'lesuto_age_verification', [ $this, 'render_age_verification' ] );
        add_shortcode( 'lesuto_subscriptions', [ $this, 'render_subscriptions' ] );
        add_shortcode( 'lesuto_theme_demo', [ $this, 'render_theme_demo' ] );
        add_shortcode( 'lesuto_for_you', [ $this, 'render_for_you' ] );
        add_shortcode( 'lesuto_complete_the_look', [ $this, 'render_complete_the_look' ] );
        add_shortcode( 'lesuto_support_form', [ $this, 'render_support_form' ] );
        add_shortcode( 'lesuto_shopping_assistant', [ $this, 'render_shopping_assistant' ] );
        add_shortcode( 'lesuto_support_chat', [ $this, 'render_support_chat' ] );
        add_shortcode( 'lesuto_ar_preview', [ $this, 'render_ar_preview' ] );
        add_shortcode( 'lesuto_room_scanner', [ $this, 'render_room_scanner' ] );
        add_shortcode( 'lesuto_stories', [ $this, 'render_stories' ] );
        add_shortcode( 'lesuto_bundles', [ $this, 'render_bundles' ] );
        add_shortcode( 'lesuto_notifications_inbox', [ $this, 'render_notifications_inbox' ] );
        add_shortcode( 'lesuto_notifications', [ $this, 'render_notifications' ] );
        add_shortcode( 'lesuto_saved_searches', [ $this, 'render_saved_searches' ] );
        add_shortcode( 'lesuto_price_alerts', [ $this, 'render_price_alerts' ] );
        add_shortcode( 'lesuto_product_qa', [ $this, 'render_product_qa' ] );
        add_shortcode( 'lesuto_qa', [ $this, 'render_qa' ] );
        // Account-tab deep-link shortcodes (renders the account module pre-set
        // to a specific tab via the `default_tab` config attribute).
        add_shortcode( 'lesuto_returns', [ $this, 'render_returns' ] );
        add_shortcode( 'lesuto_disputes', [ $this, 'render_disputes' ] );
        add_shortcode( 'lesuto_payment_methods', [ $this, 'render_payment_methods' ] );
        add_shortcode( 'lesuto_addresses', [ $this, 'render_addresses' ] );
        add_shortcode( 'lesuto_hub_app_cta', [ $this, 'render_hub_app_cta' ] );
        add_shortcode( 'lesuto_sell_on_lesuto_cta', [ $this, 'render_sell_on_lesuto_cta' ] );
        add_shortcode( 'lesuto_reels', [ $this, 'render_reels' ] );
        add_shortcode( 'lesuto_store_feed', [ $this, 'render_store_feed' ] );
        add_shortcode( 'lesuto_brands', [ $this, 'render_brands' ] );
        add_shortcode( 'lesuto_account_desk', [ $this, 'render_account_desk' ] );
        add_shortcode( 'lesuto_social', [ $this, 'render_social' ] );
        add_shortcode( 'lesuto_module', [ $this, 'render_module' ] );
        $this->register_legacy_chameleon_aliases();
    }

    /**
     * Keep [chameleon_*] working after the lesuto_ prefix migration.
     * Menu widgets and leftover Divi code still emit the old tags.
     */
    private function register_legacy_chameleon_aliases(): void {
        global $shortcode_tags;
        if ( ! is_array( $shortcode_tags ) ) {
            return;
        }
        foreach ( $shortcode_tags as $tag => $callback ) {
            if ( ! is_string( $tag ) || ! str_starts_with( $tag, 'lesuto_' ) ) {
                continue;
            }
            $legacy = 'chameleon_' . substr( $tag, strlen( 'lesuto_' ) );
            if ( ! shortcode_exists( $legacy ) ) {
                add_shortcode( $legacy, $callback );
            }
        }
    }

    // ──────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────

    /**
     * Build a data-chameleon SDK container from shortcode attributes.
     * Converts snake_case WP attrs to kebab-case data-attributes.
     * Skips empty values; converts booleans to 'true'/'false' strings.
     */
    private function remap_rail_module( string $module, array &$atts ): string {
        $rails = [
            'for-you'            => [ 'feed' => 'for-you', 'variant' => 'carousel' ],
            'trending'           => [ 'feed' => 'trending', 'variant' => 'grid', 'layout' => 'grid' ],
            'also-bought'        => [ 'feed' => 'also-bought', 'variant' => 'carousel' ],
            'complete-the-look'  => [ 'feed' => 'complete-the-look', 'variant' => 'carousel' ],
            'cross-sell'         => [ 'feed' => 'recommended', 'variant' => 'carousel' ],
            'recently-viewed'    => [ 'feed' => 'recently-viewed', 'variant' => 'carousel' ],
        ];
        if ( ! isset( $rails[ $module ] ) ) {
            return $module;
        }
        $defaults = $rails[ $module ];
        if ( $module === 'also-bought' && ! empty( $atts['source'] ) ) {
            $atts['feed'] = $atts['source'];
        } elseif ( empty( $atts['feed'] ) ) {
            $atts['feed'] = $defaults['feed'];
        }
        if ( empty( $atts['variant'] ) ) {
            $atts['variant'] = $defaults['variant'];
        }
        if ( ! empty( $defaults['layout'] ) && empty( $atts['layout'] ) ) {
            $atts['layout'] = $defaults['layout'];
        }
        return 'product-slider';
    }

    private function sdk_container( string $module, array $atts ): string {
        $module = $this->remap_rail_module( $module, $atts );
        if ( $module === 'announcement-bar' && ! empty( self::$mounted[ $module ] ) ) {
            return '<!-- Lesuto Chameleon: announcement-bar already on this page -->';
        }
        $cart_mode = (string) ( $atts['display_mode'] ?? '' );
        if ( $module === 'cart' && $cart_mode !== 'drawer' && empty( $atts['host_chrome'] ) && ! empty( self::$mounted['cart-page'] ) ) {
            return '<!-- Lesuto Chameleon: cart page already on this page -->';
        }
        if ( $module === 'cart' && $cart_mode === 'drawer' ) {
            if ( ! empty( self::$mounted['cart-drawer'] ) ) {
                $this->note_page_issue( 'lesuto_cart', 'a second cart drawer on the same page was ignored (one drawer per page)' );
                return '<!-- Lesuto Chameleon: cart drawer already on this page -->';
            }
            self::$mounted['cart-drawer'] = true;
        }
        if ( in_array( $module, [ 'newsletter', 'shopping-assistant', 'announcement-bar' ], true ) ) {
            self::$mounted[ $module ] = true;
        }
        if ( $module === 'cart' && $cart_mode !== 'drawer' && empty( $atts['host_chrome'] ) ) {
            self::$mounted['cart-page'] = true;
        }
        $authored = $this->authored_keys;
        $this->authored_keys = null;
        $data_attrs = '';
        foreach ( $atts as $key => $val ) {
            if ( '' === $val || null === $val || false === $val ) {
                continue;
            }
            if ( in_array( $key, [ 'mode', 'redirect', 'host_chrome' ], true ) ) {
                continue;
            }
            if ( is_array( $authored ) && ! isset( $authored[ (string) $key ] ) ) {
                continue;
            }
            $data_key = Lesuto_Module_Config::snake_to_kebab( (string) $key );
            if ( true === $val ) {
                $val = 'true';
            }
            $data_attrs .= $this->sdk_data_attr( $data_key, (string) $val );
        }
        if ( ! empty( $atts['host_chrome'] ) ) {
            $data_attrs .= ' data-chm-host-chrome="1"';
        }
        $data_attrs .= ' data-chm-origin="host"';
        if ( class_exists( 'Lesuto_Builders' ) && Lesuto_Builders::is_editing_or_preview() ) {
            $data_attrs .= ' data-chm-preview="1"';
        }
        $css = $this->placeholder_css( $module, $atts );
        if ( empty( $atts['host_chrome'] ) ) {
            $contained = $this->module_is_contained( $module, $atts );
            $max_width = isset( $atts['max_width'] ) ? trim( (string) $atts['max_width'] ) : '';
            $skip_global_max = in_array( $module, [ 'product-grid', 'search' ], true )
                && trim( (string) ( $atts['max_width'] ?? '' ) ) === '';
            if ( $max_width === '' && $contained && ! $skip_global_max ) {
                $max_width = trim( (string) get_option( 'lesuto_module_max_width', '' ) );
            }
            if ( $contained || $max_width !== '' ) {
                $width = $max_width !== '' && class_exists( 'Lesuto_Settings' )
                    ? Lesuto_Settings::sanitize_css_length( $max_width )
                    : '';
                if ( $width === '' && $contained ) {
                    $width = '100%';
                }
                if ( $width !== '' ) {
                    $css .= 'max-width:' . $width . ';margin-inline:auto;width:100%;box-sizing:border-box;';
                }
            }
            $side_padding = trim( (string) get_option( 'lesuto_module_side_padding', '' ) );
            $promo_flush = in_array( $module, [ 'promo-block', 'promo-grid' ], true );
            $padded = isset( $atts['padded'] ) && in_array( (string) $atts['padded'], [ 'true', '1', 'yes' ], true );
            if ( $side_padding !== '' && class_exists( 'Lesuto_Settings' ) && ( ! $promo_flush || $padded ) ) {
                $side = Lesuto_Settings::sanitize_css_length( $side_padding );
                if ( $side !== '' ) {
                    $css .= 'padding-inline:' . $side . ';';
                }
            }
        }
        $style = $css !== '' ? ' style="' . esc_attr( $css ) . '"' : '';
        $inner = '';
        $ssr = isset( $atts['ssr'] ) ? strtolower( (string) $atts['ssr'] ) : '1';
        $ssr_off = in_array( $ssr, [ '0', 'false', 'no', 'off' ], true );
        if ( $module === 'hero-banner' && ! $ssr_off ) {
            $headline = $this->hero_ssr_headline( $atts );
            if ( $headline !== '' ) {
                if ( class_exists( 'Lesuto_SEO' ) ) {
                    $headline = Lesuto_SEO::display_catalog_name( $headline );
                }
                $heading_tag = $this->hero_ssr_heading_tag( $atts );
                $inner = '<' . $heading_tag . ' class="lcc-hero-ssr-h1">' . esc_html( $headline ) . '</' . $heading_tag . '>';
            }
        }
        if ( $module === 'product-page' && ! $ssr_off ) {
            $product_name = '';
            if ( isset( $GLOBALS['lesuto_current_product'] ) && is_array( $GLOBALS['lesuto_current_product'] ) ) {
                $product_name = (string) ( $GLOBALS['lesuto_current_product']['name'] ?? '' );
            }
            if ( $product_name !== '' ) {
                if ( class_exists( 'Lesuto_SEO' ) ) {
                    $product_name = Lesuto_SEO::display_catalog_name( $product_name );
                }
                $inner = '<p class="lcc-product-ssr-h1">' . esc_html( $product_name ) . '</p>';
            }
        }
        if ( $module === 'account-menu' && ! $ssr_off ) {
            // Same target the SDK menu links to once it mounts (login_href), so the
            // server-rendered Login link and its replacement never point at different pages.
            $login = trim( (string) ( $atts['login_href'] ?? '' ) );
            if ( $login === '' || ! $this->is_safe_public_href( $login ) ) {
                $login = class_exists( 'Lesuto_Chameleon_Commerce' )
                    ? Lesuto_Chameleon_Commerce::commerce_page_path( 'login', '/sign-in' )
                    : '/sign-in';
            }
            $ssr_label = trim( (string) ( $atts['logged_out_label'] ?? '' ) );
            if ( $ssr_label === '' ) {
                $ssr_label = __( 'Login', 'lesuto-chameleon-commerce' );
            }
            $inner = '<a class="lcc-account-ssr" href="' . esc_url( $login ) . '">'
                . esc_html( $ssr_label ) . '</a>';
        }
        if ( $module === 'collection-nav' && ! $ssr_off && class_exists( 'Lesuto_API' ) ) {
            $inner = $this->collection_nav_ssr( $atts );
        }
        if ( $module === 'link-nav' && ! $ssr_off ) {
            $inner = $this->link_nav_ssr( $atts );
        }
        if ( in_array( $module, Lesuto_Promo_Renderer::MODULES, true ) && ! $ssr_off ) {
            $inner = Lesuto_Promo_Renderer::render( $module, $atts, is_array( $authored ) ? $authored : null );
        }
        // Skeletons, header search form, cart link: shown until the SDK mounts, then cleared.
        if ( $inner === '' && ! $ssr_off && class_exists( 'Lesuto_First_Paint' ) ) {
            $inner = Lesuto_First_Paint::render( $module, $atts, $css );
            if ( $inner !== '' ) {
                $data_attrs .= ' ' . Lesuto_First_Paint::PLACEHOLDER_ATTR . '=""';
            }
        }
        return '<div data-chameleon="' . esc_attr( $module ) . '"' . $data_attrs . $style . '>' . $inner . '</div>';
    }

    /**
     * Full bleed by default: hero, announcement, header chrome.
     * Contained by default: grids, sliders, collection-nav, catalog search.
     * Contained modules fill their parent (100%). "Module max width" is an override.
     * container="none" (link-nav Spacing: None) is flush, so it skips the contained box too.
     *
     * @param array<string, mixed> $atts
     */
    private function module_is_contained( string $module, array $atts ): bool {
        $truthy = [ 'true', '1', 'yes' ];
        $full_bleed = ( isset( $atts['full_bleed'] ) && in_array( (string) $atts['full_bleed'], $truthy, true ) )
            || ( isset( $atts['container'] ) && (string) $atts['container'] === 'none' );
        $contained  = isset( $atts['contained'] ) && in_array( (string) $atts['contained'], $truthy, true );
        if ( $full_bleed ) {
            return false;
        }
        if ( $contained ) {
            return true;
        }
        $full_bleed_default = [ 'hero-banner', 'announcement-bar' ];
        if ( in_array( $module, $full_bleed_default, true ) ) {
            return false;
        }
        $contained_default = [ 'product-grid', 'product-slider', 'collection-nav', 'link-nav', 'promo-block', 'promo-grid', 'search', 'product-page', 'brand-slider', 'blog-feed' ];
        return in_array( $module, $contained_default, true );
    }

    /**
     * First-paint tiles use live collection names and images, not slug labels.
     */
    private function collection_nav_ssr( array $atts ): string {
        $slugs  = isset( $atts['slugs'] ) ? array_filter( array_map( 'trim', explode( ',', (string) $atts['slugs'] ) ) ) : [];
        $data = Lesuto_API::get_collections( $slugs );
        $items = is_array( $data ) ? ( $data['items'] ?? $data ) : [];
        if ( ! is_array( $items ) || $items === [] ) {
            return '';
        }
        $wanted = [];
        $by_slug = [];
        foreach ( $items as $col ) {
            if ( ! empty( $col['slug'] ) ) {
                $by_slug[ strtolower( (string) $col['slug'] ) ] = $col;
            }
        }
        if ( $slugs ) {
            foreach ( $slugs as $slug ) {
                $key = strtolower( (string) $slug );
                if ( isset( $by_slug[ $key ] ) ) {
                    $wanted[] = $by_slug[ $key ];
                }
            }
        } else {
            $wanted = array_slice( $items, 0, 12 );
        }
        if ( $wanted === [] ) {
            return '';
        }
        $html = '<div class="lcc-collection-ssr" aria-hidden="true">';
        foreach ( $wanted as $col ) {
            $name = (string) ( $col['name'] ?? '' );
            if ( $name === '' ) {
                continue;
            }
            $preview = (string) ( $col['featuredAsset']['preview'] ?? $col['productVariants']['items'][0]['product']['featuredAsset']['preview'] ?? $col['productVariants']['items'][0]['featuredAsset']['preview'] ?? '' );
            $html   .= '<span class="lcc-collection-ssr-tile">';
            if ( $preview !== '' ) {
                $html .= '<img src="' . esc_url( $preview ) . '" alt="" />';
            }
            $html .= '<span>' . esc_html( $name ) . '</span></span>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * First-paint pills for custom link-nav so crawlers see the labels.
     */
    private function link_nav_ssr( array $atts ): string {
        $raw = isset( $atts['links'] ) ? (string) $atts['links'] : '';
        $items = [];
        if ( $raw !== '' ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) ) {
                $items = $decoded;
            }
        }
        $html = '';
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $label = trim( (string) ( $item['label'] ?? $item['text'] ?? '' ) );
            $href  = trim( (string) ( $item['href'] ?? $item['url'] ?? '' ) );
            if ( $label === '' || $href === '' || ! $this->is_safe_public_href( $href ) ) {
                continue;
            }
            $html .= '<a class="chm-collection-pill lcc-link-nav-ssr" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
        }
        if ( $html === '' && $raw !== '' && strpos( $raw, '|' ) !== false ) {
            foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
                $line = trim( $line );
                if ( $line === '' ) {
                    continue;
                }
                $parts = array_map( 'trim', explode( '|', $line, 2 ) );
                $label = $parts[0] ?? '';
                $href  = $parts[1] ?? '';
                if ( $label === '' || $href === '' || ! $this->is_safe_public_href( $href ) ) {
                    continue;
                }
                $html .= '<a class="chm-collection-pill lcc-link-nav-ssr" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
            }
        }
        return $html;
    }

    /**
     * Site path, fragment, or http(s). Reject protocol-relative //host first:
     * WordPress esc_url allows those and they would otherwise match ^/.
     */
    public function is_safe_public_href( string $url ): bool {
        $url = trim( $url );
        if ( $url === '' || str_starts_with( $url, '//' ) || str_contains( $url, '\\' ) ) {
            return false;
        }
        if ( preg_match( '/[\x00-\x1F\x7F]/', $url ) ) {
            return false;
        }
        if ( preg_match( '#^(javascript|vbscript|data):#i', $url ) ) {
            return false;
        }
        if ( preg_match( '/[<>"\'\s]/', $url ) ) {
            return false;
        }
        return (bool) preg_match( '~^(/|#|https?://)~i', $url );
    }

    public function is_safe_public_image_url( string $url ): bool {
        $url = trim( $url );
        if ( $url === '' || str_starts_with( $url, '#' ) ) {
            return false;
        }
        return $this->is_safe_public_href( $url );
    }

    /**
     * Reserve height before chameleon.js hydrates so the page does not jump.
     * data-height is only a data attribute; CSS min-height is what the theme sees.
     */
    private function placeholder_css( string $module, array $atts ): string {
        $header = isset( $atts['header'] ) && in_array( (string) $atts['header'], [ 'true', '1', 'yes', 'inline' ], true );
        $layout = isset( $atts['layout'] ) ? strtolower( (string) $atts['layout'] ) : '';
        // Promo tiles own `height` (per-tile height, from module-config). The root is sized by the tiles.
        if ( in_array( $module, Lesuto_Promo_Renderer::MODULES, true ) ) {
            return '';
        }
        $height_attr = isset( $atts['height'] ) ? trim( (string) $atts['height'] ) : '';
        $named = [
            'page'    => '220px',
            'compact' => '220px',
            'small'   => '40vh',
            'medium'  => '60vh',
            'large'   => '75vh',
            'full'    => '100vh',
        ];
        if ( $module === 'hero-banner' ) {
            $per_device = $this->hero_device_reserve_css( $atts, $named );
            if ( $per_device !== '' ) {
                return $per_device;
            }
        }
        $named_key = strtolower( $height_attr );
        if ( isset( $named[ $named_key ] ) ) {
            return 'min-height:' . $named[ $named_key ] . ';';
        }
        if ( $height_attr !== '' && class_exists( 'Lesuto_Settings' ) ) {
            $len = Lesuto_Settings::sanitize_css_length( $height_attr );
            if ( $len !== '' ) {
                return 'min-height:' . $len . ';';
            }
        }
        // Measured first-paint size (shared formula, same numbers the SDK skeleton uses).
        $reserved = Lesuto_Reserved_Size::placeholder_style( $module, $atts );
        if ( $reserved !== '' ) {
            $listing = in_array( $module, [ 'product-grid', 'product-slider' ], true );
            return $listing ? $reserved : $reserved . 'display:inline-flex;align-items:center;width:auto;vertical-align:middle;';
        }
        if ( $header || in_array( $module, [ 'account-menu', 'cart-trigger' ], true ) ) {
            return 'min-height:40px;display:inline-flex;align-items:center;width:auto;vertical-align:middle;';
        }
        if ( $module === 'search' && ( $layout === 'compact' || $layout === 'header' ) ) {
            return 'min-height:40px;display:inline-flex;align-items:center;width:auto;vertical-align:middle;';
        }
        $defaults = [
            'hero-banner'      => '260px',
            'promo-banner'     => '160px',
            // Static fallbacks. product-grid and the carousel/grid slider use Lesuto_Reserved_Size above.
            'product-slider'   => '120px',
            'product-grid'     => '400px',
            'collection-nav'   => '180px',
            'brand-slider'     => '140px',
            'brand-header'     => '80px',
            'announcement-bar' => '40px',
            'newsletter'       => '120px',
            'breadcrumbs'      => '32px',
            'search'           => '120px',
            'cart'             => '200px',
            'account'          => '200px',
            'product-page'     => '480px',
        ];
        if ( isset( $defaults[ $module ] ) ) {
            return 'min-height:' . $defaults[ $module ] . ';';
        }
        return '';
    }

    /**
     * Hero with height_tablet / height_mobile: inline min-height is the desktop value and
     * --chm-hero-reserve-tablet / -mobile carry the others, which chameleon-wp.css applies at
     * the SDK hero frame's bands (1024px, 767px), the same way --chm-reserve-h-* works for
     * listings. Tablet falls back to desktop, mobile to tablet. Empty when neither is authored.
     *
     * @param array<string, mixed>  $atts
     * @param array<string, string> $named
     */
    private function hero_device_reserve_css( array $atts, array $named ): string {
        $tablet_attr = trim( (string) ( $atts['height_tablet'] ?? '' ) );
        $mobile_attr = trim( (string) ( $atts['height_mobile'] ?? '' ) );
        if ( $tablet_attr === '' && $mobile_attr === '' ) {
            return '';
        }
        $length = static function ( string $raw ) use ( $named ): string {
            $key = strtolower( $raw );
            if ( isset( $named[ $key ] ) ) {
                return $named[ $key ];
            }
            return ( $raw !== '' && class_exists( 'Lesuto_Settings' ) ) ? Lesuto_Settings::sanitize_css_length( $raw ) : '';
        };
        $variant = strtolower( (string) ( $atts['variant'] ?? '' ) );
        $page    = in_array( $variant, [ 'page', 'compact' ], true );
        $desktop = $length( trim( (string) ( $atts['height'] ?? '' ) ) );
        if ( $desktop === '' ) {
            $desktop = $page ? $named['page'] : $named['medium'];
        }
        $tablet = $length( $tablet_attr );
        $tablet = $tablet !== '' ? $tablet : $desktop;
        $mobile = $length( $mobile_attr );
        $mobile = $mobile !== '' ? $mobile : $tablet;
        return 'min-height:' . $desktop . ';--chm-hero-reserve-tablet:' . $tablet . ';--chm-hero-reserve-mobile:' . $mobile . ';';
    }

    /**
     * JSON-ish values (hero slides) cannot live in quoted HTML attributes:
     * page builders decode &quot; to " on edit, then re-save and corrupt the tag.
     * Emit a base64 companion that survives Divi / Gutenberg code editors.
     */
    private function sdk_data_attr( string $data_key, string $val ): string {
        $jsonish_keys = [ 'slides', 'banners', 'demo-slides', 'slides-b64', 'items', 'items-b64' ];
        $is_jsonish = in_array( $data_key, $jsonish_keys, true );
        if ( ! $is_jsonish ) {
            return ' data-' . esc_attr( $data_key ) . '="' . esc_attr( $val ) . '"';
        }
        if ( $data_key === 'slides-b64' ) {
            return ' data-slides-b64="' . esc_attr( $val ) . '"';
        }
        if ( $data_key === 'items-b64' ) {
            return ' data-items-b64="' . esc_attr( $val ) . '"';
        }
        $decoded = html_entity_decode( $val, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return ' data-' . esc_attr( $data_key ) . '-b64="' . esc_attr( base64_encode( $decoded ) ) . '"';
    }

    /**
     * Resolve shortcode_atts by merging module-config defaults with any
     * shortcode-specific extra defaults and the caller-supplied attributes.
     */
    private function resolve_atts( string $shortcode, $atts, array $extra_defaults = [], array $host_fallbacks = [] ): array {
        $config          = Lesuto_Module_Config::instance();
        $config_defaults = $config->get_shortcode_atts( $shortcode );
        $defaults        = array_merge(
            [
                'contained'  => '',
                'full_bleed' => '',
                'max_width'  => '',
                'cols'       => '',
            ],
            $config_defaults,
            $extra_defaults
        );
        $user_atts       = $this->normalize_user_atts( $defaults, is_array( $atts ) ? $atts : [] );
        $user_atts       = $this->mark_authored_atts( $user_atts );
        $this->note_unknown_atts( $shortcode, $defaults, $user_atts );
        $resolved = $this->keep_unknown_atts( shortcode_atts( $defaults, $user_atts, $shortcode ), $user_atts );
        return $this->apply_host_fallbacks( $resolved, $host_fallbacks, $config->get_shortcode_saved_atts( $shortcode ) );
    }

    /**
     * Look values the plugin picks for modules it places itself (product page rows, collection and
     * brand route catalogs). They are the lowest layer: a value the merchant typed wins, then a
     * value saved in Command Center (the SDK applies it), and only then the plugin's fallback,
     * which is the one case where it reaches the SDK as a data-* attribute. Studio edits beat
     * data-* attributes in the SDK either way.
     *
     * @param array<string, mixed>  $resolved
     * @param array<string, string> $fallbacks
     * @param array<string, mixed>  $saved     Command Center values for the module.
     * @return array<string, mixed>
     */
    private function apply_host_fallbacks( array $resolved, array $fallbacks, array $saved ): array {
        foreach ( $fallbacks as $key => $value ) {
            if ( is_array( $this->authored_keys ) && isset( $this->authored_keys[ $key ] ) ) {
                continue;
            }
            if ( array_key_exists( $key, $saved ) ) {
                $resolved[ $key ] = $saved[ $key ];
                continue;
            }
            $resolved[ $key ] = $value;
            if ( is_array( $this->authored_keys ) ) {
                $this->authored_keys[ $key ] = true;
            }
        }
        return $resolved;
    }

    /**
     * Remember which keys the merchant typed. Divi sometimes strips `columns`;
     * `cols` is the same control.
     *
     * @param array<string, mixed> $user_atts
     * @return array<string, mixed>
     */
    private function mark_authored_atts( array $user_atts ): array {
        $out = [];
        foreach ( $user_atts as $key => $val ) {
            if ( is_int( $key ) ) {
                continue;
            }
            $out[ (string) $key ] = $val;
        }
        if ( isset( $out['cols'] ) && ( ! isset( $out['columns'] ) || $out['columns'] === '' ) ) {
            $out['columns'] = $out['cols'];
        }
        if ( isset( $out['columns'] ) && $out['columns'] !== '' && $out['columns'] !== null ) {
            $n = (int) $out['columns'];
            if ( $n < 1 || $n > 12 ) {
                unset( $out['columns'], $out['cols'] );
            } else {
                $out['columns'] = (string) $n;
            }
        }
        $keys = [];
        foreach ( $out as $k => $_val ) {
            $keys[ $k ] = true;
        }
        if ( isset( $keys['cols'] ) ) {
            $keys['columns'] = true;
        }
        $this->authored_keys = $keys;
        return $out;
    }

    /**
     * shortcode_atts drops keys not in the schema. Merchants still pass SDK Look
     * (width, card_preset, columns_mobile). Keep safe snake_case extras.
     *
     * @param array<string, mixed> $resolved
     * @param array<string, mixed> $user_atts
     * @return array<string, mixed>
     */
    private function keep_unknown_atts( array $resolved, array $user_atts ): array {
        foreach ( $user_atts as $key => $val ) {
            if ( is_int( $key ) ) {
                continue;
            }
            $k = (string) $key;
            if ( array_key_exists( $k, $resolved ) ) {
                continue;
            }
            if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $k ) ) {
                continue;
            }
            if ( is_string( $val ) && strlen( $val ) > 512 ) {
                continue;
            }
            $resolved[ $k ] = $val;
        }
        if ( ( ! isset( $resolved['limit'] ) || $resolved['limit'] === '' || $resolved['limit'] === null )
            && isset( $resolved['per_page'] ) && $resolved['per_page'] !== '' && $resolved['per_page'] !== null ) {
            $resolved['limit'] = $resolved['per_page'];
            if ( is_array( $this->authored_keys ) && isset( $this->authored_keys['per_page'] ) ) {
                $this->authored_keys['limit'] = true;
            }
        }
        return $resolved;
    }

    /**
     * WordPress lowercases shortcode keys, so galleryLayout becomes gallerylayout
     * and never matches gallery_layout. Map compact keys onto snake_case defaults.
     *
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $user_atts
     * @return array<string, mixed>
     */
    private function normalize_user_atts( array $defaults, array $user_atts ): array {
        $by_compact = [];
        foreach ( $defaults as $dk => $_dv ) {
            $by_compact[ $this->compact_attr_key( (string) $dk ) ] = (string) $dk;
        }
        $out = [];
        foreach ( $user_atts as $key => $val ) {
            if ( is_int( $key ) ) {
                $out[ $key ] = $val;
                continue;
            }
            $k = (string) $key;
            if ( array_key_exists( $k, $defaults ) ) {
                $out[ $k ] = $val;
                continue;
            }
            $compact = $this->compact_attr_key( $k );
            if ( isset( $by_compact[ $compact ] ) ) {
                $out[ $by_compact[ $compact ] ] = $val;
                continue;
            }
            $out[ $k ] = $val;
        }
        return $out;
    }

    private function compact_attr_key( string $key ): string {
        return strtolower( str_replace( [ '-', '_' ], '', $key ) );
    }

    /**
     * Aliases merchants type in shortcodes that are not always in module-config keys.
     *
     * @return array<string, string>
     */
    private function module_alias_defaults( string $module ): array {
        if ( $module === 'hero-banner' ) {
            return [
                'headline'         => '',
                'subheadline'      => '',
                'cta_text'         => '',
                'cta_link'         => '',
                'cta_url'          => '',
                'bg_image'         => '',
                'image'            => '',
                'overlay'          => '',
                'overlay_opacity'  => '',
                'logo'             => '',
                'background_position' => '',
                'image_opacity'    => '',
                'slides'           => '',
                'slides_b64'       => '',
            ];
        }
        if ( $module === 'promo-banner' ) {
            return [
                'headline' => '',
                'cta_text' => '',
                'cta_link' => '',
                'cta_url'  => '',
                'bg_image' => '',
                'ends_at'  => '',
            ];
        }
        if ( $module === 'promo-block' ) {
            return [
                'headline' => '',
                'text'     => '',
                'cta_text' => '',
                'cta_link' => '',
                'cta_url'  => '',
                'url'      => '',
                'padded'   => '',
            ];
        }
        if ( $module === 'promo-grid' ) {
            return [
                'items'          => '',
                'items_b64'      => '',
                'columns'        => 3,
                'columns_mobile' => 1,
                'columns_tablet' => '',
                'padded'         => '',
            ];
        }
        return [];
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $user_atts
     */
    private function note_unknown_atts( string $tag, array $defaults, array $user_atts ): void {
        $unknown = [];
        foreach ( $user_atts as $key => $val ) {
            if ( is_int( $key ) ) {
                continue;
            }
            if ( ! array_key_exists( $key, $defaults ) ) {
                $name = (string) $key;
                if ( ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/', $name ) ) {
                    continue;
                }
                $unknown[] = $name;
            }
        }
        if ( $unknown ) {
            $post_id = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
            $this->unknown_atts[] = [ $tag, $unknown, $post_id ];
            if ( function_exists( 'current_user_can' ) && current_user_can( 'edit_pages' ) ) {
                $stored   = get_transient( 'lesuto_unknown_shortcode_atts' );
                $stored   = is_array( $stored ) ? $stored : [];
                $stored[] = [ $tag, $unknown, $post_id ];
                set_transient( 'lesuto_unknown_shortcode_atts', array_slice( $stored, -20 ), 12 * HOUR_IN_SECONDS );
            }
        }
    }

    /**
     * Page-level layout issue (not an unknown attribute), shown to editors in the same
     * admin notice path as note_unknown_atts. Rows carry a 4th element, 'notice'.
     */
    private function note_page_issue( string $tag, string $message ): void {
        $post_id = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
        $row     = [ $tag, [ $message ], $post_id, 'notice' ];
        $this->unknown_atts[] = $row;
        if ( function_exists( 'current_user_can' ) && current_user_can( 'edit_pages' ) ) {
            $stored   = get_transient( 'lesuto_unknown_shortcode_atts' );
            $stored   = is_array( $stored ) ? $stored : [];
            $stored[] = $row;
            set_transient( 'lesuto_unknown_shortcode_atts', array_slice( $stored, -20 ), 12 * HOUR_IN_SECONDS );
        }
    }

    private function note_unknown_module_key( string $key ): void {
        $name = $key === '' ? '(empty)' : $key;
        if ( $name !== '(empty)' && ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/', $name ) ) {
            $name = '(invalid)';
        }
        $post_id = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
        $this->unknown_atts[] = [ 'lesuto_module', [ 'unknown key ' . $name ], $post_id ];
        if ( function_exists( 'current_user_can' ) && current_user_can( 'edit_pages' ) ) {
            $stored   = get_transient( 'lesuto_unknown_shortcode_atts' );
            $stored   = is_array( $stored ) ? $stored : [];
            $stored[] = [ 'lesuto_module', [ 'unknown key ' . $name ], $post_id ];
            set_transient( 'lesuto_unknown_shortcode_atts', array_slice( $stored, -20 ), 12 * HOUR_IN_SECONDS );
        }
    }

    public function unknown_atts_notice(): void {
        if ( ! current_user_can( 'edit_pages' ) ) {
            return;
        }
        $stored = get_transient( 'lesuto_unknown_shortcode_atts' );
        $rows   = is_array( $stored ) && $stored !== [] ? $stored : $this->unknown_atts;
        if ( $rows === [] ) {
            return;
        }
        $seen    = [];
        $groups  = [ 'unknown' => [], 'notice' => [] ];
        foreach ( $rows as $row ) {
            $tag     = (string) ( $row[0] ?? '' );
            $unknown = is_array( $row[1] ?? null ) ? $row[1] : [];
            $post_id = (int) ( $row[2] ?? 0 );
            $kind    = ( $row[3] ?? '' ) === 'notice' ? 'notice' : 'unknown';
            $key     = $kind . ':' . $tag . ':' . implode( ',', $unknown ) . ':' . $post_id;
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ]    = true;
            $groups[ $kind ][] = [ $tag, $unknown, $post_id ];
        }
        $headlines = [
            'unknown' => esc_html__( 'Lesuto shortcode attributes were ignored because they are not recognized:', 'lesuto-chameleon-commerce' ),
            'notice'  => esc_html__( 'Lesuto skipped a module because of a page layout conflict:', 'lesuto-chameleon-commerce' ),
        ];
        foreach ( $groups as $kind => $deduped ) {
            if ( $deduped === [] ) {
                continue;
            }
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo $headlines[ $kind ]; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
            echo '</p><ul>';
            foreach ( $deduped as $row ) {
                $where = '';
                if ( ! empty( $row[2] ) && function_exists( 'get_the_title' ) ) {
                    $title = get_the_title( (int) $row[2] );
                    if ( is_string( $title ) && $title !== '' ) {
                        $where = ' (' . $title . ')';
                    }
                }
                echo '<li><code>' . esc_html( $row[0] ) . '</code>' . esc_html( $where ) . ': ' . esc_html( implode( ', ', $row[1] ) ) . '</li>';
            }
            echo '</ul></div>';
        }
        delete_transient( 'lesuto_unknown_shortcode_atts' );
    }

    private function format_price( int $cents, string $currency ): string {
        $amount  = number_format( $cents / 100, 2 );
        $symbols = [ 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'CAD' => 'CA$', 'AUD' => 'A$' ];
        $symbol  = $symbols[ $currency ] ?? $currency . ' ';
        return $symbol . $amount;
    }

    // ──────────────────────────────────────────────────────────────
    // SDK-hydrated shortcodes
    // ──────────────────────────────────────────────────────────────

    public function render_products( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_products', $atts, [
            'collection'    => '',
            'per_page'      => get_option( 'lesuto_products_per_page', 12 ),
            'limit'         => '',
            'columns'       => 3,
            'columns_mobile' => '',
            'min_card_width' => '',
            'compact_actions_below' => '',
            'filter_layout' => 'horizontal',
            'show_filters'  => 'true',
            'product_type'  => '',
            'image_backdrop' => '',
            'image_position' => '',
        ] );
        return $this->sdk_container( 'product-grid', $atts );
    }

    public function render_product( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_product', $atts, [
            'slug'               => '',
            'show_trust_badges'  => 'true',
            'show_cross_sell'    => 'false',
            'gallery_layout'     => 'full-width',
            'buy_box_position'   => 'below',
            'gallery_aspect'     => 'auto',
            'cross_sell_layout'  => 'grid',
            'image_backdrop'     => 'blur',
            'image_position'     => 'center',
            'show_inline_specs'  => 'false',
            // Card image backdrop for the four recommendation rows under the product
            // (Similar items, Complete the look, Suggested for you, Recently viewed).
            'pdp_reco_image_backdrop' => '',
        ] );
        $reco_backdrop = sanitize_key( (string) ( $atts['pdp_reco_image_backdrop'] ?? '' ) );
        unset( $atts['pdp_reco_image_backdrop'] );
        if ( empty( $atts['slug'] ) ) {
            $url_slug = get_query_var( 'lesuto_product_slug', '' );
            if ( ! $url_slug ) {
                $url_slug = sanitize_text_field( wp_unslash( $_GET['product'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            }
            if ( ! $url_slug ) {
                $plan_id = sanitize_text_field( wp_unslash( $_GET['plan_id'] ?? $_GET['planId'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                if ( $plan_id ) {
                    // Unresolved plan numbers stay slug-less: the SDK reads ?plan_id= itself
                    // and shows a clean "not found" instead of treating the number as a slug.
                    $url_slug = Lesuto_API::find_slug_by_plan_id( $plan_id );
                }
            }
            if ( $url_slug && ! in_array( $url_slug, [ 'home-plan', 'product', 'marketplace' ], true ) ) {
                $atts['slug'] = $url_slug;
                // sdk_container only emits attributes the merchant typed. A slug resolved
                // from the URL must reach the SDK as data-slug too.
                if ( is_array( $this->authored_keys ) ) {
                    $this->authored_keys['slug'] = true;
                }
            }
        }

        $slug    = (string) ( $atts['slug'] ?? '' );
        $product = null;
        if ( $slug !== '' ) {
            $product = Lesuto_API::get_catalog_product( $slug );
            if ( is_array( $product ) ) {
                $GLOBALS['lesuto_current_product'] = $product;
            }
        }
        $html = $this->sdk_container( 'product-page', $atts );
        $extra = [ 'slug' => $slug ];
        $html .= '<div class="lcc-pdp-social">';
        $html .= $this->sdk_container( 'reviews', $this->resolve_atts( 'lesuto_reviews', array_merge( $extra, [
            'show_form' => 'true',
            'variant'   => 'compact',
            'limit'     => '6',
        ] ) ) );
        $html .= $this->sdk_container( 'product-qa', $this->resolve_atts( 'lesuto_product_qa', array_merge( $extra, [
            'title'     => 'Q&A',
            'page-size' => '6',
        ] ) ) );
        $html .= '</div>';
        $html .= '<div class="lcc-pdp-reco">';
        // Each row keeps its own identity (title, feed, layout). Look values are host fallbacks
        // (resolve_atts' 4th argument): a saved Command Center value wins over them, and
        // pdp_reco_image_backdrop typed on [lesuto_product] wins over both.
        $look  = [
            'limit'          => '8',
            'card_width'     => '160',
            'image_backdrop' => 'blur',
            'image_position' => 'center',
        ];
        $typed = $reco_backdrop !== '' ? [ 'image_backdrop' => $reco_backdrop ] : [];
        $html .= $this->sdk_container( 'product-slider', $this->resolve_atts( 'lesuto_also_bought', array_merge( $extra, [
            'title'          => 'Similar items',
            'source'         => 'similar',
            'feed'           => 'similar',
            'layout'         => 'slider',
        ], $typed ), [], $look ) );
        $html .= $this->sdk_container( 'product-slider', $this->resolve_atts( 'lesuto_complete_the_look', array_merge( $extra, [
            'title'          => 'Complete the look',
            'feed'           => 'complete-the-look',
            'layout'         => 'carousel',
        ], $typed ), [], $look ) );
        $html .= $this->sdk_container( 'product-slider', $this->resolve_atts( 'lesuto_for_you', array_merge( $extra, [
            'title'          => 'Suggested for you',
            'feed'           => 'for-you',
            'layout'         => 'carousel',
        ], $typed ), [], $look ) );
        $html .= $this->sdk_container( 'product-slider', $this->resolve_atts( 'lesuto_recently_viewed', array_merge( [
            'title'          => 'Recently viewed',
            'feed'           => 'recently-viewed',
        ], $typed ), [], $look ) );
        $html .= '</div>';
        return $html;
    }

    public function render_collections( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $slug = sanitize_title( (string) get_query_var( 'lesuto_collection_slug', '' ) );
        if ( $slug !== '' ) {
            return $this->render_collection_landing( $slug );
        }
        return $this->render_collections_index( is_array( $atts ) ? $atts : [] );
    }

    /**
     * Collections directory: SDK collection-nav (panel + grid). Merchant hosts
     * pass slugs/photos via shortcode attributes, not hardcoded furniture chrome.
     */
    private function render_collections_index( array $atts = [] ): string {
        $atts = $this->resolve_atts( 'lesuto_collections', $atts, [
            'layout'      => '',
            'kicker'      => __( 'Collections', 'lesuto-chameleon-commerce' ),
            'title'       => __( 'Shop collections', 'lesuto-chameleon-commerce' ),
            'text'        => '',
            'bg_image'    => '',
            'text_align'  => 'left',
            'limit'       => '48',
            'slugs'       => '',
            'labels'      => '',
            'parent_slug' => '',
            'sort'        => '',
            'source'      => '',
            'columns'     => '',
            'aspect'      => '',
            'gap'         => '',
            'caption'     => '',
        ] );
        $limit  = (string) ( $atts['limit'] ?? '48' );
        $layout = (string) ( $atts['layout'] ?? '' );
        $gap    = class_exists( 'Lesuto_Settings' )
            ? Lesuto_Settings::sanitize_css_length( (string) ( $atts['gap'] ?? '' ) )
            : '';
        if ( $layout === 'grid' ) {
            return $this->sdk_container( 'collection-nav', [
                'layout'      => 'grid',
                'limit'       => $limit,
                'slugs'       => (string) ( $atts['slugs'] ?? '' ),
                'labels'      => (string) ( $atts['labels'] ?? '' ),
                'parent_slug' => (string) ( $atts['parent_slug'] ?? '' ),
                'sort'        => (string) ( $atts['sort'] ?? '' ),
                'source'      => (string) ( $atts['source'] ?? '' ),
                'columns'     => (string) ( $atts['columns'] ?? '' ),
                'aspect'      => (string) ( $atts['aspect'] ?? '' ),
                'gap'         => $gap,
                'caption'     => (string) ( $atts['caption'] ?? '' ),
                'title'       => (string) ( $atts['title'] ?? '' ),
            ] );
        }
        if ( (string) ( $atts['bg_image'] ?? '' ) === '' ) {
            $atts['bg_image'] = (string) apply_filters( 'lesuto_collections_index_bg', '' );
        }
        if ( (string) ( $atts['text'] ?? '' ) === '' ) {
            $atts['text'] = (string) apply_filters( 'lesuto_collections_index_text', '' );
        }
        $slugs  = (string) ( $atts['slugs'] ?? '' );
        $labels = (string) ( $atts['labels'] ?? '' );
        $html   = '<div class="lcc-collections-index">';
        $html  .= $this->sdk_container( 'collection-nav', [
            'layout'     => 'panel',
            'text_align' => (string) ( $atts['text_align'] ?? 'left' ),
            'kicker'     => (string) ( $atts['kicker'] ?? '' ),
            'title'      => (string) ( $atts['title'] ?? '' ),
            'text'       => (string) ( $atts['text'] ?? '' ),
            'bg_image'   => (string) ( $atts['bg_image'] ?? '' ),
            'slugs'      => $slugs,
            'labels'     => $labels,
            'limit'      => $limit,
        ] );
        if ( $slugs === '' ) {
            $html .= $this->sdk_container( 'collection-nav', [
                'layout'      => 'grid',
                'limit'       => $limit,
                'parent_slug' => (string) ( $atts['parent_slug'] ?? '' ),
                'sort'        => (string) ( $atts['sort'] ?? '' ),
                'source'      => (string) ( $atts['source'] ?? '' ),
                'columns'     => (string) ( $atts['columns'] ?? '' ),
                'aspect'      => (string) ( $atts['aspect'] ?? '' ),
                'gap'         => $gap,
                'caption'     => (string) ( $atts['caption'] ?? '' ),
            ] );
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Collection page: SDK page banner + catalog search for that collection.
     */
    private function render_collection_landing( string $slug ): string {
        $collection = Lesuto_API::find_collection( $slug );
        $name       = is_array( $collection ) ? (string) ( $collection['name'] ?? '' ) : '';
        $desc       = is_array( $collection ) ? wp_strip_all_tags( (string) ( $collection['description'] ?? '' ) ) : '';
        $image      = is_array( $collection ) ? (string) ( $collection['featuredAsset']['preview'] ?? '' ) : '';
        $count      = is_array( $collection ) ? Lesuto_API::collection_product_count( $collection ) : null;
        if ( $name === '' ) {
            $name = ucwords( str_replace( '-', ' ', $slug ) );
        }
        if ( $image !== '' ) {
            // The hero is full width: hand the SDK the original, not the nav's preview.
            $source = Lesuto_API::collection_banner_source( $slug );
            if ( $source !== '' ) {
                $image = $source;
            }
        } else {
            $image = Lesuto_API::collection_hero_image( $slug );
        }

        $facet_ids = [];
        $map       = get_option( 'lesuto_collection_facet_ids', [] );
        if ( is_array( $map ) && ! empty( $map[ $slug ] ) ) {
            $facet_ids = array_map( 'strval', (array) $map[ $slug ] );
        }

        $children = ( is_array( $collection ) && is_array( $collection['children'] ?? null ) ) ? $collection['children'] : [];
        $child_slugs  = [];
        $child_labels = [];
        foreach ( $children as $child ) {
            if ( ! is_array( $child ) ) {
                continue;
            }
            $child_slug = sanitize_title( (string) ( $child['slug'] ?? '' ) );
            if ( $child_slug === '' ) {
                continue;
            }
            $child_count = Lesuto_API::collection_product_count( $child );
            if ( $child_count !== null && $child_count <= 0 ) {
                continue;
            }
            $child_slugs[]  = $child_slug;
            $child_labels[] = (string) ( $child['name'] ?? $child_slug );
        }

        $subtitle = $desc;
        if ( $count !== null && $count > 0 ) {
            $subtitle = trim( $subtitle . ' ' . sprintf(
                /* translators: %s: formatted product count */
                _n( '%s product', '%s products', $count, 'lesuto-chameleon-commerce' ),
                number_format_i18n( $count )
            ) );
        }
        $hero_atts = [
            'variant'    => 'page',
            'height'     => 'page',
            'kicker'     => __( 'Collection', 'lesuto-chameleon-commerce' ),
            'title'      => $name,
            'subtitle'   => $subtitle,
            'image'      => $image,
            'text_align' => 'left',
        ];
        if ( class_exists( 'Lesuto_Collection_Settings' ) ) {
            $hero_atts = Lesuto_Collection_Settings::hero_atts( $hero_atts );
        }
        $hero = $this->sdk_container( 'hero-banner', $hero_atts );

        $chips = '';
        if ( $child_slugs ) {
            $chips = $this->sdk_container( 'collection-nav', [
                'layout' => 'pills',
                'slugs'  => implode( ',', $child_slugs ),
                'labels' => implode( ',', $child_labels ),
                'limit'  => (string) count( $child_slugs ),
            ] );
        }

        $search_atts = [
            'layout'          => 'sidebar',
            'url_sync'        => 'true',
            'lock_scope'      => 'true',
            'catalog_action'  => 'inline',
            'collection'      => $slug,
            'facet_value_ids' => implode( ',', $facet_ids ),
        ];
        if ( in_array( $slug, Lesuto_API::product_type_codes(), true ) ) {
            $search_atts['product_type'] = $slug;
            unset( $search_atts['collection'] );
        }
        return $hero . $chips . $this->search_container( $search_atts, self::ROUTE_CATALOG_LOOK );
    }

    /**
     * Generic host: [lesuto_module key="search" product_type="home-plans"]
     */
    public function render_module( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = is_array( $atts ) ? $atts : [];
        $key  = isset( $atts['key'] ) ? sanitize_key( (string) $atts['key'] ) : '';
        if ( $key === '' && isset( $atts['module'] ) ) {
            $key = sanitize_key( (string) $atts['module'] );
        }
        unset( $atts['key'], $atts['module'] );
        if ( $key === 'hero' ) {
            $key = 'hero-banner';
        }
        $sdk = Lesuto_Module_Config::SDK_MODULES;
        if ( $key === '' || ! in_array( $key, $sdk, true ) ) {
            $this->note_unknown_module_key( $key );
            return '<!-- Lesuto Chameleon: unknown module key -->';
        }
        $defaults = array_merge(
            Lesuto_Module_Config::instance()->get_sdk_key_atts( $key ),
            $this->module_alias_defaults( $key )
        );
        $atts = $this->normalize_user_atts( $defaults, $atts );
        $atts = $this->mark_authored_atts( $atts );
        $this->note_unknown_atts( 'lesuto_module key=' . $key, $defaults, $atts );
        $atts = $this->keep_unknown_atts( shortcode_atts( $defaults, $atts ), $atts );
        if ( $key === 'hero-banner' ) {
            $atts = $this->normalize_hero_atts( $atts );
        }
        if ( $key === 'promo-banner' ) {
            $atts = $this->normalize_promo_atts( $atts );
        }
        return $this->sdk_container( $key, $atts );
    }

    public function render_cart( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_cart', $atts, [
            'display_mode' => 'page',
            'host_chrome'  => '',
        ] );
        return $this->sdk_container( 'cart', $atts );
    }

    public function render_cart_trigger( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_cart_trigger', $atts, [
            'host_chrome' => '',
            'header'      => '',
            'icon_size'   => '',
            'show_label'  => '',
        ] );
        return $this->sdk_container( 'cart-trigger', $atts );
    }

    public function render_header_actions( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts       = is_array( $atts ) ? $atts : [];
        $icon       = isset( $atts['icon_size'] ) ? (string) $atts['icon_size'] : '20';
        $show_label = isset( $atts['show_label'] ) ? (string) $atts['show_label'] : 'false';
        return '<div class="lcc-header-actions">'
            . $this->render_search( [
                'layout'    => 'compact',
                'header'    => 'true',
                'icon_size' => $icon,
            ] )
            . $this->render_account_menu( [
                'header'     => 'true',
                'icon_size'  => $icon,
                'show_label' => $show_label,
            ] )
            . $this->render_cart_trigger( [
                'header'     => 'true',
                'icon_size'  => $icon,
                'show_label' => $show_label,
            ] )
            . '</div>';
    }

    public function render_login( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_login', $atts, [ 'redirect' => '' ] );
        return $this->sdk_container( 'login', $atts );
    }

    public function render_logout( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_login', is_array( $atts ) ? $atts : [], [ 'redirect' => '' ] );
        $atts['intent'] = 'logout';
        return $this->sdk_container( 'login', $atts );
    }

    public function render_track_order( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = is_array( $atts ) ? $atts : [];
        $show_title = in_array( strtolower( (string) ( $atts['show_title'] ?? '' ) ), [ '1', 'true', 'yes', 'on' ], true );
        $code  = '';
        $email = '';
        $error = '';
        $order = null;
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) === 'POST' ) {
            $nonce = isset( $_POST['lesuto_track_order_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lesuto_track_order_nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $nonce, 'lesuto_track_order' ) ) {
                $error = __( 'Please try again.', 'lesuto-chameleon-commerce' );
            }
            $code  = sanitize_text_field( wp_unslash( $_POST['order_code'] ?? '' ) );
            $email = sanitize_email( wp_unslash( $_POST['order_email'] ?? '' ) );
            if ( $error === '' && ( $code === '' || $email === '' ) ) {
                $error = __( 'Enter your order number and email.', 'lesuto-chameleon-commerce' );
            } elseif ( $error === '' ) {
                $order = Lesuto_API::lookup_guest_order( $code, $email );
                if ( ! $order ) {
                    $error = __( 'No order found matching that order number and email combination.', 'lesuto-chameleon-commerce' );
                }
            }
        } else {
            $code = sanitize_text_field( wp_unslash( $_GET['code'] ?? $_GET['lesuto_order_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        ob_start();
        ?>
        <div class="lcc-track-order">
            <?php if ( $show_title ) : ?>
                <p class="lcc-track-order-title"><?php esc_html_e( 'Track your order', 'lesuto-chameleon-commerce' ); ?></p>
            <?php endif; ?>
            <p class="lcc-track-order-subtitle"><?php esc_html_e( 'Enter the order number from your confirmation email.', 'lesuto-chameleon-commerce' ); ?></p>
            <?php if ( $error ) : ?>
                <div class="lcc-form-alert" role="alert"><?php echo esc_html( $error ); ?></div>
            <?php endif; ?>
            <form method="post" class="lcc-track-order-form">
                <?php wp_nonce_field( 'lesuto_track_order', 'lesuto_track_order_nonce' ); ?>
                <div class="lcc-track-order-field">
                    <label for="lcc-order-code"><?php esc_html_e( 'Order number', 'lesuto-chameleon-commerce' ); ?></label>
                    <input id="lcc-order-code" class="lcc-track-order-input" type="text" name="order_code" value="<?php echo esc_attr( $code ); ?>" required autocomplete="off" />
                </div>
                <div class="lcc-track-order-field">
                    <label for="lcc-order-email"><?php esc_html_e( 'Email', 'lesuto-chameleon-commerce' ); ?></label>
                    <input id="lcc-order-email" class="lcc-track-order-input" type="email" name="order_email" value="<?php echo esc_attr( $email ); ?>" required autocomplete="email" />
                </div>
                <button type="submit" class="lcc-btn lcc-btn-primary lcc-btn-full"><?php esc_html_e( 'Look up order', 'lesuto-chameleon-commerce' ); ?></button>
            </form>
        </div>
        <?php
        $form = (string) ob_get_clean();
        if ( is_array( $order ) ) {
            $code_for_view = (string) ( $order['code'] ?? $code );
            set_query_var( 'lesuto_order_code', $code_for_view );
            return $form . $this->render_order_confirmation( [ 'status_view' => '1' ] );
        }
        return $form;
    }

    public function render_register( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_register', $atts, [ 'redirect' => '' ] );
        return $this->sdk_container( 'register', $atts );
    }

    public function render_account( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_account', $atts );
        return $this->sdk_container( 'account', $atts );
    }

    public function render_account_menu( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_account_menu', $atts, [
            'host_chrome'      => '',
            'header'           => '',
            'icon_size'        => '',
            'show_label'       => '',
            'logged_out_label' => '',
            'login_href'       => class_exists( 'Lesuto_Chameleon_Commerce' )
                ? Lesuto_Chameleon_Commerce::commerce_page_path( 'login', '/sign-in' )
                : '/sign-in',
            'account_href'     => class_exists( 'Lesuto_Chameleon_Commerce' )
                ? Lesuto_Chameleon_Commerce::commerce_page_path( 'account', '/account' )
                : '/account',
        ] );
        if ( class_exists( 'Lesuto_Builders' ) && Lesuto_Builders::is_editing_or_preview() ) {
            $atts['show_label']       = 'false';
            $atts['logged_out_label'] = 'Account';
        }
        return $this->sdk_container( 'account-menu', $atts );
    }

    public function render_checkout( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_checkout', $atts );
        return $this->sdk_container( 'checkout', $atts );
    }

    public function render_search( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        return $this->search_container( is_array( $atts ) ? $atts : [] );
    }

    /**
     * @param array<string, mixed>  $atts      Typed (or route-fixed) attributes.
     * @param array<string, string> $fallbacks Host look fallbacks (see apply_host_fallbacks()).
     */
    private function search_container( array $atts, array $fallbacks = [] ): string {
        $atts = $this->resolve_atts( 'lesuto_search', $atts, [
            'per_page'        => get_option( 'lesuto_products_per_page', 12 ),
            'limit'           => '',
            'width'           => '',
            'columns'         => 3,
            'columns_mobile'  => '',
            'min_card_width'  => '',
            'compact_actions_below' => '',
            'product_type'    => '',
            'collection'      => '',
            'variant'         => '',
            'layout'          => '',
            'header'          => '',
            'icon_size'       => '',
            'catalog_action'  => '',
            'results_url'     => '',
            'initial_term'    => '',
            'lock_scope'      => '',
            'include_child_types' => '',
            'placeholder'     => '',
            'image_backdrop'  => '',
            'image_position'  => '',
            'facet_value_ids' => '',
            'url_sync'        => '',
            'url_base_path'   => '',
        ], $fallbacks );
        return $this->sdk_container( 'search', $atts );
    }

    public function render_wishlist( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_wishlist', $atts );
        return $this->sdk_container( 'favorites', $atts );
    }

    public function render_forgot_password( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_forgot_password', $atts );
        return $this->sdk_container( 'forgot-password', $atts );
    }

    public function render_reset_password( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_reset_password', $atts );
        return $this->sdk_container( 'reset-password', $atts );
    }

    public function render_verify_email( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_verify_email', $atts );
        return $this->sdk_container( 'verify-email', $atts );
    }

    public function render_country_selector( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_country_selector', $atts );
        return $this->sdk_container( 'country-selector', $atts );
    }

    public function render_booking( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_booking', $atts );
        return $this->sdk_container( 'booking', $atts );
    }

    public function render_follow_store( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_follow_store', $atts );
        return $this->sdk_container( 'follow-store', $atts );
    }

    public function render_faq( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_faq', $atts, [
            'show_platform'     => 'true',
            'show_platform_faq' => '',
            'faqs'              => '',
            'sections'          => '',
            'layout'            => 'tabbed',
            'fetch_kb'          => 'true',
            'kb_limit'          => '120',
            'ask_ai'            => 'true',
        ] );
        if ( $atts['show_platform_faq'] !== '' ) {
            $atts['show_platform'] = $atts['show_platform_faq'];
        }
        unset( $atts['show_platform_faq'] );
        return $this->sdk_container( 'faq', $atts );
    }

    /**
     * Shop-by-room / aisle shortcodes mount SDK collection-nav. Merchants pass
     * slugs, labels, and photos. The plugin does not ship furniture stock photos.
     */
    public function render_shop_by_room( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_shop_by_room', $atts, [
            'layout'     => 'panel',
            'text_align' => 'left',
            'kicker'     => __( 'Shop by room', 'lesuto-chameleon-commerce' ),
            'title'      => __( 'Shop by room', 'lesuto-chameleon-commerce' ),
        ] );
        return $this->sdk_container( 'collection-nav', $atts );
    }

    public function render_furniture_aisle( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_furniture_aisle', $atts, [
            'layout'      => 'panel',
            'text_align'  => 'left',
            'kicker'      => __( 'Shop the catalog', 'lesuto-chameleon-commerce' ),
            'title'       => __( 'Shop by category', 'lesuto-chameleon-commerce' ),
            'parent_slug' => '',
        ] );
        return $this->sdk_container( 'collection-nav', $atts );
    }

    public function render_brand_slider( $atts ): string {
        // title/collection/facet/speed/entity_source/display/layout/etc. are
        // already derived from module-config.json's current brand-slider
        // schema. style/source/brands are pre-overhaul attribute names no
        // longer present in that schema — kept here as an explicit
        // passthrough so existing published shortcodes like
        // [lesuto_brand_slider style="grayscale" source="auto"] keep
        // rendering (the SDK module dual-reads them into the new
        // entitySource/layout/display fields). Never drop these without a
        // deprecation window; WordPress's shortcode_atts() silently strips
        // any attribute not declared here.
        $atts = $this->resolve_atts( 'lesuto_brand_slider', $atts, [
            'style'          => '',
            'source'         => '',
            'brands'         => '',
            'link_behavior'  => 'brand-page',
            'logo_height'    => '36',
            'card_width'     => '140',
        ] );
        return $this->sdk_container( 'brand-slider', $atts );
    }

    public function render_brand_header( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_brand_header', $atts, [
            'slug' => sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) ),
        ] );
        return $this->sdk_container( 'brand-header', $atts );
    }

    public function render_reviews( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_reviews', $atts, [
            'slug'  => '',
            'limit' => 10,
        ] );
        if ( empty( $atts['slug'] ) ) {
            $atts['slug'] = sanitize_text_field( wp_unslash( $_GET['product'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        return $this->sdk_container( 'reviews', $atts );
    }

    /**
     * The store blog route (Lesuto_Blog_Route): on /<blog page>/<slug>/ the feed renders that
     * article, and every feed links its cards under the blog page this plugin serves. Values the
     * merchant typed on the shortcode win. sdk_container only emits typed attributes, so the
     * route's values are marked as typed.
     *
     * @param array<string, mixed> $atts
     * @return array<string, mixed>
     */
    private function blog_route_atts( array $atts ): array {
        if ( ! class_exists( 'Lesuto_Blog_Route' ) ) {
            return $atts;
        }
        $typed = is_array( $this->authored_keys ) ? $this->authored_keys : null;
        $route = [
            'slug'     => Lesuto_Blog_Route::current_slug(),
            'blog_url' => Lesuto_Blog_Route::feed_path(),
        ];
        foreach ( $route as $key => $value ) {
            if ( $value === '' || ( $typed !== null && isset( $typed[ $key ] ) ) ) {
                continue;
            }
            $atts[ $key ] = $value;
            if ( is_array( $this->authored_keys ) ) {
                $this->authored_keys[ $key ] = true;
            }
        }
        return $atts;
    }

    public function render_blog( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_blog', $atts, [
            'limit' => 6,
            'tag'   => '',
        ] );
        $atts = $this->blog_route_atts( $atts );
        return $this->sdk_container( 'blog-feed', $atts )
            . '<p class="lcc-blog-fallback">No articles yet. Publish from Lesuto Social Studio, and they will appear here.</p>';
    }

    public function render_hero_banner( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_hero_banner', $atts, $this->module_alias_defaults( 'hero-banner' ) );
        $atts = $this->normalize_hero_atts( $atts );
        return $this->sdk_container( 'hero-banner', $atts );
    }

    /**
     * Headline the SDK shows first: a slideshow's first slide (slides / slides_b64, the
     * same sources and JSON / entity / base64 forms as parseHeroSlideSource in
     * shared/contracts/hero-slides.ts, where a slide without a headline is skipped),
     * otherwise the single-hero title / headline.
     *
     * @param array<string, mixed> $atts
     */
    private function hero_ssr_headline( array $atts ): string {
        foreach ( [ 'slides', 'slides_b64' ] as $key ) {
            $raw = isset( $atts[ $key ] ) && is_string( $atts[ $key ] ) ? trim( $atts[ $key ] ) : '';
            if ( $raw === '' || strlen( $raw ) > 262144 ) {
                continue;
            }
            foreach ( $this->hero_slide_candidates( $raw ) as $slides ) {
                foreach ( $slides as $slide ) {
                    if ( ! is_array( $slide ) ) {
                        continue;
                    }
                    foreach ( [ 'headline', 'title' ] as $field ) {
                        $text = isset( $slide[ $field ] ) && is_string( $slide[ $field ] ) ? trim( $slide[ $field ] ) : '';
                        if ( $text !== '' ) {
                            return $text;
                        }
                    }
                }
            }
        }
        foreach ( [ 'title', 'headline' ] as $key ) {
            $text = isset( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
            if ( $text !== '' ) {
                return $text;
            }
        }
        return '';
    }

    /**
     * Slide arrays decoded from one attribute: plain JSON, HTML-entity JSON, base64 JSON.
     *
     * @return array<int, array<int, mixed>>
     */
    private function hero_slide_candidates( string $raw ): array {
        $texts   = [ $raw, html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ];
        $compact = (string) preg_replace( '/\s+/', '', $raw );
        if ( strlen( $compact ) >= 8 && preg_match( '/^[A-Za-z0-9+\/]+={0,2}$/D', $compact ) ) {
            $bin = base64_decode( $compact, true );
            if ( is_string( $bin ) && $bin !== '' ) {
                $texts[] = $bin;
                $texts[] = html_entity_decode( $bin, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            }
        }
        foreach ( $texts as $text ) {
            $decoded = json_decode( $text, true );
            if ( is_array( $decoded ) && array_keys( $decoded ) === range( 0, count( $decoded ) - 1 ) ) {
                return [ $decoded ];
            }
        }
        return [];
    }

    /**
     * Tag for the server-rendered hero headline (heading_level: h1 default, h2, p or none).
     * Product and collection routes print their own H1, so the hero uses p there. Only the
     * first H1 hero of the visible page keeps h1: a theme's per-device copies of one hero
     * (only one of them displayed) must not add an H1 each to the raw HTML. The SDK then
     * gives the H1 to whichever copy is displayed (hero-heading.ts). "Visible page" is the
     * main query loop's the_content plus templates outside the_content; other the_content
     * passes are counted on their own (begin_content_pass).
     *
     * @param array<string, mixed> $atts
     */
    private function hero_ssr_heading_tag( array $atts ): string {
        $level = strtolower( trim( (string) ( $atts['heading_level'] ?? '' ) ) );
        if ( in_array( $level, [ 'p', 'none', 'paragraph' ], true ) ) {
            return 'p';
        }
        if ( $level === 'h2' ) {
            return 'h2';
        }
        if ( get_query_var( 'lesuto_product_slug' ) || get_query_var( 'lesuto_collection_slug' ) ) {
            return 'p';
        }
        // Side passes (an OG / share plugin, AMP or an excerpt builder running the_content
        // before the page) keep their own first-hero rule and never use up the page H1.
        if ( self::$content_depth > 0 && ! self::$content_pass_visible ) {
            if ( self::$hero_h1_in_side_pass ) {
                return 'p';
            }
            self::$hero_h1_in_side_pass = true;
            return 'h1';
        }
        if ( self::$hero_h1_visible ) {
            return 'p';
        }
        self::$hero_h1_visible = true;
        return 'h1';
    }

    /**
     * the_content priority 1: start a pass. Only the main query's loop is the visible page;
     * every other pass gets a fresh side-pass counter.
     *
     * @param mixed $content
     * @return mixed
     */
    public function begin_content_pass( $content ) {
        if ( self::$content_depth === 0 ) {
            self::$content_pass_visible = function_exists( 'in_the_loop' ) && function_exists( 'is_main_query' )
                && in_the_loop() && is_main_query();
            self::$hero_h1_in_side_pass = false;
        }
        self::$content_depth++;
        return $content;
    }

    /**
     * the_content last priority: end the pass begun in begin_content_pass.
     *
     * @param mixed $content
     * @return mixed
     */
    public function end_content_pass( $content ) {
        if ( self::$content_depth > 0 ) {
            self::$content_depth--;
        }
        if ( self::$content_depth === 0 ) {
            self::$content_pass_visible = false;
        }
        return $content;
    }

    /**
     * Emit SDK field names (title, ctaUrl, image) plus WordPress aliases.
     *
     * @param array<string, mixed> $atts
     * @return array<string, mixed>
     */
    private function normalize_hero_atts( array $atts ): array {
        if ( empty( $atts['title'] ) && ! empty( $atts['headline'] ) ) {
            $atts['title'] = $atts['headline'];
        }
        if ( empty( $atts['headline'] ) && ! empty( $atts['title'] ) ) {
            $atts['headline'] = $atts['title'];
        }
        if ( empty( $atts['subtitle'] ) && ! empty( $atts['subheadline'] ) ) {
            $atts['subtitle'] = $atts['subheadline'];
        }
        if ( empty( $atts['ctaText'] ) && ! empty( $atts['cta_text'] ) ) {
            $atts['ctaText'] = $atts['cta_text'];
        }
        if ( empty( $atts['ctaUrl'] ) ) {
            if ( ! empty( $atts['cta_url'] ) ) {
                $atts['ctaUrl'] = $atts['cta_url'];
            } elseif ( ! empty( $atts['cta_link'] ) ) {
                $atts['ctaUrl'] = $atts['cta_link'];
            }
        }
        if ( empty( $atts['image'] ) && ! empty( $atts['bg_image'] ) ) {
            $atts['image'] = $atts['bg_image'];
        }
        return $atts;
    }

    public function render_newsletter( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_newsletter', $atts, [
            'headline'   => '',
            'heading'    => '',
            'text'       => '',
            'subheading' => '',
            'btn_text'   => __( 'Subscribe', 'lesuto-chameleon-commerce' ),
            'buttonText' => '',
        ] );
        if ( ! empty( $atts['heading'] ) )    { $atts['headline'] = $atts['heading']; }
        if ( ! empty( $atts['subheading'] ) ) { $atts['text']     = $atts['subheading']; }
        if ( ! empty( $atts['buttonText'] ) ) { $atts['btn_text'] = $atts['buttonText']; }
        unset( $atts['heading'], $atts['subheading'], $atts['buttonText'] );
        return $this->sdk_container( 'newsletter', $atts );
    }

    public function render_breadcrumbs( $atts ): string {
        // Product-page already draws Home / collection / product. A second
        // [lesuto_breadcrumbs] on the same request (common on /product/{slug})
        // stacks two trails.
        if ( $this->is_product_detail_request() ) {
            return '';
        }
        $atts = $this->resolve_atts( 'lesuto_breadcrumbs', $atts, [
            'items' => '',
            'home'  => __( 'Home', 'lesuto-chameleon-commerce' ),
        ] );
        return $this->sdk_container( 'breadcrumbs', $atts );
    }

    /**
     * True on a single-product view (pretty /product/{slug}, ?product=, or plan_id).
     */
    private function is_product_detail_request(): bool {
        $slug = sanitize_title( (string) get_query_var( 'lesuto_product_slug', '' ) );
        if ( $slug !== '' && ! in_array( $slug, [ 'home-plan', 'product', 'marketplace' ], true ) ) {
            return true;
        }
        $query_slug = sanitize_text_field( wp_unslash( $_GET['product'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $query_slug !== '' && ! in_array( $query_slug, [ 'home-plan', 'product', 'marketplace' ], true ) ) {
            return true;
        }
        $plan_id = sanitize_text_field( wp_unslash( $_GET['plan_id'] ?? $_GET['planId'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $plan_id !== '';
    }

    public function render_product_slider( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_product_slider', $atts, [
            'feed'            => 'trending',
            'collection'      => '',
            'limit'           => 8,
            'title'           => '',
            'product_type'    => '',
            'image_backdrop'     => 'blur',
            'image_position'     => 'center',
            'autoplay'           => 'false',
            'autoplay_interval'  => '4000',
            'show_dots'          => 'false',
            'compact_actions_below' => '',
        ] );
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_trust_badges( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_trust_badges', $atts, [
            'badges' => '',
        ] );
        return $this->sdk_container( 'trust-badges', $atts );
    }

    public function render_announcement_bar( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_announcement_bar', $atts, [
            'text'        => '',
            'link'        => '',
            'link_text'   => __( 'Shop Now', 'lesuto-chameleon-commerce' ),
            'bg_color'    => '',
            'text_color'  => '',
            'dismissible' => 'true',
        ] );
        return $this->sdk_container( 'announcement-bar', $atts );
    }

    public function render_recently_viewed( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_recently_viewed', $atts, [
            'image_backdrop' => 'blur',
            'image_position' => 'center',
            'feed'           => 'recently-viewed',
        ] );
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_promo_banner( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_promo_banner', $atts, array_merge(
            $this->module_alias_defaults( 'promo-banner' ),
            [
                'collection'      => '',
                'overlay_opacity' => '0.32',
            ]
        ) );
        $atts = $this->normalize_promo_atts( $atts );
        return $this->sdk_container( 'promo-banner', $atts );
    }

    public function render_promo_block( $atts, $content = null ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_promo_block', $atts, [
            'title'    => '',
            'subtitle' => '',
            'image'    => '',
            'href'     => '',
            'cta'      => '',
        ] );
        if ( (string) ( $atts['title'] ?? '' ) === '' && (string) ( $atts['headline'] ?? '' ) !== '' ) {
            $atts['title'] = $atts['headline'];
        }
        if ( (string) ( $atts['href'] ?? '' ) === '' ) {
            $atts['href'] = (string) ( $atts['cta_link'] ?? $atts['cta_url'] ?? $atts['url'] ?? '' );
        }
        if ( (string) ( $atts['cta'] ?? '' ) === '' && (string) ( $atts['cta_text'] ?? '' ) !== '' ) {
            $atts['cta'] = $atts['cta_text'];
        }
        return $this->sdk_container( 'promo-block', $atts );
    }

    public function render_promo_grid( $atts, $content = null ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_promo_grid', $atts, $this->module_alias_defaults( 'promo-grid' ) );
        $children = Lesuto_Promo_Renderer::child_tiles( is_string( $content ) ? $content : null );
        if ( $children && (string) ( $atts['items'] ?? '' ) === '' && (string) ( $atts['items_b64'] ?? '' ) === '' ) {
            $atts['items'] = (string) wp_json_encode( $children );
            if ( is_array( $this->authored_keys ) ) {
                $this->authored_keys['items'] = true;
            }
        }
        return $this->sdk_container( 'promo-grid', $atts );
    }

    /**
     * @param array<string, mixed> $atts
     * @return array<string, mixed>
     */
    private function normalize_promo_atts( array $atts ): array {
        if ( empty( $atts['text'] ) && ! empty( $atts['headline'] ) ) {
            $atts['text'] = $atts['headline'];
        }
        if ( empty( $atts['cta'] ) && ! empty( $atts['cta_text'] ) ) {
            $atts['cta'] = $atts['cta_text'];
        }
        if ( empty( $atts['ctaLink'] ) ) {
            if ( ! empty( $atts['cta_link'] ) ) {
                $atts['ctaLink'] = $atts['cta_link'];
            } elseif ( ! empty( $atts['cta_url'] ) ) {
                $atts['ctaLink'] = $atts['cta_url'];
            } elseif ( ! empty( $atts['ctaUrl'] ) ) {
                $atts['ctaLink'] = $atts['ctaUrl'];
            }
        }
        if ( empty( $atts['countdown'] ) && ! empty( $atts['ends_at'] ) ) {
            $atts['countdown'] = $atts['ends_at'];
        }
        if ( empty( $atts['bgImage'] ) && ! empty( $atts['bg_image'] ) ) {
            $atts['bgImage'] = $atts['bg_image'];
        }
        if ( (string) ( $atts['bg_image'] ?? '' ) === '' && (string) ( $atts['bgImage'] ?? '' ) === '' && (string) ( $atts['collection'] ?? '' ) !== '' ) {
            $atts['bg_image'] = Lesuto_API::collection_hero_image( (string) $atts['collection'] );
            $atts['bgImage']  = $atts['bg_image'];
        }
        return $atts;
    }

    public function render_video_player( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_video_player', $atts, [
            'url'      => '',
            'src'      => '',
            'title'    => '',
            'autoplay' => 'false',
            'width'    => '100%',
            'height'   => '400',
        ] );
        if ( empty( $atts['url'] ) && ! empty( $atts['src'] ) ) {
            $atts['url'] = $atts['src'];
        }
        unset( $atts['src'] );
        return $this->sdk_container( 'video-player', $atts );
    }

    public function render_collection_nav( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_collection_nav', $atts, [
            'layout'  => 'grid',
            'columns' => 4,
            'limit'   => 12,
        ] );
        return $this->sdk_container( 'collection-nav', $atts );
    }

    public function render_link_nav( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_link_nav', $atts, [
            'title' => '',
            'links' => '',
        ] );
        return $this->sdk_container( 'link-nav', $atts );
    }

    public function render_cross_sell( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_cross_sell', $atts, [
            'slug'  => '',
            'limit' => 6,
            'title' => __( 'You May Also Like', 'lesuto-chameleon-commerce' ),
            'feed'  => 'recommended',
        ] );
        if ( empty( $atts['slug'] ) ) {
            $atts['slug'] = sanitize_text_field( wp_unslash( $_GET['product'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_back_to_top( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_back_to_top', $atts );
        return $this->sdk_container( 'back-to-top', $atts );
    }

    public function render_notification_toast( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_notification_toast', $atts );
        return $this->sdk_container( 'notification-toast', $atts );
    }

    public function render_live_stats( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_live_stats', $atts );
        return $this->sdk_container( 'live-stats', $atts );
    }

    public function render_gift_card( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_gift_card', $atts );
        return $this->sdk_container( 'gift-card', $atts );
    }

    public function render_shipping_calc( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_shipping_calc', $atts );
        return $this->sdk_container( 'shipping-calc', $atts );
    }

    public function render_size_guide( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_size_guide', $atts );
        return $this->sdk_container( 'size-guide', $atts );
    }

    public function render_quick_view( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_quick_view', $atts );
        return $this->sdk_container( 'quick-view', $atts );
    }

    public function render_compare( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_compare', $atts );
        return $this->sdk_container( 'compare', $atts );
    }

    public function render_lookbook( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_lookbook', $atts, [
            'images' => '',
            'title'  => '',
        ] );
        return $this->sdk_container( 'lookbook', $atts );
    }

    public function render_mega_menu( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_mega_menu', $atts, [
            'columns' => 4,
            'limit'   => 16,
        ] );
        return $this->sdk_container( 'mega-menu', $atts );
    }

    public function render_image_gallery( $atts ): string {
        $atts = $this->resolve_atts( 'lesuto_image_gallery', $atts, [
            'images'  => '',
            'columns' => 3,
        ] );
        return $this->sdk_container( 'image-gallery', $atts );
    }

    public function render_currency_selector( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_currency_selector', $atts, [
            'host_chrome' => '',
            'currencies'       => '',
            'default_currency' => '',
        ] );
        return $this->sdk_container( 'currency-selector', $atts );
    }

    public function render_also_bought( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_also_bought', $atts, [
            'feed' => 'also-bought',
        ] );
        if ( ! empty( $atts['source'] ) ) {
            $atts['feed'] = $atts['source'];
        }
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_trending( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_trending', $atts, [
            'image_backdrop' => 'blur',
            'image_position' => 'center',
            'feed'           => 'trending',
            'variant'        => 'grid',
            'layout'         => 'grid',
        ] );
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_wishlist_boards( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_wishlist_boards', $atts, [
            'board_scope' => 'global',
        ] );
        return $this->sdk_container( 'wishlist-boards', $atts );
    }

    public function render_livestream_player( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_livestream_player', $atts );
        return $this->sdk_container( 'livestream-player', $atts );
    }

    public function render_livestream_schedule( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_livestream_schedule', $atts, [
            'title' => 'Live schedule',
            'intro' => 'Watch shopping sessions as they happen. Upcoming lists the date and time with a reminder. The player below opens the current show.',
        ] );
        return $this->sdk_container( 'livestream-schedule', $atts );
    }

    public function render_hub_app_cta( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_hub_app_cta', $atts, [
            'variant'  => 'badge',
            'headline' => 'Get Lesuto Hub',
        ] );
        return $this->sdk_container( 'hub-app-cta', $atts );
    }

    public function render_sell_on_lesuto_cta( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_sell_on_lesuto_cta', $atts, [
            'variant' => 'banner',
        ] );
        return $this->sdk_container( 'sell-on-lesuto-cta', $atts );
    }

    public function render_reels( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_reels', $atts );
        return $this->sdk_container( 'reels', $atts );
    }

    public function render_store_feed( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_store_feed', $atts );
        return $this->sdk_container( 'store-feed', $atts );
    }

    public function render_loyalty_program( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_loyalty_program', $atts );
        return $this->sdk_container( 'loyalty-program', $atts );
    }

    public function render_membership_badge( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_membership_badge', $atts );
        return $this->sdk_container( 'membership-badge', $atts );
    }

    public function render_membership_cta( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_membership_cta', $atts );
        return $this->sdk_container( 'membership-cta', $atts );
    }

    public function render_store_locator( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_store_locator', $atts );
        return $this->sdk_container( 'store-locator', $atts );
    }

    public function render_age_verification( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_age_verification', $atts );
        return $this->sdk_container( 'age-verification', $atts );
    }

    public function render_subscriptions( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_subscriptions', $atts );
        return $this->sdk_container( 'subscriptions', $atts );
    }

    public function render_theme_demo( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        return $this->sdk_container( 'theme-demo', is_array( $atts ) ? $atts : [] );
    }

    public function render_for_you( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_for_you', $atts, [
            'layout'          => 'carousel',
            'image_backdrop'  => 'blur',
            'image_position'  => 'center',
            'feed'            => 'for-you',
        ] );
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_complete_the_look( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_complete_the_look', $atts, [
            'feed' => 'complete-the-look',
        ] );
        return $this->sdk_container( 'product-slider', $atts );
    }

    public function render_support_form( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_support_form', $atts, [
            'require_login' => '',
        ] );
        return $this->sdk_container( 'support-form', $atts );
    }

    public function render_shopping_assistant( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_shopping_assistant', $atts );
        return $this->sdk_container( 'shopping-assistant', $atts );
    }

    public function render_support_chat( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_support_chat', $atts );
        return $this->sdk_container( 'support-chat', $atts );
    }

    public function render_ar_preview( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        return $this->sdk_container( 'ar-preview', is_array( $atts ) ? $atts : [] );
    }

    public function render_room_scanner( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        return $this->sdk_container( 'room-scanner', is_array( $atts ) ? $atts : [] );
    }

    public function render_stories( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_stories', $atts );
        return $this->sdk_container( 'stories', $atts );
    }

    public function render_bundles( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_bundles', $atts );
        return $this->sdk_container( 'bundles', $atts );
    }

    public function render_notifications_inbox( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_notifications_inbox', $atts );
        return $this->sdk_container( 'notifications-inbox', $atts );
    }

    public function render_notifications( $atts ): string {
        return $this->render_notifications_inbox( $atts );
    }

    public function render_qa( $atts ): string {
        return $this->render_product_qa( $atts );
    }

    public function render_saved_searches( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_saved_searches', $atts );
        return $this->sdk_container( 'saved-searches', $atts );
    }

    public function render_price_alerts( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_price_alerts', $atts );
        return $this->sdk_container( 'price-alerts', $atts );
    }

    public function render_product_qa( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_product_qa', $atts );
        return $this->sdk_container( 'product-qa', $atts );
    }

    public function render_returns( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_returns', $atts );
        $atts['default_tab'] = 'returns';
        return $this->sdk_container( 'account', $atts );
    }

    public function render_disputes( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_disputes', $atts );
        // Disputes live inside the Returns tab in the SDK account module.
        $atts['default_tab'] = 'returns';
        return $this->sdk_container( 'account', $atts );
    }

    public function render_payment_methods( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_payment_methods', $atts );
        $atts['default_tab'] = 'payment';
        return $this->sdk_container( 'account', $atts );
    }

    public function render_addresses( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = $this->resolve_atts( 'lesuto_addresses', $atts );
        $atts['default_tab'] = 'addresses';
        return $this->sdk_container( 'account', $atts );
    }

    public function render_brands( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) {
            return '<!-- Lesuto Chameleon: Not connected -->';
        }
        $slug = sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) );
        if ( $slug !== '' ) {
            return $this->render_brand_landing( $slug );
        }
        return $this->render_brand_directory();
    }

    public function render_account_desk( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) {
            return '<!-- Lesuto Chameleon: Not connected -->';
        }
        $tab = sanitize_key( (string) ( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $account_atts = is_array( $atts ) ? $atts : [];
        if ( $tab !== '' ) {
            $account_atts['default_tab'] = $tab;
        }
        $html = '<div class="lcc-desk">';
        $html .= '<div class="lcc-desk-panel">';
        $html .= $this->render_account( $account_atts );
        $html .= '</div>';
        $html .= '<section class="lcc-desk-rails" aria-label="' . esc_attr__( 'Keep shopping', 'lesuto-chameleon-commerce' ) . '">';
        $html .= '<h2>' . esc_html__( 'Recently viewed', 'lesuto-chameleon-commerce' ) . '</h2>';
        $rail = [
            'limit'        => 8,
            'layout'       => 'slider',
            'card_width'   => '180',
            'image_height' => '180',
            'slider_nav'   => 'overlay',
        ];
        $html .= $this->render_recently_viewed( $rail );
        $html .= '<h2>' . esc_html__( 'Suggested for you', 'lesuto-chameleon-commerce' ) . '</h2>';
        $html .= $this->render_for_you( $rail );
        $html .= '</section></div>';
        return $html;
    }

    public function render_social( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) {
            return '<!-- Lesuto Chameleon: Not connected -->';
        }
        $tab  = sanitize_key( (string) ( $_GET['tab'] ?? 'stories' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $tabs = [
            'stories' => __( 'Stories', 'lesuto-chameleon-commerce' ),
            'posts'   => __( 'Posts', 'lesuto-chameleon-commerce' ),
            'scenes'  => __( 'Scenes', 'lesuto-chameleon-commerce' ),
        ];
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'stories';
        }
        $base = trailingslashit( home_url( '/social/' ) );
        $html = '<div class="lcc-desk lcc-social-desk">';
        $html .= '<nav class="lcc-desk-tabs" aria-label="' . esc_attr__( 'Social', 'lesuto-chameleon-commerce' ) . '">';
        foreach ( $tabs as $key => $label ) {
            $href = $key === 'stories' ? $base : $base . '?tab=' . rawurlencode( $key );
            $html .= '<a class="lcc-desk-tab' . ( $tab === $key ? ' is-current' : '' ) . '" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
        }
        $html .= '</nav><div class="lcc-desk-panel">';
        if ( $tab === 'posts' ) {
            $html .= $this->render_store_feed( [ 'layout' => 'grid' ] );
        } elseif ( $tab === 'scenes' ) {
            $html .= $this->render_reels( [ 'layout' => 'grid' ] );
            $html .= $this->render_livestream_schedule( [] );
        } else {
            $html .= $this->render_stories( [] );
        }
        $html .= '</div></div>';
        return $html;
    }

    private function render_brand_directory(): string {
        return $this->sdk_container( 'brand-slider', [
            'layout'     => 'directory',
            'max_brands' => '200',
        ] );
    }

    private function render_brand_landing( string $slug ): string {
        $brand = Lesuto_API::find_brand( $slug );
        $name  = is_array( $brand ) ? (string) ( $brand['name'] ?? '' ) : '';
        if ( $name === '' ) {
            $name = ucwords( str_replace( '-', ' ', $slug ) );
        }
        $facet_id    = is_array( $brand ) ? (string) ( $brand['facetValueId'] ?? $brand['id'] ?? '' ) : '';
        if ( $facet_id !== '' && isset( $brand['source'] ) && $brand['source'] === 'supplier' && empty( $brand['facetValueId'] ) ) {
            $facet_id = '';
        }
        if ( is_array( $brand ) && ( $brand['source'] ?? '' ) === 'product-brand' ) {
            $facet_id = (string) ( $brand['id'] ?? $brand['facetValueId'] ?? '' );
        }

        $html  = $this->sdk_container( 'brand-header', [
            'slug' => $slug,
        ] );

        $search_atts = [
            'layout'         => 'sidebar',
            'url_sync'       => 'true',
            'lock_scope'     => 'true',
            'catalog_action' => 'inline',
        ];
        if ( $facet_id !== '' && ctype_digit( $facet_id ) ) {
            $search_atts['facet_value_ids'] = $facet_id;
        } else {
            $search_atts['initial_term'] = $name;
        }
        return $html . $this->search_container( $search_atts, self::ROUTE_CATALOG_LOOK );
    }

    // ──────────────────────────────────────────────────────────────
    // SSR-only shortcodes
    //
    // These two shortcodes still render HTML server-side because they need
    // post-purchase / merchant CMS data that no SDK module currently models.
    // Everything else is SDK-hydrated (see above).
    // ──────────────────────────────────────────────────────────────

    public function render_homepage( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }

        $cms = Lesuto_API::get_cms_content();
        if ( ! $cms ) {
            return '<div class="lcc-empty"><p>' . esc_html__( 'Homepage content not configured.', 'lesuto-chameleon-commerce' ) . '</p></div>';
        }

        ob_start();
        ?>
        <div class="lcc-homepage">
            <?php
            if ( ! empty( $cms['hero'] ) ) {
                echo wp_kses_post( $this->render_cms_hero( $cms['hero'] ) );
            }
            if ( ! empty( $cms['about'] ) ) {
                echo wp_kses_post( $this->render_cms_about( $cms['about'] ) );
            }
            if ( ! empty( $cms['valueProps'] ) ) {
                echo wp_kses_post( $this->render_cms_value_props( $cms['valueProps'] ) );
            }
            if ( ! empty( $cms['howItWorks'] ) ) {
                echo wp_kses_post( $this->render_cms_how_it_works( $cms['howItWorks'] ) );
            }
            if ( ! empty( $cms['testimonials'] ) ) {
                echo wp_kses_post( $this->render_cms_testimonials( $cms['testimonials'] ) );
            }
            if ( ! empty( $cms['ctaBanner'] ) ) {
                echo wp_kses_post( $this->render_cms_cta_banner( $cms['ctaBanner'] ) );
            }
            if ( ! empty( $cms['faq'] ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- items escaped individually
                echo $this->render_cms_faq( $cms['faq'] );
            }
            if ( ! empty( $cms['newsletter'] ) ) {
                echo wp_kses_post( $this->render_cms_newsletter( $cms['newsletter'] ) );
            }
            if ( ! empty( $cms['contact'] ) ) {
                echo wp_kses_post( $this->render_cms_contact( $cms['contact'] ) );
            }
            ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private function render_cms_hero( array $hero ): string {
        $bg = ! empty( $hero['backgroundImage'] ) ? ' style="background-image:url(' . esc_url( $hero['backgroundImage'] ) . ')"' : '';
        $html  = '<section class="lcc-cms-hero"' . $bg . '><div class="lcc-cms-hero-overlay">';
        $html .= '<h1 class="lcc-cms-hero-headline">' . esc_html( $hero['headline'] ?? '' ) . '</h1>';
        if ( ! empty( $hero['subheadline'] ) ) {
            $html .= '<p class="lcc-cms-hero-sub">' . esc_html( $hero['subheadline'] ) . '</p>';
        }
        if ( ! empty( $hero['ctaText'] ) && ! empty( $hero['ctaLink'] ) ) {
            $html .= '<a href="' . esc_url( $hero['ctaLink'] ) . '" class="lcc-btn lcc-btn-primary lcc-btn-lg">' . esc_html( $hero['ctaText'] ) . '</a>';
        }
        return $html . '</div></section>';
    }

    private function render_cms_about( array $about ): string {
        $html = '<section class="lcc-cms-about">';
        if ( ! empty( $about['image'] ) ) {
            $html .= '<img src="' . esc_url( $about['image'] ) . '" alt="" class="lcc-cms-about-image" />';
        }
        $html .= '<div class="lcc-cms-about-text">';
        if ( ! empty( $about['title'] ) ) { $html .= '<h2>' . esc_html( $about['title'] ) . '</h2>'; }
        if ( ! empty( $about['text'] ) )  { $html .= '<p>' . esc_html( $about['text'] ) . '</p>'; }
        return $html . '</div></section>';
    }

    private function render_cms_value_props( array $props ): string {
        $html = '<section class="lcc-cms-values"><div class="lcc-cms-values-grid">';
        foreach ( $props as $prop ) {
            $html .= '<div class="lcc-cms-value-card">';
            if ( ! empty( $prop['icon'] ) ) {
                $html .= '<div class="lcc-cms-value-icon">' . esc_html( $prop['icon'] ) . '</div>';
            }
            $html .= '<h3>' . esc_html( $prop['title'] ?? '' ) . '</h3>';
            $html .= '<p>' . esc_html( $prop['text'] ?? '' ) . '</p></div>';
        }
        return $html . '</div></section>';
    }

    private function render_cms_how_it_works( array $steps ): string {
        $html  = '<section class="lcc-cms-hiw">';
        $html .= '<h2 class="lcc-cms-section-title">' . esc_html__( 'How It Works', 'lesuto-chameleon-commerce' ) . '</h2>';
        $html .= '<div class="lcc-cms-hiw-grid">';
        foreach ( $steps as $idx => $step ) {
            $html .= '<div class="lcc-cms-hiw-step">';
            $html .= '<div class="lcc-cms-hiw-num">' . esc_html( (string) ( $idx + 1 ) ) . '</div>';
            $html .= '<h3>' . esc_html( $step['title'] ?? '' ) . '</h3>';
            $html .= '<p>' . esc_html( $step['text'] ?? '' ) . '</p></div>';
        }
        return $html . '</div></section>';
    }

    private function render_cms_testimonials( array $testimonials ): string {
        $html  = '<section class="lcc-cms-testimonials">';
        $html .= '<h2 class="lcc-cms-section-title">' . esc_html__( 'What People Say', 'lesuto-chameleon-commerce' ) . '</h2>';
        $html .= '<div class="lcc-cms-testimonials-grid">';
        foreach ( $testimonials as $t ) {
            $html .= '<div class="lcc-cms-testimonial-card">';
            $html .= '<p class="lcc-cms-testimonial-quote">"' . esc_html( $t['quote'] ?? '' ) . '"</p>';
            $html .= '<div class="lcc-cms-testimonial-author">';
            if ( ! empty( $t['avatar'] ) ) {
                $html .= '<img src="' . esc_url( $t['avatar'] ) . '" alt="" class="lcc-cms-testimonial-avatar" />';
            }
            $html .= '<div><strong>' . esc_html( $t['name'] ?? '' ) . '</strong>';
            if ( ! empty( $t['role'] ) ) {
                $html .= '<span class="lcc-text-muted">' . esc_html( $t['role'] ) . '</span>';
            }
            $html .= '</div></div></div>';
        }
        return $html . '</div></section>';
    }

    private function render_cms_cta_banner( array $cta ): string {
        $bg = ! empty( $cta['backgroundImage'] ) ? ' style="background-image:url(' . esc_url( $cta['backgroundImage'] ) . ')"' : '';
        $html  = '<section class="lcc-cms-cta"' . $bg . '>';
        $html .= '<h2>' . esc_html( $cta['headline'] ?? '' ) . '</h2>';
        if ( ! empty( $cta['subheadline'] ) ) {
            $html .= '<p>' . esc_html( $cta['subheadline'] ) . '</p>';
        }
        if ( ! empty( $cta['ctaText'] ) && ! empty( $cta['ctaLink'] ) ) {
            $html .= '<a href="' . esc_url( $cta['ctaLink'] ) . '" class="lcc-btn lcc-btn-primary lcc-btn-lg">' . esc_html( $cta['ctaText'] ) . '</a>';
        }
        return $html . '</section>';
    }

    private function render_cms_faq( array $faqs ): string {
        $html  = '<section class="lcc-cms-faq">';
        $html .= '<h2 class="lcc-cms-section-title">' . esc_html__( 'Frequently Asked Questions', 'lesuto-chameleon-commerce' ) . '</h2>';
        $html .= '<div class="lcc-faq-list" id="lcc-faq-list">';
        foreach ( $faqs as $faq ) {
            $html .= '<div class="lcc-faq-item">';
            $html .= '<button type="button" class="lcc-faq-question">';
            $html .= '<span>' . esc_html( $faq['question'] ?? '' ) . '</span>';
            $html .= '<svg class="lcc-faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>';
            $html .= '</button>';
            $html .= '<div class="lcc-faq-answer">' . esc_html( $faq['answer'] ?? '' ) . '</div>';
            $html .= '</div>';
        }
        return $html . '</div></section>';
    }

    private function render_cms_newsletter( array $newsletter ): string {
        $html  = '<section class="lcc-cms-newsletter">';
        $html .= '<h2>' . esc_html( $newsletter['headline'] ?? __( 'Stay in Touch', 'lesuto-chameleon-commerce' ) ) . '</h2>';
        if ( ! empty( $newsletter['subheadline'] ) ) {
            $html .= '<p>' . esc_html( $newsletter['subheadline'] ) . '</p>';
        }
        $html .= '<form class="lcc-newsletter-form" id="lcc-newsletter-form">';
        $html .= '<input type="email" name="email" class="lcc-input" required placeholder="' . esc_attr__( 'Enter your email', 'lesuto-chameleon-commerce' ) . '" />';
        $html .= '<button type="submit" class="lcc-btn lcc-btn-primary">' . esc_html__( 'Subscribe', 'lesuto-chameleon-commerce' ) . '</button>';
        $html .= '</form>';
        $html .= '<div class="lcc-form-alert" id="lcc-newsletter-alert" role="alert"></div>';
        $html .= '<p class="lcc-newsletter-consent" style="font-size: 11px; color: #999; margin-top: 10px;">' . esc_html__( 'We\'ll send one announcement. You can opt in for more in that email. Unsubscribe anytime.', 'lesuto-chameleon-commerce' ) . '</p>';
        return $html . '</section>';
    }

    private function render_cms_contact( array $contact ): string {
        $html = '<section class="lcc-cms-contact">';
        $html .= '<h2 class="lcc-cms-section-title">' . esc_html__( 'Contact Us', 'lesuto-chameleon-commerce' ) . '</h2>';
        $html .= '<div class="lcc-cms-contact-info">';
        if ( ! empty( $contact['email'] ) ) {
            $html .= '<p><strong>' . esc_html__( 'Email:', 'lesuto-chameleon-commerce' ) . '</strong> <a href="mailto:' . esc_attr( $contact['email'] ) . '">' . esc_html( $contact['email'] ) . '</a></p>';
        }
        if ( ! empty( $contact['phone'] ) ) {
            $html .= '<p><strong>' . esc_html__( 'Phone:', 'lesuto-chameleon-commerce' ) . '</strong> ' . esc_html( $contact['phone'] ) . '</p>';
        }
        if ( ! empty( $contact['address'] ) ) {
            $html .= '<p><strong>' . esc_html__( 'Address:', 'lesuto-chameleon-commerce' ) . '</strong> ' . esc_html( $contact['address'] ) . '</p>';
        }
        return $html . '</div></section>';
    }

    public function render_order_confirmation( $atts ): string {
        if ( ! Lesuto_Settings::is_connected() ) { return '<!-- Lesuto Chameleon: Not connected -->'; }
        $atts = is_array( $atts ) ? $atts : [];

        $code = sanitize_text_field( wp_unslash( $_GET['code'] ?? $_GET['lesuto_order_code'] ?? $_GET['lcc_order_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( empty( $code ) ) {
            $code = (string) get_query_var( 'lesuto_order_code', '' );
        }
        if ( empty( $code ) ) {
            return '<div class="lcc-empty"><p>' . esc_html__( 'No order code provided.', 'lesuto-chameleon-commerce' ) . '</p></div>';
        }

        $order = Lesuto_API::get_order_by_code( $code );
        if ( ! $order || ! is_array( $order ) ) {
            return '<div class="lcc-empty"><p>' . esc_html__( 'Order not found.', 'lesuto-chameleon-commerce' ) . '</p></div>';
        }

        $currency      = $order['currencyCode'] ?? 'USD';
        $order_code    = (string) ( $order['code'] ?? '' );
        $order_state   = (string) ( $order['state'] ?? '' );
        $created_at    = (string) ( $order['createdAt'] ?? '' );
        $created_ts    = $created_at ? strtotime( $created_at ) : false;
        $order_lines   = ( isset( $order['lines'] ) && is_array( $order['lines'] ) ) ? $order['lines'] : [];
        $subtotal      = isset( $order['subTotalWithTax'] ) ? (int) $order['subTotalWithTax'] : 0;
        $shipping_tot  = isset( $order['shippingWithTax'] ) ? (int) $order['shippingWithTax'] : 0;
        $total         = isset( $order['totalWithTax'] ) ? (int) $order['totalWithTax'] : 0;

        ob_start();
        ?>
        <div class="lcc-order-confirmation">
            <div class="lcc-success-step">
                <div class="lcc-success-icon">&#10003;</div>
                <h2 class="lcc-auth-title"><?php echo ! empty( $atts['status_view'] ) ? esc_html__( 'Order status', 'lesuto-chameleon-commerce' ) : esc_html__( 'Order Confirmed!', 'lesuto-chameleon-commerce' ); ?></h2>
                <p class="lcc-auth-subtitle">
                    <?php
                    /* translators: %s: order code */
                    echo esc_html( sprintf( __( 'Thank you for your order #%s', 'lesuto-chameleon-commerce' ), $order_code ) );
                    ?>
                </p>
            </div>

            <div class="lcc-review-section">
                <h4><?php esc_html_e( 'Order Details', 'lesuto-chameleon-commerce' ); ?></h4>
                <div class="lcc-review-card">
                    <div class="lcc-review-row">
                        <span class="lcc-review-label"><?php esc_html_e( 'Order', 'lesuto-chameleon-commerce' ); ?></span>
                        <span class="lcc-review-value">#<?php echo esc_html( $order_code ); ?></span>
                    </div>
                    <?php if ( $created_ts ) : ?>
                    <div class="lcc-review-row">
                        <span class="lcc-review-label"><?php esc_html_e( 'Date', 'lesuto-chameleon-commerce' ); ?></span>
                        <span class="lcc-review-value"><?php echo esc_html( wp_date( get_option( 'date_format' ), $created_ts ) ); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ( $order_state ) : ?>
                    <div class="lcc-review-row">
                        <span class="lcc-review-label"><?php esc_html_e( 'Status', 'lesuto-chameleon-commerce' ); ?></span>
                        <span class="lcc-review-value lcc-badge lcc-badge-green"><?php echo esc_html( $order_state ); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="lcc-review-section">
                <h4><?php esc_html_e( 'Items', 'lesuto-chameleon-commerce' ); ?></h4>
                <?php foreach ( $order_lines as $line ) :
                    if ( ! is_array( $line ) ) { continue; }
                    $line_qty   = isset( $line['quantity'] ) ? (int) $line['quantity'] : 0;
                    $line_price = isset( $line['linePriceWithTax'] ) ? (int) $line['linePriceWithTax'] : 0;
                    $line_name  = isset( $line['productVariant']['name'] ) ? $line['productVariant']['name'] : '';
                    $line_img   = isset( $line['featuredAsset']['preview'] ) ? $line['featuredAsset']['preview'] : '';
                ?>
                    <div class="lcc-review-line">
                        <?php if ( $line_img ) : ?>
                            <img src="<?php echo esc_url( $line_img ); ?>?w=60&h=60" class="lcc-review-thumb" alt="" />
                        <?php endif; ?>
                        <span class="lcc-review-line-name">
                            <?php echo esc_html( $line_name ); ?> &times; <?php echo esc_html( (string) $line_qty ); ?>
                        </span>
                        <span class="lcc-review-line-price">
                            <?php echo esc_html( $this->format_price( $line_price, $currency ) ); ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <div class="lcc-review-totals">
                    <div class="lcc-total-row">
                        <span><?php esc_html_e( 'Subtotal', 'lesuto-chameleon-commerce' ); ?></span>
                        <span><?php echo esc_html( $this->format_price( $subtotal, $currency ) ); ?></span>
                    </div>
                    <div class="lcc-total-row">
                        <span><?php esc_html_e( 'Shipping', 'lesuto-chameleon-commerce' ); ?></span>
                        <span><?php echo esc_html( $this->format_price( $shipping_tot, $currency ) ); ?></span>
                    </div>
                    <div class="lcc-total-row lcc-total-grand">
                        <span><?php esc_html_e( 'Total', 'lesuto-chameleon-commerce' ); ?></span>
                        <span><?php echo esc_html( $this->format_price( $total, $currency ) ); ?></span>
                    </div>
                </div>
            </div>

            <?php if ( ! empty( $order['shippingAddress'] ) && is_array( $order['shippingAddress'] ) ) :
                $a = $order['shippingAddress'];
            ?>
                <div class="lcc-review-section">
                    <h4><?php esc_html_e( 'Shipping Address', 'lesuto-chameleon-commerce' ); ?></h4>
                    <div class="lcc-review-address">
                        <?php
                        echo '<p><strong>' . esc_html( $a['fullName'] ?? '' ) . '</strong></p>';
                        echo '<p>' . esc_html( $a['streetLine1'] ?? '' ) . '</p>';
                        if ( ! empty( $a['streetLine2'] ) ) {
                            echo '<p>' . esc_html( $a['streetLine2'] ) . '</p>';
                        }
                        echo '<p>' . esc_html( $a['city'] ?? '' );
                        if ( ! empty( $a['province'] ) ) {
                            echo ', ' . esc_html( $a['province'] );
                        }
                        echo ' ' . esc_html( $a['postalCode'] ?? '' ) . '</p>';
                        echo '<p>' . esc_html( $a['country'] ?? '' ) . '</p>';
                        ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="lcc-security-note">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <?php esc_html_e( 'Transaction processed by Lesuto Technologies, Inc.', 'lesuto-chameleon-commerce' ); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
