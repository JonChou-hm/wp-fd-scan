<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Stripe Payment Helper for Subscription Products (No SDK)
 *
 * @package TS_Subscription
 */

class Rorder_Stripe_Payment_Helper {

    /**
     * Automatically charge the saved card for a given order.
     *
     * @param int $order_id The order ID.
     * @return bool|WP_Error True if the charge was successful, WP_Error otherwise.
     */
    public function rorder_ts_stripe_auto_charge_saved_card($order_id) {
        global $wpdb;

        $order = wc_get_order($order_id);

        $options = get_option('woocommerce_stripe_settings');
        $stripeKey = 'yes' === $options['testmode'] ? $options['test_secret_key'] : $options['secret_key'];

        $user_id = $order->get_user_id(); 

        $stripe_meta_key = $wpdb->prefix . '_stripe_customer_id';

        $stripe_customer_id = get_user_meta($user_id, $stripe_meta_key, true);

        if (!$order) {
            return new WP_Error('invalid_order', esc_html__('Invalid order ID', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        if ($order->has_status('on-hold') && $order->get_meta('_rorder_lite_stripe_processing') && !$order->get_meta('_rorder_lite_stripe_unknown')) {
            return true; // a debit is processing (SEPA): never a second charge; the webhook or status check settles it
        }

        // An earlier request of this attempt got no answer: send exactly that request again (same key, same card,
        // amount and customer, saved before it was sent), whatever changed since, so Stripe returns its result.
        if ($order->get_meta('_rorder_lite_stripe_unknown')) {
            $saved = json_decode((string) $order->get_meta('_rorder_lite_stripe_request'), true);
            $mode = 'yes' === $options['testmode'] ? 'test' : 'live';
            if (!is_array($saved) || empty($saved['key']) || empty($saved['body']) || !isset($saved['mode']) || $saved['mode'] !== $mode) {
                return new WP_Error('unknown_unreplayable', esc_html__('The unanswered Stripe request cannot be sent again unchanged; the payment needs a review.', 'reordere-lite-subcriptions-for-woocommerce'));
            }
            return $this->rorder_lite_send_charge($order, $stripeKey, (string) $saved['key'], (array) $saved['body']);
        }

        // Get the customer's payment tokens (SEPA mandates are saved under stripe_sepa_debit, stripe_ideal, ...: includes/features/free-parity-2).
        $tokens = array();
        foreach (array_unique((array) apply_filters('rorder_lite_stripe_token_gateways', array('stripe'), $order)) as $token_gateway) {
            $tokens = array_merge($tokens, array_values(WC_Payment_Tokens::get_customer_tokens($order->get_user_id(), $token_gateway)));
        }

        if (empty($tokens)) {
            return new WP_Error('no_token', esc_html__('No saved Stripe payment token found for this customer.', 'reordere-lite-subcriptions-for-woocommerce'));
        }

        // Charge the payment method the customer authorised for this subscription (saved on the signup order
        // by the Stripe gateway), never just "the first saved card".
        $subscription_id = 0;
        foreach ($order->get_items() as $item) {
            if ($subscription_id = (int) $item->get_meta('_subscription_id')) {
                break;
            }
        }
        $original_order_ids = $subscription_id ? (string) $wpdb->get_var($wpdb->prepare("SELECT order_id FROM {$wpdb->prefix}subscription_details WHERE id = %d", $subscription_id)) : '';
        $original_order = $original_order_ids ? wc_get_order((int) strtok($original_order_ids, ',')) : null;
        $authorised = $original_order ? (string) $original_order->get_meta('_stripe_source_id') : '';
        // A card the customer chose later for this subscription (My Account > Change card) replaces it.
        $authorised = (string) apply_filters('rorder_lite_stripe_authorised_method', $authorised, $subscription_id, $order);
        $stripe_payment_method_id = '';
        foreach ($tokens as $candidate) {
            if ($authorised && $candidate->get_token() === $authorised) {
                $stripe_payment_method_id = $authorised;
                break;
            }
        }
        if (!$stripe_payment_method_id && !$authorised) {
            // Older subscriptions without a recorded method: use the customer's default saved card only.
            foreach ($tokens as $candidate) {
                if ($candidate->is_default() && 'stripe' === $candidate->get_gateway_id()) {
                    $stripe_payment_method_id = $candidate->get_token();
                    break;
                }
            }
        }
        if (!$stripe_payment_method_id) {
            return new WP_Error('no_authorised_method', esc_html__('The card used for this subscription is no longer saved; the customer must pay the renewal or update their card.', 'reordere-lite-subcriptions-for-woocommerce'));
        }

        // One key per payment attempt of this order: sending the same attempt again (after a timeout) gets Stripe's
        // first answer back instead of a second charge; a payment retry is a new attempt.
        $idempotency_key = 'rorder-renewal-' . $order->get_id() . '-' . (int) $order->get_meta('_rorder_lite_retries');
        $body = [
                // Smallest currency unit for the order's currency (zero-decimal currencies such as JPY are not x100).
                'amount'               => class_exists('WC_Stripe_Helper') ? WC_Stripe_Helper::get_stripe_amount($order->get_total(), $order->get_currency()) : (int) round($order->get_total() * 100),
                'currency'             => strtolower($order->get_currency()),
                'payment_method'       => $stripe_payment_method_id,
                'confirm'              => 'true',
                'off_session'          => 'true',
                'customer'             => $stripe_customer_id,
                'automatic_payment_methods[enabled]'         => 'true',
                'automatic_payment_methods[allow_redirects]' => 'never',
                'metadata[order_id]'   => $order->get_id(),
        ];
        // Payment-method specific fields (SEPA Direct Debit: payment_method_types and mandate), saved with the request below.
        $body = (array) apply_filters('rorder_lite_stripe_renewal_intent_body', $body, $order);
        // Saved before sending, so an unanswered request can be replayed unchanged (no secret is stored).
        $order->delete_meta_data('_rorder_lite_stripe_processing'); // a new attempt retires an earlier (failed) debit's marker
        $order->update_meta_data('_rorder_lite_stripe_request', wp_json_encode(array('key' => $idempotency_key, 'body' => $body, 'mode' => 'yes' === $options['testmode'] ? 'test' : 'live')));
        $order->save_meta_data();
        return $this->rorder_lite_send_charge($order, $stripeKey, $idempotency_key, $body);
    }

    /**
     * Send a renewal charge (create and confirm a PaymentIntent off-session) and record the result on the order.
     *
     * @return bool|WP_Error
     */
    private function rorder_lite_send_charge($order, $stripeKey, $idempotency_key, array $body) {
        $response = wp_remote_post('https://api.stripe.com/v1/payment_intents', [
            'method'    => 'POST',
            'timeout'   => 45, // an off-session card charge can take longer than the 5 second default
            'headers'   => [
                'Authorization'   => 'Bearer ' . $stripeKey,
                'Content-Type'    => 'application/x-www-form-urlencoded',
                'Stripe-Version'  => '2024-09-30.acacia',
                'Idempotency-Key' => $idempotency_key,
            ],
            'body'      => $body,
        ]);

        // Handle the API response
        // No answer, or a Stripe server error: Stripe may have charged. The order is put on hold (not payable, so the
        // customer cannot pay it a second time) and the same attempt is sent again with the same key to learn the
        // outcome. The first unanswered time is kept: replays never extend the 24-hour life of the key.
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 500) {
            $why = is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code($response);
            if (!$order->get_meta('_rorder_lite_stripe_unknown')) {
                $order->update_meta_data('_rorder_lite_stripe_unknown', time());
                $order->save_meta_data();
            }
            $order->update_status('on-hold', esc_html__('Stripe did not confirm the automatic charge, so its result is checked before anything else happens: ', 'reordere-lite-subcriptions-for-woocommerce') . sanitize_text_field($why));
            do_action('rorder_lite_stripe_charge_unknown', $order);
            return new WP_Error('http_error', $why);
        }

        $response_body = json_decode(wp_remote_retrieve_body($response), true);
        if ($order->get_meta('_rorder_lite_stripe_unknown')) {
            // Only a PaymentIntent or a card decline settles an unanswered request; anything else (for example an
            // idempotency error) leaves the order on hold, not payable, until it is settled or reviewed.
            $settled = is_array($response_body) && (!empty($response_body['id']) || (isset($response_body['error']['type']) && 'card_error' === $response_body['error']['type']));
            if (!$settled) {
                $why = is_array($response_body) && isset($response_body['error']['message']) ? (string) $response_body['error']['message'] : 'unreadable answer';
                $order->add_order_note(esc_html__('Stripe has not confirmed the earlier charge yet: ', 'reordere-lite-subcriptions-for-woocommerce') . sanitize_text_field($why));
                do_action('rorder_lite_stripe_charge_unknown', $order);
                return new WP_Error('http_error', $why);
            }
            $order->delete_meta_data('_rorder_lite_stripe_unknown');
            $order->save_meta_data();
        }

        if (isset($response_body['error'])) {
            $order->update_status('failed', esc_html__('Automatic charge failed: ', 'reordere-lite-subcriptions-for-woocommerce') . $response_body['error']['message']);
            return new WP_Error('stripe_error', $response_body['error']['message']);
        }

        if (!empty($response_body['id'])) {
            // Same meta key the WooCommerce Stripe gateway uses to find the order from its webhooks.
            $order->update_meta_data('_stripe_intent_id', sanitize_text_field($response_body['id']));
            $order->save();
        }

        if ($response_body['status'] === 'succeeded') {
            // Mark the order as complete
            $order->payment_complete();
            $order->add_order_note(esc_html__('Automatic charge via saved card was successful.', 'reordere-lite-subcriptions-for-woocommerce'));
            $order->set_transaction_id(sanitize_text_field($response_body['id']));
            $order->update_meta_data('_stripe_source_id', sanitize_text_field($response_body['payment_method']));
            $order->update_meta_data('_stripe_charge_captured', 'yes');
            $order->update_meta_data('_stripe_currency', sanitize_text_field($response_body['currency']));
            $order->update_meta_data('_stripe_customer_id', sanitize_text_field($response_body['customer']));
            $order->save();
            return true;
        } elseif ($response_body['status'] === 'processing') {
            // Delayed methods (for example SEPA debit): wait for Stripe instead of failing and charging again.
            // The charge id lets WooCommerce Stripe's charge.succeeded / charge.failed webhooks find the order.
            if (!empty($response_body['latest_charge']) && is_string($response_body['latest_charge'])) {
                $order->set_transaction_id(sanitize_text_field($response_body['latest_charge']));
            }
            $order->update_meta_data('_rorder_lite_stripe_processing', sanitize_text_field($response_body['id']));
            $order->save();
            $order->update_status('on-hold', esc_html__('Stripe payment processing: ', 'reordere-lite-subcriptions-for-woocommerce') . sanitize_text_field($response_body['id']));
            do_action('rorder_lite_stripe_payment_processing', $order, $response_body);
            return true;
        } else {
            $order->update_status('failed', esc_html__('Automatic charge failed: Unknown error.', 'reordere-lite-subcriptions-for-woocommerce'));
            return new WP_Error('unknown_error', esc_html__('Unknown error occurred.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
    }
}

// Initialize the Stripe payment helper.
$stripe_payment_helper = new Rorder_Stripe_Payment_Helper();

