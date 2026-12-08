<?php

if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Key_Verification {

    public static function verify($api_key, $domain) {
        $response = Neuroon_Rate_Limit_Handler::request(
            neuroon_get_api_url() . '/plugin/shops/verify',
            array(
                'method' => 'POST',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Content-Type' => 'application/json',
                    'Origin' => $domain,
                ),
                'body' => wp_json_encode(array(
                    'domain' => $domain,
                )),
                'timeout' => 15,
            ),
            'verify-action'
        );

        if (is_wp_error($response)) {
            return new WP_Error(Neuroon_Key_Replacement::UNAVAILABLE, $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200) {
            return new WP_Error(Neuroon_Key_Replacement::classify_status($status_code), self::error_message($data));
        }

        return $data;
    }

    public static function error_message($data) {
        if (is_array($data) && 'origin.mismatch' === ($data['code'] ?? '')) {
            return __('Neuroon has this store at another address than this site. Nothing has been sent: connect the store again with "Connect with Neuroon" in the Neuroon connection screen.', 'neuroon-search');
        }

        $api_message = $data['message'] ?? $data['error'] ?? '';

        if (is_string($api_message) && '' !== $api_message) {
            return sanitize_text_field($api_message);
        }

        return __('Verification failed. Please check your API Key and try again.', 'neuroon-search');
    }

    public static function resolve_submitted_key($is_retry_existing_key, $submitted_key) {
        if (empty($submitted_key) && $is_retry_existing_key) {
            return neuroon_get_api_key();
        }

        return $submitted_key;
    }

    public static function record_first_activation_consent($data_consent, $tracking_consent) {
        if (!$data_consent) {
            return false;
        }

        update_option('neuroon_data_processing_consent', true);
        update_option('neuroon_data_processing_consent_at', current_time('mysql', true));
        update_option('neuroon_tracking_consent', $tracking_consent);
        update_option('neuroon_tracking_consent_at', current_time('mysql', true));

        return true;
    }
}
