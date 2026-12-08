<?php
/**
 * Mozzeno Payment Gateway
 * 
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Gateway extends WC_Payment_Gateway {
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->id = 'mozzeno';
        $this->icon = MOZZENO_PLUGIN_URL . 'assets/logo_blue.svg';
        $this->has_fields = true;
        $this->method_title = __('mozzeno', 'mozzeno-installment-payment');
        $this->method_description = __('Offer your customers flexible payment options with mozzeno split payment solution.', 'mozzeno-installment-payment');

        $this->init_form_fields();
        $this->init_settings();

        $this->title = __('Split your payment with mozzeno', 'mozzeno-installment-payment');
        $this->description = '';

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_mozzeno_return', array($this, 'handle_return'));

        add_filter('woocommerce_gateway_title', array($this, 'filter_gateway_title_for_context'), 10, 2);
        add_filter('woocommerce_rest_prepare_shop_order_object', array($this, 'rest_order_payment_method_title'), 10, 3);
    }
    
    /**
     * Payment fields - display widget in payment method area
     * This is called when the payment method is selected
     */
    public function payment_fields() {
        // Check if widget should be displayed
        if (get_option('mozzeno_show_payment_info', '1') !== '1') {
            return;
        }
        
        // Check if cart is available
        if (!WC()->cart) {
            return;
        }
        
        $total = (float) WC()->cart->get_total('edit');
        
        // Check if amount is eligible
        if (!Mozzeno_Helper::is_amount_eligible($total)) {
            return;
        }
        
        // Render payment info section
        echo '<div class="mozzeno-payment-info">';
        
        // Widget
        echo '<div class="mozzeno-widget-simulation">';
        // Widget markup is generated internally and contains required inline script tags.
        echo $this->render_payment_widget($total); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo '</div>';
        
        // Information texts
        echo '<p class="mozzeno-verify-text">';
        echo '<span class="mozzeno-verify-icon">ℹ</span>';
        echo esc_html__('You will be redirected to mozzeno to complete your credit application in just a few minutes.', 'mozzeno-installment-payment');
        echo '</p>';
        
        echo '<p class="mozzeno-verify-text mozzeno-warning-text">';
        echo esc_html__('Borrowing money also costs money', 'mozzeno-installment-payment');
        echo '</p>';
        
        echo '</div>';
    }
    
    /**
     * Render payment widget for checkout
     *
     * @param float $amount
     * @return string
     */
    private function render_payment_widget($amount) {
        $widget_id = 'mozzeno-payment-' . uniqid();
        $script_id = 'lw-js-payment-checkout';
        $branch_id = Mozzeno_Helper::get_branch_id();
        $test_mode = Mozzeno_Helper::is_test_mode() ? 1 : 0;
        $amount_euros = Mozzeno_Helper::format_amount($amount);
        $language = Mozzeno_Helper::get_language();
        
        $params = wp_json_encode(array(
            'test'       => $test_mode,
            'branchId'   => $branch_id,
            'widgetMode' => 1,
            'amount'     => $amount_euros,
            'language'   => $language,
        ));

        ob_start();
        ?>
        <div class="mozzeno-payment-widget"
             id="<?php echo esc_attr($widget_id); ?>"
             data-mozzeno-amount="<?php echo esc_attr($amount_euros); ?>"
             data-mozzeno-params="<?php echo esc_attr($params); ?>"
             data-mozzeno-script-id="<?php echo esc_attr($script_id); ?>">
            <div class="lw-modal"></div>
            <div class="lw-wrapper" data-id="<?php echo esc_attr($script_id); ?>"></div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Minimal gateway fields; full settings live under Mozzeno in wp-admin.
     */
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title' => __('Enable/Disable', 'mozzeno-installment-payment'),
                'type' => 'checkbox',
                'label' => __('Enable mozzeno Payment', 'mozzeno-installment-payment'),
                'default' => 'yes'
            ),
        );
    }

    /**
     * All registered WooCommerce order status slugs (short form) and labels (mozzeno admin + helpers).
     *
     * @return array<string, string>
     */
    public static function get_order_status_choices_for_settings(): array {
        if (!function_exists('wc_get_order_statuses')) {
            return array('processing' => esc_html__('Processing', 'mozzeno-installment-payment'));
        }

        $choices = array();
        foreach (wc_get_order_statuses() as $status_key => $label) {
            $slug = (is_string($status_key) && strpos($status_key, 'wc-') === 0)
                ? substr($status_key, 3)
                : $status_key;
            $choices[$slug] = $label;
        }

        return $choices;
    }

    /**
     * Normalized shipment-notification order statuses (mozzeno admin option + legacy gateway blob).
     *
     * @return array<int, string>
     */
    public static function get_shipment_notify_statuses(): array {
        $raw = get_option('mozzeno_shipment_notify_statuses', false);
        if ($raw === false) {
            $gw = get_option('woocommerce_mozzeno_settings', array());
            $raw = (is_array($gw) && isset($gw['mozzeno_shipment_notify_statuses']))
                ? $gw['mozzeno_shipment_notify_statuses']
                : array();
        }

        if (!is_array($raw)) {
            $statuses = array_filter(array_map('trim', explode(',', (string) $raw)));
        } else {
            $statuses = array_map('sanitize_text_field', $raw);
            $statuses = array_values(array_filter($statuses));
        }

        return !empty($statuses) ? $statuses : array('processing');
    }
    
    /**
     * Check if gateway is available
     *
     * @return bool
     */
    public function is_available() {
        if (!Mozzeno_Helper::is_enabled()) {
            return false;
        }
        
        if (empty(Mozzeno_Helper::get_branch_id())) {
            return false;
        }
        
        // Check cart eligibility
        if (WC()->cart) {
            $total = (float) WC()->cart->get_total('edit');
            
            if (!Mozzeno_Helper::is_amount_eligible($total)) {
                return false;
            }
            
            if (!Mozzeno_Helper::is_country_eligible()) {
                return false;
            }
            
            if (!Mozzeno_Helper::is_cart_eligible()) {
                return false;
            }
        }
        
        return parent::is_available();
    }
    
    /**
     * Process payment
     *
     * @param int $order_id
     * @return array
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            Mozzeno_Logger::error('Payment processing failed: Order not found', array('order_id' => $order_id));
            wc_add_notice(__('Order not found.', 'mozzeno-installment-payment'), 'error');
            return array('result' => 'fail');
        }
        
        // Check eligibility one more time
        $total = $order->get_total();
        if (!Mozzeno_Helper::is_amount_eligible($total)) {
            Mozzeno_Logger::warning('Payment rejected: Amount not eligible', array(
                'order_id' => $order_id,
                'amount' => $total,
                'min' => Mozzeno_Helper::get_min_amount(),
                'max' => Mozzeno_Helper::get_max_amount()
            ));
            wc_add_notice(__('Order amount is not eligible for mozzeno financing.', 'mozzeno-installment-payment'), 'error');
            return array('result' => 'fail');
        }
        
        Mozzeno_Logger::info('Payment initiated', array('order_id' => $order_id, 'amount' => $total));
        
        // Set order status to mozzeno pending (application initiated)
        $order->update_status('mozzeno-pending');
        Mozzeno_Helper::add_structured_mozzeno_order_note(
            $order,
            'checkout.initiated',
            'mozzeno-pending',
            __('Source', 'mozzeno-installment-payment')
        );
        
        // Reserve stock if stock manager is available
        if (class_exists('Mozzeno_Stock_Manager')) {
            $stock_manager = new Mozzeno_Stock_Manager();
            $result = $stock_manager->reserve_order_stock($order);
            if ($result) {
                Mozzeno_Logger::info('Stock reserved', array('order_id' => $order_id));
            } else {
                Mozzeno_Logger::warning('Stock reservation failed', array('order_id' => $order_id));
            }
        }
        
        // Save transaction data
        $this->save_transaction_data($order);
        
        // Reduce stock levels
        wc_reduce_stock_levels($order_id);
        
        // Empty cart
        WC()->cart->empty_cart();
        
        // Return redirect to payment page
        return array(
            'result' => 'success',
            'redirect' => add_query_arg('order_id', $order_id, WC()->api_request_url('mozzeno_payment'))
        );
    }
    
    /**
     * Save transaction data
     *
     * @param WC_Order $order
     */
    private function save_transaction_data($order) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'mozzeno_transaction';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table_name,
            array(
                'id_cart' => $order->get_id(),
                'id_order' => $order->get_id(),
                'id_customer' => $order->get_customer_id(),
                'mozzeno_reference' => $order->get_order_number(),
                'status' => 'pending',
                'amount' => $order->get_total(),
                'currency_code' => $order->get_currency(),
                'created_at' => current_time('mysql'),
            ),
            array('%d', '%d', '%d', '%s', '%s', '%f', '%s', '%s')
        );
    }
    
    /**
     * Handle return from Mozzeno
     */
    public function handle_return() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Payment return URL params from Mozzeno, not a form submission.
        $order_id       = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $status         = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
        $transaction_id = isset($_GET['transaction_id']) ? sanitize_text_field(wp_unslash($_GET['transaction_id'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        
        if (!$order_id) {
            wc_add_notice(__('Invalid order.', 'mozzeno-installment-payment'), 'error');
            wp_safe_redirect(wc_get_checkout_url());
            return;
        }
        
        $order = wc_get_order($order_id);
        
        if (!$order) {
            wc_add_notice(__('Order not found.', 'mozzeno-installment-payment'), 'error');
            wp_safe_redirect(wc_get_checkout_url());
            return;
        }
        
        // Process based on status
        switch ($status) {
            case 'success':
                $this->process_successful_return($order, $transaction_id);
                break;
                
            case 'error':
                $this->process_failed_return($order);
                break;
                
            case 'cancel':
                $this->process_cancelled_return($order);
                break;
                
            default:
                wc_add_notice(__('Unknown payment status.', 'mozzeno-installment-payment'), 'error');
                wp_safe_redirect(wc_get_checkout_url());
                return;
        }
    }
    
    /**
     * Process successful return
     *
     * @param WC_Order $order
     * @param string $transaction_id
     */
    private function process_successful_return($order, $transaction_id) {
        // Update order status to application started
        $order->update_status('mozzeno-started');
        Mozzeno_Helper::add_structured_mozzeno_order_note(
            $order,
            'return.success',
            'mozzeno-started',
            __('Source', 'mozzeno-installment-payment')
        );
        
        // Update transaction
        $this->update_transaction_status($order->get_id(), $transaction_id, 'application_started');
        
        // Redirect to thank you page
        wp_safe_redirect($this->get_return_url($order));
        return;
    }
    
    /**
     * Process failed return
     *
     * @param WC_Order $order
     */
    private function process_failed_return($order) {
        // Update order status to declined
        $order->update_status('mozzeno-declined');
        Mozzeno_Helper::add_structured_mozzeno_order_note(
            $order,
            'return.error',
            'mozzeno-declined',
            __('Source', 'mozzeno-installment-payment')
        );
        
        // Release stock
        if (class_exists('Mozzeno_Stock_Manager')) {
            $stock_manager = new Mozzeno_Stock_Manager();
            $stock_manager->release_order_stock($order, 'payment_error');
        }
        
        // Update transaction
        $this->update_transaction_status($order->get_id(), '', 'error');
        
        wc_add_notice(__('Payment was declined by mozzeno. Please try another payment method.', 'mozzeno-installment-payment'), 'error');
        wp_safe_redirect(wc_get_checkout_url());
        return;
    }
    
    /**
     * Process cancelled return
     *
     * @param WC_Order $order
     */
    private function process_cancelled_return($order) {
        // Update order status to cancelled
        $order->update_status('mozzeno-cancelled');
        Mozzeno_Helper::add_structured_mozzeno_order_note(
            $order,
            'return.cancel',
            'mozzeno-cancelled',
            __('Source', 'mozzeno-installment-payment')
        );
        
        // Release stock
        if (class_exists('Mozzeno_Stock_Manager')) {
            $stock_manager = new Mozzeno_Stock_Manager();
            $stock_manager->release_order_stock($order, 'payment_cancelled');
        }
        
        // Update transaction
        $this->update_transaction_status($order->get_id(), '', 'cancelled');
        
        wc_add_notice(__('Payment was cancelled. You can choose another payment method.', 'mozzeno-installment-payment'), 'notice');
        wp_safe_redirect(wc_get_checkout_url());
        return;
    }
    
    /**
     * Shorter admin label on order edit screens only (heading + payment method select).
     * Checkout and all other admin pages keep the gateway marketing title from $this->title.
     *
     * @param string $title        Sanitized gateway title.
     * @param string $gateway_id   Gateway id.
     * @return string
     */
    public function filter_gateway_title_for_context($title, $gateway_id) {
        if ($gateway_id !== $this->id || !is_admin()) {
            return $title;
        }

        if (!function_exists('get_current_screen')) {
            return $title;
        }

        $screen = get_current_screen();
        if (!$screen || empty($screen->id)) {
            return $title;
        }

        // Classic order editor and HPOS order editor — not Payments settings or other screens.
        $order_edit_screens = array(
            'shop_order',
            'woocommerce_page_wc-orders',
        );
        if (function_exists('wc_get_page_screen_id')) {
            $hpos_screen = wc_get_page_screen_id('shop-order');
            if ($hpos_screen && !in_array($hpos_screen, $order_edit_screens, true)) {
                $order_edit_screens[] = $hpos_screen;
            }
        }

        if (!in_array($screen->id, $order_edit_screens, true)) {
            return $title;
        }

        // Complements WooCommerce string "Payment via %s" (e.g. FR "Paiement par %s").
        return __('Installment payment with mozzeno', 'mozzeno-installment-payment');
    }

    /**
     * HPOS / REST: show the same admin-facing label (usually without the "Payment via" prefix in the UI).
     *
     * @param WP_REST_Response $response
     * @param WC_Order         $order
     * @param WP_REST_Request  $request
     * @return WP_REST_Response
     */
    public function rest_order_payment_method_title($response, $order, $request) {
        if (!is_a($order, 'WC_Order', true) || $order->get_payment_method() !== $this->id) {
            return $response;
        }

        $data = $response->get_data();
        if (isset($data['payment_method_title'])) {
            $data['payment_method_title'] = __('Installment payment with mozzeno', 'mozzeno-installment-payment');
            $response->set_data($data);
        }

        return $response;
    }

    /**
     * Update transaction status
     *
     * @param int $order_id
     * @param string $transaction_id
     * @param string $status
     */
    private function update_transaction_status($order_id, $transaction_id, $status) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'mozzeno_transaction';
        
        $update_data = array(
            'status' => $status,
            'updated_at' => current_time('mysql'),
        );
        
        if (!empty($transaction_id)) {
            $update_data['mozzeno_transaction_id'] = $transaction_id;
        }
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table_name,
            $update_data,
            array('id_order' => $order_id),
            array('%s', '%s', '%s'),
            array('%d')
        );
    }
}
