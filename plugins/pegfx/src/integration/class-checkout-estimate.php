<?php
/**
 * Checkout-only mode: the order total in the visitor's currency, as an estimate.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Domain\Conversion;
use PegFX\Exchange;
use PegFX\Store;

/**
 * In checkout-only mode Peg FX converts nothing: prices, the cart and the order stay in the base
 * currency, and the shopper is charged in it. The cart and checkout add what the total comes to
 * in the visitor's currency, at the rate Peg FX would sell that currency at, so a shopper paying
 * with a foreign card knows roughly what their bank will take. The bank sets the final amount.
 *
 * The classic cart and checkout print it as a row of their totals table. The block cart and
 * checkout read it from the Store API cart (`extensions.pegfx.estimate`) and show it below the
 * totals (assets/js/pegfx-checkout-estimate.js).
 *
 * When more than one other currency is offered, the label holds a currency picker. Choosing in
 * it never reloads a checkout, which would lose what the shopper typed. The block checkout gets
 * the amount in every currency of the picker (`extensions.pegfx.amounts`), shows the chosen one
 * at once, and saves the choice with a request that leaves the cart alone, so nothing can
 * overwrite the checkout form. The classic checkout posts the choice with its order review
 * refresh (the `pegfx_estimate_currency` field).
 */
final class Checkout_Estimate {

	public const STORE_API_NAMESPACE = 'pegfx';

	public const SCRIPT_HANDLE = 'pegfx-checkout-estimate';

	public const STYLE_HANDLE = 'pegfx-checkout-estimate';

	public const CLASSIC_FIELD = 'pegfx_estimate_currency';

