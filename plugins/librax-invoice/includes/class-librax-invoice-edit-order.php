<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class Librax_Invoice_Edit_Order {

    protected $plugin;

    public function __construct($plugin) {
        $this->plugin = $plugin;
        add_action( 'woocommerce_admin_order_data_header_right', [ $this, 'add_buttons' ] );
    }

    public function add_buttons( $order ) {

        $order_id = $order->get_id();

        // -------------------------
        // 1. Invoice (completed)
        // -------------------------
        if ( Librax_Invoice_Filter::should_show_invoice( $order ) ) {
            $url   = home_url( "/my-account/invoice/{$order_id}/" );
            $title = Librax_Invoice_Document_Helper::get_title( 'invoice', $order );
            $invoice_number = $this->plugin->numbering->get_existing_invoice_number($order);
            echo '<a class="button tips" style="margin-right: 8px;" href="' . esc_url( $url ) . '" target="_blank" data-tip="' . esc_attr( $title ) . '">' . 
                esc_html( $title ) . ' #' . esc_attr( $invoice_number ) . 
            '</a>';
        }
        
        // -------------------------
        // 2. Packing Slip (Filter)
        // -------------------------
        if ( Librax_Invoice_Filter::should_show_packing_slip( $order ) ) {
            $url   = home_url( "/my-account/packing-slip/{$order_id}/" );
            $title = Librax_Invoice_Document_Helper::get_title( 'packing_slip', $order );

            echo '<a class="button tips" style="margin-right: 8px;" href="' . esc_url( $url ) . '" target="_blank" data-tip="' . esc_attr( $title ) . '">' . 
                esc_html( $title ) . 
            '</a>';
        }

        // -------------------------
        // 3. Credit Note (refund)
        // -------------------------
        $refunds = $order->get_refunds();

        foreach ( $refunds as $refund ) {
            $refund_id = $refund->get_id();
            $url       = home_url( "/my-account/credit-note/{$refund_id}/" );
            $title     = Librax_Invoice_Document_Helper::get_title( 'credit_note', $order );

            echo '<a class="button tips" style="margin-right: 8px;" href="' . esc_url( $url ) . '" target="_blank" data-tip="' . esc_attr( $title ) . '">' . 
                esc_html( $title ) . ' #' . esc_attr( $refund_id ) . 
            '</a>';
        }
    }
}
