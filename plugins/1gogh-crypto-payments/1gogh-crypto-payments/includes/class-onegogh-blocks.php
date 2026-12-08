<?php

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Registers the gateway with the block-based checkout. Availability per cart (currency
 * without a rate) is still decided by OneGogh_Gateway::is_available() on the server.
 */
class OneGogh_Blocks extends AbstractPaymentMethodType
{
    const SCRIPT_HANDLE = 'onegogh-crypto-blocks';

    /** @var string */
    protected $name = 'onegogh_crypto';

    /**
     * @return void
     */
    public function initialize()
    {
        $this->settings = get_option('woocommerce_onegogh_crypto_settings', []);
    }

    /**
     * @return bool
     */
    public function is_active()
    {
        return ($this->settings['enabled'] ?? 'no') === 'yes';
    }

    /**
     * @return string[]
     */
    public function get_payment_method_script_handles()
    {
        wp_register_script(
            self::SCRIPT_HANDLE,
            plugins_url('assets/js/blocks.js', ONEGOGH_CRYPTO_FILE),
            ['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'],
            ONEGOGH_CRYPTO_VERSION,
            true
        );

        return [self::SCRIPT_HANDLE];
    }

    /**
     * @return array<string, mixed>
     */
    public function get_payment_method_data()
    {
        return [
            'title' => $this->settings['title'] ?? '',
            'description' => $this->settings['description'] ?? '',
            'supports' => ['products'],
        ];
    }
}
