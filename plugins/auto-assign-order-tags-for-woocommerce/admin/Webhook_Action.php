<?php
namespace PISOL\AAOT\ADMIN;
/**
 * Webhook Action class
 * 
 * Handles webhook notifications when order tags are assigned
 * Sends complete order data to specified webhook URL for integration with
 * services like Zapier, n8n, and other automation platforms
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 * @subpackage Admin
 */

defined('ABSPATH') || exit;

/**
 * Webhook Action - Singleton class
 * 
 * @since 1.0.0
 */
class Webhook_Action extends Action {

    /**
     * Instance of this class
     *
     * @var Webhook_Action
     */
    private static $instance = null;

    /**
     * Get the singleton instance
     *
     * @return Webhook_Action
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Display the webhook notification settings form
     *
     * @param WP_Post $post Current tag post
     */
    function field($post) {
        // Get saved webhook data
        $send_webhook = get_post_meta($post->ID, '_pisol_aaot_action_send_webhook', true);
        $webhook_url = get_post_meta($post->ID, '_pisol_aaot_webhook_url', true);
        $webhook_custom_headers = get_post_meta($post->ID, '_pisol_aaot_webhook_custom_headers', true);
        $webhook_include_items = get_post_meta($post->ID, '_pisol_aaot_webhook_include_items', true);
        $webhook_include_customer = get_post_meta($post->ID, '_pisol_aaot_webhook_include_customer', true);
        $webhook_include_billing = get_post_meta($post->ID, '_pisol_aaot_webhook_include_billing', true);
        $webhook_include_shipping = get_post_meta($post->ID, '_pisol_aaot_webhook_include_shipping', true);
        $webhook_include_tags = get_post_meta($post->ID, '_pisol_aaot_webhook_include_tags', true);
        $webhook_execution_frequency = get_post_meta($post->ID, '_pisol_aaot_webhook_execution_frequency', true);
        
        // Set defaults if empty
        $send_webhook = !empty($send_webhook) ? $send_webhook : '0';
        $webhook_url = !empty($webhook_url) ? $webhook_url : '';
        $webhook_custom_headers = !empty($webhook_custom_headers) ? $webhook_custom_headers : '';
        $webhook_include_items = !empty($webhook_include_items) ? $webhook_include_items : '1';
        $webhook_include_customer = !empty($webhook_include_customer) ? $webhook_include_customer : '1';
        $webhook_include_billing = !empty($webhook_include_billing) ? $webhook_include_billing : '1';
        $webhook_include_shipping = !empty($webhook_include_shipping) ? $webhook_include_shipping : '1';
        $webhook_include_tags = !empty($webhook_include_tags) ? $webhook_include_tags : '1';
        $webhook_execution_frequency = !empty($webhook_execution_frequency) ? $webhook_execution_frequency : 'always';
        
        include PISOL_AAOT_FOLDER_PATH . 'admin/templates/webhook-notification-action.php';
    }

    /**
     * Save the webhook notification settings
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Current post object
     * @param bool $update Whether this is an existing post being updated
     */
    function save($post_id, $post, $update) {
        // Save send webhook setting
        $send_webhook = isset($_POST['pisol_aaot_action_send_webhook']) ? '1' : '0';
        update_post_meta($post_id, '_pisol_aaot_action_send_webhook', $send_webhook);

        // Save webhook URL
        if (isset($_POST['pisol_aaot_webhook_url'])) {
            $webhook_url = esc_url_raw(wp_unslash($_POST['pisol_aaot_webhook_url']));
            update_post_meta($post_id, '_pisol_aaot_webhook_url', $webhook_url);
        }

        // Save webhook custom headers
        if (isset($_POST['pisol_aaot_webhook_custom_headers'])) {
            $webhook_custom_headers = sanitize_textarea_field(wp_unslash($_POST['pisol_aaot_webhook_custom_headers']));
            update_post_meta($post_id, '_pisol_aaot_webhook_custom_headers', $webhook_custom_headers);
        }
        
        // Save webhook execution frequency
        if (isset($_POST['pisol_aaot_webhook_execution_frequency'])) {
            $execution_frequency = sanitize_text_field(wp_unslash($_POST['pisol_aaot_webhook_execution_frequency']));
            if (!in_array($execution_frequency, array('always', 'once'))) {
                $execution_frequency = 'always';
            }
            update_post_meta($post_id, '_pisol_aaot_webhook_execution_frequency', $execution_frequency);
        }

        // Save webhook data inclusion settings
        $include_fields = array(
            'pisol_aaot_webhook_include_items',
            'pisol_aaot_webhook_include_customer',
            'pisol_aaot_webhook_include_billing',
            'pisol_aaot_webhook_include_shipping',
            'pisol_aaot_webhook_include_tags'
        );

        foreach ($include_fields as $field) {
            $value = isset($_POST[$field]) ? '1' : '0';
            update_post_meta($post_id, '_' . $field, $value);
        }
    }

