<?php
/**
 * Mozzeno Webhook Receiver
 * Handles incoming webhooks from Mozzeno platform
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Webhook {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('woocommerce_api_mozzeno_webhook', array($this, 'handle_webhook'));
    }
    
    /**
     * Handle incoming webhook
     */
    public function handle_webhook() {
        // Get JSON payload
        $raw_payload = file_get_contents('php://input');
        $payload = json_decode($raw_payload, true);
        
        if (!$payload) {
            $this->log_error('Invalid JSON payload');
            wp_send_json_error(array('message' => __('Invalid JSON payload', 'mozzeno-installment-payment')), 400);
        }
        
        // Verify HMAC signature
        if (!$this->verify_signature($raw_payload)) {
            $this->log_error('Invalid signature');
            wp_send_json_error(array('message' => __('Invalid signature', 'mozzeno-installment-payment')), 401);
        }
        
        // Verify required fields
        if (!isset($payload['event'])) {
            $this->log_error('Missing required field: event');
            wp_send_json_error(array('message' => __('Missing required field: event', 'mozzeno-installment-payment')), 400);
        }
        
        $event = $payload['event'];
        $event_data = isset($payload['payload']) ? $payload['payload'] : array();
        $order_reference = isset($event_data['order_reference']) ? $event_data['order_reference'] : null;
        
        // Log the received event
        $this->log_info(sprintf('Event %s received for order %s', $event, $order_reference));
        
        // Process webhook event
        try {
            $this->process_webhook_event($event, $event_data);
            wp_send_json_success(array('message' => __('Webhook processed', 'mozzeno-installment-payment')), 200);
            
        } catch (Exception $e) {
            $this->log_error(sprintf('Processing error - %s', $e->getMessage()));
            wp_send_json_error(array('message' => __('Processing failed', 'mozzeno-installment-payment')), 500);
        }
    }
    
    /**
     * Verify webhook HMAC signature
     *
     * @param string $payload
     * @return bool
     */
    private function verify_signature($payload) {
        $webhook_secret = get_option('mozzeno_webhook_secret', '');
        
        if (empty($webhook_secret)) {
            $this->log_error('Webhook secret is not configured. Request rejected.');
            return false;
        }
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Used only for HMAC hash_equals comparison; sanitizing would corrupt the signature value.
        $signature_header = isset($_SERVER['HTTP_X_SIGNATURE']) ? wp_unslash($_SERVER['HTTP_X_SIGNATURE']) : '';
        
        if (empty($signature_header)) {
            return false;
        }
        
        // Extract signature (format: "hmacsha256=signature")
        if (!preg_match('/^hmacsha256=(.+)$/', $signature_header, $matches)) {
            return false;
        }
        
        $received_signature = $matches[1];
        
        // Calculate expected signature
        $expected_signature = hash_hmac('sha256', $payload, $webhook_secret);
        
        // Compare signatures (timing-safe)
        return hash_equals($expected_signature, $received_signature);
    }
    
    /**
     * Process webhook event
     *
     * @param string $event
     * @param array $event_data
     */
    private function process_webhook_event($event, $event_data) {
        $order_reference = isset($event_data['order_reference']) ? $event_data['order_reference'] : null;
        $loan_application_id = isset($event_data['loan_application_id']) ? $event_data['loan_application_id'] : null;
        
        if (!$order_reference) {
            throw new Exception(esc_html__('Missing order_reference in event data', 'mozzeno-installment-payment'));
        }
        
        // Find order by reference
        $order = $this->find_order_by_reference($order_reference);
        
        if (!$order) {
            throw new Exception(
                esc_html(
                    sprintf(
                        /* translators: %s: order reference */
                        __('Order not found: %s', 'mozzeno-installment-payment'),
                        $order_reference
                    )
                )
            );
        }
        
        // Update transaction with loan application ID
        if ($loan_application_id) {
            $this->update_transaction($order->get_id(), $loan_application_id, $event);
        }
        
        // Map event to order status
        $new_status = $this->map_event_to_status($event);
        
        if ($new_status) {
            // Update status without inline note — WooCommerce will add its own "Status changed from X to Y" note
            $order->update_status($new_status);

            Mozzeno_Helper::add_structured_mozzeno_order_note(
                $order,
                $event,
                $new_status,
                __('Webhook event', 'mozzeno-installment-payment')
            );

            if ($new_status === 'mozzeno-granted') {
                $order->add_order_note(
                    __('Payment validated by Mozzeno. Please proceed with shipment normally.', 'mozzeno-installment-payment'),
                    false,
                    false
                );
                $order->add_order_note(
                    __(
                        'Your instalment plan with mozzeno is confirmed. The store will prepare your order for shipment.',
                        'mozzeno-installment-payment'
                    ),
                    true,
                    false
                );
            }
        }
        
        // Handle stock management based on event
        $this->handle_stock_management($order, $event);
    }
    
    /**
     * Find order by reference
     * Compatible with WooCommerce HPOS (orders in wp_wc_orders) and legacy (orders in wp_posts).
     *
     * @param string $reference Order ID or order number.
     * @return WC_Order|null
     */
    private function find_order_by_reference($reference) {
        $reference = trim((string) $reference);
        if ($reference === '') {
            return null;
        }

        // 1) If reference is numeric, try by ID first (works with both HPOS and legacy)
        if (is_numeric($reference)) {
            $order = wc_get_order((int) $reference);
            if ($order && $order->get_id()) {
                return $order;
            }
        }

        // 2) Fallback: search in wp_posts for non-HPOS or custom order numbers
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $order_id = $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND ID = %d",
            $reference
        ));
        if ($order_id) {
            return wc_get_order($order_id);
        }

        return null;
    }
    
    /**
     * Update transaction data
     *
     * @param int $order_id
     * @param string $loan_application_id
     * @param string $event
     */
    private function update_transaction($order_id, $loan_application_id, $event) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'mozzeno_transaction';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_name,
            array(
                'mozzeno_application_id' => $loan_application_id,
                'last_webhook_event' => $event,
                'last_webhook_date' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ),
            array('id_order' => $order_id),
            array('%s', '%s', '%s', '%s'),
            array('%d')
        );
    }
    
    /**
     * Map Mozzeno event to WooCommerce order status
     *
     * @param string $event
     * @return string|null
     */
    private function map_event_to_status($event) {
        // WC_Order::update_status() expects the short form without the 'wc-' prefix
        $status_map = array(
            'loan_application.started'    => 'mozzeno-started',
            'loan_application.registered' => 'mozzeno-reg',
            'loan_application.completed'  => 'mozzeno-completed',
            'loan_application.cancelled'  => 'mozzeno-cancelled',
            'loan.manual_review_needed'   => 'mozzeno-review',
            'loan.preapproved'            => 'mozzeno-preappr',
            'loan.ready_to_sign'          => 'mozzeno-sign',
            'loan.ready_to_grant'         => 'mozzeno-grant',
            'loan.granted'                => 'mozzeno-granted',
            'loan.declined'               => 'mozzeno-declined',
            'loan.cancelled'              => 'mozzeno-compcxl',
            'loan.withdrawn'              => 'mozzeno-withdrawn',
        );
        
        return isset($status_map[$event]) ? $status_map[$event] : null;
    }
    
    /**
     * Handle stock management based on event
     *
     * @param WC_Order $order
     * @param string $event
     */
    private function handle_stock_management($order, $event) {
        if (!class_exists('Mozzeno_Stock_Manager')) {
            return;
        }
        
        $release_statuses = get_option('mozzeno_stock_release_statuses', 'loan_application.cancelled,loan.declined,loan.cancelled');
        $release_statuses_array = array_map('trim', explode(',', $release_statuses));
        
        if (in_array($event, $release_statuses_array)) {
            $stock_manager = new Mozzeno_Stock_Manager();
            $stock_manager->release_order_stock($order, $event);
        }
        
        // Confirm stock on loan granted
        if ($event === 'loan.granted') {
            $stock_manager = new Mozzeno_Stock_Manager();
            $stock_manager->confirm_order_stock($order);
        }
    }
    
    /**
     * Log info message
     *
     * @param string $message
     */
    private function log_info($message) {
        Mozzeno_Logger::info('Mozzeno Webhook event', array('message' => $message));
    }
    
    /**
     * Log warning message
     *
     * @param string $message
     */
    private function log_warning($message) {
        Mozzeno_Logger::warning('Mozzeno Webhook warning', array('message' => $message));
    }
    
    /**
     * Log error message
     *
     * @param string $message
     */
    private function log_error($message) {
        Mozzeno_Logger::error('Mozzeno Webhook error', array('message' => $message));
    }
}

new Mozzeno_Webhook();
