<?php
/**
 * Plugin Name: Parcel Greeting Cards for WooCommerce
 * Description: Collect gift messages at checkout and batch-print cards for packing orders.
 * Version: 0.1.3
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.9
 * License: GPL-2.0-or-later
 * Text Domain: parcel-greeting-cards-for-woocommerce
 */

namespace ParcelGreetingCards;

defined( 'ABSPATH' ) || exit;

const FIELD = 'parcel-greeting-cards/message';
const META = '_wc_other/' . FIELD;
const LIMIT = 240;
const BATCH = 100;

add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

function clean( $message ) {
    return is_string( $message ) ? trim( sanitize_textarea_field( $message ) ) : '';
}

function length( $message ) {
    return preg_match_all( '/./us', $message );
}

function too_long() {
    return __( 'Keep your gift message to 240 characters or fewer.', 'parcel-greeting-cards-for-woocommerce' );
}

add_action( 'woocommerce_init', static function () {
    if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
        return;
    }
    woocommerce_register_additional_checkout_field( array(
        'id' => FIELD,
        'label' => __( 'Message for the printed gift card', 'parcel-greeting-cards-for-woocommerce' ),
        'optionalLabel' => __( 'Message for the printed gift card (optional, up to 240 characters)', 'parcel-greeting-cards-for-woocommerce' ),
        'location' => 'order',
        'type' => 'text',
        'required' => false,
        'attributes' => array( 'title' => __( 'Up to 240 characters. Printed on a card for the parcel.', 'parcel-greeting-cards-for-woocommerce' ) ),
        'sanitize_callback' => __NAMESPACE__ . '\\clean',
        'validate_callback' => static function ( $value ) {
            if ( length( $value ) > LIMIT ) {
                return new \WP_Error( 'parcel_greeting_length', too_long() );
            }
        },
    ) );
} );

add_action( 'woocommerce_after_order_notes', static function ( $checkout ) {
    woocommerce_form_field( 'parcel_greeting_message', array(
        'type' => 'textarea',
        'label' => __( 'Gift card message', 'parcel-greeting-cards-for-woocommerce' ),
        'description' => __( 'We will print this message on a card for the parcel. Up to 240 characters.', 'parcel-greeting-cards-for-woocommerce' ),
        'custom_attributes' => array( 'maxlength' => (string) LIMIT ),
    ), $checkout->get_value( 'parcel_greeting_message' ) );
} );

function submitted_message() {
    // Called inside WooCommerce's checkout or the order editor's verified save.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() checks the type and sanitizes the text.
    return isset( $_POST['parcel_greeting_message'] ) ? clean( wp_unslash( $_POST['parcel_greeting_message'] ) ) : '';
}

add_action( 'woocommerce_after_checkout_validation', static function ( $data, $errors ) {
    if ( length( submitted_message() ) > LIMIT ) {
        $errors->add( 'parcel_greeting_length', too_long() );
    }
}, 10, 2 );

add_action( 'woocommerce_checkout_create_order', static function ( $order ) {
    $message = submitted_message();
    if ( '' !== $message && length( $message ) <= LIMIT ) {
        $order->update_meta_data( META, $message );
    }
} );

add_action( 'woocommerce_admin_order_data_after_order_details', static function ( $order ) {
    wp_nonce_field( 'parcel_greeting_edit_' . $order->get_id(), 'parcel_greeting_nonce', false );
    ?>
    <p class="form-field form-field-wide">
        <label for="parcel_greeting_message"><?php esc_html_e( 'Gift card message', 'parcel-greeting-cards-for-woocommerce' ); ?></label>
        <textarea id="parcel_greeting_message" name="parcel_greeting_message" maxlength="<?php echo esc_attr( LIMIT ); ?>" rows="3"><?php echo esc_textarea( $order->get_meta( META ) ); ?></textarea>
        <span class="description"><?php esc_html_e( 'Printed inside the parcel. Clear the field to omit this card.', 'parcel-greeting-cards-for-woocommerce' ); ?></span>
    </p>
    <?php
} );

add_action( 'woocommerce_process_shop_order_meta', static function ( $id ) {
    $nonce = isset( $_POST['parcel_greeting_nonce'] ) && is_string( $_POST['parcel_greeting_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['parcel_greeting_nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'parcel_greeting_edit_' . $id ) || ! current_user_can( 'edit_shop_order', $id ) || ! isset( $_POST['parcel_greeting_message'] ) || ! is_string( $_POST['parcel_greeting_message'] ) ) {
        return;
    }
    $order = wc_get_order( $id );
    $message = submitted_message();
    if ( ! $order instanceof \WC_Order || length( $message ) > LIMIT ) {
        return;
    }
    if ( '' === $message ) {
        $order->delete_meta_data( META );
    } else {
        $order->update_meta_data( META, $message );
    }
    $order->save_meta_data();
}, 60 );

