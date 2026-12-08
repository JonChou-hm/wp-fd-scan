<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_Webhooks
{

    private $webhook_url;
    private $webhook_secret;

    private $created_orders = [];

    public function __construct()
    {
        $this->webhook_url = get_option('dialogpay_webhook_url');
        $this->webhook_secret = get_option('dialogpay_webhook_secret');

        if (!empty($this->webhook_url)) {
            // Order Creation
            add_action('woocommerce_new_order', [$this, 'handle_order_created'], 10, 1);

            // Order Update
            add_action('woocommerce_update_order', [$this, 'handle_order_updated'], 10, 1);

            // Order Fulfillment (Completed)
            add_action('woocommerce_order_status_completed', [$this, 'handle_order_fulfilled'], 10, 1);
        }
    }

    /**
     * Handle Order Creation
     */
    public function handle_order_created($order_id)
    {
        // Prevent multiple execution for the same order in the same request
        if (in_array($order_id, $this->created_orders)) {
            return;
        }

        $order = wc_get_order($order_id);
        if ($order && in_array($order->get_status(), ['auto-draft', 'checkout-draft', 'draft', 'trash'])) {
            return; // Ignore drafts created by WooCommerce Checkout blocks
        }

        $this->created_orders[] = $order_id;
        // Delay the webhook until the end of the PHP request
        // This ensures that all line items, addresses, and meta are fully saved
        add_action('shutdown', function () use ($order_id) {
            $this->send_webhook($order_id, 'order.created');
        });
    }

    /**
     * Handle Order Update
     */
    public function handle_order_updated($order_id)
    {
        // If this order was just created in this request, don't send an update webhook
        if (in_array($order_id, $this->created_orders)) {
            return;
        }

        $order = wc_get_order($order_id);
        if ($order && in_array($order->get_status(), ['auto-draft', 'checkout-draft', 'draft', 'trash'])) {
            return; // Ignore drafts
        }

        // If order.created was never sent (e.g. it was a checkout-draft before), send order.created now
        if ($order && $order->get_meta('_dialogpay_order_created_sent') !== 'yes') {
            $this->handle_order_created($order_id);
            return;
        }

        // Avoid infinite loops if the webhook update triggers a save
        remove_action('woocommerce_update_order', [$this, 'handle_order_updated'], 10);

        $this->send_webhook($order_id, 'order.updated');

        add_action('woocommerce_update_order', [$this, 'handle_order_updated'], 10, 1);
    }

    /**
     * Handle Order Fulfillment
     */
    public function handle_order_fulfilled($order_id)
    {
        $this->send_webhook($order_id, 'order.fulfilled');
    }

    /**
     * Send Webhook
     */
    private function send_webhook($order_id, $topic)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $origin = $order->get_meta('origin') ?: ($order->get_meta('_wc_order_attribution_utm_source') ?: 'Direct');

        // L-3: Replaced 44-line copy-pasted block with the shared helper in functions.php.
        $tracking_info = dialogpay_extract_tracking_info( $order );

        $billing_address = $order->get_address('billing');
        if (!empty($billing_address['phone'])) {
            $billing_country = !empty($billing_address['country']) ? $billing_address['country'] : $order->get_billing_country();
            $billing_address['phone'] = dialogpay_format_phone_with_country_code($billing_address['phone'], $billing_country);
        }

        $shipping_address = $order->get_address('shipping');
        if (!empty($shipping_address['phone'])) {
            $shipping_country = !empty($shipping_address['country']) ? $shipping_address['country'] : $order->get_shipping_country();
            $shipping_address['phone'] = dialogpay_format_phone_with_country_code($shipping_address['phone'], $shipping_country);
        }

        $payload = [
            'topic' => $topic,
            'order_id' => $order->get_id(),
            'status' => dialogpay_get_mapped_status($order->get_status()),
            'status_label' => wc_get_order_status_name($order->get_status()),
            'currency' => $order->get_currency(),
            'total' => $order->get_total(),
            'subtotal' => $order->get_subtotal(),
            'discount_total' => $order->get_discount_total(),
            'shipping_total' => $order->get_shipping_total(),
            'tax_total' => $order->get_total_tax(),
            'customer_id' => $order->get_customer_id(),
            'payment_method' => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'origin' => $origin,
            'tracking_info' => $tracking_info,
            'billing' => $billing_address,
            'shipping' => $shipping_address,
            'line_items' => [],
            'date_created' => $order->get_date_created() ? $order->get_date_created()->date('c') : '',
            'date_modified' => $order->get_date_modified() ? $order->get_date_modified()->date('c') : '',
        ];

        foreach ($order->get_items() as $item_id => $item) {
            $payload['line_items'][] = [
                'id' => $item_id,
                'name' => $item->get_name(),
                'product_id' => $item->get_product_id(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total(),
            ];
        }

        // H-5: Guard against wp_json_encode() returning false on encoding failure.
        // If encoding fails, md5(false) === md5('') which is a fixed hash,
        // making every subsequent webhook look "unchanged" and be skipped.
        $hash_payload = $payload;
        unset($hash_payload['topic']);
        unset($hash_payload['date_modified']);
        $encoded      = wp_json_encode( $hash_payload );
        $current_hash = $encoded ? md5( $encoded ) : '';

        if ($topic === 'order.created') {
            // Force read metadata from DB to prevent race condition with stale cache
            $order->read_meta_data(true);
            if ($order->get_meta('_dialogpay_order_created_sent') === 'yes') {
                error_log("DialogPay Webhook: Skipping duplicate order.created webhook for Order #{$order_id}");
                return;
            }
            // Mark that order.created has been sent
            $order->update_meta_data('_dialogpay_order_created_sent', 'yes');
            $order->save_meta_data();
        } elseif ($topic === 'order.updated') {
            $last_hash = $order->get_meta('_dialogpay_last_webhook_hash');
            if ($current_hash === $last_hash) {
                // Meaningful payload data hasn't changed, skip redundant webhook
                error_log("DialogPay Webhook: Skipping redundant order.updated webhook for Order #{$order_id}");
                return;
            }
        }

        // Save the new hash
        $order->update_meta_data('_dialogpay_last_webhook_hash', $current_hash);
        $order->save_meta_data();

        // P9: never send an unsigned webhook.
        if (empty($this->webhook_secret)) {
            error_log("DialogPay Webhook: not sent for Order #{$order_id} — webhook secret is not set.");
            return;
        }

        // Replay protection for the receiver: unique ID + send time, both inside the signed body.
        $payload['webhook_id'] = wp_generate_uuid4();
        $payload['sent_at'] = time();

        $body = wp_json_encode($payload, JSON_UNESCAPED_SLASHES);
        if (!$body) {
            error_log("DialogPay Webhook: could not encode payload for Order #{$order_id}.");
            return;
        }

        // P9: sign the exact raw JSON body that is sent (every field is covered).
        $signature = $this->generate_signature($body);

        $args = [
            'body' => $body,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-DialogPay-Topic' => $topic,
                'X-DialogPay-Signature' => $signature,
                'X-DialogPay-Signature-Version' => '2',
            ],
            'timeout' => 5,
            'blocking' => false, // Non-blocking to avoid delaying the user
        ];

        error_log("DialogPay Webhook: Sending {$topic} webhook for Order #{$order_id} to {$this->webhook_url}");
        $result = wp_remote_post($this->webhook_url, $args);

        if (is_wp_error($result)) {
            error_log('DialogPay Webhook Error: ' . $result->get_error_message());
        }
        // M-5: Success-path log removed — it fired on every order event and
        // created significant log noise on busy stores. Errors are still logged.
    }

    /**
     * Generate HMAC SHA256 Signature
     */
    private function generate_signature($payload)
    {
        if (empty($this->webhook_secret)) {
            return '';
        }
        return base64_encode(hash_hmac('sha256', $payload, $this->webhook_secret, true));
    }
}
