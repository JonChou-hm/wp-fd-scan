<?php
namespace ChileShippingFW;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-csp-rate-storage.php';

class Admin {
    const PRO_URL = 'https://craftart.cl/tienda/plugin-de-envios-para-woocommerce-chile/';
    const REVIEW_URL = 'https://wordpress.org/support/plugin/chile-shipping-for-woocommerce/reviews/#new-post';
    const RATING_PROMPT_OPTION = 'chileshippingfw_rating_prompt';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
        add_action( 'admin_post_chileshippingfw_rating_prompt', array( __CLASS__, 'handle_rating_prompt_action' ) );
        add_action( 'wp_ajax_chileshippingfw_dismiss_promo', array( __CLASS__, 'dismiss_pro_promo' ) );
        add_action( 'wp_ajax_' . Rate_Storage::NONCE, array( Rate_Storage::class, 'ajax_save' ) );
        add_action( 'load-options.php', array( __CLASS__, 'require_complete_options_form' ) );
        add_filter( 'plugin_action_links_' . CHILESHIPPINGFW_BASENAME, array( __CLASS__, 'plugin_action_links' ) );
    }

    public static function add_menu() {
        $suite_class = self::suite_registry_class();

        if ( '' !== $suite_class ) {
            call_user_func( array( $suite_class, 'register_plugin' ), self::suite_plugin_args() );
            return;
        }

        add_submenu_page(
            'woocommerce',
            __( 'Chile Shipping', 'chile-shipping-for-woocommerce' ),
            __( 'Chile Shipping', 'chile-shipping-for-woocommerce' ),
            'manage_woocommerce',
            'chile-shipping-for-woocommerce',
            array( __CLASS__, 'render_page' )
        );
    }

    /**
     * Prefer the real CraftArt Suite registry when it is installed. The bundled
     * bridge is used only as a fallback so the admin does not create a second
     * Suite menu beside the real one.
     *
     * @return string Class name that can register the plugin, or empty string.
     */
    private static function suite_registry_class() {
        $candidates = array(
            '\CraftArt_Suite_UI',
            '\CraftArt\Suite\UI',
            '\ChileShippingFW_Suite_UI',
        );

        foreach ( $candidates as $candidate ) {
            if ( class_exists( $candidate ) && is_callable( array( $candidate, 'register_plugin' ) ) ) {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Shared Suite metadata for Chile Shipping.
     *
     * @return array<string,mixed>
     */
    private static function suite_plugin_args() {
        return array(
            'slug'        => 'chile-shipping-for-woocommerce',
            'page_title'  => __( 'Chile Shipping for WooCommerce', 'chile-shipping-for-woocommerce' ),
            'menu_title'  => __( 'Chile Shipping', 'chile-shipping-for-woocommerce' ),
            'description' => __( 'Tarifas por comuna y couriers para tiendas WooCommerce en Chile.', 'chile-shipping-for-woocommerce' ),
            'capability'  => 'manage_woocommerce',
            'callback'    => array( __CLASS__, 'render_page' ),
            'status'      => __( 'Activo', 'chile-shipping-for-woocommerce' ),
            'badge'       => __( 'Gratis', 'chile-shipping-for-woocommerce' ),
            'version'     => CHILESHIPPINGFW_VERSION,
            'position'    => 10,
            'assets_url'  => CHILESHIPPINGFW_URL . 'assets/',
            'assets_path' => CHILESHIPPINGFW_PATH . 'assets/',
            'text_domain' => 'chile-shipping-for-woocommerce',
        );
    }

    public static function register_settings() {
        register_setting( 'chileshippingfw_settings_group', 'chileshippingfw_settings', array( __CLASS__, 'sanitize_settings' ) );
        register_setting( 'chileshippingfw_settings_group', 'chileshippingfw_commune_rates', array( __CLASS__, 'sanitize_commune_rates' ) );
        register_setting( 'chileshippingfw_settings_group', 'chileshippingfw_custom_carriers', array( __CLASS__, 'sanitize_custom_carriers' ) );
        register_setting( 'chileshippingfw_settings_group', 'chileshippingfw_courier_rates', array( __CLASS__, 'sanitize_courier_rates' ) );
        register_setting( 'chileshippingfw_settings_group', 'chileshippingfw_carrier_free_shipping', array( __CLASS__, 'sanitize_carrier_free_shipping' ) );

        /**
         * Allows extensions to register additional settings in the same settings group.
         *
         * @since 1.6.0
         */
        do_action( 'chileshippingfw_register_settings' );
    }

    public static function exclude_rates_from_options_form( $allowed ) {
        if ( isset( $allowed['chileshippingfw_settings_group'] ) ) {
            $allowed['chileshippingfw_settings_group'] = array_diff( $allowed['chileshippingfw_settings_group'], Rate_Storage::OPTIONS );
        }
        return $allowed;
    }

    public static function require_complete_options_form() {
        // Route this check only for the native settings form. options.php verifies
        // capabilities and the settings nonce before persisting any options.
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ||
            'chileshippingfw_settings_group' !== ( $_POST['option_page'] ?? '' ) ) {
            return;
        }
        if ( '1' === ( $_POST['chileshippingfw_options_complete'] ?? '' ) &&
            ! array_intersect( array_keys( $_POST ), Rate_Storage::OPTIONS ) ) {
            // WordPress adds registered settings to its allowed list at the default priority.
            add_filter( 'allowed_options', array( __CLASS__, 'exclude_rates_from_options_form' ), PHP_INT_MAX );
            return;
        }
        wp_die(
            esc_html__( 'La solicitud está incompleta o usa un formulario antiguo. Abre de nuevo los ajustes de Chile Shipping y vuelve a intentarlo. No se guardaron cambios.', 'chile-shipping-for-woocommerce' ),
            '',
            array( 'response' => 400, 'back_link' => true )
        );
    }

    public static function enqueue_assets( $hook ) {
        if ( false === strpos( (string) $hook, 'chile-shipping-for-woocommerce' ) ) {
            return;
        }

        $admin_css_path    = CHILESHIPPINGFW_PATH . 'assets/css/admin.css';
        $admin_css_version = file_exists( $admin_css_path ) ? CHILESHIPPINGFW_VERSION . '.' . filemtime( $admin_css_path ) : CHILESHIPPINGFW_VERSION;

        wp_enqueue_style(
            'chileshippingfw-admin',
            CHILESHIPPINGFW_URL . 'assets/css/admin.css',
            array(),
            $admin_css_version
        );

        wp_enqueue_script(
            'chileshippingfw-admin',
            CHILESHIPPINGFW_URL . 'assets/js/admin.js',
            array(),
            CHILESHIPPINGFW_VERSION . '.' . filemtime( CHILESHIPPINGFW_PATH . 'assets/js/admin.js' ),
            true
        );

        /**
         * Allows extensions to enqueue assets only on Chile Shipping admin screens.
         *
         * @since 1.6.0
         */
        do_action( 'chileshippingfw_admin_enqueue_assets', $hook );
    }

    public static function plugin_action_links( $links ) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=chile-shipping-for-woocommerce' ) ),
            esc_html__( 'Ajustes', 'chile-shipping-for-woocommerce' )
        );

        $pro_link = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( self::PRO_URL ),
            esc_html__( 'Chile Shipping PRO', 'chile-shipping-for-woocommerce' )
        );

        array_unshift( $links, $settings_link, $pro_link );
        return $links;
    }

    public static function handle_rating_prompt_action() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'No tienes permisos para realizar esta acción.', 'chile-shipping-for-woocommerce' ) );
        }

        check_admin_referer( 'chileshippingfw_rating_prompt' );

        $rating_action = isset( $_GET['rating_action'] ) ? sanitize_key( wp_unslash( $_GET['rating_action'] ) ) : '';
        $prompt_state  = self::rating_prompt_state();

        if ( 'later' === $rating_action ) {
            $prompt_state['later_until'] = time() + ( 14 * DAY_IN_SECONDS );
        } elseif ( 'dismiss' === $rating_action || 'rate' === $rating_action ) {
            $prompt_state['dismissed']   = 'yes';
            $prompt_state['later_until'] = 0;
        }

        update_option( self::RATING_PROMPT_OPTION, $prompt_state, false );

        if ( 'rate' === $rating_action ) {
            add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_wordpress_org_redirect_host' ) );
            wp_safe_redirect( esc_url_raw( self::REVIEW_URL ) );
            exit;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=chile-shipping-for-woocommerce' ) );
        exit;
    }

    private static function rating_prompt_state() {
        $state = get_option( self::RATING_PROMPT_OPTION, array() );
        $state = is_array( $state ) ? $state : array();

        return wp_parse_args(
            $state,
            array(
                'dismissed'   => 'no',
                'later_until' => 0,
            )
        );
    }

    public static function allow_wordpress_org_redirect_host( $hosts ) {
        $hosts[] = 'wordpress.org';
        return array_unique( $hosts );
    }

    private static function should_show_rating_prompt( $configured_rates, $configured_couriers ) {
        if ( (int) $configured_rates + (int) $configured_couriers < 1 ) {
            return false;
        }

        $prompt_state = self::rating_prompt_state();

        if ( 'yes' === ( $prompt_state['dismissed'] ?? 'no' ) ) {
            return false;
        }

        if ( ! empty( $prompt_state['later_until'] ) && time() < (int) $prompt_state['later_until'] ) {
            return false;
        }

        return true;
    }

    private static function rating_prompt_action_url( $rating_action ) {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action'        => 'chileshippingfw_rating_prompt',
                    'rating_action' => sanitize_key( $rating_action ),
                ),
                admin_url( 'admin-post.php' )
            ),
            'chileshippingfw_rating_prompt'
        );
    }

    public static function sanitize_settings( $input ) {
        $input = is_array( $input ) ? $input : array();

        return array(
            'enabled'           => ( empty( $input['enabled'] ) || 'no' === $input['enabled'] ) ? 'no' : 'yes',
            'free_shipping_min' => isset( $input['free_shipping_min'] ) && '' !== $input['free_shipping_min'] ? wc_format_decimal( wp_unslash( $input['free_shipping_min'] ) ) : '',
            'debug_mode'        => empty( $input['debug_mode'] ) ? 'no' : 'yes',
            'tariff_price_mode' => isset( $input['tariff_price_mode'] ) && 'net' === $input['tariff_price_mode'] ? 'net' : 'gross',
        );
    }

    public static function sanitize_commune_rates( $input ) {
        $input         = is_array( $input ) ? $input : array();
        $catalog_index = Data::commune_catalog_index();
        $clean         = array();
        $seen          = array();

        foreach ( $input as $row ) {
            if ( ! is_array( $row ) || empty( $row['commune'] ) ) {
                continue;
            }

            $commune_key = Data::normalize_commune_name( sanitize_text_field( wp_unslash( $row['commune'] ) ) );
            if ( isset( $seen[ $commune_key ] ) || ! isset( $catalog_index[ $commune_key ] ) ) {
                continue;
            }

            $catalog_row = $catalog_index[ $commune_key ];
            $clean[] = array(
                'region_code' => $catalog_row['region_code'],
                'region_name' => $catalog_row['region_name'],
                'commune'     => $catalog_row['commune'],
                'cost'        => isset( $row['cost'] ) && '' !== $row['cost'] ? wc_format_decimal( wp_unslash( $row['cost'] ) ) : '',
            );
            $seen[ $commune_key ] = true;
        }

        return Data::merge_rates_with_catalog( $clean );
    }

    public static function sanitize_custom_carriers( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }

        $rows  = array();
        $seen  = array();
        $built = Data::built_in_carriers();

        foreach ( $input as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $label   = isset( $row['label'] ) ? sanitize_text_field( wp_unslash( $row['label'] ) ) : '';
            $slug    = isset( $row['slug'] ) ? sanitize_title( wp_unslash( $row['slug'] ) ) : '';
            $note    = isset( $row['note'] ) ? sanitize_text_field( wp_unslash( $row['note'] ) ) : '';
            $enabled = empty( $row['enabled'] ) ? 'no' : 'yes';

            if ( '' === $label && '' === $slug && '' === $note ) {
                continue;
            }

            if ( '' === $slug && '' !== $label ) {
                $slug = sanitize_title( $label );
            }
            if ( '' === $slug || isset( $built[ $slug ] ) || isset( $seen[ $slug ] ) ) {
                continue;
            }

            $rows[] = array(
                'enabled' => $enabled,
                'label'   => '' !== $label ? $label : ucfirst( str_replace( '-', ' ', $slug ) ),
                'slug'    => $slug,
                'note'    => $note,
            );
            $seen[ $slug ] = true;
        }

        return array_values( $rows );
    }

    public static function sanitize_courier_rates( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }

        $carrier_options = Data::carrier_options( true );
        $catalog_index   = Data::commune_catalog_index();
        $rows            = array();
        $seen            = array();

        foreach ( $input as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $carrier_slug = isset( $row['carrier_slug'] ) ? sanitize_title( wp_unslash( $row['carrier_slug'] ) ) : '';
            $commune_key  = isset( $row['commune'] ) ? Data::normalize_commune_name( wp_unslash( $row['commune'] ) ) : '';
            $cost         = isset( $row['cost'] ) && '' !== $row['cost'] ? wc_format_decimal( wp_unslash( $row['cost'] ) ) : '';

            if ( '' === $carrier_slug || '' === $commune_key || '' === $cost ) {
                continue;
            }
            if ( ! isset( $catalog_index[ $commune_key ] ) ) {
                continue;
            }

            /*
             * Allow newly created custom couriers to keep their tariff values on
             * the same save cycle. The slug is sanitized and the row is still
             * tied to a valid commune, so the value becomes visible as soon as
             * the custom courier exists in the carrier list.
             */
            if ( ! isset( $carrier_options[ $carrier_slug ] ) && ! preg_match( '/^[a-z0-9-]+$/', $carrier_slug ) ) {
                continue;
            }

            $key = $carrier_slug . '|' . $commune_key;
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $catalog_row = $catalog_index[ $commune_key ];
            $rows[] = array(
                'enabled'      => 'yes',
                'carrier_slug' => $carrier_slug,
                'region_code'  => $catalog_row['region_code'],
                'region_name'  => $catalog_row['region_name'],
                'commune'      => $catalog_row['commune'],
                'cost'         => $cost,
            );
            $seen[ $key ] = true;
        }

        return array_values( $rows );
    }

    public static function sanitize_carrier_free_shipping( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }

        $carrier_options = Data::carrier_options( true );
        $rows            = array();
        $seen            = array();

        foreach ( $input as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $carrier_slug = isset( $row['carrier_slug'] ) ? sanitize_title( wp_unslash( $row['carrier_slug'] ) ) : '';
            $enabled      = empty( $row['enabled'] ) ? 'no' : 'yes';
            $subtotal_min = isset( $row['subtotal_min'] ) && '' !== $row['subtotal_min'] ? wc_format_decimal( wp_unslash( $row['subtotal_min'] ) ) : '';

            if ( '' === $carrier_slug || ! isset( $carrier_options[ $carrier_slug ] ) || isset( $seen[ $carrier_slug ] ) ) {
                continue;
            }
            if ( 'no' === $enabled && '' === $subtotal_min ) {
                continue;
            }

            $rows[] = array(
                'enabled'      => $enabled,
                'carrier_slug' => $carrier_slug,
                'subtotal_min' => $subtotal_min,
            );
            $seen[ $carrier_slug ] = true;
        }

        return array_values( $rows );
    }

    public static function carrier_free_shipping_rows( $saved_rows = array(), $carrier_options = null ) {
        if ( null === $carrier_options ) {
            $carrier_options = Data::carrier_options();
        }

        $indexed = array();
        if ( is_array( $saved_rows ) ) {
            foreach ( $saved_rows as $row ) {
                if ( ! is_array( $row ) || empty( $row['carrier_slug'] ) ) {
                    continue;
                }
                $slug = sanitize_title( $row['carrier_slug'] );
                $indexed[ $slug ] = array(
                    'enabled'      => empty( $row['enabled'] ) ? 'no' : ( 'yes' === $row['enabled'] ? 'yes' : 'no' ),
                    'subtotal_min' => isset( $row['subtotal_min'] ) && '' !== $row['subtotal_min'] ? wc_format_decimal( $row['subtotal_min'] ) : '',
                );
            }
        }

        $rows = array();
        foreach ( $carrier_options as $carrier_slug => $carrier_label ) {
            $carrier_slug = sanitize_title( $carrier_slug );
            if ( '' === $carrier_slug ) {
                continue;
            }

            $saved = isset( $indexed[ $carrier_slug ] ) ? $indexed[ $carrier_slug ] : array();
            $rows[] = array(
                'enabled'       => isset( $saved['enabled'] ) ? $saved['enabled'] : 'no',
                'carrier_slug'  => $carrier_slug,
                'carrier_label' => sanitize_text_field( $carrier_label ),
                'subtotal_min'  => isset( $saved['subtotal_min'] ) ? $saved['subtotal_min'] : '',
            );
        }

        return $rows;
    }

    private static function settings() {
        return wp_parse_args(
            get_option( 'chileshippingfw_settings', array() ),
            array(
                'enabled'           => 'yes',
                'free_shipping_min' => '',
                'debug_mode'        => 'no',
                'tariff_price_mode' => 'gross',
            )
        );
    }

    private static function count_configured_costs( $rows ) {
        $count = 0;
        foreach ( (array) $rows as $row ) {
            if ( is_array( $row ) && isset( $row['cost'] ) && '' !== (string) $row['cost'] ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Group general commune-rate rows by region for a cleaner admin table.
     *
     * @param array<int,array<string,mixed>> $rows Rate rows.
     * @return array<string,array<string,mixed>>
     */
    private static function group_rates_by_region( $rows ) {
        $groups = array();

        foreach ( (array) $rows as $index => $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $region_code = ! empty( $row['region_code'] ) ? sanitize_key( $row['region_code'] ) : sanitize_key( isset( $row['region_name'] ) ? $row['region_name'] : 'region' );
            if ( '' === $region_code ) {
                $region_code = 'region';
            }

            if ( ! isset( $groups[ $region_code ] ) ) {
                $groups[ $region_code ] = array(
                    'region_code' => $region_code,
                    'region_name' => isset( $row['region_name'] ) ? sanitize_text_field( $row['region_name'] ) : '',
                    'rows'        => array(),
                    'configured'  => 0,
                );
            }

            $row['_index'] = $index;
            $groups[ $region_code ]['rows'][] = $row;

            if ( isset( $row['cost'] ) && '' !== (string) $row['cost'] ) {
                $groups[ $region_code ]['configured']++;
            }
        }

        return $groups;
    }

    /**
     * Group courier-rate rows by courier and by region.
     *
     * @param array<int,array<string,mixed>> $rows Rate rows.
     * @return array<string,array<string,mixed>>
     */
    private static function group_courier_rates_by_carrier_region( $rows ) {
        $groups = array();

        foreach ( (array) $rows as $index => $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $carrier_slug = ! empty( $row['carrier_slug'] ) ? sanitize_title( $row['carrier_slug'] ) : 'courier';
            $region_code  = ! empty( $row['region_code'] ) ? sanitize_key( $row['region_code'] ) : sanitize_key( isset( $row['region_name'] ) ? $row['region_name'] : 'region' );

            if ( '' === $carrier_slug ) {
                $carrier_slug = 'courier';
            }
            if ( '' === $region_code ) {
                $region_code = 'region';
            }

            if ( ! isset( $groups[ $carrier_slug ] ) ) {
                $groups[ $carrier_slug ] = array(
                    'carrier_slug'  => $carrier_slug,
                    'carrier_label' => isset( $row['carrier_label'] ) ? sanitize_text_field( $row['carrier_label'] ) : ucfirst( str_replace( '-', ' ', $carrier_slug ) ),
                    'regions'       => array(),
                    'configured'    => 0,
                    'total'         => 0,
                );
            }

            if ( ! isset( $groups[ $carrier_slug ]['regions'][ $region_code ] ) ) {
                $groups[ $carrier_slug ]['regions'][ $region_code ] = array(
                    'region_code' => $region_code,
                    'region_name' => isset( $row['region_name'] ) ? sanitize_text_field( $row['region_name'] ) : '',
                    'rows'        => array(),
                    'configured'  => 0,
                );
            }

            $row['_index'] = $index;
            $groups[ $carrier_slug ]['regions'][ $region_code ]['rows'][] = $row;
            $groups[ $carrier_slug ]['total']++;

            if ( isset( $row['cost'] ) && '' !== (string) $row['cost'] ) {
                $groups[ $carrier_slug ]['configured']++;
                $groups[ $carrier_slug ]['regions'][ $region_code ]['configured']++;
            }
        }

        return $groups;
    }

    /**
     * Returns whether a compatible commercial add-on has announced itself.
     *
     * @return bool
     */
    private static function is_pro_addon_active() {
        return (bool) apply_filters( 'chileshippingfw_pro_addon_active', false );
    }

    /**
     * Admin tabs exposed by the base plugin. Add-ons may append their own tabs.
     *
     * @return array<string,string>
     */
    private static function admin_tabs() {
        $tabs = array(
            'home'          => __( 'Inicio', 'chile-shipping-for-woocommerce' ),
            'general'       => __( 'Checkout', 'chile-shipping-for-woocommerce' ),
            'couriers'      => __( 'Couriers', 'chile-shipping-for-woocommerce' ),
            'free-shipping' => __( 'Envío gratis', 'chile-shipping-for-woocommerce' ),
            'rates'         => __( 'Tarifas por comuna', 'chile-shipping-for-woocommerce' ),
            'courier-rates' => __( 'Tarifas por courier', 'chile-shipping-for-woocommerce' ),
            'upgrade'       => self::is_pro_addon_active() ? __( 'PRO activo', 'chile-shipping-for-woocommerce' ) : __( 'Chile Shipping PRO', 'chile-shipping-for-woocommerce' ),
        );

        $tabs = apply_filters( 'chileshippingfw_admin_tabs', $tabs );

        return is_array( $tabs ) ? $tabs : array();
    }

    private static function pro_promo_campaign() {
        return array(
            'id'     => 'black-friday-2026',
            'active' => true,
            'starts' => '2026-11-27 00:00:00',
            'ends'   => '2026-11-30 23:59:59',
            'timezone' => 'America/Santiago',
            'discount' => 20,
            'image'  => 'assets/admin/img/chile-shipping-pro-promo.webp',
            'url'    => self::PRO_URL,
            'alt'    => __( 'Chile Shipping PRO: funciones avanzadas para gestionar tus envíos. Oferta por tiempo limitado: 20% de descuento.', 'chile-shipping-for-woocommerce' ),
            'label'  => __( 'Conocer Chile Shipping PRO (abre en una nueva pestaña)', 'chile-shipping-for-woocommerce' ),
        );
    }

    private static function pro_promo_visible( $campaign ) {
        if ( ! $campaign['active'] || self::is_pro_addon_active() || ! is_file( CHILESHIPPINGFW_PATH . $campaign['image'] ) ) {
            return false;
        }

        $dates = array();
        foreach ( array( 'starts', 'ends' ) as $key ) {
            $date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $campaign[ $key ], new \DateTimeZone( $campaign['timezone'] ) );
            if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $campaign[ $key ] ) {
                return false;
            }
            $dates[ $key ] = $date;
        }

        $now = current_datetime();
        if ( $dates['ends'] <= $dates['starts'] || $now < $dates['starts'] || $now->getTimestamp() > $dates['ends']->getTimestamp() ) {
            return false;
        }

        return ! get_user_meta( get_current_user_id(), 'chileshippingfw_promo_dismissed_' . $campaign['id'], true );
    }

    public static function dismiss_pro_promo() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array(), 403 );
        }
        check_ajax_referer( 'chileshippingfw_dismiss_promo', 'nonce' );
        $campaign = self::pro_promo_campaign();
        $campaign_id = isset( $_POST['campaign'] ) ? sanitize_key( wp_unslash( $_POST['campaign'] ) ) : '';
        if ( $campaign_id !== $campaign['id'] ) {
            wp_send_json_error( array(), 400 );
        }
        $meta_key = 'chileshippingfw_promo_dismissed_' . $campaign['id'];
        update_user_meta( get_current_user_id(), $meta_key, 1 );
        if ( ! get_user_meta( get_current_user_id(), $meta_key, true ) ) {
            wp_send_json_error( array(), 500 );
        }
        wp_send_json_success();
    }

    private static function render_pro_promo() {
        $campaign = self::pro_promo_campaign();

        if ( ! self::pro_promo_visible( $campaign ) ) {
            return;
        }

        $image_size = wp_getimagesize( CHILESHIPPINGFW_PATH . $campaign['image'] );
        ?>
        <div class="csp-pro-promo" data-campaign="<?php echo esc_attr( $campaign['id'] ); ?>" data-dismiss-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'chileshippingfw_dismiss_promo' ) ); ?>" data-dismiss-error="<?php esc_attr_e( 'No se pudo guardar el cierre. Inténtalo de nuevo.', 'chile-shipping-for-woocommerce' ); ?>">
            <button type="button" class="csp-pro-promo__dismiss" aria-label="<?php esc_attr_e( 'Cerrar promoción', 'chile-shipping-for-woocommerce' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
            <a class="csp-pro-promo__link" href="<?php echo esc_url( $campaign['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $campaign['label'] ); ?>">
                <img class="csp-pro-promo__image" src="<?php echo esc_url( CHILESHIPPINGFW_URL . $campaign['image'] ); ?>" alt="<?php echo esc_attr( $campaign['alt'] ); ?>" <?php if ( $image_size ) : ?>width="<?php echo esc_attr( $image_size[0] ); ?>" height="<?php echo esc_attr( $image_size[1] ); ?>"<?php endif; ?> decoding="async">
                <span class="screen-reader-text"><?php echo esc_html( $campaign['label'] ); ?></span>
                <span class="csp-pro-promo__mobile">
                    <strong><?php esc_html_e( 'Chile Shipping PRO', 'chile-shipping-for-woocommerce' ); ?></strong>
                    <span><?php esc_html_e( 'Potencia la gestión de tus envíos.', 'chile-shipping-for-woocommerce' ); ?></span>
                    <strong><?php /* translators: %d: promotional discount percentage. */ echo esc_html( sprintf( __( '%d%% de descuento', 'chile-shipping-for-woocommerce' ), $campaign['discount'] ) ); ?></strong>
                    <span class="csp-pro-promo__cta"><?php esc_html_e( 'Aprovechar oferta →', 'chile-shipping-for-woocommerce' ); ?></span>
                </span>
            </a>
        </div>
        <?php
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $settings              = self::settings();
        $rates                 = Data::merge_rates_with_catalog( get_option( 'chileshippingfw_commune_rates', array() ) );
        $carrier_options       = Data::carrier_options();
        $custom_carriers       = Data::custom_carriers( true );
        $courier_rates         = Data::merge_courier_rates_with_catalog( get_option( 'chileshippingfw_courier_rates', array() ), $carrier_options );
        $carrier_free_shipping = self::carrier_free_shipping_rows( get_option( 'chileshippingfw_carrier_free_shipping', array() ), $carrier_options );
        $rates_by_region       = self::group_rates_by_region( $rates );
        $courier_rate_groups   = self::group_courier_rates_by_carrier_region( $courier_rates );
        $configured_rates      = self::count_configured_costs( $rates );
        $configured_couriers   = self::count_configured_costs( $courier_rates );
        $active_custom         = 0;

        foreach ( $custom_carriers as $carrier ) {
            if ( is_array( $carrier ) && isset( $carrier['enabled'] ) && 'yes' === $carrier['enabled'] ) {
                $active_custom++;
            }
        }

        $enabled_label    = 'yes' === $settings['enabled'] ? __( 'Activo', 'chile-shipping-for-woocommerce' ) : __( 'Inactivo', 'chile-shipping-for-woocommerce' );
        $pro_addon_active = self::is_pro_addon_active();
        $tabs             = self::admin_tabs();
        $show_rating      = self::should_show_rating_prompt( $configured_rates, $configured_couriers );
        ?>
        <div class="wrap csp-admin-wrap">
            <h1><?php esc_html_e( 'Chile Shipping for WooCommerce', 'chile-shipping-for-woocommerce' ); ?></h1>
            <p><?php esc_html_e( 'Configura envíos por comuna y por courier con una interfaz simple, limpia y pensada para tiendas chilenas.', 'chile-shipping-for-woocommerce' ); ?></p>

            <?php self::render_pro_promo(); ?>

            <div class="csp-metrics" aria-label="<?php esc_attr_e( 'Resumen de Chile Shipping', 'chile-shipping-for-woocommerce' ); ?>">
                <div class="csp-metric">
                    <span class="csp-metric-label"><?php esc_html_e( 'Estado del plugin', 'chile-shipping-for-woocommerce' ); ?></span>
                    <strong class="csp-metric-value"><?php echo esc_html( $enabled_label ); ?></strong>
                </div>
                <div class="csp-metric">
                    <span class="csp-metric-label"><?php esc_html_e( 'Comunas incluidas', 'chile-shipping-for-woocommerce' ); ?></span>
                    <strong class="csp-metric-value"><?php echo esc_html( Data::total_communes() ); ?></strong>
                </div>
                <div class="csp-metric">
                    <span class="csp-metric-label"><?php esc_html_e( 'Tarifas por comuna', 'chile-shipping-for-woocommerce' ); ?></span>
                    <strong class="csp-metric-value"><?php echo esc_html( $configured_rates ); ?></strong>
                </div>
                <div class="csp-metric">
                    <span class="csp-metric-label"><?php esc_html_e( 'Tarifas por courier', 'chile-shipping-for-woocommerce' ); ?></span>
                    <strong class="csp-metric-value"><?php echo esc_html( $configured_couriers ); ?></strong>
                </div>
            </div>

            <form method="post" action="options.php" id="csp-settings-form" data-rate-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-rate-nonce="<?php echo esc_attr( wp_create_nonce( Rate_Storage::NONCE ) ); ?>">
                <?php settings_fields( 'chileshippingfw_settings_group' ); ?>

                <nav class="nav-tab-wrapper csp-nav-tabs" aria-label="<?php esc_attr_e( 'Navegación de Chile Shipping', 'chile-shipping-for-woocommerce' ); ?>">
                    <?php foreach ( $tabs as $tab_slug => $tab_label ) : ?>
                        <?php
                        $tab_slug  = sanitize_key( $tab_slug );
                        $tab_class = 'nav-tab';
                        if ( 'home' === $tab_slug ) {
                            $tab_class .= ' nav-tab-active';
                        }
                        if ( 'upgrade' === $tab_slug ) {
                            $tab_class .= ' csp-upgrade-tab';
                        }
                        ?>
                        <button type="button" class="<?php echo esc_attr( $tab_class ); ?>" data-csp-tab="<?php echo esc_attr( $tab_slug ); ?>"><span class="csp-tab-label"><?php echo esc_html( $tab_label ); ?></span></button>
                    <?php endforeach; ?>
                </nav>

                <?php if ( $show_rating ) : ?>
                    <div class="csp-card csp-rating-request" role="region" aria-label="<?php esc_attr_e( 'Solicitud de valoración', 'chile-shipping-for-woocommerce' ); ?>">
                        <div>
                            <h2><?php esc_html_e( '¿Chile Shipping te está ayudando?', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Si Chile Shipping te ha sido útil, una valoración en WordPress.org nos ayuda a seguir mejorándolo.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                        <div class="csp-rating-actions">
                            <a class="button button-primary" href="<?php echo esc_url( self::rating_prompt_action_url( 'rate' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Dejar una valoración', 'chile-shipping-for-woocommerce' ); ?></a>
                            <a class="button" href="<?php echo esc_url( self::rating_prompt_action_url( 'later' ) ); ?>"><?php esc_html_e( 'Quizás más tarde', 'chile-shipping-for-woocommerce' ); ?></a>
                            <a class="button-link csp-rating-dismiss" href="<?php echo esc_url( self::rating_prompt_action_url( 'dismiss' ) ); ?>"><?php esc_html_e( 'No volver a mostrar', 'chile-shipping-for-woocommerce' ); ?></a>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="csp-sticky-actions">
                    <div class="csp-sticky-left">
                        <strong><?php esc_html_e( 'Chile Shipping', 'chile-shipping-for-woocommerce' ); ?></strong>
                        <span id="csp-save-status" class="csp-save-status" role="status"><?php esc_html_e( 'Listo para guardar', 'chile-shipping-for-woocommerce' ); ?></span>
                    </div>
                    <div class="csp-sticky-right">
                        <?php submit_button( __( 'Guardar cambios', 'chile-shipping-for-woocommerce' ), 'primary button-large csp-save-button', 'submit', false ); ?>
                    </div>
                </div>

                <div class="csp-card csp-panel is-active" data-csp-panel="home">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Inicio rápido', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Un resumen simple para saber qué falta antes de mostrar envíos al cliente.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="csp-home-grid">
                        <div class="csp-general-group">
                            <h3><?php esc_html_e( 'Resumen rápido', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-home-status-list">
                                <span><strong><?php esc_html_e( 'Plugin:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( $enabled_label ); ?></span>
                                <span><strong><?php esc_html_e( 'Comunas con tarifa:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( $configured_rates ); ?></span>
                                <span><strong><?php esc_html_e( 'Tarifas por courier:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( $configured_couriers ); ?></span>
                                <span><strong><?php esc_html_e( 'Couriers disponibles:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( count( $carrier_options ) ); ?></span>
                                <span><strong><?php esc_html_e( 'Couriers personalizados activos:', 'chile-shipping-for-woocommerce' ); ?></strong> <?php echo esc_html( $active_custom ); ?></span>
                            </div>
                        </div>

                        <div class="csp-general-group">
                            <h3><?php esc_html_e( 'Accesos rápidos', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-quick-actions">
                                <button type="button" class="button button-primary csp-quick-jump" data-csp-jump="rates"><?php esc_html_e( 'Editar tarifas por comuna', 'chile-shipping-for-woocommerce' ); ?></button>
                                <button type="button" class="button csp-quick-jump" data-csp-jump="courier-rates"><?php esc_html_e( 'Editar tarifas por courier', 'chile-shipping-for-woocommerce' ); ?></button>
                                <button type="button" class="button csp-quick-jump" data-csp-jump="couriers"><?php esc_html_e( 'Gestionar couriers', 'chile-shipping-for-woocommerce' ); ?></button>
                                <button type="button" class="button csp-quick-jump" data-csp-jump="general"><?php esc_html_e( 'Ajustar checkout', 'chile-shipping-for-woocommerce' ); ?></button>
                                <button type="button" class="button csp-quick-jump" data-csp-jump="upgrade"><?php esc_html_e( 'Ver opción comercial', 'chile-shipping-for-woocommerce' ); ?></button>
                            </div>
                        </div>
                    </div>

                    <div class="csp-commercial-checklist" aria-label="<?php esc_attr_e( 'Checklist de configuración', 'chile-shipping-for-woocommerce' ); ?>">
                        <div class="csp-check-item <?php echo 'yes' === $settings['enabled'] ? 'is-done' : 'is-pending'; ?>">
                            <span class="csp-check-dot"></span>
                            <div><strong><?php esc_html_e( '1. Plugin activo', 'chile-shipping-for-woocommerce' ); ?></strong><small><?php echo 'yes' === $settings['enabled'] ? esc_html__( 'Chile Shipping está habilitado.', 'chile-shipping-for-woocommerce' ) : esc_html__( 'Actívalo para comenzar a mostrar envíos.', 'chile-shipping-for-woocommerce' ); ?></small></div>
                        </div>
                        <div class="csp-check-item <?php echo $configured_rates > 0 ? 'is-done' : 'is-pending'; ?>">
                            <span class="csp-check-dot"></span>
                            <div><strong><?php esc_html_e( '2. Tarifa general por comuna', 'chile-shipping-for-woocommerce' ); ?></strong><small><?php echo $configured_rates > 0 ? esc_html__( 'Ya hay comunas con precio configurado.', 'chile-shipping-for-woocommerce' ) : esc_html__( 'Carga al menos una tarifa para probar el checkout.', 'chile-shipping-for-woocommerce' ); ?></small></div>
                        </div>
                        <div class="csp-check-item <?php echo $configured_couriers > 0 ? 'is-done' : 'is-optional'; ?>">
                            <span class="csp-check-dot"></span>
                            <div><strong><?php esc_html_e( '3. Tarifas por courier', 'chile-shipping-for-woocommerce' ); ?></strong><small><?php echo $configured_couriers > 0 ? esc_html__( 'Los couriers con precio aparecerán como métodos separados.', 'chile-shipping-for-woocommerce' ) : esc_html__( 'Opcional: agrega precios por courier si quieres separar Chilexpress, Starken, Bluexpress u otros.', 'chile-shipping-for-woocommerce' ); ?></small></div>
                        </div>
                        <div class="csp-check-item is-optional">
                            <span class="csp-check-dot"></span>
                            <div><strong><?php esc_html_e( '4. Zona de envío WooCommerce', 'chile-shipping-for-woocommerce' ); ?></strong><small><?php esc_html_e( 'Recuerda agregar el método Chile Shipping dentro de una zona de envío de WooCommerce.', 'chile-shipping-for-woocommerce' ); ?></small></div>
                        </div>
                    </div>

                    <div class="csp-soft-note csp-soft-note-clean">
                        <strong><?php esc_html_e( 'Recomendación', 'chile-shipping-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'Parte por tarifas por comuna. Si necesitas mostrar varias opciones en checkout, configura tarifas por courier.', 'chile-shipping-for-woocommerce' ); ?></span>
                    </div>

                </div>

                <div class="csp-card csp-panel" data-csp-panel="general">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Checkout y cálculo básico', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Activa el cálculo de envíos, define envío gratis general y el modo de precio usado en las tablas.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="csp-general-layout">
                        <div class="csp-general-group">
                            <h3><?php esc_html_e( 'Operación', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-grid csp-grid-general">
                                <label class="csp-field csp-field-checkbox csp-feature-card">
                                    <span><?php esc_html_e( 'Activar plugin', 'chile-shipping-for-woocommerce' ); ?></span>
                                    <input type="checkbox" name="chileshippingfw_settings[enabled]" value="yes" <?php checked( $settings['enabled'], 'yes' ); ?>>
                                    <small><?php esc_html_e( 'Habilita el cálculo de envío por comuna y por courier.', 'chile-shipping-for-woocommerce' ); ?></small>
                                </label>

                                <label class="csp-field csp-feature-card">
                                    <span><?php esc_html_e( 'Envío gratis general desde', 'chile-shipping-for-woocommerce' ); ?></span>
                                    <input type="number" min="0" step="1" name="chileshippingfw_settings[free_shipping_min]" value="<?php echo esc_attr( $settings['free_shipping_min'] ); ?>" placeholder="30000">
                                    <small><?php esc_html_e( 'Déjalo vacío si no quieres usar envío gratis general.', 'chile-shipping-for-woocommerce' ); ?></small>
                                </label>

                                <label class="csp-field csp-feature-card">
                                    <span><?php esc_html_e( 'Modo de precios', 'chile-shipping-for-woocommerce' ); ?></span>
                                    <?php Tariff_Tax_Admin::render_link(); ?>
                                    <input type="hidden" name="chileshippingfw_settings[tariff_price_mode]" value="<?php echo esc_attr( $settings['tariff_price_mode'] ); ?>">
                                    <small><?php esc_html_e( 'Define si las tarifas ingresadas ya incluyen IVA o si deben convertirse a precio final.', 'chile-shipping-for-woocommerce' ); ?></small>
                                </label>

                                <label class="csp-field csp-field-checkbox csp-feature-card">
                                    <span><?php esc_html_e( 'Diagnóstico de pedido', 'chile-shipping-for-woocommerce' ); ?></span>
                                    <input type="checkbox" name="chileshippingfw_settings[debug_mode]" value="yes" <?php checked( $settings['debug_mode'], 'yes' ); ?>>
                                    <small><?php esc_html_e( 'Muestra datos técnicos de región/comuna en el pedido para revisar cálculos.', 'chile-shipping-for-woocommerce' ); ?></small>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="csp-card csp-panel" data-csp-panel="couriers">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Couriers disponibles', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Chilexpress, Starken y Bluexpress vienen incluidos. También puedes agregar couriers manuales para reparto propio u otros proveedores.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>

                    <div class="csp-general-layout">
                        <div class="csp-general-group">
                            <h3><?php esc_html_e( 'Couriers incluidos', 'chile-shipping-for-woocommerce' ); ?></h3>
                            <div class="csp-pill-row">
                                <?php foreach ( Data::built_in_carriers() as $slug => $label ) : ?>
                                    <span class="csp-pill"><?php echo esc_html( $label ); ?></span>
                                <?php endforeach; ?>
                            </div>
                            <p class="csp-muted"><?php esc_html_e( 'Estos couriers se pueden usar como métodos separados cuando configuras una tarifa para la comuna del cliente.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>

                        <div class="csp-general-group">
                            <div class="csp-section-head csp-section-head-compact">
                                <div>
                                    <h3><?php esc_html_e( 'Couriers personalizados', 'chile-shipping-for-woocommerce' ); ?></h3>
                                    <p><?php esc_html_e( 'Agrega couriers propios o proveedores locales. El slug debe ser único y simple.', 'chile-shipping-for-woocommerce' ); ?></p>
                                </div>
                            </div>
                            <div class="csp-table-wrap csp-table-wrap-small">
                                <table class="widefat striped csp-rates-table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e( 'Activo', 'chile-shipping-for-woocommerce' ); ?></th>
                                            <th><?php esc_html_e( 'Nombre visible', 'chile-shipping-for-woocommerce' ); ?></th>
                                            <th><?php esc_html_e( 'Slug interno', 'chile-shipping-for-woocommerce' ); ?></th>
                                            <th><?php esc_html_e( 'Nota interna', 'chile-shipping-for-woocommerce' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $custom_rows = array_values( $custom_carriers );
                                        for ( $i = 0; $i < 5; $i++ ) {
                                            $custom_rows[] = array( 'enabled' => 'yes', 'label' => '', 'slug' => '', 'note' => '' );
                                        }
                                        foreach ( $custom_rows as $index => $row ) :
                                            ?>
                                            <tr>
                                                <td><input type="checkbox" name="chileshippingfw_custom_carriers[<?php echo esc_attr( $index ); ?>][enabled]" value="1" <?php checked( 'yes', $row['enabled'] ); ?>></td>
                                                <td><input type="text" name="chileshippingfw_custom_carriers[<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $row['label'] ); ?>" placeholder="<?php esc_attr_e( 'Reparto local', 'chile-shipping-for-woocommerce' ); ?>"></td>
                                                <td><input type="text" name="chileshippingfw_custom_carriers[<?php echo esc_attr( $index ); ?>][slug]" value="<?php echo esc_attr( $row['slug'] ); ?>" placeholder="<?php esc_attr_e( 'reparto-local', 'chile-shipping-for-woocommerce' ); ?>"></td>
                                                <td><input type="text" name="chileshippingfw_custom_carriers[<?php echo esc_attr( $index ); ?>][note]" value="<?php echo esc_attr( $row['note'] ); ?>" placeholder="<?php esc_attr_e( 'Opcional', 'chile-shipping-for-woocommerce' ); ?>"></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="csp-card csp-panel" data-csp-panel="free-shipping">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Envío gratis por courier', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Define un monto mínimo distinto para cada courier. Este ajuste se aplica solo al courier correspondiente.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                    </div>
                    <div class="csp-table-wrap csp-table-wrap-small">
                        <table class="widefat striped csp-rates-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Courier', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php esc_html_e( 'Activar gratis', 'chile-shipping-for-woocommerce' ); ?></th>
                                    <th><?php esc_html_e( 'Monto mínimo', 'chile-shipping-for-woocommerce' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $carrier_free_shipping as $index => $row ) : ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo esc_html( $row['carrier_label'] ); ?></strong>
                                            <input type="hidden" name="chileshippingfw_carrier_free_shipping[<?php echo esc_attr( $index ); ?>][carrier_slug]" value="<?php echo esc_attr( $row['carrier_slug'] ); ?>">
                                        </td>
                                        <td><input type="checkbox" name="chileshippingfw_carrier_free_shipping[<?php echo esc_attr( $index ); ?>][enabled]" value="1" <?php checked( 'yes', $row['enabled'] ); ?>></td>
                                        <td><input type="number" class="small-text" min="0" step="1" name="chileshippingfw_carrier_free_shipping[<?php echo esc_attr( $index ); ?>][subtotal_min]" value="<?php echo esc_attr( $row['subtotal_min'] ); ?>" placeholder="50000"></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="csp-card csp-panel" data-csp-panel="rates">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Tarifas por comuna', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Tarifa general por comuna. Se usa como respaldo cuando no hay tarifa configurada por courier para esa comuna.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                        <div class="csp-toolbar-actions">
                            <input type="search" class="csp-rate-search" data-target="general" placeholder="<?php esc_attr_e( 'Buscar comuna o región...', 'chile-shipping-for-woocommerce' ); ?>">
                        </div>
                    </div>

                    <div class="csp-rate-groups" data-csp-rate-groups="general">
                        <?php $general_group_index = 0; ?>
                        <?php foreach ( $rates_by_region as $region_group ) : ?>
                            <?php
                            $general_group_open = 0 === $general_group_index || ! empty( $region_group['configured'] );
                            $general_group_index++;
                            ?>
                            <details class="csp-rate-group csp-region-group" data-csp-search-group="general" data-search="<?php echo esc_attr( strtolower( remove_accents( $region_group['region_name'] ) ) ); ?>" <?php echo $general_group_open ? 'open' : ''; ?>>
                                <summary>
                                    <span class="csp-rate-summary-title"><?php echo esc_html( $region_group['region_name'] ); ?></span>
                                    <span class="csp-rate-summary-meta"><?php /* translators: 1: total communes in the region, 2: communes with a configured price. */ echo esc_html( sprintf( __( '%1$d comunas · %2$d con tarifa', 'chile-shipping-for-woocommerce' ), count( $region_group['rows'] ), (int) $region_group['configured'] ) ); ?></span>
                                </summary>
                                <div class="csp-table-wrap csp-table-wrap-grouped">
                                    <table class="widefat striped csp-rates-table" data-table="general">
                                        <thead>
                                            <tr>
                                                <th><?php esc_html_e( 'Comuna', 'chile-shipping-for-woocommerce' ); ?></th>
                                                <th><?php esc_html_e( 'Tarifa', 'chile-shipping-for-woocommerce' ); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ( $region_group['rows'] as $row ) : ?>
                                                <tr data-search="<?php echo esc_attr( strtolower( remove_accents( $region_group['region_name'] . ' ' . $row['commune'] ) ) ); ?>">
                                                    <td>
                                                        <strong><?php echo esc_html( $row['commune'] ); ?></strong>
                                                    </td>
                                                    <td><input class="small-text" type="number" min="0" step="any" data-rate-commune="<?php echo esc_attr( $row['commune'] ); ?>" data-rate-region="<?php echo esc_attr( $row['region_code'] ); ?>" value="<?php echo esc_attr( $row['cost'] ); ?>"></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="csp-card csp-panel" data-csp-panel="courier-rates">
                    <div class="csp-section-head">
                        <div>
                            <h2><?php esc_html_e( 'Tarifas por courier', 'chile-shipping-for-woocommerce' ); ?></h2>
                            <p><?php esc_html_e( 'Configura precios distintos para Chilexpress, Starken, Bluexpress o tus couriers personalizados. Cada courier con tarifa se muestra como método separado en el checkout.', 'chile-shipping-for-woocommerce' ); ?></p>
                        </div>
                        <div class="csp-toolbar-actions">
                            <input type="search" class="csp-rate-search" data-target="courier" placeholder="<?php esc_attr_e( 'Buscar courier, comuna o región...', 'chile-shipping-for-woocommerce' ); ?>">
                        </div>
                    </div>

                    <div class="csp-rate-groups" data-csp-rate-groups="courier">
                        <?php $carrier_group_index = 0; ?>
                        <?php foreach ( $courier_rate_groups as $carrier_group ) : ?>
                            <?php
                            $carrier_group_open = 0 === $carrier_group_index || ! empty( $carrier_group['configured'] );
                            $carrier_group_index++;
                            ?>
                            <details class="csp-rate-group csp-carrier-group" data-csp-search-group="courier" data-search="<?php echo esc_attr( strtolower( remove_accents( $carrier_group['carrier_label'] ) ) ); ?>" <?php echo $carrier_group_open ? 'open' : ''; ?>>
                                <summary>
                                    <span class="csp-rate-summary-title"><?php echo esc_html( $carrier_group['carrier_label'] ); ?></span>
                                    <span class="csp-rate-summary-meta"><?php /* translators: 1: total communes for the courier, 2: communes with a configured price. */ echo esc_html( sprintf( __( '%1$d comunas · %2$d con tarifa', 'chile-shipping-for-woocommerce' ), (int) $carrier_group['total'], (int) $carrier_group['configured'] ) ); ?></span>
                                </summary>
                                <div class="csp-rate-subgroups">
                                    <?php $carrier_region_index = 0; ?>
                                    <?php foreach ( $carrier_group['regions'] as $region_group ) : ?>
                                        <?php
                                        $carrier_region_open = 0 === $carrier_region_index || ! empty( $region_group['configured'] );
                                        $carrier_region_index++;
                                        ?>
                                        <details class="csp-rate-group csp-region-group csp-region-subgroup" data-csp-search-group="courier" data-search="<?php echo esc_attr( strtolower( remove_accents( $carrier_group['carrier_label'] . ' ' . $region_group['region_name'] ) ) ); ?>" <?php echo $carrier_region_open ? 'open' : ''; ?>>
                                            <summary>
                                                <span class="csp-rate-summary-title"><?php echo esc_html( $region_group['region_name'] ); ?></span>
                                                <span class="csp-rate-summary-meta"><?php /* translators: 1: total communes in the region, 2: communes with a configured price. */ echo esc_html( sprintf( __( '%1$d comunas · %2$d con tarifa', 'chile-shipping-for-woocommerce' ), count( $region_group['rows'] ), (int) $region_group['configured'] ) ); ?></span>
                                            </summary>
                                            <div class="csp-table-wrap csp-table-wrap-grouped">
                                                <table class="widefat striped csp-rates-table" data-table="courier">
                                                    <thead>
                                                        <tr>
                                                            <th><?php esc_html_e( 'Comuna', 'chile-shipping-for-woocommerce' ); ?></th>
                                                            <th><?php esc_html_e( 'Tarifa', 'chile-shipping-for-woocommerce' ); ?></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ( $region_group['rows'] as $row ) : ?>
                                                            <tr data-search="<?php echo esc_attr( strtolower( remove_accents( $carrier_group['carrier_label'] . ' ' . $region_group['region_name'] . ' ' . $row['commune'] ) ) ); ?>">
                                                                <td>
                                                                    <strong><?php echo esc_html( $row['commune'] ); ?></strong>
                                                                </td>
                                                                <td><input class="small-text" type="number" min="0" step="any" data-rate-commune="<?php echo esc_attr( $row['commune'] ); ?>" data-rate-region="<?php echo esc_attr( $row['region_code'] ); ?>" data-rate-carrier="<?php echo esc_attr( $row['carrier_slug'] ); ?>" value="<?php echo esc_attr( $row['cost'] ); ?>"></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </details>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php
                /**
                 * Allows add-ons to render their own admin panels inside the base settings form.
                 *
                 * @since 1.6.0
                 */
                do_action( 'chileshippingfw_admin_panels', $settings );
                ?>

                <div class="csp-card csp-panel csp-upgrade-panel" data-csp-panel="upgrade">
                    <div class="csp-upgrade-hero">
                        <div>
                            <span class="csp-upgrade-kicker"><?php esc_html_e( 'Chile Shipping PRO', 'chile-shipping-for-woocommerce' ); ?></span>
                            <?php if ( $pro_addon_active ) : ?>
                                <h2><?php esc_html_e( 'El add-on PRO está activo', 'chile-shipping-for-woocommerce' ); ?></h2>
                                <p><?php esc_html_e( 'Chile Shipping PRO está funcionando sobre el plugin base. Puedes seguir usando este panel sin perder la configuración del Free.', 'chile-shipping-for-woocommerce' ); ?></p>
                            <?php else : ?>
                                <h2><?php esc_html_e( '¿Necesitas una solución comercial para tu tienda?', 'chile-shipping-for-woocommerce' ); ?></h2>
                                <p><?php esc_html_e( 'Esta versión gratuita funciona de forma local y no envía datos a CraftArt. Chile Shipping PRO es un producto comercial separado que se distribuye fuera de WordPress.org.', 'chile-shipping-for-woocommerce' ); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="csp-upgrade-actions">
                            <?php if ( $pro_addon_active ) : ?>
                                <span class="button button-primary button-hero disabled" aria-disabled="true"><?php esc_html_e( 'PRO conectado', 'chile-shipping-for-woocommerce' ); ?></span>
                            <?php else : ?>
                                <a class="button button-primary button-hero csp-upgrade-button" href="<?php echo esc_url( self::PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Ver Chile Shipping PRO', 'chile-shipping-for-woocommerce' ); ?></a>
                                <small><?php esc_html_e( 'El enlace abre craftart.cl en una nueva pestaña solo cuando haces clic.', 'chile-shipping-for-woocommerce' ); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="csp-soft-note csp-soft-note-clean">
                        <strong><?php esc_html_e( 'Privacidad', 'chile-shipping-for-woocommerce' ); ?></strong>
                        <span><?php esc_html_e( 'No hay validaciones comerciales, llamadas automáticas de actualización ni envío automático de datos desde este plugin gratuito.', 'chile-shipping-for-woocommerce' ); ?></span>
                    </div>
                </div>
                <input type="hidden" name="chileshippingfw_options_complete" value="1">
            </form>
            <div id="csp-toast" class="csp-toast" aria-live="polite"></div>
        </div>
        <?php
    }

}