    /**
     * Maybe send webhook notification when a tag is applied
     *
     * @param int $tag_id Tag ID that was applied
     * @param int $order_id Order ID the tag was applied to
     */
    public function action($tag_id, $order_id, $source, $force = false) {
        // Check if webhook notification is enabled for this tag
        $send_webhook = get_post_meta($tag_id, '_pisol_aaot_action_send_webhook', true);
        if ('1' !== $send_webhook) {
            return;
        }

        // Get webhook URL
        $webhook_url = get_post_meta($tag_id, '_pisol_aaot_webhook_url', true);
        
        // If webhook URL is missing, don't send notification
        if (empty($webhook_url)) {
            return;
        }
        
        // Check execution frequency
        $execution_frequency = get_post_meta($tag_id, '_pisol_aaot_webhook_execution_frequency', true);

        if($force) {
            $execution_frequency = 'always';
        }
        
        if (empty($execution_frequency)) {
            $execution_frequency = 'always';
        }
          // If set to execute only once, check if we've already sent a webhook for this tag-order combination
        if ($execution_frequency === 'once') {
            // Get WC_Order object for proper HPOS support
            $order = wc_get_order($order_id);
            if (!$order) {
                return;
            }
            
            $executed_actions = $order->get_meta('_pisol_aaot_executed_webhook_actions', true);
            if (!is_array($executed_actions)) {
                $executed_actions = array();
            }
            
            // If this tag's webhook has already been fired for this order, don't send again
            if (in_array($tag_id, $executed_actions)) {
                return;
            }
            
            // Add this tag to the list of executed webhook actions for this order
            $executed_actions[] = $tag_id;
            $order->update_meta_data('_pisol_aaot_executed_webhook_actions', $executed_actions);
            $order->save_meta_data();
        }

        // Get the order
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Get data inclusion preferences
        $include_items = get_post_meta($tag_id, '_pisol_aaot_webhook_include_items', true) === '1';
        $include_customer = get_post_meta($tag_id, '_pisol_aaot_webhook_include_customer', true) === '1';
        $include_billing = get_post_meta($tag_id, '_pisol_aaot_webhook_include_billing', true) === '1';
        $include_shipping = get_post_meta($tag_id, '_pisol_aaot_webhook_include_shipping', true) === '1';
        $include_tags = get_post_meta($tag_id, '_pisol_aaot_webhook_include_tags', true) === '1';

        // Prepare the order data
        $order_data = $this->prepare_order_data($order, $tag_id, $include_items, $include_customer, $include_billing, $include_shipping, $include_tags);

        // Send the data to the webhook
        $this->send_webhook_data($webhook_url, $order_data, $tag_id);
    }

