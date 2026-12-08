<?php
/**
 * Lesuto Chameleon Commerce — Settings Page
 *
 * WordPress admin settings for configuring the Lesuto connection.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Lesuto_Settings {

    private static $instance = null;

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_menu_icon' ] );
        add_action( 'wp_ajax_lesuto_connect', [ $this, 'ajax_connect' ] );
        add_action( 'wp_ajax_lesuto_verify_domain', [ $this, 'ajax_verify_domain' ] );
        add_action( 'wp_ajax_lesuto_purge_cache', [ $this, 'ajax_purge_cache' ] );
        add_action( 'wp_ajax_lesuto_create_pages', [ $this, 'ajax_create_pages' ] );
        add_action( 'wp_ajax_lesuto_sync_command_center_pages', [ $this, 'ajax_sync_command_center_pages' ] );
        add_action( 'wp_ajax_lesuto_update_page_config', [ $this, 'ajax_update_page_config' ] );
        Lesuto_Pages_UI::init();
        add_action( 'admin_notices', [ $this, 'permalink_structure_notice' ] );
    }

    public function permalink_structure_notice(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $structure = (string) get_option( 'permalink_structure' );
        if ( $structure !== '' ) {
            return;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && strpos( (string) $screen->id, 'lesuto' ) === false && $screen->id !== 'plugins' ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        echo esc_html__( 'Lesuto product and collection URLs need pretty permalinks. Plain (empty) permalinks break /product/ and /collections/ routes. Dated permalinks are fine.', 'lesuto-chameleon-commerce' );
        echo ' <a href="' . esc_url( admin_url( 'options-permalink.php' ) ) . '">';
        echo esc_html__( 'Open permalinks', 'lesuto-chameleon-commerce' );
        echo '</a></p></div>';
    }

    /**
     * Get the configured site key.
     */
    public static function get_site_key(): string {
        return get_option( 'lesuto_site_key', '' );
    }

    /**
     * Check if the plugin is connected.
     */
    public static function is_connected(): bool {
        return ! empty( get_option( 'lesuto_channel_token', '' ) );
    }

    public static function admin_page_url(): string {
        return admin_url( 'admin.php?page=lesuto-chameleon-commerce' );
    }

    /**
     * Add the settings menu item.
     */
    public function add_menu(): void {
        $capability = 'manage_options';
        $slug       = 'lesuto-chameleon-commerce';

        add_menu_page(
            __( 'Lesuto Commerce', 'lesuto-chameleon-commerce' ),
            __( 'Lesuto', 'lesuto-chameleon-commerce' ),
            $capability,
            $slug,
            [ $this, 'render_page' ],
            LESUTO_PLUGIN_URL . 'assets/lesuto-admin-menu-icon.svg',
            58
        );

        add_submenu_page(
            $slug,
            __( 'Lesuto Commerce', 'lesuto-chameleon-commerce' ),
            __( 'Commerce', 'lesuto-chameleon-commerce' ),
            $capability,
            $slug,
            [ $this, 'render_page' ]
        );
    }

    /**
     * Register settings.
     */
    public function register_settings(): void {
        register_setting( 'lesuto_settings', 'lesuto_site_key', [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_api_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => 'https://api.lesuto.com/api/v3/wordpress/graphql',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_sdk_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => Lesuto_Sdk_Script_Url::DEFAULT_BASE_URL,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_hub_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => 'https://hub.lesuto.com',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_ios_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => 'https://apps.apple.com/app/lesuto-hub/id6761260825',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_android_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => 'https://play.google.com/store/apps/details?id=com.lesuto.hub',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_emit_organization_json_ld', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_cache_ttl', [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 300,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_products_per_page', [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 12,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_enable_store_chrome', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ] );
        foreach ( [
            'lesuto_show_header_search',
            'lesuto_show_nav_login',
            'lesuto_show_nav_cart',
        ] as $chrome_option ) {
            register_setting( 'lesuto_settings', $chrome_option, [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => true,
            ] );
        }
        foreach ( [
            'lesuto_show_shopping_assistant',
            'lesuto_show_footer_newsletter',
            'lesuto_show_hub_app_cta',
        ] as $widget_option ) {
            register_setting( 'lesuto_settings', $widget_option, [
                'type'              => 'boolean',
                'sanitize_callback' => 'rest_sanitize_boolean',
                'default'           => false,
            ] );
        }
        register_setting( 'lesuto_settings', 'lesuto_show_footer_strip', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => true,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_module_max_width', [
            'type'              => 'string',
            'sanitize_callback' => [ self::class, 'sanitize_css_length' ],
            'default'           => '',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_module_side_padding', [
            'type'              => 'string',
            'sanitize_callback' => [ self::class, 'sanitize_css_length' ],
            'default'           => '',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_show_hub_promo', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_show_powered_by_pill', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_show_cookie_banner', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_blog_sync_enabled', [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '1',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_type_nav_parents', [
            'type'              => 'string',
            'sanitize_callback' => [ $this, 'sanitize_type_nav_parents' ],
            'default'           => '',
        ] );
        register_setting( 'lesuto_settings', 'lesuto_enable_rss', [
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => true,
        ] );
        register_setting( 'lesuto_settings', 'lesuto_default_country', [
            'type'              => 'string',
            'sanitize_callback' => [ self::class, 'sanitize_country_code' ],
            'default'           => '',
        ] );
    }

    /**
     * Two-letter shopping country, or empty for Geo-IP / auto.
     */
    public static function sanitize_country_code( $value ): string {
        $code = strtoupper( sanitize_text_field( (string) $value ) );
        if ( $code === 'UK' ) {
            $code = 'GB';
        }
        if ( preg_match( '/^[A-Z]{2}$/', $code ) && $code !== 'XX' && $code !== 'T1' ) {
            return $code;
        }
        return '';
    }

    /**
     * True when a third-party cookie banner plugin is active.
     */
    public static function competing_cookie_plugin_active(): bool {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            $plugin_php = ABSPATH . 'wp-admin/includes/plugin.php';
            if ( is_readable( $plugin_php ) ) {
                require_once $plugin_php;
            }
        }
        if ( ! function_exists( 'is_plugin_active' ) ) {
            return defined( 'CMPLZ_VERSION' )
                || defined( 'CLI_PLUGIN_URL' )
                || defined( 'COOKIEBOT_VERSION' )
                || defined( 'MOOVE_GDPR_VERSION' );
        }
        $slugs = [
            'complianz-gdpr/complianz-gpdr.php',
            'complianz-gdpr/complianz-gdpr.php',
            'cookie-law-info/cookie-law-info.php',
            'cookiebot/cookiebot.php',
            'gdpr-cookie-compliance/moove-gdpr.php',
        ];
        foreach ( $slugs as $slug ) {
            if ( is_plugin_active( $slug ) ) {
                return true;
            }
        }
        return defined( 'CMPLZ_VERSION' )
            || defined( 'CLI_PLUGIN_URL' )
            || defined( 'COOKIEBOT_VERSION' )
            || defined( 'MOOVE_GDPR_VERSION' );
    }

    /**
     * Catalog type menu codes from checkboxes or a leftover comma string.
     */
    public function sanitize_type_nav_parents( $value ): string {
        if ( is_array( $value ) ) {
            $codes = [];
            foreach ( $value as $code ) {
                $code = sanitize_title( (string) $code );
                if ( $code !== '' ) {
                    $codes[] = $code;
                }
            }
            return implode( ',', array_values( array_unique( $codes ) ) );
        }
        if ( ! is_string( $value ) ) {
            return '';
        }
        return sanitize_text_field( $value );
    }

    /**
     * wp-admin menu icons are a 20x20 square. The chameleon lives on a square
     * SVG (`lesuto-admin-menu-icon.svg`). Core still adds top padding and
     * dims inactive custom images; clear those so the mark fills the slot.
     */
    public function enqueue_admin_menu_icon(): void {
        wp_register_style( 'lesuto-admin-menu', false, [], LESUTO_VERSION );
        wp_enqueue_style( 'lesuto-admin-menu' );
        wp_add_inline_style(
            'lesuto-admin-menu',
            '#adminmenu #toplevel_page_lesuto-chameleon-commerce .wp-menu-image img{'
            . 'padding:0;margin:0;opacity:1'
            . '}'
        );
    }

    /**
     * Enqueue admin scripts only on our settings page.
     */
    public function enqueue_admin_scripts( string $hook ): void {
        if ( 'toplevel_page_lesuto-chameleon-commerce' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'lesuto-admin',
            LESUTO_PLUGIN_URL . 'assets/css/chameleon-admin.css',
            [],
            LESUTO_VERSION
        );

        wp_enqueue_script(
            'lesuto-admin',
            LESUTO_PLUGIN_URL . 'assets/js/chameleon-admin.js',
            [ 'jquery' ],
            LESUTO_VERSION,
            true
        );

        wp_localize_script( 'lesuto-admin', 'lesutoAdmin', [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'lesuto_nonce' ),
            'i18n'    => [
                'connecting'   => __( 'Connecting...', 'lesuto-chameleon-commerce' ),
                'connect'      => __( 'Connect', 'lesuto-chameleon-commerce' ),
                'reconnect'    => __( 'Reconnect', 'lesuto-chameleon-commerce' ),
                'connected'    => __( 'Connected to Lesuto successfully!', 'lesuto-chameleon-commerce' ),
                'failed'       => __( 'Failed', 'lesuto-chameleon-commerce' ),
                'cachePurged'  => __( 'Cache purged', 'lesuto-chameleon-commerce' ),
                'creating'     => __( 'Creating pages...', 'lesuto-chameleon-commerce' ),
                'createPages'  => __( 'Create Selected Pages', 'lesuto-chameleon-commerce' ),
                'createOne'    => __( 'Create', 'lesuto-chameleon-commerce' ),
                'createGroup'  => __( 'Create group', 'lesuto-chameleon-commerce' ),
                'saved'            => __( 'Saved', 'lesuto-chameleon-commerce' ),
                'saveCollections'  => __( 'Save collection links', 'lesuto-chameleon-commerce' ),
                'syncConfirm'      => __( 'Update type menus from your catalog now?', 'lesuto-chameleon-commerce' ),
            ],
        ] );
    }

    /**
     * AJAX: Connect to Lesuto using site key.
     */
    public function ajax_connect(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }

        $site_key = sanitize_text_field( wp_unslash( $_POST['site_key'] ?? '' ) );
        if ( empty( $site_key ) ) {
            wp_send_json_error( __( 'Site key is required', 'lesuto-chameleon-commerce' ) );
        }

        // Fetch deployment config.
        $config = Lesuto_API::fetch_deployment_config( $site_key );

        if ( ! $config || empty( $config['channelToken'] ) ) {
            wp_send_json_error( __( 'That Site Key did not connect. In Command Center, open Deployments, copy the key again, and paste it here.', 'lesuto-chameleon-commerce' ) );
        }

        if ( ! $config['enabled'] ) {
            wp_send_json_error( __( 'This deployment is turned off in Command Center. Turn it on under Deployments, then connect again.', 'lesuto-chameleon-commerce' ) );
        }

        // Save connection.
        update_option( 'lesuto_site_key', $site_key );
        update_option( 'lesuto_channel_token', $config['channelToken'] );
        update_option( 'lesuto_deployment_name', $config['name'] ?? '' );
        update_option( 'lesuto_layout_template', $config['layoutTemplate'] ?? 'classic' );
        update_option( 'lesuto_seo_config', $config['seoConfig'] ?? [] );
        update_option( 'lesuto_theme', $config['theme'] ?? [] );
        update_option( 'lesuto_module_config', $config['moduleConfig'] ?? [] );
        update_option( 'lesuto_enabled_modules', $config['enabledModules'] ?? [] );
        update_option( 'lesuto_page_rules', $config['pageRules'] ?? [] );
        update_option( 'lesuto_module_theme_overrides', $config['moduleThemeOverrides'] ?? [] );
        update_option( 'lesuto_sdk_update_mode', $config['sdkUpdateMode'] ?? 'auto' );
        update_option( 'lesuto_pinned_sdk_version', $config['pinnedSdkVersion'] ?? '' );
        update_option( 'lesuto_feature_flags', $config['featureFlags'] ?? [] );
        update_option( 'lesuto_min_sdk_version', $config['minSdkVersion'] ?? '' );

        // Trigger domain verification.
        Lesuto_Domain::verify_domain( $site_key );
        self::ensure_commerce_page( 'login' );
        self::ensure_commerce_page( 'account' );

        // Register webhook for real-time sync. Lesuto calls this site back to confirm it, and
        // only accepts a webhook URL on one of the deployment's authorized domains.
        $webhook_ok = Lesuto_Webhooks::register_webhook( $site_key );

        // Report platform type so the admin dashboard knows this is a WordPress deployment.
        // Signed with the webhook secret registered above.
        Lesuto_Webhooks::report_platform( $site_key, 'wordpress' );

        // Product RSS is on after connect unless the merchant already chose.
        add_option( 'lesuto_enable_rss', true );

        // Clear any old caches. Cached pages were rendered before the SDK was wired in.
        Lesuto_API::purge_cache();
        Lesuto_API::purge_page_cache();

        wp_send_json_success( [
            'name'    => $config['name'],
            'message' => $webhook_ok
                ? __( 'Connected to Lesuto successfully!', 'lesuto-chameleon-commerce' )
                : __( 'Connected to Lesuto. Real-time sync is not on yet: add this site\'s domain under Deployments, authorized domains in Command Center, then connect again.', 'lesuto-chameleon-commerce' ),
        ] );
    }

    /**
     * Re-check Command Center authorized domains against this WordPress host.
     */
    public function ajax_verify_domain(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }
        $site_key = self::get_site_key();
        if ( $site_key === '' ) {
            wp_send_json_error( __( 'Connect a site key first.', 'lesuto-chameleon-commerce' ) );
        }
        $verified = Lesuto_Domain::verify_domain( $site_key );
        wp_send_json_success( [
            'verified' => $verified,
            'host'     => Lesuto_Domain::get_site_domain(),
            'message'  => $verified
                ? __( 'This host is on the Command Center allowlist.', 'lesuto-chameleon-commerce' )
                : __( 'This host is not on the Command Center allowlist. Add it under Deployments, What to Sell, authorized domains, then click Verify again.', 'lesuto-chameleon-commerce' ),
        ] );
    }

    /**
     * Page definitions available for auto-creation.
     * Each entry defines the shortcode, default slug, title, description,
     * and whether it supports collection filtering.
     *
     * 'supports_collection' pages get a collection dropdown in the settings UI.
     * The shortcode will include collection="slug" when a collection is assigned.
     */
    public static function page_group_labels(): array {
        return [
            'catalog'  => __( 'Catalog', 'lesuto-chameleon-commerce' ),
            'checkout' => __( 'Cart and checkout', 'lesuto-chameleon-commerce' ),
            'account'  => __( 'Account', 'lesuto-chameleon-commerce' ),
            'content'  => __( 'Store content', 'lesuto-chameleon-commerce' ),
        ];
    }

    public static function get_page_definitions(): array {
        return [
            'shop' => [
                'title'               => __( 'Shop', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_products',
                'default_slug'        => 'shop',
                'description'         => __( 'Product grid with pagination and filtering', 'lesuto-chameleon-commerce' ),
                'supports_collection' => true,
                'group'               => 'catalog',
            ],
            'collections' => [
                'title'               => __( 'Collections', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_collections',
                'shortcode_atts'      => [
                    'layout' => 'grid',
                    'limit'  => '48',
                ],
                'default_slug'        => 'collections',
                'description'         => __( 'Collection directory (collection-nav module)', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'catalog',
            ],
            'search' => [
                'title'               => __( 'Search', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_search',
                'default_slug'        => 'search',
                'description'         => __( 'Product search with facets', 'lesuto-chameleon-commerce' ),
                'supports_collection' => true,
                'group'               => 'catalog',
            ],
            'discover' => [
                'title'               => __( 'Discover', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_search',
                'shortcode_atts'      => [
                    'layout'               => 'filter-bar',
                    'lock_scope'           => 'false',
                    'url_sync'             => 'true',
                    'per_page'             => '24',
                    'columns'              => '4',
                    'image_backdrop'       => 'blur',
                    'image_position'       => 'center',
                    'show_suggestion_rail' => 'true',
                    'show_favorites'       => 'true',
                ],
                'default_slug'        => 'discover',
                'description'         => __( 'Marketplace search with top filters, like Hub Discover', 'lesuto-chameleon-commerce' ),
                'supports_collection' => true,
                'group'               => 'catalog',
            ],
            'product' => [
                'title'               => __( 'Product', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_product',
                'default_slug'        => 'product',
                'description'         => __( 'Single product page. Pretty URLs: /product/{slug}', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'catalog',
            ],
            'furniture' => [
                'title'               => __( 'Furniture', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_search',
                'shortcode_atts'      => [
                    'layout'               => 'sidebar',
                    'product_type'         => 'furniture',
                    'include_child_types'  => 'true',
                    'lock_scope'           => 'true',
                    'url_sync'             => 'true',
                    'image_backdrop'       => 'blur',
                    'image_position'       => 'center',
                    'limit'                => '24',
                    'columns'              => '4',
                    'show_suggestion_rail' => 'true',
                ],
                'default_slug'        => 'furniture',
                'description'         => __( 'Furniture catalog with type filters', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'catalog',
            ],
            'home-plans' => [
                'title'               => __( 'Home plans', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_search',
                'shortcode_atts'      => [
                    'layout'               => 'sidebar',
                    'product_type'         => 'home-plans',
                    'lock_scope'           => 'true',
                    'url_sync'             => 'true',
                    'image_backdrop'       => 'blur',
                    'image_position'       => 'center',
                    'limit'                => '24',
                    'columns'              => '4',
                    'show_suggestion_rail' => 'true',
                ],
                'default_slug'        => 'home-plans',
                'description'         => __( 'Home plan catalog with type filters', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'catalog',
            ],
            'brands' => [
                'title'               => __( 'Brands', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_brands',
                'default_slug'        => 'brands',
                'description'         => __( 'Maker and brand directory for this store', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'catalog',
            ],
            'cart' => [
                'title'               => __( 'Cart', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_cart',
                'default_slug'        => 'cart',
                'description'         => __( 'Shopping cart', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'checkout',
            ],
            'checkout' => [
                'title'               => __( 'Checkout', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_checkout',
                'default_slug'        => 'checkout',
                'description'         => __( 'Multi-step checkout flow', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'checkout',
            ],
            'order-confirmation' => [
                'title'               => __( 'Order Confirmation', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_order_confirmation',
                'default_slug'        => 'order-confirmation',
                'description'         => __( 'Post-checkout order summary', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'checkout',
            ],
            'track-order' => [
                'title'               => __( 'Track Order', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_track_order',
                'default_slug'        => 'track-order',
                'description'         => __( 'Guest order lookup by order number and email', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'checkout',
            ],
            'logout' => [
                'title'               => __( 'Sign Out', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_logout',
                'default_slug'        => 'logout',
                'description'         => __( 'Ends the shopper session and returns to Sign In', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'login' => [
                'title'               => __( 'Sign In', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_login',
                'default_slug'        => 'sign-in',
                'description'         => __( 'Shopper sign-in for cart, favorites, and reviews. Separate from WordPress wp-login.php. Add this page to your menu if you already have a WordPress login.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'register' => [
                'title'               => __( 'Create Account', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_register',
                'default_slug'        => 'register',
                'description'         => __( 'Customer registration form', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'forgot-password' => [
                'title'               => __( 'Forgot Password', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_forgot_password',
                'default_slug'        => 'forgot-password',
                'description'         => __( 'Request a password reset email', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'reset-password' => [
                'title'               => __( 'Reset Password', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_reset_password',
                'default_slug'        => 'reset-password',
                'description'         => __( 'Set a new password from an email link', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'verify-email' => [
                'title'               => __( 'Verify Email', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_verify_email',
                'default_slug'        => 'verify-email',
                'description'         => __( 'Confirm a new customer email address', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'account' => [
                'title'               => __( 'My Account', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_account_desk',
                'default_slug'        => 'account',
                'description'         => __( 'Customer dashboard: orders, returns, payment methods, addresses, profile. Wallet and follows live in Lesuto Hub.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'addresses' => [
                'title'               => __( 'Addresses', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_addresses',
                'default_slug'        => 'addresses',
                'description'         => __( 'Saved shipping addresses. Also available as a tab on My Account.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'favorites' => [
                'title'               => __( 'Favorites', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_wishlist',
                'default_slug'        => 'favorites',
                'description'         => __( 'Same shortcode as Wishlist (`lesuto_wishlist`). Favorites is the shopper name.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'boards' => [
                'title'               => __( 'Boards', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_wishlist_boards',
                'shortcode_atts'      => [
                    'variant'     => 'grid',
                    'board_scope' => 'global',
                ],
                'default_slug'        => 'boards',
                'description'         => __( 'Shopper boards shared with Lesuto Hub', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'account',
            ],
            'blog' => [
                'title'               => __( 'Blog', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_blog',
                'default_slug'        => 'blog',
                'description'         => __( 'Store blog from Lesuto Social Studio. Native WordPress posts stay yours; optional sync copies Lesuto posts into WordPress.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'content',
            ],
            'live' => [
                'title'               => __( 'Live', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_livestream_schedule',
                'shortcode_atts'      => [
                    'variant' => 'list',
                    'limit'   => '8',
                    'title'   => 'Live schedule',
                    'intro'   => 'Watch shopping sessions as they happen. Upcoming lists the date and time with a reminder. The player below opens the current show.',
                ],
                'default_slug'        => 'live',
                'description'         => __( 'Livestream schedule and player', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'content',
            ],
            'faq' => [
                'title'               => __( 'FAQ', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_faq',
                'default_slug'        => 'faq',
                'description'         => __( 'Store FAQ module. Theme or magazine FAQs can stay native WordPress.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'content',
            ],
            'social' => [
                'title'               => __( 'Social', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_social',
                'default_slug'        => 'social',
                'description'         => __( 'Store stories and Hub social feed', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'content',
            ],
            'contact' => [
                'title'               => __( 'Contact', 'lesuto-chameleon-commerce' ),
                'shortcode'           => 'lesuto_support_form',
                'shortcode_atts'      => [
                    'require_login' => 'true',
                ],
                'default_slug'        => 'contact',
                'description'         => __( 'Shop support ticket form. Login required. Editorial magazine contact stays on the publisher site.', 'lesuto-chameleon-commerce' ),
                'supports_collection' => false,
                'group'               => 'content',
            ],
        ];
    }

    /**
     * Build the shortcode string for a page, including collection attribute if assigned.
     */
    public static function build_shortcode( string $page_key, ?string $collection_slug = null ): string {
        $defs = self::get_page_definitions();
        if ( ! isset( $defs[ $page_key ] ) ) {
            return '';
        }
        $tag   = $defs[ $page_key ]['shortcode'];
        $extra = [];
        if ( ! empty( $defs[ $page_key ]['shortcode_atts'] ) && is_array( $defs[ $page_key ]['shortcode_atts'] ) ) {
            $page_atts = $defs[ $page_key ]['shortcode_atts'];
            // Module defaults stay out of the page so Command Center and Studio settings apply.
            if ( class_exists( 'Lesuto_Module_Config' ) && isset( Lesuto_Module_Config::SHORTCODE_MODULE_MAP[ $tag ] ) ) {
                $page_atts = Lesuto_Module_Config::instance()->without_module_defaults( Lesuto_Module_Config::SHORTCODE_MODULE_MAP[ $tag ], $page_atts );
            }
            foreach ( $page_atts as $attr => $value ) {
                $extra[] = $attr . '="' . esc_attr( (string) $value ) . '"';
            }
        }
        if ( $collection_slug && $defs[ $page_key ]['supports_collection'] ) {
            $extra[] = 'collection="' . esc_attr( $collection_slug ) . '"';
        }
        $mod = class_exists( 'Lesuto_Module_Config' )
            ? ( Lesuto_Module_Config::SHORTCODE_MODULE_MAP[ $tag ] ?? '' )
            : '';
        $sdk = class_exists( 'Lesuto_Module_Config' ) ? Lesuto_Module_Config::SDK_MODULES : [];
        if ( $mod !== '' && is_array( $sdk ) && in_array( $mod, $sdk, true ) ) {
            array_unshift( $extra, 'key="' . esc_attr( $mod ) . '"' );
            return '[lesuto_module ' . implode( ' ', $extra ) . ']';
        }
        if ( empty( $extra ) ) {
            return '[' . $tag . ']';
        }
        return '[' . $tag . ' ' . implode( ' ', $extra ) . ']';
    }

    /**
     * Swap the commerce shortcode for a page type. Leave the rest of the post alone.
     */
    public static function replace_commerce_shortcode( string $content, string $page_key, string $new_shortcode ): string {
        if ( $new_shortcode === '' ) {
            return $content;
        }
        $defs = self::get_page_definitions();
        if ( ! isset( $defs[ $page_key ] ) ) {
            return $content;
        }
        $tag = $defs[ $page_key ]['shortcode'];
        $mod = class_exists( 'Lesuto_Module_Config' )
            ? ( Lesuto_Module_Config::SHORTCODE_MODULE_MAP[ $tag ] ?? '' )
            : '';

        $patterns = [];
        if ( $mod !== '' ) {
            $patterns[] = '/\[lesuto_module\b[^\]]*key="' . preg_quote( $mod, '/' ) . '"[^\]]*\]/';
        }
        $patterns[] = '/\[' . preg_quote( $tag, '/' ) . '(?:\s[^\]]*)?\]/';

        foreach ( $patterns as $pattern ) {
            if ( preg_match( $pattern, $content ) ) {
                $replaced = preg_replace( $pattern, $new_shortcode, $content, 1 );
                return is_string( $replaced ) ? $replaced : $content;
            }
        }

        if ( trim( $content ) === '' ) {
            return $new_shortcode;
        }
        return $content;
    }

    /**
     * Get saved page-to-collection assignments.
     * Returns array like ['shop' => 'furniture', 'search' => ''] keyed by page key.
     */
    public static function get_page_collection_map(): array {
        return get_option( 'lesuto_page_collections', [] );
    }

    /**
     * CSS max-width for contained modules. Lengths only; no declaration breakout.
     */
    public static function sanitize_css_length( $value ): string {
        $value = trim( sanitize_text_field( (string) $value ) );
        if ( $value === '' || strlen( $value ) > 32 ) {
            return '';
        }
        if ( preg_match( '/^0(?:\.0+)?$/', $value ) ) {
            return '0';
        }
        if ( preg_match( '/^[\d.]+(?:%|px|rem|em|ch|vw|vh|svw|svh)$/i', $value ) ) {
            return $value;
        }
        return '';
    }

    /**
     * Check if a page with the given slug already exists.
     */
    private static function page_exists_by_slug( string $slug ): ?int {
        $page = get_page_by_path( $slug );
        return $page ? $page->ID : null;
    }

    /**
     * Match an existing merchant page by title when the default slug was never used.
     */
    private static function page_exists_by_title( string $title ): ?int {
        $found = get_posts( [
            'post_type'      => 'page',
            'title'          => $title,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ] );
        return ! empty( $found ) ? (int) $found[0]->ID : null;
    }

    /**
     * Page already created for this Lesuto type, or an existing WP page we can adopt.
     */
    private static function existing_page_id( string $page_key, array $def ): ?int {
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        $existing_pages = get_posts( [
            'post_type'   => 'page',
            'meta_key'    => '_lesuto_page_type',
            'meta_value'  => $page_key,
            'numberposts' => 1,
            'post_status' => 'any',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        if ( ! empty( $existing_pages ) ) {
            return (int) $existing_pages[0]->ID;
        }
        return self::page_exists_by_slug( $def['default_slug'] );
    }

    /**
     * Create one commerce page when missing. Used by /login/ and /my-account/
     * aliases so a miss does not spawn Shop, Social, and the rest.
     */
    public static function ensure_commerce_page( string $page_key ): ?int {
        if ( ! self::is_connected() ) {
            return null;
        }
        $definitions = self::get_page_definitions();
        if ( ! isset( $definitions[ $page_key ] ) ) {
            return null;
        }
        $existing = self::existing_page_id( $page_key, $definitions[ $page_key ] );
        if ( $existing ) {
            return $existing;
        }
        $def       = $definitions[ $page_key ];
        $shortcode = self::build_shortcode( $page_key );
        if ( $shortcode === '' ) {
            return null;
        }
        $page_id = wp_insert_post( [
            'post_title'   => $def['title'],
            'post_name'    => $def['default_slug'],
            'post_content' => $shortcode,
            'post_status'  => 'publish',
            'post_type'    => 'page',
            'meta_input'   => [
                '_lesuto_page_type' => $page_key,
            ],
        ], true );
        if ( is_wp_error( $page_id ) || ! $page_id ) {
            return null;
        }
        $created_ids   = get_option( 'lesuto_created_page_ids', [] );
        $created_ids   = is_array( $created_ids ) ? $created_ids : [];
        $created_ids[] = (int) $page_id;
        update_option( 'lesuto_created_page_ids', array_values( array_unique( array_map( 'intval', $created_ids ) ) ) );
        flush_rewrite_rules( false );
        return (int) $page_id;
    }

    /**
     * Explicitly create core commerce pages when missing.
     *
     * Not hooked on init. Merchants create pages from the Pages tab.
     * Merchant host packages (premium-store.php) may still call this.
     */
    public static function ensure_essential_commerce_pages(): void {
        $essential_keys = [ 'shop', 'social', 'login', 'register', 'account', 'cart', 'checkout', 'favorites', 'forgot-password', 'reset-password', 'verify-email', 'logout', 'track-order', 'order-confirmation' ];
        foreach ( $essential_keys as $page_key ) {
            self::ensure_commerce_page( $page_key );
        }
    }

    /**
     * AJAX: Create store pages with selected shortcodes, custom slugs, and collection assignments.
     *
     * Expects POST data:
     *   pages[]       — array of page keys (e.g., 'shop', 'cart', 'checkout')
     *   slugs         — JSON: { pageKey: customSlug }
     *   titles        — JSON: { pageKey: customTitle }
     *   collections   — JSON: { pageKey: collectionSlug } (for product pages)
     */
    public function ajax_create_pages(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }

        $selected_pages = isset( $_POST['pages'] ) && is_array( $_POST['pages'] )
            ? array_map( 'sanitize_text_field', wp_unslash( $_POST['pages'] ) )
            : [];

        if ( empty( $selected_pages ) ) {
            wp_send_json_error( __( 'No pages selected.', 'lesuto-chameleon-commerce' ) );
        }

        $custom_slugs       = [];
        $custom_titles      = [];
        $custom_collections = [];

        if ( ! empty( $_POST['slugs'] ) ) {
            $raw = json_decode( sanitize_textarea_field( wp_unslash( $_POST['slugs'] ) ), true );
            if ( is_array( $raw ) ) {
                $custom_slugs = array_map( 'sanitize_title', $raw );
            }
        }
        if ( ! empty( $_POST['titles'] ) ) {
            $raw = json_decode( sanitize_textarea_field( wp_unslash( $_POST['titles'] ) ), true );
            if ( is_array( $raw ) ) {
                $custom_titles = array_map( 'sanitize_text_field', $raw );
            }
        }
        if ( ! empty( $_POST['collections'] ) ) {
            $raw = json_decode( sanitize_textarea_field( wp_unslash( $_POST['collections'] ) ), true );
            if ( is_array( $raw ) ) {
                $custom_collections = array_map( 'sanitize_text_field', $raw );
            }
        }

        $definitions    = self::get_page_definitions();
        $collection_map = self::get_page_collection_map();
        $created        = [];
        $skipped        = [];
        $errors         = [];

        foreach ( $selected_pages as $page_key ) {
            if ( ! isset( $definitions[ $page_key ] ) ) {
                continue;
            }

            $def             = $definitions[ $page_key ];
            $slug            = isset( $custom_slugs[ $page_key ] ) ? trim( (string) $custom_slugs[ $page_key ] ) : '';
            $title           = isset( $custom_titles[ $page_key ] ) ? trim( (string) $custom_titles[ $page_key ] ) : '';
            if ( $slug === '' ) {
                $slug = (string) $def['default_slug'];
            }
            if ( $title === '' ) {
                $title = (string) $def['title'];
            }
            $collection_slug = $custom_collections[ $page_key ] ?? '';

            // Save collection assignment
            if ( $def['supports_collection'] ) {
                $collection_map[ $page_key ] = $collection_slug;
            }

            // Check if a page with this slug already exists. Adopt an empty (or
            // already-shortcoded) page with the same title when the slug is free.
            $existing_id = self::page_exists_by_slug( $slug );
            if ( ! $existing_id ) {
                $by_title = self::page_exists_by_title( $title );
                if ( $by_title ) {
                    $title_type    = (string) get_post_meta( $by_title, '_lesuto_page_type', true );
                    $title_content = (string) get_post_field( 'post_content', $by_title );
                    $title_plain   = trim( wp_strip_all_tags( $title_content ) );
                    if ( $title_type === '' && ( $title_plain === '' || has_shortcode( $title_content, $def['shortcode'] ) ) ) {
                        $existing_id = $by_title;
                    }
                }
            }
            if ( $existing_id ) {
                $existing_type = (string) get_post_meta( $existing_id, '_lesuto_page_type', true );
                $raw_content   = (string) get_post_field( 'post_content', $existing_id );
                $plain         = trim( wp_strip_all_tags( $raw_content ) );
                $adopt         = $existing_type === '' && ( $plain === '' || has_shortcode( $raw_content, $def['shortcode'] ) );
                if ( $adopt ) {
                    $shortcode = self::build_shortcode( $page_key, $collection_slug ?: null );
                    wp_update_post( [
                        'ID'           => $existing_id,
                        'post_content' => $shortcode !== '' ? $shortcode : $raw_content,
                        'post_status'  => 'publish',
                    ] );
                    update_post_meta( $existing_id, '_lesuto_page_type', $page_key );
                    $created[] = [
                        'key'        => $page_key,
                        'title'      => $title,
                        'slug'       => $slug,
                        'id'         => $existing_id,
                        'url'        => get_permalink( $existing_id ),
                        'collection' => $collection_slug,
                    ];
                    continue;
                }
                $skipped[] = [
                    'key'   => $page_key,
                    'title' => $title,
                    'slug'  => $slug,
                    'id'    => $existing_id,
                    'url'   => get_permalink( $existing_id ),
                ];
                continue;
            }

            // Build shortcode with collection if assigned
            $shortcode = self::build_shortcode( $page_key, $collection_slug ?: null );

            // Create the page
            $page_id = wp_insert_post( [
                'post_title'   => $title,
                'post_name'    => $slug,
                'post_content' => $shortcode,
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'meta_input'   => [
                    '_lesuto_page_type' => $page_key,
                ],
            ], true );

            if ( is_wp_error( $page_id ) ) {
                $errors[] = [
                    'key'     => $page_key,
                    'title'   => $title,
                    'message' => $page_id->get_error_message(),
                ];
            } else {
                $created[] = [
                    'key'        => $page_key,
                    'title'      => $title,
                    'slug'       => $slug,
                    'id'         => $page_id,
                    'url'        => get_permalink( $page_id ),
                    'collection' => $collection_slug,
                ];
            }
        }

        // Persist collection assignments and created page IDs
        update_option( 'lesuto_page_collections', $collection_map );
        delete_transient( 'lesuto_sdk_collection_hrefs' );

        $existing_lcc_pages = get_option( 'lesuto_created_page_ids', [] );
        $new_ids            = array_column( $created, 'id' );
        update_option( 'lesuto_created_page_ids', array_merge( $existing_lcc_pages, $new_ids ) );

        // Command Center only learns about pages that are this page type by meta. A skipped row is a
        // merchant page that happens to own the slug, so it is never synced.
        $sync_pages = [];
        foreach ( array_merge( $created, $skipped ) as $row ) {
            if ( empty( $row['id'] ) || (string) get_post_meta( (int) $row['id'], '_lesuto_page_type', true ) !== (string) ( $row['key'] ?? '' ) ) {
                continue;
            }
            if ( ! empty( $row['key'] ) && ! empty( $row['slug'] ) ) {
                $sync_pages[] = [
                    'pageKey' => $row['key'],
                    'slug'    => $row['slug'],
                ];
            }
        }
        $synced = self::sync_pages_to_command_center( $sync_pages );

        $payload = [
            'created' => $created,
            'skipped' => $skipped,
            'errors'  => $errors,
            'message' => sprintf(
                /* translators: 1: number of pages created, 2: number of pages skipped because they already exist */
                __( '%1$d page(s) created, %2$d skipped (already exist).', 'lesuto-chameleon-commerce' ),
                count( $created ),
                count( $skipped )
            ),
        ];
        if ( $synced === null ) {
            $payload['commandCenterError'] = __( 'WordPress pages were created. Command Center could not be updated. Use Sync to Command Center on this tab.', 'lesuto-chameleon-commerce' );
        } else {
            $payload['commandCenterAdded'] = $synced;
        }
        wp_send_json_success( $payload );
    }

    /**
     * Upsert Command Center page rules for WordPress pages (idempotent by URL).
     *
     * @param array<int, array{pageKey: string, slug: string}> $pages
     * @return int|null Added count, or null when the site key is missing, the gateway request failed, or
     *                  Command Center refused it (this site has no proven webhook secret yet).
     */
    public static function sync_pages_to_command_center( array $pages ): ?int {
        if ( empty( $pages ) ) {
            return 0;
        }
        $site_key = self::get_site_key();
        if ( $site_key === '' ) {
            return null;
        }
        $pages = array_values( $pages );
        // The site key is public: Command Center takes page rules only when signed with the
        // webhook secret this site proved it holds.
        $proof   = Lesuto_Webhooks::site_proof_or_register(
            'ensureWordpressPageRules',
            $site_key,
            Lesuto_Webhooks::pages_proof_canonical( $pages )
        );
        $payload = Lesuto_Webhooks::post_graphql(
            'mutation($siteKey: String!, $pages: [WordpressPageRuleInput!]!, $proof: IntegrationSiteProofInput) {
                ensureWordpressPageRules(siteKey: $siteKey, pages: $pages, proof: $proof) { added siteKey }
            }',
            [
                'siteKey' => $site_key,
                'pages'   => $pages,
                'proof'   => $proof,
            ],
            15
        );
        if ( Lesuto_Webhooks::schema_lacks( $payload, [ 'proof', 'IntegrationSiteProofInput' ] ) ) {
            // Admin before signed site writes.
            $payload = Lesuto_Webhooks::post_graphql(
                'mutation($siteKey: String!, $pages: [WordpressPageRuleInput!]!) {
                    ensureWordpressPageRules(siteKey: $siteKey, pages: $pages) { added siteKey }
                }',
                [
                    'siteKey' => $site_key,
                    'pages'   => $pages,
                ],
                15
            );
        }
        if ( ! is_array( $payload ) || ! empty( $payload['errors'] ) ) {
            return null;
        }
        // Null result: refused (no valid proof) or unknown site key.
        $result = $payload['data']['ensureWordpressPageRules'] ?? null;
        return isset( $result['added'] ) ? (int) $result['added'] : null;
    }

    public function ajax_sync_command_center_pages(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }

        $definitions = self::get_page_definitions();
        $pages       = [];
        foreach ( array_keys( $definitions ) as $page_key ) {
            // Meta match only: a page that merely owns the default slug is the merchant's page.
            $mapped = Lesuto_Page_State::mapped_page( $page_key );
            if ( ! $mapped instanceof \WP_Post || $mapped->post_status !== 'publish' ) {
                continue;
            }
            $existing_id = (int) $mapped->ID;
            $slug = get_post_field( 'post_name', $existing_id );
            if ( ! $slug ) {
                continue;
            }
            $pages[] = [
                'pageKey' => $page_key,
                'slug'    => $slug,
            ];
        }

        $added = self::sync_pages_to_command_center( $pages );
        if ( $added === null ) {
            wp_send_json_error( __( 'Could not update Command Center. Try Sync to Command Center again.', 'lesuto-chameleon-commerce' ) );
        }
        wp_send_json_success( [
            'added'   => $added,
            'scanned' => count( $pages ),
            'message' => sprintf(
                /* translators: 1: number of Command Center pages added, 2: number of WordPress pages scanned */
                __( 'Synced %1$d new Command Center page(s) from %2$d WordPress page(s). Existing admin pages were left unchanged.', 'lesuto-chameleon-commerce' ),
                $added,
                count( $pages )
            ),
        ] );
    }

    /**
     * AJAX: Update collection assignment for an existing page.
     * Replaces the commerce shortcode only. Merchant copy and blocks stay.
     *
     * POST data: page_key, collection (slug or empty)
     */
    public function ajax_update_page_config(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }

        if ( ! empty( $_POST['collections'] ) ) {
            $raw = json_decode( sanitize_textarea_field( wp_unslash( $_POST['collections'] ) ), true );
            if ( ! is_array( $raw ) ) {
                wp_send_json_error( __( 'Invalid collection map.', 'lesuto-chameleon-commerce' ) );
            }
            $saved = 0;
            foreach ( $raw as $batch_key => $batch_collection ) {
                $ok = self::save_page_collection( sanitize_text_field( (string) $batch_key ), sanitize_text_field( (string) $batch_collection ) );
                if ( $ok ) {
                    $saved++;
                }
            }
            wp_send_json_success( [
                'saved'   => $saved,
                'message' => __( 'Collection links saved.', 'lesuto-chameleon-commerce' ),
            ] );
        }

        $page_key   = sanitize_text_field( wp_unslash( $_POST['page_key'] ?? '' ) );
        $collection = sanitize_text_field( wp_unslash( $_POST['collection'] ?? '' ) );
        if ( ! self::save_page_collection( $page_key, $collection ) ) {
            wp_send_json_error( __( 'Invalid page type.', 'lesuto-chameleon-commerce' ) );
        }

        wp_send_json_success( [
            'page_key'   => $page_key,
            'collection' => $collection,
            'message'    => __( 'Collection updated.', 'lesuto-chameleon-commerce' ),
        ] );
    }

    /**
     * Persist a page's collection slug and rewrite its commerce shortcode.
     */
    private static function save_page_collection( string $page_key, string $collection ): bool {
        $definitions = self::get_page_definitions();
        if ( ! isset( $definitions[ $page_key ] ) || empty( $definitions[ $page_key ]['supports_collection'] ) ) {
            return false;
        }

        $collection_map = self::get_page_collection_map();
        $collection_map[ $page_key ] = $collection;
        update_option( 'lesuto_page_collections', $collection_map );
        delete_transient( 'lesuto_sdk_collection_hrefs' );

        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- lookup by plugin page type
        $pages = get_posts( [
            'post_type'   => 'page',
            'meta_key'    => '_lesuto_page_type',
            'meta_value'  => $page_key,
            'numberposts' => 1,
            'post_status' => 'any',
        ] );
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value

        if ( ! empty( $pages ) ) {
            $shortcode = self::build_shortcode( $page_key, $collection !== '' ? $collection : null );
            $updated   = self::replace_commerce_shortcode( (string) $pages[0]->post_content, $page_key, $shortcode );
            if ( $updated !== (string) $pages[0]->post_content ) {
                wp_update_post( [
                    'ID'           => $pages[0]->ID,
                    'post_content' => $updated,
                ] );
            }
            if ( $collection !== '' ) {
                update_post_meta( $pages[0]->ID, '_lesuto_collection_slug', $collection );
            } else {
                delete_post_meta( $pages[0]->ID, '_lesuto_collection_slug' );
            }
        }
        return true;
    }

    /**
     * AJAX: Purge product cache.
     */
    public function ajax_purge_cache(): void {
        check_ajax_referer( 'lesuto_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'lesuto-chameleon-commerce' ) );
        }
        Lesuto_API::purge_cache();
        wp_send_json_success( __( 'Cache purged', 'lesuto-chameleon-commerce' ) );
    }

    /**
     * Catalog type checkboxes from this Site Key's live product types.
     */
    private function render_type_nav_field(): void {
        $selected = Lesuto_Catalog_Nav::parent_codes();
        $groups   = self::is_connected() ? Lesuto_API::get_product_types() : [];
        echo '<input type="hidden" name="lesuto_type_nav_parents[]" value="" />';

        if ( ! self::is_connected() ) {
            foreach ( $selected as $code ) {
                echo '<input type="hidden" name="lesuto_type_nav_parents[]" value="' . esc_attr( $code ) . '" />';
            }
            echo '<p class="description">';
            esc_html_e( 'Connect this Site Key on the Setup tab. Parent product types from that store will list here as checkboxes.', 'lesuto-chameleon-commerce' );
            echo '</p>';
            return;
        }

        if ( ! $groups ) {
            foreach ( $selected as $code ) {
                echo '<input type="hidden" name="lesuto_type_nav_parents[]" value="' . esc_attr( $code ) . '" />';
            }
            echo '<p class="description">';
            esc_html_e( 'No parent product types with products on this store yet. Add catalog in Command Center, then refresh this page.', 'lesuto-chameleon-commerce' );
            echo '</p>';
        } else {
            echo '<fieldset class="lcc-type-nav-list">';
            echo '<legend class="screen-reader-text">';
            esc_html_e( 'Catalog type menus', 'lesuto-chameleon-commerce' );
            echo '</legend>';
            $shown = [];
            foreach ( $groups as $group ) {
                $code = sanitize_title( (string) ( $group['code'] ?? '' ) );
                if ( $code === '' ) {
                    continue;
                }
                $name         = sanitize_text_field( (string) ( $group['name'] ?? $code ) );
                $child_count  = count( (array) ( $group['children'] ?? [] ) );
                if ( $child_count === 0 ) {
                    continue;
                }
                $shown[ $code ] = true;
                echo '<label>';
                echo '<input type="checkbox" name="lesuto_type_nav_parents[]" value="' . esc_attr( $code ) . '" ' . checked( in_array( $code, $selected, true ), true, false ) . ' /> ';
                echo esc_html( $name );
                echo ' <code>' . esc_html( $code ) . '</code>';
                echo ' <span class="description">';
                echo esc_html(
                    sprintf(
                        /* translators: %d: number of child product types with products */
                        _n( '%d child type with products', '%d child types with products', $child_count, 'lesuto-chameleon-commerce' ),
                        $child_count
                    )
                );
                echo '</span>';
                echo '</label>';
            }
            echo '</fieldset>';
            foreach ( $selected as $code ) {
                if ( ! isset( $shown[ $code ] ) ) {
                    echo '<input type="hidden" name="lesuto_type_nav_parents[]" value="' . esc_attr( $code ) . '" />';
                }
            }
            echo '<p class="description">';
            esc_html_e( 'Types come from this WordPress Site Key (the same store as Command Center). Checked parents become WordPress pages. Child types with products become dropdown items. Empty types stay hidden.', 'lesuto-chameleon-commerce' );
            echo '</p>';
        }
        echo '<p>';
        $sync_confirm = wp_json_encode( __( 'Update type menus from your catalog now?', 'lesuto-chameleon-commerce' ) );
        echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lesuto_sync_catalog_nav' ), 'lesuto_sync_catalog_nav' ) ) . '" onclick="return confirm(' . $sync_confirm . ');">';
        esc_html_e( 'Sync type menus now', 'lesuto-chameleon-commerce' );
        echo '</a>';
        echo '</p>';
    }

    /**
     * Render the settings page.
     */
    public function render_page(): void {
        $is_connected    = self::is_connected();
        $site_key        = self::get_site_key();
        $deployment_name = get_option( 'lesuto_deployment_name', '' );
        if ( $is_connected && $site_key !== '' ) {
            Lesuto_Domain::verify_domain( $site_key );
        }
        $domain_verified = get_option( 'lesuto_domain_verified', false );
        ?>
        <div class="wrap lcc-settings">
            <h1><?php esc_html_e( 'Lesuto Chameleon Commerce', 'lesuto-chameleon-commerce' ); ?></h1>
            <?php settings_errors(); ?>

            <?php if ( $is_connected ) : ?>
                <div class="notice notice-success">
                    <p>
                        <strong><?php esc_html_e( 'Connected', 'lesuto-chameleon-commerce' ); ?></strong>:
                        <?php echo esc_html( $deployment_name ); ?>
                        <?php if ( $domain_verified ) : ?>
                            <span style="color: green;"><?php echo esc_html( '✓ ' . __( 'Host is on this deployment allowed domains', 'lesuto-chameleon-commerce' ) ); ?></span>
                        <?php else : ?>
                            <span style="color: orange;"><?php echo esc_html( '⚠ ' . __( 'Host is not on this deployment allowed domains', 'lesuto-chameleon-commerce' ) ); ?></span>
                        <?php endif; ?>
                        <button type="button" class="button button-small" id="lcc-verify-domain-btn" style="margin-left: 8px;">
                            <?php esc_html_e( 'Verify', 'lesuto-chameleon-commerce' ); ?>
                        </button>
                        <span id="lcc-verify-domain-status"></span>
                    </p>
                    <p class="description">
                        <?php esc_html_e( 'This check is the hostname on Command Center Deployments, What to Sell, authorized domains (www and apex match). Admin Domain status Secure is the same allowlist. Add this WordPress host there if Verify still fails.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p>
                        <?php esc_html_e( 'Product RSS is on as soon as you connect. Same catalog as before: one item per product, images required. Paste either URL into Pinterest Business (not the WordPress blog /feed/).', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p>
                        <strong><?php esc_html_e( 'Pinterest / catalog:', 'lesuto-chameleon-commerce' ); ?></strong>
                        <a href="<?php echo esc_url( Lesuto_Rss::feed_url() ); ?>"><?php echo esc_html( Lesuto_Rss::feed_url() ); ?></a>
                        <br />
                        <strong><?php esc_html_e( 'Also published at:', 'lesuto-chameleon-commerce' ); ?></strong>
                        <a href="<?php echo esc_url( Lesuto_Rss::rss_xml_url() ); ?>"><?php echo esc_html( Lesuto_Rss::rss_xml_url() ); ?></a>
                    </p>
                </div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper lcc-settings-tabs" aria-label="<?php esc_attr_e( 'Lesuto settings sections', 'lesuto-chameleon-commerce' ); ?>">
                <a href="#lcc-tab-setup" class="nav-tab nav-tab-active"><?php esc_html_e( 'Setup', 'lesuto-chameleon-commerce' ); ?></a>
                <a href="#lcc-tab-store" class="nav-tab"><?php esc_html_e( 'Store', 'lesuto-chameleon-commerce' ); ?></a>
                <a href="#lcc-tab-pages" class="nav-tab"><?php esc_html_e( 'Pages', 'lesuto-chameleon-commerce' ); ?></a>
                <a href="#lcc-tab-shortcodes" class="nav-tab"><?php esc_html_e( 'Shortcodes', 'lesuto-chameleon-commerce' ); ?></a>
                <a href="#lcc-tab-tools" class="nav-tab"><?php esc_html_e( 'Tools', 'lesuto-chameleon-commerce' ); ?></a>
                <a href="#lcc-tab-legal" class="nav-tab"><?php esc_html_e( 'Legal', 'lesuto-chameleon-commerce' ); ?></a>
            </nav>

            <form method="post" action="options.php">
                <?php settings_fields( 'lesuto_settings' ); ?>

                <div id="lcc-tab-setup" class="lcc-tab-panel is-active">
                    <div class="lcc-setup-steps">
                        <h2><?php esc_html_e( 'Set up this WordPress store', 'lesuto-chameleon-commerce' ); ?></h2>
                        <p><?php esc_html_e( 'Create a free Lesuto account, copy a Site Key from Command Center, add your domain, then paste the key below.', 'lesuto-chameleon-commerce' ); ?></p>
                        <ol>
                            <li>
                                <?php esc_html_e( 'Create a free Lesuto account', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li>
                                        <a href="https://www.lesuto.com/sign-up" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'www.lesuto.com/sign-up', 'lesuto-chameleon-commerce' ); ?></a>
                                    </li>
                                    <li><?php esc_html_e( 'You can sell from the catalog, sell your own products, or both', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Sign in to Command Center', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li>
                                        <a href="https://admin.lesuto.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'admin.lesuto.com', 'lesuto-chameleon-commerce' ); ?></a>
                                    </li>
                                    <li><?php esc_html_e( 'Confirm your email if asked', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'If you already have an account, start here', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Copy your Site Key from Lesuto', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li><?php esc_html_e( 'In Command Center, open Deployments, then Copy Key', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Create a website for this WordPress site if you do not have one yet', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Copy the Site Key', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Add your domain', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li><?php esc_html_e( 'In Command Center, open Store → Domains', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Add this WordPress site\'s domain (what shoppers type in the browser)', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Set the type to WordPress', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Save', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Connect', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li><?php esc_html_e( 'Paste the Site Key below', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php echo $is_connected
                                        ? esc_html__( 'Click Reconnect', 'lesuto-chameleon-commerce' )
                                        : esc_html__( 'Click Connect', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Create shop pages', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li><?php esc_html_e( 'Open the Pages tab', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Use Set Up Store Pages for Shop, Cart, Checkout, and Account', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                            <li>
                                <?php esc_html_e( 'Add pages to your menu (optional)', 'lesuto-chameleon-commerce' ); ?>
                                <ul>
                                    <li><?php esc_html_e( 'Appearance → Menus', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Add Shop, Cart, and Sign In if you want them in the nav', 'lesuto-chameleon-commerce' ); ?></li>
                                    <li><?php esc_html_e( 'Shopper Sign In is /sign-in. That is not wp-login.php.', 'lesuto-chameleon-commerce' ); ?></li>
                                </ul>
                            </li>
                        </ol>
                        <p><?php esc_html_e( 'If /shop is empty after connect, add catalog products or your own products in Command Center, then refresh /shop.', 'lesuto-chameleon-commerce' ); ?></p>
                        <p>
                            <a href="https://www.lesuto.com/platform/wordpress" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WordPress on Lesuto', 'lesuto-chameleon-commerce' ); ?></a>
                            &middot;
                            <a href="https://docs.lesuto.com/docs/wordpress-plugin/setup" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Setup guide', 'lesuto-chameleon-commerce' ); ?></a>
                        </p>
                    </div>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="lesuto_site_key"><?php esc_html_e( 'Site Key', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="text" name="lesuto_site_key" id="lesuto_site_key"
                                   value="<?php echo esc_attr( $site_key ); ?>"
                                   class="regular-text"
                                   placeholder="<?php esc_attr_e( 'Paste the Site Key from Command Center', 'lesuto-chameleon-commerce' ); ?>" />
                            <p class="description">
                                <?php esc_html_e( 'Command Center → Deployments → Copy Key. One Site Key per WordPress site.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                            <p>
                                <button type="button" id="lcc-connect-btn" class="button button-primary">
                                    <?php echo $is_connected
                                        ? esc_html__( 'Reconnect', 'lesuto-chameleon-commerce' )
                                        : esc_html__( 'Connect', 'lesuto-chameleon-commerce' ); ?>
                                </button>
                                <span id="lcc-connect-status"></span>
                            </p>
                        </td>
                    </tr>
                </table>
                <details>
                    <summary><?php esc_html_e( 'Advanced URLs (self-hosted only)', 'lesuto-chameleon-commerce' ); ?></summary>
                    <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="lesuto_api_url"><?php esc_html_e( 'API URL', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="url" name="lesuto_api_url" id="lesuto_api_url"
                                   value="<?php echo esc_url( get_option( 'lesuto_api_url', 'https://api.lesuto.com/api/v3/wordpress/graphql' ) ); ?>"
                                   class="regular-text" />
                            <p class="description">
                                <?php esc_html_e( 'Default: https://api.lesuto.com/api/v3/wordpress/graphql. Only change for self-hosted.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_sdk_url"><?php esc_html_e( 'SDK base URL', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="url" name="lesuto_sdk_url" id="lesuto_sdk_url"
                                   value="<?php echo esc_url( get_option( 'lesuto_sdk_url', Lesuto_Sdk_Script_Url::DEFAULT_BASE_URL ) ); ?>"
                                   class="regular-text" />
                            <p class="description">
                                <?php esc_html_e( 'Base URL for the Chameleon SDK script (default: https://sdk.lesuto.com). The plugin loads /v2/chameleon.js from this host.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_hub_url"><?php esc_html_e( 'Lesuto Hub URL', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="url" name="lesuto_hub_url" id="lesuto_hub_url"
                                   value="<?php echo esc_url( get_option( 'lesuto_hub_url', 'https://hub.lesuto.com' ) ); ?>"
                                   class="regular-text" />
                            <p class="description">
                                <?php esc_html_e( 'Customer Hub link used in storefront config and promos (default: https://hub.lesuto.com).', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_ios_url"><?php esc_html_e( 'App Store URL', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="url" name="lesuto_ios_url" id="lesuto_ios_url"
                                   value="<?php echo esc_url( get_option( 'lesuto_ios_url', 'https://apps.apple.com/app/lesuto-hub/id6761260825' ) ); ?>"
                                   class="regular-text" />
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_android_url"><?php esc_html_e( 'Google Play URL', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="url" name="lesuto_android_url" id="lesuto_android_url"
                                   value="<?php echo esc_url( get_option( 'lesuto_android_url', 'https://play.google.com/store/apps/details?id=com.lesuto.hub' ) ); ?>"
                                   class="regular-text" />
                        </td>
                    </tr>
                    </table>
                </details>
                    <table class="form-table">
                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'Organization JSON-LD', 'lesuto-chameleon-commerce' ); ?>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_emit_organization_json_ld" value="0" />
                                <input type="checkbox" name="lesuto_emit_organization_json_ld" value="1"
                                    <?php checked( (bool) get_option( 'lesuto_emit_organization_json_ld', false ) ); ?> />
                                <?php esc_html_e( 'Emit Organization schema even when Yoast or Rank Math is active. Product and collection schema still emit either way.', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                        </td>
                    </tr>
                    </table>
                    <p class="description">
                        <a href="https://docs.lesuto.com/docs/wordpress-plugin/setup" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Setup docs', 'lesuto-chameleon-commerce' ); ?></a>
                    </p>
                </div>

                <div id="lcc-tab-store" class="lcc-tab-panel">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="lesuto_default_country"><?php esc_html_e( 'Shopper location', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="text" name="lesuto_default_country" id="lesuto_default_country"
                                   value="<?php echo esc_attr( get_option( 'lesuto_default_country', '' ) ); ?>"
                                   maxlength="2" class="small-text" placeholder="US" />
                            <p class="description">
                                <?php esc_html_e( 'Default shopping country when location is unknown (two-letter code such as US, GB, AU). Catalog, prices, and stock follow the shopper country. One Site Key covers every country.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <span><?php esc_html_e( 'Catalog type menus', 'lesuto-chameleon-commerce' ); ?></span>
                        </th>
                        <td>
                            <?php $this->render_type_nav_field(); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_cache_ttl"><?php esc_html_e( 'Cache lifetime (seconds)', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="number" name="lesuto_cache_ttl" id="lesuto_cache_ttl"
                                   value="<?php echo esc_attr( get_option( 'lesuto_cache_ttl', 300 ) ); ?>"
                                   min="0" max="86400" class="small-text" />
                            <p class="description">
                                <?php esc_html_e( 'How long to cache product data. Set to 0 to disable caching. Lesuto updates the cache when products change.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="lesuto_products_per_page"><?php esc_html_e( 'Products Per Page', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="number" name="lesuto_products_per_page" id="lesuto_products_per_page"
                                   value="<?php echo esc_attr( get_option( 'lesuto_products_per_page', 12 ) ); ?>"
                                   min="1" max="100" class="small-text" />
                            <p class="description">
                                <?php esc_html_e( 'Applies to catalog and search grids. Per-shortcode per_page or limit overrides this. Studio and Admin Product Grid share the same default of 24 when this option is empty.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="lesuto_enable_store_chrome"><?php esc_html_e( 'Lesuto header search, login, and cart', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_enable_store_chrome" value="0" />
                                <input type="checkbox" name="lesuto_enable_store_chrome" id="lesuto_enable_store_chrome" value="1"
                                       <?php checked( get_option( 'lesuto_enable_store_chrome', false ) ); ?> />
                                <?php esc_html_e( 'Add to the theme header', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Leave unchecked to keep your WordPress theme header and footer. SDK shortcodes in page content still work.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                            <fieldset style="margin-top: 10px;">
                                <legend class="screen-reader-text"><?php esc_html_e( 'Header pieces', 'lesuto-chameleon-commerce' ); ?></legend>
                                <?php
                                $chrome_on = (bool) get_option( 'lesuto_enable_store_chrome', false );
                                $chrome_pieces = [
                                    'lesuto_show_header_search' => [
                                        'label'        => __( 'Header search', 'lesuto-chameleon-commerce' ),
                                        'needs_chrome' => false,
                                        'hint'         => __( 'The [lesuto_search] shortcode in page content is a separate catalog search.', 'lesuto-chameleon-commerce' ),
                                    ],
                                    'lesuto_show_nav_login'     => [
                                        'label'        => __( 'Hub login', 'lesuto-chameleon-commerce' ),
                                        'needs_chrome' => true,
                                        'hint'         => __( 'Turn on Lesuto header items first.', 'lesuto-chameleon-commerce' ),
                                    ],
                                    'lesuto_show_nav_cart'      => [
                                        'label'        => __( 'Header cart icon', 'lesuto-chameleon-commerce' ),
                                        'needs_chrome' => true,
                                        'hint'         => __( 'Turn on Lesuto header items first. The cart drawer still loads so in-page Add to Cart works.', 'lesuto-chameleon-commerce' ),
                                    ],
                                ];
                                ?>
                                <p class="description" style="margin: 8px 0;">
                                    <?php esc_html_e( 'Turn on Lesuto header items first to choose Hub login and cart icon.', 'lesuto-chameleon-commerce' ); ?>
                                </p>
                                <?php
                                foreach ( $chrome_pieces as $option => $piece ) :
                                    $needs_chrome = ! empty( $piece['needs_chrome'] );
                                    $disabled     = $needs_chrome && ! $chrome_on;
                                    ?>
                                <label style="display: block; margin: 4px 0;">
                                    <input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0" <?php disabled( $disabled ); ?> />
                                    <input type="checkbox" name="<?php echo esc_attr( $option ); ?>" id="<?php echo esc_attr( $option ); ?>" value="1"
                                           data-lcc-needs-chrome="<?php echo $needs_chrome ? '1' : '0'; ?>"
                                           <?php checked( get_option( $option, true ) ); ?>
                                           <?php disabled( $disabled ); ?> />
                                    <?php echo esc_html( $piece['label'] ); ?>
                                </label>
                                <p class="description" style="margin: 0 0 8px 24px;"><?php echo esc_html( $piece['hint'] ); ?></p>
                                <?php endforeach; ?>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e( 'On every page', 'lesuto-chameleon-commerce' ); ?>
                        </th>
                        <td>
                            <p class="description" style="margin-top: 0;">
                                <?php esc_html_e( 'Each of these is its own. Off by default. Turn one on to inject it site-wide, or leave it off and place the shortcode on selected pages. Newsletter and shopping assistant are not paired.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                            <fieldset>
                                <legend class="screen-reader-text"><?php esc_html_e( 'Site-wide widgets', 'lesuto-chameleon-commerce' ); ?></legend>
                                <?php
                                $site_widgets = [
                                    'lesuto_show_shopping_assistant' => [
                                        'label' => __( 'Shopping assistant', 'lesuto-chameleon-commerce' ),
                                        'hint'  => __( 'Floating AI chat on every page. Or use [lesuto_shopping_assistant] on specific pages.', 'lesuto-chameleon-commerce' ),
                                    ],
                                    'lesuto_show_footer_newsletter' => [
                                        'label' => __( 'Footer newsletter', 'lesuto-chameleon-commerce' ),
                                        'hint'  => __( 'Newsletter form on every page. Or use [lesuto_newsletter] on specific pages.', 'lesuto-chameleon-commerce' ),
                                    ],
                                    'lesuto_show_hub_app_cta' => [
                                        'label' => __( 'App / Hub strip', 'lesuto-chameleon-commerce' ),
                                        'hint'  => __( 'App Store and Google Play links. Independent of the shopping assistant.', 'lesuto-chameleon-commerce' ),
                                    ],
                                    'lesuto_show_footer_strip' => [
                                        'label' => __( 'Footer blurb and legal links', 'lesuto-chameleon-commerce' ),
                                        'hint'  => __( 'Store chrome footer copy, Privacy, and Contact. App Store links stay on the App / Hub widget above.', 'lesuto-chameleon-commerce' ),
                                    ],
                                ];
                                foreach ( $site_widgets as $option => $widget ) :
                                    ?>
                                <label style="display: block; margin: 8px 0 2px;">
                                    <input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0" />
                                    <input type="checkbox" name="<?php echo esc_attr( $option ); ?>" id="<?php echo esc_attr( $option ); ?>" value="1"
                                           <?php checked( get_option( $option, false ) ); ?> />
                                    <strong><?php echo esc_html( $widget['label'] ); ?></strong>
                                </label>
                                <p class="description" style="margin: 0 0 8px 24px;"><?php echo esc_html( $widget['hint'] ); ?></p>
                                <?php endforeach; ?>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_module_max_width"><?php esc_html_e( 'Module max width', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="text" name="lesuto_module_max_width" id="lesuto_module_max_width"
                                   value="<?php echo esc_attr( get_option( 'lesuto_module_max_width', '' ) ); ?>"
                                   class="regular-text" placeholder="1200px" />
                            <p class="description">
                                <?php esc_html_e( 'Applies only to contained modules (grids, sliders, collection nav). It does not shrink the hero or header search. Search width is its own control. Shortcodes can set full_bleed="true", contained="true", or max_width="80rem".', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_module_side_padding"><?php esc_html_e( 'Module side padding', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <input type="text" name="lesuto_module_side_padding" id="lesuto_module_side_padding"
                                   value="<?php echo esc_attr( get_option( 'lesuto_module_side_padding', '' ) ); ?>"
                                   class="regular-text" placeholder="0" />
                            <p class="description">
                                <?php esc_html_e( 'Left and right padding on storefront modules. Set 0 to line tiles with headings. Leave empty to keep the theme default. Header chrome is not affected.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <?php Lesuto_Collection_Settings::render_rows(); ?>

                    <tr>
                        <th scope="row">
                            <label for="lesuto_show_hub_promo"><?php esc_html_e( 'Lesuto Hub Promotion', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_show_hub_promo" value="0" />
                                <input type="checkbox" name="lesuto_show_hub_promo" id="lesuto_show_hub_promo" value="1"
                                       <?php checked( get_option( 'lesuto_show_hub_promo', false ) ); ?> />
                                <?php esc_html_e( 'Show "Follow Store" button and Lesuto Hub banner', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Off by default. When enabled, a follow button and Hub promo can appear on your site. Customers can follow your store and find favorites, livestreams, and deals on Lesuto Hub.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_show_powered_by_pill"><?php esc_html_e( 'Powered by Lesuto', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_show_powered_by_pill" value="0" />
                                <input type="checkbox" name="lesuto_show_powered_by_pill" id="lesuto_show_powered_by_pill" value="1"
                                       <?php checked( get_option( 'lesuto_show_powered_by_pill', false ) ); ?> />
                                <?php esc_html_e( 'Show a sitewide footer line: Powered By Lesuto Technologies, Inc. This is optional and does not require store chrome.', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Off unless you check the box. Works with shortcodes only. Unchecked means no public credit link.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_show_cookie_banner"><?php esc_html_e( 'Cookie banner', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_show_cookie_banner" value="0" />
                                <input type="checkbox" name="lesuto_show_cookie_banner" id="lesuto_show_cookie_banner" value="1"
                                       <?php checked( get_option( 'lesuto_show_cookie_banner', false ) ); ?> />
                                <?php esc_html_e( 'Show a storefront cookie consent banner', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Off by default. When on, the banner links to this site\'s WordPress privacy policy page if one is set. Optional analytics stay off until the shopper accepts.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                            <?php if ( self::competing_cookie_plugin_active() ) : ?>
                            <p class="notice notice-warning inline" style="margin: 8px 0 0; padding: 8px 12px;">
                                <?php esc_html_e( 'Another cookie plugin is active (Complianz, CookieYes, Cookiebot, or GDPR Cookie Consent). Turn on only one banner so shoppers are not asked twice.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_enable_rss"><?php esc_html_e( 'Product RSS', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_enable_rss" value="0" />
                                <input type="checkbox" name="lesuto_enable_rss" id="lesuto_enable_rss" value="1"
                                       <?php checked( get_option( 'lesuto_enable_rss', true ) ); ?> />
                                <?php esc_html_e( 'Publish product RSS after connect', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'On after you connect. Uncheck to stop /feed/lcc-pinterest/ and /rss.xml. Paste those URLs into Pinterest Business, not the WordPress blog /feed/.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="lesuto_blog_sync_enabled"><?php esc_html_e( 'Blog Sync', 'lesuto-chameleon-commerce' ); ?></label>
                        </th>
                        <td>
                            <label>
                                <input type="hidden" name="lesuto_blog_sync_enabled" value="0" />
                                <input type="checkbox" name="lesuto_blog_sync_enabled" id="lesuto_blog_sync_enabled" value="1"
                                       <?php checked( get_option( 'lesuto_blog_sync_enabled', '1' ), '1' ); ?> />
                                <?php esc_html_e( 'Copy automated Lesuto blog posts into native WordPress posts', 'lesuto-chameleon-commerce' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'Store blog lives on the Blog page via [lesuto_blog] (Social Studio automation). Turn this on to also write those posts as native WordPress posts so your theme archive, RSS, and WordPress plugins still see them. Your own WordPress posts are unchanged.', 'lesuto-chameleon-commerce' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>
                    <p class="description">
                        <a href="https://docs.lesuto.com/docs/wordpress-plugin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Store docs', 'lesuto-chameleon-commerce' ); ?></a>
                    </p>
                </div>

                <div class="lcc-settings-save">
                <?php submit_button(); ?>
                </div>
            </form>

            <div id="lcc-tab-pages" class="lcc-tab-panel">
            <?php if ( $is_connected ) : ?>
                <?php
                    $collections_data = Lesuto_API::get_collections();
                    $collections      = [];
                    if ( $collections_data && isset( $collections_data['items'] ) ) {
                        foreach ( $collections_data['items'] as $col ) {
                            if ( $col['slug'] !== '__root_collection__' ) {
                                $collections[] = $col;
                            }
                        }
                    }
                    $collection_map = self::get_page_collection_map();
                    $empty_collections = [];
                    foreach ( $collections as $col ) {
                        $count = Lesuto_API::collection_product_count( $col );
                        if ( $count !== null && $count <= 0 && ! empty( $col['name'] ) ) {
                            $empty_collections[] = (string) $col['name'];
                        }
                    }
                ?>
                <h2><?php esc_html_e( 'Set Up Store Pages', 'lesuto-chameleon-commerce' ); ?></h2>
                <p class="description" style="margin-bottom: 12px;">
                    <?php esc_html_e( 'One click creates a WordPress page with the matching SDK shortcode. Your theme, posts, and plugins stay WordPress. Only commerce mounts (catalog, cart, Hub account, store blog) come from Lesuto. Pages are not created until you click Create here.', 'lesuto-chameleon-commerce' ); ?>
                </p>
                <?php
                $page_defs   = self::get_page_definitions();
                $essential_keys = [ 'shop', 'social', 'login', 'register', 'account', 'cart', 'checkout', 'favorites', 'forgot-password', 'reset-password', 'verify-email', 'logout', 'track-order', 'order-confirmation' ];
                $missing_essentials = [];
                $missing_keys       = [];
                foreach ( $essential_keys as $essential_key ) {
                    if ( ! isset( $page_defs[ $essential_key ] ) ) {
                        continue;
                    }
                    if ( Lesuto_Page_State::status( $essential_key, $page_defs[ $essential_key ] )['status'] === Lesuto_Page_State::NOT_CREATED ) {
                        $missing_essentials[] = $page_defs[ $essential_key ]['title'];
                        $missing_keys[]       = $essential_key;
                    }
                }
                if ( $empty_collections ) :
                    ?>
                <div class="notice notice-warning inline" style="margin: 0 0 16px; padding: 8px 12px;">
                    <p style="margin: 0;">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: comma-separated collection names */
                                __( 'These collections have 0 products but can still be linked: %s. Hide the menu link or add products before shoppers hit an empty page.', 'lesuto-chameleon-commerce' ),
                                implode( ', ', array_slice( $empty_collections, 0, 12 ) )
                            )
                        );
                        ?>
                    </p>
                </div>
                <?php endif; ?>
                <?php
                if ( $missing_essentials ) :
                    ?>
                <div class="notice notice-warning inline" style="margin: 0 0 16px; padding: 8px 12px;">
                    <p style="margin: 0;">
                        <?php
                        $missing_copy = sprintf(
                            /* translators: %s: comma-separated list of missing page titles */
                            __( 'These store pages are not created yet: %s. Select them below and click Create Selected Pages, or create them one at a time.', 'lesuto-chameleon-commerce' ),
                            implode( ', ', $missing_essentials )
                        );
                        if ( in_array( 'cart', $missing_keys, true ) || in_array( 'checkout', $missing_keys, true ) ) {
                            $missing_copy .= ' ' . __( 'Cart and checkout will 404 until you add those pages.', 'lesuto-chameleon-commerce' );
                        }
                        echo esc_html( $missing_copy );
                        ?>
                    </p>
                </div>
                <?php endif; ?>

                <?php
                $group_label = self::page_group_labels();
                $grouped     = [];
                foreach ( $page_defs as $key => $def ) {
                    $g = $def['group'] ?? 'catalog';
                    $grouped[ $g ][ $key ] = $def;
                }
                foreach ( $group_label as $group_key => $group_title ) :
                    if ( empty( $grouped[ $group_key ] ) ) {
                        continue;
                    }
                    ?>
                <h3 style="margin: 18px 0 8px;"><?php echo esc_html( $group_title ); ?></h3>
                <p style="margin: 0 0 8px;">
                    <button type="button" class="button lcc-create-group-btn" data-group="<?php echo esc_attr( $group_key ); ?>">
                        <?php echo esc_html( sprintf( /* translators: %s: page group name */ __( 'Create all %s pages', 'lesuto-chameleon-commerce' ), $group_title ) ); ?>
                    </button>
                </p>
                <table class="widefat striped lcc-page-creator" data-group="<?php echo esc_attr( $group_key ); ?>" style="max-width: 1000px; margin-bottom: 8px;">
                    <thead>
                        <tr>
                            <th style="width: 30px;">
                                <input type="checkbox" class="lcc-pages-select-group" data-group="<?php echo esc_attr( $group_key ); ?>" checked />
                            </th>
                            <th><?php esc_html_e( 'Title', 'lesuto-chameleon-commerce' ); ?></th>
                            <th><?php esc_html_e( 'Slug', 'lesuto-chameleon-commerce' ); ?></th>
                            <th><?php esc_html_e( 'Collection', 'lesuto-chameleon-commerce' ); ?></th>
                            <th><?php esc_html_e( 'Status', 'lesuto-chameleon-commerce' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $grouped[ $group_key ] as $key => $def ) :
                            if ( $key === 'wishlist' ) {
                                continue;
                            }
                            $state       = Lesuto_Page_State::status( $key, $def );
                            $is_conflict = $state['status'] === Lesuto_Page_State::SLUG_IN_USE;
                            $exists      = $state['post'] instanceof \WP_Post && ! $is_conflict;
                            $existing_id = $exists ? (int) $state['post']->ID : null;
                            $row_slug    = $is_conflict ? Lesuto_Page_State::free_slug( (string) $def['default_slug'] ) : (string) $def['default_slug'];
                            $saved_collection = $collection_map[ $key ] ?? '';
                            ?>
                        <tr data-page-key="<?php echo esc_attr( $key ); ?>" data-group="<?php echo esc_attr( $group_key ); ?>">
                            <td>
                                <input type="checkbox"
                                       class="lcc-page-checkbox"
                                       name="lesuto_pages[]"
                                       value="<?php echo esc_attr( $key ); ?>"
                                       <?php echo ( $exists || $is_conflict ) ? '' : 'checked'; ?>
                                       <?php echo $exists ? 'disabled' : ''; ?> />
                            </td>
                            <td>
                                <?php if ( $exists ) : ?>
                                    <strong><?php echo esc_html( get_the_title( $existing_id ) ); ?></strong>
                                    <br /><span class="description"><?php echo esc_html( $def['description'] ); ?></span>
                                <?php else : ?>
                                    <input type="text"
                                           class="lcc-page-title"
                                           data-page-key="<?php echo esc_attr( $key ); ?>"
                                           data-default-title="<?php echo esc_attr( $def['title'] ); ?>"
                                           value="<?php echo esc_attr( $def['title'] ); ?>"
                                           style="width: 140px;" />
                                    <br /><span class="description"><?php echo esc_html( $def['description'] ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( $exists ) : ?>
                                    <code>/<?php echo esc_html( get_post_field( 'post_name', $existing_id ) ); ?></code>
                                <?php else : ?>
                                    <input type="text"
                                           class="lcc-page-slug"
                                           data-page-key="<?php echo esc_attr( $key ); ?>"
                                           data-default-slug="<?php echo esc_attr( $row_slug ); ?>"
                                           value="<?php echo esc_attr( $row_slug ); ?>"
                                           style="width: 130px;" />
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( $def['supports_collection'] ) : ?>
                                    <select class="lcc-page-collection" data-page-key="<?php echo esc_attr( $key ); ?>" style="width: 160px;">
                                        <option value=""><?php esc_html_e( 'All products', 'lesuto-chameleon-commerce' ); ?></option>
                                        <?php foreach ( $collections as $col ) : ?>
                                            <option value="<?php echo esc_attr( $col['slug'] ); ?>"
                                                <?php selected( $saved_collection, $col['slug'] ); ?>>
                                                <?php echo esc_html( $col['name'] ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ( $exists ) : ?>
                                        <span class="lcc-collection-status" data-page-key="<?php echo esc_attr( $key ); ?>"></span>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span style="color: #999;"><?php esc_html_e( 'n/a', 'lesuto-chameleon-commerce' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php Lesuto_Pages_UI::render_status( $key, $def, $state ); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endforeach; ?>

                <p style="margin-top: 12px;">
                    <button type="button" id="lcc-create-pages-btn" class="button button-primary">
                        <?php esc_html_e( 'Create Selected Pages', 'lesuto-chameleon-commerce' ); ?>
                    </button>
                    <button type="button" id="lcc-save-collections-btn" class="button">
                        <?php esc_html_e( 'Save collection links', 'lesuto-chameleon-commerce' ); ?>
                    </button>
                    <button type="button" id="lcc-sync-command-center-btn" class="button">
                        <?php esc_html_e( 'Sync to Command Center', 'lesuto-chameleon-commerce' ); ?>
                    </button>
                    <span id="lcc-create-pages-status"></span>
                </p>
                <?php Lesuto_Pages_UI::render_permalinks(); ?>
                <p class="description">
                    <a href="https://docs.lesuto.com/docs/wordpress-plugin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Pages docs', 'lesuto-chameleon-commerce' ); ?></a>
                </p>
            <?php else : ?>
                <p><?php esc_html_e( 'Connect a Site Key on the Setup tab first, then create Shop, Cart, Checkout, and Account pages here.', 'lesuto-chameleon-commerce' ); ?></p>
            <?php endif; ?>
            </div>

            <div id="lcc-tab-shortcodes" class="lcc-tab-panel">
                <h2><?php esc_html_e( 'Studio, shortcodes, and modules', 'lesuto-chameleon-commerce' ); ?></h2>
                <div style="max-width: 900px;">
                    <p>
                        <?php esc_html_e( 'Shortcodes place Lesuto catalog, cart, and search on WordPress pages. Style them in Command Center Studio. Connect the Site Key on the Store tab first.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p>
                        <?php esc_html_e( 'Each shortcode is a placeholder Studio can restyle. If this plugin already adds search, login, or cart in the header, do not place those again in Studio or they will duplicate.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p>
                        <?php esc_html_e( 'Smart collections: in Command Center, create a collection, add the Product type filter (home-plans, furniture) plus any facet filters (Modern), then save. Membership fills from search criteria. Do not leave filters empty on those collections. You can also use [lesuto_module key="search" product_type="home-plans"] for a live query that never needs manual product adds.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p class="description">
                        <?php esc_html_e( 'Generic form: [lesuto_module key="collection-nav"]. Named shortcodes below are aliases of the same keys. [lesuto_collections], [lesuto_collection_nav], [lesuto_shop_by_room], and [lesuto_furniture_aisle] all mount collection-nav. layout="grid" is the collection tile grid.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p class="description">
                        <?php esc_html_e( 'Named attributes stay on the host: hero-banner image, cta_url / cta_link, slides / slides_b64; promo-grid items_b64 or image|title|href|cta rows separated by ;; ; collection-nav tile_image, slugs, layout; product-slider image, collection, slides. Bare [lesuto_hero_banner] and [lesuto_promo_banner] stay hidden from shoppers until you set those attrs or add a slide. In Studio they show an empty frame you can click to add slides.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p class="description">
                        <a href="https://docs.lesuto.com/docs/wordpress-plugin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Shortcodes docs', 'lesuto-chameleon-commerce' ); ?></a>
                    </p>
                </div>
                <h2><?php esc_html_e( 'Shortcodes', 'lesuto-chameleon-commerce' ); ?></h2>
                <table class="widefat striped" style="max-width: 1000px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Shortcode', 'lesuto-chameleon-commerce' ); ?></th>
                            <th><?php esc_html_e( 'Module key', 'lesuto-chameleon-commerce' ); ?></th>
                            <th><?php esc_html_e( 'Attributes', 'lesuto-chameleon-commerce' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $config = Lesuto_Module_Config::instance();
                        $rows = array_merge( [ 'lesuto_module' => '' ], Lesuto_Module_Config::module_shortcodes() );
                        foreach ( $rows as $tag => $mod ) :
                            if ( $tag === 'lesuto_module' ) {
                                $code = '[lesuto_module key="hero-banner"]';
                                $mod  = 'hero-banner';
                            } else {
                                $code = '[' . $tag . ']';
                            }
                            $keys = [];
                            $seen = [];
                            foreach ( $config->get_module_schema( $mod ) as $field ) {
                                if ( empty( $field['key'] ) ) {
                                    continue;
                                }
                                $key = (string) $field['key'];
                                $wp_key = Lesuto_Module_Config::camel_to_snake( $key );
                                $seen[ $wp_key ] = true;
                                if ( array_key_exists( 'default', $field ) && $field['default'] !== '' && $field['default'] !== null ) {
                                    $default = is_bool( $field['default'] ) ? ( $field['default'] ? 'true' : 'false' ) : (string) $field['default'];
                                    $keys[] = $wp_key . '=' . $default;
                                } else {
                                    $keys[] = $wp_key;
                                }
                            }
                            foreach ( Lesuto_Module_Config::host_reference_extras( $mod ) as $extra ) {
                                if ( isset( $seen[ $extra ] ) ) {
                                    continue;
                                }
                                $seen[ $extra ] = true;
                                $keys[] = $extra;
                            }
                            ?>
                        <tr>
                            <td><code><?php echo esc_html( $code ); ?></code></td>
                            <td><code><?php echo esc_html( $mod ); ?></code></td>
                            <td><code><?php echo esc_html( $keys ? implode( ', ', $keys ) : 'key' ); ?></code></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div id="lcc-tab-tools" class="lcc-tab-panel">
                <h2><?php esc_html_e( 'Tools', 'lesuto-chameleon-commerce' ); ?></h2>
                <p>
                    <button type="button" id="lcc-purge-cache-btn" class="button">
                        <?php esc_html_e( 'Purge Product Cache', 'lesuto-chameleon-commerce' ); ?>
                    </button>
                    <span id="lcc-purge-status"></span>
                </p>
                <p class="description">
                    <?php esc_html_e( 'Product RSS is on after you connect. Turn it off on the Store tab if you do not want /feed/lcc-pinterest/ or /rss.xml. App Store and Google Play URLs are on the Setup tab under Advanced URLs.', 'lesuto-chameleon-commerce' ); ?>
                </p>
                <p class="description">
                    <a href="https://docs.lesuto.com/docs/wordpress-plugin" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Tools docs', 'lesuto-chameleon-commerce' ); ?></a>
                </p>
            </div>

            <div id="lcc-tab-legal" class="lcc-tab-panel">
                <h2><?php esc_html_e( 'Legal &amp; Compliance', 'lesuto-chameleon-commerce' ); ?></h2>
                <div class="lcc-legal-box">
                    <p style="margin-top: 0;">
                        <strong><?php esc_html_e( 'User-Generated Content on Lesuto', 'lesuto-chameleon-commerce' ); ?></strong>
                    </p>
                    <p>
                        <?php esc_html_e( 'When customers register and shop on this storefront, they create accounts on the Lesuto platform and are bound by the Lesuto Terms of Service, Privacy Policy, Acceptable Use Policy, and DMCA Policy. Lesuto is registered with the U.S. Copyright Office DMCA Designated Agent Directory under registration number DMCA-1071620.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p>
                        <strong><?php esc_html_e( 'How to report copyright infringement:', 'lesuto-chameleon-commerce' ); ?></strong>
                        <?php esc_html_e( 'Send DMCA takedown notices to the Lesuto Designated Copyright Agent. Notices about content uploaded by Lesuto users (e.g., reviews, livestream replays, or images embedded in product pages rendered by this plugin) are processed by Lesuto, not by the WordPress site operator.', 'lesuto-chameleon-commerce' ); ?>
                    </p>
                    <p style="margin-bottom: 0;">
                        <strong><?php esc_html_e( 'Designated Agent:', 'lesuto-chameleon-commerce' ); ?></strong> Arron Hyman, Lesuto Technologies, Inc., 105 N Meadowlark St, Lakeway, TX 78734, USA &middot;
                        <?php esc_html_e( 'Phone:', 'lesuto-chameleon-commerce' ); ?> +1 (512) 368-8858 &middot;
                        <?php esc_html_e( 'Email:', 'lesuto-chameleon-commerce' ); ?> <a href="mailto:legal@lesuto.com">legal@lesuto.com</a>
                    </p>
                </div>
                <p style="margin-top: 8px;">
                    <a href="https://www.lesuto.com/legal/dmca" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'View Lesuto DMCA Policy', 'lesuto-chameleon-commerce' ); ?></a>
                    <a href="https://www.lesuto.com/legal/terms" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Terms of Service', 'lesuto-chameleon-commerce' ); ?></a>
                    <a href="https://www.lesuto.com/legal/acceptable-use" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Acceptable Use Policy', 'lesuto-chameleon-commerce' ); ?></a>
                    <a href="https://www.lesuto.com/legal/privacy" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Privacy Policy', 'lesuto-chameleon-commerce' ); ?></a>
                    <a href="https://docs.lesuto.com" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Docs', 'lesuto-chameleon-commerce' ); ?></a>
                </p>
            </div>
        </div>
        <?php
    }

}
