<?php
/**
 * Order currency records.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Exchange;

/**
 * Records the rate an order was placed at and keeps order pages in the order's currency.
 *
 * WooCommerce stores the order currency itself (from get_woocommerce_currency() at checkout),
 * and refunds, emails and admin screens all format amounts with it, so nothing else is needed.
 * Meta is written through the CRUD API, which works with HPOS and posts storage alike.
 */
final class Orders {

	public const META_BASE_CURRENCY = '_pegfx_base_currency';
	public const META_RATE          = '_pegfx_rate';
	public const META_RATE_SOURCE   = '_pegfx_rate_source';
	public const META_BASE_TOTAL    = '_pegfx_base_total';

	/**
	 * Create the hooks.
	 *
	 * @param Context  $context  Request context.
	 * @param Exchange $exchange Conversions.
	 */
	public function __construct(
		private readonly Context $context,
		private readonly Exchange $exchange
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record_rate' ), 999 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'record_rate' ), 999 );
		add_action( 'wp', array( $this, 'force_order_currency' ), 0 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_admin_details' ) );
	}

	/**
	 * Show the recorded currency and rate on the admin order screen.
	 *
	 * @param mixed $order Order being edited.
	 * @return void
	 */
	public function render_admin_details( $order ): void {
		if ( ! $order instanceof \WC_Order || '' === (string) $order->get_meta( self::META_RATE ) ) {
			return;
		}
		$base = (string) $order->get_meta( self::META_BASE_CURRENCY );
		printf(
			'<p class="form-field form-field-wide pegfx-order-currency">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: order currency, 2: rate, 3: base currency, 4: rate source, 5: total in base currency */
					__( 'Placed in %1$s at %2$s %1$s per %3$s (%4$s). Total in %3$s: %5$s.', 'pegfx' ),
					$order->get_currency(),
					wc_format_decimal( (string) $order->get_meta( self::META_RATE ), 6, true ),
					$base,
					(string) $order->get_meta( self::META_RATE_SOURCE ),
					(string) $order->get_meta( self::META_BASE_TOTAL )
				)
			)
		);
	}

	/**
	 * Save the base currency, effective rate, its source and the base-currency total.
	 *
	 * @param mixed $order Order being placed (not yet saved for classic checkout).
	 * @return void
	 */
	public function record_rate( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$quote = $this->exchange->quote( $order->get_currency() );
		if ( null === $quote ) {
			return;
		}

		$order->update_meta_data( self::META_BASE_CURRENCY, $this->exchange->base() );
		$order->update_meta_data( self::META_RATE, (string) $quote->rate );
		$order->update_meta_data( self::META_RATE_SOURCE, $quote->source );
		$order->update_meta_data(
			self::META_BASE_TOTAL,
			wc_format_decimal( (float) $order->get_total( 'edit' ) / $quote->rate, $this->exchange->decimals( $this->exchange->base() ) )
		);
	}

	/**
	 * On the pay and order-received pages, use the order's own currency.
	 *
	 * Payment gateways read get_woocommerce_currency() on the pay page, so it must match the
	 * order even when the visitor's chosen currency differs. Both pages carry the order key, as
	 * WooCommerce requires; without it the page reveals nothing, so neither does the currency.
	 *
	 * @return void
	 */
	public function force_order_currency(): void {
		if ( ! $this->context->is_frontend() || ! function_exists( 'is_wc_endpoint_url' ) ) {
			return;
		}

		global $wp;
		foreach ( array( 'order-pay', 'order-received' ) as $endpoint ) {
			if ( is_wc_endpoint_url( $endpoint ) && ! empty( $wp->query_vars[ $endpoint ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order key is the credential, as on WooCommerce's own pages.
				$key   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
				$order = '' === $key ? false : wc_get_order( absint( $wp->query_vars[ $endpoint ] ) );
				if ( $order instanceof \WC_Order && hash_equals( $order->get_order_key(), $key ) ) {
					$this->context->force( $order->get_currency() );
				}
				return;
			}
		}
	}
}
