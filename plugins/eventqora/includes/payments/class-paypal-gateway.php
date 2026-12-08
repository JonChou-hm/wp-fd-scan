<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * PayPal Orders API gateway.
 * Server-side order creation and capture; browser redirects are never treated as proof of payment.
 */
class EVQRA_PayPal_Gateway extends EVQRA_Payment_Gateway {
    public function __construct() {
        $this->gateway_id = 'paypal';
        $this->gateway_name = 'PayPal';
    }

    public static function register_webhook_route() {
        register_rest_route('eventqora/v1', '/paypal/webhook', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [__CLASS__, 'rest_webhook'],
            'permission_callback' => [__CLASS__, 'allow_webhook'],
        ]);
    }

    public static function allow_webhook(WP_REST_Request $request) {
        return true;
    }

    public static function rest_webhook(WP_REST_Request $request) {
        $gateway = EVQRA_Payment_Handler::get_gateway('paypal');
        if (!$gateway || !method_exists($gateway, 'handle_webhook')) {
            return new WP_Error('gateway_not_found', __('PayPal webhook gateway is unavailable.', 'eventqora'), ['status' => 503]);
        }

        $payload = json_decode($request->get_body(), true);
        if (!is_array($payload)) {
            return new WP_Error('invalid_request', __('Invalid PayPal webhook payload.', 'eventqora'), ['status' => 400]);
        }

        $headers = [
            'transmission_id' => $request->get_header('paypal-transmission-id'),
            'transmission_time' => $request->get_header('paypal-transmission-time'),
            'cert_url' => $request->get_header('paypal-cert-url'),
            'auth_algo' => $request->get_header('paypal-auth-algo'),
            'transmission_sig' => $request->get_header('paypal-transmission-sig'),
            'webhook_id' => $request->get_header('paypal-webhook-id') ?: get_option('evqra_paypal_webhook_id', ''),
        ];

        $result = EVQRA_Core_Services::payments()->handle_webhook('paypal', $payload, $headers);
        if (is_wp_error($result)) {
            $status = is_array($result->get_error_data()) && !empty($result->get_error_data()['status'])
                ? absint($result->get_error_data()['status'])
                : 400;
            return new WP_Error($result->get_error_code(), $result->get_error_message(), ['status' => $status]);
        }

        return new WP_REST_Response([
            'ok' => true,
            'result' => $result,
        ], 200);
    }

    private function mode() {
        return get_option('evqra_paypal_mode', 'sandbox') === 'live' ? 'live' : 'sandbox';
    }

    private function base_url() {
        return $this->mode() === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function enabled() {
        return (bool) get_option('evqra_paypal_enabled', 1);
    }

    /**
     * Return a stable request ID for one PayPal POST operation and booking.
     * PayPal uses this value for POST idempotency, so retries of the same
     * operation must reuse the same identifier.
     */
    private function request_id($operation, $booking_id) {
        return 'eventqora-' . sanitize_key($operation) . '-' . absint($booking_id);
    }

    /**
     * Extract safe diagnostic fields from a provider response.
     * PayPal can return OAuth-style error/error_description fields as well as
     * Orders API name/message/details fields.
     */
    private function provider_error_details($body) {
        $body_array = is_array($body) ? $body : [];
        $provider_code = '';
        $provider_message = '';

        if (!empty($body_array['name'])) {
            $provider_code = sanitize_key($body_array['name']);
        } elseif (!empty($body_array['error'])) {
            $provider_code = sanitize_key($body_array['error']);
        }

        if (!empty($body_array['message'])) {
            $provider_message = sanitize_text_field($body_array['message']);
        } elseif (!empty($body_array['error_description'])) {
            $provider_message = sanitize_text_field($body_array['error_description']);
        }

        if (!$provider_message && !empty($body_array['issue'])) {
            $provider_message = sanitize_text_field($body_array['issue']);
        }

        $details = isset($body_array['details']) && is_array($body_array['details']) ? $body_array['details'] : [];
        $debug_id = !empty($body_array['debug_id']) ? sanitize_text_field($body_array['debug_id']) : '';

        return [
            'code' => $provider_code,
            'message' => $provider_message,
            'details' => $details,
            'debug_id' => $debug_id,
        ];
    }

    /**
     * Convert a PayPal API response into a useful server-side WP_Error.
     * The log contains only sanitized provider diagnostics; credentials and
     * authorization headers are never logged.
     */
    private function api_error($code, $body, $context) {
        $provider = $this->provider_error_details($body);
        $http_status = absint($code);

        if (!$provider['code']) {
            $provider['code'] = $http_status ? 'http_' . $http_status : 'unknown';
        }
        if (!$provider['message']) {
            $provider['message'] = $http_status
// translators: Placeholder values in this message are generated event-management data.
                ? sprintf(__('PayPal %1$s request failed with HTTP %2$d.', 'eventqora'), str_replace('_', ' ', sanitize_key($context)), $http_status)
                : __('PayPal could not complete the request. Check the PayPal configuration and server connectivity.', 'eventqora');
        }

        EVQRA_Core::debug_log( 'EventQora PayPal ' . $context . ' failed: ' . wp_json_encode([
                'http_status' => $http_status,
                'name' => $provider['code'],
                'message' => $provider['message'],
                'debug_id' => $provider['debug_id'],
                'details' => $provider['details'],
            ]));

        $message = $provider['message'];
        if ($provider['code'] && strpos($message, '(' . $provider['code'] . ')') === false) {
            $message .= ' (' . $provider['code'] . ')';
        }

        return new WP_Error('evqra_paypal_' . sanitize_key($context), $message, [
            'status' => $http_status,
            'paypal_error' => $provider['code'],
            'paypal_debug_id' => $provider['debug_id'],
        ]);
    }

    public function is_ready() {
        if (!$this->enabled()) {
            return false;
        }
        [$client, $secret] = $this->credentials();
        return $client !== '' && $secret !== '';
    }

    private function credentials() {
        $prefix = $this->mode() === 'live' ? 'live' : 'sandbox';
        return [
            get_option('evqra_paypal_' . $prefix . '_client_id', ''),
            get_option('evqra_paypal_' . $prefix . '_secret', ''),
        ];
    }

    /**
     * Return a non-secret fingerprint for the currently selected credentials.
     */
    public function connection_fingerprint() {
        [$client, $secret] = $this->credentials();

        return wp_hash($this->mode() . "\0" . $client . "\0" . $secret, 'auth');
    }

    /**
     * Test the selected PayPal environment by requesting an OAuth token.
     * No order is created and no payment data is changed.
     */
    public function test_connection() {
        if (!$this->enabled()) {
            return new WP_Error('evqra_paypal_disabled', __('PayPal payments are currently disabled by the site administrator.', 'eventqora'));
        }

        $token = $this->access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        return true;
    }

    private function access_token() {
        if (!$this->enabled()) {
            return new WP_Error('evqra_paypal_disabled', __('PayPal payments are currently disabled by the site administrator.', 'eventqora'));
        }

        [$client, $secret] = $this->credentials();
        if (!$client || !$secret) {
            return new WP_Error('evqra_paypal_credentials', __('PayPal credentials are not configured.', 'eventqora'));
        }

        $response = wp_remote_post($this->base_url() . '/v1/oauth2/token', [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($client . ':' . $secret),
                'Accept' => 'application/json',
                'Accept-Language' => 'en_US',
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            'body' => ['grant_type' => 'client_credentials'],
        ]);

        if (is_wp_error($response)) {
            EVQRA_Core::debug_log( 'EventQora PayPal authentication transport error: ' . $response->get_error_message());
            return new WP_Error('evqra_paypal_transport', __('EventQora could not connect to PayPal. Check the server SSL/cURL configuration and try again.', 'eventqora'), ['transport_error' => $response->get_error_code()]);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || empty($body['access_token'])) {
            return $this->api_error($code, $body, 'authentication');
        }

        return $body['access_token'];
    }

    public function create_order($booking_id, array $context = []) {
        if (!$this->is_ready()) {
            return new WP_Error('evqra_paypal_not_ready', __('PayPal is not ready for online payments. Please ask the site administrator to enable and configure it.', 'eventqora'));
        }

        $booking_id = absint($booking_id);
        $existing_order = sanitize_text_field(get_post_meta($booking_id, '_evqra_paypal_order_id', true));
        if ($existing_order) return $existing_order;

        $token = $this->access_token();
        if (is_wp_error($token)) return $token;

        $amount = round((float) get_post_meta($booking_id, '_evqra_total_price', true), 2);
        $currency = strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
        if ($amount <= 0 || !preg_match('/^[A-Z]{3}$/', $currency)) {
            return new WP_Error('invalid_payment_amount', __('The booking payment amount or currency is invalid.', 'eventqora'));
        }

        $response = wp_remote_post($this->base_url() . '/v2/checkout/orders', [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Prefer' => 'return=representation',
                'PayPal-Request-Id' => sanitize_text_field($context['request_id'] ?? $this->request_id('create', $booking_id)),
            ],
            'body' => wp_json_encode([
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => 'eventqora-booking-' . $booking_id,
                    'amount' => ['currency_code' => $currency, 'value' => number_format($amount, 2, '.', '')],
                ]],
            ]),
        ]);

        if (is_wp_error($response)) {
            EVQRA_Core::debug_log( 'EventQora PayPal create order transport error: ' . $response->get_error_message());
            return new WP_Error('evqra_paypal_transport', __('EventQora could not connect to PayPal. Check the server SSL/cURL configuration and try again.', 'eventqora'));
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || empty($body['id'])) return $this->api_error($code, $body, 'create_order');

        $order_id = sanitize_text_field($body['id']);
        update_post_meta($booking_id, '_evqra_paypal_order_id', $order_id);
        return [
            'provider_reference' => $order_id,
            'status' => sanitize_key($body['status'] ?? 'created'),
            'amount' => $amount,
            'currency' => $currency,
            'provider_payload' => $body,
        ];
    }

    public function capture_order($booking_id, $order_id, array $context = []) {
        if (!$this->is_ready()) return new WP_Error('evqra_paypal_not_ready', __('PayPal is not ready for capture.', 'eventqora'));

        $booking_id = absint($booking_id);
        $expected = sanitize_text_field(get_post_meta($booking_id, '_evqra_paypal_order_id', true));
        if (!$expected || !hash_equals((string) $expected, (string) $order_id)) {
            return new WP_Error('evqra_paypal_order_mismatch', __('Invalid PayPal order.', 'eventqora'));
        }

        $token = $this->access_token();
        if (is_wp_error($token)) return $token;

        $response = wp_remote_post($this->base_url() . '/v2/checkout/orders/' . rawurlencode($order_id) . '/capture', [
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Prefer' => 'return=representation',
                'PayPal-Request-Id' => sanitize_text_field($context['request_id'] ?? $this->request_id('capture', $booking_id)),
            ],
        ]);

        if (is_wp_error($response)) {
            EVQRA_Core::debug_log( 'EventQora PayPal capture transport error: ' . $response->get_error_message());
            return new WP_Error('evqra_paypal_transport', __('EventQora could not connect to PayPal. Check the server SSL/cURL configuration and try again.', 'eventqora'));
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || empty($body['status'])) return $this->api_error($code, $body, 'capture');
        if ($body['status'] !== 'COMPLETED') return new WP_Error('evqra_paypal_incomplete', __('PayPal payment was not completed.', 'eventqora'));

        $capture = $body['purchase_units'][0]['payments']['captures'][0] ?? [];
        $captured_amount = isset($capture['amount']['value']) ? (float) $capture['amount']['value'] : null;
        $captured_currency = strtoupper((string) ($capture['amount']['currency_code'] ?? ''));

        return [
            'provider_reference' => sanitize_text_field($capture['id'] ?? $order_id),
            'status' => 'captured',
            'amount' => $captured_amount,
            'currency' => $captured_currency,
            'provider_payload' => $body,
        ];
    }

    public function refund_payment($booking_id, $provider_reference = '', $amount = null, array $context = []) {
        if (!$this->is_ready()) return new WP_Error('evqra_paypal_not_ready', __('PayPal is not ready for refunds.', 'eventqora'));
        $booking_id = absint($booking_id);
        $capture_id = sanitize_text_field($provider_reference ?: get_post_meta($booking_id, '_evqra_paypal_capture_id', true));
        if (!$capture_id) return new WP_Error('evqra_paypal_capture_missing', __('The PayPal capture reference is missing.', 'eventqora'));
        $token = $this->access_token();
        if (is_wp_error($token)) return $token;
        $body = [];
        if ($amount !== null) {
            $currency = strtoupper(sanitize_text_field(get_post_meta($booking_id, '_evqra_currency', true) ?: get_option('evqra_currency', 'USD')));
            $body['amount'] = ['value'=>number_format((float)$amount,2,'.',''),'currency_code'=>$currency];
        }
        $response = wp_remote_post($this->base_url().'/v2/payments/captures/'.rawurlencode($capture_id).'/refund',[
            'timeout'=>30,
            'headers'=>[
                'Authorization'=>'Bearer '.$token,
                'Content-Type'=>'application/json',
                'PayPal-Request-Id'=>$this->request_id('refund',$booking_id),
            ],
            'body'=>wp_json_encode($body),
        ]);
        if(is_wp_error($response))return new WP_Error('evqra_paypal_transport',__('EventQora could not connect to PayPal for the refund.','eventqora'));
        $code=wp_remote_retrieve_response_code($response);$payload=json_decode(wp_remote_retrieve_body($response),true);
        if($code<200||$code>=300)return $this->api_error($code,$payload,'refund');
        return $payload;
    }

    public function render_payment_button($booking_id, $amount) {
        $order = $this->create_order($booking_id);
        if (is_wp_error($order)) {
            echo '<p class="evqra-payment-error">' . esc_html($order->get_error_message()) . '</p>';
        }
    }

    public function process_payment($booking_id) {
        return $this->create_order($booking_id);
    }

    public function handle_ipn() {
        return false;
    }
    public function create_payment($booking_id, array $context = []) {
        return $this->create_order($booking_id, $context);
    }

    public function capture_payment($booking_id, $provider_reference, array $context = []) {
        return $this->capture_order($booking_id, $provider_reference, $context);
    }

    public function cancel_payment($booking_id, $provider_reference, array $context = []) {
        return new WP_Error('gateway_operation_unsupported', __('PayPal order cancellation is not exposed by the current gateway implementation.', 'eventqora'));
    }

    public function verify_payment($booking_id, $provider_reference, array $context = []) {
        if (!$this->is_ready() || !$provider_reference) {
            return new WP_Error('invalid_request', __('A valid PayPal order reference is required.', 'eventqora'));
        }
        $token = $this->access_token();
        if (is_wp_error($token)) return $token;

        $response = wp_remote_get($this->base_url() . '/v2/checkout/orders/' . rawurlencode($provider_reference), [
            'timeout'=>30,
            'headers'=>[
                'Authorization'=>'Bearer '.$token,
                'Content-Type'=>'application/json',
            ],
        ]);
        if (is_wp_error($response)) return new WP_Error('provider_error', __('EventQora could not verify the PayPal payment with the provider.', 'eventqora'));
        $code=wp_remote_retrieve_response_code($response);
        $body=json_decode(wp_remote_retrieve_body($response),true);
        if($code<200||$code>=300||empty($body['id'])) return $this->api_error($code,$body,'verify');

        $unit=$body['purchase_units'][0]??[];
        $amount=$unit['amount']??[];
        return [
            'provider_reference'=>sanitize_text_field($body['id']),
            'status'=>sanitize_key($body['status']??'unknown'),
            'amount'=>isset($amount['value'])?(float)$amount['value']:null,
            'currency'=>strtoupper(sanitize_text_field($amount['currency_code']??'')),
            'provider_payload'=>$body,
        ];
    }

    /**
     * Verify and normalize a PayPal webhook notification.
     *
     * The HTTP boundary may pass the decoded event payload together with the
     * provider headers and registered webhook ID in $context:
     * transmission_id, transmission_time, cert_url, auth_algo,
     * transmission_sig, webhook_id.
     *
     * The provider performs authenticity verification; Core receives only a
     * normalized representation.
     */
    public function handle_webhook($payload, array $context = []) {
        if (!$this->is_ready()) {
            return new WP_Error('evqra_paypal_not_ready', __('PayPal is not ready to verify webhooks.', 'eventqora'), ['status' => 503]);
        }

        $event = is_array($payload) ? $payload : [];
        if (!$event) {
            return new WP_Error('invalid_request', __('Invalid PayPal webhook payload.', 'eventqora'), ['status' => 400]);
        }

        $transmission_id = sanitize_text_field($context['transmission_id'] ?? '');
        $transmission_time = sanitize_text_field($context['transmission_time'] ?? '');
        $cert_url = esc_url_raw($context['cert_url'] ?? '');
        $auth_algo = sanitize_text_field($context['auth_algo'] ?? '');
        $transmission_sig = sanitize_text_field($context['transmission_sig'] ?? '');
        $webhook_id = sanitize_text_field($context['webhook_id'] ?? get_option('evqra_paypal_webhook_id', ''));

        if (!$transmission_id || !$transmission_time || !$cert_url || !$auth_algo || !$transmission_sig || !$webhook_id) {
            return new WP_Error('webhook_verification_failed', __('PayPal webhook verification data is incomplete.', 'eventqora'), ['status' => 400]);
        }

        $token = $this->access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        $verification = wp_remote_post($this->base_url() . '/v1/notifications/verify-webhook-signature', [
            'timeout' => 20,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode([
                'transmission_id' => $transmission_id,
                'transmission_time' => $transmission_time,
                'cert_url' => $cert_url,
                'auth_algo' => $auth_algo,
                'transmission_sig' => $transmission_sig,
                'webhook_id' => $webhook_id,
                'webhook_event' => $event,
            ]),
        ]);

        if (is_wp_error($verification)) {
            return new WP_Error('provider_error', __('EventQora could not verify the PayPal webhook with the provider.', 'eventqora'), ['status' => 502]);
        }

        $verification_code = wp_remote_retrieve_response_code($verification);
        $verification_body = json_decode(wp_remote_retrieve_body($verification), true);
        if ($verification_code < 200 || $verification_code >= 300) {
            return $this->api_error($verification_code, $verification_body, 'webhook_verification');
        }

        $verification_status = strtoupper(sanitize_text_field($verification_body['verification_status'] ?? ''));
        if ($verification_status !== 'SUCCESS') {
            return new WP_Error('webhook_verification_failed', __('The PayPal webhook signature could not be verified.', 'eventqora'), ['status' => 401]);
        }

        $event_id = sanitize_text_field($event['id'] ?? '');
        $event_type = sanitize_text_field($event['event_type'] ?? '');
        $resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
        if (!$event_id || !$event_type) {
            return new WP_Error('invalid_request', __('The PayPal webhook event is missing its event ID or event type.', 'eventqora'), ['status' => 400]);
        }

        $normalized = [
            'provider_reference' => sanitize_text_field(
                $resource['id'] ??
                ($resource['supplementary_data']['related_ids']['order_id'] ?? '') ??
                ''
            ),
            'provider_event_id' => $event_id,
            'event_type' => $event_type,
            'status' => '',
            'amount' => null,
            'currency' => '',
            'booking_reference' => '',
            'provider_payload' => $event,
        ];

        if (!empty($resource['invoice_id'])) {
            $normalized['booking_reference'] = sanitize_text_field($resource['invoice_id']);
        }
        if (!empty($resource['custom_id'])) {
            $normalized['booking_reference'] = sanitize_text_field($resource['custom_id']);
        }
        if (!empty($resource['purchase_units'][0]['reference_id'])) {
            $normalized['booking_reference'] = sanitize_text_field($resource['purchase_units'][0]['reference_id']);
        }

        $amount = $resource['amount'] ?? $resource['seller_receivable_breakdown']['gross_amount'] ?? null;
        if (is_array($amount)) {
            $normalized['amount'] = isset($amount['value']) ? (float) $amount['value'] : null;
            $normalized['currency'] = strtoupper(sanitize_text_field($amount['currency_code'] ?? ''));
        } elseif (isset($amount['value'])) {
            $normalized['amount'] = (float) $amount['value'];
            $normalized['currency'] = strtoupper(sanitize_text_field($amount['currency_code'] ?? ''));
        }

        switch ($event_type) {
            case 'PAYMENT.CAPTURE.COMPLETED':
            case 'CHECKOUT.ORDER.COMPLETED':
                $normalized['status'] = 'captured';
                break;
            case 'PAYMENT.CAPTURE.DENIED':
                $normalized['status'] = 'failed';
                break;
            case 'CHECKOUT.PAYMENT-APPROVAL.REVERSED':
                $normalized['status'] = 'cancelled';
                break;
            case 'PAYMENT.CAPTURE.REFUNDED':
                $normalized['status'] = 'refunded';
                break;
            case 'PAYMENT.CAPTURE.PENDING':
                $normalized['status'] = 'pending';
                break;
            default:
                return [
                    'verified' => true,
                    'ignored' => true,
                    'provider_event_id' => $event_id,
                    'event_type' => $event_type,
                    'provider_payload' => $event,
                ];
        }

        return [
            'verified' => true,
            'ignored' => false,
            'provider_reference' => $normalized['provider_reference'],
            'provider_event_id' => $normalized['provider_event_id'],
            'event_type' => $normalized['event_type'],
            'status' => $normalized['status'],
            'amount' => $normalized['amount'],
            'currency' => $normalized['currency'],
            'booking_reference' => $normalized['booking_reference'],
            'provider_payload' => $normalized['provider_payload'],
        ];
    }

}


