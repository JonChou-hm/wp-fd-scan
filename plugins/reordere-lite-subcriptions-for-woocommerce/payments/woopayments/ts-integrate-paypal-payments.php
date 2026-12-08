<?php
/**
 * Automatic PayPal renewals with WooCommerce PayPal Payments (PPCP): charges the PayPal account, Venmo, Apple Pay
 * or card saved for the subscription off-session with PayPal Orders v2, and asks PPCP to save the PayPal account
 * when a subscription is bought ("Save PayPal and Venmo" on in PayPal Payments). Without a saved method the
 * customer is emailed a payment link, as before.
 *
 * Only PPCP's container services 'api.host' and 'api.bearer' are used. The PayPal order is created here so one
 * PayPal-Request-Id per renewal attempt can be stored and sent again. A lost or unclear answer is never treated
 * as a decline: the order goes on hold (not payable) and an Action Scheduler job settles it with the same request
 * id. Without PPCP nothing here runs.
 *
 * Ported from ReOrderRe Pro (payments/woopayments/rorder-integrate-paypal-payments.php).
 *
 * @package TS_Subscription
 */

if (!defined('ABSPATH')) {
    exit;
}

class Rorder_Paypal_Payment_Helper {

    const GATEWAYS = array('ppcp-gateway', 'ppcp-credit-card-gateway');

    /** PayPal currencies without decimals (same list as PPCP's MoneyFormatter). */
    const ZERO_DECIMAL_CURRENCIES = array('HUF', 'JPY', 'TWD');

    const RECONCILE_HOOK = 'rorder_lite_paypal_reconcile';

    const AS_GROUP = 'reordere-lite';

    /** PayPal keeps a PayPal-Request-Id, and replays its result, for 6 hours by default. */
    const REQUEST_ID_RETENTION = 21600;

    /** How long a pending capture is followed before the admin is asked to check it. */
    const PENDING_MAX_AGE = 604800;

    /** Attempt states in which PayPal may have charged: no new attempt, no manual payment. */
    const OPEN_ATTEMPTS = array('sent', 'unknown', 'pending', 'captured');

    /** A customer payment started less than this long ago (pay page, 3-D Secure) keeps automatic attempts away. */
    const CUSTOMER_PAYING_WINDOW = 3600;

    /*
     * One PayPal attempt per renewal order, in order meta:
     *   _rorder_paypal_request_id    PayPal-Request-Id, reused until the attempt is confirmed declined
     *   _rorder_paypal_request       the exact request (headers without Authorization, body), re-sent to reconcile
     *   _rorder_paypal_sent_at       first send of that request id (unix time)
     *   _rorder_paypal_attempt       sent | unknown | pending | captured (confirmed, not yet marked paid) |
     *                                completed | declined | unresolved
     *   _rorder_paypal_capture_id    PayPal capture id
     *   _rorder_paypal_pending_since start of a pending capture (unix time)
     * On the subscription's signup order: _rorder_ppcp_vault_id (vault id saved at checkout, or 'none').
     */

    /** Order id => capture id of PAYMENT.CAPTURE.DENIED webhooks in this request (see the hooks at the end of this file). */
    public static $denied = array();

    /**
     * Charge a renewal order with the PayPal account or card saved for the subscription.
     *
     * @param int $order_id The renewal order ID.
     * @return bool|WP_Error True when paid or still being settled by PayPal (on hold), false when a payment link
     *                       was emailed or the admin must check PayPal, WP_Error when PayPal declined (order failed).
     */
    public function rorder_ts_paypal_auto_charge_saved_card($order_id) {
        $order_id = (int) $order_id;
        $lock = 'rorder_paypal_' . $order_id;
        if (!rorder_db_lock($lock, 0)) {
            // Another request is charging, reconciling or paying this order (customer on the pay page) right now.
            return new WP_Error('paypal_busy', 'The order is being paid or settled by another request.');
        }
        try {
            return $this->charge($order_id);
        } finally {
            rorder_db_unlock($lock);
        }
    }

