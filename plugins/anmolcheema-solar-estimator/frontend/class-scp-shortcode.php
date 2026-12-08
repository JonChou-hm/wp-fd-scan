<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Shortcode {
    public function __construct() {
        add_shortcode( 'acse_solar_calculator', array( $this, 'render_shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
    }

    public function enqueue_assets() {
        global $post;
        if ( is_a( $post, 'WP_Post' ) && ( has_shortcode( $post->post_content, 'acse_solar_calculator' ) || has_block( 'anmolcheema-solar-estimator/calculator', $post ) ) ) {

            $gmaps_api = get_option( 'acse_gmaps_api' );
            if ( ! empty( $gmaps_api ) ) {
                // phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
                wp_enqueue_script( 'acse-google-maps-places', 'https://maps.googleapis.com/maps/api/js?key=' . rawurlencode( $gmaps_api ) . '&libraries=places', array(), null, true );
            }

            wp_enqueue_script( 'acse-jspdf', ACSE_PLUGIN_URL . 'frontend/js/vendor/jspdf.umd.min.js', array(), '2.5.1', true );

            wp_enqueue_style( 'acse-frontend', ACSE_PLUGIN_URL . 'frontend/css/frontend.css', array(), ACSE_VERSION );
            wp_enqueue_style( 'acse-responsive', ACSE_PLUGIN_URL . 'frontend/css/responsive.css', array( 'acse-frontend' ), ACSE_VERSION );

            $primary_color = sanitize_hex_color( get_option( 'acse_primary_color', '#28a745' ) );
            if ( $primary_color ) {
                wp_add_inline_style( 'acse-frontend', ':root { --acse-primary: ' . $primary_color . '; }' );
            }

            wp_enqueue_script( 'acse-calculator', ACSE_PLUGIN_URL . 'frontend/js/calculator.js', array( 'acse-jspdf' ), ACSE_VERSION, true );
            wp_enqueue_script( 'acse-validation', ACSE_PLUGIN_URL . 'frontend/js/validation.js', array(), ACSE_VERSION, true );

            wp_localize_script( 'acse-calculator', 'acseAjax', array(
                'ajaxurl'   => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'acse_submit_lead' ),
                'currency'  => get_option( 'acse_currency_symbol', '$' ),
                'brandName' => get_bloginfo( 'name' ),
            ) );
        }
    }

    public function render_shortcode( $atts ) {
        $atts = shortcode_atts( array( 'type' => 'sizing' ), $atts, 'acse_solar_calculator' );
        ob_start();

        if ( $atts['type'] === 'quote' ) {
            include ACSE_PLUGIN_DIR . 'frontend/templates/quote-form.php';
        } else {
            include ACSE_PLUGIN_DIR . 'frontend/templates/calculator.php';
        }
        return ob_get_clean();
    }
}