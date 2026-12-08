<?php
/**
 * Mozzeno Order Status Manager
 * Creates and manages custom order statuses for Mozzeno workflow
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Order_Status {
    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'register_order_statuses'));
        add_filter('wc_order_statuses', array($this, 'add_order_statuses'));
        add_filter('woocommerce_reports_order_statuses', array($this, 'add_to_reports'));
    }
    
    /**
     * Register custom order statuses
     */
    public function register_order_statuses() {
        $statuses = $this->get_custom_statuses();
        $label_counts = $this->get_status_label_counts();

        foreach ($statuses as $slug => $data) {
            register_post_status($slug, array(
                'label' => $data['label'],
                'public' => true,
                'exclude_from_search' => false,
                'show_in_admin_all_list' => true,
                'show_in_admin_status_list' => true,
                'label_count' => $label_counts[ $slug ],
            ));
        }
    }
    
    /**
     * Add custom statuses to WooCommerce order statuses
     *
     * @param array $order_statuses
     * @return array
     */
    public function add_order_statuses($order_statuses) {
        $statuses = $this->get_custom_statuses();
        
        foreach ($statuses as $slug => $data) {
            $order_statuses[$slug] = $data['label'];
        }
        
        return $order_statuses;
    }
    
    /**
     * Add custom statuses to reports
     *
     * @param array $statuses
     * @return array
     */
    public function add_to_reports($statuses) {
        $custom_statuses = array_keys($this->get_custom_statuses());
        
        return array_merge($statuses, $custom_statuses);
    }
    
    /**
     * label_count strings for register_post_status (must be string literals for PHPCS).
     *
     * @return array<string, array<int, string>>
     */
    private function get_status_label_counts() {
        return array(
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-pending' => _n_noop(
                'mozzeno — Application initiated <span class="count">(%s)</span>',
                'mozzeno — Application initiated <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-started' => _n_noop(
                'mozzeno — Application started <span class="count">(%s)</span>',
                'mozzeno — Application started <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-reg' => _n_noop(
                'mozzeno — Application to be completed by customer <span class="count">(%s)</span>',
                'mozzeno — Application to be completed by customer <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-completed' => _n_noop(
                'mozzeno — Application completed <span class="count">(%s)</span>',
                'mozzeno — Application completed <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-review' => _n_noop(
                'mozzeno — Pending analysis <span class="count">(%s)</span>',
                'mozzeno — Pending analysis <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-preappr' => _n_noop(
                'mozzeno — Pre-accepted <span class="count">(%s)</span>',
                'mozzeno — Pre-accepted <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-sign' => _n_noop(
                'mozzeno — Accepted, awaiting signature <span class="count">(%s)</span>',
                'mozzeno — Accepted, awaiting signature <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-grant' => _n_noop(
                'mozzeno — financing finalized (awaiting shipment) <span class="count">(%s)</span>',
                'mozzeno — financing finalized (awaiting shipment) <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-granted' => _n_noop(
                'mozzeno — Financing granted ✓ (awaiting shipment) <span class="count">(%s)</span>',
                'mozzeno — Financing granted ✓ (awaiting shipment) <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-cancelled' => _n_noop(
                'mozzeno — Application cancelled <span class="count">(%s)</span>',
                'mozzeno — Application cancelled <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-declined' => _n_noop(
                'mozzeno — Application declined <span class="count">(%s)</span>',
                'mozzeno — Application declined <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-compcxl' => _n_noop(
                'mozzeno — Application completed and cancelled <span class="count">(%s)</span>',
                'mozzeno — Application completed and cancelled <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
            /* translators: %s: Number of orders with this status. */
            'wc-mozzeno-withdrawn' => _n_noop(
                'mozzeno — Financing retracted <span class="count">(%s)</span>',
                'mozzeno — Financing retracted <span class="count">(%s)</span>',
                'mozzeno-installment-payment'
            ),
        );
    }

    /**
     * Get all custom statuses
     *
     * @return array
     */
    private function get_custom_statuses() {
        return array(
            'wc-mozzeno-pending' => array(
                'label' => __('mozzeno — Application initiated', 'mozzeno-installment-payment'),
                'color' => '#c6c6c6',
            ),
            'wc-mozzeno-started' => array(
                'label' => __('mozzeno — Application started', 'mozzeno-installment-payment'),
                'color' => '#3498db',
            ),
            'wc-mozzeno-reg' => array(
                'label' => __('mozzeno — Application to be completed by customer', 'mozzeno-installment-payment'),
                'color' => '#9b59b6',
            ),
            'wc-mozzeno-completed' => array(
                'label' => __('mozzeno — Application completed', 'mozzeno-installment-payment'),
                'color' => '#3498db',
            ),
            'wc-mozzeno-review' => array(
                'label' => __('mozzeno — Pending analysis', 'mozzeno-installment-payment'),
                'color' => '#f39c12',
            ),
            'wc-mozzeno-preappr' => array(
                'label' => __('mozzeno — Pre-accepted', 'mozzeno-installment-payment'),
                'color' => '#1abc9c',
            ),
            'wc-mozzeno-sign' => array(
                'label' => __('mozzeno — Accepted, awaiting signature', 'mozzeno-installment-payment'),
                'color' => '#e67e22',
            ),
            'wc-mozzeno-grant' => array(
                'label' => __('mozzeno — financing finalized (awaiting shipment)', 'mozzeno-installment-payment'),
                'color' => '#16a085',
            ),
            'wc-mozzeno-granted' => array(
                'label' => __('mozzeno — Financing granted ✓ (awaiting shipment)', 'mozzeno-installment-payment'),
                'color' => '#27ae60',
            ),
            'wc-mozzeno-cancelled' => array(
                'label' => __('mozzeno — Application cancelled', 'mozzeno-installment-payment'),
                'color' => '#95a5a6',
            ),
            'wc-mozzeno-declined' => array(
                'label' => __('mozzeno — Application declined', 'mozzeno-installment-payment'),
                'color' => '#e74c3c',
            ),
            'wc-mozzeno-compcxl' => array(
                'label' => __('mozzeno — Application completed and cancelled', 'mozzeno-installment-payment'),
                'color' => '#c0392b',
            ),
            'wc-mozzeno-withdrawn' => array(
                'label' => __('mozzeno — Financing retracted', 'mozzeno-installment-payment'),
                'color' => '#7f8c8d',
            ),
        );
    }
}

// Initialize order status manager
new Mozzeno_Order_Status();
