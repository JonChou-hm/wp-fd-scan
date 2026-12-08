<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * HTTP Client for Omni by Devlusion (/v1/plugin/*)
 * Sends active Bearer key (omni_live_* or omni_test_*), X-Omni-Site-URL (home_url()),
 * and X-Omni-Mode (LIVE or SIMULATION) for strict 1-site-per-package verification.
 */
class Omni_API_Client {
    public static function get_mode(): string {
        return get_option('omni_mode', 'SIMULATION') === 'LIVE' ? 'LIVE' : 'SIMULATION';
    }

    public static function allows_custom_api_url(): bool {
        return defined('OMNI_ALLOW_CUSTOM_API_URL') && OMNI_ALLOW_CUSTOM_API_URL;
    }

    public static function get_api_url(): string {
        $prod = defined('OMNI_PROD_API_URL') ? OMNI_PROD_API_URL : 'https://api.omni.devlusion.com';
        if (!self::allows_custom_api_url()) {
            return rtrim($prod, '/');
        }
        $raw = trim((string) get_option('omni_api_url', $prod));
        return rtrim($raw ?: $prod, '/');
    }

    public static function get_active_key(): string {
        if (self::get_mode() === 'LIVE') {
            return trim((string) get_option('omni_live_api_key', ''));
        }
        return trim((string) get_option('omni_staging_api_key', ''));
    }

    /**
     * Returns true once the store administrator has explicitly opted in
     * (via "Activate Free COD Shield", which provisions a site-bound shop token)
     * or manually saved an active API key. Merchant ID (MCH-*) is optional for
     * zero-account out-of-the-box stores and only required when linking to a
     * Merchant Portal account.
     */
    public static function is_connected(): bool {
        return self::get_active_key() !== '';
    }

    public static function post(string $path, array $body) {
        $key = self::get_active_key();
        $merchant_id = trim((string) get_option('omni_merchant_id', ''));
        if (empty($key)) {
            return new WP_Error('omni_missing_key', 'Please click "Activate Free COD Shield (Opt-In)" or enter your Omni API Key in WooCommerce -> Settings -> Omni by Devlusion.');
        }

        $headers = [
            'Content-Type'    => 'application/json',
            'Authorization'   => 'Bearer ' . $key,
            'X-Omni-Store-ID' => trim((string) get_option('omni_store_id', '')),
            'X-Omni-Site-URL' => home_url(),
            'X-Omni-Mode'     => self::get_mode(),
        ];
        if ($merchant_id !== '') {
            $headers['X-Omni-Merchant-ID'] = $merchant_id;
        }

        $response = wp_remote_post(self::get_api_url() . $path, [
            'timeout' => 10,
            'headers' => $headers,
            'body'    => wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code >= 400) {
            $msg = is_array($data) && !empty($data['message']) ? $data['message'] : ('HTTP ' . $code);
            return new WP_Error('omni_api_error', $msg);
        }
        return is_array($data) ? $data : [];
    }

    public static function get(string $path) {
        $key = self::get_active_key();
        $merchant_id = trim((string) get_option('omni_merchant_id', ''));
        if (empty($key)) {
            return new WP_Error('omni_missing_creds', 'Please click "Activate Free COD Shield (Opt-In)" or configure your API Key in WooCommerce -> Settings -> Omni by Devlusion.');
        }

        $headers = [
            'Authorization'   => 'Bearer ' . $key,
            'X-Omni-Store-ID' => trim((string) get_option('omni_store_id', '')),
            'X-Omni-Site-URL' => home_url(),
            'X-Omni-Mode'     => self::get_mode(),
        ];
        if ($merchant_id !== '') {
            $headers['X-Omni-Merchant-ID'] = $merchant_id;
        }

        $response = wp_remote_get(self::get_api_url() . $path, [
            'timeout' => 10,
            'headers' => $headers,
        ]);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code >= 400) {
            $msg = is_array($data) && !empty($data['message']) ? $data['message'] : ('HTTP ' . $code);
            return new WP_Error('omni_api_error', $msg);
        }
        return is_array($data) ? $data : [];
    }
}