	/**
	 * Create the hooks.
	 *
	 * @param Context  $context  Request context.
	 * @param Exchange $exchange Conversions.
	 * @param Store    $store    Option storage.
	 * @param Switcher $switcher Switcher renderer, for the estimate's currency picker.
	 */
	public function __construct(
		private readonly Context $context,
		private readonly Exchange $exchange,
		private readonly Store $store,
		private readonly Switcher $switcher
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'print_row' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'print_row' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'apply_classic_choice' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_data' ) );
		add_action( 'woocommerce_blocks_cart_block_registration', array( $this, 'register_block_integration' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_block_integration' ) );
	}

	/**
	 * Register the script and style the block cart and checkout load.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( self::STYLE_HANDLE, PEGFX_URL . 'assets/css/pegfx-checkout-estimate.css', array( Switcher::STYLE_HANDLE ), PEGFX_VERSION );
		wp_register_script(
			self::SCRIPT_HANDLE,
			PEGFX_URL . 'assets/js/pegfx-checkout-estimate.js',
			array( 'wc-blocks-checkout', 'wp-element', 'wp-plugins', Page_Cache::SCRIPT_HANDLE ),
			PEGFX_VERSION,
			true
		);
	}

	/**
	 * The estimate for a base-currency total, or null when there is nothing to show.
	 *
	 * @param float $base_total Order total in the base currency.
	 * @return array{currency: string, label_html: string, amount_html: string, note_html: string}|null
	 */
	public function estimate( float $base_total ): ?array {
		$code   = $this->context->visitor();
		$amount = $this->amount( $base_total, $code );
		if ( null === $amount ) {
			return null;
		}
		$picker = $this->switcher->estimate_picker( $code );
		return array(
			'currency'   => $code,
			'label_html' => sprintf(
				/* translators: %s: currency code, or a picker of currencies showing the current one */
				esc_html__( 'Total in %s', 'pegfx' ),
				'' !== $picker ? $picker : '<strong class="pegfx-estimate__code">' . esc_html( $code ) . '</strong>'
			),
		) + $amount;
	}

	/**
	 * The amount and rate note of an estimate in one currency, or null when there is none.
	 *
	 * @param float  $base_total Order total in the base currency.
	 * @param string $code       Currency to estimate in.
	 * @return array{amount_html: string, note_html: string}|null
	 */
	public function amount( float $base_total, string $code ): ?array {
		if ( ! $this->store->settings()->checkout_only() || ! $this->context->is_frontend() || $base_total <= 0 ) {
			return null;
		}
		$base  = $this->exchange->base();
		$quote = $this->exchange->quote( $code );
		if ( $code === $base || null === $quote ) {
			return null;
		}
		$amount = $this->exchange->amount( $base_total, $code );
		if ( null === $amount || $amount <= 0 ) {
			return null;
		}
		$rate = number_format_i18n( $quote->rate, Conversion::rate_decimals( $quote->rate ) );

		return array(
			'amount_html' => '≈ ' . wc_price(
				$amount,
				array(
					'currency' => $code,
					'decimals' => $this->exchange->decimals( $code ),
				)
			),
			'note_html'   => sprintf(
				/* translators: 1: base currency code, 2: exchange rate, 3: visitor's currency code, 4: total in the base currency */
				esc_html__( '1 %1$s = %2$s %3$s. You pay %4$s; your bank or card provider converts it and sets the final amount.', 'pegfx' ),
				esc_html( $base ),
				esc_html( $rate ),
				esc_html( $code ),
				wc_price( $base_total, array( 'currency' => $base ) ) . ' ' . esc_html( $base )
			),
		);
	}

	/**
	 * Row of the classic cart and checkout totals tables.
	 *
	 * The checkout's row carries an empty field that the script fills when the shopper picks a
	 * currency; the order review refresh then posts it (see apply_classic_choice()).
	 *
	 * @return void
	 */
	public function print_row(): void {
		$cart     = function_exists( 'WC' ) ? WC()->cart : null;
		$estimate = null === $cart ? null : $this->estimate( (float) $cart->get_total( 'edit' ) );
		if ( null === $estimate ) {
			return;
		}
		wp_enqueue_style( self::STYLE_HANDLE );
		$field = 'woocommerce_review_order_after_order_total' === current_action()
			? sprintf( '<input type="hidden" name="%s" value="">', esc_attr( self::CLASSIC_FIELD ) )
			: '';
		printf(
			'<tr class="pegfx-estimate"><th>%1$s</th><td data-title="%2$s"><strong class="pegfx-estimate__amount">%3$s</strong><small class="pegfx-estimate__note">%4$s</small>%5$s</td></tr>',
			$estimate['label_html'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in estimate().
			esc_attr( $estimate['currency'] ),
			wp_kses_post( $estimate['amount_html'] ),
			wp_kses_post( $estimate['note_html'] ),
			$field // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * Apply a currency picked in the classic checkout's estimate, before the order review renders.
	 *
	 * @param mixed $post_data The checkout form, URL-encoded.
	 * @return void
	 */
	public function apply_classic_choice( $post_data ): void {
		if ( ! is_string( $post_data ) || '' === $post_data || ! $this->store->settings()->checkout_only() ) {
			return;
		}
		parse_str( $post_data, $fields );
		$choice = $fields[ self::CLASSIC_FIELD ] ?? '';
		if ( is_string( $choice ) && '' !== $choice ) {
			$this->context->choose( sanitize_text_field( $choice ) );
		}
	}

	/**
	 * Add the estimate to the Store API cart, which the block cart and checkout read.
	 *
	 * @return void
	 */
	public function register_store_api_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => self::STORE_API_NAMESPACE,
				'data_callback'   => array( $this, 'store_api_data' ),
				'schema_callback' => array( $this, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Store API data: the estimate for the current cart in the visitor's currency, or null, and
	 * when it exists, the amount and note in each currency of its picker, keyed by code. The
	 * picker is sent once, in the estimate's label; the script marks the chosen currency in it.
	 *
	 * @return array{estimate: array<string, string>|null, amounts: object}
	 */
	public function store_api_data(): array {
		$cart     = function_exists( 'WC' ) ? WC()->cart : null;
		$total    = null === $cart ? 0.0 : (float) $cart->get_total( 'edit' );
		$estimate = $this->estimate( $total );
		$amounts  = array();
		if ( null !== $estimate ) {
			foreach ( $this->switcher->estimate_codes() as $code ) {
				$amount = $this->amount( $total, $code );
				if ( null !== $amount ) {
					$amounts[ $code ] = $amount;
				}
			}
		}
		return array(
			'estimate' => $estimate,
			'amounts'  => (object) $amounts,
		);
	}

	/**
	 * Store API schema of store_api_data().
	 *
	 * @return array<string, mixed>
	 */
	public function store_api_schema(): array {
		$text = array(
			'type'     => 'string',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'estimate' => array(
				'description' => __( 'The order total in the visitor\'s currency, as an estimate (checkout-only mode).', 'pegfx' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'properties'  => array(
					'currency'    => $text,
					'label_html'  => $text,
					'amount_html' => $text,
					'note_html'   => $text,
				),
			),
			'amounts'  => array(
				'description'          => __( 'The estimate\'s amount and rate note in each currency of its picker, keyed by currency code.', 'pegfx' ),
				'type'                 => 'object',
				'context'              => array( 'view', 'edit' ),
				'readonly'             => true,
				'additionalProperties' => array(
					'type'       => 'object',
					'properties' => array(
						'amount_html' => $text,
						'note_html'   => $text,
					),
				),
			),
		);
	}

	/**
	 * Load the estimate script with the block cart and checkout.
	 *
	 * @param mixed $registry WooCommerce's integration registry.
	 * @return void
	 */
	public function register_block_integration( $registry ): void {
		if ( ! $this->store->settings()->checkout_only() || ! is_object( $registry ) || ! method_exists( $registry, 'register' ) || $registry->is_registered( self::SCRIPT_HANDLE ) ) {
			return;
		}
		$registry->register( new Checkout_Estimate_Block() );
	}
}
