<?php
/**
 * Plugin Name:       Lesuto Chameleon Commerce
 * Plugin URI:        https://www.lesuto.com/platform/wordpress
 * Description:       Monetize your traffic. Add a free WP store with products included. We handle the logistics. You advertise, they buy on your domain, you get paid.
 * Version:           1.0.88
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      8.0
 * Author:            Lesuto Technologies
 * Author URI:        https://www.lesuto.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lesuto-chameleon-commerce
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
    add_action( 'admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo esc_html(
            sprintf(
                /* translators: %s: current PHP version */
                __( 'Lesuto Chameleon Commerce requires PHP 8.0 or newer. This site is running PHP %s. PHP 7.3 is not supported.', 'lesuto-chameleon-commerce' ),
                PHP_VERSION
            )
        );
        echo '</p></div>';
    } );
    register_activation_hook( __FILE__, static function (): void {
        if ( function_exists( 'deactivate_plugins' ) ) {
            deactivate_plugins( plugin_basename( __FILE__ ) );
        }
        wp_die(
            esc_html__( 'Lesuto Chameleon Commerce requires PHP 8.0 or newer. PHP 7.3 is not supported.', 'lesuto-chameleon-commerce' )
        );
    } );
    add_action( 'admin_init', static function (): void {
        if ( function_exists( 'deactivate_plugins' ) ) {
            deactivate_plugins( plugin_basename( __FILE__ ) );
        }
    } );
    return;
}

define( 'LESUTO_VERSION', '1.0.88' );
define( 'LESUTO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LESUTO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LESUTO_PLUGIN_FILE', __FILE__ );

// Autoload classes
require_once LESUTO_PLUGIN_DIR . 'includes/generated/class-chameleon-sdk-script-url.php';
require_once LESUTO_PLUGIN_DIR . 'includes/generated/class-chameleon-theme-css-vars.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-api.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-cms-home.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-routes.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-sdk-host.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-blog-route.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-page-state.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-pages-ui.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-settings.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-collection-settings.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-sync.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-seo.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-breadcrumb-trail.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-bare-product-route.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-sitemap.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-sitemap-hreflang.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-sitemap-products.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-prerender.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-domain.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-auth.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-module-config.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-builders.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-promo.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-reserved-size.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-first-paint.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-shortcodes.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-resource-hints.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-header.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-storefront.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-catalog-nav.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-rss.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-webhooks.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-country.php';
require_once LESUTO_PLUGIN_DIR . 'includes/class-chameleon-brand-site.php';

/**
 * Main plugin class.
 */
