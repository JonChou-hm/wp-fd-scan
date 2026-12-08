<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Settings;

use Buckmerce\NelloPay\NelloPay\Webhook\WebhookAuthenticator;

/**
 * Keeps the two keys write-only in the WooCommerce REST API, as they are on the settings screen.
 *
 * WooCommerce's payment gateway routes (/wc/v1–v3/payment_gateways) return every setting of a
 * gateway to whoever may manage WooCommerce — including a REST API key with read permission that
 * a merchant handed to another system. The API key and the webhook key are removed from those
 * answers. A write through the same routes follows the rules of the settings screen: an empty
 * value keeps the stored key, and a value the settings screen would refuse is not saved.
 * Removing a key stays an explicit action of the settings screen.
 */
final class RestSecretsGuard
{
    public const SECRETS = array('api_key', 'webhook_key');

    public function register(): void
    {
        add_filter('woocommerce_rest_prepare_payment_gateway', array($this, 'hide'), 10, 2);
        add_filter('woocommerce_gateway_' . Settings::GATEWAY_ID . '_settings_values', array($this, 'keep'));
    }

    /**
     * @param mixed $response
     * @param mixed $gateway
     * @return mixed
     */
    public function hide($response, $gateway)
    {
        if (! $response instanceof \WP_REST_Response || ! $gateway instanceof \WC_Payment_Gateway || Settings::GATEWAY_ID !== $gateway->id) {
            return $response;
        }
        $data = $response->get_data();
        if (! is_array($data) || ! is_array($data['settings'] ?? null)) {
            return $response;
        }
        foreach (self::SECRETS as $key) {
            if (is_array($data['settings'][$key] ?? null)) {
                $data['settings'][$key]['value'] = '';
            }
        }
        $response->set_data($data);
        return $response;
    }

    /**
     * @param mixed $settings The values WooCommerce is about to store after a REST update.
     * @return mixed
     */
    public function keep($settings)
    {
        if (! is_array($settings)) {
            return $settings;
        }
        $stored = get_option(Settings::OPTION, array());
        $stored = is_array($stored) ? $stored : array();
        foreach (self::SECRETS as $key) {
            $previous = is_string($stored[$key] ?? null) ? $stored[$key] : '';
            $value = is_string($settings[$key] ?? null) ? trim($settings[$key]) : '';
            $acceptable = 'webhook_key' === $key ? WebhookAuthenticator::is_acceptable_key($value) : Settings::is_acceptable_api_key($value);
            $settings[$key] = $acceptable ? $value : $previous;
        }
        return $settings;
    }
}
