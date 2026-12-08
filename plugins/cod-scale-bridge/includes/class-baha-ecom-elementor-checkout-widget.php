<?php
/**
 * The "COD Scale Checkout" Elementor widget. Wraps the [baha_checkout_form]
 * shortcode with a friendly control panel and declares the shared checkout
 * asset handles as dependencies so styles/scripts load only where the widget
 * is placed.
 *
 * This file is required lazily from Baha_Ecom_Elementor::register_widget(),
 * which only runs when Elementor is active — so extending \Elementor\Widget_Base
 * here is safe.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
    return;
}

class Baha_Ecom_Elementor_Checkout_Widget extends \Elementor\Widget_Base {

    public function get_name() {
        return 'baha_checkout';
    }

    public function get_title() {
        return __( 'COD Scale Checkout', 'cod-scale-bridge' );
    }

    public function get_icon() {
        return 'eicon-cart-medium';
    }

    public function get_categories() {
        return array( Baha_Ecom_Elementor::CATEGORY );
    }

    public function get_keywords() {
        return array( 'checkout', 'cod', 'baha', 'order', 'form', 'ecommerce', 'wilaya' );
    }

    /**
     * Styles the widget depends on. Registered in the Elementor frontend by
     * Baha_Ecom_Checkout::register_assets(), so Elementor enqueues them only on
     * pages where this widget is present.
     */
    public function get_style_depends() {
        return array(
            'baha-ecom-checkout',
            'baha-ecom-checkout-runtime',
        );
    }

    public function get_script_depends() {
        return array( 'baha-ecom-checkout-runtime' );
    }

    public function get_custom_help_url() {
        return 'https://codscale.io/en/support';
    }

    protected function register_controls() {
        $this->start_controls_section(
            'section_checkout',
            array(
                'label' => __( 'Checkout', 'cod-scale-bridge' ),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            )
        );

        $this->add_control(
            'placement_note',
            array(
                'type'            => \Elementor\Controls_Manager::RAW_HTML,
                'raw'             => __( 'Drop this widget where the COD checkout should appear. All fields, theme, shipping, upsells and tracking come live from your COD Scale dashboard — no configuration needed here.', 'cod-scale-bridge' ),
                'content_classes' => 'elementor-descriptor',
            )
        );

        $this->add_control(
            'product_source',
            array(
                'label'       => __( 'Product source', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::SELECT,
                'default'     => 'auto',
                'options'     => array(
                    'auto'              => __( 'Automatic (detect from current page)', 'cod-scale-bridge' ),
                    'woo_product'       => __( 'WooCommerce Product (Searchable list)', 'cod-scale-bridge' ),
                    'cod_scale_product' => __( 'COD Scale Product (Searchable list)', 'cod-scale-bridge' ),
                    'manual'            => __( 'Manual fallback (QA only)', 'cod-scale-bridge' ),
                ),
                'description' => __( 'Choose whether to automatically detect the product or pick from a searchable product list.', 'cod-scale-bridge' ),
            )
        );

        $this->add_control(
            'external_product_id',
            array(
                'label'       => __( 'WooCommerce product', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::SELECT2,
                'default'     => '',
                'options'     => array( '' => __( 'Search and choose a product...', 'cod-scale-bridge' ) ) + Baha_Ecom_Elementor::woocommerce_product_options(),
                'label_block' => true,
                'multiple'    => false,
                'description' => __( 'Select a live WooCommerce product from the searchable dropdown. Sync it from COD Scale > Product Sync before publishing.', 'cod-scale-bridge' ),
                'dynamic'     => array( 'active' => true ),
                'condition'   => array( 'product_source' => 'woo_product' ),
            )
        );

        $this->add_control(
            'baha_product_id',
            array(
                'label'       => __( 'COD Scale product', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::SELECT2,
                'default'     => '',
                'options'     => array( '' => __( 'Search and choose a COD Scale product...', 'cod-scale-bridge' ) ) + Baha_Ecom_Elementor::cod_scale_product_options(),
                'label_block' => true,
                'multiple'    => false,
                'description' => __( 'Select a synced COD Scale product from the searchable dropdown list.', 'cod-scale-bridge' ),
                'condition'   => array( 'product_source' => 'cod_scale_product' ),
            )
        );

        $this->add_control(
            'baha_product_id_custom',
            array(
                'label'       => __( 'Custom COD Scale product ID', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::NUMBER,
                'min'         => 1,
                'step'        => 1,
                'placeholder' => __( 'Optional numeric ID override', 'cod-scale-bridge' ),
                'description' => __( 'Optional fallback if your product is not in the synced list above.', 'cod-scale-bridge' ),
                'condition'   => array( 'product_source' => 'cod_scale_product' ),
            )
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_checkout_advanced',
            array(
                'label' => __( 'Advanced', 'cod-scale-bridge' ),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            )
        );

        $this->add_control(
            'advanced_mode',
            array(
                'label'        => __( 'Show advanced overrides', 'cod-scale-bridge' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default'      => '',
                'description'  => __( 'Most stores should leave this off.', 'cod-scale-bridge' ),
            )
        );

        $this->add_control(
            'mode',
            array(
                'label'       => __( 'Placement mode', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::SELECT,
                'default'     => 'auto',
                'options'     => array(
                    'auto'             => __( 'Auto detect', 'cod-scale-bridge' ),
                    'product_page'     => __( 'Product page', 'cod-scale-bridge' ),
                    'inline_checkout'  => __( 'Inline checkout', 'cod-scale-bridge' ),
                    'store_checkout'   => __( 'Store / cart checkout', 'cod-scale-bridge' ),
                    'manual_shortcode' => __( 'Manual shortcode', 'cod-scale-bridge' ),
                ),
                'condition'   => array( 'advanced_mode' => 'yes' ),
            )
        );

        $this->add_control(
            'external_variant_id',
            array(
                'label'       => __( 'WooCommerce variation ID', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::NUMBER,
                'min'         => 1,
                'step'        => 1,
                'placeholder' => __( 'Optional', 'cod-scale-bridge' ),
                'condition'   => array(
                    'advanced_mode' => 'yes',
                    'product_source' => 'woo_product',
                ),
            )
        );

        $this->add_control(
            'baha_product_variant_id',
            array(
                'label'       => __( 'COD Scale variant ID', 'cod-scale-bridge' ),
                'type'        => \Elementor\Controls_Manager::NUMBER,
                'min'         => 1,
                'step'        => 1,
                'placeholder' => __( 'Optional', 'cod-scale-bridge' ),
                'condition'   => array(
                    'advanced_mode' => 'yes',
                    'product_source' => 'cod_scale_product',
                ),
            )
        );

        $this->end_controls_section();
    }

    protected function render() {
        $attributes           = Baha_Ecom_Elementor::build_attributes( $this->get_settings_for_display() );
        $checkout             = new Baha_Ecom_Checkout();
        $checkout_markup_safe = $checkout->render_form( $attributes );

        echo $checkout_markup_safe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated and escaped by the plugin's renderer.
    }
}
