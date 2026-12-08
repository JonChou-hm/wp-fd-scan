<?php
/**
 * Mozzeno Stock Manager
 * Handles stock reservations for Mozzeno orders
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Stock_Manager {
    
    /**
     * Reserve stock for an order
     *
     * @param WC_Order $order
     * @return bool
     */
    public function reserve_order_stock($order) {
        if (!$order) {
            return false;
        }
        
        $order_id = $order->get_id();
        $reservation_hours = absint(get_option('mozzeno_stock_reservation_hours', '72'));
        $expiry_timestamp = strtotime('+' . $reservation_hours . ' hours', (int) current_time('timestamp'));
        $expiry_date = wp_date('Y-m-d H:i:s', $expiry_timestamp);
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        
        // Reserve stock for each item
        foreach ($order->get_items() as $item) {
            $product_id = $item->get_product_id();
            $variation_id = $item->get_variation_id();
            $quantity = $item->get_quantity();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert(
                $table_name,
                array(
                    'id_order' => $order_id,
                    'product_id' => $product_id,
                    'product_attribute_id' => $variation_id ? $variation_id : null,
                    'quantity' => $quantity,
                    'status' => 'active',
                    'expiry_date' => $expiry_date,
                    'created_at' => current_time('mysql'),
                ),
                array('%d', '%d', '%d', '%d', '%s', '%s', '%s')
            );
        }
        
        return true;
    }
    
    /**
     * Release stock for an order
     *
     * @param WC_Order $order
     * @param string $reason
     * @return bool
     */
    public function release_order_stock($order, $reason = '') {
        if (!$order) {
            return false;
        }
        
        $order_id = $order->get_id();
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        
        // Get active reservations
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $reservations = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE id_order = %d AND status = %s',
            $table_name,
            $order_id,
            'active'
        ));
        
        if (empty($reservations)) {
            return false;
        }
        
        // Restore stock for each reservation
        foreach ($reservations as $reservation) {
            $product_id = $reservation->product_id;
            $variation_id = $reservation->product_attribute_id;
            $quantity = $reservation->quantity;
            
            // Increase stock
            if ($variation_id) {
                $product = wc_get_product($variation_id);
            } else {
                $product = wc_get_product($product_id);
            }
            
            if ($product && $product->managing_stock()) {
                wc_update_product_stock($product, $quantity, 'increase');
            }
            
            // Update reservation status
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(
                $table_name,
                array(
                    'status' => 'released',
                    'release_reason' => $reason,
                    'updated_at' => current_time('mysql'),
                ),
                array('id_reservation' => $reservation->id_reservation),
                array('%s', '%s', '%s'),
                array('%d')
            );
        }
        
        return true;
    }
    
    /**
     * Confirm stock for an order (loan granted)
     *
     * @param WC_Order $order
     * @return bool
     */
    public function confirm_order_stock($order) {
        if (!$order) {
            return false;
        }
        
        $order_id = $order->get_id();
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        
        // Update reservation status to confirmed
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_name,
            array(
                'status' => 'confirmed',
                'updated_at' => current_time('mysql'),
            ),
            array(
                'id_order' => $order_id,
                'status' => 'active',
            ),
            array('%s', '%s'),
            array('%d', '%s')
        );
        
        return true;
    }
    
    /**
     * Clean expired reservations
     *
     * @return int Number of cleaned reservations
     */
    public function clean_expired_reservations() {
        if (!get_option('mozzeno_auto_release_stock', '1')) {
            return 0;
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        
        // Get expired active reservations
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $expired_reservations = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE status = %s AND expiry_date < NOW()',
                $table_name,
                'active'
            )
        );
        
        if (empty($expired_reservations)) {
            return 0;
        }
        
        $cleaned_count = 0;
        
        foreach ($expired_reservations as $reservation) {
            $order = wc_get_order($reservation->id_order);
            
            if ($order) {
                // Release stock
                $product_id = $reservation->product_id;
                $variation_id = $reservation->product_attribute_id;
                $quantity = $reservation->quantity;
                
                if ($variation_id) {
                    $product = wc_get_product($variation_id);
                } else {
                    $product = wc_get_product($product_id);
                }
                
                if ($product && $product->managing_stock()) {
                    wc_update_product_stock($product, $quantity, 'increase');
                }
                
                // Update reservation status
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $table_name,
                    array(
                        'status' => 'expired',
                        'release_reason' => 'auto_cleanup_expired',
                        'updated_at' => current_time('mysql'),
                    ),
                    array('id_reservation' => $reservation->id_reservation),
                    array('%s', '%s', '%s'),
                    array('%d')
                );
                
                // Add order note
                $order->add_order_note(__('Stock automatically released due to expired reservation.', 'mozzeno-installment-payment'));
                
                $cleaned_count++;
            }
        }
        
        return $cleaned_count;
    }
    
    /**
     * Get reservation statistics
     *
     * @return array
     */
    public function get_reservation_stats() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'mozzeno_stock_reservation';
        
        $stats = array(
            'active' => 0,
            'confirmed' => 0,
            'released' => 0,
            'expired' => 0,
        );
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT status, COUNT(*) as count FROM %i GROUP BY status',
                $table_name
            )
        );
        
        foreach ($results as $result) {
            $stats[$result->status] = (int) $result->count;
        }
        
        return $stats;
    }
}