    private function charge($order_id) {
        $order = rorder_lite_fresh_order($order_id);
        if (!$order) {
            return new WP_Error('invalid_order', 'Invalid order ID');
        }
        if ($order->is_paid()) {
            return true;
        }
        $attempt = (string) $order->get_meta('_rorder_paypal_attempt');
        if (in_array($attempt, self::OPEN_ATTEMPTS, true)) {
            // An earlier attempt may have charged the customer: only the reconciliation job (same request id) decides.
            self::schedule($order_id, 60, false);
            return true;
        }
        if (in_array($attempt, array('unresolved', 'completed'), true)) {
            return false; // PayPal took or may have taken a payment: never charge this order again automatically
        }
        if (time() - (int) $order->get_meta('_rorder_lite_customer_paying') < self::CUSTOMER_PAYING_WINDOW) {
            // The customer started paying it (for example a card 3-D Secure check is open): the retry waits.
            return new WP_Error('paypal_busy', 'The customer is paying this order.');
        }

        $gateway = $order->get_payment_method();
        $container = self::ppcp_container();
        if (!$container) {
            return $this->send_pay_link($order, __('WooCommerce PayPal Payments is not active.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        if (!self::is_connected($container)) {
            // Not connected, PPCP hands out a dummy bearer token: do not call PayPal.
            return $this->send_pay_link($order, __('WooCommerce PayPal Payments is not connected to a PayPal account.', 'reordere-lite-subcriptions-for-woocommerce'));
        }

        list($token, $reason) = self::find_token($order, $gateway);
        if (!$token) {
            return $this->send_pay_link($order, $reason);
        }

        try {
            list($host, $access_token) = self::api($container);
            $prefix = $container->has('api.prefix') ? (string) $container->get('api.prefix') : '';
        } catch (\Throwable $e) {
            // Nothing was sent to PayPal, so this is a definite failure.
            $order->update_status('failed', __('Automatic PayPal renewal failed: could not authenticate with PayPal:', 'reordere-lite-subcriptions-for-woocommerce') . ' ' . sanitize_text_field($e->getMessage()));
            return new WP_Error('paypal_auth', $e->getMessage());
        }

        // A new request id only for the first attempt or after PayPal confirmed the previous one declined.
        $request = self::build_request(
            array(
                'id'           => $order->get_id(),
                'total'        => $order->get_total(),
                'currency'     => $order->get_currency(),
                'order_number' => $order->get_order_number(),
            ),
            $token->get_type(),
            $token->get_token(),
            $prefix,
            'rorder-' . $order->get_id() . '-' . wp_generate_uuid4()
        );
        if (!$request) {
            /* translators: %s: saved payment method type */
            return $this->send_pay_link($order, sprintf(__('Saved payment method type "%s" cannot be charged automatically.', 'reordere-lite-subcriptions-for-woocommerce'), $token->get_type()));
        }

        // Persist the attempt before sending, so a lost response is reconciled with the same request id. From here
        // the order cannot be paid by the customer until the attempt is settled (rorder_lite_ppcp_attempt_open).
        $order->add_payment_token($token);
        $order->update_meta_data('_rorder_paypal_request_id', $request['headers']['PayPal-Request-Id']);
        $order->update_meta_data('_rorder_paypal_request', wp_json_encode($request));
        $order->update_meta_data('_rorder_paypal_sent_at', time());
        $order->update_meta_data('_rorder_paypal_attempt', 'sent');
        $order->update_meta_data('_rorder_paypal_mode', self::mode($host)); // replays and lookups only in the same PayPal environment
        foreach (array('_rorder_paypal_capture_id', '_rorder_paypal_pending_since', '_rorder_paypal_admin_notified', '_rorder_paypal_order_id') as $key) {
            $order->delete_meta_data($key); // a previous, declined attempt's PayPal order no longer belongs to this renewal
        }
        $order->save();
        self::schedule($order_id, 900); // safety net if this request dies before the result is stored

        return self::send_and_apply($order_id, $host, $access_token, $request, false);
    }

    /**
     * Action Scheduler job: settle an attempt whose result is unknown (look up the PayPal order, or re-send the
     * identical request with the same PayPal-Request-Id so PayPal replays the original result), follow a pending
     * capture to its final status, or finish a confirmed capture that is not yet marked paid.
     *
     * @param int $order_id The renewal order ID.
     */
    public static function reconcile($order_id) {
        $order_id = (int) $order_id;
        $lock = 'rorder_paypal_' . $order_id;
        if (!rorder_db_lock($lock, 0)) {
            self::schedule($order_id, 300);
            return;
        }
        try {
            self::reconcile_locked($order_id);
        } finally {
            rorder_db_unlock($lock);
        }
    }

    private static function reconcile_locked($order_id) {
        $order = rorder_lite_fresh_order($order_id);
        if (!$order) {
            return;
        }
        $attempt = (string) $order->get_meta('_rorder_paypal_attempt');
        if ($order->is_paid()) {
            // For example PPCP's PAYMENT.CAPTURE.COMPLETED webhook was first.
            if (in_array($attempt, self::OPEN_ATTEMPTS, true)) {
                $order->update_meta_data('_rorder_paypal_attempt', 'completed');
                $order->save();
            }
            self::unschedule($order_id);
            return;
        }

        if ('captured' === $attempt) {
            // PayPal confirmed the capture but the order is not paid yet: finish it, never charge again.
            if (!self::finish_captured($order_id, (string) $order->get_meta('_rorder_paypal_capture_id'), false)) {
                self::schedule($order_id, HOUR_IN_SECONDS);
                /* translators: %s: PayPal capture id */
                self::notify_admin_once($order_id, sprintf(__('PayPal captured the renewal payment (capture %s) but the order could not be marked paid yet. It is retried every hour.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_meta('_rorder_paypal_capture_id')));
            }
            return;
        }

        $container = self::ppcp_container();
        try {
            if (!$container || !self::is_connected($container)) {
                throw new \RuntimeException('PayPal Payments unavailable');
            }
            list($host, $access_token) = self::api($container);
        } catch (\Throwable $e) {
            $host = '';
        }

        if (in_array($attempt, array('sent', 'unknown'), true)) {
            // This attempt's own PayPal order (PPCP's _ppcp_paypal_order_id can be a customer's pay-page order).
            $paypal_order_id = (string) $order->get_meta('_rorder_paypal_order_id');
            // Re-sending is only safe while PayPal keeps the request id (6 hours); a known PayPal order can be looked up longer.
            $age = time() - (int) $order->get_meta('_rorder_paypal_sent_at');
            if ((!$paypal_order_id && $age > self::REQUEST_ID_RETENTION) || $age > self::PENDING_MAX_AGE) {
                self::unresolved($order, $paypal_order_id
                    ? __('PayPal did not confirm the result of the automatic renewal charge within 7 days.', 'reordere-lite-subcriptions-for-woocommerce')
                    : __('PayPal did not confirm the result of the automatic renewal charge within 6 hours.', 'reordere-lite-subcriptions-for-woocommerce'));
                return;
            }
            if (!$paypal_order_id && !$order->has_status(array('on-hold', 'pending', 'failed'))) {
                // Cancelled (or otherwise closed) while PayPal had not answered: re-sending could start the first real
                // charge, so only a person decides.
                /* translators: %s: order status */
                self::unresolved($order, sprintf(__('The renewal order was set to "%s" while PayPal had not answered the automatic charge, so the request is not sent again.', 'reordere-lite-subcriptions-for-woocommerce'), wc_get_order_status_name($order->get_status())));
                return;
            }
            if (!$host) {
                self::schedule($order_id, 900);
                return;
            }
            if (self::mode($host) !== (string) $order->get_meta('_rorder_paypal_mode')) {
                self::unresolved($order, __('PayPal Payments was switched between sandbox and live after the automatic renewal charge was sent, so its result cannot be checked here.', 'reordere-lite-subcriptions-for-woocommerce'));
                return;
            }
            if ($paypal_order_id) {
                // The PayPal order of this attempt is known: look it up instead of re-sending.
                $response = wp_remote_get(trailingslashit($host) . 'v2/checkout/orders/' . rawurlencode($paypal_order_id), array(
                    'timeout' => 30,
                    'headers' => array('Authorization' => 'Bearer ' . $access_token, 'Content-Type' => 'application/json'),
                ));
                self::apply_result($order_id, self::replay_result($response), $host, '', $access_token, true);
                return;
            }
            $request = json_decode((string) $order->get_meta('_rorder_paypal_request'), true);
            if (!is_array($request) || empty($request['headers']['PayPal-Request-Id']) || empty($request['body']['payment_source'])) {
                self::unresolved($order, __('The stored PayPal request could not be read.', 'reordere-lite-subcriptions-for-woocommerce'));
                return;
            }
            self::send_and_apply($order_id, $host, $access_token, $request, true);
            return;
        }

        if ('pending' === $attempt) {
            $capture_id = (string) $order->get_meta('_rorder_paypal_capture_id');
            $result = array('outcome' => 'unknown');
            if ($host && $capture_id) {
                $response = wp_remote_get(trailingslashit($host) . 'v2/payments/captures/' . rawurlencode($capture_id), array(
                    'timeout' => 30,
                    'headers' => array('Authorization' => 'Bearer ' . $access_token, 'Content-Type' => 'application/json'),
                ));
                $result = is_wp_error($response)
                    ? self::classify_capture(0, null, $response->get_error_message())
                    : self::classify_capture((int) wp_remote_retrieve_response_code($response), json_decode(wp_remote_retrieve_body($response), true));
            }
            if (in_array($result['outcome'], array('completed', 'declined'), true)) {
                self::apply_result($order_id, $result + array('capture_id' => $capture_id), $host, '');
            } elseif (time() - (int) $order->get_meta('_rorder_paypal_pending_since') > self::PENDING_MAX_AGE) {
                /* translators: %s: PayPal capture id */
                self::unresolved($order, sprintf(__('PayPal capture %s is still not final after 7 days.', 'reordere-lite-subcriptions-for-woocommerce'), $capture_id));
            } else {
                self::schedule($order_id, DAY_IN_SECONDS);
            }
        }
    }

    /**
     * Send a (stored) order request and apply PayPal's answer.
     *
     * @param bool $replay True when re-sending an attempt whose first answer was lost.
     */
    private static function send_and_apply($order_id, $host, $access_token, array $request, $replay) {
        $response = wp_remote_post(trailingslashit($host) . 'v2/checkout/orders', array(
            'timeout' => 45,
            'headers' => array('Authorization' => 'Bearer ' . $access_token) + $request['headers'],
            'body'    => wp_json_encode($request['body']),
        ));
        $result = $replay ? self::replay_result($response) : self::response_result($response);
        return self::apply_result($order_id, $result, $host, (string) key($request['body']['payment_source']), $access_token, $replay);
    }

    private static function response_result($response) {
        return is_wp_error($response)
            ? self::classify_order(0, null, $response->get_error_message())
            : self::classify_order((int) wp_remote_retrieve_response_code($response), json_decode(wp_remote_retrieve_body($response), true));
    }

    /**
     * A replay or lookup only settles the attempt with a PayPal order in the answer. A rejected replay (4xx) only
     * says the re-sent request was refused, not what happened to the first one: it stays unknown.
     */
    private static function replay_result($response) {
        $result = self::response_result($response);
        if ('declined' === $result['outcome'] && empty($result['paypal_order_id'])) {
            $result['outcome'] = 'unknown';
            $result['message'] = 'PayPal rejected the re-sent request (' . $result['message'] . '); the first attempt may still have succeeded.';
        }
        return $result;
    }

    /**
     * Interpret a create-order response. "unknown" means PayPal may or may not have charged (network error,
     * timeout, 5xx, unreadable answer): it is never treated as a decline. Pure.
     *
     * @return array outcome (completed|pending|declined|unknown), message, paypal_order_id, capture_id.
     */
    public static function classify_order($code, $body, $transport_error = '') {
        if ('' !== $transport_error) {
            return array('outcome' => 'unknown', 'message' => $transport_error);
        }
        if ($code >= 500 || in_array($code, array(0, 408, 409, 429), true) || !is_array($body)) {
            return array('outcome' => 'unknown', 'message' => 'HTTP ' . $code . (is_array($body) ? '' : ', unreadable response'));
        }
        if ($code < 200 || $code > 299) {
            $issue = isset($body['details'][0]['issue']) ? $body['details'][0]['issue'] : '';
            // A duplicate invoice may be this renewal's own earlier capture; a request still in progress may succeed.
            $outcome = in_array($issue, array('DUPLICATE_INVOICE_ID', 'PREVIOUS_REQUEST_IN_PROGRESS', 'ORDER_ALREADY_CAPTURED'), true) ? 'unknown' : 'declined';
            return array('outcome' => $outcome, 'message' => self::error_message($body, $code));
        }
        if (empty($body['id'])) {
            return array('outcome' => 'unknown', 'message' => 'PayPal response without an order id');
        }
        $capture = isset($body['purchase_units'][0]['payments']['captures'][0]) ? $body['purchase_units'][0]['payments']['captures'][0] : array();
        $result = array(
            'paypal_order_id' => (string) $body['id'],
            'capture_id'      => isset($capture['id']) ? (string) $capture['id'] : '',
        );
        $status = isset($capture['status']) ? $capture['status'] : '';
        if ($result['capture_id'] && in_array($status, array('COMPLETED', 'PENDING'), true)) {
            $result['outcome'] = strtolower($status);
            $result['message'] = isset($capture['status_details']['reason']) ? $capture['status_details']['reason'] : '';
            return $result;
        }
        if (!$status && isset($body['status']) && 'APPROVED' === $body['status']) {
            // Created and approved with the saved method, not captured yet: capture this PayPal order.
            return $result + array('outcome' => 'approved', 'message' => '');
        }
        if (!$status && isset($body['status']) && 'COMPLETED' === $body['status']) {
            return $result + array('outcome' => 'unknown', 'message' => 'PayPal order completed without capture details');
        }
        return $result + array('outcome' => 'declined', 'message' => sprintf('PayPal returned status %s.', $status ? $status : (isset($body['status']) ? $body['status'] : 'UNKNOWN')));
    }

    /**
     * Interpret GET /v2/payments/captures/{id}. Pure.
     */
    public static function classify_capture($code, $body, $transport_error = '') {
        if ('' !== $transport_error || $code < 200 || $code > 299 || !is_array($body) || empty($body['status'])) {
            return array('outcome' => 'unknown', 'message' => '' !== $transport_error ? $transport_error : 'HTTP ' . $code);
        }
        $result = array('capture_id' => isset($body['id']) ? (string) $body['id'] : '', 'message' => 'PayPal capture status ' . $body['status'] . '.');
        if ('COMPLETED' === $body['status']) {
            return $result + array('outcome' => 'completed');
        }
        if (in_array($body['status'], array('DECLINED', 'DENIED', 'FAILED'), true)) {
            return $result + array('outcome' => 'declined');
        }
        return $result + array('outcome' => 'PENDING' === $body['status'] ? 'pending' : 'unknown');
    }

    /**
     * Apply a classified PayPal result. The order is re-read right before it is written (under the per-order lock,
     * which PPCP's completion webhook also waits for), so an order a webhook already paid is never changed.
     */
    private static function apply_result($order_id, array $result, $host, $source, $access_token = '', $replay = false) {
        $order = rorder_lite_fresh_order($order_id);
        if (!$order) {
            return new WP_Error('invalid_order', 'Invalid order ID');
        }
        $message = isset($result['message']) ? sanitize_text_field($result['message']) : '';
        $capture_id = !empty($result['capture_id']) ? sanitize_text_field($result['capture_id']) : (string) $order->get_meta('_rorder_paypal_capture_id');
        if (!empty($result['paypal_order_id'])) {
            // Same meta PPCP writes, so its webhooks recognise the order and refunds work from the order screen.
            $order->update_meta_data('_rorder_paypal_order_id', sanitize_text_field($result['paypal_order_id']));
            $order->update_meta_data('_ppcp_paypal_order_id', sanitize_text_field($result['paypal_order_id']));
            $order->update_meta_data('_ppcp_paypal_intent', 'CAPTURE');
            $order->update_meta_data('_ppcp_paypal_payment_mode', self::mode($host));
            if ($source) {
                $order->update_meta_data('_ppcp_paypal_payment_source', $source);
            }
        }
        if ($capture_id) {
            $order->update_meta_data('_rorder_paypal_capture_id', $capture_id);
        }
        $paid = $order->is_paid();

        if ('approved' === $result['outcome'] && !$paid && !$order->has_status(array('on-hold', 'pending', 'failed'))) {
            // Approved at PayPal but the store closed the order (for example cancelled it): never capture it now.
            $order->save();
            /* translators: %s: order status */
            self::unresolved($order, sprintf(__('PayPal approved the automatic renewal charge but the order is "%s", so it was not captured.', 'reordere-lite-subcriptions-for-woocommerce'), wc_get_order_status_name($order->get_status())));
            return false;
        }
        if ('approved' === $result['outcome'] && !$paid && !empty($result['paypal_order_id']) && $access_token) {
            // Kept "unknown" (not payable, reconciled by looking up this PayPal order) until the capture is answered.
            $order->update_meta_data('_rorder_paypal_attempt', 'unknown');
            $order->save();
            $response = wp_remote_post(trailingslashit($host) . 'v2/checkout/orders/' . rawurlencode($result['paypal_order_id']) . '/capture', array(
                'timeout' => 45,
                'headers' => array(
                    'Authorization'     => 'Bearer ' . $access_token,
                    'Content-Type'      => 'application/json',
                    'Prefer'            => 'return=representation',
                    // One capture key per PayPal order: a re-sent capture returns the first capture's result.
                    'PayPal-Request-Id' => 'rorder-capture-' . $result['paypal_order_id'],
                ),
                'body'    => '{}',
            ));
            $captured = $replay ? self::replay_result($response) : self::response_result($response);
            if ('approved' === $captured['outcome']) {
                $captured['outcome'] = 'unknown'; // never loops: the reconcile job looks the order up again
            }
            $captured += array('paypal_order_id' => $result['paypal_order_id']);
            return self::apply_result($order_id, $captured, $host, $source);
        }
        if ('approved' === $result['outcome']) {
            $result['outcome'] = $paid ? 'completed' : 'unknown';
        }

        if ('completed' === $result['outcome'] || ($paid && in_array($result['outcome'], array('pending', 'unknown'), true))) {
            // Kept recoverable ("captured", job stays) until the paid status is stored.
            $order->update_meta_data('_rorder_paypal_attempt', 'captured');
            $order->save();
            self::schedule($order_id, 600);
            if (!self::finish_captured($order_id, $capture_id, true)) {
                self::schedule($order_id, HOUR_IN_SECONDS);
            }
            return true;
        }

        if ('declined' === $result['outcome']) {
            if ($paid) {
                return true;
            }
            $order->update_meta_data('_rorder_paypal_attempt', 'declined');
            $order->set_status('failed', __('Automatic PayPal renewal failed:', 'reordere-lite-subcriptions-for-woocommerce') . ' ' . $message);
            $order->save();
            self::unschedule($order_id);
            return new WP_Error('paypal_declined', $message);
        }

        if ('pending' === $result['outcome']) {
            $order->update_meta_data('_rorder_paypal_attempt', 'pending');
            if (!$order->get_meta('_rorder_paypal_pending_since')) {
                $order->update_meta_data('_rorder_paypal_pending_since', time());
            }
            if (!$order->has_status('on-hold')) {
                /* translators: %s: PayPal capture id */
                $order->set_status('on-hold', sprintf(__('PayPal capture %s is pending. The order completes when PayPal confirms the payment.', 'reordere-lite-subcriptions-for-woocommerce'), $capture_id) . ($message ? ' (' . $message . ')' : ''));
            }
            $order->save();
            self::schedule($order_id, 3 * HOUR_IN_SECONDS);
            return true;
        }

        $order->update_meta_data('_rorder_paypal_attempt', 'unknown');
        if (!$order->has_status('on-hold')) {
            $order->set_status('on-hold', __('PayPal result unknown, reconciling:', 'reordere-lite-subcriptions-for-woocommerce') . ' ' . $message);
        }
        $order->save();
        self::schedule($order_id, 900);
        return true;
    }

    /**
     * Mark a confirmed capture paid. True only once the paid status is stored (then the job is removed).
     */
    private static function finish_captured($order_id, $capture_id, $note) {
        $order = rorder_lite_fresh_order($order_id);
        if (!$order) {
            return false;
        }
        if (!$order->is_paid()) {
            try {
                if ($note) {
                    /* translators: %s: PayPal capture id */
                    $order->add_order_note(sprintf(__('Automatic renewal charged with the saved PayPal payment method. Capture ID: %s', 'reordere-lite-subcriptions-for-woocommerce'), $capture_id));
                }
                $order->payment_complete($capture_id);
            } catch (\Throwable $e) {
                // Retried by the reconciliation job.
            }
        }
        $check = rorder_lite_fresh_order($order_id);
        if (!$check || !$check->is_paid()) {
            return false;
        }
        $check->update_meta_data('_rorder_paypal_attempt', 'completed');
        $check->save();
        self::unschedule($order_id);
        return true;
    }

    /**
     * Stop automatic handling, keep the order as it is and ask the admin to check PayPal.
     */
    private static function unresolved($order, $message) {
        $order->update_meta_data('_rorder_paypal_attempt', 'unresolved');
        $order->save();
        self::unschedule($order->get_id());
        $message .= ' ' . __('Check this payment in your PayPal account. The renewal will not be charged again automatically and the customer cannot pay it meanwhile: if PayPal took the payment, mark the order paid; if not, set it to Failed so the customer can pay it from the payment link.', 'reordere-lite-subcriptions-for-woocommerce');
        $order->add_order_note($message);
        self::mail_admin($order, $message);
    }

    private static function notify_admin_once($order_id, $message) {
        $order = rorder_lite_fresh_order($order_id);
        if (!$order || $order->get_meta('_rorder_paypal_admin_notified')) {
            return;
        }
        $order->update_meta_data('_rorder_paypal_admin_notified', time());
        $order->save();
        $order->add_order_note($message);
        self::mail_admin($order, $message);
    }

    private static function mail_admin($order, $message) {
        wp_mail(
            get_option('admin_email'),
            /* translators: 1: site name, 2: order number */
            sprintf(__('[%1$s] PayPal renewal order #%2$s needs checking', 'reordere-lite-subcriptions-for-woocommerce'), wp_specialchars_decode(get_option('blogname'), ENT_QUOTES), $order->get_order_number()),
            $message . "\n\n" . $order->get_edit_order_url()
        );
    }

    /**
     * Build the PayPal Orders v2 request for a renewal (no WordPress calls, so it can be tested standalone). Pure.
     *
     * @param array  $order      id, total, currency, order_number.
     * @param string $token_type WC payment token type: PayPal, Venmo, ApplePay (PPCP tokens) or CC.
     * @param string $vault_id   PayPal vault (payment token) ID.
     * @param string $prefix     PPCP invoice prefix.
     * @param string $request_id PayPal-Request-Id (idempotency key) of this attempt.
     * @return array|null ['headers' => [...], 'body' => [...]], or null for a token type PayPal cannot charge.
     */
    public static function build_request($order, $token_type, $vault_id, $prefix, $request_id) {
        $merchant_initiated = array(
            'payment_initiator' => 'MERCHANT',
            'payment_type'      => 'RECURRING',
            'usage'             => 'SUBSEQUENT',
        );
        switch ($token_type) {
            case 'PayPal':
                $source = array('paypal' => array('vault_id' => $vault_id));
                break;
            case 'Venmo':
                $source = array('venmo' => array('vault_id' => $vault_id));
                break;
            case 'ApplePay':
                $source = array('apple_pay' => array('vault_id' => $vault_id, 'stored_credential' => $merchant_initiated));
                break;
            case 'CC':
                $source = array('card' => array('vault_id' => $vault_id, 'stored_credential' => $merchant_initiated));
                break;
            default:
                return null;
        }

        $currency = strtoupper((string) $order['currency']);
        $decimals = in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true) ? 0 : 2;

        return array(
            'headers' => array(
                'Content-Type'      => 'application/json',
                'Prefer'            => 'return=representation',
                'PayPal-Request-Id' => (string) $request_id,
            ),
            'body'    => array(
                'intent'         => 'CAPTURE',
                'purchase_units' => array(
                    array(
                        'reference_id' => 'default',
                        'amount'       => array(
                            'currency_code' => $currency,
                            'value'         => number_format((float) $order['total'], $decimals, '.', ''),
                        ),
                        // PPCP's webhooks find the WooCommerce order by custom_id.
                        'custom_id'    => (string) (int) $order['id'],
                        'invoice_id'   => $prefix . $order['order_number'],
                    ),
                ),
                'payment_source' => $source,
            ),
        );
    }

    /**
     * The saved token of this subscription: the vault id recorded on its signup order (our after_order_processor
     * hook), else a token PPCP attached to the signup order. Nothing else is charged: no recorded method, or a
     * method that is gone, means a payment link (subscriptions from before 1.2.0 keep their payment links).
     *
     * @return array [WC_Payment_Token|null, reason for the payment link]
     */
    private static function find_token($order, $gateway) {
        $user_id = (int) $order->get_customer_id();
        $sid = rorder_lite_order_subscription_id($order);
        $sub = $sid ? rorder_lite_get_subscription($sid) : null;
        $ids = $sub ? rorder_lite_order_ids($sub) : array();
        $original = $ids ? wc_get_order($ids[0]) : null;
        if (!$user_id || !$original || !in_array($gateway, self::GATEWAYS, true) || !class_exists('WC_Payment_Tokens')) {
            return array(null, __('The renewal order has no customer account with saved payment methods.', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        $recorded = self::recorded_vault_id($original, $user_id, $gateway);
        if ('none' === $recorded || '' === $recorded) {
            return array(null, '' === $recorded ? __('This subscription was not set up for automatic PayPal renewals (it was bought before they were available).', 'reordere-lite-subcriptions-for-woocommerce') : __('No PayPal account or card was saved for this subscription at checkout ("Save PayPal and Venmo" / "Save card details" off in PayPal Payments, the customer did not choose to save the card, or PayPal does not offer saving in the store\'s country).', 'reordere-lite-subcriptions-for-woocommerce'));
        }
        foreach ((array) WC_Payment_Tokens::get_customer_tokens($user_id, $gateway) as $token) {
            if ($token->get_token() === $recorded) {
                return array($token, '');
            }
        }
        return array(null, __('The PayPal account or card used for this subscription is no longer saved.', 'reordere-lite-subcriptions-for-woocommerce'));
    }

    /**
     * Vault id recorded for a subscription's signup order (the enrolment in automatic PayPal renewals): a vault id,
     * 'none' (nothing was saved), or '' (not recorded: a subscription from before automatic PayPal renewals, which
     * keeps its payment links even when PayPal Payments attached a saved token to the order).
     */
    public static function recorded_vault_id($original, $user_id, $gateway) {
        return (string) $original->get_meta('_rorder_ppcp_vault_id');
    }

    /**
     * PPCP's API host and a bearer token. Throws when PayPal cannot be reached for a token.
     */
    private static function api($container) {
        return array((string) $container->get('api.host'), (string) $container->get('api.bearer')->bearer()->token());
    }

    private static function mode($host) {
        return false !== strpos((string) $host, 'sandbox') ? 'sandbox' : 'live';
    }

    private static function is_connected($container) {
        try {
            return !$container->has('settings.flag.is-connected') || (bool) $container->get('settings.flag.is-connected');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * (Re)schedule the reconciliation job for an order.
     */
    private static function schedule($order_id, $delay, $replace = true) {
        if (!function_exists('as_schedule_single_action')) {
            return;
        }
        $args = array((int) $order_id);
        if (!$replace && function_exists('as_next_scheduled_action') && as_next_scheduled_action(self::RECONCILE_HOOK, $args, self::AS_GROUP)) {
            return;
        }
        self::unschedule($order_id);
        as_schedule_single_action(time() + $delay, self::RECONCILE_HOOK, $args, self::AS_GROUP);
    }

    public static function unschedule($order_id) {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::RECONCILE_HOOK, array((int) $order_id), self::AS_GROUP);
        }
    }

    /**
     * PPCP's DI container, or null when PayPal Payments is missing or not initialised yet.
     */
    public static function ppcp_container() {
        if (!class_exists('WooCommerce\PayPalCommerce\PPCP')) {
            return null;
        }
        try {
            $container = \WooCommerce\PayPalCommerce\PPCP::container();
        } catch (\Throwable $e) {
            return null;
        }
        return (is_object($container) && method_exists($container, 'has') && method_exists($container, 'get')) ? $container : null;
    }

    /**
     * PPCP's settings provider (PPCP 3.x+), or null.
     */
    public static function ppcp_settings() {
        $container = self::ppcp_container();
        if (!$container || !$container->has('settings.settings-provider')) {
            return null;
        }
        try {
            return $container->get('settings.settings-provider');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A PayPal Payments save setting is on: 'save_paypal_and_venmo' (default) or 'save_card_details'. */
    public static function saves_paypal($setting = 'save_paypal_and_venmo') {
        $settings = self::ppcp_settings();
        return $settings && method_exists($settings, $setting) && $settings->$setting();
    }

    private static function error_message(array $body, $code) {
        $message = isset($body['message']) ? $body['message'] : 'HTTP ' . $code;
        if (!empty($body['details'][0]['issue'])) {
            $message .= ' ' . $body['details'][0]['issue'];
            if (!empty($body['details'][0]['description'])) {
                $message .= ': ' . $body['details'][0]['description'];
            }
        }
        return $message;
    }

    /**
     * No automatic charge possible: keep the renewal order unpaid and email the customer a payment link.
     */
    private function send_pay_link($order, $reason) {
        /* translators: %s: reason */
        $order->add_order_note(sprintf(__('Automatic PayPal renewal not possible: %s Payment link emailed to the customer.', 'reordere-lite-subcriptions-for-woocommerce'), $reason));
        WC()->mailer()->customer_invoice($order);
        $sid = rorder_lite_order_subscription_id($order);
        if ($sid) {
            /* translators: 1: order id, 2: reason */
            rorder_lite_add_note($sid, sprintf(__('Renewal order #%1$d was not charged automatically (%2$s); the customer was emailed a payment link.', 'reordere-lite-subcriptions-for-woocommerce'), $order->get_id(), $reason), 'payment');
        }
        return false;
    }
}

add_action(Rorder_Paypal_Payment_Helper::RECONCILE_HOOK, array('Rorder_Paypal_Payment_Helper', 'reconcile'));

/**
 * Whether the PayPal order being created pays for a subscription (cart, or an order paid from a payment link).
 */
function rorder_lite_ppcp_is_subscription_purchase($request_data) {
    if (function_exists('rorder_cart_has_subscription') && rorder_cart_has_subscription()) {
        return true;
    }
    $order_id = isset($request_data['order_id']) ? (int) $request_data['order_id'] : 0;
    $order = $order_id ? wc_get_order($order_id) : false;
    return $order ? rorder_lite_fp_order_has_subscription($order) : false;
}

/**
 * Ask PayPal to save the payment method when a subscription is bought. PPCP already vaults the PayPal wallet when
 * "Save PayPal and Venmo" is on, but vaults Venmo / Apple Pay only for WooCommerce Subscriptions products. Cards
 * stay with PPCP (saved only when the buyer ticks "save"). PPCP then stores the returned vault id as a WC payment
 * token (woocommerce_paypal_payments_after_order_processor). Runs after PPCP's own filter (priority 20).
 */
add_filter('ppcp_create_order_request_body_data', function ($data, $payment_method = '', $request_data = array()) {
    if (!is_array($data) || 'ppcp-gateway' !== $payment_method) {
        return $data;
    }
    $request_data = is_array($request_data) ? $request_data : array();
    $source = isset($data['payment_source']) ? (array) $data['payment_source'] : array();
    $key = key($source);
    if (!is_string($key) || !in_array($key, array('paypal', 'venmo', 'apple_pay'), true)) {
        return $data;
    }
    $source[$key] = (array) $source[$key];
    if (!empty($source[$key]['vault_id'])) {
        return $data; // paid with an already saved method: recorded from PayPal's answer below
    }
    $attributes = isset($source[$key]['attributes']) ? (array) $source[$key]['attributes'] : array();
    if (!empty($attributes['vault']) || !Rorder_Paypal_Payment_Helper::saves_paypal() || !rorder_lite_ppcp_is_subscription_purchase($request_data)) {
        return $data;
    }
    $vault = array('store_in_vault' => 'ON_SUCCESS');
    if ('apple_pay' !== $key) {
        $vault['usage_type'] = 'MERCHANT'; // buying a subscription is the agreement to merchant-initiated renewals
    }
    $attributes['vault'] = $vault;
    $customer_id = get_user_meta(get_current_user_id(), '_ppcp_target_customer_id', true);
    if (!$customer_id) {
        $customer_id = get_user_meta(get_current_user_id(), 'ppcp_customer_id', true);
    }
    if ($customer_id && empty($attributes['customer'])) {
        $attributes['customer'] = array('id' => $customer_id);
    }
    $source[$key]['attributes'] = $attributes;
    $data['payment_source'] = $source;
    return $data;
}, 21, 3);

/**
 * On ReordeRe screens: explain what PayPal Payments needs for automatic renewals.
 */
add_action('admin_notices', function () {
    if (!current_user_can('manage_woocommerce') || !Rorder_Paypal_Payment_Helper::ppcp_container() || Rorder_Paypal_Payment_Helper::saves_paypal()) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || false === strpos((string) $screen->id, 'reordere')) {
        return;
    }
    echo '<div class="notice notice-warning"><p>';
    echo esc_html__('ReordeRe automatic PayPal renewals: turn on "Save PayPal and Venmo" (and "Save card details" for card payments) in WooCommerce > Settings > Payments > PayPal. Without it, PayPal renewals are emailed to the customer as a payment link. PayPal offers saving payment methods only to merchants in supported countries (for example the US, UK, Canada, Australia and most of the EU; not India).', 'reordere-lite-subcriptions-for-woocommerce');
    echo '</p></div>';
});

/**
 * Record the PayPal vault id saved with a subscription signup order, so renewals charge exactly that method.
 * Runs after PPCP's own handler (priority 10), which creates the WC payment token from the same answer.
 */
add_action('woocommerce_paypal_payments_after_order_processor', function ($wc_order, $paypal_order = null) {
    if (!$wc_order instanceof WC_Order || !in_array($wc_order->get_payment_method(), Rorder_Paypal_Payment_Helper::GATEWAYS, true) || !rorder_lite_fp_order_has_subscription($wc_order)) {
        return;
    }
    $vault_id = '';
    try {
        $source = is_object($paypal_order) && method_exists($paypal_order, 'payment_source') ? $paypal_order->payment_source() : null;
        $properties = is_object($source) && method_exists($source, 'properties') ? $source->properties() : null;
        // Newly saved with this purchase, or the saved method the customer chose to pay this subscription with.
        $vault_id = isset($properties->attributes->vault->id) ? (string) $properties->attributes->vault->id : (isset($properties->vault_id) ? (string) $properties->vault_id : '');
    } catch (\Throwable $e) {
        $vault_id = '';
    }
    $wc_order->update_meta_data('_rorder_ppcp_vault_id', '' !== $vault_id ? sanitize_text_field($vault_id) : 'none');
    $wc_order->save();
}, 20, 2);

/**
 * While an automatic PayPal attempt is open the customer cannot pay the renewal online (no overlapping payment);
 * it becomes payable again once PayPal confirms the attempt declined.
 */
function rorder_lite_ppcp_attempt_open($order) {
    return $order instanceof WC_Order && in_array((string) $order->get_meta('_rorder_paypal_attempt'), array_merge(Rorder_Paypal_Payment_Helper::OPEN_ATTEMPTS, array('unresolved')), true);
}

/**
 * An admin who sets an unresolved renewal to Failed or Pending has checked PayPal: it was not charged, so the
 * customer may pay it again from the payment link.
 */
add_action('woocommerce_order_status_changed', function ($order_id, $from, $to, $order = null) {
    if (!in_array($to, array('failed', 'pending'), true) || !is_admin() || !current_user_can('manage_woocommerce')) {
        return;
    }
    $order = $order instanceof WC_Order ? $order : wc_get_order($order_id);
    if ($order && 'unresolved' === (string) $order->get_meta('_rorder_paypal_attempt')) {
        $order->update_meta_data('_rorder_paypal_attempt', 'declined');
        $order->save_meta_data();
        $order->add_order_note(__('Unresolved PayPal renewal released by the store: the customer can pay it from the payment link.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
}, 10, 4);

/**
 * High-level guard for a customer paying a PayPal Payments renewal (classic pay page and the Store API): it takes
 * the same per-order lock as the automatic charge, held to the end of the request, and re-reads the order, so an
 * automatic attempt and a customer payment never run for the same renewal at once.
 *
 * @return string Empty when the customer may pay, else the reason.
 */
function rorder_lite_ppcp_customer_payment_blocked($order) {
    $sid = $order instanceof WC_Order ? rorder_lite_order_subscription_id($order) : 0;
    $sub = $sid ? rorder_lite_get_subscription($sid) : null;
    if (!$sub || !in_array((string) $sub->payment_mode, Rorder_Paypal_Payment_Helper::GATEWAYS, true)) {
        return '';
    }
    $lock = 'rorder_paypal_' . $order->get_id();
    if (!rorder_db_lock($lock, 10)) {
        return __('An automatic payment of this order is in progress. Please check back in a few minutes.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    register_shutdown_function('rorder_db_unlock', $lock);
    $fresh = rorder_lite_fresh_order($order->get_id());
    if (!$fresh || $fresh->is_paid()) {
        return __('This order has already been paid.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    if (rorder_lite_ppcp_attempt_open($fresh)) {
        return __('A PayPal payment of this order is being confirmed. Please check back later; you will be emailed if anything is needed.', 'reordere-lite-subcriptions-for-woocommerce');
    }
    // Recorded under the lock: automatic retries wait while this payment (and a 3-D Secure check) can still complete.
    $fresh->update_meta_data('_rorder_lite_customer_paying', time());
    $fresh->save_meta_data();
    return '';
}

/**
 * PPCP's CHECKOUT.ORDER.APPROVED webhook runs its order processor, which captures the approved PayPal order outside
 * the pay page (so outside the guards above and needs_payment()). Decided in rest_dispatch_request on PPCP's webhook
 * route (after its signature check), before PPCP runs: an automatic attempt's own PayPal order is captured only by
 * ReordeRe (its reconcile job); a customer's PayPal order only under the per-order lock held for this request, with
 * the renewal unpaid and no automatic attempt open (the customer guard, which also makes retries wait). Otherwise PPCP
 * does not run: 200 (PayPal stops resending), or 503 while an automatic charge holds the lock (PayPal resends).
 *
 * @return null|WP_Error|WP_REST_Response null to let PPCP handle it.
 */
function rorder_lite_ppcp_approved_webhook(array $resource) {
    $paypal_order_id = isset($resource['id']) ? sanitize_text_field((string) $resource['id']) : '';
    $custom_id = isset($resource['purchase_units'][0]['custom_id']) ? (string) $resource['purchase_units'][0]['custom_id'] : '';
    $order = ctype_digit($custom_id) ? wc_get_order((int) $custom_id) : null;
    if (!$order instanceof WC_Order || !rorder_lite_order_subscription_id($order)) {
        return null;
    }
    $fresh = rorder_lite_fresh_order($order->get_id());
    if ($fresh && '' !== $paypal_order_id && $paypal_order_id === (string) $fresh->get_meta('_rorder_paypal_order_id')) {
        return new WP_REST_Response(array('success' => true), 200); // the automatic attempt's order: settled by ReordeRe
    }
    $lock = 'rorder_paypal_' . $order->get_id();
    if (!rorder_db_lock($lock, 10)) {
        return new WP_Error('rorder_busy', 'Busy, retry later.', array('status' => 503));
    }
    register_shutdown_function('rorder_db_unlock', $lock);
    $why = rorder_lite_ppcp_customer_payment_blocked($order);
    if ('' !== $why) {
        if ($fresh) {
            /* translators: 1: PayPal order id, 2: reason */
            $fresh->add_order_note(sprintf(__('PayPal approval of PayPal order %1$s not captured: %2$s', 'reordere-lite-subcriptions-for-woocommerce'), $paypal_order_id, $why));
        }
        return new WP_REST_Response(array('success' => true), 200);
    }
    return null;
}

/**
 * PPCP's return endpoint (wc-ajax=ppc-return-url) captures a card payment after 3-D Secure, and resumes a saved
 * card's capture, without passing through WooCommerce's pay action: run the same guard first. The order is the
 * one whose PayPal order the customer returns with, or the one named in PPCP's resume link.
 *
 * @return string Empty when PPCP may go on, else the reason.
 */
function rorder_lite_ppcp_return_blocked() {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookup; PPCP checks its own nonce
    $order_id = isset($_GET['ppcp_resume_wc_order']) ? absint(wp_unslash($_GET['ppcp_resume_wc_order'])) : 0;
    $token = isset($_GET['token']) && is_string($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ('' !== $token) {
        $ids = wc_get_orders(array('limit' => 1, 'return' => 'ids', 'meta_key' => '_ppcp_paypal_order_id', 'meta_value' => $token)); // phpcs:ignore WordPress.DB.SlowDBQuery
        $order_id = $ids ? (int) $ids[0] : 0;
    }
    $order = $order_id ? wc_get_order($order_id) : null;
    return $order ? rorder_lite_ppcp_customer_payment_blocked($order) : '';
}
add_action('wc_ajax_ppc-return-url', function () {
    $why = rorder_lite_ppcp_return_blocked();
    if ('' !== $why) {
        wc_add_notice(esc_html($why), 'error');
        wp_safe_redirect(wc_get_page_permalink('myaccount'));
        exit;
    }
}, 1);
// PPCP's own create-order endpoint (smart buttons on the pay page) answers an exception with an error message.
add_filter('ppcp_create_order_request_body_data', function ($data, $payment_method = '', $request_data = array()) {
    $order_id = is_array($request_data) && isset($request_data['order_id']) ? (int) $request_data['order_id'] : 0;
    $order = $order_id ? wc_get_order($order_id) : null;
    $why = $order ? rorder_lite_ppcp_customer_payment_blocked($order) : '';
    if ('' !== $why) {
        throw new \RuntimeException(esc_html($why));
    }
    return $data;
}, 5, 3);
add_action('woocommerce_before_pay_action', function ($order) {
    $why = rorder_lite_ppcp_customer_payment_blocked($order);
    if ('' !== $why) {
        wc_add_notice(esc_html($why), 'error');
        wp_safe_redirect(wc_get_page_permalink('myaccount'));
        exit;
    }
});
add_action('woocommerce_store_api_checkout_order_processed', function ($order) {
    $why = rorder_lite_ppcp_customer_payment_blocked($order);
    if ('' !== $why) {
        rorder_lite_fp_checkout_error(esc_html($why));
    }
});
add_filter('woocommerce_order_needs_payment', function ($needs_payment, $order = null) {
    return $needs_payment && rorder_lite_ppcp_attempt_open($order) ? false : $needs_payment;
}, 30, 2);
add_filter('woocommerce_valid_order_statuses_for_payment', function ($statuses, $order = null) {
    return rorder_lite_ppcp_attempt_open($order) ? array() : $statuses;
}, 10, 2);

/**
 * PPCP's PAYMENT.CAPTURE.COMPLETED webhook waits for the per-order lock our charge/reconcile holds, so a pending
 * answer and the completion are never written at the same time (MySQL releases the lock when the webhook ends).
 */
add_action('woocommerce_paypal_payments_payment_capture_completed_webhook_handler', function ($wc_order) {
    if (!$wc_order instanceof WC_Order || !$wc_order->get_meta('_rorder_paypal_request_id')) {
        return;
    }
    if (!rorder_db_lock('rorder_paypal_' . $wc_order->get_id(), 10)) {
        // Still being charged or settled here: PayPal sends the webhook again later.
        status_header(503);
        wp_send_json(array('message' => 'Busy, retry later.'), 503);
    }
    // PPCP loaded this order before waiting: give it the stored status, so an order paid meanwhile is not completed twice.
    $fresh = rorder_lite_fresh_order($wc_order->get_id());
    if ($fresh && $fresh->is_paid() && !$wc_order->is_paid()) {
        $wc_order->set_status($fresh->get_status());
        $wc_order->set_date_paid($fresh->get_date_paid());
        $wc_order->set_transaction_id($fresh->get_transaction_id());
        $wc_order->apply_changes();
    }
}, 10, 1);

/**
 * PPCP cancels an order when PayPal denies a capture (PAYMENT.CAPTURE.DENIED). For a renewal: a denial of the
 * current, unpaid capture makes it failed (retries, payment link); a denial of an earlier attempt's capture, or
 * of an order already paid, is undone.
 */
// rest_dispatch_request runs after the endpoint's permission check (PPCP verifies the webhook signature there),
// and only PPCP's webhook route is considered: an unverified request never takes a renewal's lock.
add_filter('rest_dispatch_request', function ($response, $request = null) {
    if (null === $response && $request instanceof WP_REST_Request && 0 === strpos((string) $request->get_route(), '/paypal/v1/incoming') && 'CHECKOUT.ORDER.APPROVED' === $request->get_param('event_type')) {
        return rorder_lite_ppcp_approved_webhook((array) $request->get_param('resource'));
    }
    if ($request instanceof WP_REST_Request && 0 === strpos((string) $request->get_route(), '/paypal/v1/incoming') && 'PAYMENT.CAPTURE.DENIED' === $request->get_param('event_type')) {
        $resource = (array) $request->get_param('resource');
        $order_id = !empty($resource['custom_id']) ? (int) $resource['custom_id'] : 0;
        $order = $order_id ? wc_get_order($order_id) : null;
        if ($order && $order->get_meta('_rorder_paypal_request_id')) {
            // PPCP reads and cancels the order in this request: hold the renewal's lock first, so no charge or
            // reconcile changes it in between (MySQL releases the lock when the request ends).
            if (!rorder_db_lock('rorder_paypal_' . $order_id, 10)) {
                return new WP_Error('rorder_busy', 'Busy, retry later.', array('status' => 503));
            }
            // Read after the lock. The customer's own payment-link capture is told apart from automatic ones by its PayPal
            // order: the one PPCP holds for the order, not the automatic attempt's.
            $fresh = rorder_lite_fresh_order($order_id);
            $paypal_order_id = isset($resource['supplementary_data']['related_ids']['order_id']) ? (string) $resource['supplementary_data']['related_ids']['order_id'] : '';
            $customer = $fresh && '' !== $paypal_order_id && $paypal_order_id === (string) $fresh->get_meta('_ppcp_paypal_order_id') && $paypal_order_id !== (string) $fresh->get_meta('_rorder_paypal_order_id');
            Rorder_Paypal_Payment_Helper::$denied[$order_id] = array(isset($resource['id']) ? sanitize_text_field((string) $resource['id']) : '', $customer);
        }
    }
    return $response;
}, 10, 2);

add_action('woocommerce_order_status_changed', function ($order_id, $from, $to) {
    $order_id = (int) $order_id;
    if ('cancelled' !== $to || !array_key_exists($order_id, Rorder_Paypal_Payment_Helper::$denied)) {
        return;
    }
    list($denied_capture, $customer) = Rorder_Paypal_Payment_Helper::$denied[$order_id];
    unset(Rorder_Paypal_Payment_Helper::$denied[$order_id]);
    $order = wc_get_order($order_id);
    if (!$order || !$order->get_meta('_rorder_paypal_request_id') || '' === $denied_capture) {
        return;
    }
    $was_paid = in_array($from, wc_get_is_paid_statuses(), true);
    if (!$was_paid && $denied_capture === (string) $order->get_meta('_rorder_paypal_capture_id')) {
        $order->update_meta_data('_rorder_paypal_attempt', 'declined');
        $order->save();
        Rorder_Paypal_Payment_Helper::unschedule($order_id);
        /* translators: %s: PayPal capture id */
        $order->update_status('failed', sprintf(__('PayPal denied capture %s. Moved from cancelled to failed so the payment retries and the payment link apply.', 'reordere-lite-subcriptions-for-woocommerce'), $denied_capture));
        return;
    }
    if (!$was_paid && $customer) {
        // The customer's payment-link capture (pending, then denied): failed and payable again, never left on hold.
        if ($order->get_transaction_id() === $denied_capture) {
            $order->set_transaction_id(''); // PPCP skips a payment-link payment of an order that has one
            $order->save();
        }
        /* translators: %s: PayPal capture id */
        $order->update_status('failed', sprintf(__('PayPal denied the customer\'s payment-link capture %s. Moved from cancelled to failed so the customer can pay again from the payment link.', 'reordere-lite-subcriptions-for-woocommerce'), $denied_capture));
        return;
    }
    /* translators: %s: PayPal capture id */
    $order->update_status($from, sprintf(__('Ignored PayPal denial of capture %s: it is not the current payment of this renewal.', 'reordere-lite-subcriptions-for-woocommerce'), $denied_capture));
}, 10, 3);
