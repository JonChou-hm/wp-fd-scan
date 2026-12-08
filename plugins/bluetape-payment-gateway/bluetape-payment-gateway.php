<?php
/*
* Plugin Name: BlueTape Pay
* Plugin URI: https://bluetape.com
* Description: BlueTape Pay integration for WooCommerce.
* Version: 1.1.6
* License: GPL v2 or later
* License URI: https://www.gnu.org/licenses/gpl-2.0.html
* Author: BlueTape
* Author URI: https://bluetape.com
*/

if (!defined('ABSPATH')) {
    exit;
}

add_action('plugins_loaded', 'bluetape_gateway_init');

function bluetape_gateway_init() {
    if (!class_exists('WC_Payment_Gateway')) return;

    class BTPG_Gateway_BlueTape extends WC_Payment_Gateway {

        public function __construct() {
            $this->id = 'bluetape';
            $this->icon = '';
            $this->has_fields = false;
            $this->method_title = 'BlueTape Pay';
            $this->method_description = 'Accept payments with BlueTape.';

            $this->init_form_fields();
            $this->init_settings();

            $this->supports = array(
                'products',
                'refunds'
            );

            $this->title = $this->get_option('title');
            $this->description = $this->get_option('description');
            $this->enabled = $this->get_option('enabled');
            $this->test_mode = 'yes' === $this->get_option('test_mode');
            $this->sandbox_private_key = $this->get_option('sandbox_private_key');
            $this->sandbox_public_key = $this->get_option('sandbox_public_key');
            $this->production_private_key = $this->get_option('production_private_key');
            $this->production_public_key = $this->get_option('production_public_key');
            $this->bluetape_min_price = $this->get_option('bluetape_min_price');
            $this->due_date_days = $this->get_option('due_date_days');
            $this->debug = $this->get_option('debug');
            $this->sandbox_url = 'https://beta-api.bluetape.com/genericBthubService';
            $this->production_url = 'https://api.bluetape.com/genericBthubService';
            $this->allowed_countries = $this->get_option('allowed_countries');
            $this->authorization_token_sandbox = $this->get_option('authorization_token_sandbox');
            $this->authorization_token_production = $this->get_option('authorization_token_production');
            $this->webhook_url_bluetape = $this->get_option('webhook_url_bluetape');
            $this->show_card_payment = 'yes' === $this->get_option('show_card_payment');
            $this->private_key = $this->test_mode ? $this->sandbox_private_key : $this->production_private_key;
            $this->public_key = $this->test_mode ? $this->sandbox_public_key : $this->production_public_key;
            $this->api_url = $this->test_mode ? $this->sandbox_url : $this->production_url;
            $this->authorization_token = $this->test_mode ? $this->authorization_token_sandbox : $this->authorization_token_production;
            $this->bluetape_min_price = $this->bluetape_min_price;
            $this->allowed_countries = $this->allowed_countries;
            $this->due_date_days = $this->due_date_days;

            if ($this->debug === 'yes') {
                $this->log = new WC_Logger();
            }

            if (!function_exists('bluetape_hide_payment_methods_if_cart_total_below_minimum_or_country')) {
                function bluetape_hide_payment_methods_if_cart_total_below_minimum_or_country($available_gateways) {
                    $settings = get_option('woocommerce_bluetape_settings');
                    $min_price = floatval($settings['bluetape_min_price'] ?? 0);
                    $allowed_country = strtoupper($settings['allowed_countries'] ?? 'US');

                    if (is_wc_endpoint_url('order-pay') && isset($_GET['key'])) {
                        $order_id = wc_get_order_id_by_order_key(sanitize_text_field($_GET['key']));
                        $order = wc_get_order($order_id);
                        if ($order) {
                            $order_total = $order->get_total();
                            $shipping_country = strtoupper($order->get_shipping_country());

                            if (empty($shipping_country)) {
                                $shipping_country = strtoupper($order->get_billing_country());
                            }

                            if ($order_total < $min_price || $shipping_country !== $allowed_country) {
                                unset($available_gateways['bluetape']);
                            }
                        }
                        return $available_gateways;
                    }

                    if (is_checkout()) {
                        if (WC()->cart && WC()->customer) {
                            if (WC()->cart->total < $min_price || strtoupper(WC()->customer->get_shipping_country()) !== $allowed_country) {
                                unset($available_gateways['bluetape']);
                            }
                        }
                    }

                    return $available_gateways;

                }

                add_filter('woocommerce_available_payment_gateways', 'bluetape_hide_payment_methods_if_cart_total_below_minimum_or_country');
            }
        }

        /**
         * @param $key
         * @param $value
         * @return float|int|string
         */
        public function validate_bluetape_min_price_field( $key, $value ) {
            if ( !is_numeric($value) )  {
                WC_Admin_Settings::add_error( 'Please enter a valid number in the Minimun Order.' );
            }
            return $value;
        }

        public function validate_due_date_days_field( $key, $value ) {
            if ( !is_numeric($value) )  {
                WC_Admin_Settings::add_error( 'Please enter a valid number in the Due Date Days' );
            }
            return $value;
        }

        /**
         * @return void
         */
        public function init_form_fields() {
            $this->form_fields = array(
                'enabled' => array(
                    'title'   => 'Enable/Disable',
                    'type'    => 'checkbox',
                    'label'   => 'Enable BlueTape Pay',
                    'default' => 'yes',
                ),
                'title' => array(
                    'title'       => 'Title',
                    'type'        => 'text',
                    'description' => 'This controls the title the user sees during checkout.',
                    'default'     => 'Extended terms, ACH, credit and debit cards',
                    'desc_tip'    => true,
                ),
                'description' => array(
                    'title'       => 'Description',
                    'type'        => 'textarea',
                    'description' => "This controls the Description the user sees during checkout.",
                    'default'     => "You will be redirected to the BlueTape website to securely complete your order.",
                ),
                'test_mode' => array(
                    'title'   => 'Test Mode',
                    'type'    => 'checkbox',
                    'label'   => 'Enable Test (Sandbox) Mode',
                    'default' => 'yes',
                    'description' => 'Use the BlueTape sandbox for testing payments.',
                ),
                'sandbox_private_key' => array(
                    'title'       => 'Sandbox X-BlueTape-Key',
                    'type'        => 'password',
                    'description' => 'Your X-BlueTape-Key for BlueTape sandbox environment.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'sandbox_public_key' => array(
                    'title'       => 'Sandbox X-Integration-AccountId',
                    'type'        => 'text',
                    'description' => 'Your Sandbox X-Integration-AccountId for BlueTape sandbox environment.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'authorization_token_sandbox' => array(
                    'title'       => 'Authorization Token (Sandbox)',
                    'type'        => 'password',
                    'description' => 'URL Webhook: '.site_url()."/wp-json/webhook/v1/invoice/update",
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'production_private_key' => array(
                    'title'       => 'Production X-BlueTape-Key',
                    'type'        => 'password',
                    'description' => 'Your X-BlueTape-Key for BlueTape production environment.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'production_public_key' => array(
                    'title'       => 'Production X-Integration-AccountId',
                    'type'        => 'text',
                    'description' => 'Your PProduction X-Integration-AccountId for BlueTape production environment.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'authorization_token_production' => array(
                    'title'       => 'Authorization Token',
                    'type'        => 'password',
                    'description' => 'URL Webhook: '.site_url()."/wp-json/webhook/v1/invoice/update",
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'webhook_url_bluetape' => [
                    'title'       => __( 'Webhook URL', 'bluetape-payment-gateway' ),
                    'type'        => 'text',
                    'description' => __( 'The webhook URL for this gateway.', 'bluetape-payment-gateway' ),
                    'default'     => site_url( '/wp-json/webhook/v1/invoice/update' ),
                    'desc_tip'    => true,
                    'custom_attributes' => [
                        'readonly' => 'readonly',
                    ],
                ],
                'bluetape_min_price' => array(
                    'title'       => 'Minimum order amount',
                    'type'        => 'text',
                    'description' => 'Minimum order amount',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'due_date_days' => array(
                    'title'       => 'Due Date Days',
                    'type'        => 'text',
                    'description' => 'Current Date + 30days, when invoice this date is pass, you can not update invoice details, but customer still can pay this invoice.',
                    'default'     => '',
                    'desc_tip'    => true,
                ),
                'allowed_countries' => array(
                    'title'       => __('Allowed Countries', 'bluetape-payment-gateway'),
                    'type'        => 'select',
                    'description' => __('Select a country allowed for this payment method.', 'bluetape-payment-gateway'),
                    'options'     => WC()->countries->get_allowed_countries(),
                    'default'     => 'US',
                    'desc_tip'    => true,
                ),
                'debug' => array(
                    'title' => __('Debug Mode', 'bluetape-payment-gateway'),
                    'type' => 'checkbox',
                    'label' => __('Enable Debug Mode', 'bluetape-payment-gateway'),
                    'default' => 'no',
                    'description' => __('Log all requests and responses to help debug.', 'bluetape-payment-gateway'),
                ),
                'show_card_payment' => array(
                    'title'       => 'Show Card Payment',
                    'type'        => 'checkbox',
                    'label'       => 'Display card logos in checkout',
                    'default'     => 'yes',
                    'description' => 'If enabled, a preview image with accepted cards will appear in checkout.',
                )
            );
        }

        /**
         * @param $message
         * @return void
         */
        public function log($message) {
            if ($this->debug === 'yes') {
                $this->log->add('bluetape', $message);
            }
        }

        /**
         * @param $order_id
         * @return array
         */
        public function process_payment($order_id) {global $woocommerce;

            $order = wc_get_order($order_id);

            $cart_content = WC()->cart->get_cart();
            update_post_meta($order_id, '_saved_cart_content', $cart_content);
            WC()->cart->empty_cart();

            $api_endpoint = get_site_url().'/bluetape-payment-callback/?bluetape_payment_callback=1&order_id='.$order_id;

            $api_endpoint = urlencode($api_endpoint);
            $requestData = $this->getAllAboutOrderForBluetape($order_id);
            $order->update_status('pending');
            $response = $this->send_request_to_bluetape($requestData['body']);

            if ($response && array_key_exists("blueTapeId", $response)) {
                $responseUrl = $this->getUrlPay($order_id, $api_endpoint);
                if ($responseUrl["status"]==200):
                    wc_maybe_reduce_stock_levels($order_id);
                    update_post_meta( $order_id, '_bluetape_link_order_field', $responseUrl["gourl"]);
                    return array(
                        'result' => 'success',
                        'redirect' => $responseUrl["gourl"],
                    );
                else:
                    $order->update_status( 'cancelled', __( 'Payment error:', 'bluetape-payment-gateway' ) . $this->get_option( 'error_message' ) );
                    wc_add_notice( 'Payment error: ' . $responseUrl["status"].", ".$responseUrl["message"][0]["reason"] , 'error' );
                    $this->restore_cart_on_failed_payment($order_id);
                    return array(
                        'result'   => 'failure',
                        'redirect' => wc_get_checkout_url()
                    );
                endif;
            } else {
                wc_add_notice('Payment error: ' . $response[0]['reason'], 'error');
                $order->update_status( 'cancelled', 'Pending order cancelled - not compatible with Bluetape' );
                $this->restore_cart_on_failed_payment($order_id);
                return;
            }
        }

        /**
         * @param $order_id
         * @return void
         */
        public function restore_cart_on_failed_payment($order_id) {
            $saved_cart_content = get_post_meta($order_id, '_saved_cart_content', true);
            if (!empty($saved_cart_content)) {
                WC()->cart->empty_cart();
                foreach ($saved_cart_content as $cart_item_key => $cart_item) {
                    WC()->cart->add_to_cart($cart_item['product_id'], $cart_item['quantity'], $cart_item['variation_id'], $cart_item['variation'], $cart_item['cart_item_data']);
                }
            }
        }

        public function getAllAboutOrderForBluetape($order_id) {
            global $woocommerce;

            $order = wc_get_order($order_id);
            if (!$order) return [];

            $requestData = [];
            $payment = $order->get_payment_method();
            $taxAmount = 0;
            $this->due_date_days = $this->due_date_days ?: '30';

            $timezone = 'America/New_York';
            $UTC = new DateTimeZone("UTC");
            $newTZ = new DateTimeZone($timezone);
            $date = new DateTime('now', $newTZ);
            $date->setTimezone($UTC);
            $orderDateFormatter = $date->format('Y-m-d\TH:i:s.000\Z');

            $totalAmount = floatval(preg_replace('#[^\d.]#', '', $order->get_total()));
            $taxAmount = $order->get_total_tax();
            $orderDate = $order->get_date_created()
                ? $order->get_date_created()->date('Y-m-d')
                : gmdate('Y-m-d');

            $due_date_raw = gmdate('Y-m-d', strtotime("+" . $this->due_date_days . " days"));
            $dueDate = (new DateTime($due_date_raw, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.000\Z');

            $customerId = get_post_meta($order_id, '_saved_woocommerce_customer_id', true);
            if (empty($customerId)) {
                $customerId = $this->get_woocommerce_customer_id();
                update_post_meta($order_id, '_saved_woocommerce_customer_id', $customerId);
            }

            $emailCustomer   = $order->get_billing_email();
            $firstName       = $order->get_billing_first_name();
            $lastName        = $order->get_billing_last_name();
            $cellPhoneNumber = $order->get_billing_phone();

            $items = $order->get_items();
            $lines = [];

            foreach ($items as $item) {
                $_product = $item->get_product();
                if (!$_product) continue;

                $lines[] = [
                    'description'  => $_product->get_title(),
                    'quantity'     => $item->get_quantity(),
                    'unitAmount'   => $_product->get_price(),
                    'subTotal'     => $item->get_subtotal(),
                    'taxAmount'    => $item->get_subtotal_tax(),
                    'totalAmount'  => $item->get_total()
                ];
            }

            $requestData['body'] = [
                'id'                 => (string)$order_id,
                'invoiceNumber'      => (string)$order_id,
                'subTotal'           => $totalAmount - $taxAmount,
                'totalAmount'        => $totalAmount,
                'taxAmount'          => $taxAmount,
                'invoiceDate'        => $orderDateFormatter,
                'sourceModifiedDate' => $orderDateFormatter,
                'dueDate'            => $dueDate,
                'customerId'         => (string)$customerId,
                'lines'              => $lines,
                'payersInfo'         => [[
                    'firstName'       => $firstName,
                    'lastName'        => $lastName,
                    'emailAddress'    => $emailCustomer,
                    'cellPhoneNumber' => $cellPhoneNumber,
                    'businessName'    => '',
                ]]
            ];

            return $requestData;
        }

        /**
         * @return int|null
         */
        public function get_woocommerce_customer_id() {
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                return $user_id;
            }
            else {
                if (WC()->session) {
                    $guest_customer_id = WC()->session->get_customer_id();
                    return $guest_customer_id;
                }
            }
            return null;
        }

        /**
         * @param $data
         * @return mixed
         */
        private function send_request_to_bluetape($data) {
            $response = wp_remote_post($this->api_url . '/integration/invoice/simplify', array(
                'method'    => 'POST',
                'timeout' => 30,
                'body'      => wp_json_encode($data),
                'headers'   => array(
                    'Content-Type' => 'application/json',
                    'X-BlueTape-Key' => $this->private_key,
                    'X-Integration-AccountId' => $this->public_key
                )
            ));
            return json_decode(wp_remote_retrieve_body($response), true);
        }

        /**
         * @param $idOrder
         * @param $api_endpoint
         * @return array
         */
        public function getUrlPay($idOrder,$api_endpoint) {
            $urlGetCheckout = $this->api_url . '/integration/invoice/' . $idOrder . '/checkout-redirect?redirectUrl=' . $api_endpoint;

            $response = wp_remote_get($urlGetCheckout, array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-BlueTape-Key' => $this->private_key,
                    'X-Integration-AccountId' => $this->public_key
                )
            ));

            if (is_wp_error($response)) {
                return ["status" => 500, "message" => $response->get_error_message()];
            }

            $http_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            if ($http_code == 200) {
                return ["status" => 200, "gourl" => $body];
            } else {
                return ["status" => $http_code, "message" => json_decode($body, true)];
            }
        }
    }
}

add_action('plugins_loaded', 'bluetape_gateway_init');

add_action('woocommerce_update_options_payment_gateways_bluetape', function () {
    if (class_exists('BTPG_Gateway_BlueTape')) {
        $gateway = new BTPG_Gateway_BlueTape();
        $gateway->process_admin_options();
    }
});


/**
 * @param $methods
 * @return mixed
 */
function addbluetape_gateway($methods) {
    $methods[] = 'BTPG_Gateway_BlueTape';
    return $methods;
}
add_filter('woocommerce_payment_gateways', 'addbluetape_gateway');

/**
 * @param $order_id
 * @return void
 */
function btpg_monitor_order_changes2($order_id) {
    $order = wc_get_order($order_id);

    if ($order->get_payment_method() !== 'bluetape') {
        return;
    }

    $has_invoice = $order->get_meta('_bluetape_link_order_field');
    if (empty($has_invoice)) {
        return; // Менеджер тільки поставив Bluetape, але клієнт не підтвердив
    }

    $old_data = get_post_meta($order_id, '_old_order_data', true);
    $new_data = array(
        'items' => $order->get_items(),
        'total' => $order->get_total(),
    );

    if (empty($old_data)) {
        update_post_meta($order_id, '_old_order_data', $new_data);
    }

    if ($old_data['total'] != $new_data['total'] || count($old_data['items']) != count($new_data['items'])) {
        update_post_meta($order_id, '_old_order_data', $new_data);
        btpg_update_payment_system($order);
    }
}

/**
 * @param $order
 * @return array
 */
function btpg_update_payment_system($order) {
    $order_id = $order->get_id();
    $bj = new BTPG_Gateway_BlueTape();
    $data = $bj->getAllAboutOrderForBluetape($order_id);

    $url = $bj->api_url . '/integration/invoice/simplify/' . $order_id;

    $response = wp_remote_request($url, array(
        'method'  => 'PUT',
        'body'    => wp_json_encode($data['body']),
        'headers' => array(
            'Content-Type'           => 'application/json',
            'X-BlueTape-Key'         => $bj->private_key,
            'X-Integration-AccountId'=> $bj->public_key,
        ),
    ));

     if (is_wp_error($response)) {
        return ["status" => 500, "message" => $response->get_error_message()];
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    if ($http_code == 202) {
        return ["status" => $http_code, "message" => json_decode($body, true)];
    } else {
        return ["status" => $http_code, "message" => json_decode($body, true)];
    }
}
add_action('woocommerce_saved_order_items', 'btpg_monitor_order_changes2', 10, 2);

/**
 * @param $order
 * @param $data
 * @return void
 */
function addlink_bluetape_meta_to_order( $order, $data ) {
    $order->update_meta_data( '_bluetape_link_order_field', '#' );
}
add_action( 'woocommerce_checkout_create_order', 'addlink_bluetape_meta_to_order', 10, 2 );

/**
 * @param $order_id
 * @return void
 */
function btpg_order_pay_button( $order_id ){
    // Get an instance of the `WC_Order` Object
    $order = wc_get_order( $order_id );

    if (($order->get_status() == "pending") && ($order->get_payment_method() === 'bluetape') ) {
        $bluetapeLinkOrderField = get_post_meta( $order->get_id(), '_bluetape_link_order_field', true );
        echo '<a class="woocommerce-button button pay" target="_blank" href="'.esc_url($bluetapeLinkOrderField).'">Continue Payment</a>';
    }
}
add_action( 'woocommerce_view_order', 'btpg_order_pay_button' );

/**
 * @param $actions
 * @param $order
 * @return array
 */
function bluetape_order_action_button_url( $actions, $order ) {
    if ( ($order->has_status( 'pending' )) && ($order->get_payment_method() === 'bluetape')) {
        if ( isset( $actions['pay'] ) ) {
            $bluetapeLinkOrderField = get_post_meta( $order->get_id(), '_bluetape_link_order_field', true );
            $actions['pay']['url'] = $bluetapeLinkOrderField;
            $actions['pay']["name"] = 'Continue Payment';
            unset($actions['cancel']);
        }
    }
    return $actions;
}
add_filter( 'woocommerce_my_account_my_orders_actions', 'bluetape_order_action_button_url', 10, 2 );

/**
 * @return void
 */
function btpg_register_bluetape_payment_callback() {
    add_rewrite_rule('^bluetape-payment-callback/?$', 'index.php?bluetape_payment_callback=1', 'top');
}
add_action('init', 'btpg_register_bluetape_payment_callback');

/**
 * @param $vars
 * @return mixed
 */
function addbluetape_payment_query_vars($vars) {
    $vars[] = 'bluetape_payment_callback';
    return $vars;
}
add_filter('query_vars', 'addbluetape_payment_query_vars');

/**
 * @return void
 */
function bluetape_payment_callback_handler() {
    if (get_query_var('bluetape_payment_callback') == 1) {
        $order_id = isset($_GET['order_id']) ? sanitize_text_field(wp_unslash($_GET['order_id'])) : '';
        $status = isset($_GET['paymentStatus']) ? sanitize_text_field(wp_unslash($_GET['paymentStatus'])) : '';
        if (!empty($order_id) && is_numeric($order_id)) {
            $order = wc_get_order($order_id);
            if ($order) {
                if ($status == 'success') {
                    //$order->payment_complete();
                    $order->update_status('on-hold');
                    wp_redirect($order->get_checkout_order_received_url());
                    exit;
                } else {
                    $order->update_status('cancelled', 'Pending order cancelled');
                    wc_add_notice('Failed Payment', 'error');
                    $bj = new BTPG_Gateway_BlueTape();
                    $bj->restore_cart_on_failed_payment($order_id);
                    wp_redirect(wc_get_checkout_url());
                    exit;
                }
            }
        }
    }
}
add_action('template_redirect', 'bluetape_payment_callback_handler');

add_action('rest_api_init', function() {
    register_rest_route('webhook/v1', '/invoice/update', array(
        'methods'  => 'POST',
        'callback' => 'btpg_handle_invoice_update'
    ));
});

function btpg_handle_invoice_update(WP_REST_Request $request) {
    $bluetape = new BTPG_Gateway_BlueTape();;
    $privateKey = $bluetape->authorization_token;
    $auth_header = $request->get_header('Authorization');
    $data = $request->get_json_params();
    if ($auth_header) {
        list($type, $token) = explode(' ', $auth_header);
        if ($type === 'Bearer' && $token === $privateKey) {
            if (isset($data['invoiceId']) && isset($data['status'])) {
                if ((strtolower($data['status'])==='approved') || (strtolower($data['status'])==='paid')):
                    $order = wc_get_order($data['invoiceId']);
                    if ($order):
                        $orderStatus = $order->get_status();
                        if ($orderStatus === 'on-hold'):
                            $order->payment_complete();
                            $order->add_order_note('Payment completed automatically.');
                        endif;
                        return new WP_REST_Response('Successful operation', 200);
                    else:
                        return new WP_REST_Response('Internal error', 500);
                    endif;
                else:
                    return new WP_REST_Response('Status: ' . $data['status'] . ' not use', 200);
                endif;

            } else {
                return new WP_REST_Response('Invalid request', 400);
            }
        } else {
            return new WP_REST_Response('Invalid Authorization code', 500);
        }
    } else {
        return new WP_REST_Response(array(
            'status' => 'error',
            'message' => 'Unauthorized.'
        ), 401);
    }
}


/**
 * @return void
 */
function bluetape_enqueue_scripts() {
    if ( !is_admin() ) {
        wp_enqueue_style('bluetape-style', plugin_dir_url(__FILE__) . 'assets/css/style.css', array(), '1.1.6');
    }
}

add_action('wp_enqueue_scripts', 'bluetape_enqueue_scripts');

add_filter('woocommerce_gateway_title', 'bluetape_payment_method_title', 10, 2);

function bluetape_payment_method_title($title, $payment_id) {
    if ($payment_id === 'bluetape') {
        if (!is_admin()) {
            //$image_url = plugin_dir_url(__FILE__) . 'assets/logo-bluetape.png';
            //$title .= ' <img src="' . esc_url($image_url) . '" alt="bluetape" style="width:auto; height:15px; vertical-align:sub; margin-left:8px;">';
            $title = $title ?: 'BlueTape - Extended terms, ACH, credit and debit cards';
        } else {
            $title = "BlueTape - ". $title;
        }
    }
    return $title;
}

add_filter( 'woocommerce_gateway_description', 'bluetape_change_payment_gateway_description', 25, 2 );

function bluetape_change_payment_gateway_description( $description, $gateway_id ) {

    if( 'bluetape' === $gateway_id ) {
        if (!is_admin()) {
            $settings = get_option( 'woocommerce_bluetape_settings', array() );

            $show_card_payment = isset( $settings['show_card_payment'] ) ? $settings['show_card_payment'] : 'yes';
            
            $description = $description ?: 'You will be redirected to the BlueTape website to securely complete your order.';

            if ( $show_card_payment === 'yes' ) {
                $image_url = plugin_dir_url( __FILE__ ) . 'assets/pay-bluetape-preview.png';
                $description .= '<br /><img src="' . esc_url( $image_url ) . '" alt="bluetape" style="width:auto; height:40px; margin-top: 5px; vertical-align:middle;">';
            }
        } else {
            $description = 'BlueTape - '. $description;
        }
        $image_url_brd = plugin_dir_url(__FILE__) . 'assets/logo-bluetape.png';
        $image_url_brd2 = ' <img src="' . esc_url($image_url_brd) . '" alt="bluetape" style="width:auto; height:15px; vertical-align:sub; margin-left:8px;">';
        $descriptionStatic = '';
        $descriptionStatic .= '<div class="footer-bluetape"><p>';
        $descriptionStatic .= '<div class="footer-bluetape-titile">Powered By</div>';
        $descriptionStatic .= '<div class="footer-bluetape-img">'.$image_url_brd2;
        $descriptionStatic .= '<div class="footer-bluetape-text">You will be redirected to the BlueTape<br />website to securely complete your order.</div>';
        $descriptionStatic .= '</p></div>';
        $description = $description.$descriptionStatic;
    }

    return $description;
}

add_filter( 'woocommerce_gateway_description', 'remove_image_from_payment_description_admin', 20, 2 );

function remove_image_from_payment_description_admin( $description, $gateway_id ) {
    if ( is_admin() && $gateway_id === 'bluetape' ) {
        $description = wp_strip_all_tags( $description );
    }
    return $description;
}

add_filter( 'woocommerce_admin_order_data_after_order_details', 'remove_image_from_payment_method_admin', 10, 1 );

function remove_image_from_payment_method_admin( $order ) {
    $payment_method = $order->get_payment_method();
    if ( $payment_method === 'bluetape' ) {
        add_filter( 'woocommerce_gateway_title', function( $title, $payment_id ) {
            if ( $payment_id === 'bluetape' ) {
                $title = __( 'BlueTape', 'bneibonim' );
            }
            return $title;
        }, 10, 2 );
    }
}

add_action('template_redirect', 'btpg_redirect_to_bluetape_if_already_has_invoice');

function btpg_redirect_to_bluetape_if_already_has_invoice() {
    if (is_wc_endpoint_url('order-pay') && isset($_GET['key'])) {

        $order_id = wc_get_order_id_by_order_key(sanitize_text_field($_GET['key']));

        $order = wc_get_order($order_id);
        if (!$order) return;

        if ($order->get_payment_method() === 'bluetape') {
            $payment_url = get_post_meta( $order->get_id(), '_bluetape_link_order_field', true );

            if (!empty($payment_url)) {
                wp_redirect(esc_url_raw($payment_url));
                exit;
            }
        }
    }
}

// --- Auto-create BlueTape invoice only if created from admin ---

add_action('woocommerce_new_order', 'btpg_create_invoice_from_admin_order', 20, 1);
add_action('woocommerce_process_shop_order_meta', 'btpg_create_invoice_from_admin_order', 20, 2);

function btpg_create_invoice_from_admin_order($order_id, $post_data = null) {
    $order = wc_get_order($order_id);
    if (!$order || $order->get_status() !== 'pending') return;

    error_log('[BlueTape] - START for order ' . $order_id);

    // Невелика затримка, щоб WooCommerce встиг завершити збереження всіх мета-даних
    sleep(3);

    error_log('[BlueTape] - SLEEP done for order ' . $order_id);

    btpg_create_invoice_now($order_id);
}

function btpg_create_invoice_now($order_id) {
    $order = wc_get_order($order_id);
    if (!$order || $order->get_payment_method() !== 'bluetape') {
        error_log("[BlueTape] - Not a BlueTape order or order not found");
        return;
    }
    if ($order->get_meta('_bluetape_link_order_field')) {
        error_log("[BlueTape] - Already has invoice link");
        return;
    }

    $min_total       = floatval(get_option('btpg_min_order_total', 50));
    $allowed_country = strtoupper(get_option('btpg_allowed_country', 'US'));
    $total           = floatval($order->get_total());
    $country         = strtoupper($order->get_billing_country());

    if ($total < $min_total) {
        error_log("[BlueTape] - Below min total: $total < $min_total");
        return;
    }
    if ($country !== $allowed_country) {
        error_log("[BlueTape] - Country not allowed: $country != $allowed_country");
        return;
    }
//    if (!$order->get_billing_email() || !$order->get_billing_first_name() || !$order->get_billing_phone()) {
//        error_log("[BlueTape] - Missing billing info");
//        return;
//    }

    $btpg = new BTPG_Gateway_BlueTape();
    $data = $btpg->getAllAboutOrderForBluetape($order_id);

    $create_url = $btpg->api_url . '/integration/invoice/simplify/' . $order_id;

    $response = wp_remote_request($create_url, array(
        'method'  => 'PUT',
        'body'    => wp_json_encode($data['body']),
        'headers' => array(
            'Content-Type'            => 'application/json',
            'X-BlueTape-Key'          => $btpg->private_key,
            'X-Integration-AccountId' => $btpg->public_key,
        ),
        'timeout' => 30,
    ));

    if (is_wp_error($response)) {
        error_log('[BlueTape] WP_Error: ' . $response->get_error_message());
    } else {
        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        error_log("[BlueTape] Response code: $code");
        error_log("[BlueTape] Response body: $body");
    }

    if (!is_wp_error($response) && in_array(wp_remote_retrieve_response_code($response), [200, 202])) {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        error_log('[BlueTape] - blueTapeId: ' . ($body['blueTapeId'] ?? 'N/A'));

        if (!empty($body['blueTapeId'])) {
            $api_endpoint = urlencode(get_site_url() . '/bluetape-payment-callback/?bluetape_payment_callback=1&order_id=' . $order_id);
            $responseUrl = $btpg->getUrlPay($order_id, $api_endpoint);

            if ($responseUrl["status"] === 200 && !empty($responseUrl["gourl"])) {
                update_post_meta($order_id, '_bluetape_link_order_field', esc_url_raw($responseUrl["gourl"]));
                error_log('[BlueTape] - Finish with URL: ' . $responseUrl["gourl"]);
            }
        }
    } else {
        error_log('[BlueTape] - API call failed for order ' . $order_id);
    }
}

// Show url in Order

add_action( 'woocommerce_admin_order_data_after_order_details', 'btpg_show_payment_url_admin' );

function btpg_show_payment_url_admin( $order ) {
    error_log('[BlueTape 2] - ' . 'Pay ' . $order->get_payment_method());
    if ( $order->get_payment_method() !== 'bluetape' ) return;

    $url = get_post_meta( $order->get_id(), '_bluetape_link_order_field', true );
    error_log('[BlueTape 2] - ' . 'Url in our side ' . $url);
    if ( !empty($url) ) {
        echo '<div class="order_data_column">
                <p>
                    <strong>' . esc_html__('BlueTape Payment URL:', 'bluetape-payment-gateway') . '</strong><br />
                    <a href="' . esc_url($url) . '" target="_blank" style="color: #0073aa; text-decoration: underline;">
                        ' . esc_html__('Open Payment Page', 'bluetape-payment-gateway') . '
                    </a>
                </p>
              </div>';
    }
}

// E-mail edid

add_filter('woocommerce_locate_template', 'btpg_override_woo_email_template', 10, 3);
function btpg_override_woo_email_template($template, $template_name, $template_path) {
    if ($template_name === 'emails/customer-invoice.php') {
        $custom = plugin_dir_path(__FILE__) . 'woocommerce/emails/customer-invoice.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    return $template;
}


add_filter( 'woocommerce_get_checkout_payment_url', 'btpg_override_checkout_url', 10, 2 );
function btpg_override_checkout_url( $url, $order ) {
    if ( ! is_a( $order, 'WC_Order' ) ) return $url;

    if ( $order->get_payment_method() === 'bluetape' ) {
        $custom_url = get_post_meta( $order->get_id(), '_bluetape_link_order_field', true );
        if ( $custom_url && $custom_url !== '#' ) {
            return esc_url( $custom_url );
        }
    }

    return $url;
}
