<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Brightery_Conversion_Toolkit_Sales_Pop {

    /**
     * Cache key prefix.
     */
    const CACHE_KEY_PREFIX = 'brightery_conversion_toolkit_sales_pop_';

    /**
     * Cache duration in seconds (15 minutes).
     */
    const CACHE_DURATION = 900;

    public static function get_items( $settings ) {
        if ( ! Brightery_Conversion_Toolkit_Conditions::is_wc_active() ) {
            return array();
        }

        $limit = isset( $settings['sales_pop']['max_toasts'] ) ? absint( $settings['sales_pop']['max_toasts'] ) : 5;
        if ( $limit < 1 ) {
            $limit = 1;
        }

        // Generate a unique key based on the limit.
        // If the user changes settings, a new cache is created.
        $cache_key = self::CACHE_KEY_PREFIX . $limit;

        // 1. Try to get data from cache
        $items = get_transient( $cache_key );

        // 2. If no cache, run the heavy query
        if ( false === $items ) {
            $orders = wc_get_orders(
                array(
                    'status' => array( 'wc-processing', 'wc-completed' ),
                    'limit'  => $limit,
                    'orderby'=> 'date',
                    'order'  => 'DESC',
                )
            );

            $items = array();
            foreach ( $orders as $order ) {
                $order_items = $order->get_items();
                if ( empty( $order_items ) ) {
                    continue;
                }

                $first_item = reset( $order_items );
                if ( ! $first_item ) {
                    continue;
                }

                $product = $first_item->get_product();
                if ( ! $product ) {
                    continue;
                }

                $created = $order->get_date_created();
                $timestamp = $created ? $created->getTimestamp() : time();

                $items[] = array(
                    'product' => sanitize_text_field( $product->get_name() ),
                    'url'     => esc_url_raw( get_permalink( $product->get_id() ) ),
                    'time'    => $timestamp,
                );

                if ( count( $items ) >= $limit ) {
                    break;
                }
            }

            // 3. Store the result in cache for 15 minutes
            set_transient( $cache_key, $items, self::CACHE_DURATION );
        }

        // Preview logic stays OUTSIDE the cache so we don't accidentally cache fake data
        if ( empty( $items ) && self::is_preview_mode() ) {
            $items[] = array(
                'product' => 'Sample Product',
                'url'     => '',
                'time'    => time() - 300,
            );
        }

        return $items;
    }

    /**
     * Optional: Clear cache when a new order is created.
     * You can add this to your main class init() if you want real-time updates.
     * add_action( 'woocommerce_new_order', array( 'Brightery_Conversion_Toolkit_Sales_Pop', 'clear_cache' ) );
     */
    public static function clear_cache() {
        for ( $limit = 1; $limit <= 20; $limit++ ) {
            delete_transient( self::CACHE_KEY_PREFIX . $limit );
        }
    }

    private static function is_preview_mode() {
        $preview = filter_input( INPUT_GET, 'brightery_conversion_toolkit_preview', FILTER_VALIDATE_INT );

        return ! empty( $preview );
    }
}