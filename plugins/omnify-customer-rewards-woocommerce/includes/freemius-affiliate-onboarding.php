<?php
/**
 * Freemius Affiliate Onboarding Helper & Application API.
 *
 * Implements the Freemius Affiliate Onboarding workflow as documented in:
 * https://freemius.com/help/documentation/affiliate-platform/onboarding-affiliate-marketers/
 *
 * Program ID: 3568
 * Product ID: 35573 (Omnify Customer Rewards Pro / RewardMate)
 *
 * @package RewardMate
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('REWARDMATE_FS_AFFILIATE_PROGRAM_ID')) {
    define('REWARDMATE_FS_AFFILIATE_PROGRAM_ID', '3568');
}

if (!defined('REWARDMATE_FS_PRODUCT_ID')) {
    define('REWARDMATE_FS_PRODUCT_ID', '35573');
}

if (!function_exists('rewardmate_submit_freemius_affiliate_application')) {
    /**
     * Submit an affiliate application to Freemius using the backend API.
     *
     * @param array $params {
     *     @type string $name                         Full name of applicant (Required).
     *     @type string $email                        Email address of applicant (Required).
     *     @type string $domain                       Primary marketing domain without http/https (Required).
     *     @type string $paypal_email                 Optional PayPal email for payouts.
     *     @type array  $additional_domains           Optional array of additional promotion domains.
     *     @type string $promotional_methods          Optional comma-separated ('social_media', 'mobile_apps').
     *     @type string $stats_description            Optional reach statistics.
     *     @type string $promotion_method_description Optional description of promotional strategy.
     *     @type string $state                        Defaults to 'pending'.
     * }
     * @param string $dev_id      Freemius Developer ID.
     * @param string $secret_key  Freemius Developer Secret Key (sk_...).
     * @param string $public_key  Freemius Developer Public Key (pk_...).
     * @return array|WP_Error Response data or WP_Error.
     */
    function rewardmate_submit_freemius_affiliate_application(array $params, $dev_id = '', $secret_key = '', $public_key = '') {
        $product_id         = REWARDMATE_FS_PRODUCT_ID;
        $affiliate_terms_id = REWARDMATE_FS_AFFILIATE_PROGRAM_ID;

        // Validate required fields.
        if (empty($params['name']) || empty($params['email']) || empty($params['domain'])) {
            return new WP_Error('missing_required_fields', __('Name, email, and primary domain are required to apply for the affiliate program.', 'rewardmate'));
        }

        // Strip protocols from domain.
        $domain = preg_replace('#^https?://#', '', trim($params['domain']));
        $domain = rtrim($domain, '/');

        $payload = array(
            'name'                         => sanitize_text_field($params['name']),
            'email'                        => sanitize_email($params['email']),
            'domain'                       => sanitize_text_field($domain),
            'state'                        => !empty($params['state']) ? sanitize_text_field($params['state']) : 'pending',
        );

        if (!empty($params['paypal_email'])) {
            $payload['paypal_email'] = sanitize_email($params['paypal_email']);
        }

        if (!empty($params['additional_domains']) && is_array($params['additional_domains'])) {
            $payload['additional_domains'] = array_map(function($d) {
                $cleaned = preg_replace('#^https?://#', '', trim($d));
                return rtrim($cleaned, '/');
            }, $params['additional_domains']);
        }

        if (!empty($params['promotional_methods'])) {
            $payload['promotional_methods'] = sanitize_text_field($params['promotional_methods']);
        }

        if (!empty($params['stats_description'])) {
            $payload['stats_description'] = sanitize_textarea_field($params['stats_description']);
        }

        if (!empty($params['promotion_method_description'])) {
            $payload['promotion_method_description'] = sanitize_textarea_field($params['promotion_method_description']);
        }

        // If Freemius PHP SDK class is available.
        if (class_exists('Freemius_Api') && !empty($dev_id) && !empty($secret_key)) {
            try {
                $api = new Freemius_Api(
                    'developer',
                    $dev_id,
                    !empty($public_key) ? $public_key : 'pk_c48d3eb93f8eee53da8c10848016a',
                    $secret_key
                );

                $endpoint = "/plugins/{$product_id}/aff/{$affiliate_terms_id}/affiliates.json";
                $result   = $api->Api($endpoint, 'POST', $payload);

                return is_object($result) ? (array) $result : $result;
            } catch (Exception $e) {
                return new WP_Error('freemius_api_exception', $e->getMessage());
            }
        }

        // Fallback: Direct REST call if SDK is not initialized.
        $endpoint_url = "https://api.freemius.com/v1/plugins/{$product_id}/aff/{$affiliate_terms_id}/affiliates.json";

        $response = wp_remote_post($endpoint_url, array(
            'timeout' => 20,
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body'    => wp_json_encode($payload),
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }
}
