<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Payment Controller for Subscription Products
 *
 * @package TS_Subscription
 */

class Rorder_Payments_Controller {

    /**
     * Charge customers based on the payment method.
     *
     * @param string $payment_method The payment method.
     * @param int $order_id The order ID.
     * @return bool True if the charge was successful, false otherwise.
     */
    public function rorder_ts_charge_customers($payment_method, $order_id) {
        // Never charge an order twice (repeated runs).
        $order = wc_get_order($order_id);
        if (!$order) {
            return false;
        }
        if ($order->is_paid()) {
            return true;
        }
        // Manual renewals (store setting or the customer turned automatic renewal off) return 'manual'.
        $payment_method = apply_filters('rorder_lite_renewal_payment_method', $payment_method, $order);
        if ($payment_method == "stripe") {
            $response = $this->rorder_ts_charge_stripe_subscription_amount($order_id);
        } else if ($payment_method == "razorpay") {
            $response = $this->rorder_ts_charge_razorpay_subscription_amount($order_id);
        } else if (in_array($payment_method, Rorder_Paypal_Payment_Helper::GATEWAYS, true)) {
            // WooCommerce PayPal Payments: the saved PayPal account or card, else a payment link (payments/woopayments/ts-integrate-paypal-payments.php).
            $response = $this->rorder_ts_charge_paypal_subscription_amount($order_id);
        } else {
            // No automatic renewal for this payment method (for example PayPal Standard or bank transfer):
            // leave the renewal order pending and email the customer a payment link.
            if ('manual' === $payment_method) {
                $order->add_order_note(esc_html__('Manual renewal: payment link emailed to the customer.', 'reordere-lite-subcriptions-for-woocommerce'));
            } else {
                /* translators: %s: payment method id */
                $order->add_order_note(sprintf(esc_html__('Automatic renewal is not available for payment method "%s". Payment link emailed to the customer.', 'reordere-lite-subcriptions-for-woocommerce'), esc_html($payment_method)));
            }
            WC()->mailer()->customer_invoice($order);
            $response = false;
        }

        return $response;
    }

    /**
     * Charge the subscription amount using Stripe.
     *
     * @param int $order_id The order ID.
     * @return bool True if the charge was successful, false otherwise.
     */
    public function rorder_ts_charge_stripe_subscription_amount($order_id) {
        $order = wc_get_order($order_id);
        $amount = $order->calculate_totals();

        if ($amount == 0) {
            // Nothing to charge: the renewal is paid.
            if (!$order->is_paid()) {
                $order->payment_complete();
            }
            $response = true;
        } else {
            $initaite_stripe = new Rorder_Stripe_Payment_Helper();
            $response = $initaite_stripe->rorder_ts_stripe_auto_charge_saved_card($order_id);
            // Nothing to charge automatically (no saved/authorised card): ask the customer to pay instead of
            // leaving a silent pending order. Declines are handled (order failed) by the helper itself.
            if (is_wp_error($response) && in_array($response->get_error_code(), array('no_token', 'no_authorised_method', 'invalid_token'), true)) {
                $order->add_order_note(esc_html__('Automatic Stripe renewal not possible: ', 'reordere-lite-subcriptions-for-woocommerce') . esc_html($response->get_error_message()) . ' ' . esc_html__('Payment link emailed to the customer.', 'reordere-lite-subcriptions-for-woocommerce'));
                WC()->mailer()->customer_invoice($order);
            }
        }

        return $response;
    }

    /**
     * Charge the subscription amount using PayPal.
     *
     * @param int $order_id The order ID.
     * @return bool True if the charge was successful, false otherwise.
     */
    public function rorder_ts_charge_paypal_subscription_amount($order_id) {
        $order = wc_get_order($order_id);
        $amount = $order->calculate_totals();

        if ($amount == 0) {
            // Nothing to charge: the renewal is paid.
            if (!$order->is_paid()) {
                $order->payment_complete();
            }
            $response = true;
        } else {
            $initaite_paypal = new Rorder_Paypal_Payment_Helper();
            $response = $initaite_paypal->rorder_ts_paypal_auto_charge_saved_card($order_id);
        }

        return $response;
    }

    /**
     * Charge the subscription amount using Razorpay.
     *
     * @param int $order_id The order ID.
     * @return bool True if the charge was successful, false otherwise.
     */
    public function rorder_ts_charge_razorpay_subscription_amount($order_id) {
        $order = wc_get_order($order_id);
        $amount = $order->calculate_totals();

        if ($amount == 0) {
            // Nothing to charge: the renewal is paid.
            if (!$order->is_paid()) {
                $order->payment_complete();
            }
            $response = true;
        } else {
            // Check if this subscription is managed by Razorpay native subscriptions
            // The renewal order's items carry the subscription id (subscription_details.order_id holds the original order).
            $subscription_id = 0;
            foreach ($order->get_items() as $item) {
                if ($subscription_id = (int) $item->get_meta('_subscription_id')) {
                    break;
                }
            }
            $razorpay_subscription_id = $subscription_id ? reordere_get_subscription_meta($subscription_id, 'razorpay_subscription_id') : '';
            
            if (!empty($razorpay_subscription_id)) {
                // This subscription is managed by Razorpay's native subscription system
                // Razorpay will automatically charge and send webhook
                // We just need to wait for the webhook
                rorder_lite_log(sprintf(
                    'Razorpay Payment Controller: Skipping manual charge for order %d - managed by Razorpay subscription %s',
                    $order_id,
                    $razorpay_subscription_id
                ));
                
                // Mark as pending - webhook will complete it
                $order->update_status('pending', 'Awaiting automatic payment from Razorpay subscription.');
                return true;
            }
            
            // Fallback to token-based charging (for subscriptions without Razorpay subscription)
            rorder_lite_log('Razorpay Payment Controller: Using token-based charging for order ' . $order_id);
            require_once plugin_dir_path(__FILE__) . 'razorpay/class-razorpay-payment-helper.php';
            $initiate_razorpay = new Razorpay_Payment_Helper();
            $response = $initiate_razorpay->razorpay_auto_charge_saved_card($order_id);
        }

        return $response;
    }
}

// Initialize the payment controller.
$payment_controller = new Rorder_Payments_Controller();