final class Lesuto_Chameleon_Commerce {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'init', [ $this, 'init' ] );
        add_action( 'init', [ $this, 'purge_page_cache_after_upgrade' ], 20 );
        add_action( 'template_redirect', [ $this, 'canonical_host_redirect' ], 0 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ], 9999 );
        add_filter( 'the_content', [ $this, 'unautop_chameleon_shortcodes' ], 9 );
        add_action( 'wp', [ $this, 'disable_wpautop_on_chameleon_pages' ], 20 );
        add_action( 'save_post', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'deleted_post', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'trashed_post', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'update_option_lesuto_page_collections', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'update_option_lesuto_collection_page_path', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'update_option_lesuto_collection_base', [ $this, 'bust_collection_href_cache' ] );
        add_action( 'update_option_lesuto_collection_routes_enabled', [ $this, 'bust_collection_href_cache' ] );

        self::maybe_migrate_lcc_option_keys();
        self::maybe_backfill_empty_lesuto_from_lcc();

        // Initialize components
        Lesuto_Module_Config::instance();
        Lesuto_Builders::instance();
        Lesuto_Routes::init();
        Lesuto_Settings::instance();
        Lesuto_Collection_Settings::instance();
        Lesuto_Auth::instance();
        Lesuto_Shortcodes::instance();
        Lesuto_Header::instance();
        Lesuto_Storefront::instance();
        Lesuto_Catalog_Nav::instance();
        Lesuto_Rss::instance();
        Lesuto_Webhooks::instance();
        Lesuto_SEO::instance();
        Lesuto_Sitemap_Hreflang::init();
        Lesuto_Sitemap::instance();
        Lesuto_Bare_Product_Route::instance();
        Lesuto_Prerender::instance();
        Lesuto_Domain::instance();
        Lesuto_Country::register_ajax();
        Lesuto_Brand_Site::register();

        add_filter( 'plugin_action_links_' . plugin_basename( LESUTO_PLUGIN_FILE ), [ $this, 'plugin_action_links' ] );

        // Register activation/deactivation hooks
        register_activation_hook( LESUTO_PLUGIN_FILE, [ $this, 'activate' ] );
        register_deactivation_hook( LESUTO_PLUGIN_FILE, [ $this, 'deactivate' ] );
    }

    /**
     * Purge the site's page cache once when the plugin version changes.
     *
     * Zip uploads, WordPress.org updates and file syncs all land here. Cached
     * pages still reference the previous version's assets and shortcode HTML,
     * so without this the update stays invisible until the cache expires.
     */
    public function purge_page_cache_after_upgrade(): void {
        if ( get_option( 'lesuto_page_cache_version', '' ) === LESUTO_VERSION ) {
            return;
        }
        update_option( 'lesuto_page_cache_version', LESUTO_VERSION );
        Lesuto_API::purge_page_cache();
    }

    /**
     * @param array<string, string> $links
     * @return array<string, string>
     */
    public function plugin_action_links( array $links ): array {
        $url = Lesuto_Settings::admin_page_url();
        $links['settings'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Lesuto', 'lesuto-chameleon-commerce' ) . '</a>';
        return $links;
    }

    /**
     * Allow hex or simple rgb/hsl colors from stored theme overrides.
     */
    private static function sanitize_theme_css_color( string $value ): string {
        $value = trim( $value );
        $hex   = sanitize_hex_color( $value );
        if ( is_string( $hex ) && $hex !== '' ) {
            return $hex;
        }
        if ( preg_match( '/^(?:rgb|rgba|hsl|hsla)\(\s*[\d.%\s,\/]+\s*\)$/i', $value ) ) {
            return $value;
        }
        return '';
    }

    /**
     * Strip executable CSS from stored customCss overrides.
     */
    private static function sanitize_theme_custom_css( string $css ): string {
        $css = wp_strip_all_tags( $css );
        if ( preg_match( '/@import|expression\s*\(|javascript:/i', $css ) ) {
            return '';
        }
        return $css;
    }

    public function init(): void {
        add_filter( 'query_vars', [ $this, 'register_query_vars' ] );
        add_filter( 'the_content', [ $this, 'filter_pretty_url_content' ], 1 );
        Lesuto_Routes::maybe_migrate();
        $this->register_rewrites();
        $this->maybe_flush_rewrites();
        self::maybe_preserve_existing_optins();
        self::maybe_migrate_shortcode_prefix();
        wp_clear_scheduled_hook( 'lcc_cache_cleanup' );
        if ( ! wp_next_scheduled( 'lesuto_cache_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'lesuto_cache_cleanup' );
        }
    }

    /**
     * If the request host is a raw IP and WP_HOME is a public hostname,
     * send the browser to that hostname. CORS on api.lesuto.com allows HTTPS
     * origins, not http://IP.
     */
    public function canonical_host_redirect(): void {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        if ( ! defined( 'WP_HOME' ) || ! WP_HOME ) {
            return;
        }
        $canon_host = wp_parse_url( (string) WP_HOME, PHP_URL_HOST );
        $req_host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
        $req_host   = preg_replace( '/:\d+$/', '', $req_host );
        if ( ! $canon_host || ! $req_host || strcasecmp( $req_host, $canon_host ) === 0 ) {
            return;
        }
        if ( ! filter_var( $req_host, FILTER_VALIDATE_IP ) ) {
            return;
        }
        $path = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
        if ( $path === '' ) {
            $path = '/';
        }
        wp_safe_redirect( untrailingslashit( (string) WP_HOME ) . $path, 301 );
        exit;
    }

    /**
     * Pretty collection and brand URLs reuse their landing WP page. A blank login, register,
     * account, cart, collections, or brands page renders its module so a new page works before
     * the merchant adds a shortcode. A page with content, a builder layout, or its own Lesuto
     * module is never replaced.
     */
    public function filter_pretty_url_content( string $content ): string {
        if ( is_admin() ) {
            return $content;
        }
        $slug = sanitize_title( (string) get_query_var( 'lesuto_collection_slug', '' ) );
        if ( $slug !== '' ) {
            return (string) do_shortcode( '[lesuto_collections]' );
        }
        $brand = sanitize_title( (string) get_query_var( 'lesuto_brand_slug', '' ) );
        if ( $brand !== '' ) {
            return (string) do_shortcode( '[lesuto_brands]' );
        }
        if ( ! is_page() || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        $post = get_post();
        if ( ! $post instanceof \WP_Post ) {
            return $content;
        }
        $defs = Lesuto_Settings::get_page_definitions();
        $key  = Lesuto_Page_State::autofill_key_for( $post, $defs );
        if ( $key === '' || ! isset( $defs[ $key ] ) ) {
            return $content;
        }
        if ( Lesuto_Page_State::has_module( $post, $defs[ $key ] ) || ! Lesuto_Page_State::is_blank( $post ) ) {
            return $content;
        }
        $shortcode = Lesuto_Settings::build_shortcode( $key );
        return $shortcode !== '' ? (string) do_shortcode( $shortcode ) : $content;
    }

    /**
     * Query vars used by pretty product / collection / order URLs.
     */
    public function register_query_vars( array $vars ): array {
        $vars[] = 'lesuto_order_code';
        $vars[] = 'lesuto_product_slug';
        $vars[] = 'lesuto_collection_slug';
        $vars[] = 'lesuto_brand_slug';
        return $vars;
    }

    /**
     * Pretty URLs for product, collection, and brand views. Bases and on/off switches are
     * merchant settings (Pages tab, Permalinks); see Lesuto_Routes.
     * Merchant-specific paths (e.g. home-plan query URLs) belong in host mu-plugins.
     */
    public function register_rewrites(): void {
        Lesuto_Routes::register_rewrites();
    }

    /**
     * Default SDK routing for any WordPress host. Override per site with
     * `lesuto_chameleon_sdk_routing` or lesuto_search_page_path. Product, collection, and brand
     * paths come from the Permalinks settings.
     *
     * @return array<string, string>
     */
    public static function sdk_routing(): array {
        $search = (string) get_option( 'lesuto_search_page_path', '' );
        if ( $search === '' ) {
            $search = '/search';
        }
        $routing = [
            'cart-page'       => '/cart',
            'checkout-page'   => '/checkout',
            'account-page'    => '/account',
            'login-page'      => self::commerce_page_path( 'login', '/sign-in' ),
            'register-page'   => self::commerce_page_path( 'register', '/register' ),
            'forgot-password-page' => self::commerce_page_path( 'forgot-password', '/forgot-password' ),
            'reset-password-page'  => self::commerce_page_path( 'reset-password', '/reset-password' ),
            'verify-email-page'    => self::commerce_page_path( 'verify-email', '/verify-email' ),
            'logout-page'     => self::commerce_page_path( 'logout', '/logout' ),
            'track-order-page' => self::commerce_page_path( 'track-order', '/track-order' ),
            'order-page'      => '/account/orders/:code',
            'search-page'     => $search,
            'favorites-page'  => self::commerce_page_path( 'wishlist', self::commerce_page_path( 'favorites', '/wishlist' ) ),
        ];
        // product-page, collection-page, brand-page come from the merchant's permalink settings.
        $routing = array_merge( Lesuto_Routes::sdk_entries(), $routing );
        return apply_filters( 'lesuto_chameleon_sdk_routing', $routing );
    }

    /**
     * Collection URL template, or '' when the collections route is switched off. Override with
     * lesuto_collection_page_path or the lesuto_chameleon_sdk_routing filter. Per-slug WordPress
     * pages win at runtime.
     */
    public static function collection_page_path(): string {
        $custom = self::sanitize_collection_href_path( (string) get_option( 'lesuto_collection_page_path', '' ) );
        if ( $custom !== '' && str_contains( $custom, ':slug' ) ) {
            return $custom;
        }
        return Lesuto_Routes::enabled( 'collection' ) ? '/' . Lesuto_Routes::base( 'collection' ) . '/:slug' : '';
    }

    /**
     * Drop collection hrefs that would leave the site (protocol-relative, off-origin, javascript).
     */
    private static function sanitize_collection_href_path( string $href ): string {
        $raw = trim( $href );
        if ( $raw === '' || strlen( $raw ) > 512 ) {
            return '';
        }
        if ( preg_match( '/^(?:javascript|data|vbscript):/i', $raw ) ) {
            return '';
        }
        if ( str_starts_with( $raw, '//' ) || str_contains( $raw, '\\' ) ) {
            return '';
        }
        if ( preg_match( '/[<>"\'\s]/', $raw ) ) {
            return '';
        }
        if ( preg_match( '#^https?://#i', $raw ) ) {
            $parts = wp_parse_url( $raw );
            if ( ! is_array( $parts ) ) {
                return '';
            }
            $host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
            $home = wp_parse_url( home_url(), PHP_URL_HOST );
            if ( $host === '' || ! is_string( $home ) || strtolower( $home ) !== $host ) {
                return '';
            }
            $path  = isset( $parts['path'] ) && is_string( $parts['path'] ) ? $parts['path'] : '/';
            $query = isset( $parts['query'] ) && is_string( $parts['query'] ) ? '?' . $parts['query'] : '';
            $raw   = $path . $query;
        }
        if ( ! str_starts_with( $raw, '/' ) || str_starts_with( $raw, '//' ) || str_contains( $raw, '://' ) ) {
            return '';
        }
        return $raw;
    }

    /**
     * @param mixed $map
     * @return array<string, string>
     */
    private static function sanitize_collection_href_map( $map ): array {
        if ( ! is_array( $map ) ) {
            return [];
        }
        $clean = [];
        foreach ( $map as $slug => $href ) {
            $key  = sanitize_title( (string) $slug );
            $path = self::sanitize_collection_href_path( is_string( $href ) ? $href : '' );
            if ( $key !== '' && $path !== '' ) {
                $clean[ $key ] = $path;
            }
        }
        return $clean;
    }

    public function bust_collection_href_cache(): void {
        delete_transient( 'lesuto_sdk_collection_hrefs' );
    }

    /**
     * Collection slug → this site's page path (assigned pages, then matching page slugs).
     *
     * @return array<string, string>
     */
    public static function collection_href_map(): array {
        // Permalinks carry the language folder of the request that builds them (/th/...), so the
        // cache holds one full-path map per language. Full paths keep SDK builds that predate
        // data-base-path working; newer builds leave a path already under the base alone.
        $lang   = Lesuto_SDK_Host::language_cache_key();
        $cached = get_transient( 'lesuto_sdk_collection_hrefs' );
        $cached = is_array( $cached ) ? $cached : [];
        $entry  = $cached[ $lang ] ?? null;
        if ( is_array( $entry ) && is_array( $entry['map'] ?? null ) && time() - (int) ( $entry['at'] ?? 0 ) < 5 * MINUTE_IN_SECONDS ) {
            return self::sanitize_collection_href_map( $entry['map'] );
        }
        $reserved = Lesuto_Routes::reserved_slugs();
        $map      = [];
        $assignments = class_exists( 'Lesuto_Settings' ) ? Lesuto_Settings::get_page_collection_map() : [];
        if ( is_array( $assignments ) ) {
            foreach ( $assignments as $page_key => $col_slug ) {
                $col_slug = sanitize_title( (string) $col_slug );
                if ( $col_slug === '' ) {
                    continue;
                }
                // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                $pages = get_posts( [
                    'post_type'   => 'page',
                    'post_status' => 'publish',
                    'numberposts' => 1,
                    'meta_key'    => '_lesuto_page_type',
                    'meta_value'  => sanitize_key( (string) $page_key ),
                ] );
                // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                if ( ! empty( $pages ) && $pages[0] instanceof \WP_Post ) {
                    $path = self::permalink_path( (int) $pages[0]->ID );
                    if ( $path !== '' ) {
                        $map[ $col_slug ] = $path;
                    }
                }
            }
        }
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $meta_pages = get_posts( [
            'post_type'   => 'page',
            'post_status' => 'publish',
            'numberposts' => 200,
            'meta_key'    => '_lesuto_collection_slug',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        foreach ( $meta_pages as $page ) {
            if ( ! $page instanceof \WP_Post ) {
                continue;
            }
            $col_slug = sanitize_title( (string) get_post_meta( $page->ID, '_lesuto_collection_slug', true ) );
            if ( $col_slug === '' || isset( $map[ $col_slug ] ) ) {
                continue;
            }
            $path = self::permalink_path( (int) $page->ID );
            if ( $path !== '' ) {
                $map[ $col_slug ] = $path;
            }
        }
        $named = get_posts( [
            'post_type'   => 'page',
            'post_status' => 'publish',
            'numberposts' => 300,
            'orderby'     => 'menu_order',
            'order'       => 'ASC',
        ] );
        foreach ( $named as $page ) {
            if ( ! $page instanceof \WP_Post ) {
                continue;
            }
            $slug = sanitize_title( (string) $page->post_name );
            if ( $slug === '' || isset( $map[ $slug ] ) || in_array( $slug, $reserved, true ) ) {
                continue;
            }
            $path = self::permalink_path( (int) $page->ID );
            if ( $path !== '' ) {
                $map[ $slug ] = $path;
            }
        }
        $map = self::sanitize_collection_href_map( apply_filters( 'lesuto_chameleon_collection_hrefs', $map ) );
        // Keep other languages' fresh entries; drop expired ones and the old single-map format.
        $now = time();
        $all = array_filter(
            $cached,
            static fn( $e ) => is_array( $e ) && is_array( $e['map'] ?? null ) && $now - (int) ( $e['at'] ?? 0 ) < 5 * MINUTE_IN_SECONDS
        );
        $all[ $lang ] = [ 'at' => $now, 'map' => $map ];
        set_transient( 'lesuto_sdk_collection_hrefs', $all, 5 * MINUTE_IN_SECONDS );
        return $map;
    }

    /**
     * Public path for a Lesuto commerce page (Hub shopper auth, not wp-login.php).
     */
    public static function commerce_page_path( string $page_key, string $fallback ): string {
        $ids = get_option( 'lesuto_created_page_ids', [] );
        if ( is_array( $ids ) ) {
            foreach ( $ids as $id ) {
                $id = (int) $id;
                if ( $id < 1 ) {
                    continue;
                }
                if ( get_post_meta( $id, '_lesuto_page_type', true ) !== $page_key ) {
                    continue;
                }
                $path = self::permalink_path( $id );
                if ( $path !== '' ) {
                    return $path;
                }
            }
        }

        if ( class_exists( 'Lesuto_Settings' ) ) {
            $defs = Lesuto_Settings::get_page_definitions();
            $slug = isset( $defs[ $page_key ]['default_slug'] ) ? (string) $defs[ $page_key ]['default_slug'] : '';
            if ( $slug !== '' ) {
                $page = get_page_by_path( $slug );
                if ( $page ) {
                    $path = self::permalink_path( (int) $page->ID );
                    if ( $path !== '' ) {
                        return $path;
                    }
                }
                return '/' . ltrim( $slug, '/' );
            }
        }

        return $fallback;
    }

    private static function permalink_path( int $post_id ): string {
        $permalink = get_permalink( $post_id );
        if ( ! is_string( $permalink ) || $permalink === '' ) {
            return '';
        }
        $path = wp_parse_url( $permalink, PHP_URL_PATH );
        if ( ! is_string( $path ) || $path === '' ) {
            return '';
        }
        $trimmed = rtrim( $path, '/' );
        return $trimmed === '' ? '/' : $trimmed;
    }

    /**
     * True when WordPress serves product detail pages at a pretty path (route on or custom pattern).
     */
    public static function has_product_route(): bool {
        $routing = self::sdk_routing();
        return (string) ( $routing['product-page'] ?? '' ) !== '';
    }

    /**
     * Build a product URL from the active SDK routing pattern.
     */
    public static function resolve_product_url( string $slug ): string {
        $slug = sanitize_title( $slug );
        if ( $slug === '' ) {
            return home_url( '/' );
        }
        $routing = self::sdk_routing();
        $pattern = (string) ( $routing['product-page'] ?? '' );
        if ( $pattern === '' ) {
            // Product route is switched off: link to the shop with the product slug as a query arg.
            return add_query_arg( 'product', rawurlencode( $slug ), home_url( '/' ) );
        }
        $path    = str_replace( ':slug', rawurlencode( $slug ), $pattern );
        if ( str_contains( $path, '?' ) ) {
            return home_url( '/' . ltrim( $path, '/' ) );
        }
        return user_trailingslashit( home_url( '/' . ltrim( $path, '/' ) ) );
    }

    /**
     * WordPress wpautop wraps shortcodes in <p> tags and breaks Chameleon layouts.
     */
    public function unautop_chameleon_shortcodes( string $content ): string {
        if ( is_admin() || ! is_singular( 'page' ) ) {
            return $content;
        }
        if ( strpos( $content, '[lesuto_' ) === false && strpos( $content, '[chameleon_' ) === false ) {
            return $content;
        }
        return (string) shortcode_unautop( $content );
    }

    public function disable_wpautop_on_chameleon_pages(): void {
        if ( ! is_singular( 'page' ) ) {
            return;
        }
        $post = get_post();
        $body = $post ? (string) $post->post_content : '';
        if ( ! $post || ( strpos( $body, '[lesuto_' ) === false && strpos( $body, '[chameleon_' ) === false ) ) {
            return;
        }
        remove_filter( 'the_content', 'wpautop' );
        remove_filter( 'the_content', 'shortcode_unautop' );
    }

    private function maybe_flush_rewrites(): void {
        // Catalog routes plus the sitemap rules' own version: a changed rule set flushes once.
        $signature = Lesuto_Routes::rewrite_signature() . '|sitemap-' . Lesuto_Sitemap::REWRITE_VERSION;
        if ( (string) get_option( 'lesuto_rewrite_version', '' ) === $signature ) {
            return;
        }
        flush_rewrite_rules( false );
        update_option( 'lesuto_rewrite_version', $signature );
    }

    /**
     * Enqueue frontend assets whenever a site key is configured.
     *
     * Nav Hub Login / Cart chrome, the SSO hook, shopping assistant, and
     * footer Chameleon pill render on every page, so the SDK must load
     * site-wide (not only on shortcode pages).
     */
    public function enqueue_assets(): void {
        if ( ! Lesuto_Settings::get_site_key() ) {
            return;
        }

        if ( ! apply_filters( 'lesuto_chameleon_load_assets', true ) ) {
            return;
        }

        add_action( 'wp_head', [ $this, 'output_platform_meta' ], 2 );

        wp_enqueue_style(
            'lesuto-chameleon-commerce',
            LESUTO_PLUGIN_URL . 'assets/css/chameleon-wp.css',
            [],
            LESUTO_VERSION
        );

        // Promo tile geometry for the server-rendered first paint. Synced from shared/promo-tiles.css.
        wp_enqueue_style(
            'lesuto-chameleon-promo-tiles',
            LESUTO_PLUGIN_URL . 'assets/css/chameleon-promo-tiles.css',
            [ 'lesuto-chameleon-commerce' ],
            LESUTO_VERSION
        );

        wp_enqueue_script(
            'lesuto-chameleon-commerce',
            LESUTO_PLUGIN_URL . 'assets/js/chameleon-wp.js',
            [],
            LESUTO_VERSION,
            true
        );

        // The SDK boots from the connected store; on a brand website it switches to the
        // visitor's country store itself (chameleon-modules shared/brand-site.ts).
        $channel_token = Lesuto_API::site_channel_token();
        $site_key      = Lesuto_Settings::get_site_key();
        wp_enqueue_script(
            Lesuto_Resource_Hints::SDK_HANDLE,
            esc_url_raw( Lesuto_Resource_Hints::sdk_script_url() ),
            [],
            LESUTO_VERSION,
            [ 'strategy' => 'defer', 'in_footer' => true ]
        );
        // Preload the script and preconnect its hosts from <head>; it still runs deferred.
        Lesuto_Resource_Hints::register();
        add_filter( 'script_loader_tag', function( $tag, $handle ) use ( $channel_token, $site_key ) {
            if ( 'lesuto-sdk' !== $handle ) {
                return $tag;
            }
            $routing = self::sdk_routing();
            $extra = '';
            if ( $site_key ) {
                $extra .= ' data-site-key="' . esc_attr( $site_key ) . '"';
            } else {
                $extra .= ' data-channel-token="' . esc_attr( $channel_token ) . '"';
            }
            $country = Lesuto_Country::detect();
            if ( $country !== '' ) {
                $extra .= ' data-country="' . esc_attr( $country ) . '"';
            }
            $extra .= ' data-require-auth-for-favorites="true"';
            $auth_flow = apply_filters( 'lesuto_sdk_auth_flow', 'login-page' );
            if ( $auth_flow === 'login-page' || $auth_flow === 'sso' ) {
                $extra .= ' data-auth-flow="' . esc_attr( $auth_flow ) . '"';
            }
            foreach ( $routing as $attr => $path ) {
                if ( is_string( $path ) && $path !== '' ) {
                    $extra .= ' data-' . esc_attr( $attr ) . '="' . esc_attr( $path ) . '"';
                }
            }
            // Language home (/th/ on translated pages) and whether <html lang> is the shopper's language.
            $extra .= Lesuto_SDK_Host::script_attributes();
            return str_replace( ' src=', $extra . ' src=', $tag );
        }, 10, 2 );

        // Allow all SDK modules in WordPress — the deployment config's enabledModules
        // may be restrictive (e.g. only product-grid + cart). WordPress shortcodes
        // should always render their SDK modules regardless.
        // Do not force cart position=page: that would override drawer instances
        // used by the site-wide nav cart-trigger.
        $href_map = self::collection_href_map();
        $href_js  = wp_json_encode( $href_map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $href_js ) ) {
            $href_js = '{}';
        }
        wp_add_inline_script( 'lesuto-sdk', '
            window.__chameleonAllowAllModules = true;
            window.__chameleonCollectionHrefs = ' . $href_js . ';
            document.addEventListener("chameleon:ready", function() {
                if (window.__chameleon__) {
                    window.__chameleon__.enabledModules = [];
                    window.__chameleon__.moduleConfig = window.__chameleon__.moduleConfig || {};
                }
            });
        ', 'before' );

        // Inline CSS for per-module theme overrides from deployment config.
        $overrides = get_option( 'lesuto_module_theme_overrides', [] );
        if ( ! empty( $overrides ) && is_array( $overrides ) ) {
            // Generated from shared/contracts/theme-css-vars.ts (scripts/sync-theme-css-vars.mjs).
            $mapping   = Lesuto_Theme_Css_Vars::MODULE_OVERRIDE_VARS;
            $css_parts = [];
            foreach ( $overrides as $module_id => $theme ) {
                if ( ! is_array( $theme ) ) {
                    continue;
                }
                $selector = '[data-chameleon="' . esc_attr( $module_id ) . '"]';
                $vars     = [];
                foreach ( $mapping as $key => $var ) {
                    if ( ! empty( $theme[ $key ] ) && is_string( $theme[ $key ] ) ) {
                        $color = self::sanitize_theme_css_color( $theme[ $key ] );
                        if ( $color ) {
                            $vars[] = $var . ': ' . $color . ';';
                        }
                    }
                }
                if ( ! empty( $vars ) ) {
                    $css_parts[] = $selector . ' { ' . implode( ' ', $vars ) . ' }';
                }
                if ( ! empty( $theme['customCss'] ) && is_string( $theme['customCss'] ) ) {
                    $custom = self::sanitize_theme_custom_css( $theme['customCss'] );
                    if ( $custom !== '' ) {
                        $css_parts[] = '/* ' . esc_attr( $module_id ) . ' custom */ ' . $custom;
                    }
                }
            }
            if ( ! empty( $css_parts ) ) {
                wp_add_inline_style( 'lesuto-chameleon-commerce', implode( "\n", $css_parts ) );
            }
        }

        // Load theme from deployment config (saved on connect/reconnect)
        $theme_data = get_option( 'lesuto_theme', null );

        $module_config = get_option( 'lesuto_module_config', [] );

        $enabled_modules = get_option( 'lesuto_enabled_modules', [] );
        $page_rules      = get_option( 'lesuto_page_rules', [] );

        wp_localize_script( 'lesuto-chameleon-commerce', 'lesutoConfig', [
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'lesuto_nonce' ),
            'siteKey'         => Lesuto_Settings::get_site_key(),
            'apiUrl'          => Lesuto_API::get_api_url(),
            'channelToken'    => Lesuto_API::get_channel_token(),
            'showHubPromo'    => (bool) get_option( 'lesuto_show_hub_promo', false ),
            'hubUrl'          => esc_url_raw( get_option( 'lesuto_hub_url', 'https://hub.lesuto.com' ) ),
            'detectedCountry' => Lesuto_Country::detect_geo(),
            'theme'           => $theme_data ?: null,
            'showThemeDemo'   => (bool) ( $module_config['showThemeDemo'] ?? false ),
            'enabledModules'  => $enabled_modules ?: [],
            'moduleConfig'    => $module_config ?: new \stdClass(),
            'pageRules'       => $page_rules ?: [],
            'routes'          => Lesuto_Routes::js_config(),
        ] );
    }

    /**
     * Output platform meta tag for Chameleon detection.
     *
     * Emits `<meta name="chameleon-platform" content="wordpress" data-version="X">`
     * so the Chrome Toolkit can detect Chameleon-powered WordPress sites
     * and show a "Powered by Lesuto Chameleon" badge in its popup.
     * The plugin version is included so the toolkit can warn about
     * out-of-date installations.
     */
    public function output_platform_meta(): void {
        echo '<meta name="chameleon-platform" content="wordpress" data-version="' . esc_attr( LESUTO_VERSION ) . '">' . "\n";
    }

    /**
     * Every rewrite rule the plugin adds on init. WordPress runs the activation hook after init,
     * so none of those init callbacks ran in the activation request; activate() calls this so the
     * flush there stores the whole set (catalog routes, RSS, sitemaps, shopper aliases).
     */
    public static function register_all_rewrites(): void {
        Lesuto_Routes::register_rewrites();
        Lesuto_Rss::instance()->register_feed();
        Lesuto_Sitemap::register_public_rewrites();
        Lesuto_Storefront::instance()->register_shopper_alias_rewrites();
    }

    public function activate(): void {
        self::maybe_migrate_lcc_option_keys();
        self::maybe_backfill_empty_lesuto_from_lcc();
        Lesuto_Routes::maybe_migrate();
        self::register_all_rewrites();
        flush_rewrite_rules();
        self::maybe_preserve_existing_optins();
        self::maybe_migrate_shortcode_prefix();
        // Never record the rewrite version here. The next request runs every init hook (this
        // plugin's and any other plugin's) and maybe_flush_rewrites() then flushes once more after
        // wp_loaded, so a rule added on init is stored even if it is missing from the list above.
        delete_option( 'lesuto_rewrite_version' );

        // Schedule cache cleanup
        if ( ! wp_next_scheduled( 'lesuto_cache_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'lesuto_cache_cleanup' );
        }
    }

    /**
     * One-time marker so older implicit Hub-promo / credit defaults are not
     * reapplied. Public Hub promo and Powered-by credit stay off until an
     * administrator checks the matching setting.
     */
    public static function maybe_preserve_existing_optins(): void {
        if ( (string) get_option( 'lesuto_optin_migrated', '' ) === '1.0.53' ) {
            return;
        }
        update_option( 'lesuto_optin_migrated', '1.0.53' );
    }

    /**
     * Rewrite published [chameleon_*] tags to [lesuto_*] in post content,
     * excerpts, post meta, and options. WordPress.org requires a unique
     * shortcode prefix. Sites we control are migrated in place.
     */
    public static function rewrite_shortcode_prefix( string $text ): string {
        if ( $text === '' ) {
            return $text;
        }
        if ( strpos( $text, '[chameleon_' ) === false && strpos( $text, '[/chameleon_' ) === false ) {
            return $text;
        }
        return str_replace(
            array( '[chameleon_', '[/chameleon_' ),
            array( '[lesuto_', '[/lesuto_' ),
            $text
        );
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function rewrite_shortcode_prefix_value( $value ) {
        if ( is_string( $value ) ) {
            if ( is_serialized( $value ) ) {
                $un = maybe_unserialize( $value );
                if ( $un !== $value ) {
                    return maybe_serialize( self::rewrite_shortcode_prefix_value( $un ) );
                }
            }
            return self::rewrite_shortcode_prefix( $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $key => $item ) {
                $value[ $key ] = self::rewrite_shortcode_prefix_value( $item );
            }
            return $value;
        }
        if ( is_object( $value ) ) {
            foreach ( get_object_vars( $value ) as $key => $item ) {
                $value->{$key} = self::rewrite_shortcode_prefix_value( $item );
            }
            return $value;
        }
        return $value;
    }

    /**
     * Copy lcc_* options and post meta to lesuto_* once so connected stores keep Site Keys.
     */
    public static function maybe_migrate_lcc_option_keys(): void {
        $copied = (string) get_option( 'lesuto_lcc_keys_migrated', '' ) === '1';
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s",
                $wpdb->esc_like( 'lcc_' ) . '%',
                $wpdb->esc_like( '_transient' ) . '%',
                $wpdb->esc_like( '_site_transient' ) . '%'
            )
        );
        if ( ! $copied && is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $name = (string) $row->option_name;
                if ( strpos( $name, 'lcc_' ) !== 0 ) {
                    continue;
                }
                $new = 'lesuto_' . substr( $name, 4 );
                if ( get_option( $new, '__lesuto_missing__' ) === '__lesuto_missing__' ) {
                    add_option( $new, maybe_unserialize( $row->option_value ) );
                }
            }
            $wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_lesuto_page_type' WHERE meta_key = '_lcc_page_type'" );
            $wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_lesuto_type_code' WHERE meta_key = '_lcc_type_code'" );
            update_option( 'lesuto_lcc_keys_migrated', '1' );
        }
        self::maybe_backfill_empty_lesuto_from_lcc();
        if ( (string) get_option( 'lesuto_lcc_keys_deleted', '' ) === '1' ) {
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            return;
        }
        $deleted = 0;
        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $name = (string) $row->option_name;
                if ( strpos( $name, 'lcc_' ) !== 0 ) {
                    continue;
                }
                delete_option( $name );
                $deleted++;
            }
        }
        if ( $deleted > 0 ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( sprintf( 'Lesuto Chameleon: deleted %d leftover lcc_* options after migrate.', $deleted ) );
        }
        update_option( 'lesuto_lcc_keys_deleted', '1' );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * If migrate already ran but left empty lesuto_* keys, copy from leftover lcc_*.
     */
    public static function maybe_backfill_empty_lesuto_from_lcc(): void {
        $keys = [ 'site_key', 'channel_token', 'api_url', 'webhook_secret', 'webhook_id' ];
        foreach ( $keys as $suffix ) {
            $new = get_option( 'lesuto_' . $suffix, '' );
            $old = get_option( 'lcc_' . $suffix, '' );
            if ( ( $new === '' || $new === false ) && $old !== '' && $old !== false ) {
                update_option( 'lesuto_' . $suffix, $old );
            }
        }
    }

    public static function maybe_migrate_shortcode_prefix(): void {
        if ( (string) get_option( 'lesuto_shortcode_prefix_migrated', '' ) === 'lesuto' ) {
            return;
        }
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-time shortcode prefix migration
        $wpdb->query(
            "UPDATE {$wpdb->posts} SET post_content = REPLACE(REPLACE(post_content, '[chameleon_', '[lesuto_'), '[/chameleon_', '[/lesuto_') WHERE post_content LIKE '%[chameleon_%' OR post_content LIKE '%[/chameleon_%'"
        );
        $wpdb->query(
            "UPDATE {$wpdb->posts} SET post_excerpt = REPLACE(REPLACE(post_excerpt, '[chameleon_', '[lesuto_'), '[/chameleon_', '[/lesuto_') WHERE post_excerpt LIKE '%[chameleon_%' OR post_excerpt LIKE '%[/chameleon_%'"
        );
        $meta_rows = $wpdb->get_results(
            "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE '%[chameleon_%' OR meta_value LIKE '%[/chameleon_%'"
        );
        foreach ( $meta_rows as $row ) {
            $next = self::rewrite_shortcode_prefix_value( $row->meta_value );
            if ( $next !== $row->meta_value ) {
                $wpdb->update(
                    $wpdb->postmeta,
                    array( 'meta_value' => is_string( $next ) ? $next : maybe_serialize( $next ) ),
                    array( 'meta_id' => (int) $row->meta_id )
                );
            }
        }
        $option_rows = $wpdb->get_results(
            "SELECT option_id, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' AND (option_value LIKE '%[chameleon_%' OR option_value LIKE '%[/chameleon_%')"
        );
        foreach ( $option_rows as $row ) {
            $next = self::rewrite_shortcode_prefix_value( $row->option_value );
            if ( $next !== $row->option_value ) {
                $wpdb->update(
                    $wpdb->options,
                    array( 'option_value' => is_string( $next ) ? $next : maybe_serialize( $next ) ),
                    array( 'option_id' => (int) $row->option_id )
                );
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        update_option( 'lesuto_shortcode_prefix_migrated', 'lesuto' );
    }

    public function deactivate(): void {
        wp_clear_scheduled_hook( 'lesuto_cache_cleanup' );
        wp_clear_scheduled_hook( 'lcc_cache_cleanup' );
        wp_clear_scheduled_hook( 'lesuto_sync_catalog_nav' );
        wp_clear_scheduled_hook( 'lcc_sync_catalog_nav' );
        // flush_rewrite_rules() here would rebuild the rules WITH this plugin's rules, because
        // register_rewrites() already ran on init in this same request. Dropping the stored
        // rules makes WordPress rebuild them on the next request without the plugin, so real
        // pages under /collections/ and friends are served immediately.
        delete_option( 'rewrite_rules' );
        // Reactivation must flush again (maybe_flush_rewrites compares this to rewrite_signature()).
        delete_option( 'lesuto_rewrite_version' );
    }
}

// Boot the plugin
Lesuto_Chameleon_Commerce::instance();
