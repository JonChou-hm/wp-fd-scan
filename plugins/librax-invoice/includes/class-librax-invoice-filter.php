<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Filter {

    public static function should_show_invoice( WC_Order $order ) {
        if ( $order->get_total() <= 0 ) {
            return false;
        }

        $options = get_option( 'librax_invoice_settings', [] );
        $proforma_enabled = ! empty( $options['librax_invoice_enable_proforma'] );
        
        if ( $proforma_enabled ) {
            return $order->has_status( [ 'completed', 'pending', 'processing', 'on-hold' ] );
        }
        return $order->has_status( 'completed' );
    }

    public static function should_show_packing_slip( WC_Order $order ) {

        $options = get_option( 'librax_invoice_settings', [] );
        $packing_enabled = ! empty( $options['librax_invoice_enable_packing_slip'] );

        if ( ! $packing_enabled ) {
            return false;
        }

        if ( $order->has_status( 'refunded' ) ) {
            return false;
        }

        if ( ! $order->needs_shipping() ) {
            return false;
        }

        $non_shippable_types = [
            'booking',
            'subscription',
            'variable-subscription',
            'yith_booking',
            'yith_subscription',
            'appointment',
            'rental',
            'event',
            'ticket',
            'accommodation-booking',
        ];

        $non_shippable_types = apply_filters( 'librax_invoice_non_shippable_product_types', $non_shippable_types );

        $has_shippable_items = false;
        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();

            if ( ! $product ) continue;
            if ( $product->is_virtual() ) continue;

            if ( in_array( $product->get_type(), $non_shippable_types, true ) ) {
                continue;
            }

            $qty          = $item->get_quantity();
            $refunded_qty = $order->get_qty_refunded_for_item( $item->get_id() );
            
            if ( ( $qty + $refunded_qty ) > 0 ) {
                $has_shippable_items = true;
                break;
            }
        }

        // Allow third-party developers to override this logic
        return apply_filters( 'librax_invoice_can_show_packing_slip', $has_shippable_items, $order );
    }
}