<?php
/**
 * Admin controller – registers the menu page and handles all CRUD actions.
 * Equivalent to AdminOLIEngineSearchController.php in the PrestaShop module.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Olisearch_Admin {

    const MENU_SLUG     = 'olisearch-widget';
    const NONCE_ACTION  = 'olisearch_admin_action';
    const NONCE_FIELD   = '_olisearch_nonce';

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_post_olisearch_save',           [ $this, 'handle_save' ] );
        add_action( 'admin_post_olisearch_delete',         [ $this, 'handle_delete' ] );
        add_action( 'admin_post_olisearch_exclude_product',[ $this, 'handle_exclude_product' ] );
        add_action( 'admin_post_olisearch_include_product',[ $this, 'handle_include_product' ] );
        add_action( 'wp_ajax_olisearch_search_products',   [ $this, 'ajax_search_products' ] );
        add_action( 'admin_post_olisearch_connect',        [ $this, 'handle_connect' ] );
        add_action( 'admin_init',                          [ $this, 'handle_connect_return' ] );
    }

    // -------------------------------------------------------------------------
    // Menu
    // -------------------------------------------------------------------------

    public function register_menu(): void {
        add_menu_page(
            __( 'OlisearchWidget', 'olisearch-widget-for-woocommerce' ),
            __( 'OlisearchWidget', 'olisearch-widget-for-woocommerce' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'page_list' ],
            'dashicons-search',
            56
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Search Engines', 'olisearch-widget-for-woocommerce' ),
            __( 'Search Engines', 'olisearch-widget-for-woocommerce' ),
            'manage_options',
            self::MENU_SLUG,
            [ $this, 'page_list' ]
        );

        add_submenu_page(
            self::MENU_SLUG,
            __( 'Add Search Engine', 'olisearch-widget-for-woocommerce' ),
            __( 'Add New', 'olisearch-widget-for-woocommerce' ),
            'manage_options',
            self::MENU_SLUG . '-new',
            [ $this, 'page_form' ]
        );
    }

    public function enqueue_assets( string $hook ): void {
        if ( strpos( $hook, self::MENU_SLUG ) === false ) {
            return;
        }
        wp_enqueue_style(
            'olisearch-admin',
            OLISEARCH_WIDGET_PLUGIN_URL . 'admin/css/admin.css',
            [],
            OLISEARCH_VERSION
        );
        wp_enqueue_script(
            'olisearch-admin',
            OLISEARCH_WIDGET_PLUGIN_URL . 'admin/js/admin.js',
            [ 'jquery' ],
            OLISEARCH_VERSION,
            true
        );
        wp_localize_script( 'olisearch-admin', 'olisearchAdmin', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
            'i18n'      => [
                'confirm_delete' => __( 'Delete this search engine?', 'olisearch-widget-for-woocommerce' ),
            ],
        ] );
    }

    // -------------------------------------------------------------------------
    // List page
    // -------------------------------------------------------------------------

    public function page_list(): void {
        // "Conectar con OliSearch" in progress: the form admin.js sends to the panel
        $connect_form = get_transient( self::connect_form_key() );
        if ( is_array( $connect_form ) ) {
            delete_transient( self::connect_form_key() );
            include OLISEARCH_WIDGET_PLUGIN_DIR . 'admin/views/connect.php';
            return;
        }

        $engines = Olisearch_Engine::all();
        $notice  = $this->get_transient_notice();
        include OLISEARCH_WIDGET_PLUGIN_DIR . 'admin/views/list.php';
    }

    private static function connect_form_key(): string {
        return 'olisearch_connect_form_' . get_current_user_id();
    }

    // -------------------------------------------------------------------------
    // Form page (create / edit)
    // -------------------------------------------------------------------------

    public function page_form(): void {
        // Read-only display of a listing row; no state change, so no nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $engine_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        $engine    = $engine_id ? Olisearch_Engine::find( $engine_id ) : new Olisearch_Engine();

        if ( $engine_id && ! $engine ) {
            wp_die( esc_html__( 'Search engine not found.', 'olisearch-widget-for-woocommerce' ) );
        }

        // Data for selects
        $available_languages = $this->get_available_languages();
        $available_currencies = $this->get_available_currencies();
        $available_roles     = $this->get_available_roles();
        $available_image_sizes = $this->get_image_sizes();
        $attribute_groups    = Olisearch_Tools::get_attribute_groups();
        $meta_keys           = Olisearch_Tools::get_product_meta_keys();

        // Excluded products for this engine
        $excluded_products = [];
        if ( $engine->id ) {
            foreach ( $engine->get_excluded_product_ids() as $pid ) {
                $product = wc_get_product( $pid );
                if ( $product ) {
                    $excluded_products[] = [
                        'id'   => $pid,
                        'name' => $product->get_name(),
                        'sku'  => $product->get_sku(),
                    ];
                }
            }
        }

        $notice = $this->get_transient_notice();
        include OLISEARCH_WIDGET_PLUGIN_DIR . 'admin/views/form.php';
    }

    // -------------------------------------------------------------------------
    // CRUD handlers
    // -------------------------------------------------------------------------

    public function handle_save(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized' );
        }
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        $engine_id = isset( $_POST['engine_id'] ) ? absint( wp_unslash( $_POST['engine_id'] ) ) : 0;
        $engine    = $engine_id ? Olisearch_Engine::find( $engine_id ) : new Olisearch_Engine();

        if ( ! $engine ) {
            wp_die( esc_html__( 'Search engine not found.', 'olisearch-widget-for-woocommerce' ) );
        }

        // Sanitize and assign
        $engine->name             = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $engine->url              = esc_url_raw( wp_unslash( $_POST['url'] ?? 'https://panel.olisearch.com' ) );
        $engine->clientid         = sanitize_text_field( wp_unslash( $_POST['clientid'] ?? '' ) );
        $engine->iso_lang         = sanitize_text_field( wp_unslash( $_POST['iso_lang'] ?? 'es' ) );
        $engine->currency         = sanitize_text_field( wp_unslash( $_POST['currency'] ?? 'EUR' ) );
        $engine->user_role        = sanitize_text_field( wp_unslash( $_POST['user_role'] ?? '' ) );
        $engine->image_size       = sanitize_text_field( wp_unslash( $_POST['image_size'] ?? 'woocommerce_thumbnail' ) );
        $engine->prices_use_tax   = isset( $_POST['prices_use_tax'] );
        $engine->show_prices      = isset( $_POST['show_prices'] );
        $engine->showStock        = isset( $_POST['showStock'] );
        $engine->features_on      = isset( $_POST['features_on'] );
        $engine->features_select  = implode( ',', array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['features_select'] ?? [] ) ) ) );
        $engine->attributes_on    = isset( $_POST['attributes_on'] );
        $engine->attributes_select= implode( ',', array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['attributes_select'] ?? [] ) ) ) );

        // Selector, colour, logo and discount badge are no longer edited here (they are set
        // in the OliSearch panel, Apariencia): values saved by older versions are kept.

        $engine->save();

        $this->set_transient_notice( 'success', __( 'Search engine saved successfully.', 'olisearch-widget-for-woocommerce' ) );

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-new&id=' . $engine->id ) );
        exit;
    }

    public function handle_delete(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized' );
        }
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        $engine_id = isset( $_POST['engine_id'] ) ? absint( wp_unslash( $_POST['engine_id'] ) ) : 0;
        if ( $engine_id ) {
            Olisearch_Engine::delete( $engine_id );
            $this->set_transient_notice( 'success', __( 'Search engine deleted.', 'olisearch-widget-for-woocommerce' ) );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
        exit;
    }

    public function handle_exclude_product(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized' );
        }
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        $engine_id  = isset( $_POST['engine_id'] )  ? absint( wp_unslash( $_POST['engine_id'] ) )  : 0;
        $product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
        $engine     = Olisearch_Engine::find( $engine_id );

        if ( $engine && $product_id ) {
            $engine->add_excluded_product( $product_id );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-new&id=' . $engine_id ) );
        exit;
    }

    public function handle_include_product(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Unauthorized' );
        }
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        $engine_id  = isset( $_POST['engine_id'] )  ? absint( wp_unslash( $_POST['engine_id'] ) )  : 0;
        $product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
        $engine     = Olisearch_Engine::find( $engine_id );

        if ( $engine && $product_id ) {
            $engine->remove_excluded_product( $product_id );
        }

        wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-new&id=' . $engine_id ) );
        exit;
    }

    // -------------------------------------------------------------------------
    // AJAX: product search for the exclusion panel
    // -------------------------------------------------------------------------

    public function ajax_search_products(): void {
        check_ajax_referer( self::NONCE_ACTION, 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );
        if ( strlen( $term ) < 2 ) {
            wp_send_json_success( [] );
        }

        $query = new WP_Query( [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 20,
            's'              => $term,
            'fields'         => 'ids',
        ] );

        $results = [];
        foreach ( $query->posts as $pid ) {
            $product   = wc_get_product( $pid );
            $results[] = [
                'id'   => $pid,
                'name' => $product ? $product->get_name() : '',
                'sku'  => $product ? $product->get_sku()  : '',
            ];
        }

        wp_send_json_success( $results );
    }

    // -------------------------------------------------------------------------
    // "Conectar con OliSearch"
    // -------------------------------------------------------------------------

    /**
     * Prepares the engines and sends the browser to the panel with a POST form (the feed
     * URLs carry the token: this way they do not end up in URLs or logs).
     */
    public function handle_connect(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', 'olisearch-widget-for-woocommerce' ) );
        }
        check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );

        $panel_url = Olisearch_Connect::set_panel_url( (string) wp_unslash( $_POST['panel_url'] ?? '' ) );
        $engines   = Olisearch_Connect::prepare_engines( $panel_url );

        if ( ! $engines ) {
            $this->set_transient_notice( 'error', __( 'The shop has no language and currency to connect.', 'olisearch-widget-for-woocommerce' ) );
            wp_safe_redirect( Olisearch_Connect::return_url() );
            exit;
        }

        $fields = [
            'shop_name'  => get_bloginfo( 'name' ),
            'shop_url'   => home_url( '/' ),
            'return_url' => Olisearch_Connect::return_url( true ),
            'state'      => Olisearch_Connect::new_state(),
        ];
        foreach ( $engines as $i => $engine ) {
            foreach ( $engine as $name => $value ) {
                $fields[ 'engines[' . $i . '][' . $name . ']' ] = $value;
            }
        }

        // The list page prints this form and admin.js submits it to the panel
        set_transient( self::connect_form_key(), [
            'action' => $panel_url . '/api/woocommerce/connect',
            'fields' => $fields,
        ], 5 * MINUTE_IN_SECONDS );

        wp_safe_redirect( Olisearch_Connect::return_url() );
        exit;
    }

    /** Back from the panel: redeems the code for the Client IDs. */
    public function handle_connect_return(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below.
        if ( ( $_GET['page'] ?? '' ) !== self::MENU_SLUG || empty( $_GET['olisearch_code'] ) ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // Nonce in the return URL sent to the panel, plus the single-use state
        $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, Olisearch_Connect::RETURN_NONCE ) ) {
            wp_die( esc_html__( 'The link has expired. Click "Connect to OliSearch" again.', 'olisearch-widget-for-woocommerce' ) );
        }

        $count = Olisearch_Connect::finish(
            sanitize_text_field( wp_unslash( $_GET['olisearch_code'] ) ),
            sanitize_text_field( wp_unslash( $_GET['olisearch_state'] ?? '' ) )
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( $count === false ) {
            $this->set_transient_notice( 'error', __( 'The connection with OliSearch could not be completed. Click "Connect to OliSearch" again.', 'olisearch-widget-for-woocommerce' ) );
        } else {
            $this->set_transient_notice( 'success', sprintf(
                /* translators: %d: number of search engines */
                __( 'Your shop is connected to OliSearch: %d search engines ready. The catalogue is being synced; the search will show up in your shop in a few minutes.', 'olisearch-widget-for-woocommerce' ),
                $count
            ) );
        }

        // Without the code in the URL: reloading the page does not repeat the exchange
        wp_safe_redirect( Olisearch_Connect::return_url() );
        exit;
    }

    // -------------------------------------------------------------------------
    // Data for selects
    // -------------------------------------------------------------------------

    private function get_available_languages(): array {
        return Olisearch_Tools::get_languages();
    }

    private function get_available_currencies(): array {
        if ( function_exists( 'get_woocommerce_currencies' ) ) {
            return get_woocommerce_currencies();
        }
        return [ 'EUR' => 'Euro', 'USD' => 'US Dollar', 'GBP' => 'Pound Sterling' ];
    }

    private function get_available_roles(): array {
        $roles   = [ '' => __( 'All users', 'olisearch-widget-for-woocommerce' ) ];
        $wp_roles = wp_roles();
        foreach ( $wp_roles->roles as $slug => $role ) {
            $roles[ $slug ] = $role['name'];
        }
        return $roles;
    }

    private function get_image_sizes(): array {
        $sizes  = [ '' => __( 'Default', 'olisearch-widget-for-woocommerce' ) ];
        foreach ( get_intermediate_image_sizes() as $size ) {
            $sizes[ $size ] = $size;
        }
        return $sizes;
    }

    // -------------------------------------------------------------------------
    // Admin notices via transient
    // -------------------------------------------------------------------------

    private function set_transient_notice( string $type, string $message ): void {
        set_transient( 'olisearch_notice_' . get_current_user_id(), [ 'type' => $type, 'message' => $message ], 60 );
    }

    private function get_transient_notice(): ?array {
        $key    = 'olisearch_notice_' . get_current_user_id();
        $notice = get_transient( $key );
        delete_transient( $key );
        return $notice ?: null;
    }
}
