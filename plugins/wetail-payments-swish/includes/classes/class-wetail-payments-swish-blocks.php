<?php

namespace Wetail\Payments\Swish;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Blocks Support Class
 * Handles WooCommerce Blocks integration for Swish Payment Gateway
 *
 * @since 1.0.0
 */
final class Wetail_Payments_Swish_Blocks extends AbstractPaymentMethodType {
	/**
	 * Payment method name/id/handle
	 *
	 * @var string
	 */
	protected $name = 'wetail_swish';

	/**
	 * The gateway instance.
	 *
	 * @var WC_Wetail_Payments_Swish_Gateway
	 */
	private $gateway;

	/**
	 * Initializes the payment method.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function initialize(): void {
		$this->settings = get_option( 'woocommerce_wetail_swish_settings', [] );
		$gateways       = WC()->payment_gateways->payment_gateways();
		$this->gateway  = $gateways[ $this->name ];

		add_action( 'woocommerce_rest_checkout_process_payment_with_context',
			array( $this, 'woocommerce_rest_checkout_process_payment_with_context_handler' ),
			10, 2 );
	}

	/**
	 * Handles the WooCommerce REST API checkout process payment flow with the provided context.
	 *
	 * This method is responsible for processing payment requests during checkout using the
	 * specified payment method and context. It verifies the payment method instance and
	 * applies the required context for the Swish payment gateway.
	 *
	 * @param $context \Automattic\WooCommerce\StoreApi\Payments\PaymentContext The checkout context containing payment method and relevant data.
	 * @param $result \Automattic\WooCommerce\StoreApi\Payments\PaymentResult An object that holds the result of the payment process to be modified.
	 *
	 * @return void
	 */
	public function woocommerce_rest_checkout_process_payment_with_context_handler( $context, $result ) {
		if ( $context->payment_method === $this->name ) {
			try {
				$pg_instance = $context->get_payment_method_instance();
				//wc_add_notice('Early notice test', 'error');
				if ( $pg_instance instanceof WC_Wetail_Payments_Swish_Gateway ) {
					$pg_instance->set_blocks_checkout_context( $context, $result, $this );
                    Wetail_Payments_Swish::log( 'Forwarded context.' );
//					$result->
				}
			} catch ( \Exception $e ) {
                Wetail_Payments_Swish::log( $e->getMessage() );
			}
		}
	}

	/**
	 * Returns if this payment method is active.
	 *
	 * @return boolean
	 */
	public function is_active(): bool {
		return $this->gateway->is_available();
	}

	/**
	 * Returns an array of scripts/handles to be registered for this payment method.
	 *
	 * @return array
	 */
	public function get_payment_method_script_handles(): array {
		wp_register_script(
			'wetail-swish-blocks',
			URL . '/assets/js/blocks.js',
			array(
				'wc-blocks-registry',
				'wc-settings',
				'wp-element',
				'wp-html-entities',
				'wc-blocks-checkout'
			),
			VERSION . '-' . filemtime( PATH . '/assets/js/blocks.js' ),
			true
		);

		return array(
			'wetail-swish-blocks'
		);
	}

	/**
	 * Returns an array of key=>value pairs of data made available to the payment methods script.
	 *
	 * @return array
	 */
	public function get_payment_method_data(): array {
		return [
			'title'       => $this->get_setting( 'title' ),
			'description' => $this->get_setting( 'description' ),
			'icon'         => URL . '/assets/images/swish/swish-payment-logo.svg',
//			'testmode'    => $this->is_test_mode(),
			'is_active'  => $this->is_active(),
			'supports'    => $this->get_supported_features()
		];
	}

	/**
	 * Check if test mode is enabled
	 *
	 * @return boolean
	 * @since 1.0.0
	 */
	private function is_test_mode(): bool {
		return 'production' !== $this->get_setting( 'api_type' );
	}

	/**
	 * Returns an array of supported features.
	 *
	 * @return array
	 */
	public function get_supported_features(): array {
		return  array_filter( $this->gateway->supports, [ $this->gateway, 'supports' ] );
	}

}

