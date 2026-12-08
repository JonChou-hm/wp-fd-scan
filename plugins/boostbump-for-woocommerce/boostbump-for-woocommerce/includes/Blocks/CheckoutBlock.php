<?php
/**
 * WooCommerce Cart & Checkout blocks support.
 *
 * - Adds the eligible offer to the Store API cart response (extensions.boostbump.offer).
 * - Lets the block front end add/remove the offer through the Store API
 *   (cart/extensions endpoint), which handles nonces and refreshes totals.
 * - Registers the front-end script that renders the bump in the Checkout block.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Blocks;

use SuiteWaveLabs\BoostBump\Frontend\CartHandler;
use SuiteWaveLabs\BoostBump\Offers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CheckoutBlock
 */
class CheckoutBlock {

	/**
	 * Store API namespace for this plugin.
	 */
	const STORE_API_NAMESPACE = 'boostbump';

	/**
	 * Cart handler.
	 *
	 * @var CartHandler
	 */
	private $cart_handler;

	/**
	 * Constructor.
	 *
	 * @param CartHandler $cart_handler Cart handler.
	 */
	public function __construct( CartHandler $cart_handler ) {
		$this->cart_handler = $cart_handler;

		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
	}

	/**
	 * Register Store API data and the update callback.
	 */
	public function register_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => self::STORE_API_NAMESPACE,
				'data_callback'   => array( $this, 'get_cart_data' ),
				'schema_callback' => array( $this, 'get_cart_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::STORE_API_NAMESPACE,
				'callback'  => array( $this, 'handle_cart_update' ),
			)
		);
	}

	/**
	 * Register the Checkout block integration (front-end script).
	 *
	 * @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $integration_registry Registry.
	 */
	public function register_integration( $integration_registry ) {
		$integration_registry->register( new CheckoutIntegration() );
	}

	/**
	 * Offer data added to the Store API cart response.
	 *
	 * @return array
	 */
	public function get_cart_data() {
		$offer = null;

		if ( WC()->cart && ! WC()->cart->is_empty() ) {
			$offer_id = Offers::find_offer_for_cart( '' );
			$data     = $offer_id ? Offers::get_display_data( $offer_id ) : null;

			if ( $data ) {
				$offer = array(
					'offer_id'      => $data['offer_id'],
					'product_name'  => $data['product_name'],
					'image_url'     => $data['image_url'],
					'callout'       => $data['callout'],
					'headline'      => $data['headline'],
					'description'   => $data['description'],
					'regular_price' => $data['regular_text'],
					'final_price'   => $data['final_text'],
					'has_saving'    => (bool) $data['has_saving'],
					'savings_text'  => $data['savings_text'],
					'is_checked'    => (bool) $data['is_checked'],
				);
			}
		}

		return array( 'offer' => $offer );
	}

	/**
	 * Schema of the data added to the cart response.
	 *
	 * @return array
	 */
	public function get_cart_schema() {
		return array(
			'offer' => array(
				'description' => __( 'Order bump offer available for the current cart.', 'boostbump-for-woocommerce' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Add or remove the offer when the customer ticks the box in the Checkout block.
	 *
	 * @param array $data Data sent by the block: offer_id (int), checked (bool).
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the offer cannot be applied.
	 */
	public function handle_cart_update( $data ) {
		$offer_id = isset( $data['offer_id'] ) ? absint( $data['offer_id'] ) : 0;
		$checked  = isset( $data['checked'] ) && filter_var( $data['checked'], FILTER_VALIDATE_BOOLEAN );

		$result = $this->cart_handler->toggle_offer( $offer_id, $checked );

		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				esc_html( $result->get_error_code() ),
				esc_html( $result->get_error_message() ),
				400
			);
		}
	}
}
