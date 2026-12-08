<?php
/**
 * Elementor integration: registers the "COD Scale Checkout" widget so merchants can
 * drop the COD checkout onto any Elementor page or section without hand-writing
 * the [baha_checkout_form] shortcode.
 *
 * This loader class carries no Elementor parent, so it is always safe to load
 * even when Elementor is not installed. The actual widget class (which extends
 * \Elementor\Widget_Base) is only required inside register_widget(), a callback
 * that fires exclusively when Elementor is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Baha_Ecom_Elementor {

    /**
     * Elementor panel category slug for Baha widgets.
     */
    const CATEGORY = 'baha-ecom';

    public function __construct() {
        add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
        add_action( 'elementor/widgets/register', array( $this, 'register_widget' ) );

        // Register the shared checkout asset handles inside the Elementor
        // frontend + editor so the widget's get_style_depends()/get_script_depends()
        // resolve to real, versioned files.
        add_action( 'elementor/frontend/after_register_styles', array( 'Baha_Ecom_Checkout', 'register_assets' ) );
        add_action( 'elementor/frontend/after_register_scripts', array( 'Baha_Ecom_Checkout', 'register_assets' ) );
    }

    /**
     * Add a dedicated "COD Scale" category to the Elementor widget panel.
     *
     * @param \Elementor\Elements_Manager $elements_manager
     */
    public function register_category( $elements_manager ) {
        $elements_manager->add_category(
            self::CATEGORY,
            array(
                'title' => __( 'COD Scale', 'cod-scale-bridge' ),
                'icon'  => 'eicon-cart',
            )
        );
    }

    /**
     * Register the checkout widget with Elementor (3.5+ register() with a
     * register_widget_type() fallback for older Elementor cores).
     *
     * @param \Elementor\Widgets_Manager $widgets_manager
     */
    public function register_widget( $widgets_manager ) {
        require_once BAHA_ECOM_BRIDGE_PATH . 'includes/class-baha-ecom-elementor-checkout-widget.php';

        if ( ! class_exists( 'Baha_Ecom_Elementor_Checkout_Widget' ) ) {
            return;
        }

        if ( method_exists( $widgets_manager, 'register' ) ) {
            $widgets_manager->register( new Baha_Ecom_Elementor_Checkout_Widget() );
        } elseif ( method_exists( $widgets_manager, 'register_widget_type' ) ) {
            $widgets_manager->register_widget_type( new Baha_Ecom_Elementor_Checkout_Widget() );
        }
    }

    /**
     * Build the [baha_checkout_form] shortcode string from widget settings.
     *
     * Extracted from the widget's render() so it can be unit-tested without a
     * live Elementor install. Only non-default, non-empty attributes are
     * emitted, and every value is passed through WordPress escaping.
     *
     * @param array $settings
     * @return string
     */
    public static function build_shortcode( array $settings ) {
        $attributes = self::build_attributes( $settings );
        $atts       = array();

        foreach ( $attributes as $key => $value ) {
            $atts[] = $key . '="' . esc_attr( $value ) . '"';
        }

        return '[baha_checkout_form' . ( $atts ? ' ' . implode( ' ', $atts ) : '' ) . ']';
    }

    /**
     * Build the allowlisted checkout attributes used by both the shortcode
     * preview and the widget's direct renderer.
     *
     * @return array<string, string>
     */
    public static function build_attributes( array $settings ) {
        $attributes = array();

        $has_product_source = array_key_exists( 'product_source', $settings );
        $product_source = $has_product_source
            ? sanitize_key( (string) $settings['product_source'] )
            : 'legacy';
        $mode = isset( $settings['mode'] ) ? sanitize_key( (string) $settings['mode'] ) : 'auto';

        if ( 'manual' === $product_source && ( '' === $mode || 'auto' === $mode ) ) {
            $mode = 'manual_shortcode';
        }

        if ( '' !== $mode && 'auto' !== $mode ) {
            $attributes['mode'] = $mode;
        }

        if ( ! $has_product_source || 'legacy' === $product_source ) {
            $id_keys = array(
                'baha_product_id',
                'external_product_id',
                'baha_product_variant_id',
                'external_variant_id',
            );
        } elseif ( 'woo_product' === $product_source ) {
            $id_keys = array( 'external_product_id', 'external_variant_id' );
        } elseif ( 'cod_scale_product' === $product_source ) {
            $id_keys = array( 'baha_product_id', 'baha_product_id_custom', 'baha_product_variant_id' );
        } else {
            $id_keys = array();
        }

        foreach ( $id_keys as $key ) {
            $value = isset( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
            if ( '' !== $value ) {
                if ( 'baha_product_id_custom' === $key ) {
                    $attributes['baha_product_id'] = sanitize_text_field( $value );
                } else {
                    $attributes[ $key ] = sanitize_text_field( $value );
                }
            }
        }

        return $attributes;
    }

    /**
     * Return a searchable, local WooCommerce product list for Elementor.
     * IDs are intentionally WooCommerce IDs: the checkout API resolves the
     * store-scoped COD Scale mapping without exposing any bridge credential.
     *
     * @param int $limit Maximum products loaded into the editor control.
     * @return array<string, string>
     */
    public static function woocommerce_product_options( $limit = 500 ) {
        if ( ! function_exists( 'wc_get_products' ) ) {
            return array();
        }

        $products = wc_get_products(
            array(
                'limit'   => max( 1, (int) $limit ),
                'orderby' => 'title',
                'order'   => 'ASC',
                'status'  => array( 'publish', 'draft', 'pending', 'private' ),
                'return'  => 'objects',
            )
        );
        $options = array();

        foreach ( is_array( $products ) ? $products : array() as $product ) {
            if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) || ! method_exists( $product, 'get_name' ) ) {
                continue;
            }

            $product_id = (int) $product->get_id();
            $name       = trim( wp_strip_all_tags( (string) $product->get_name() ) );

            if ( $product_id < 1 || '' === $name ) {
                continue;
            }

            $price_str = '';
            if ( method_exists( $product, 'get_price' ) ) {
                $raw_price = $product->get_price();
                if ( '' !== $raw_price && null !== $raw_price ) {
                    $currency  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
                    $price_str = sprintf( ' - %s%s', $raw_price, $currency ? ' ' . $currency : '' );
                }
            }

            $options[ (string) $product_id ] = sprintf( '%s%s (#%d)', $name, $price_str, $product_id );
        }

        natcasesort( $options );

        return $options;
    }

    /**
     * Return a searchable list of COD Scale synced products for Elementor.
     * Uses the local product mappings cache persisted during COD Scale sync.
     *
     * @return array<string, string>
     */
    public static function cod_scale_product_options() {
        $options  = array();
        $mappings = function_exists( 'get_option' ) ? get_option( 'baha_ecom_product_mappings', array() ) : array();

        if ( is_array( $mappings ) ) {
            foreach ( $mappings as $baha_id => $mapping ) {
                $baha_product_id = absint( $baha_id );
                if ( $baha_product_id <= 0 ) {
                    continue;
                }

                $woo_id  = absint( is_array( $mapping ) ? ( $mapping['external_product_id'] ?? 0 ) : 0 );
                $product = ( $woo_id > 0 && function_exists( 'wc_get_product' ) ) ? wc_get_product( $woo_id ) : null;

                if ( $product && is_object( $product ) && method_exists( $product, 'get_name' ) ) {
                    $name      = trim( wp_strip_all_tags( (string) $product->get_name() ) );
                    $price_str = '';
                    if ( method_exists( $product, 'get_price' ) ) {
                        $raw_price = $product->get_price();
                        if ( '' !== $raw_price && null !== $raw_price ) {
                            $currency  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
                            $price_str = sprintf( ' - %s%s', $raw_price, $currency ? ' ' . $currency : '' );
                        }
                    }
                    $options[ (string) $baha_product_id ] = sprintf( '%s%s (COD Scale #%d)', $name, $price_str, $baha_product_id );
                } else {
                    $options[ (string) $baha_product_id ] = sprintf( __( 'COD Scale Product #%d', 'cod-scale-bridge' ), $baha_product_id );
                }
            }
        }

        natcasesort( $options );

        return $options;
    }
}
