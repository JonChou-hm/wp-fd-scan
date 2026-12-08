<?php

/**
 * @link       http://southcorner.io/
 * @since      1.0.0
 *
 * @package    Guestofy
 * @subpackage Guestofy/public
 */

defined( 'ABSPATH' ) || exit;

/**
 * All hooks and functions related to WooCommerce.
 * 
 * @package    Guestofy
 * @subpackage Guestofy/public
 * @author     Southcorner Web Development <mike@southcorner.io>
 */
class Guestofy_Admin_WooCommerce
{

    /**
     * Hook the methods to actions.
     *
     * @since 1.3.0.
     *
     * @return void
     */
    public static function init() {
        add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'delete_order_reservation' ), 10, 2 );
        add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'delete_order_reservation' ), 10, 2 );
        add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'restore_order_reservation' ), 10, 2 );
    }

    /**
     * Restore the reservation related to the order when an order is marked as processing.
     *
     * @since 2.2.0. 
     *
     * @param  int      $order_id
     * @param  WC_Order $order
     * @return void
     */
    public static function restore_order_reservation( $order_id, $order )
    {
        $reservation_id = absint( $order->get_meta( 'reservation_id' ) );
        $reservation_status = get_post_status( $reservation_id );

        // Restore the reservation
        if( 'trash' === $reservation_status ) {
            wp_update_post( array(
                'ID'          => $reservation_id,
                'post_status' => 'unconfirmed',
            ) );
        }
    }

    /**
     * Delete the reservation related to the order when an order is marked as failed or cancelled.
     *
     * @since 2.0.0. 
     *
     * @param  int      $order_id
     * @param  WC_Order $order
     * @return void
     */
    public static function delete_order_reservation( $order_id, $order )
    {
        $reservation_id = absint( $order->get_meta( 'reservation_id' ) );

        wp_trash_post( $reservation_id );
    }
  
}

Guestofy_Admin_WooCommerce::init();