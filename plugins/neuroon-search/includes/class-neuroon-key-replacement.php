<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Key_Replacement {

    const REJECTED = 'verification_rejected';
    const UNAVAILABLE = 'verification_unavailable';

    public static function classify_status($status_code) {
        return in_array((int) $status_code, array(401, 403), true) ? self::REJECTED : self::UNAVAILABLE;
    }

    public static function is_connected() {
        return (bool) get_option('neuroon_verified', false) && neuroon_get_api_key() !== '';
    }

    public static function keeps_connection(WP_Error $error, $api_key) {
        if (!self::is_connected()) {
            return false;
        }

        if ($error->get_error_code() !== self::REJECTED) {
            return true;
        }

        return neuroon_get_api_key() !== $api_key;
    }

    public static function failure_message(WP_Error $error, $api_key) {
        if (!self::keeps_connection($error, $api_key)) {
            /* translators: %s: verification error message */
            return sprintf(esc_html__('Verification failed: %s', 'neuroon-search'), $error->get_error_message());
        }

        if ($error->get_error_code() === self::REJECTED) {
            return esc_html__('That API Key is not valid. Your store is still connected with the previous API Key.', 'neuroon-search');
        }

        return self::unavailable_message($api_key);
    }

    private static function unavailable_message($api_key) {
        if (neuroon_get_api_key() === $api_key) {
            return esc_html__('We could not verify the API Key right now. Your store is still connected with the same API Key.', 'neuroon-search');
        }

        return esc_html__('We could not verify the new API Key right now. Your store is still connected with the previous API Key.', 'neuroon-search');
    }

    public static function reject(WP_Error $error, $api_key) {
        $message = self::failure_message($error, $api_key);
        self::discard_unverified_state($error, $api_key);

        return $message;
    }

    public static function discard_unverified_state(WP_Error $error, $api_key) {
        if ($error->get_error_code() !== self::REJECTED || self::keeps_connection($error, $api_key)) {
            return;
        }

        delete_option('neuroon_api_key');
        delete_option('neuroon_shop_id');
        delete_option('neuroon_verification_code');
        update_option('neuroon_verified', false);
    }

    public static function store_verified_key($api_key, array $verification) {
        $encrypted_key = Neuroon_Crypto::encrypt($api_key);
        if ($encrypted_key === false) {
            return false;
        }

        update_option('neuroon_api_key', $encrypted_key, false);
        update_option('neuroon_shop_id', $verification['shopId'], false);
        update_option('neuroon_verification_code', $verification['verificationCode'], false);
        update_option('neuroon_verified', true);
        self::forget_failures_of_the_previous_connection();

        return true;
    }

    public static function reset_failures_when_connected($old_value, $new_value) {
        if (!$old_value && $new_value) {
            self::forget_failures_of_the_previous_connection();
        }
    }

    private static function forget_failures_of_the_previous_connection() {
        update_option('neuroon_autosync_consecutive_failures', 0);
        update_option('neuroon_autosync_consecutive_batch_failures', 0);
        delete_option('neuroon_autosync_last_error');
        delete_transient('neuroon_autosync_circuit_open');
        delete_transient('neuroon_autosync_circuit_ttl');
    }
}
