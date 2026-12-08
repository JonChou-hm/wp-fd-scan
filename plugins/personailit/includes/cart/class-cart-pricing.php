<?php
/**
 * Cart/order pricing, shipping overrides and stock revalidation for
 * PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Step 9: extracted from PersoNailit_Cart (see PersoNailit_Cart for the
 * overall rationale behind the split). This class handles everything
 * related to price, weight/dimensions (from a combo, Step 11, or per
 * element when there's no active combo, Step 3) and combo stock — it
 * shares no state or helpers with PersoNailit_Cart_Validation or
 * PersoNailit_Cart_Order_Data, and always reads directly from the cart
 * item's own array.
 */
class PersoNailit_Cart_Pricing {

	/* =========================
	   PRICE
	========================= */

	/**
	 * FIX: true when at least one cart item had its weight/dimensions
	 * replaced by a combo or by a color/box in this same pass of
	 * apply_elements_price() — shared with
	 * clear_cached_shipping_rates_after_totals() (called on a
	 * different hook, later in the same request), same pattern of
	 * instance state shared between two hooks already used by
	 * PersoNailit_Cart_Validation.
	 *
	 * @var bool
	 */
	private $has_shipping_override = false;

	/**
	 * Replaces the product's price with the one defined by an element
	 * (e.g. a color with its own price), instead of adding it to the
	 * original price, and then ADDS to that value the "extra price" of
	 * elements like text/image (each defined per product, see each
	 * element's render_header_extra()). If more than one element
	 * defines a price_override, the last one found wins; the
	 * price_extra values all get added together.
	 *
	 * The base price is always read from a freshly fetched product
	 * (not from the $cart_item['data'] already in memory), so as not
	 * to add the price_extra values on top of a price already changed
	 * by an earlier call to this same hook in the same request.
	 *
	 * @param WC_Cart $cart Current cart.
	 * @return void
	 */
	public function apply_elements_price( $cart ) {

		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		// FIX: if any item in this cart had its weight/dimensions
		// replaced by a combo OR by a color/box (Step 3), the session's
		// shipping rate cache needs to be cleared (see
		// clear_cached_shipping_rates_after_totals() below) — without
		// this, WooCommerce may keep serving a shipping rate calculated
		// BEFORE the weight was applied (e.g. from an earlier visit, or
		// before the combo/value was resolved), including at checkout
		// time, and the customer ends up paying shipping calculated
		// with the plain product's weight.
		$this->has_shipping_override = false;

		foreach ( $cart->get_cart() as $cart_item ) {

			if ( empty( $cart_item['personailit_data'] ) || empty( $cart_item['data'] ) ) {
				continue;
			}

			$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];

			// FIX: a combo's weight and dimensions apply to THIS cart
			// item's product object — that's what WooCommerce reads to
			// calculate shipping (get_shipping_packages() uses
			// get_weight()/get_dimensions() of each item), and what
			// gets saved on the order at checkout. Each field only
			// replaces the product's value when the combo actually has
			// it filled in — a combo with no weight set, for instance,
			// should not wipe out the product's normal weight.
			if ( ! empty( $cart_item['personailit_combination_id'] ) ) {

				$combination = PersoNailit_Combinations::get_combination( $product_id, $cart_item['personailit_combination_id'] );

				if ( $combination ) {
					$this->apply_combination_shipping_data( $cart_item['data'], $combination );
					$this->has_shipping_override = true;
				}
			} else {

				// Step 3: with no active combo driving this item, the
				// weight/dimensions of each chosen color/box (already
				// returned by validate_submission() since Step 1,
				// saved on the cart item by Step 2) now apply on their
				// own — same "only replace what's filled in" rule that
				// apply_combination_shipping_data() already uses for
				// the combo.
				if ( $this->apply_element_shipping_data( $cart_item['data'], $cart_item ) ) {
					$this->has_shipping_override = true;
				}
			}

			$effective_price = $this->resolve_effective_price( $cart_item, $product_id );

			if ( null === $effective_price ) {
				continue;
			}

			$cart_item['data']->set_price( $effective_price );
		}
	}

	/**
	 * FIX: clears the session's shipping rate cache (see
	 * clear_cached_shipping_rates() below) — only when
	 * apply_elements_price() (which ran earlier, in the same request,
	 * on the 'woocommerce_before_calculate_totals' hook) detected at
	 * least one item with replaced weight/dimensions.
	 *
	 * FIX ("Undefined array key line_total" warning): this call had to
	 * be moved out of apply_elements_price() — get_shipping_packages()
	 * reads 'line_total' from each cart item to build the packages, but
	 * that field is only filled in AFTER WooCommerce calculates the
	 * totals (inside calculate_totals(), which only runs after the
	 * 'woocommerce_before_calculate_totals' hook where
	 * apply_elements_price() is registered) — calling
	 * get_shipping_packages() partway through that hook read
	 * 'line_total' from items that didn't have it yet, hence the PHP
	 * warning. 'woocommerce_after_calculate_totals' only fires after
	 * calculate_totals() finishes, with 'line_total' already filled in
	 * on every item, so it's the safe place for this.
	 *
	 * @param WC_Cart $cart Current cart.
	 * @return void
	 */
	public function clear_cached_shipping_rates_after_totals( $cart ) {

		if ( ! $this->has_shipping_override ) {
			return;
		}

		$this->clear_cached_shipping_rates( $cart );
	}

	/**
	 * FIX: forces WooCommerce to recalculate shipping rates instead of
	 * reusing the ones already stored in the customer's session.
	 *
	 * WooCommerce stores calculated shipping rates under a session key
	 * ('shipping_for_package_X'), tied to a hash of the cart's
	 * contents — but that hash is calculated over the package WITHOUT
	 * each item's product object ('data') (see
	 * WC_Shipping::calculate_shipping_for_package(), which does
	 * unset( $package_to_hash['contents'][$id]['data'] ) before
	 * generating the hash). It's precisely on the 'data' object that
	 * apply_combination_shipping_data() applies the combo's
	 * weight/dimensions — so a weight change NEVER changes that hash,
	 * and WooCommerce can keep returning a rate calculated before the
	 * combo's weight was applied (e.g. on an earlier visit to the
	 * cart, with the weight not yet resolved), even at checkout time.
	 *
	 * @param WC_Cart $cart Current cart.
	 * @return void
	 */
	private function clear_cached_shipping_rates( $cart ) {

		if ( empty( WC()->session ) ) {
			return;
		}

		foreach ( array_keys( $cart->get_shipping_packages() ) as $package_key ) {
			WC()->session->set( 'shipping_for_package_' . $package_key, null );
		}
	}

	/**
	 * FIX: final price (base + extras) of a PersoNailit cart item,
	 * shared between apply_elements_price() (which writes it to the
	 * cart's product object, for totals/taxes/checkout) and the display
	 * filters below (filter_cart_item_price()/
	 * filter_cart_item_subtotal()) — so the price shown in the
	 * mini-cart, side cart, or any other theme template never depends
	 * on that template having triggered
	 * 'woocommerce_before_calculate_totals' before drawing the price
	 * (many themes only call calculate_totals() on the cart/checkout
	 * page, not on a mini-cart/side-cart loaded separately).
	 *
	 * The combo, when it exists, is the BASE of the price — never the
	 * absolute final value. The price_extra of elements like text/image
	 * (e.g. an image upload with an extra cost) is always added on top,
	 * with or without a combo. The combo is always read fresh from the
	 * DB (never from what pricing.js showed on screen, nor from a value
	 * saved on the cart item itself), so it immediately reflects any
	 * price change made in the admin after the customer has already
	 * added the product to the cart.
	 *
	 * @param array $cart_item  WooCommerce cart item.
	 * @param int   $product_id ID of the product (or variation) for this item.
	 * @return float|null Null when there's nothing to adjust — in that
	 *                     case the caller should keep the default price/HTML.
	 */
	private function resolve_effective_price( $cart_item, $product_id ) {

		if ( empty( $cart_item['personailit_data'] ) ) {
			return null;
		}

		$override = null;
		$extra    = 0;

		foreach ( $cart_item['personailit_data'] as $element_data ) {

			if ( isset( $element_data['price_override'] ) && null !== $element_data['price_override'] ) {
				$override = (float) $element_data['price_override'];
			}

			if ( ! empty( $element_data['price_extra'] ) ) {
				$extra += (float) $element_data['price_extra'];
			}
		}

		$combo_price = null;

		if ( ! empty( $cart_item['personailit_combination_id'] ) ) {

			$combination = PersoNailit_Combinations::get_combination( $product_id, $cart_item['personailit_combination_id'] );

			if ( $combination ) {
				$combo_price = PersoNailit_Combinations::get_combination_effective_price( $combination );
			}

			// If the saved combo no longer exists (e.g. deleted in the
			// admin in the meantime) or doesn't have a price set yet,
			// $combo_price is deliberately left null and falls back to
			// the override/individual price below, instead of leaving
			// the item with no price adjustment at all.
		}

		if ( null === $combo_price && null === $override && ! $extra ) {
			return null;
		}

		if ( null !== $combo_price ) {
			$base = $combo_price;
		} elseif ( null !== $override ) {
			$base = $override;
		} else {

			$base_product = wc_get_product( $product_id );

			if ( ! $base_product ) {
				return null;
			}

			$base = (float) $base_product->get_price();
		}

		return $base + $extra;
	}

	/**
	 * FIX: ensures the correct unit price (combo + extras) in the
	 * cart's HTML — used by WooCommerce's native template in ANY place
	 * where a list of cart items is shown: cart page, checkout, and the
	 * native widget/mini-cart (most theme side carts follow the same
	 * convention). Runs regardless of whether apply_elements_price()
	 * has already mutated this request's product object, so it resolves
	 * everything again.
	 *
	 * @param string $price_html Default price HTML.
	 * @param array  $cart_item  WooCommerce cart item.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function filter_cart_item_price( $price_html, $cart_item, $cart_item_key ) {

		$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
		$effective  = $this->resolve_effective_price( $cart_item, $product_id );

		if ( null === $effective ) {
			return $price_html;
		}

		return wc_price( $effective );
	}

	/**
	 * FIX: same purpose as filter_cart_item_price(), but for the
	 * subtotal (price x quantity) shown on the cart page and at
	 * checkout.
	 *
	 * @param string $subtotal_html Default subtotal HTML.
	 * @param array  $cart_item     WooCommerce cart item.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function filter_cart_item_subtotal( $subtotal_html, $cart_item, $cart_item_key ) {

		$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
		$effective  = $this->resolve_effective_price( $cart_item, $product_id );

		if ( null === $effective ) {
			return $subtotal_html;
		}

		$quantity = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;

		return wc_price( $effective * $quantity );
	}

	/**
	 * FIX Step 11: applies a combo's weight and dimensions to a cart
	 * item's product object, for shipping calculation and order
	 * recording purposes. Only replaces the fields the combo actually
	 * has filled in ('' means "not set on the combo, use the product's
	 * normal value") — never zeroes out weight/dimensions the combo
	 * hasn't explicitly configured.
	 *
	 * @param WC_Product $product     Cart item's product object (same instance whose price is adjusted in apply_elements_price()).
	 * @param array      $combination Combo (see PersoNailit_Combinations::sanitize_combination()).
	 * @return void
	 */
	private function apply_combination_shipping_data( $product, array $combination ) {

		if ( '' !== $combination['weight'] ) {
			$product->set_weight( $combination['weight'] );
		}

		if ( '' !== $combination['dimensions']['length'] ) {
			$product->set_length( $combination['dimensions']['length'] );
		}

		if ( '' !== $combination['dimensions']['width'] ) {
			$product->set_width( $combination['dimensions']['width'] );
		}

		if ( '' !== $combination['dimensions']['height'] ) {
			$product->set_height( $combination['dimensions']['height'] );
		}
	}

	/**
	 * Step 3: same rule as apply_combination_shipping_data(), but
	 * walking THROUGH ALL of this cart item's elements (color, box,
	 * ...) instead of a single combo — only called when the item does
	 * NOT have an active combo (see apply_elements_price()). Walks in
	 * order and lets the LAST element with each field filled in win,
	 * same "last one wins" convention already used by
	 * resolve_effective_price() for the price_override.
	 *
	 * @param WC_Product $product   Cart item's product object.
	 * @param array      $cart_item WooCommerce cart item (uses 'personailit_data').
	 * @return bool True if any weight/dimension field was actually applied.
	 */
	private function apply_element_shipping_data( $product, array $cart_item ) {

		if ( empty( $cart_item['personailit_data'] ) ) {
			return false;
		}

		$applied = false;

		foreach ( $cart_item['personailit_data'] as $element_data ) {

			if ( isset( $element_data['weight'] ) && '' !== $element_data['weight'] ) {
				$product->set_weight( $element_data['weight'] );
				$applied = true;
			}

			$dimensions = isset( $element_data['dimensions'] ) && is_array( $element_data['dimensions'] )
				? $element_data['dimensions']
				: array();

			if ( isset( $dimensions['length'] ) && '' !== $dimensions['length'] ) {
				$product->set_length( $dimensions['length'] );
				$applied = true;
			}

			if ( isset( $dimensions['width'] ) && '' !== $dimensions['width'] ) {
				$product->set_width( $dimensions['width'] );
				$applied = true;
			}

			if ( isset( $dimensions['height'] ) && '' !== $dimensions['height'] ) {
				$product->set_height( $dimensions['height'] );
				$applied = true;
			}
		}

		return $applied;
	}

	/**
	 * Step 11: revalidates, on every visit to the cart/checkout,
	 * whether the combo saved on each cart item still has stock.
	 * Always uses the combo's CURRENT state (never what was saved on
	 * the cart item when it was added), because the store owner may
	 * have marked the combo as out of stock since then. Doesn't remove
	 * the item automatically — it only warns and blocks moving on to
	 * payment, the same way WooCommerce natively does when a regular
	 * product runs out of stock.
	 *
	 * Step 5: when the item does NOT have an active combo, does the
	 * same, but per chosen VALUE (color/box) — same combo-vs-element
	 * priority rule already used for the price (Step 11) and for
	 * weight/dimensions (Step 3): never both at the same time.
	 *
	 * @return void
	 */
	public function check_cart_combinations_stock() {

		foreach ( WC()->cart->get_cart() as $cart_item ) {

			$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];

			if ( ! empty( $cart_item['personailit_combination_id'] ) ) {

				$combination = PersoNailit_Combinations::get_combination( $product_id, $cart_item['personailit_combination_id'] );

				if ( $combination && 'outofstock' === $combination['stock_status'] ) {

					wc_add_notice(
						sprintf(
							/* translators: %s: product name. */
							__( 'The combination selected for "%s" is no longer in stock. Please remove it or choose a different combination.', 'personailit' ),
							$cart_item['data']->get_name()
						),
						'error'
					);
				}

				continue;
			}

			if ( empty( $cart_item['personailit_data'] ) ) {
				continue;
			}

			foreach ( $cart_item['personailit_data'] as $element_id => $element_data ) {

				if ( empty( $element_data['value_id'] ) ) {
					continue;
				}

				$stock_status = $this->get_current_element_value_stock_status( $product_id, $element_id, $element_data['value_id'] );

				if ( 'outofstock' === $stock_status ) {

					wc_add_notice(
						sprintf(
							/* translators: 1: chosen value (e.g. color/box name), 2: product name. */
							__( '"%1$s" for "%2$s" is no longer in stock. Please remove it or choose a different option.', 'personailit' ),
							$element_data['value'],
							$cart_item['data']->get_name()
						),
						'error'
					);
				}
			}
		}
	}

	/**
	 * Step 5: CURRENT stock_status of a value (color/box) chosen on an
	 * element — read fresh from the product's SAVED elements (never
	 * from what was left on the cart item when it was added), so it
	 * immediately reflects any change made in the admin after the
	 * customer has already added the product to the cart. Same spirit
	 * as PersoNailit_Combinations::get_combination() for the combo, but
	 * per element/value.
	 *
	 * @param int    $product_id ID of the product (or variation) for this cart item.
	 * @param string $element_id Stable id of the element (color/box).
	 * @param string $value_id   Stable id of the chosen value (color_id/box_id).
	 * @return string 'instock' when the element/value no longer exists (e.g. deleted in the admin since).
	 */
	private function get_current_element_value_stock_status( $product_id, $element_id, $value_id ) {

		foreach ( PersoNailit_Elements::get_product_elements( $product_id ) as $element ) {

			if ( ! isset( $element['id'] ) || $element['id'] !== $element_id ) {
				continue;
			}

			// Any choice element (color, box, ...) — the element itself
			// knows where its options and their stock live.
			$value = PersoNailit_Combinations::get_choice_value( $element, $value_id );

			return $value ? $value['stock_status'] : 'instock';
		}

		return 'instock';
	}
}
