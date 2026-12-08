<?php
/** Free one-click PDFs on the classic and HPOS WooCommerce Orders lists. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class BOBSORMA_Doc_Quick {
    public static function boot() {
        add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'column' ), 35 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'column' ), 35 );
        add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'legacy_row' ), 35, 2 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'hpos_row' ), 35, 2 );
    }
    public static function column( $columns ) {
        $columns['bobsorma_order_docs'] = __( 'Print documents', 'bobs-order-manager-for-woocommerce' );
        return $columns;
    }
    public static function legacy_row( $column, $post_id ) {
        if ( 'bobsorma_order_docs' === $column ) { self::row( function_exists( 'wc_get_order' ) ? wc_get_order( $post_id ) : false ); }
    }
    public static function hpos_row( $column, $order ) {
        if ( 'bobsorma_order_docs' === $column ) { self::row( $order ); }
    }
    private static function row( $order ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
        if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) { return; }
        echo '<div class="bobsorma-order-print-actions" style="display:flex;flex-wrap:wrap;gap:4px;min-width:118px">';
        foreach ( array( 'invoice' => 'Invoice', 'packing' => 'Packing', 'picking' => 'Picking' ) as $type => $label ) {
            if ( 'invoice' === $type && ! $order->is_paid() && ! $order->get_date_paid() ) { continue; }
            echo '<a class="button button-small" title="' . esc_attr( 'Open ' . $label . ' PDF for printing' ) . '" href="' . esc_url( BOBSORMA_Documents::download_url( $order, $type, 0, 'print' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
        }
        echo '</div>';
    }
}
