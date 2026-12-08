<?php

/**
 * Provider-neutral payment orchestration boundary for EventQora.
 *
 * Provider-specific AJAX compatibility actions are registered by the provider
 * integration, not by this Core class.
 */
if (!defined('ABSPATH')) { exit; }

class EVQRA_Payment_Handler {
    protected static $gateways = [];

    public static function register_gateway($gateway_id, $gateway_instance) {
        $gateway_id = sanitize_key($gateway_id);
        if ($gateway_id === '' || !$gateway_instance) return false;
        self::$gateways[$gateway_id] = $gateway_instance;
        return true;
    }

    public static function gateway_ids() { return array_keys(self::$gateways); }

    public static function get_gateway($gateway_id) {
        $gateway_id = sanitize_key($gateway_id);
        return self::$gateways[$gateway_id] ?? false;
    }

    public static function gateway_adapter($gateway_id) {
        $gateway = self::get_gateway($gateway_id);
        if (!$gateway || !class_exists('EVQRA_Payment_Gateway_Adapter')) return false;
        return new EVQRA_Payment_Gateway_Adapter($gateway_id, $gateway);
    }

    public static function is_gateway_ready($gateway_id) {
        $adapter = self::gateway_adapter($gateway_id);
        return $adapter ? $adapter->is_ready() : false;
    }

    public static function ready_gateway_ids() {
        $ready = [];
        foreach (array_keys(self::$gateways) as $id) {
            if (self::is_gateway_ready($id)) $ready[] = $id;
        }
        return $ready;
    }

    public static function first_ready_gateway($preferred = '') {
        $preferred = sanitize_key($preferred);
        if ($preferred && self::is_gateway_ready($preferred)) return $preferred;
        $ready = self::ready_gateway_ids();
        return $ready ? $ready[0] : '';
    }

    public static function boot() {
        add_action('wp_ajax_evqra_create_payment', [__CLASS__, 'ajax_create_payment']);
        add_action('wp_ajax_nopriv_evqra_create_payment', [__CLASS__, 'ajax_create_payment']);
        add_action('wp_ajax_evqra_capture_payment', [__CLASS__, 'ajax_capture_payment']);
        add_action('wp_ajax_nopriv_evqra_capture_payment', [__CLASS__, 'ajax_capture_payment']);
    }

    public static function ajax_create_payment($gateway_id = '') {
        $gateway_id = sanitize_key($gateway_id ?: wp_unslash(filter_input(INPUT_POST, 'gateway_id', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $booking_id = absint(filter_input(INPUT_POST, 'booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        self::verify_payment_request_nonce($booking_id);
        $error = self::authorize_payment_request($booking_id);
        if (is_wp_error($error)) wp_send_json_error(self::error_payload($error), self::error_status($error));

        if (!self::is_gateway_ready($gateway_id)) {
            wp_send_json_error(['code' => 'payment_not_configured', 'message' => __('The selected payment gateway is unavailable.', 'eventqora')], 503);
        }

        $context = [
            'request_id' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'idempotency_key' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'payment_token' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
        ];
        $result = EVQRA_Core_Services::payments()->create($booking_id, $gateway_id, $context);
        if (is_wp_error($result)) wp_send_json_error(self::error_payload($result), self::error_status($result));
        wp_send_json_success([
            'transaction_id' => absint($result['transaction_id'] ?? 0),
            'provider_reference' => sanitize_text_field($result['provider_reference'] ?? ''),
            'status' => sanitize_key($result['status'] ?? 'created'),
        ]);
    }

    public static function ajax_capture_payment($gateway_id = '') {
        $gateway_id = sanitize_key($gateway_id ?: wp_unslash(filter_input(INPUT_POST, 'gateway_id', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $booking_id = absint(filter_input(INPUT_POST, 'booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        self::verify_payment_request_nonce($booking_id);
        $provider_reference = sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'provider_reference', FILTER_SANITIZE_SPECIAL_CHARS) ?: filter_input(INPUT_POST, 'order_id', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        if (!$provider_reference) {
            wp_send_json_error(['code' => 'invalid_payment_request', 'message' => __('A provider payment reference is required.', 'eventqora')], 400);
        }

        $error = self::authorize_payment_request($booking_id);
        if (is_wp_error($error)) wp_send_json_error(self::error_payload($error), self::error_status($error));

        if (!self::is_gateway_ready($gateway_id)) {
            wp_send_json_error(['code' => 'payment_not_configured', 'message' => __('The selected payment gateway is unavailable.', 'eventqora')], 503);
        }

        $context = [
            'gateway_id' => $gateway_id,
            'provider_reference' => $provider_reference,
            'request_id' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'idempotency_key' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'payment_token' => sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
        ];
        $result = EVQRA_Core_Services::payments()->capture($booking_id, $context);
        if (is_wp_error($result)) wp_send_json_error(self::error_payload($result), self::error_status($result));
        wp_send_json_success($result);
    }

    /**
     * Verify the booking-scoped nonce supplied by the payment page.
     *
     * The payment access token and booking ownership checks below remain
     * required; the nonce is an additional CSRF protection layer.
     *
     * @param int $booking_id Booking post ID.
     * @return void Sends a JSON error response when the nonce is invalid.
     */
    private static function verify_payment_request_nonce($booking_id) {
        $nonce = sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'nonce', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));

        if (!$booking_id || !$nonce || !wp_verify_nonce($nonce, 'evqra_paypal_' . $booking_id)) {
            wp_send_json_error([
                'code' => 'invalid_payment_nonce',
                'message' => __('The payment request expired or could not be verified. Refresh the page and try again.', 'eventqora'),
            ], 403);
        }
    }

    private static function authorize_payment_request($booking_id) {
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') {
            return new WP_Error('invalid_booking', __('Invalid booking.', 'eventqora'), ['status' => 400]);
        }
        if (!EVQRA_Core::can_access_booking_payment($booking_id)) {
            return new WP_Error('forbidden', __('You are not authorized to pay for this booking.', 'eventqora'), ['status' => 403]);
        }
        $token = sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $expected = EVQRA_Core::payment_token($booking_id);
        if (!$token || !$expected || !hash_equals((string) $expected, (string) $token)) {
            return new WP_Error('invalid_payment_token', __('Invalid payment token.', 'eventqora'), ['status' => 403]);
        }
        return true;
    }

    private static function error_status(WP_Error $error) {
        $data = $error->get_error_data();
        return is_array($data) && !empty($data['status']) ? absint($data['status']) : 400;
    }

    private static function error_payload(WP_Error $error) {
        return [
            'code' => sanitize_key($error->get_error_code()),
            'message' => wp_strip_all_tags($error->get_error_message()),
        ];
    }

    public static function render_gateway_button($booking_id, $amount, $gateway_id) {
        $gateway = self::get_gateway($gateway_id);
        if ($gateway && method_exists($gateway, 'render_payment_button')) {
            $gateway->render_payment_button($booking_id, $amount);
        }
    }
}
