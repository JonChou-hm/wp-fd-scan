<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Frontend {
    private $settings;

    public function __construct( Brightery_Conversion_Toolkit_Settings $settings ) {
        $this->settings = $settings;
        add_action( 'wp_footer', array( $this, 'render' ) );
    }

    public function render() {
        if ( is_admin() ) {
            return;
        }

        if ( ! Brightery_Conversion_Toolkit_Conditions::is_wc_active() ) {
            return;
        }

        if ( ! $this->is_allowed_page() ) {
            return;
        }

        $modules = $this->settings->get( 'modules', array() );
        if ( empty( $modules ) || ! is_array( $modules ) ) {
            return;
        }

        if ( ! empty( $modules['sales_pop'] ) ) {
            $this->render_sales_pop_container();
        }

        if ( ! empty( $modules['sticky_atc'] ) && Brightery_Conversion_Toolkit_Conditions::is_product_page() ) {
            $this->render_sticky_atc();
        }

        if ( ! empty( $modules['countdown'] ) ) {
            $this->render_countdown();
        }

        if ( ! empty( $modules['exit_intent'] ) && ! $this->is_exit_intent_excluded() ) {
            $this->render_exit_intent();
        }
    }

    private function render_sales_pop_container() {
        echo '<div id="brightery-conversion-toolkit-sales-pop" class="brightery-conversion-toolkit-sales-pop" aria-live="polite"></div>';
    }

    private function render_sticky_atc() {
        // 1. Get data safely
        $data = Brightery_Conversion_Toolkit_Sticky_ATC::get_product_data();
        if ( empty( $data ) ) {
            return;
        }

        // 2. Get the actual product object
        $product = wc_get_product( $data['id'] );
        if ( ! $product ) {
            return;
        }

        echo '<div class="brightery-conversion-toolkit-sticky-atc" hidden>';
        echo '<div class="brightery-conversion-toolkit-sticky-atc__content">';
        echo '<span class="brightery-conversion-toolkit-sticky-atc__title">' . esc_html( $data['title'] ) . '</span>';
        echo '<span class="brightery-conversion-toolkit-sticky-atc__price">' . wp_kses_post( $data['price_html'] ) . '</span>';
        echo '</div>';

        // 3. Generate standard WooCommerce button arguments
        $args = array();

        if ( $product ) {
            $defaults = array(
                'quantity'   => 1,
                'class'      => implode(
                    ' ',
                    array_filter(
                        array(
                            'button',
                            'product_type_' . $product->get_type(),
                            $product->is_purchasable() && $product->is_in_stock() ? 'add_to_cart_button' : '',
                            $product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock() ? 'ajax_add_to_cart' : '',
                        )
                    )
                ),
                'attributes' => array(
                    'data-product_id'  => $product->get_id(),
                    'data-product_sku' => $product->get_sku(),
                    'aria-label'       => $product->add_to_cart_description(),
                    'rel'              => 'nofollow',
                ),
            );

            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
            $args = apply_filters( 'woocommerce_loop_add_to_cart_args', $defaults, $product );
        }

        // 4. Render the button using WooCommerce standard HTML
        // This ensures the button handles redirects, AJAX, and stock checks natively.
        $attributes = isset( $args['attributes'] ) ? wp_kses_data( wc_implode_html_attributes( $args['attributes'] ) ) : '';

        echo sprintf(
            '<a href="%s" data-quantity="%s" class="%s" %s>%s</a>',
            esc_url( $product->add_to_cart_url() ),
            esc_attr( isset( $args['quantity'] ) ? $args['quantity'] : 1 ),
            esc_attr( isset( $args['class'] ) ? $args['class'] : 'button' ),
            $attributes,
            esc_html( $product->add_to_cart_text() )
        );

        echo '</div>';
    }

    private function render_countdown() {
        $end = Brightery_Conversion_Toolkit_Countdown::get_end_time( $this->settings->get_all() );
        if ( empty( $end ) ) {
            return;
        }

        echo '<div class="brightery-conversion-toolkit-countdown" data-end="' . esc_attr( $end ) . '">';
        echo '<span class="brightery-conversion-toolkit-countdown__label">' . esc_html__( 'Offer ends in', 'brightery-conversion-toolkit' ) . '</span>';
        echo '<span class="brightery-conversion-toolkit-countdown__timer" aria-live="polite"></span>';
        echo '</div>';
    }

    private function render_exit_intent() {
        $copy = Brightery_Conversion_Toolkit_Exit_Intent::get_copy( $this->settings->get_all() );
        echo '<div class="brightery-conversion-toolkit-exit-intent" role="dialog" aria-modal="true" hidden>';
        echo '<div class="brightery-conversion-toolkit-exit-intent__backdrop"></div>';
        echo '<div class="brightery-conversion-toolkit-exit-intent__panel" role="document">';
        echo '<button class="brightery-conversion-toolkit-exit-intent__close" type="button" aria-label="' . esc_attr__( 'Close', 'brightery-conversion-toolkit' ) . '">&times;</button>';
        echo '<h3 class="brightery-conversion-toolkit-exit-intent__title">' . esc_html( $copy['title'] ) . '</h3>';
        echo '<p class="brightery-conversion-toolkit-exit-intent__message">' . esc_html( $copy['message'] ) . '</p>';
        echo '<button class="brightery-conversion-toolkit-exit-intent__action" type="button">' . esc_html( $copy['button_text'] ) . '</button>';
        echo '</div>';
        echo '</div>';
    }

    private function is_allowed_page() {
        $target = $this->settings->get( array( 'targeting', 'pages' ), 'wc_all' );
        if ( 'product_only' === $target ) {
            return Brightery_Conversion_Toolkit_Conditions::is_product_page();
        }

        return Brightery_Conversion_Toolkit_Conditions::is_wc_page();
    }

    private function is_exit_intent_excluded() {
        $exclude = $this->settings->get( array( 'exit_intent', 'exclude_checkout' ), 1 );
        if ( ! $exclude ) {
            return false;
        }

        if ( function_exists( 'is_cart' ) && is_cart() ) {
            return true;
        }

        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return true;
        }

        return false;
    }
}
