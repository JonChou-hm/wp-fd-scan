<?php
/**
 * Lesuto Chameleon Commerce — Site chrome
 *
 * Generic Lesuto store chrome. Host mu-plugins park [data-lcc-*] slots into the theme.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Header {

    private static $instance = null;

    /**
     * Lesuto store chrome (header search, nav cluster, footer strip, assistant, etc.).
     * Off by default so existing WordPress themes stay untouched until the merchant opts in
     * under Lesuto in wp-admin or via the lesuto_enable_store_chrome filter.
     */
    public static function store_chrome_enabled(): bool {
        if ( is_admin() || ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        $option = (bool) get_option( 'lesuto_enable_store_chrome', false );
        return (bool) apply_filters( 'lesuto_enable_store_chrome', $option );
    }

    /**
     * Header/footer parking piece. Off unless Lesuto store chrome is on.
     */
    public static function chrome_piece_enabled( string $option, string $filter, bool $requires_chrome = true, $default = true ): bool {
        if ( is_admin() || ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        if ( $requires_chrome && ! self::store_chrome_enabled() ) {
            return false;
        }
        $value = (bool) get_option( $option, $default );
        return (bool) apply_filters( $filter, $value );
    }

    /**
     * Site-wide widget (assistant, newsletter, app strip). Independent of store
     * chrome. Default off: use a shortcode on selected pages, or turn this on
     * to inject it on every page.
     */
    public static function site_widget_enabled( string $option ): bool {
        if ( is_admin() || ! Lesuto_Settings::is_connected() ) {
            return false;
        }
        return (bool) apply_filters( $option, (bool) get_option( $option, false ) );
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_footer', [ $this, 'render_header_search' ], 3 );
        add_action( 'wp_footer', [ $this, 'render_nav_cluster' ], 4 );
        add_filter( 'wp_nav_menu_objects', [ $this, 'hide_duplicate_login_menu_items' ], 20 );
        add_action( 'wp_footer', [ $this, 'render_hub_app_cta' ], 4 );
        add_action( 'wp_footer', [ $this, 'render_brand_mark' ], 4 );
        add_action( 'wp_footer', [ $this, 'render_sso_hook' ], 5 );
        add_action( 'wp_footer', [ $this, 'render_cart_drawer' ], 6 );
        add_action( 'wp_footer', [ $this, 'render_shopping_assistant' ], 7 );
        add_action( 'wp_footer', [ $this, 'render_footer_newsletter' ], 8 );
        add_action( 'wp_footer', [ $this, 'render_footer_strip' ], 9 );
        add_action( 'wp_footer', [ $this, 'render_cookie_banner' ], 12 );
        add_action( 'wp_footer', [ $this, 'render_powered_by_pill' ], 20 );
    }

    public static function shop_url(): string {
        foreach ( [ 'discover', 'search', 'shop', 'marketplace' ] as $slug ) {
            $page = get_page_by_path( $slug );
            if ( $page ) {
                return get_permalink( $page );
            }
        }
        return home_url( '/' );
    }

    public static function current_aisle_type(): string {
        $type = isset( $_GET['productType'] ) ? sanitize_title( wp_unslash( $_GET['productType'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $type !== '' ) {
            return $type;
        }
        if ( ! is_singular( 'page' ) ) {
            return '';
        }
        $code = sanitize_title( (string) get_post_meta( get_queried_object_id(), '_lesuto_type_code', true ) );
        if ( $code === '' || strpos( $code, '-' ) === false ) {
            return '';
        }
        return $code;
    }

    public function render_header_search(): void {
        if ( ! self::chrome_piece_enabled( 'lesuto_show_header_search', 'lesuto_show_header_search', false ) ) {
            return;
        }
        $q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $aisle = self::current_aisle_type();
        $action = self::shop_url();
        if ( class_exists( 'Lesuto_Storefront' ) && Lesuto_Storefront::is_catalog_page() ) {
            $permalink = get_permalink();
            if ( is_string( $permalink ) && $permalink !== '' ) {
                $action = $permalink;
            }
        }
        $placeholder = __( 'Search the catalog', 'lesuto-chameleon-commerce' );
        echo '<form class="lcc-header-search" data-lcc-header-search action="' . esc_url( $action ) . '" method="get" role="search">';
        echo '<label class="screen-reader-text" for="lcc-header-q">' . esc_html( $placeholder ) . '</label>';
        echo '<input id="lcc-header-q" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" style="font-family:inherit" />';
        if ( $aisle !== '' ) {
            echo '<input type="hidden" name="productType" value="' . esc_attr( $aisle ) . '" />';
        }
        echo '<button type="submit">' . esc_html__( 'Search', 'lesuto-chameleon-commerce' ) . '</button>';
        echo '</form>';
    }

    /**
     * When Lesuto already paints Hub Login in the theme nav, hide a second
     * Login / Sign in item from the WordPress menu so the header does not
     * read "LoginLogin".
     *
     * @param array<int, object>|mixed $items
     * @return array<int, object>|mixed
     */
    public function hide_duplicate_login_menu_items( $items ) {
        if ( ! is_array( $items ) ) {
            return $items;
        }
        if ( ! self::chrome_piece_enabled( 'lesuto_show_nav_login', 'lesuto_show_nav_login', true ) ) {
            return $items;
        }
        $titles = [ 'login', 'log in', 'sign in', 'signin', 'hub login' ];
        $kept   = [];
        foreach ( $items as $item ) {
            if ( ! is_object( $item ) ) {
                $kept[] = $item;
                continue;
            }
            $classes = is_array( $item->classes ?? null ) ? $item->classes : [];
            if ( in_array( 'lcc-nav-account', $classes, true ) || in_array( 'lcc-nav-chrome', $classes, true ) ) {
                $kept[] = $item;
                continue;
            }
            $title = strtolower( trim( wp_strip_all_tags( (string) ( $item->title ?? '' ) ) ) );
            $path  = strtolower( untrailingslashit( (string) ( wp_parse_url( (string) ( $item->url ?? '' ), PHP_URL_PATH ) ?: '' ) ) );
            $login_title = in_array( $title, $titles, true );
            $login_path  = (bool) preg_match( '#/(login|log-in|sign-in|signin|hub-login)$#', $path );
            if ( $login_title || $login_path ) {
                continue;
            }
            $kept[] = $item;
        }
        return $kept;
    }

    /**
     * Generic nav cluster: currency, Hub Login, cart. Host packages park this into the theme.
     */
    public function render_nav_cluster(): void {
        $show_login = self::chrome_piece_enabled( 'lesuto_show_nav_login', 'lesuto_show_nav_login', true );
        $show_cart  = self::chrome_piece_enabled( 'lesuto_show_nav_cart', 'lesuto_show_nav_cart', true );
        $show_currency = self::store_chrome_enabled() && apply_filters( 'lesuto_show_nav_cluster', true );
        if ( ! $show_login && ! $show_cart && ! $show_currency ) {
            return;
        }

        $currency = $show_currency ? do_shortcode( '[lesuto_currency_selector variant="dropdown" host_chrome="1"]' ) : '';
        $login    = $show_login ? do_shortcode( '[lesuto_account_menu interaction="widget" logged_out_label="Hub Login" host_chrome="1"]' ) : '';
        $cart     = $show_cart ? do_shortcode( '[lesuto_cart_trigger show_count="true" show_icon="true" interaction="drawer" cart_href="/cart" icon="bag" host_chrome="1"]' ) : '';

        echo '<ul class="lcc-nav-cluster" data-lcc-nav-cluster>';
        $show_help = apply_filters( 'lesuto_show_nav_help', self::site_widget_enabled( 'lesuto_show_shopping_assistant' ) );
        if ( $show_help ) {
            echo '<li class="menu-item lcc-nav-chrome lcc-nav-help">';
            echo '<button type="button" class="lcc-help-assistant" data-lcc-open-assistant aria-label="' . esc_attr__( 'Open shopping assistant', 'lesuto-chameleon-commerce' ) . '">' . esc_html__( 'Help', 'lesuto-chameleon-commerce' ) . '</button>';
            echo '</li>';
        }
        if ( $show_currency ) {
            echo '<li class="menu-item lcc-nav-chrome lcc-nav-currency">' . wp_kses_post( $currency ) . '</li>';
        }
        if ( $show_login ) {
            echo '<li class="menu-item lcc-nav-chrome lcc-nav-account">' . wp_kses_post( $login ) . '</li>';
        }
        if ( $show_cart ) {
            echo '<li class="menu-item lcc-nav-chrome lcc-nav-cart">' . wp_kses_post( $cart ) . '</li>';
        }
        echo '</ul>';
    }

    /**
     * Compact "Get the Hub app" control. Rendered in the footer as a spare
     * list item. CSS hides it on desktop. The mobile drawer parks it in the
     * drawer foot.
     */
    public function render_hub_app_cta(): void {
        if ( ! self::site_widget_enabled( 'lesuto_show_hub_app_cta' ) ) {
            return;
        }

        $ios     = Lesuto_Storefront::ios_url();
        $android = Lesuto_Storefront::android_url();
        echo '<li class="menu-item lcc-nav-hub-app" data-lcc-hub-app-cta>';
        echo '<span class="lcc-hub-app-pair">';
        echo '<a class="lcc-hub-app-cta lcc-hub-app-ios" href="' . esc_url( $ios ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Download on the App Store', 'lesuto-chameleon-commerce' ) . '">';
        echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.4 12.3c0-2.4 2-3.6 2.1-3.7-1.2-1.7-3-1.9-3.6-1.9-1.5-.2-3 .9-3.8.9s-2-.9-3.3-.8c-1.7.1-3.3 1-4.2 2.6-1.8 3.1-.5 7.7 1.3 10.2.9 1.2 1.9 2.6 3.3 2.5 1.3-.1 1.8-.8 3.4-.8s2 .8 3.4.8c1.4 0 2.3-1.2 3.2-2.4.9-1.4 1.3-2.7 1.3-2.8-.1 0-2.5-1-2.5-3.6zm-2.3-6.7c.7-.9 1.2-2.1 1.1-3.3-1 .1-2.3.7-3 .1-.7.8-1.3 2.1-1.1 3.3 1.2.1 2.3-.6 3-1.1z"/></svg>';
        echo '<span>App Store</span></a>';
        echo '<a class="lcc-hub-app-cta lcc-hub-app-android" href="' . esc_url( $android ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Get it on Google Play', 'lesuto-chameleon-commerce' ) . '">';
        echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3.6 2.2v19.6c0 .5.4.7.8.4l10.7-10.2L4.4 1.8c-.4-.3-.8-.1-.8.4zm12.3 8.4 2.4-2.3c.7-.7.7-1.2 0-1.8L8.1.2c-.3-.3-.6-.2-.6.2v.3l8.4 10zm0 2.8-8.4 10v.3c0 .4.3.5.6.2l10.2-6.3c.7-.6.7-1.1 0-1.8l-2.4-2.4z"/></svg>';
        echo '<span>Google Play</span></a>';
        echo '</span></li>';
    }

    /**
     * Lesuto mark sits beside the merchant logo when a host package parks it.
     */
    public function render_brand_mark(): void {
        if ( ! self::store_chrome_enabled() || ! apply_filters( 'lesuto_show_brand_mark', true ) ) {
            return;
        }
        $open_assistant = self::site_widget_enabled( 'lesuto_show_shopping_assistant' );
        if ( $open_assistant ) {
            echo '<button type="button" class="lcc-lesuto-mark" data-lcc-lesuto-mark data-lcc-open-assistant aria-label="' . esc_attr__( 'Open shopping assistant', 'lesuto-chameleon-commerce' ) . '">';
        } else {
            echo '<span class="lcc-lesuto-mark" data-lcc-lesuto-mark>';
        }
        echo '<span class="lcc-chameleon-mark" aria-hidden="true"></span>';
        echo $open_assistant ? '</button>' : '</span>';
    }

    /**
     * Slim sign-in prompt under the header on every public page.
     */
    public function render_sso_hook(): void {
        if ( ! self::store_chrome_enabled() || ! apply_filters( 'lesuto_show_sso_hook', true ) ) {
            return;
        }
        $store   = get_bloginfo( 'name' );
        $copy    = sprintf(
            /* translators: %s: store name */
            __( 'Save favorites from %s and checkout faster with one Lesuto Hub account.', 'lesuto-chameleon-commerce' ),
            $store
        );
        echo '<div class="lcc-sso-hook" data-lcc-sso-hook>';
        echo '<p class="lcc-sso-hook-copy">' . esc_html( $copy ) . '</p>';
        echo '<button type="button" class="lcc-sso-hook-cta" data-lcc-sso-open>' . esc_html__( 'Sign in with Lesuto Hub', 'lesuto-chameleon-commerce' ) . '</button>';
        echo '</div>';
    }

    /**
     * Cart drawer host on every connected site so Add to Cart and cart
     * shortcodes work without store chrome. Skip cart/checkout pages so a
     * page-mode cart is not doubled by a drawer.
     */
    public function render_cart_drawer(): void {
        if ( is_admin() || ! Lesuto_Settings::is_connected() ) {
            return;
        }

        if ( is_page( [ 'cart', 'checkout' ] ) ) {
            return;
        }

        echo '<div class="lcc-cart-drawer-host">';
        echo wp_kses_post( do_shortcode( '[lesuto_cart display_mode="drawer" host_chrome="1"]' ) );
        echo '</div>';
    }

    public function render_shopping_assistant(): void {
        if ( ! self::site_widget_enabled( 'lesuto_show_shopping_assistant' ) ) {
            return;
        }
        if ( class_exists( 'Lesuto_Shortcodes' ) && Lesuto_Shortcodes::page_mounted( 'shopping-assistant' ) ) {
            return;
        }
        $knowledge = (string) get_option( 'lesuto_store_knowledge', '' );
        $shortcode = '[lesuto_shopping_assistant variant="floating" icon="chameleon"';
        if ( $knowledge !== '' ) {
            $shortcode .= ' store_knowledge="' . esc_attr( $knowledge ) . '"';
        }
        $shortcode .= ']';
        echo wp_kses_post( do_shortcode( $shortcode ) );
    }

    public function render_footer_newsletter(): void {
        if ( ! self::site_widget_enabled( 'lesuto_show_footer_newsletter' ) ) {
            return;
        }
        if ( class_exists( 'Lesuto_Shortcodes' ) && Lesuto_Shortcodes::page_mounted( 'newsletter' ) ) {
            return;
        }
        echo '<div class="lcc-footer-news" data-lcc-footer-newsletter data-lcc-footer-news>';
        echo wp_kses_post( do_shortcode( '[lesuto_newsletter variant="minimal" heading="Sign Up For Our Newsletter"]' ) );
        echo '</div>';
    }

    public function render_footer_strip(): void {
        $enabled = self::store_chrome_enabled()
            && (bool) get_option( 'lesuto_show_footer_strip', true );
        if ( ! apply_filters( 'lesuto_show_footer_strip', $enabled ) ) {
            return;
        }
        $name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $blurb = (string) get_option( 'lesuto_footer_blurb', '' );
        if ( $blurb === '' ) {
            $blurb = sprintf(
                /* translators: %s: shop name */
                __( 'Browse the %s catalog and check out when you are ready.', 'lesuto-chameleon-commerce' ),
                $name
            );
        }
        $privacy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
        echo '<div class="lcc-footer-strip" data-lcc-footer-strip>';
        echo '<div class="lcc-footer-copy">';
        echo '<p class="lcc-footer-blurb">' . esc_html( $blurb ) . '</p>';
        echo '</div>';
        if ( self::site_widget_enabled( 'lesuto_show_hub_app_cta' ) ) {
            $hub     = Lesuto_Storefront::hub_url();
            $ios     = Lesuto_Storefront::ios_url();
            $android = Lesuto_Storefront::android_url();
            echo '<div class="lcc-footer-apps">';
            echo '<a class="lcc-hub-app-cta lcc-hub-app-ios" href="' . esc_url( $ios ) . '" target="_blank" rel="noopener noreferrer">App Store</a>';
            echo '<a class="lcc-hub-app-cta lcc-hub-app-android" href="' . esc_url( $android ) . '" target="_blank" rel="noopener noreferrer">Google Play</a>';
            echo '<a class="lcc-footer-hub" href="' . esc_url( $hub ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Follow us on Hub', 'lesuto-chameleon-commerce' ) . '</a>';
            echo '</div>';
        }
        echo '<nav class="lcc-footer-legal" aria-label="' . esc_attr__( 'Legal', 'lesuto-chameleon-commerce' ) . '">';
        if ( $privacy !== '' ) {
            echo '<a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy', 'lesuto-chameleon-commerce' ) . '</a>';
        }
        echo '<a href="' . esc_url( home_url( '/contact/' ) ) . '">' . esc_html__( 'Contact', 'lesuto-chameleon-commerce' ) . '</a>';
        echo '</nav></div>';
    }

    public function render_cookie_banner(): void {
        if ( is_admin() || ! Lesuto_Settings::is_connected() ) {
            return;
        }
        $enabled = (bool) get_option( 'lesuto_show_cookie_banner', false );
        if ( ! apply_filters( 'lesuto_show_cookie_banner', $enabled ) ) {
            return;
        }
        $policy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
        echo '<div class="lcc-cookie-banner" data-lcc-cookie-banner hidden>';
        echo '<p>' . esc_html__( 'We use necessary cookies to run the shop (cart, login, country). Optional analytics cookies help us improve the catalog.', 'lesuto-chameleon-commerce' ) . '</p>';
        echo '<div class="lcc-cookie-actions">';
        echo '<button type="button" class="lcc-cookie-accept" data-lcc-cookie="all">' . esc_html__( 'Accept all', 'lesuto-chameleon-commerce' ) . '</button>';
        echo '<button type="button" class="lcc-cookie-necessary" data-lcc-cookie="necessary">' . esc_html__( 'Necessary only', 'lesuto-chameleon-commerce' ) . '</button>';
        if ( $policy !== '' ) {
            echo '<a href="' . esc_url( $policy ) . '">' . esc_html__( 'Privacy policy', 'lesuto-chameleon-commerce' ) . '</a>';
        }
        echo '</div></div>';
    }

    public function render_powered_by_pill(): void {
        $enabled = (bool) get_option( 'lesuto_show_powered_by_pill', false );
        if ( ! apply_filters( 'lesuto_show_powered_by_pill', $enabled ) ) {
            return;
        }
        // Opt-in only (WordPress.org). Source tag: shared/contracts/attribution.ts.
        $href = 'https://www.lesuto.com/?utm_medium=embed_badge&utm_source=wordpress';
        echo '<div class="lcc-powered-wrap" data-lcc-powered-by="1">';
        echo '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener">';
        echo esc_html__( 'Powered By Lesuto Technologies, Inc', 'lesuto-chameleon-commerce' );
        echo '</a>';
        echo '</div>';
    }
}