( static function () {
    foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
        add_filter( 'bulk_actions-' . $screen, static function ( $actions ) {
            $actions['parcel_greeting_a6'] = __( 'Print gift cards (individual A6)', 'parcel-greeting-cards-for-woocommerce' );
            $actions['parcel_greeting_a4'] = __( 'Print gift cards (four per A4)', 'parcel-greeting-cards-for-woocommerce' );
            return $actions;
        } );

        add_filter( 'handle_bulk_actions-' . $screen, static function ( $redirect, $action, $orders ) use ( $screen ) {
            if ( ! in_array( $action, array( 'parcel_greeting_a6', 'parcel_greeting_a4' ), true ) ) {
                return $redirect;
            }
            $ids = implode( ',', array_unique( array_map( 'absint', $orders ) ) );
            $print_url = add_query_arg( array(
                'action' => 'parcel_greeting_print',
                'layout' => $action,
                'orders' => $ids,
                '_wpnonce' => wp_create_nonce( $action . ':' . $ids ),
            ), admin_url( 'admin-post.php' ) );
            if ( 'edit-shop_order' === $screen ) {
                // WordPress removes the action parameter from the bulk action redirect.
                wp_safe_redirect( $print_url );
                exit;
            }
            return $print_url;
        }, 10, 3 );
    }
} )();

add_action( 'admin_post_parcel_greeting_print', __NAMESPACE__ . '\\print_batch' );

function print_batch() {
    $layout = isset( $_GET['layout'] ) && is_string( $_GET['layout'] ) ? sanitize_key( wp_unslash( $_GET['layout'] ) ) : '';
    $ids = isset( $_GET['orders'] ) && is_string( $_GET['orders'] ) ? sanitize_text_field( wp_unslash( $_GET['orders'] ) ) : '';
    if ( ! in_array( $layout, array( 'parcel_greeting_a6', 'parcel_greeting_a4' ), true ) || ! preg_match( '/^[0-9]+(?:,[0-9]+)*$/D', $ids ) || substr_count( $ids, ',' ) >= BATCH ) {
        wp_die( esc_html__( 'Select between 1 and 100 orders per print batch.', 'parcel-greeting-cards-for-woocommerce' ), '', array( 'response' => 400, 'back_link' => true ) );
    }
    check_admin_referer( $layout . ':' . $ids );
    if ( ! function_exists( 'wc_get_order' ) || ! current_user_can( 'edit_shop_orders' ) ) {
        wp_die( esc_html__( 'You cannot print these cards.', 'parcel-greeting-cards-for-woocommerce' ), '', array( 'response' => 403 ) );
    }
    $cards = array();
    $skipped = 0;
    foreach ( array_unique( explode( ',', $ids ) ) as $id ) {
        $order = wc_get_order( (int) $id );
        if ( ! $order instanceof \WC_Order || ! current_user_can( 'edit_shop_order', $order->get_id() ) ) {
            ++$skipped;
            continue;
        }
        $message = clean( $order->get_meta( META ) );
        if ( '' === $message ) {
            ++$skipped;
            continue;
        }
        // Keep short notes' line breaks while reserving space for longer messages on each card.
        $lines = preg_split( '/\R/u', $message, 5 );
        if ( $lines ) {
            $last = count( $lines ) - 1;
            $lines[ $last ] = preg_replace( '/\R/u', ' ', $lines[ $last ] );
            $message = implode( "\n", $lines );
        }
        $cards[] = array( 'order' => $order->get_order_number(), 'message' => $message );
    }

    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    header( 'X-Robots-Tag: noindex, nofollow' );
    header( 'Content-Type: text/html; charset=UTF-8' );
    $four = 'parcel_greeting_a4' === $layout;
    $orders_url = admin_url( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
        ? 'admin.php?page=wc-orders'
        : 'edit.php?post_type=shop_order' );
    $asset = 'parcel-greeting-cards-print';
    wp_enqueue_style( $asset, plugins_url( 'print.css', __FILE__ ), array(), '0.1.3' );
    $size = $four ? 'A4 portrait' : '105mm 148mm';
    wp_add_inline_style( $asset, '@media print { @page { size: ' . $size . '; margin: 5mm; } }' );
    wp_enqueue_script( $asset, plugins_url( 'print.js', __FILE__ ), array(), '0.1.3', array( 'strategy' => 'defer' ) );
    require __DIR__ . '/print.php';
    exit;
}