    /**
     * Prepare the order data to be sent to the webhook
     *
     * @param WC_Order $order The WooCommerce order object
     * @param int $tag_id The tag ID that was applied
     * @param bool $include_items Whether to include order items
     * @param bool $include_customer Whether to include customer data
     * @param bool $include_billing Whether to include billing data
     * @param bool $include_shipping Whether to include shipping data
     * @param bool $include_tags Whether to include all assigned tags
     * @return array The prepared order data
     */
    private function prepare_order_data($order, $tag_id, $include_items, $include_customer, $include_billing, $include_shipping, $include_tags) {
        // Get tag information
        $tag = get_post($tag_id);
        
        // Base order data
        $order_data = array(
            'id' => $order->get_id(),
            'number' => $order->get_order_number(),
            'created_at' => $order->get_date_created() ? $order->get_date_created()->format('Y-m-d H:i:s') : null,
            'updated_at' => $order->get_date_modified() ? $order->get_date_modified()->format('Y-m-d H:i:s') : null,
            'status' => $order->get_status(),
            'currency' => $order->get_currency(),
            'total' => $order->get_total(),
            'subtotal' => $order->get_subtotal(),
            'total_tax' => $order->get_total_tax(),
            'shipping_total' => $order->get_shipping_total(),
            'payment_method' => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id' => $order->get_transaction_id(),
            'customer_note' => $order->get_customer_note(),
            'cart_hash' => $order->get_cart_hash(),
            'applied_tag' => array(
                'id' => $tag_id,
                'name' => $tag ? $tag->post_title : '',
            ),
        );
        
        // Include order items if requested
        if ($include_items) {
            $order_data['line_items'] = array();
            
            foreach ($order->get_items() as $item_id => $item) {
                $product = $item->get_product();
                $product_id = $item->get_product_id();
                $variation_id = $item->get_variation_id();
                
                $item_data = array(
                    'id' => $item_id,
                    'name' => $item->get_name(),
                    'product_id' => $product_id,
                    'variation_id' => $variation_id,
                    'quantity' => $item->get_quantity(),
                    'tax_class' => $item->get_tax_class(),
                    'subtotal' => $item->get_subtotal(),
                    'subtotal_tax' => $item->get_subtotal_tax(),
                    'total' => $item->get_total(),
                    'total_tax' => $item->get_total_tax(),
                );
                
                // Add SKU if product exists
                if ($product) {
                    $item_data['sku'] = $product->get_sku();
                    $item_data['price'] = $product->get_price();
                }
                
                // Add product categories
                if ($product_id) {
                    $item_data['categories'] = array();
                    $categories = get_the_terms($product_id, 'product_cat');
                    
                    if ($categories && !is_wp_error($categories)) {
                        foreach ($categories as $category) {
                            $item_data['categories'][] = array(
                                'id' => $category->term_id,
                                'name' => $category->name,
                                'slug' => $category->slug,
                            );
                        }
                    }
                }
                
                $order_data['line_items'][] = $item_data;
            }
        }
        
        // Include customer data if requested
        if ($include_customer) {
            $order_data['customer'] = array(
                'id' => $order->get_customer_id(),
                'email' => $order->get_billing_email(),
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'username' => $order->get_customer_id() ? get_userdata($order->get_customer_id())->user_login : '',
            );
            
            // Add customer role if customer exists
            if ($order->get_customer_id()) {
                $user = get_userdata($order->get_customer_id());
                if ($user) {
                    $order_data['customer']['role'] = !empty($user->roles) ? reset($user->roles) : '';
                }
            }
        }
        
        // Include billing data if requested
        if ($include_billing) {
            $order_data['billing'] = array(
                'first_name' => $order->get_billing_first_name(),
                'last_name' => $order->get_billing_last_name(),
                'company' => $order->get_billing_company(),
                'address_1' => $order->get_billing_address_1(),
                'address_2' => $order->get_billing_address_2(),
                'city' => $order->get_billing_city(),
                'state' => $order->get_billing_state(),
                'postcode' => $order->get_billing_postcode(),
                'country' => $order->get_billing_country(),
                'email' => $order->get_billing_email(),
                'phone' => $order->get_billing_phone(),
            );
        }
        
        // Include shipping data if requested
        if ($include_shipping) {
            $order_data['shipping'] = array(
                'first_name' => $order->get_shipping_first_name(),
                'last_name' => $order->get_shipping_last_name(),
                'company' => $order->get_shipping_company(),
                'address_1' => $order->get_shipping_address_1(),
                'address_2' => $order->get_shipping_address_2(),
                'city' => $order->get_shipping_city(),
                'state' => $order->get_shipping_state(),
                'postcode' => $order->get_shipping_postcode(),
                'country' => $order->get_shipping_country(),
                'method' => $order->get_shipping_method(),
            );
            
            // Include shipping items
            $shipping_items = $order->get_items('shipping');
            if (!empty($shipping_items)) {
                $order_data['shipping']['shipping_items'] = array();
                
                foreach ($shipping_items as $shipping_item_id => $shipping_item) {
                    $order_data['shipping']['shipping_items'][] = array(
                        'id' => $shipping_item_id,
                        'method_id' => $shipping_item->get_method_id(),
                        'method_title' => $shipping_item->get_method_title(),
                        'total' => $shipping_item->get_total(),
                        'total_tax' => $shipping_item->get_total_tax(),
                        'taxes' => $shipping_item->get_taxes(),
                    );
                }
            }
        }
        
        // Include tags if requested
        if ($include_tags) {
            $order_data['tags'] = array();
            
            $order_tags = $order->get_meta('_aaot_order_tags', true);
            if (is_array($order_tags)) {
                foreach ($order_tags as $order_tag_id) {
                    $tag_post = get_post($order_tag_id);
                    if ($tag_post) {
                        $order_data['tags'][] = array(
                            'id' => $order_tag_id,
                            'name' => $tag_post->post_title,
                        );
                    }
                }
            }
        }
        
        /**
         * Filter the order data that will be sent to the webhook
         *
         * @param array $order_data The order data
         * @param WC_Order $order The order object
         * @param int $tag_id The tag ID
         */
        return apply_filters('pisol_aaot_webhook_order_data', $order_data, $order, $tag_id);
    }

