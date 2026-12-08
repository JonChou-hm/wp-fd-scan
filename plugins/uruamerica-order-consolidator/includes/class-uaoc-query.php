<?php
/**
 * Query class — fetches and consolidates order data
 *
 * @package Uruamerica_Order_Consolidator
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class UAOC_Query {

    /**
     * Fetch and consolidate products from orders in the given date/status range.
     *
     * @param string $date_from  Format Y-m-d\TH:i  (e.g. 2024-03-01T00:00)
     * @param string $date_to    Format Y-m-d\TH:i  (e.g. 2024-03-31T23:59)
     * @param array  $statuses   Array of slugs with wc- prefix (e.g. ['wc-completed'])
     *
     * @return array { products: [], order_ids: [] }
     */
    public static function get_data( $date_from, $date_to, $statuses ) {

        $tz      = wp_timezone();
        $dt_from = DateTime::createFromFormat( 'Y-m-d\TH:i', $date_from, $tz );
        $dt_to   = DateTime::createFromFormat( 'Y-m-d\TH:i', $date_to,   $tz );

        if ( ! $dt_from || ! $dt_to ) {
            return array( 'products' => array(), 'order_ids' => array() );
        }

        // Ensure wc- prefix on all statuses
        $statuses = array_map( function( $s ) {
            return ( strpos( $s, 'wc-' ) === 0 ) ? $s : 'wc-' . $s;
        }, (array) $statuses );

        // Convert local time to UTC (WooCommerce stores dates in UTC)
        $from_utc = clone $dt_from;
        $from_utc->setTimezone( new DateTimeZone( 'UTC' ) );
        $to_utc   = clone $dt_to;
        $to_utc->setTimezone( new DateTimeZone( 'UTC' ) );

        $from_str = $from_utc->format( 'Y-m-d H:i:s' );
        $to_str   = $to_utc->format( 'Y-m-d H:i:s' );

        global $wpdb;

        // Detect HPOS
        $hpos = false;
        if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
            $hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }

        if ( $hpos ) {
            $ids_in_range = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}wc_orders
                     WHERE date_created_gmt BETWEEN %s AND %s
                     ORDER BY date_created_gmt ASC",
                    $from_str, $to_str
                )
            );
        } else {
            $ids_in_range = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts}
                     WHERE post_type = 'shop_order'
                       AND post_date_gmt BETWEEN %s AND %s
                     ORDER BY post_date_gmt ASC",
                    $from_str, $to_str
                )
            );
        }

        if ( empty( $ids_in_range ) ) {
            return array( 'products' => array(), 'order_ids' => array() );
        }

        $ids_int = array_map( 'intval', $ids_in_range );

        $order_ids = wc_get_orders( array(
            'status'   => $statuses,
            'post__in' => $ids_int,
            'include'  => $ids_int,
            'limit'    => -1,
            'return'   => 'ids',
            'orderby'  => 'date',
            'order'    => 'ASC',
        ) );

        if ( empty( $order_ids ) ) {
            return array( 'products' => array(), 'order_ids' => array() );
        }

        // Consolidate products
        $map = array();

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                continue;
            }

            foreach ( $order->get_items() as $item ) {
                $product_id   = (int) $item->get_product_id();
                $variation_id = (int) $item->get_variation_id();
                $qty          = (int) $item->get_quantity();
                $key          = $product_id . '_' . $variation_id;

                if ( ! isset( $map[ $key ] ) ) {
                    $product       = $item->get_product();
                    $is_variable   = false;
                    $variation_str = '';
                    $sku           = '';
                    $name          = $item->get_name();

                    if ( $product ) {
                        $sku = $product->get_sku();
                        if ( $variation_id && $product instanceof WC_Product_Variation ) {
                            $is_variable = true;
                            $attrs       = $product->get_variation_attributes();
                            $parts       = array();
                            foreach ( $attrs as $attr_key => $attr_val ) {
                                $attr_label = wc_attribute_label( str_replace( 'attribute_', '', $attr_key ) );
                                $parts[]    = $attr_label . ': ' . $attr_val;
                            }
                            $variation_str = implode( ' | ', $parts );
                        } elseif ( $product->is_type( 'variable' ) ) {
                            $is_variable = true;
                        }
                    }

                    $map[ $key ] = array(
                        'product_id'  => $product_id,
                        'variation_id' => $variation_id,
                        'sku'         => $sku,
                        'name'        => $name,
                        'variation'   => $variation_str,
                        'is_variable' => $is_variable,
                        'qty'         => 0,
                        'orders'      => array(),
                    );
                }

                $map[ $key ]['qty'] += $qty;
                if ( ! in_array( $order_id, $map[ $key ]['orders'], true ) ) {
                    $map[ $key ]['orders'][] = $order_id;
                }
            }
        }

        return array(
            'products'  => array_values( $map ),
            'order_ids' => $order_ids,
        );
    }
}
