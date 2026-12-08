<?php
/**
 * Blocks checkout when minimums are not met.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Integration;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Application\CartValidationService;
use WholesaleOrderRules\Infrastructure\CustomerRoles;
use WholesaleOrderRules\Infrastructure\WooCartMapper;

/**
 * Shows minimum-order errors in the classic cart and checkout, and in the Cart and Checkout blocks.
 */
final class CartValidationHooks {

	const ERROR_CODE = 'wsor_minimum_not_met';

	/**
	 * Validation service.
	 *
	 * @var CartValidationService
	 */
	private $validation;

	/**
	 * Cart mapper.
	 *
	 * @var WooCartMapper
	 */
	private $mapper;

	/**
	 * Customer roles.
	 *
	 * @var CustomerRoles
	 */
	private $roles;

	/**
	 * Constructor.
	 *
	 * @param CartValidationService $validation Validation service.
	 * @param WooCartMapper         $mapper     Cart mapper.
	 * @param CustomerRoles         $roles      Customer roles.
	 */
	public function __construct( CartValidationService $validation, WooCartMapper $mapper, CustomerRoles $roles ) {
		$this->validation = $validation;
		$this->mapper     = $mapper;
		$this->roles      = $roles;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Classic cart and checkout. Errors added here stop the classic checkout.
		add_action( 'woocommerce_check_cart_items', array( $this, 'add_classic_notices' ), 20 );

		// Cart and Checkout blocks. The Store API shows these in the cart and refuses to place the order.
		add_action( 'woocommerce_store_api_cart_errors', array( $this, 'add_store_api_errors' ), 10, 2 );
	}

	/**
	 * Adds error notices for the classic cart and checkout.
	 *
	 * The Store API also fires woocommerce_check_cart_items, so this skips Store API
	 * requests to avoid showing each error twice in the blocks.
	 *
	 * @return void
	 */
	public function add_classic_notices(): void {
		if ( $this->is_store_api_request() || ! function_exists( 'WC' ) || ! WC()->cart instanceof \WC_Cart ) {
			return;
		}

		foreach ( $this->errors( WC()->cart ) as $message ) {
			wc_add_notice( $message, 'error', array( 'source' => self::ERROR_CODE ) );
		}
	}

	/**
	 * Adds errors to the Store API cart response.
	 *
	 * @param mixed $errors  Error collector.
	 * @param mixed $wc_cart WooCommerce cart.
	 * @return void
	 */
	public function add_store_api_errors( $errors, $wc_cart ): void {
		if ( ! $errors instanceof \WP_Error || ! $wc_cart instanceof \WC_Cart ) {
			return;
		}

		// The blocks show one notice per error code, so each message needs its own code.
		foreach ( $this->errors( $wc_cart ) as $message ) {
			$errors->add( self::ERROR_CODE . '_' . substr( md5( $message ), 0, 8 ), $message );
		}
	}

	/**
	 * Error messages for a cart.
	 *
	 * @param \WC_Cart $wc_cart WooCommerce cart.
	 * @return string[]
	 */
	private function errors( \WC_Cart $wc_cart ): array {
		$roles = $this->roles->current();

		/**
		 * Filters whether the customer's cart needs checking. Add-ons return true when their own rules apply.
		 *
		 * @param bool     $has   Whether a rule from this plugin applies.
		 * @param string[] $roles Customer roles.
		 */
		if ( ! apply_filters( 'wsor_has_rules', $this->validation->has_rules_for( $roles ), $roles ) ) {
			return array();
		}

		$cart = $this->mapper->from_wc_cart( $wc_cart );

		/**
		 * Filters the error messages that stop checkout.
		 *
		 * @param string[]                           $errors Messages.
		 * @param string[]                           $roles  Customer roles.
		 * @param \WholesaleOrderRules\Domain\Cart   $cart   Cart snapshot.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'wsor_cart_errors', $this->validation->errors( $roles, $cart ), $roles, $cart ) ) );
	}

	/**
	 * Whether the current request is a Store API (blocks) request.
	 *
	 * @return bool
	 */
	private function is_store_api_request(): bool {
		if ( function_exists( 'WC' ) && method_exists( WC(), 'is_store_api_request' ) ) {
			return (bool) WC()->is_store_api_request();
		}

		return false;
	}
}