    /**
     * Send data to webhook URL
     *
     * @param string $webhook_url The webhook URL
     * @param array $data The data to send
     * @param int $tag_id The tag ID for getting custom headers
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    private function send_webhook_data($webhook_url, $data, $tag_id) {
        // Prepare headers
        $headers = array(
            'Content-Type' => 'application/json',
            'User-Agent' => 'AAOT-Webhook/1.0',
            'X-AAOT-Webhook' => '1.0',
            'X-AAOT-Tag-ID' => $tag_id,
        );
        
        // Get and parse custom headers
        $custom_headers_json = get_post_meta($tag_id, '_pisol_aaot_webhook_custom_headers', true);
        if (!empty($custom_headers_json)) {
            $custom_headers = json_decode($custom_headers_json, true);
            if (is_array($custom_headers)) {
                foreach ($custom_headers as $header_key => $header_value) {
                    $headers[$header_key] = $header_value;
                }
            }
        }
        
        // Prepare arguments for the request
        $args = array(
            'body' => wp_json_encode($data),
            'headers' => $headers,
            'timeout' => 30,
            'redirection' => 5,
            'httpversion' => '1.1',
            'sslverify' => true,
        );
        
        // Send the POST request
        $response = wp_remote_post($webhook_url, $args);
        
        // Check for errors
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            pisol_aaot_error_log("Webhook request failed: " . $error_message, 'webhook_error');
            return $response;
        }
        
        // Get response code
        $response_code = wp_remote_retrieve_response_code($response);
        
        // Log if status code is not in the 2xx range
        if ($response_code < 200 || $response_code >= 300) {
            $body = wp_remote_retrieve_body($response);
            pisol_aaot_error_log("Webhook request returned non-success status code: {$response_code}, Response: {$body}", 'webhook_error');
            return new \WP_Error('webhook_error', "Webhook request returned non-success status code: {$response_code}");
        }
        
        /**
         * Action fired after successful webhook delivery
         *
         * @param array $data The data that was sent
         * @param WP_Response $response The response from the webhook
         * @param string $webhook_url The webhook URL
         * @param int $tag_id The tag ID
         */
        do_action('pisol_aaot_webhook_delivered', $data, $response, $webhook_url, $tag_id);
        
        return true;
    }
}