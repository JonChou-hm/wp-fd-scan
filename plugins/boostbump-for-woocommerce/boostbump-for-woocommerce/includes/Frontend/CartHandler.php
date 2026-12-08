<?php
/**
 * Cart handling for BoostBump offers.
 *
 * Adds/removes bump items and keeps them honest: one unit, offer price
 * recalculated on the server, and removed as soon as the cart no longer
 * qualifies for the offer.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Frontend;

use SuiteWaveLabs\BoostBump\Analytics\Tracker;
use SuiteWaveLabs\BoostBump\Admin\OfferPostType;
use SuiteWaveLabs\BoostBump\Offers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CartHandler
 */
class CartHandler {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Classic checkout AJAX toggle.
		add_action( 'wp_ajax_boostbump_toggle_cart', array( $this, 'ajax_toggle_cart' ) );
		add_action( 'wp_ajax_nopriv_boostbump_toggle_cart', array( $this, 'ajax_toggle_cart' ) );

		// Keep bump items valid: price, quantity and eligibility.
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'restore_bump_price_from_session' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'enforce_bump_rules' ), 20, 1 );

		// Quantity is fixed at 1 in the classic cart...
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'lock_bump_cart_quantity' ), 10, 3 );
		add_filter( 'woocommerce_update_cart_validation', array( $this, 'validate_bump_quantity' ), 10, 4 );

		// ...and in the Cart/Checkout blocks (Store API).
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'store_api_quantity_editable' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( $this, 'store_api_quantity_limit' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( $this, 'store_api_quantity_limit' ), 10, 3 );

		// Order line items (classic and block checkout both use this hook).
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 3 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'show_admin_order_item_badge' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_internal_order_item_meta' ) );
	}

	/**
	 * Hide internal meta keys on the admin order screen (the badge explains them instead).
	 *
	 * @param string[] $hidden Hidden meta keys.
	 * @return string[]
	 */
	public function hide_internal_order_item_meta( $hidden ) {
		$hidden[] = '_is_boostbump_offer';
		$hidden[] = '_boostbump_offer_id';
		return $hidden;
	}

	/**
	 * Recalculate the offer price of a bump cart item from the saved offer.
	 *
	 * @param array $cart_item Cart item.
	 * @return float|null Offer price, or null if the offer can no longer be applied.
	 */
	private function get_offer_price_for_item( $cart_item ) {
		$offer_id = absint( $cart_item['_boostbump_offer_id'] );
		$settings = Offers::get_settings( $offer_id );
		$item_id  = ! empty( $cart_item['variation_id'] ) ? absint( $cart_item['variation_id'] ) : absint( $cart_item['product_id'] );

		if ( ! Offers::is_active( $offer_id ) || $item_id !== $settings['product_id'] ) {
			return null;
		}

		// Load a fresh copy so a price already changed on the cart item is never discounted twice.
		$product = wc_get_product( $item_id );
		if ( ! Offers::is_valid_product( $product ) ) {
			return null;
		}

		return Offers::calculate_price( $product, $settings['discount_type'], $settings['discount_value'] );
	}

	/**
	 * Apply the offer price as soon as the cart is loaded from the session.
	 *
	 * @param array $cart_item Cart item.
	 * @param array $values    Session values.
	 * @return array
	 */
	public function restore_bump_price_from_session( $cart_item, $values ) {
		if ( Offers::is_bump_item( $values ) && isset( $cart_item['data'] ) && $cart_item['data'] instanceof \WC_Product ) {
			$price = $this->get_offer_price_for_item( $cart_item );
			if ( null !== $price ) {
				$cart_item['data']->set_price( $price );
			}
		}
		return $cart_item;
	}

	/**
	 * Before totals are calculated: force quantity 1, re-apply the offer price, and
	 * remove bump items the cart no longer qualifies for.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function enforce_bump_rules( $cart ) {
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( ! Offers::is_bump_item( $cart_item ) ) {
				continue;
			}

			$offer_id = absint( $cart_item['_boostbump_offer_id'] );
			$price    = $this->get_offer_price_for_item( $cart_item );

			if ( null === $price || true !== Offers::check_eligibility( $offer_id, $cart ) ) {
				$cart->remove_cart_item( $key );
				continue;
			}

			if ( 1 !== (int) $cart_item['quantity'] ) {
				$cart->set_quantity( $key, 1, false );
			}

			if ( isset( $cart_item['data'] ) && $cart_item['data'] instanceof \WC_Product ) {
				$cart_item['data']->set_price( $price );
			}
		}
	}

	/**
	 * Show a fixed quantity of 1 for bump items in the classic cart.
	 *
	 * @param string $product_quantity Quantity HTML.
	 * @param string $cart_item_key    Cart item key.
	 * @param array  $cart_item        Cart item.
	 * @return string
	 */
	public function lock_bump_cart_quantity( $product_quantity, $cart_item_key, $cart_item ) {
		if ( Offers::is_bump_item( $cart_item ) ) {
			return '<span class="boostbump-locked-qty">1</span>';
		}
		return $product_quantity;
	}

	/**
	 * Reject quantity changes of bump items in the classic cart form.
	 *
	 * @param bool   $passed        Validation status.
	 * @param string $cart_item_key Cart item key.
	 * @param array  $values        Cart item.
	 * @param int    $quantity      Requested quantity.
	 * @return bool
	 */
	public function validate_bump_quantity( $passed, $cart_item_key, $values, $quantity ) {
		if ( Offers::is_bump_item( $values ) && 1 !== (int) $quantity ) {
			return false;
		}
		return $passed;
	}

	/**
	 * Make the quantity of bump items read-only in the Cart and Checkout blocks.
	 *
	 * @param bool             $editable  Whether the quantity can be changed.
	 * @param \WC_Product|null $product   Product.
	 * @param array|null       $cart_item Cart item.
	 * @return bool
	 */
	public function store_api_quantity_editable( $editable, $product = null, $cart_item = null ) {
		return Offers::is_bump_item( $cart_item ) ? false : $editable;
	}

	/**
	 * Limit bump items to exactly one unit in the Store API.
	 *
	 * @param mixed            $value     Limit.
	 * @param \WC_Product|null $product   Product.
	 * @param array|null       $cart_item Cart item.
	 * @return mixed
	 */
	public function store_api_quantity_limit( $value, $product = null, $cart_item = null ) {
		return Offers::is_bump_item( $cart_item ) ? 1 : $value;
	}

	/**
	 * Add or remove an offer for the current customer.
	 *
	 * @param int  $offer_id Offer ID.
	 * @param bool $checked  True to add, false to remove.
	 * @return true|\WP_Error
	 */
	public function toggle_offer( $offer_id, $checked ) {
		$cart     = WC()->cart;
		$offer_id = absint( $offer_id );

		if ( ! $cart ) {
			return new \WP_Error( 'boostbump_no_cart', __( 'Cart not available.', 'boostbump-for-woocommerce' ) );
		}

		if ( ! $offer_id || OfferPostType::POST_TYPE !== get_post_type( $offer_id ) ) {
			return new \WP_Error( 'boostbump_invalid', __( 'Invalid or unavailable offer.', 'boostbump-for-woocommerce' ) );
		}

		$existing_key = Offers::get_bump_cart_key( $offer_id, $cart );

		// Removing is always allowed.
		if ( ! $checked ) {
			while ( $existing_key ) {
				$cart->remove_cart_item( $existing_key );
				$existing_key = Offers::get_bump_cart_key( $offer_id, $cart );
			}
			$cart->calculate_totals();
			return true;
		}

		if ( $existing_key ) {
			return true;
		}

		$eligible = Offers::check_eligibility( $offer_id, $cart );
		if ( is_wp_error( $eligible ) ) {
			return $eligible;
		}

		$product = Offers::get_product( $offer_id );
		if ( Offers::is_in_cart_as_regular_item( $product->get_id(), $cart ) ) {
			return new \WP_Error( 'boostbump_in_cart', __( 'This product is already in your cart.', 'boostbump-for-woocommerce' ) );
		}

		$is_variation = $product->is_type( 'variation' );
		$cart_key     = $cart->add_to_cart(
			$is_variation ? $product->get_parent_id() : $product->get_id(),
			1,
			$is_variation ? $product->get_id() : 0,
			$is_variation ? $product->get_variation_attributes() : array(),
			array(
				'_is_boostbump_offer' => 1,
				'_boostbump_offer_id' => $offer_id,
			)
		);

		if ( ! $cart_key ) {
			return new \WP_Error( 'boostbump_add_failed', __( 'Could not add offer to cart. Please check stock.', 'boostbump-for-woocommerce' ) );
		}

		$cart->calculate_totals();
		Tracker::record_accepted( $offer_id );

		return true;
	}

	/**
	 * AJAX endpoint used by the classic checkout.
	 */
	public function ajax_toggle_cart() {
		check_ajax_referer( 'boostbump_checkout_nonce', 'nonce' );

		$offer_id = isset( $_POST['offer_id'] ) ? absint( wp_unslash( $_POST['offer_id'] ) ) : 0;
		$checked  = isset( $_POST['checked'] ) && 'true' === sanitize_key( wp_unslash( $_POST['checked'] ) );

		$result = $this->toggle_offer( $offer_id, $checked );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'is_checked' => $checked ) );
	}

	/**
	 * Store which offer a line item came from (hidden from customers).
	 *
	 * @param \WC_Order_Item_Product $item          Order item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values        Cart item.
	 */
	public function add_order_item_meta( $item, $cart_item_key, $values ) {
		if ( Offers::is_bump_item( $values ) ) {
			$item->add_meta_data( '_is_boostbump_offer', 1, true );
			$item->add_meta_data( '_boostbump_offer_id', absint( $values['_boostbump_offer_id'] ), true );
		}
	}

	/**
	 * Show store staff which order items came from an order bump.
	 *
	 * @param int            $item_id Item ID.
	 * @param \WC_Order_Item $item    Order item.
	 */
	public function show_admin_order_item_badge( $item_id, $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}

		$offer_id = absint( $item->get_meta( '_boostbump_offer_id' ) );
		if ( ! $offer_id ) {
			return;
		}

		$title = get_the_title( $offer_id );
		echo '<div class="boostbump-order-item-badge" style="margin-top:4px;color:#007017;font-size:12px;">';
		echo esc_html__( 'Added via BoostBump order bump', 'boostbump-for-woocommerce' );
		if ( $title && current_user_can( 'edit_post', $offer_id ) ) {
			echo ': <a href="' . esc_url( get_edit_post_link( $offer_id ) ) . '">' . esc_html( $title ) . '</a>';
		}
		echo '</div>';
	}
}
