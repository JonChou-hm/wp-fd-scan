<?php
if ( ! defined( 'ABSPATH' ) ) exit; 
//https://domain/wp-json/datalogics-17/v1/update-order
function datalogics_register_api_routes() {

    register_rest_route('datalogics-'.datalogics_ID.'/v1', '/update-settings/', array(
        'methods'  => 'POST',
        'callback' => 'datalogics_update_settings',
        'permission_callback' => 'datalogics_permission_check',
    ));

    register_rest_route('datalogics-'.datalogics_ID.'/v1', '/update-shipping-status/', array(
        'methods'  => 'POST',
        'callback' => 'datalogics_update_shipping_status',
        'permission_callback' => 'datalogics_permission_check',
    ));

    register_rest_route('datalogics-'.datalogics_ID.'/v1', '/update-order/', array(
        'methods'  => 'POST',
        'callback' => 'datalogics_update_order_status',
        'permission_callback' => 'datalogics_permission_check',
    ));

    register_rest_route('datalogics-' . datalogics_ID . '/v1', '/send-email/', array(
        'methods'  => 'POST',
        'callback' => 'datalogics_send_email',
        'permission_callback' => 'datalogics_permission_check',
    ));

    register_rest_route('datalogics-' . datalogics_ID . '/v1', '/update-token/', array(
        'methods'  => 'POST',
        'callback' => 'datalogics_update_token',
        'permission_callback' => 'datalogics_permission_check_update_token',
    ));


}
add_action('rest_api_init', 'datalogics_register_api_routes');


function datalogics_update_token(WP_REST_Request $request) {
    $token = $request->get_param('token');
    
    if (empty($token)) {
        return new WP_Error('no_token', 'Token parameter is missing', array('status' => 400));
    }

    update_option('datalogics_token', sanitize_text_field($token));

    return new WP_REST_Response(array(
        'success' => true,
        'message' => 'Token updated successfully',
    ), 200);
}


function datalogics_update_shipping_status(WP_REST_Request $request) {

    $token = $request->get_param('token');

    // Validate token
    if (!datalogics_plugin_validate_token($token)) {
        return new WP_Error('invalid_token', 'Invalid token', array('status' => 403));
    }   
    
    $order_id = $request->get_param('order_id');
    $order = wc_get_order($order_id);
    if (!$order) {
        return new WP_Error('Order does not exist', 'Order does not exist', array('status' => 400));
    }

    $status = $request->get_param('status');
    if ($status!='') {
        update_post_meta( $order_id, 'datalogics_shipping_status', $status);         
    }    

    return new WP_REST_Response(array(
        'success' => true,
        'message' => 'updated successfully',
    ), 200);
}


