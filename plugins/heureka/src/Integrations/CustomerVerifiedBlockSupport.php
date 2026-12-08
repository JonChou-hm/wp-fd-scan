<?php

namespace Heureka\Integrations;

use Heureka\Repositories\SettingsRepository;
use Heureka\Woocommerce;
use WC_Order;

/**
 * Block checkout support for Heureka Customer Verified (Ověřeno zákazníky).
 *
 * Registers an additional checkout field for WooCommerce Blocks and wires the
 * order-processing handler that mirrors the classic checkout behaviour.
 */
class CustomerVerifiedBlockSupport {

	public const FIELD_ID            = 'heureka/optout';
	public const META_KEY_CHOICE     = '_heureka_optout_choice';
	public const META_KEY_AGREEMENT  = '_heureka_optout_agreement';

	public function __construct(
		private Woocommerce $woocommerce,
		private SettingsRepository $settings_repository
	) {
	}

	/**
	 * Hook into WooCommerce lifecycle. Called from Woocommerce::__construct after feature check.
	 */
	public function setup(): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Package' ) ) {
			return;
		}

		add_action( 'woocommerce_init', array( $this, 'register_checkout_field' ) );
		add_filter( 'woocommerce_set_additional_field_value', array( $this, 'save_field_metadata' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'handle_block_checkout_order' ) );
	}

	/**
	 * Register the opt-out / opt-in checkbox as a native Blocks checkout field.
	 */
	public function register_checkout_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		if ( ! $this->settings_repository->get_customer_verified_setting( 'enable_optout' ) ) {
			return;
		}

		$label = (string) $this->settings_repository->get_customer_verified_setting( 'enable_optout_text' );

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::FIELD_ID,
				'label'    => $label,
				'location' => 'order',
				'type'     => 'checkbox',
				'default'  => false,
			)
		);
	}

	/**
	 * Persist the user's choice as order meta so it survives into the order processing step.
	 *
	 * @param string    $key
	 * @param mixed     $value
	 * @param string    $group
	 * @param WC_Order  $wc_object
	 */
	public function save_field_metadata( $key, $value, $group, $wc_object ) {
		if ( self::FIELD_ID !== $key ) {
			return;
		}

		if ( $wc_object instanceof WC_Order ) {
			$wc_object->update_meta_data( self::META_KEY_CHOICE, $value ? 'yes' : 'no' );
		}
	}

	/**
	 * After the block checkout creates the order, apply opt-in/opt-out logic identical to
	 * the classic checkout flow (dedup, order note, meta agreement, send or skip).
	 */
	public function handle_block_checkout_order( WC_Order $order ): void {
		$this->woocommerce->process_customer_verified_order( $order, (string) $order->get_meta( self::META_KEY_CHOICE ) );
	}
}
