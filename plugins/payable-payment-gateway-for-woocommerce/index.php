<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin Name: Payable IPG WooCommerce
 * Plugin URI: http://woocommerce.com/products/woocommerce-extension/
 * Description: Payable IPG allows you to accept payments on your WooCommerce store via Visa, MasterCard, AMEX, Diners Club and Discover.
 * Version: 1.3.1
 * Author: Payable (Pvt) Ltd.
 * Author URI: https://www.payable.lk
 * Developer: Amindu Weerawardhana
 * Text Domain: woocommerce-extension
 * Domain Path: /languages
 * WC HPOS compatible: true
 * Requires PHP: 8.0
 * Tested up to: 7.1.3
 * WC tested up to: 7.1.3
 *
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 */


 add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', 'payable_init', 0);
define('PAYABLE_IMG', WP_PLUGIN_URL . "/" . plugin_basename(dirname(__FILE__)) . '/assets/img/');

function payable_init()
{
    // Make sure WooCommerce is active
    if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) return;
    if (!class_exists('WC_Payment_Gateway')) return;

    add_action('woocommerce_checkout_process', 'payable_validations');

    /**
     * Checkout form validations 
     * */
    function validate_using_pattern($field_name, $pattern, $error_message)
    {
        $filtered_value = (string) filter_input(INPUT_POST, $field_name);

        if (strlen(trim((string) preg_replace($pattern, '', $filtered_value))) > 0) {
            wc_add_notice(__($error_message), 'error');
        }
    }

    function validate_using_max_length($field_name, $max_val, $error_message)
    {
        $filtered_value = (string) filter_input(INPUT_POST, $field_name);

        if (strlen($filtered_value) > $max_val) {
            wc_add_notice(__($error_message), 'error');
        }
    }

    function validate_using_min_length($field_name, $min_val, $error_message)
    {
        $filtered_value = (string) filter_input(INPUT_POST, $field_name);

        if (strlen($filtered_value) < $min_val) {
            wc_add_notice(__($error_message), 'error');
        }
    }

    function validate_billing_first_name()
    {
        validate_using_pattern('billing_first_name', '/^[a-zA-Z0-9\\. ]*$/', 'Invalid format for Billing Details - Contact First Name.');
        validate_using_max_length('billing_first_name', 50, 'Billing Details - Contact First Name length should be less than or equal to 50.');
    }

    function validate_billing_last_name()
    {
        validate_using_pattern('billing_last_name', '/^[a-zA-Z0-9\\. ]*$/', 'Invalid format for Billing Details - Contact Last Name.');
        validate_using_max_length('billing_last_name', 50, 'Billing Details - Contact Last Name length should be less than or equal to 50.');
    }

    function validate_billing_phone()
    {
        $billing_phone = filter_input(INPUT_POST, 'billing_phone');
        if ($billing_phone != "" || $billing_phone != NULL) {
            validate_using_pattern('billing_phone', '/^[0-9\\+ ]*$/', 'Please enter a valid Billing Details - Customer Phone number [Format : 07XXXXXXXX OR +XXxxxxxxxxx].');
            validate_using_max_length('billing_phone', 15, 'Customer Phone cannot be more than 15 characters.');
            validate_using_min_length('billing_phone', 10, 'Customer Phone cannot be less than 10 characters.');
        }
    }
    function validate_billing_address_1()
    {
        validate_using_pattern('billing_address_1', '/^[a-zA-Z0-9&\.\-_\/,() ]*$/', 'Invalid format for Billing Address - Address Line 1.');
        validate_using_max_length('billing_address_1', 100, 'Billing Address - Address Line 1 length should be less than or equal to 100 characters.');
    }

    function validate_billing_address_2()
    {
        validate_using_pattern('billing_address_2', '/^[a-zA-Z0-9&\.\-_\/,() ]*$/', 'Invalid format for Billing Address - Address Line 2.');
        validate_using_max_length('billing_address_2', 100, 'Billing Address - Address Line 2 length should be less than or equal to 100 characters.');
    }


    function validate_billing_city()
    {
        validate_using_pattern('billing_city', '/^[a-zA-Z0-9\. ]*$/', 'Invalid format for Billing Address - City.');
        validate_using_max_length('billing_city', 100, 'Billing Address - City length should be less than or equal to 100 characters.');
    }


    function validate_billing_postal_code()
    {
        validate_using_pattern('billing_postcode', '/^[a-zA-Z0-9\- ]*$/', 'Invalid format for Billing Address - Postal Code.');
        validate_using_max_length('billing_postcode', 10, 'Billing Address - Postal Code length should be less than or equal to 10 characters.');
    }

    function validate_billing_company()
    {
        validate_using_pattern('billing_company', '/^[a-zA-Z0-9&\.\-\/,() ]*$/', 'Invalid format for Billing Details - Company Name.');
        validate_using_max_length('billing_company', 100, 'Billing Details - Company length should be less than or equal to 100 characters.');
    }

    function validate_billing_state()
    {
        validate_using_pattern('billing_state', '/^[a-zA-Z0-9\.- ]*$/', 'Invalid format for Billing Details - State / Province.');
        validate_using_max_length('billing_state', 25, 'Billing Details - State / Province length should be less than or equal to 25 characters.');
    }


    function validate_shipping_first_name()
    {
        validate_using_pattern('shipping_first_name', '/^[a-zA-Z0-9\\. ]*$/', 'Invalid format for Shipping Details - Contact First Name.');
        validate_using_max_length('shipping_first_name', 50, 'Shipping Details - Contact First Name length should be less than or equal to 50.');
    }
    function validate_shipping_last_name()
    {
        validate_using_pattern('shipping_last_name', '/^[a-zA-Z0-9\\. ]*$/', 'Invalid format for Shipping Details - Contact Last Name.');
        validate_using_max_length('shipping_last_name', 50, 'Shipping Details - Contact Last Name length should be less than or equal to 50.');
    }
    function validate_shipping_phone()
    {
        $shipping_phone = filter_input(INPUT_POST, 'shipping_phone');
        if ($shipping_phone != "" || $shipping_phone != NULL) {
            validate_using_pattern('shipping_phone', '/^[0-9\\+ ]*$/', 'Please enter a valid Shipping Address - Customer Phone number [Format : 07XXXXXXXX OR +XXxxxxxxxxx].');
            validate_using_max_length('shipping_phone', 15, 'Shipping Address - Customer Phone cannot be more than 15 characters.');
            validate_using_min_length('shipping_phone', 10, 'Shipping Address - Customer Phone cannot be less than 10 characters.');
        }
    }
    function validate_shipping_address_1()
    {
        validate_using_pattern('shipping_address_1', '/^[a-zA-Z0-9&\.\-_\/,() ]*$/', 'Invalid format for Shipping Address - Address Line 1.');
        validate_using_max_length('shipping_address_1', 100, 'Shipping Address - Address Line 1 length should be less than or equal to 100 characters.');
    }

    function validate_shipping_address_2()
    {
        validate_using_pattern('shipping_address_2', '/^[a-zA-Z0-9&\.\-_\/,() ]*$/', 'Invalid format for Shipping Address - Address Line 2.');
        validate_using_max_length('shipping_address_2', 100, 'Shipping Address - Address Line 2 length should be less than or equal to 100 characters.');
    }


    function validate_shipping_city()
    {
        validate_using_pattern('shipping_city', '/^[a-zA-Z0-9\. ]*$/', 'Invalid format for Shipping Address - City.');
        validate_using_max_length('shipping_city', 100, 'Shipping Address - City length should be less than or equal to 100 characters.');
    }


    function validate_shipping_postal_code()
    {
        validate_using_pattern('shipping_postcode', '/^[a-zA-Z0-9\- ]*$/', 'Invalid format for Shipping Address - Postal Code.');
        validate_using_max_length('shipping_postcode', 10, 'Shipping Address - Postal Code length should be less than or equal to 10 characters.');
    }

    function validate_shipping_company()
    {
        validate_using_pattern('shipping_company', '/^[a-zA-Z0-9&\.\-\/,() ]*$/', 'Invalid format for Shipping Details - Company Name.');
        validate_using_max_length('shipping_company', 100, 'Shipping Details - Company length should be less than or equal to 100 characters.');
    }

    function validate_shipping_state()
    {
        validate_using_pattern('shipping_state', '/^[a-zA-Z0-9\.- ]*$/', 'Invalid format for Shipping Details - State / Province.');
        validate_using_max_length('shipping_state', 25, 'Shipping Details - State / Province length should be less than or equal to 25 characters.');
    }
    function payable_validations()
    {
        validate_billing_last_name();
        validate_billing_first_name();
        validate_billing_phone();
        validate_billing_address_1();
        validate_billing_address_2();
        validate_billing_city();
        validate_billing_postal_code();
        validate_billing_company();
        validate_billing_state();
        $shipping_checkbox = filter_input(INPUT_POST, 'ship_to_different_address');
        if ($shipping_checkbox == 1) {
            validate_shipping_first_name();
            validate_shipping_last_name();
            validate_shipping_phone();
            validate_shipping_address_1();
            validate_shipping_address_2();
            validate_shipping_city();
            validate_shipping_postal_code();
            validate_shipping_company();
            validate_shipping_state();
        }
    }





    class Payable_WC extends WC_Payment_Gateway
    {
        public $merchant_key;
        public $merchant_token;
        public $merchant_logo;
        public $redirect_page;
        public $testmode;
        public $server_api;
        public $title;
        public $description;
        public function __construct()
        {
            $this->id                 = 'payable';
            $this->method_title       = 'Payable';
            $this->method_description = 'WooCommerce Payment Plugin of Payable Payment Gateway.';
            $this->icon               = WP_PLUGIN_URL . "/" . plugin_basename(dirname(__FILE__)) . '/assets/img/icon-128x128.png';
            
            $this->has_fields         = false;
            
            $this->init_form_fields();
            $this->init_settings();
            

            $this->title       = $this->settings['title'];
            $this->description = $this->settings['description'];

            $envVal="pro";
            $paybalePaymentUrl="ipgpayment.payable.lk";

            $this->server_api = "https://".$paybalePaymentUrl.'/ipg/'.$envVal;
            
            $this->testmode = 'yes' === $this->settings['test_mode'];
            if ($this->settings['test_mode'] == 'yes') {
                $this->title       = $this->settings['title'] . '';
                $this->description = $this->settings['description'] . '<br/>(Sandbox mode is active. The payment will not be charged.)<br/>';
                  $envVal="sandbox";
                $this->server_api = "https://".$envVal."".$paybalePaymentUrl.'/ipg/'.$envVal;  
            }

            

            $this->merchant_key = $this->testmode? $this->settings['test_merchant_key']: $this->settings['merchant_key'];
            $this->merchant_token = $this->testmode? $this->settings['test_merchant_token']: $this->settings['merchant_token'];
            $this->merchant_logo = $this->settings['merchant_logo'];
            // $this->redirect_page = $this->settings['redirect_page'];

            // redirect URL
            $this->redirect_page = "";
            $redirectPage = $this->settings['redirect_page']; // $this->get_option('redirect_page');
            if ($redirectPage != '' || $redirectPage != 0) {
                $this->redirect_page = get_permalink($redirectPage);
            } else {
                $this->redirect_page = get_site_url();
            }


            add_action('init', array(&$this, 'check_payable_response'));
            add_action('woocommerce_api_' . strtolower(get_class($this)), array($this, 'check_payable_response'));
            // add_action('woocommerce_thankyou', 'check_payable_response', 10);

            if (version_compare(WOOCOMMERCE_VERSION, '2.0.0', '>=')) {
                add_action('woocommerce_update_options_payment_gateways_' . $this->id, array(&$this, 'process_admin_options'));
            } else {
                add_action('woocommerce_update_options_payment_gateways', array(&$this, 'process_admin_options'));
            }

            add_action('woocommerce_receipt_' . $this->id, array(&$this, 'receipt_page'));
        }

        public function get_icon()
        {
            $icon_url = WP_PLUGIN_URL . "/" . plugin_basename(dirname(__FILE__)) . '/assets/img/logo.png';
            $icon     = '<img src="' . esc_url(WC_HTTPS::force_https_url($icon_url)) . '" alt="' . esc_attr($this->get_title()) . '" />';

            return apply_filters('woocommerce_gateway_icon', $icon, $this->id);
        }

        /**
         * Admin page options
         */
        function init_form_fields()
        {
            error_log("Payable_WC init_form_fields");

            $this->form_fields = array(
                'enabled' => array(
                    'title' => __('Enable/Disable', 'woo_payable'),
                    'type' => 'checkbox',
                    'label' => __('Enable Payable', 'woo_payable'),
                    'default' => 'yes',
                    'description' => 'Show in the Payment List as a payment option'
                ),
                'title' => array(
                    'title' => __('Title', 'woo_payable'),
                    'type' => 'text',
                    'default' => __('Pay via Payable', 'woo_payable'),
                    'description' => __('This controls the title which the user sees during checkout.', 'woo_payable'),
                    'desc_tip' => true
                ),
                'description' => array(
                    'title' => __('Description:', 'woo_payable'),
                    'type' => 'textarea',
                    'default' => __('Pay by Visa, MasterCard, AMEX, Diners Club and Discover via Payable.', 'woo_payable'),
                    'description' => __('This controls the description which the user sees during checkout.', 'woo_payable'),
                    'desc_tip' => true
                ),
                'test_merchant_key' => array(
                    'title' => __('Sandbox Merchant Key', 'woo_payable'),
                    'type' => 'text',
                    'description' => __('Your Payable Sandbox Merchant Key'),
                    'desc_tip' => true
                ),
                'test_merchant_token' => array(
                    'title' => __('Sandbox Merchant Token', 'woo_payable'),
                    'type' => 'text',
                    'description' => __('Your Payable Sandbox Merchant Token'),
                    'desc_tip' => true
                ),
                'merchant_key' => array(
                    'title' => __('Merchant Key', 'woo_payable'),
                    'type' => 'text',
                    'description' => __('Your Payable Merchant Key'),
                    'desc_tip' => true
                ),
                'merchant_token' => array(
                    'title' => __('Merchant Token', 'woo_payable'),
                    'type' => 'text',
                    'description' => __('Your Payable Merchant Token'),
                    'desc_tip' => true
                ),
                'merchant_logo' => array(
                    'title' => __('Merchant Logo URL', 'woo_payable'),
                    'type' => 'text',
                    'description' => __('Your Payable Merchant Logo URL'),
                    'desc_tip' => true
                ),
                'test_mode' => array(
                    'title' => __('Sandbox Mode', 'woo_payable'),
                    'type' => 'checkbox',
                    'label' => __('Enable Sandbox Mode', 'woo_payable'),
                    'default' => 'yes',
                    'description' => __('Payable sandbox can be used to test payments', 'woo_payable'),
                    'desc_tip' => true
                ),
                'redirect_page' => array(
                    'title' => __('Return Page'),
                    'type' => 'select',
                    'options' => $this->get_wordpress_page_list('Select Page'),
                    'description' => __('Page to redirect the customer after payment', 'woo_payable'),
                    'desc_tip' => true
                )
            );
        }

        /**
         * Get Page list from WordPress
         **/
        function get_wordpress_page_list($title = false, $indent = true)
        {
            error_log("Payable_WC get_wordpress_page_list");
            $wp_pages  = get_pages('sort_column=menu_order');
            $page_list = array();
            if ($title)
                $page_list[] = $title;
            foreach ($wp_pages as $page) {
                $prefix = '';
                // show indented child pages?
                if ($indent) {
                    $has_parent = $page->post_parent;
                    while ($has_parent) {
                        $prefix .= ' - ';
                        $next_page  = get_post($has_parent);
                        $has_parent = $next_page->post_parent;
                    }
                }
                // add to page list array array
                $page_list[$page->ID] = $prefix . $page->post_title;
            }
            return $page_list;
        }

        function get_logo_url()
        {
            return esc_url(wp_get_attachment_image_src(get_theme_mod('custom_logo'), 'full')[0]);
        }

        function get_receipt_page_url($order)
        {
            if (version_compare(WOOCOMMERCE_VERSION, '2.1.0', '>=')) {
                return $order->get_checkout_payment_url(true);
            } else {
                return get_permalink(get_option('woocommerce_pay_page_id'));
            }
        }

        /**
         * Output settings in the correct format.
         */
        public function admin_options()
        {
            error_log("Payable_WC admin_options");
            // Same heading style as the standard WooCommerce gateway settings pages (with a back link to Payments).
            echo '<h2>' . esc_html__('Payable', 'woo_payable');
            if (function_exists('wc_back_link')) {
                wc_back_link(__('Return to payments', 'woocommerce'), admin_url('admin.php?page=wc-settings&tab=checkout'));
            }
            echo '</h2>';
            echo '<p>' . __('WooCommerce Payment Plugin of Payable Payment Gateway.') . '</p>';
            // Show which mode is active (display only; read from the saved settings).
            if ('yes' === $this->get_option('test_mode')) {
                echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__('Sandbox mode is active.', 'woo_payable') . '</strong> '
                    . esc_html__('Payments are not charged. Untick "Sandbox Mode" below to accept live payments.', 'woo_payable') . '</p></div>';
            } else {
                echo '<div class="notice notice-success inline"><p><strong>' . esc_html__('Live mode is active.', 'woo_payable') . '</strong> '
                    . esc_html__('Customers will be charged real payments.', 'woo_payable') . '</p></div>';
            }
            echo '<table class="form-table">';
            $this->generate_settings_html();
            echo '</table>';
        }

        /**
         *  There are no payment fields, but we want to show the description if set.
         **/
        function payment_fields()
        {
            error_log("Payable_WC payment_fields");
            if ($this->description) {
                echo wpautop(wptexturize($this->description));
            }
        }

        /**
         * Handle payment and process the order.
         * Also tells WC where to redirect the user, and this is done with a returned array.
         * Redirect to Payable
         **/
        function process_payment($order_id)
        {
            error_log("Payable_WC process_payment");
            global $woocommerce;
            $order = new WC_Order($order_id);
            //$orderDetails = $order->get_data();
            // $redirect_url = $order->get_checkout_order_received_url();

            $redirect_url = $order->get_checkout_order_received_url();
            //$redirect_url = $this->redirect_page;

            // $notify_url = add_query_arg('wc-api', get_class($this), $redirect_url);
            $notify_url = add_query_arg(array('wc-api' => get_class($this), 'order_id' => $order->get_id()), $redirect_url);
           // $payment_page = get_post_meta($order->get_id(), 'payable_payment_page', true);

           

            // Redirect URL : For WooCoomerce 2.0
            if (version_compare(WOOCOMMERCE_VERSION, '2.0.0', '>=')) {
                $returnUrl = add_query_arg(array('order-id' => $order_id, 'wc-api' => strtolower(get_class($this))), $redirect_url);
              
            }
            

            
            $merchantKey = $this->merchant_key; 
            $merchantToken =  $this->merchant_token; 
            $merchantLogo = $this->merchant_logo;
            $invoiceId = (string) $order_id; 
            $amount = $order->get_total();
            $currencyCode = get_woocommerce_currency();
            $mToken = strtoupper(hash('sha512', $merchantToken));
            $val = $merchantKey . '|' .  $invoiceId . '|' .  $amount . '|' .  $currencyCode . '|' . $mToken;
            $checkValue = strtoupper(hash('sha512', $val));

            $payable_args = array(

                'invoiceId' => $invoiceId,
                'merchantKey' =>  $this->merchant_key,
                'paymentType' => 1, 
                'integrationType' => 'woocommerce',
                'integrationVersion' => '1.3.1',

                
                'refererUrl' =>  get_site_url(),
                'webhookUrl' => $notify_url,
                // 'logoUrl' => $this->get_logo_url(),
                'logoUrl' => $merchantLogo,
                'returnUrl' => $this->redirect_page,                
                'statusReturnUrl' => $this->server_api."/status-view",

                'checkValue' => $checkValue,
                'amount' => $amount,
                'currencyCode' => $currencyCode,
                'orderDescription' => 'Order - ' . $order->get_item_count() . ' items',

                'customerFirstName' => $order->get_billing_first_name(),
                'customerLastName' => $order->get_billing_last_name(),
                'customerEmail' => $order->get_billing_email(),
                'customerMobilePhone' => $order->get_billing_phone(),

                'billingAddressStreet' => $order->get_billing_address_1(),
                'billingAddressStreet2' => $order->get_billing_address_2(),
                'billingAddressCity' => $order->get_billing_city(),
                'billingAddressCountry' => $order->get_billing_country(),
                'billingAddressPostcodeZip' => (
                    ( '' !== $order->get_billing_postcode() ) ? $order->get_billing_postcode() : '0000'
                ),
                'billingAddressStateProvince' => $order->get_billing_state(),
                'billingCompanyName' => $order->get_billing_company(),

                'shippingContactFirstName' => $order->get_shipping_first_name() ?? "",
                'shippingContactLastName' => $order->get_shipping_last_name() ?? "",
                // 'shippingContactEmail' => $order->get_shipping_email() ?? "",//( ( $order->get_shipping_email() !== null ) ? $order->get_shipping_email() : '' ),
                'shippingContactMobilePhone' => $order->get_shipping_phone() ?? "",
                'shippingAddressStreet' => $order->get_shipping_address_1() ?? "",
                'shippingAddressStreet2' => $order->get_shipping_address_2() ?? "",
                'shippingAddressCity' => $order->get_shipping_city() ?? "",
                'shippingAddressCountry' => $order->get_shipping_country() ?? "",
                'shippingAddressPostcodeZip' => $order->get_shipping_postcode() ?? "",
                'shippingCompanyName' => $order->get_shipping_company(),
                'shippingAddressStateProvince' => $order->get_shipping_state() ?? "",
            );

            

            $post_headers = array(
                'Content-Type' => 'application/json'
            );

            $post_args = array(
                'method' => 'POST',
                'headers' => $post_headers,
                'timeout' => 45,
                'body' => json_encode($payable_args),
            );

            $response = wp_remote_post($this->server_api, $post_args);
            

            if (!is_wp_error($response)) {

                $response_body = json_decode($response['body'], true);
                if (!is_array($response_body)) {
                    $response_body = array();
                }

                if (!empty($response_body['status']) && $response_body['status'] == 400 && !empty($response_body['errors'])) {
                    // Validation errors here                                       
                    foreach ($response_body['errors'] as $key => $value) {
                        if (isset($value[0])) {
                            wc_add_notice(($value[0]), 'error');
                        }
                    }
                } else if (!empty($response_body['error']) || empty($response_body['paymentPage'])) {
                    // wc_add_notice('Error: ' . ($response_body['error'] ?? "Something went wrong, please try again"), 'error');
                    wc_add_notice('Error: Something went wrong, Please contact your merchant.');
                } else if (!empty($response_body['error']['err-message']) || empty($response_body['paymentPage'])) {
                    // wc_add_notice('Error: ' . ($response_body['error']['err-message'] ?? "Something went wrong, please try again"), 'error');
                    wc_add_notice('Error: Something went wrong, Please contact your merchant.');
                } else if (!$this->is_payable_url($response_body['paymentPage'])) {
                    // Only send the customer to a Payable payment page.
                    wc_add_notice('Error: Something went wrong, Please contact your merchant.', 'error');
                } else {
                    $payment_page_url = esc_url($response_body['paymentPage']);
                    $order->add_order_note('Payable payment page: <a target="_blank" href="' . $payment_page_url . '">Payment Link</a>');
                   // update_post_meta($order->get_id(), 'payable_payment_page', $response_body['paymentPage']);

                    return array(
                        'result' => 'success',
                        'redirect' => $response_body['paymentPage']
                    );
                }
            } else {
                wc_add_notice('Something went wrong, Please contact your merchant.', 'error');
            }
        }

        /**
         * True for an http(s) URL on payable.lk or one of its subdomains.
         **/
        function is_payable_url($url)
        {
            if (!is_string($url) || !wp_http_validate_url($url)) {
                return false;
            }
            $host = wp_parse_url($url, PHP_URL_HOST);
            return $host && preg_match('/(^|\.)payable\.lk$/i', $host);
        }

        /**
         * Show receipt details
         **/
        function receipt_page($order_id)
        {
            error_log("Payable_WC receipt_page");
            $order = new WC_Order($order_id);
            //$payment_page = get_post_meta($order->get_id(), 'payable_payment_page', true);
            $payment_page = $order->get_meta('payable_payment_page');

            if (!empty($payment_page) && wp_http_validate_url($payment_page)) {
                $host = wp_parse_url($payment_page, PHP_URL_HOST);
                if ($host && preg_match('/(^|\.)payable\.lk$/i', $host)) {
                    wp_redirect($payment_page);
                    exit;
                }
            }

            wp_safe_redirect($this->get_return_url($order));
            exit;
        }

        function verify_cb($details)
        {
            $received = $details['checkValue'] ?? '';
            if (!is_string($received) || $received === '') {
                return false;
            }
            if (empty($this->merchant_key) || empty($this->merchant_token)) {
                return false;
            }
            $mToken = strtoupper(hash('sha512', $this->merchant_token));
            $val = implode('|', [
                $this->merchant_key,
                $details['payableOrderId'] ?? '',
                $details['payableTransactionId'] ?? '',
                $details['payableAmount'] ?? '',
                $details['payableCurrency'] ?? '',
                $details['invoiceNo'] ?? '',
                (string) ($details['statusCode'] ?? ''),
                $mToken,
            ]);
            $expected = strtoupper(hash('sha512', $val));
            return hash_equals($expected, $received);
        }

        /**
         * Signed amount and currency must match the WooCommerce order.
         **/
        function payment_matches_order($details, $order)
        {
            $amount = $details['payableAmount'] ?? '';
            $currency = $details['payableCurrency'] ?? '';
            if (!is_numeric($amount) || !is_string($currency)) {
                return false;
            }
            return abs((float) $amount - (float) $order->get_total()) < 0.01
                && 0 === strcasecmp($currency, $order->get_currency());
        }

        /**
         * Keep only a masked card number (e.g. 512345xxxxxx0008). A full number is reduced to its last 4 digits.
         **/
        function mask_card_number($cardNumber)
        {
            $cardNumber = sanitize_text_field((string) $cardNumber);
            $digits = preg_replace('/\D/', '', $cardNumber);
            if (strlen($digits) >= 13) {
                return str_repeat('x', strlen($digits) - 4) . substr($digits, -4);
            }
            return $cardNumber;
        }

        /**
         * Check for valid gateway server callback
         **/

        function check_payable_response()
        {
            error_log("Payable_WC check_payable_response");
            global $woocommerce;
            
            $paymentDetails=[];
            $statusIndicator="";
            $uid="";
            $order_id="";
            $error = "Something went wrong. Please contact for inquiries.";

            if (isset($_SERVER['REQUEST_METHOD']) &&  'POST'=== $_SERVER['REQUEST_METHOD']) { // nortification callback
                // The webhook is delivered to the wc-api endpoint only; do not process request bodies on every 'init'.
                if ('init' === current_action()) {
                    return;
                }
                $rawData = file_get_contents('php://input');
                $paymentDetails = json_decode($rawData, true);
                if (!is_array($paymentDetails)) {
                    $paymentDetails = [];
                }
            }
            if (isset($_SERVER['REQUEST_METHOD']) && 'GET' == $_SERVER['REQUEST_METHOD']) {
                if (isset($_REQUEST['uid']) && isset($_REQUEST['statusIndicator'])) {
                    $statusIndicator        = filter_input(INPUT_GET, 'statusIndicator');
                    $uid        = filter_input(INPUT_GET, 'uid');
                }
                if (isset($_REQUEST['order-id'])){
                    $order_id        = filter_input(INPUT_GET, 'order-id');
                }
            }

            // Not a PAYable callback / return request: nothing to do.
            $isReturnRequest = isset($_SERVER['REQUEST_METHOD']) && 'GET' == $_SERVER['REQUEST_METHOD']
                && isset($_REQUEST['uid']) && isset($_REQUEST['statusIndicator']);
            if (empty($paymentDetails) && !$isReturnRequest) {
                return;
            }

            // Never process a callback when no merchant credentials are configured
            // (a signature over empty secrets can be computed by anyone).
            if (empty($this->merchant_key) || empty($this->merchant_token)) {
                wp_send_json(array('status' => 403, 'woocommerceStatus' => 'Gateway is not configured.'), 403);
                exit;
            }

            if (empty($paymentDetails)) {
                // call custom check()
                try {
                    // $order = wc_get_order($order_id);
                    $order = new WC_Order($order_id);
                    $orderDetails = $order->get_data();

                    if ($order && 'completed' !== $orderDetails['status'] ) {
                        $payable_args = array(
                            'uid' => $uid,
                            'statusIndicator' => $statusIndicator
                        );

                        $post_headers = array(
                            'Content-Type' => 'application/json'
                        );

                        $post_args = array(
                            'method' => 'POST',
                            'headers' => $post_headers,
                            'timeout' => 45,
                            'body' => json_encode($payable_args),
                        );
                        $paymentResponse = wp_remote_post($this->server_api . '/check-status', $post_args); 
                        if (!is_wp_error($paymentResponse)) {
                            $paymentData = json_decode($paymentResponse['body'], true);
                            if (is_array($paymentData) && 200 == ($paymentData['status'] ?? null) && !empty($paymentData['data']) && is_array($paymentData['data'])) {
                                $paymentDetails = $paymentData['data'];
                            } else {
                                // Payable API status code error
                            }
                        } else {
                            // Payable API error
                        }
                    }
                } catch (Exception $e) {
                    //wc_add_notice('Error: ' . $error, 'error');                        
                }
            }  
                              
            if (!empty($paymentDetails)) {
                if (!$this->verify_cb($paymentDetails)) {
                    wp_send_json(array('status' => 403, 'woocommerceStatus' => 'Invalid checkValue.'), 403);
                    exit;
                }

                $invoiceNo = $paymentDetails['invoiceNo'] ?? '';
                $statusCode = $paymentDetails['statusMessage']?? "";                                                                   
                $payment_id = $paymentDetails['payableOrderId'] ?? '';                                   
                $txnId = $paymentDetails['payableTransactionId'] ?? '';
                $paymentScheme = $paymentDetails['paymentScheme'] ?? '';

                // statusMessage is not covered by the signature, statusCode (SUCCESS = 1) is: never treat a callback as paid unless both agree.
                if ("SUCCESS" == $statusCode && '1' !== (string) ($paymentDetails['statusCode'] ?? '')) {
                    wp_send_json(array('status' => 403, 'woocommerceStatus' => 'Invalid status.'), 403);
                    exit;
                }
                $cardNumber = $paymentDetails['cardNumber'] ?? '';

                // The order is always the one named by the signed invoiceNo, never the unsigned URL value.
                $order_id = $invoiceNo;

                if($order_id!=null && $order_id!=""){
                    try {
                        // $order = wc_get_order($order_id);
                        $order = new WC_Order($order_id);
                        $orderDetails = $order->get_data();
                        //$orderId = $order->get_id();

                        // Paid or refunded orders are never changed by a callback. Cancelled orders still update (a late payment after WooCommerce auto-cancels an unpaid order).
                        if ($order && $order->get_id() && !in_array($orderDetails['status'], array('completed', 'processing', 'refunded'), true)) {
                            // update order data
                            $order->update_meta_data('payable_order_id', sanitize_text_field($payment_id));
                            $order->update_meta_data('payable_transaction_id', sanitize_text_field($txnId));
                            $order->update_meta_data('statusMessage', sanitize_text_field($statusCode));

                            $order->update_meta_data('paymentScheme', sanitize_text_field($paymentScheme));
                            $order->update_meta_data('cardNumber', $this->mask_card_number($cardNumber));
                            $order->save();

                            if ("SUCCESS" == $statusCode && !$this->payment_matches_order($paymentDetails, $order)) {
                                // Signed amount/currency does not match the order: do not mark it paid.
                                $order->add_order_note('Payable payment amount/currency does not match the order total. Order kept on hold for review. <br/>Payment ID: ' . esc_html($payment_id));
                                $order->update_status('on-hold');

                            } elseif ("SUCCESS" == $statusCode) {
                                $order->add_order_note('Payable payment successful. <br/>Payment ID: ' . esc_html($payment_id));
                                $order->payment_complete();
                                $woocommerce->cart->empty_cart();

                            } elseif("FAILURE" == $statusCode){
                                $order->add_order_note('Payable payment unsuccessful. <br/>Payment ID: ' . esc_html($payment_id));
                                $order->update_status('failed');

                            } elseif("ONHOLD" ==$statusCode){
                                $order->add_order_note('Payable payment status is pending. <br/>Payment ID: ' . esc_html($payment_id));
                                $order->update_status( 'on-hold' );
                                $woocommerce->cart->empty_cart(); 

                            } else {
                                $order->add_order_note('FAILURE transaction ERROR. Status Code: ' . esc_html($statusCode) . '.<br/>Payment ID: ' . esc_html($payment_id));
                            }

                            $data_to_return = array(
                                'status' => 200,
                                'woocommerceStatus' => 'Payment status updated.',
                            );
                            wp_send_json($data_to_return); 

                        } else {
                            $data_to_return = array(
                                'status' => 200,
                                'woocommerceStatus' => 'Payment data recieved.',
                            ); 
                            wp_send_json($data_to_return);
                        }
                    } catch (Exception $e) {
                        // wc_add_notice('Error: ' . $error, 'error');                        
                    } 
                }                   
            }
        }





        /**
         * NOT hooked anywhere (legacy, unused) and has no checkValue verification.
         * Do not hook or call it without adding the same checks as check_payable_response().
         **/
        function check_payable_response_returnStausCheck()
        {
            error_log("Payable_WC check_payable_response_returnStausCheck");
            //error_log(print_r($_REQUEST, true));
            global $woocommerce;

            $error = "Something went wrong. Please contact for inquiries.";
            
           if (isset($_SERVER['REQUEST_METHOD']) &&  'POST'=== $_SERVER['REQUEST_METHOD']) { // nortification callback
                $rawData = file_get_contents('php://input');
                $paymentDetails = json_decode($rawData, true);
                
                if (isset($_REQUEST['uid']) && isset($_REQUEST['statusIndicator'])) {
                    $status_indicator        = filter_input(INPUT_GET, 'statusIndicator');
                    $uid        = filter_input(INPUT_GET, 'uid');
                }               
                
                if (!empty($paymentDetails)) {

                    $this->update_order_status($paymentDetails,null, $uid, $status_indicator);
                    $data_to_return = array(
                        'status' => 200,
                        'woocommerceStatus' => 'Payment status updated',
                    ); 
                    wp_send_json($data_to_return);                 
                }
                
            } 
             // return url access
           if (isset($_SERVER['REQUEST_METHOD']) && 'GET' == $_SERVER['REQUEST_METHOD']) {
                if (isset($_REQUEST['order-id']) && isset($_REQUEST['uid']) && isset($_REQUEST['statusIndicator'])) {
                    $order_id        = filter_input(INPUT_GET, 'order-id');
                    $status_indicator        = filter_input(INPUT_GET, 'statusIndicator');
                    $uid        = filter_input(INPUT_GET, 'uid');

                   
                    try {
                        // $order = wc_get_order($order_id);
                        $order = new WC_Order($order_id);
                        $orderDetails = $order->get_data();

                       // var_dump($order->get_status()); die();
                        if ($order && 'completed' !== $orderDetails['status'] ) {
                            $payable_args = array(
                                'uid' => $uid,
                                'statusIndicator' => $status_indicator
                            );

                            $post_headers = array(
                                'Content-Type' => 'application/json'
                            );

                            $post_args = array(
                                'method' => 'POST',
                                'headers' => $post_headers,
                                'timeout' => 45,
                                'body' => json_encode($payable_args),
                            );
                            $paymentResponse = wp_remote_post($this->server_api . '/check-status', $post_args);

                            if (!is_wp_error($paymentResponse)) {
                                $paymentData = json_decode($paymentResponse['body'], true);
                                if (200 == $paymentData['status'] && $paymentData['data']) {
                                    $paymentDetails = $paymentData['data'];                                     
                                    $this->update_order_status($paymentDetails, $order_id, $uid, $status_indicator);
                                    wp_redirect($this->server_api . '/status-view?uid=' . $uid . '&statusIndicator=' . $status_indicator);
                                    
                                } else {
                                    if ($paymentData['error']) {
                                        $order->add_order_note('Payable payment error: ' . esc_html($error));
                                        $error = sanitize_text_field($paymentData['error']);
                                        wc_add_notice('Error: ' . esc_html($error), 'error');
                                    }
                                }
                            } else {
                                // payable API error
                                $order->add_order_note('Payable payment error: ' . esc_html($error));
                                wc_add_notice('Error: ' . $error, 'error');
                                
                            }
                        }
                    } catch (Exception $e) {
                        wc_add_notice('Error: ' . $error, 'error');
                        
                    }
                } else {
                    // Invalid GET
                    wc_add_notice('Error: ' . $error, 'error');
                   
                }
            } 
            
            wc_add_notice('Error: ' . $error, 'error');
           //return wp_redirect($this->redirect_page);
        }
   



        /**
         * Only used by the unhooked check_payable_response_returnStausCheck(); no checkValue verification here.
         **/
        function update_order_status($paymentDetails,$order_id,  $uid=null, $status_indicator=null){
            error_log("Payable_WC update_order_status");
            global $woocommerce;            
             
            $invoiceNo= $paymentDetails['invoiceNo'] ?? '';
            $statusCode = $paymentDetails['statusMessage']?? "";                                                                   
            $payment_id= $paymentDetails['payableOrderId'] ?? '';                                   
            $txnId= $paymentDetails['payableTransactionId'] ?? '';
            $paymentScheme= $paymentDetails['paymentScheme'] ?? '';
            $cardNumber= $paymentDetails['cardNumber'] ?? '';
            
            if($order_id==null){
                $order_id=$invoiceNo;
            }
            if($order_id!=null && $order_id!=""){           

               // $order = wc_get_order($order_id);
                $order = new WC_Order($order_id);
                $orderDetails = $order->get_data();
                $orderId=$order->get_id();
                // var_dump($order->get_status());
                //die(); 
                
                if ($order && 'completed' !== $orderDetails['status']   && 'processing' !== $orderDetails['status'] ) {

                    // update order data
                    $order->update_meta_data('payable_order_id', sanitize_text_field($payment_id));
                    $order->update_meta_data('payable_transaction_id', sanitize_text_field($txnId));
                    $order->update_meta_data('statusMessage', sanitize_text_field($statusCode));

                    $order->update_meta_data('paymentScheme', sanitize_text_field($paymentScheme));
                    $order->update_meta_data('cardNumber', $this->mask_card_number($cardNumber));
                    $order->save();                                   
                    
                    if ("SUCCESS" == $statusCode) { 
                        // success
                    
                        $order->add_order_note('Payable payment successful. <br/>Payment ID: ' . esc_html($payment_id));                
                        // if($uid!=null && $status_indicator!=null){
                        //     $status_page = $this->server_api . '/status-view?uid=' . $uid . '&statusIndicator=' . $status_indicator;
                        //     update_post_meta($order->get_id(), 'payable_payment_received', $status_page);
                        // }

                        $order->payment_complete();
                        $woocommerce->cart->empty_cart();

                    
                    } elseif("FAILURE" == $statusCode){
                        // failed
                        $order->add_order_note('Payable payment unsuccessful. <br/>Payment ID: ' . esc_html($payment_id));
                        $order->update_status( 'failed' );                                      
                    }
                    elseif("ONHOLD" ==$statusCode){
                        // on hold
                        $order->add_order_note('Payable payment status is pending. <br/>Payment ID: ' . esc_html($payment_id));
                        $order->update_status( 'on-hold' );
                        $woocommerce->cart->empty_cart();                                      
                    } else {
                        // Order Updated : Failed
                        // Need to check the Refund case
                        $order->add_order_note('FAILURE transaction ERROR. Status Code: ' . esc_html($statusCode) . '.<br/>Payment ID: ' . esc_html($payment_id));
                    }
                } else {    
                    // If the nortific url get late to recive               
                   // $updated_value = get_post_meta($orderId, 'payable_order_id', true);                      
                    $updated_value = $order->get_meta('payable_order_id');

                    if($updated_value=="" && "SUCCESS" == $statusCode){
                       // update order data
                       $order->update_meta_data('payable_order_id', sanitize_text_field($payment_id));
                       $order->update_meta_data('payable_transaction_id', sanitize_text_field($txnId));
                       $order->update_meta_data('statusMessage', sanitize_text_field($statusCode));

                       $order->update_meta_data('paymentScheme', sanitize_text_field($paymentScheme));
                       $order->update_meta_data('cardNumber', $this->mask_card_number($cardNumber));
                       $order->save();                       
                    }
                }
            }
        }

    } //End Class



    /**
     * Add the Payable to WooCommerce
     **/
    function woocommerce_add_gateway_payable_gateway($methods)
    {
        $methods[] = 'PAYable_WC';
        return $methods;
    }

    add_filter('woocommerce_payment_gateways', 'woocommerce_add_gateway_payable_gateway');
} // End function payable_init()



/**
 * 'Settings' link on plugin page
 **/
function payable_add_action_plugin($actions, $plugin_file)
{
    static $plugin;
    if (!isset($plugin))
        $plugin = plugin_basename(__FILE__);
    if ($plugin == $plugin_file) {
        $settings = array(
            'settings' => '<a href="admin.php?page=wc-settings&tab=checkout&section=payable">' . __('Settings') . '</a>'
        );
        $actions  = array_merge($settings, $actions);
    }
    return $actions;
}

add_filter('plugin_action_links', 'payable_add_action_plugin', 10, 5);
