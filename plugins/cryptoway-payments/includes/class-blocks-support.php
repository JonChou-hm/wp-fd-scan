<?php
/**
 * Block checkout (WooCommerce Blocks) support.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class Blocks_Support extends AbstractPaymentMethodType {

    /** Must match Gateway::$id. */
    protected $name = 'cryptoway';

    public function initialize(): void {
        $this->settings = get_option( 'woocommerce_cryptoway_settings', [] );
    }

    /**
     * The condition must match Gateway::is_available(): otherwise the block
     * checkout shows the method without API keys and payment fails.
     */
    public function is_active(): bool {

        if ( 'yes' !== ( $this->settings['enabled'] ?? 'no' ) ) {
            return false;
        }

        $gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : [];
        $gateway  = $gateways[ $this->name ] ?? null;

        if ( $gateway instanceof Gateway ) {
            return $gateway->is_available();
        }

        // Fallback for when the gateway list has not been built yet.
        return '' !== trim( (string) ( $this->settings['api_key_id'] ?? '' ) )
            && '' !== trim( (string) ( $this->settings['api_key_secret'] ?? '' ) );
    }

    public function get_payment_method_script_handles(): array {
        wp_register_script(
            'cryptoway-blocks',
            CRYPTOWAY_PLUGIN_URL . 'assets/js/blocks.js',
            [ 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n' ],
            CRYPTOWAY_VERSION,
            true
        );

        if ( function_exists( 'wp_set_script_translations' ) ) {
            wp_set_script_translations( 'cryptoway-blocks', 'cryptoway-payments', CRYPTOWAY_PLUGIN_DIR . 'languages' );
        }

        return [ 'cryptoway-blocks' ];
    }

    public function get_payment_method_data(): array {

        // The same language-aware strings as in the classic checkout.
        $strings = Gateway::resolved_strings( (array) $this->settings );

        return [
            'title'       => $strings['title'],
            'description' => $strings['description'],
            'icon'        => Brand::wordmark_uri(),
            'iconDark'    => Brand::wordmark_uri( true ),
            'iconWidth'   => Brand::WORDMARK_W,
            'iconHeight'  => Brand::WORDMARK_H,
            'coins'       => array_slice( Coins::for_checkout( Gateway::supported_coins() ), 0, Gateway::COINS_SHOWN ),
            'moreCount'   => max( 0, count( Gateway::supported_coins() ) - Gateway::COINS_SHOWN ),
            'supports'    => $this->get_supported_features(),
        ];
    }
}