function datalogics_send_email(WP_REST_Request $request) {

    $token = $request->get_param('token');

    // Validate token
    if (!datalogics_plugin_validate_token($token)) {
        return new WP_Error('invalid_token', 'Invalid token', array('status' => 403));
    }   
    
    $order_id = $request->get_param('order_id');    

    $order = wc_get_order($order_id);
    if (!$order) {
        return new WP_Error('Order does not exist', 'Order does not exist', array('status' => 400));
    }

    if ( class_exists( 'Datalogics_WC_Shipping_Order_Email' ) ) {

        $status = $request->get_param('status');

        $shipment = get_post_meta( $order_id, 'datalogics_shipping', true);              
        if ($shipment=='') {
            $shipment = [];
        } else {
            if (is_string($shipment)) {
                $shipment = json_decode($shipment,true);
            }

        }

        if ($shipment['tracking_number']!='') {

            update_post_meta( $order_id, 'datalogics_shipping_status', $status);               

            $email = new Datalogics_WC_Shipping_Order_Email();

            // Trigger the email
            $email->id = 'wc_datalogics_shipping_status_email';
            $email->title = __('Order Delivery Information', 'datalogics');
            $email->description = __('Order Delivery Information Desc', 'datalogics');
            $email->heading = __('The Order ', 'datalogics') . ' ' . $status;
            $email->subject = sprintf(__('Your order #%s %s', 'datalogics'), $order->get_order_number(),$status);


            // Template paths
            $email->template_base  = dirname(__FILE__) . '/';
            $email->template_html  = 'templates/emails/custom-email.php';
            $email->template_plain = 'templates/emails/plain/custom-email.php';

            

            $first_name = $order->get_billing_first_name();
            $order_number = $order->get_order_number();
            $tracking_number = $shipment['tracking_number']; // Replace this with your tracking logic
            $tracking_url = home_url("/my-account/datalogics-shipment-tracking/?order=$order_id&tracking=$tracking_number");

            // Shipping address parts
            $address_lines = [
                $order->get_shipping_address_1(),
                $order->get_shipping_address_2(),
                $order->get_shipping_city(),
                $order->get_shipping_state(),
                $order->get_shipping_postcode(),
                $order->get_shipping_country()
            ];
            $full_address = implode(', ', array_filter($address_lines));
            $phone = $order->get_billing_phone();

            $html = '
            <p>' . sprintf( __('Hi %s,', 'datalogics'), esc_html($first_name) ) . '</p>

            <p>' . sprintf( __('Your order <strong>#%s</strong> %s.', 'datalogics'), esc_html($order_number), esc_html($status) ) . '</p>

            <p>' . __('Track below and get ready to welcome your purchase!', 'datalogics') . '</p>

            <p><a href="' . esc_url($tracking_url) . '">' . __('Track Order', 'datalogics') . '</a></p>

            <hr>

            <h3>' . __('Your Items', 'datalogics') . '</h3>
            ';


            $items = is_a($order, 'WC_Order') ? $order->get_items() : [];

            if (!empty($items) && is_array($items)) {
                foreach ($items as $item) {
                    if (!is_a($item, 'WC_Order_Item_Product')) {
                        continue;
                    }

                    $product = $item->get_product();
                    if (!$product || !is_a($product, 'WC_Product')) {
                        continue;
                    }

                    $product_name = $product->get_name();
                    $product_image_id = $product->get_image_id();
                    $product_image_url = $product_image_id ? wp_get_attachment_image_url($product_image_id, 'thumbnail') : '';
                    $product_sku = $product->get_sku();
                    $product_price = wc_price($product->get_price());
                    $product_link = get_permalink($product->get_id());

                    $html .= '
                    <p>
                        ' . ($product_image_url ? '<img src="' . esc_url($product_image_url) . '" width="100" alt="' . esc_attr($product_name) . '"><br>' : '') . '
                        <strong>' . esc_html($product_name) . '</strong><br>
                        ' . esc_html($product_sku ?: '') . '<br>
                        ' . $product_price . '<br>
                        <a href="' . esc_url($product_link) . '">' . __('View Product', 'datalogics') . '</a>
                    </p>
                    <hr>';
                }
            }

            // Add shipping info if variables exist
            $full_address = $full_address ?? '';
            $first_name = $first_name ?? '';
            $phone = $phone ?? '';

            $html .= '
            <hr>
            <h3>' . __('Ship to', 'datalogics') . '</h3>
            <p>' . esc_html($full_address) . '<br>' . esc_html($first_name) . ' (' . esc_html($phone) . ')</p>
            <p>' . __('Your package\'s timely arrival is our priority. We\'re closely tracking its progress for you.', 'datalogics') . '</p>
            <hr>';

            // Add related products
            $related_html = '';
            $related_blocks = '';

            foreach ($items as $item) {
                if (!$item instanceof WC_Order_Item_Product) {
                    continue;
                }

                $product = $item->get_product();

                if (!$product || !is_a($product, 'WC_Product')) {
                    continue;
                }

                $related_ids = wc_get_related_products($product->get_id(), 3);

                if (empty($related_ids)) {
                    continue; // Try next product if no related products found
                }

                // Found related products – build HTML and break
                foreach ($related_ids as $related_id) {
                    $related = wc_get_product($related_id);
                    if (!$related || !is_a($related, 'WC_Product')) {
                        continue;
                    }

                    $related_name = $related->get_name();
                    $related_image_id = $related->get_image_id();
                    $related_image = $related_image_id ? wp_get_attachment_image_url($related_image_id, 'thumbnail') : '';
                    $related_link = get_permalink($related_id);
                    $related_price = wc_price($related->get_price());

                    $related_blocks .= '
                    <p>
                        ' . ($related_image ? '<img src="' . esc_url($related_image) . '" width="100" alt="' . esc_attr($related_name) . '"><br>' : '') . '
                        <strong>' . esc_html($related_name) . '</strong><br>
                        ' . $related_price . '<br>
                        <a href="' . esc_url($related_link) . '">' . __('View Product', 'datalogics') . '</a>
                    </p>
                    <hr>';
                }

                // Stop after first product with related items
                if (!empty($related_blocks)) {
                    break;
                }
            }

            if (!empty($related_blocks)) {
                $related_html .= '<h3>' . __('You may also like', 'datalogics') . '</h3>';
                $related_html .= $related_blocks;
            }


            $html .= $related_html;

            $email->custom_data = [
                'full_html' => $html,
            ];


            $email->trigger($order_id);

        }
    }

    return new WP_REST_Response(array(
        'success' => true,
        'message' => 'Email sent successfully',
    ), 200);
}


