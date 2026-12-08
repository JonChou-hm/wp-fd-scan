<?php

if (!defined('ABSPATH')) {
    exit;
}

// Nonce verification is intentionally omitted.
// All access is protected via sapient_seo_api_key_permission(), which checks a secure API key header.
// Permission callback: Validate API Key
if (!function_exists('sapient_seo_api_key_permission')) {
    function sapient_seo_api_key_permission(WP_REST_Request $request) {
        $provided_api_key = $request->get_header('X-API-KEY');
        $expected_api_key = get_option('sapientseo_secret_header');

        if (!$provided_api_key) {
            return new WP_Error('no_api_key', 'API key is missing.', ['status' => 403]);
        }

        if (!$expected_api_key || $provided_api_key !== $expected_api_key) {
            return new WP_Error('invalid_api_key', 'The provided API key is invalid.', ['status' => 403]);
        }

        return true;
    }
}