<?php
/**
 * TXT Export class
 *
 * @package Uruamerica_Order_Consolidator
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UAOC_Export {

    /**
     * Generate the TXT content for the consolidation report.
     *
     * @param array  $results      Result from UAOC_Query::get_data()
     * @param string $date_from    Y-m-d format
     * @param string $date_to      Y-m-d format
     *
     * @return string Full TXT content
     */
    public static function generate_txt( $results, $date_from, $date_to ) {

        if ( empty( $results['products'] ) ) {
            return '';
        }

        $lines = array();
        $sep   = str_repeat( '=', 70 );
        $sep2  = str_repeat( '-', 70 );

        $lines[] = $sep;
        $lines[] = '  ORDER CONSOLIDATION REPORT — ' . get_bloginfo( 'name' );
        $lines[] = $sep;
        $lines[] = '';
        $lines[] = 'Generated : ' . current_time( 'd/m/Y H:i:s' );
        $lines[] = 'From      : ' . date_i18n( 'd/m/Y', strtotime( $date_from ) );
        $lines[] = 'To        : ' . date_i18n( 'd/m/Y', strtotime( $date_to ) );
        $lines[] = 'Status    : Completed';
        $lines[] = '';

        $total_orders   = count( $results['order_ids'] );
        $total_products = count( $results['products'] );
        $total_units    = array_sum( array_column( $results['products'], 'qty' ) );

        $lines[] = $sep2;
        $lines[] = sprintf( '  Orders included   : %d', $total_orders );
        $lines[] = sprintf( '  Distinct products : %d', $total_products );
        $lines[] = sprintf( '  Total units       : %d', $total_units );
        $lines[] = $sep2;
        $lines[] = '';

        $products = $results['products'];
        usort( $products, function( $a, $b ) { return $b['qty'] - $a['qty']; } );

        $lines[] = sprintf( '%-4s %-15s %-36s %-10s %s', 'No.', 'SKU', 'Product / Variation', 'Type', 'Units' );
        $lines[] = $sep2;

        $i = 1;
        foreach ( $products as $prod ) {
            $full_name = $prod['name'];
            if ( ! empty( $prod['variation'] ) ) {
                $full_name .= ' [' . $prod['variation'] . ']';
            }
            if ( mb_strlen( $full_name ) > 36 ) {
                $full_name = mb_substr( $full_name, 0, 33 ) . '...';
            }
            $type     = $prod['is_variable'] ? 'Variable' : 'Simple';
            $lines[]  = sprintf( '%-4d %-15s %-36s %-10s %d',
                $i++,
                $prod['sku'] ?: '-',
                $full_name,
                $type,
                $prod['qty']
            );
        }

        $lines[] = $sep2;
        $lines[] = sprintf( '%-4s %-15s %-36s %-10s %d', '', '', 'TOTAL UNITS', '', $total_units );
        $lines[] = '';

        $lines[] = $sep;
        $lines[] = '  INCLUDED ORDERS';
        $lines[] = $sep;
        $lines[] = '';

        foreach ( array_chunk( $results['order_ids'], 10 ) as $chunk ) {
            $lines[] = implode( '   ', array_map( function( $id ) { return '#' . $id; }, $chunk ) );
        }

        $lines[] = '';
        $lines[] = $sep;
        $lines[] = '  End of report — Uruamerica Order Consolidator for WooCommerce';
        $lines[] = '  plugins.uruamerica.com';
        $lines[] = $sep;

        return implode( "\r\n", $lines );
    }
}