/**
 * PayPal compatibility transport.
 *
 * The provider owns its legacy AJAX action names; Core remains provider-neutral.
 */
add_action('rest_api_init', ['EVQRA_PayPal_Gateway', 'register_webhook_route'], 20);

final class EVQRA_PayPal_AJAX_Compatibility {
    public static function boot() {
        add_action('wp_ajax_eventqora_paypal_create_order', [__CLASS__, 'create_order']);
        add_action('wp_ajax_nopriv_eventqora_paypal_create_order', [__CLASS__, 'create_order']);
        add_action('wp_ajax_eventqora_paypal_capture_order', [__CLASS__, 'capture_order']);
        add_action('wp_ajax_nopriv_eventqora_paypal_capture_order', [__CLASS__, 'capture_order']);
        add_action('wp_ajax_evqra_paypal_test_connection', [__CLASS__, 'test_connection']);
    }

    public static function create_order() {
        $booking_id = absint(filter_input(INPUT_POST, 'booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        self::authorize($booking_id);
        if (!EVQRA_Payment_Handler::is_gateway_ready('paypal')) {
            wp_send_json_error(['code'=>'payment_not_configured','message'=>__('The selected payment gateway is unavailable.','eventqora')],503);
        }
        $context = [
            'payment_token'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'idempotency_key'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'request_id'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
        ];
        $result = EVQRA_Core_Services::payments()->create($booking_id,'paypal',$context);
        if (is_wp_error($result)) self::error($result);
        wp_send_json_success([
            'transaction_id'=>absint($result['transaction_id'] ?? 0),
            'order_id'=>sanitize_text_field($result['provider_reference'] ?? ''),
            'provider_reference'=>sanitize_text_field($result['provider_reference'] ?? ''),
        ]);
    }

    public static function capture_order() {
        $booking_id = absint(filter_input(INPUT_POST, 'booking_id', FILTER_SANITIZE_NUMBER_INT) ?: 0);
        $provider_reference = sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'order_id', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        self::authorize($booking_id);
        if (!$provider_reference) wp_send_json_error(['code'=>'invalid_payment_request','message'=>__('Invalid PayPal order.','eventqora')],400);
        if (!EVQRA_Payment_Handler::is_gateway_ready('paypal')) {
            wp_send_json_error(['code'=>'payment_not_configured','message'=>__('The selected payment gateway is unavailable.','eventqora')],503);
        }
        $context = [
            'gateway_id'=>'paypal',
            'provider_reference'=>$provider_reference,
            'payment_token'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'idempotency_key'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
            'request_id'=>sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'idempotency_key', FILTER_SANITIZE_SPECIAL_CHARS) ?: '')),
        ];
        $result = EVQRA_Core_Services::payments()->capture($booking_id,$context);
        if (is_wp_error($result)) self::error($result);
        wp_send_json_success($result);
    }

    public static function test_connection() {
        if (!current_user_can('manage_options')) wp_send_json_error(['code'=>'forbidden','message'=>__('You are not authorized to test payment configuration.','eventqora')],403);
        check_ajax_referer('evqra_paypal_test_connection','nonce');
        $gateway = EVQRA_Payment_Handler::get_gateway('paypal');
        $result = $gateway && method_exists($gateway,'test_connection') ? $gateway->test_connection() : new WP_Error('gateway_missing',__('The PayPal gateway is unavailable.','eventqora'));
        if (is_wp_error($result)) {
            if ($gateway && method_exists($gateway,'connection_fingerprint')) {
                update_option('evqra_paypal_connection_status','failed',false);
                update_option('evqra_paypal_connection_fingerprint',$gateway->connection_fingerprint(),false);
            }
            self::error($result,502);
        }
        if ($gateway && method_exists($gateway,'connection_fingerprint')) {
            update_option('evqra_paypal_connection_status','verified',false);
            update_option('evqra_paypal_connection_fingerprint',$gateway->connection_fingerprint(),false);
        }
        wp_send_json_success(['code'=>'connection_verified','message'=>__('PayPal connection verified successfully for the selected environment.','eventqora')]);
    }

    private static function authorize($booking_id) {
        check_ajax_referer('evqra_paypal_' . $booking_id, 'nonce');
        if (!$booking_id || get_post_type($booking_id) !== 'evqra_booking') wp_send_json_error(['code'=>'invalid_booking','message'=>__('Invalid booking.','eventqora')],400);
        $token = sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'payment_token', FILTER_SANITIZE_SPECIAL_CHARS) ?: ''));
        $expected = EVQRA_Core::payment_token($booking_id);
        if (!$token || !$expected || !hash_equals((string)$expected,(string)$token)) wp_send_json_error(['code'=>'invalid_payment_token','message'=>__('Invalid payment token.','eventqora')],403);
        if (!EVQRA_Core::can_access_booking_payment($booking_id)) wp_send_json_error(['code'=>'forbidden','message'=>__('You are not authorized to pay for this booking.','eventqora')],403);
    }

    private static function error(WP_Error $error, $status = 400) {
        $data=$error->get_error_data();
        $status=is_array($data)&&!empty($data['status'])?absint($data['status']):$status;
        wp_send_json_error(['code'=>sanitize_key($error->get_error_code()),'message'=>wp_strip_all_tags($error->get_error_message())],$status);
    }
}
EVQRA_PayPal_AJAX_Compatibility::boot();
