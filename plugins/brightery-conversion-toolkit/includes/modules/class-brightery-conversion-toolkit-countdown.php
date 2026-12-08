<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Countdown {
    const META_KEY = '_brightery_conversion_toolkit_countdown_end';

    public function __construct() {
        add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
        add_action( 'save_post_product', array( $this, 'save_meta' ), 10, 2 );
    }

    public static function get_end_time( $settings ) {
        if ( Brightery_Conversion_Toolkit_Conditions::is_product_page() ) {
            $product_id  = get_the_ID();
            $product_end = get_post_meta( $product_id, self::META_KEY, true );
            $product_end = self::normalize_iso( $product_end );
            if ( ! empty( $product_end ) ) {
                return $product_end;
            }
        }

        if ( isset( $settings['countdown']['global_end'] ) ) {
            return self::normalize_iso( $settings['countdown']['global_end'] );
        }

        return '';
    }

    public function register_meta_box() {
        add_meta_box(
            'brightery-conversion-toolkit-countdown',
            __( 'Brightery Conversion Toolkit Countdown Override', 'brightery-conversion-toolkit' ),
            array( $this, 'render_meta_box' ),
            'product',
            'side',
            'default'
        );
    }

    public function render_meta_box( $post ) {
        wp_nonce_field( 'brightery_conversion_toolkit_countdown_save', 'brightery_conversion_toolkit_countdown_nonce' );
        $value = get_post_meta( $post->ID, self::META_KEY, true );
        $value = self::normalize_iso( $value );

        echo '<p>' . esc_html__( 'Set a product-specific countdown end time (ISO 8601). Leave blank to use the global setting.', 'brightery-conversion-toolkit' ) . '</p>';
        echo '<input type="text" class="widefat" name="brightery_conversion_toolkit_countdown_end" value="' . esc_attr( $value ) . '" placeholder="2026-12-31T23:59" />';
    }

    public function save_meta( $post_id, $post ) {
        // Fix: Check existence first, then sanitize the nonce before verification
        if ( ! isset( $_POST['brightery_conversion_toolkit_countdown_nonce'] ) ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['brightery_conversion_toolkit_countdown_nonce'] ) );

        if ( ! wp_verify_nonce( $nonce, 'brightery_conversion_toolkit_countdown_save' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $raw = isset( $_POST['brightery_conversion_toolkit_countdown_end'] ) ? sanitize_text_field( wp_unslash( $_POST['brightery_conversion_toolkit_countdown_end'] ) ) : '';
        $value = self::normalize_iso( $raw );

        if ( empty( $value ) ) {
            delete_post_meta( $post_id, self::META_KEY );
            return;
        }

        update_post_meta( $post_id, self::META_KEY, $value );
    }

    private static function normalize_iso( $value ) {
        if ( empty( $value ) ) {
            return '';
        }

        $timestamp = strtotime( $value );
        if ( ! $timestamp ) {
            return '';
        }

        return wp_date( 'Y-m-d\TH:i', $timestamp );
    }
}
