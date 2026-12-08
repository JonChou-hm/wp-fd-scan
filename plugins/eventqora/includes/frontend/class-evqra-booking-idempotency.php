<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Prevent duplicate processing of the same frontend booking request.
 */
final class EVQRA_Booking_Idempotency {
    private const OPTION_PREFIX  = 'evqra_booking_request_';
    private const PROCESSING_TTL = 10 * MINUTE_IN_SECONDS;
    private const COMPLETED_TTL  = HOUR_IN_SECONDS;

    private static $option_name = '';
    private static $request_id = '';
    private static $claimed = false;
    private static $booking_id = 0;

    /**
     * Claim a client request once after nonce validation and input normalization.
     * Missing request IDs remain supported for legacy callers and are not deduped.
     *
     * @param array $context Normalized booking inputs used to bind the request ID.
     * @return bool True when the request is actively owned by this request.
     */
    public static function begin(array $context) {
        $request_id = filter_input(INPUT_POST, 'booking_request_id', FILTER_SANITIZE_SPECIAL_CHARS)
            ? sanitize_text_field(wp_unslash(filter_input(INPUT_POST, 'booking_request_id', FILTER_SANITIZE_SPECIAL_CHARS)))
            : '';

        if ('' === $request_id) {
            return false;
        }

        if (!preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $request_id)) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_booking_request',
                    'message' => __('The booking request could not be verified. Please refresh and try again.', 'eventqora'),
                ],
                400
            );
        }

        $fingerprint = hash('sha256', wp_json_encode($context));
        $option_name = self::OPTION_PREFIX . substr(hash('sha256', $request_id), 0, 32);
        $claim = [
            'fingerprint'  => $fingerprint,
            'created_at'   => time(),
            'booking_id'   => 0,
            'completed_at' => 0,
        ];

        if (add_option($option_name, $claim, '', 'no')) {
            self::$option_name = $option_name;
            self::$request_id = $request_id;
            self::$claimed = true;
            add_action('shutdown', [__CLASS__, 'finish'], 999);
            return true;
        }

        $state = get_option($option_name, []);
        if (!is_array($state)) {
            delete_option($option_name);
            if (add_option($option_name, $claim, '', 'no')) {
                self::$option_name = $option_name;
                self::$request_id = $request_id;
                self::$claimed = true;
                add_action('shutdown', [__CLASS__, 'finish'], 999);
                return true;
            }

            wp_send_json_error(
                [
                    'code'    => 'booking_request_conflict',
                    'message' => __('This booking request is already being processed. Please try again shortly.', 'eventqora'),
                ],
                409
            );
        }

        $stored_fingerprint = isset($state['fingerprint']) ? (string) $state['fingerprint'] : '';
        if ('' === $stored_fingerprint || !hash_equals($stored_fingerprint, $fingerprint)) {
            wp_send_json_error(
                [
                    'code'    => 'invalid_booking_request',
                    'message' => __('This booking request does not match the original request.', 'eventqora'),
                ],
                409
            );
        }

        $booking_id = absint($state['booking_id'] ?? 0);
        if ($booking_id && 'evqra_booking' === get_post_type($booking_id)) {
            self::replay($booking_id);
        }

        $created_at = absint($state['created_at'] ?? 0);
        if ($created_at && $created_at < (time() - self::PROCESSING_TTL)) {
            delete_option($option_name);
            if (add_option($option_name, $claim, '', 'no')) {
                self::$option_name = $option_name;
                self::$request_id = $request_id;
                self::$claimed = true;
                add_action('shutdown', [__CLASS__, 'finish'], 999);
                return true;
            }
        }

        wp_send_json_error(
            [
                'code'    => 'booking_request_in_progress',
                'message' => __('This booking request is already being processed. Please wait a moment and try again.', 'eventqora'),
            ],
            409
        );
    }

    /**
     * Record the booking produced by the claimed request.
     *
     * @param int $booking_id Booking post ID.
     * @return void
     */
    public static function record($booking_id) {
        if (!self::$claimed || '' === self::$request_id) {
            return;
        }

        self::$booking_id = absint($booking_id);
        if (self::$booking_id) {
            update_post_meta(self::$booking_id, '_evqra_booking_request_id', self::$request_id);
        }
    }

    /**
     * Return a successful response for a retried identical request.
     *
     * @param int $booking_id Existing booking post ID.
     * @return never
     */
    private static function replay($booking_id) {
        $event_id = absint(get_post_meta($booking_id, '_evqra_booking_event_id', true));
        $status = sanitize_key(get_post_meta($booking_id, '_evqra_booking_status', true));
        $total = (float) get_post_meta($booking_id, '_evqra_total_price', true);
        $user_id = get_current_user_id();
        $redirect = $event_id ? get_permalink($event_id) : home_url('/');

        if ($total <= 0) {
            if ($user_id) {
                $redirect = add_query_arg('payment', 'free', home_url('/my-bookings/'));
            } else {
                $redirect = add_query_arg('booking_success', 1, $redirect);
            }
        } elseif ('pending_payment' === $status) {
            $payment_page_id = absint(get_option('evqra_payment_page_id'));
            $payment_url = $payment_page_id ? get_permalink($payment_page_id) : home_url('/payment-process/');
            $redirect = add_query_arg(
                [
                    'evqra_process_payment' => 'yes',
                    'booking_id'            => $booking_id,
                    'gateway'               => sanitize_key(
                        get_post_meta($booking_id, '_evqra_payment_gateway', true)
                        ?: (class_exists('EVQRA_Payment_Handler') ? EVQRA_Payment_Handler::first_ready_gateway('') : 'paypal')
                    ),
                    'evqra_payment_token'   => class_exists('EVQRA_Core') ? EVQRA_Core::payment_token($booking_id) : '',
                ],
                $payment_url
            );
        } elseif ($user_id) {
            $redirect = add_query_arg('payment', 'success', home_url('/my-bookings/'));
        }

        wp_send_json_success(
            [
                'message'    => __('Your booking request has already been completed.', 'eventqora'),
                'redirect'   => $redirect,
                'booking_id' => $booking_id,
                'idempotent' => true,
            ]
        );
    }

    /**
     * Abort a claimed request after a booking was created but a later step failed.
     *
     * @return void
     */
    public static function abort() {
        if (!self::$claimed || '' === self::$option_name) {
            return;
        }

        delete_option(self::$option_name);
        self::$claimed = false;
        self::$booking_id = 0;
    }

    /**
     * Finalize the claim at the end of the request.
     *
     * @return void
     */
    public static function finish() {
        if (!self::$claimed || '' === self::$option_name) {
            return;
        }

        $state = get_option(self::$option_name, []);
        if (!is_array($state)) {
            self::$claimed = false;
            return;
        }

        if (self::$booking_id) {
            $state['booking_id'] = self::$booking_id;
            $state['completed_at'] = time();
            update_option(self::$option_name, $state, 'no');
        } else {
            delete_option(self::$option_name);
        }

        self::$claimed = false;
    }
}
