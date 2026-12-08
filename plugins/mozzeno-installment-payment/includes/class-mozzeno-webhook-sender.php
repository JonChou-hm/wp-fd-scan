<?php
/**
 * Mozzeno Webhook Sender
 * Sends webhooks to Mozzeno when order status changes
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Webhook_Sender {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('woocommerce_order_status_changed', array($this, 'handle_status_change'), 10, 4);
    }
    
    /**
     * Handle order status change
     *
     * @param int $order_id
     * @param string $old_status
     * @param string $new_status
     * @param WC_Order $order
     */
    public function handle_status_change($order_id, $old_status, $new_status, $order) {
        // Only process Mozzeno orders
        if ($order->get_payment_method() !== 'mozzeno') {
            return;
        }
        
        // Map status to event
        $event = $this->map_status_to_event($new_status);
        
        if (!$event) {
            return;
        }
        
        // Get loan application ID
        $loan_application_id = $this->get_loan_application_id($order_id);
        
        if (!$loan_application_id) {
            Mozzeno_Logger::warning('No loan_application_id found for order', array('order_id' => $order_id));
            return;
        }
        
        // Send webhook
        $this->send_webhook($event, $order, $loan_application_id);
    }
    
    /**
     * Map WooCommerce status to Mozzeno event
     *
     * @param string $status
     * @return string|null
     */
    private function map_status_to_event($status) {
        if ($status === 'cancelled') {
            return 'order.cancelled';
        }

        if ($status === 'completed') {
            return 'order.delivery_confirmed';
        }

        if ($this->status_triggers_delivery_initiated($status)) {
            return 'order.delivery_initiated';
        }

        return null;
    }

    /**
     * Order statuses that should send order.delivery_initiated to Mozzeno (gateway setting).
     *
     * @param string $status Short order status slug (e.g. processing, shipped).
     * @return bool
     */
    private function status_triggers_delivery_initiated($status) {
        $configured = Mozzeno_Gateway::get_shipment_notify_statuses();
        return in_array($status, $configured, true);
    }

    /**
     * Get loan application ID from transaction
     *
     * @param int $order_id
     * @return string|null
     */
    private function get_loan_application_id($order_id) {
        global $wpdb;

        $txn_table = $wpdb->prefix . 'mozzeno_transaction';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var(
            $wpdb->prepare(
                'SELECT mozzeno_application_id FROM %i WHERE id_order = %d',
                $txn_table,
                $order_id
            )
        );
    }
    
    /**
     * Send webhook to Mozzeno
     *
     * @param string $event
     * @param WC_Order $order
     * @param string $loan_application_id
     * @return bool
     */
    private function send_webhook($event, $order, $loan_application_id) {
        // Build payload
        $payload = $this->build_payload($event, $order, $loan_application_id);
        
        // Generate signature
        $signature = $this->generate_signature($payload);
        
        // Get webhook URL
        $webhook_url = $this->get_webhook_url();
        
        // Generate unique request ID
        $request_id = wp_generate_uuid4();
        
        // Prepare headers
        $headers = array(
            'Content-Type' => 'application/json',
            'X-Signature' => 'hmacsha256=' . $signature,
            'X-Request-ID' => $request_id,
        );
        
        // Send HTTP request
        $response = wp_remote_post($webhook_url, array(
            'headers' => $headers,
            'body' => $payload,
            'timeout' => 30,
        ));
        
        if (is_wp_error($response)) {
            Mozzeno_Logger::error('Webhook send failed: ' . $response->get_error_message(), array(
                'event' => $event,
                'order_id' => $order->get_id(),
                'loan_application_id' => $loan_application_id
            ));
            return false;
        }
        
        $http_code = wp_remote_retrieve_response_code($response);
        
        if ($http_code >= 200 && $http_code < 300) {
            Mozzeno_Logger::info('Webhook sent successfully', array(
                'event' => $event,
                'order_id' => $order->get_id(),
                'http_code' => $http_code,
                'loan_application_id' => $loan_application_id
            ));
            $this->update_transaction_webhook_data($order->get_id(), $event, $http_code);
            return true;
        } else {
            Mozzeno_Logger::error('Webhook send failed with HTTP ' . $http_code, array(
                'event' => $event,
                'order_id' => $order->get_id(),
                'http_code' => $http_code
            ));
            return false;
        }
    }
    
    /**
     * Build webhook payload
     *
     * @param string $event
     * @param WC_Order $order
     * @param string $loan_application_id
     * @return string
     */
    private function build_payload($event, $order, $loan_application_id) {
        $branch_id = get_option('mozzeno_branch_id', '');
        
        $payload_data = array(
            'event' => $event,
            'event_date' => gmdate('Y-m-d\TH:i:s\Z'),
            'version' => '1.0',
            'branch_id' => $branch_id,
            'payload' => array(
                'loan_application_id' => $loan_application_id,
                'order_reference' => $order->get_order_number(),
            ),
        );
        
        return json_encode($payload_data, JSON_UNESCAPED_SLASHES);
    }
    
    /**
     * Generate HMAC-SHA256 signature
     *
     * @param string $payload
     * @return string
     */
    private function generate_signature($payload) {
        $webhook_secret = get_option('mozzeno_webhook_secret', '');
        
        if (empty($webhook_secret)) {
            Mozzeno_Logger::warning('Webhook signature skipped: no webhook secret configured');
            return '';
        }
        
        return strtolower(hash_hmac('sha256', $payload, $webhook_secret));
    }
    
    /**
     * Get webhook URL based on environment
     *
     * @return string
     */
    private function get_webhook_url() {
        $is_live_mode = get_option('mozzeno_live_mode', '0') === '1';
        
        if ($is_live_mode) {
            return 'https://api.mozzeno.com/webhooks';
        } else {
            return 'https://api-dev.mozzeno.com/webhooks';
        }
    }
    
    /**
     * Update transaction with webhook data
     *
     * @param int $order_id
     * @param string $event
     * @param int $http_code
     */
    private function update_transaction_webhook_data($order_id, $event, $http_code) {
        global $wpdb;

        $table_sql = $wpdb->prefix . 'mozzeno_transaction';

        // Get existing webhook data
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing_data = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT webhook_data FROM %i WHERE id_order = %d',
                $table_sql,
                $order_id
            )
        );
        
        $webhook_history = array();
        if (!empty($existing_data)) {
            $decoded = json_decode($existing_data, true);
            if (is_array($decoded)) {
                $webhook_history = $decoded;
            }
        }
        
        // Add new webhook event
        $webhook_history[] = array(
            'event' => $event,
            'timestamp' => current_time('mysql'),
            'http_code' => $http_code,
            'success' => true,
        );
        
        // Update database
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_sql,
            array(
                'webhook_data' => wp_json_encode($webhook_history),
                'updated_at'   => current_time('mysql'),
            ),
            array('id_order' => $order_id),
            array('%s', '%s'),
            array('%d')
        );
    }
}

new Mozzeno_Webhook_Sender();
