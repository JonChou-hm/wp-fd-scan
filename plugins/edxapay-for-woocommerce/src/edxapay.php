<?php
/*
 * edxaPay Payment Gateway Classs
 */

class edxapay extends WC_Payment_Gateway
{

    function __construct() {

        $this->id = "edxaPay";
        $this->method_title = __("edxaPay", 'edxaPay');
        $this->method_description = __("Receive payments via edxaPay payment gateway.", 'edxaPay');
        $this->title = __("edxaPay", 'edxaPay');
        $this->has_fields = true;
        $this->init_form_fields();
        $this->init_settings();

        foreach ($this->settings as $setting_key => $value) {
            $this->$setting_key = $value;
        }

        if ($this->display_logo =='mini'){
            $this->icon = plugins_url('assets/mini.png', __FILE__);
        } elseif ($this->display_logo =='wide') {
            $this->icon = plugins_url('assets/wide.png', __FILE__);
        } else {
            $this->icon = plugins_url('assets/tall.png', __FILE__);
        }

        if (is_admin()) {
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, array(
                $this,
                'process_admin_options'
            ));
        }
    }

    # Build the administration fields for this specific Gateway
    public function init_form_fields()

    {

        $this->form_fields = array(
            'enabled'        => array(
                'title'   => __('Enable / Disable', 'edxaPay'),
                'label'   => __('Enable edxaPay payment gateway', 'edxaPay'),
                'type'    => 'checkbox',
                'default' => 'no',
            ),

            'title'          => array(
                'title'    => __('Title', 'edxaPay'),
                'type'     => 'text',
                'default'  => __('edxaPay', 'edxaPay'),
            ),

            'description'    => array(
                'title'    => __('Description', 'edxaPay'),
                'type'     => 'textarea',
                'default'  => __('Pay securely with edxaPay.', 'edxaPay'),
                'css'      => 'max-width:350px;',
            ),

            'display_logo' => array(
                'title' => __('Checkout Logo','edxaPay'),
                'default' => 'wide',
                'class' => 'wc-enhanced-select',
                'type' => 'select',
                'desc_tip' => false,
                'options' => array(
                    'mini' => 'Mini',
                    'wide' => 'Wide',
                    'tall' => 'Tall'),
            ),
            'merchant_code'      => array(
                'title'    => __('Merchant Code', 'edxaPay'),
                'type'     => 'text',
                'desc_tip' => __('Required', 'edxaPay'),
                'description' => __('Merchant code is available on your edxaPay settings dashboard.', 'edxaPay'),
            ),

            'secret_key'      => array(
                'title'    => __('Verification Key', 'edxaPay'),
                'type'     => 'text',
                'desc_tip' => __('Required', 'edxaPay'),
                'description' => __('Verification key is available on your edxaPay settings dashboard.', 'edxaPay'),
            ),

        );
    }

    # Submit payment
    public function process_payment($order_id)	{

        # Get this order's information so that we know who to charge and how much
        $customer_order = wc_get_order($order_id);

        # Prepare the data to send to edxaPay

        $description = "Payment for Order No " .  $order_id;
        $order_id = $customer_order->get_id();
        $amount   = $customer_order->get_total();
        $name     = $customer_order->get_billing_first_name() . ' ' . $customer_order->get_billing_last_name();
        $email    = $customer_order->get_billing_email();
        $phone    = $customer_order->get_billing_phone();
        $secretkey = $this->secret_key;
        $merchantcode = $this->merchant_code;
        $scode = md5($amount.$merchantcode.$order_id.$secretkey);
        $url = 'https://payment.brisktrex.com';
        $returnURL = wc_get_endpoint_url( 'order-received', '', wc_get_checkout_url() );
        $callbackURL = add_query_arg(array('wc-api' => 'edxapay'), home_url('/'));

        if($name == NULL || $phone == NULL || $email == NULL){
            wc_add_notice( 'Error! Please complete your details (Name, phone, and e-mail are compulsory).', 'error' );
            return;
        }

        return array(
            'result'   => 'success',
            'redirect' => $url.'?billing_name='.$name."&billing_email=".$email."&billing_mobile=".$phone
                ."&billing_info=".$description."&order_no=".$order_id."&amount=".$amount."&merchant_code=".$merchantcode."&scode=".$scode."&return_url=".$returnURL."&callback_url=".$callbackURL
        );
    }


    # Check return or callback response
    public function check_edxapay_response() {

        if (isset($_REQUEST['status']) && isset($_REQUEST['order_no']) && isset($_REQUEST['status_msg']) && isset($_REQUEST['transaction_id'])) {

            global $woocommerce;

            $is_callback = isset($_POST['order_id']) ? true : false;
            $order = wc_get_order($_REQUEST['order_no']);
            $order_id =  $order->get_id();

            if ($order && $order_id != 0) {

                if ($_REQUEST['status'] == 1 || $_REQUEST['status'] == '1') {

                    if (strtolower($order->get_status()) == 'cancelled' || strtolower($order->get_status()) == 'pending' || strtolower($order->get_status()) == 'processing') {
                        # only update if order is pending
                        if (strtolower($order->get_status()) == 'pending') {
                            $order->add_order_note('Payment is successfully via edxaPay<br>
								Tx. ID: '. esc_html($_REQUEST['transaction_id']).'
                                <br>Order ID: '. $order_id);
                            $order->payment_complete();
                        }

                        if ($is_callback) {
                            echo 'OK';
                        } else {
                            wp_redirect($order->get_checkout_order_received_url());

                        }
                        exit();
                    }

                } elseif ($_REQUEST['status'] == 2 || $_REQUEST['status'] == '2') {

                    if (strtolower($order->get_status()) == 'cancelled' || strtolower($order->get_status()) == 'pending' || strtolower($order->get_status()) == 'processing') {
                        # only update if order is pending
                        if (strtolower($order->get_status()) == 'cancelled' || strtolower($order->get_status()) == 'pending') {
                            $order->add_order_note('Payment via edxaPay failed.<br>
								Tx. ID: '. esc_html($_REQUEST['transaction_id']).'
								<br>Order ID: '. $order_id .'
								<br>Reason: '. esc_html($_REQUEST['status_msg']));
                        }

                        if ($is_callback) {
                            echo 'OK';
                        } else {
                            wp_redirect(wc_get_checkout_url());
                            wc_add_notice('Payment was declined/rejected<br>Reason: Bank error or insuficient fund', 'error');
                        }
                        exit();
                    }
                } else {
                    if (strtolower($order->get_status()) == 'pending' || strtolower($order->get_status()) == 'processing') {
                        if ($is_callback) {
                            echo 'OK';
                        } else {
                            wp_redirect(wc_get_checkout_url());
                            wc_add_notice('Payment was declined<br>Reason: Payment is pending, please contact support to verify your payment status', 'error');

                        }
                        exit();
                    }
                }
            }

            if ($is_callback) {
                echo 'OK';
                exit();
            }
        }
    }


    # Validate fields, do nothing for the moment
    public function validate_fields()

    {
        return true;

    }

    # Check if we are forcing SSL on checkout pages, Custom function not required by the Gateway for now
    public function do_ssl_check()
    {
        if ($this->enabled == "yes") {
            if (get_option('woocommerce_force_ssl_checkout') == "no") {
                echo "<div class=\"error\"><p>" . sprintf(__("<strong>%s</strong> is enabled and WooCommerce is not forcing the SSL certificate on your checkout page. Please ensure that you have a valid SSL certificate and that you are <a href=\"%s\">forcing the checkout pages to be secured.</a>"), $this->method_title, admin_url('admin.php?page=wc-settings&tab=checkout')) . "</p></div>";
            }

        }

    }


    /**

     * Check if this gateway is enabled and available in the user's country.
     * Note: Not used for the time being
     * @return bool
     */

    public function is_valid_for_use()
    {
        return in_array(get_woocommerce_currency(), array('MYR'));
    }


}
?>