function datalogics_update_settings(WP_REST_Request $request) {
    $token = $request->get_param('token');

    // Validate token
    if (!datalogics_plugin_validate_token($token)) {
        return new WP_Error('invalid_token', 'Invalid token', array('status' => 403));
    }

    $settings = $request->get_param('settings');

    // Validate settings
    if (empty($settings)) {
        return new WP_Error('invalid_settings', 'Settings parameter is empty', array('status' => 400));
    }

    // Decode JSON if string, or use as array
    $settings_array = is_string($settings) ? json_decode($settings, true) : $settings;


    // Check for valid JSON/array
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($settings_array)) {
        return new WP_Error('invalid_json', 'Invalid settings format', array('status' => 400));
    }

    // Update each setting as a separate option
    foreach ($settings_array as $key => $value) {
        $option_name = sanitize_key($key);
        if (strpos($option_name, 'datalogics_') === false) {
            $option_name = 'datalogics_' . $option_name;
        }
        update_option($option_name, $value);
    }

    return new WP_REST_Response(array(
        'success' => true,
        'message' => 'Settings updated successfully',
    ), 200);
}

function datalogics_update_order_status(WP_REST_Request $request) {
    $order_id = $request->get_param('order_id');
    $new_status = $request->get_param('status');
    $token = $request->get_param('token');


    // Validate token
    if (!datalogics_plugin_validate_token($token)) {
        return new WP_Error('invalid_token', 'Invalid token', array('status' => 403));
    }

    // Validate order ID
    $order = wc_get_order($order_id);
    if (!$order) {
        return new WP_Error('invalid_order', 'Invalid order ID', array('status' => 404));
    }

    $shipment = $request->get_param('shipment');
    if ($shipment!='') {
        update_post_meta( $order_id, 'datalogics_shipping', $shipment);
    }

    $ncode = $request->get_param('ncode');
    if ($ncode!='') {
        update_post_meta( $order_id, 'datalogics_n_code', $ncode);
        $datalogics_n_code_platform_id = $request->get_param('ncode_platform_id');
        if ($datalogics_n_code_platform_id!='') {
            update_post_meta( $order_id, 'datalogics_n_code_platform_id', $datalogics_n_code_platform_id);
        }
    }

    if ($new_status!='') {
        // Update order status
        $order->update_status($new_status, 'Order status updated via REST API');

        return new WP_REST_Response(wp_json_encode(array(
            'message' => 'Order status updated successfully',
            'order_id' => $order_id,
            'new_status' => $new_status,
            'success'=>1
        )), 200);

    } else {
        return new WP_REST_Response(array(
            'success' => true,
            'message' => 'updated successfully',
        ), 200);
    }
}

function datalogics_plugin_validate_token($token) {
    // Replace with your actual token

    $valid_token = get_option("datalogics_token",'');

    return $token === $valid_token;
}


function datalogics_permission_check(WP_REST_Request $request) {
    
    $token = $request->get_param('token');

    // Validate token
    if (datalogics_plugin_validate_token($token)) {
        return true;
    }

    return new WP_Error('invalid_token', 'Invalid token', array('status' => 403 ));
}

function datalogics_permission_check_update_token(WP_REST_Request $request) {

    $token = $request->get_param('token');
    $valid_token = get_option("datalogics_token",'');

    // Allow only if token is empty
    if (empty($valid_token) && !empty($token)) {
        return true;
    }

    return new WP_Error(
        'invalid_token',
        'Token must be empty for this endpoint',
        array('status' => 403)
    );
}