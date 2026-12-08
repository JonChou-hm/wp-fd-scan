<?php
namespace PISOL\AAOT\ADMIN;
/**
 * Common class for shared functionality
 * 
 * Provides utility methods for tag notification classes
 *
 * @package Auto_Assign_Order_Tags_For_WooCommerce
 * @subpackage Admin
 */

defined('ABSPATH') || exit;

/**
 * Common class with static methods
 * 
 * @since 1.0.0
 */
class Common {

    /**
     * Process message content by replacing shortcodes with order and tag information
     *
     * @param string $message The message with shortcodes to be processed
     * @param int $order_id The WooCommerce order ID
     * @param int $tag_id The tag ID
     * @param bool $html Whether to use HTML formatting (true) or plain text (false)
     * @return string The processed message with all shortcodes replaced
     */
    public static function process_message($message, $order_id, $tag_id, $html = true) {
        // Get tag information
        $tag = get_post($tag_id);
        $tag_info = array(
            'name' => $tag ? $tag->post_title : '',
            'id' => $tag_id
        );
        
        // Check if order info is already cached
        $order_cache_key = 'aaot_order_' . $order_id;
        $order_info = wp_cache_get($order_cache_key, 'aaot_orders');
        
        if (false === $order_info) {
            // Get order information if not cached
            $order = wc_get_order($order_id);
            if (!$order) {
                return $message; // Return original message if order not found
            }
            
            $order_info = array(
                'id' => $order_id,
                'total' => $order->get_formatted_order_total(),
                'customer_name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                'billing_email' => $order->get_billing_email(),
                'billing_phone' => $order->get_billing_phone(),
                'order_status' => $order->get_status()
            );
            
            // Cache the order info for future use in this request
            wp_cache_set($order_cache_key, $order_info, 'aaot_orders');
        }
        
        // Format tag name based on HTML setting
        $tag_name = $html ? '<strong>' . esc_html($tag_info['name']) . '</strong>' : $tag_info['name'];

        // If {order_detail} shortcode is present, generate order detail content
        if ( strpos( $message, '{order_detail}' ) !== false ) {
            $order_detail_content = self::order_detail( $order_id, $html );
            $message = str_replace( '{order_detail}', $order_detail_content, $message );
        }
        
        // If {customer_detail} shortcode is present, generate customer detail content
        if ( strpos( $message, '{customer_detail}' ) !== false ) {
            $customer_detail_content = self::customer_detail( $order_id, $html );
            $message = str_replace( '{customer_detail}', $customer_detail_content, $message );
        }
        
        // Define replacements
        $replacements = array(
            '{tag_name}' => $tag_name,
            '{order_id}' => $order_info['id'],
            '{order_total}' => $order_info['total'],
            '{customer_name}' => $order_info['customer_name'],
            '{order_status}' => $order_info['order_status']
        );
        
        // Apply replacements and return
        return str_replace(array_keys($replacements), array_values($replacements), $message);
    }

    /**
     * Generate order details using WooCommerce email template
     *
     * @param int $order_id The WooCommerce order ID
     * @param bool $html Whether to use HTML formatting (true) or plain text (false)
     * @return string The HTML or plain text content of order details
     */
    public static function order_detail($order_id, $html = true) {
        // Get the order object
        $order = wc_get_order($order_id);
        if (!$order) {
            return ''; // Return empty string if order not found
        }

        // Start output buffering to capture the template output
        ob_start();

        if ($html) {
            // Use the WooCommerce email order details template for HTML output
            wc_get_template(
                'emails/email-order-details.php',
                array(
                    'order'         => $order,
                    'sent_to_admin' => false,
                    'plain_text'    => false,
                    'email'         => null,
                )
            );
        } else {
            // Use the WooCommerce plain text email order details template
            wc_get_template(
                'emails/plain/email-order-details.php',
                array(
                    'order'         => $order,
                    'sent_to_admin' => false,
                    'plain_text'    => true,
                    'email'         => null,
                )
            );
        }

        // Get the buffered content and clean the buffer
        $content = ob_get_clean();

        return $content;
    }

    /**
     * Generate customer details using WooCommerce email template
     *
     * @param int $order_id The WooCommerce order ID
     * @param bool $html Whether to use HTML formatting (true) or plain text (false)
     * @return string The HTML or plain text content of customer details
     */
    public static function customer_detail($order_id, $html = true) {
        // Get the order object
        $order = wc_get_order($order_id);
        if (!$order) {
            return ''; // Return empty string if order not found
        }

        // Prepare customer fields data
        $fields = array(
            array(
                'label' => __('Email', 'auto-assign-order-tags-for-woocommerce'),
                'value' => $order->get_billing_email(),
            ),
        );

        // Add phone if provided
        if ($order->get_billing_phone()) {
            $fields[] = array(
                'label' => __('Phone', 'auto-assign-order-tags-for-woocommerce'),
                'value' => $order->get_billing_phone(),
            );
        }

        // Add billing address
        if ($order->get_formatted_billing_address()) {
            $fields[] = array(
                'label' => __('Billing address', 'auto-assign-order-tags-for-woocommerce'),
                'value' => $order->get_formatted_billing_address(),
            );
        }

        // Add shipping address if different from billing
        if ($order->get_formatted_shipping_address() && $order->get_formatted_shipping_address() !== $order->get_formatted_billing_address()) {
            $fields[] = array(
                'label' => __('Shipping address', 'auto-assign-order-tags-for-woocommerce'),
                'value' => $order->get_formatted_shipping_address(),
            );
        }

        // Start output buffering to capture the template output
        ob_start();

        if ($html) {
            // Use the WooCommerce email customer details template for HTML output
            wc_get_template(
                'emails/email-customer-details.php',
                array(
                    'fields'        => $fields,
                    'sent_to_admin' => false,
                    'plain_text'    => false,
                )
            );
        } else {
            // Use the WooCommerce plain text email customer details template
            wc_get_template(
                'emails/plain/email-customer-details.php',
                array(
                    'fields'        => $fields,
                    'sent_to_admin' => false,
                    'plain_text'    => true,
                )
            );
        }

        // Get the buffered content and clean the buffer
        $content = ob_get_clean();

        return $content;
    }
}