<?php
/**
 * What the drawer shows: cart lines, free-shipping progress, suggestions and payment badges.
 *
 * @package Super5_Side_Cart
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the WooCommerce cart for the drawer. Never changes it.
 *
 * @phpstan-type Super5SideCartLine array{key: string, title: string, meta: string[], qty: int, max: int, single: bool, url: string, image: int, subtotal: string}
 */
final class Super5_Side_Cart_Cart {

	/**
	 * Transient with the free-shipping minimum found in the shipping zones.
	 */
	const FREE_MIN_CACHE = 'super5_side_cart_free_min';

	/**
	 * The cart, when WooCommerce has loaded one for this request.
	 *
	 * @return WC_Cart|null
	 */
	public static function cart() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}
		$cart = WC()->cart;

		return $cart instanceof WC_Cart ? $cart : null;
	}

	/**
	 * Cart lines for the drawer.
	 *
	 * @return array<int, Super5SideCartLine>
	 */
	public static function lines(): array {
		$cart  = self::cart();
		$lines = array();
		if ( ! $cart ) {
			return $lines;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! is_array( $item ) || ! isset( $item['data'] ) ) {
				continue;
			}
			$qty     = self::item_qty( $item );
			$product = apply_filters( 'woocommerce_cart_item_product', $item['data'], $item, $key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as in its cart templates.
			if ( ! $product instanceof WC_Product || ! $product->exists() || $qty < 1 ) {
				continue;
			}
			$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
			if ( ! $parent instanceof WC_Product ) {
				$parent = $product;
			}
			$meta = array();
			if ( $product instanceof WC_Product_Variation ) {
				foreach ( $product->get_variation_attributes() as $attribute => $value ) {
					$value    = is_scalar( $value ) ? (string) $value : '';
					$taxonomy = str_replace( 'attribute_', '', (string) $attribute );
					$term     = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $value, $taxonomy ) : false;
					$meta[]   = wc_attribute_label( $taxonomy, $parent ) . ': ' . ( $term instanceof WP_Term ? $term->name : $value );
				}
			}
			$image = (int) $product->get_image_id();
			$url   = '';
			if ( $product->is_visible() ) {
				$url = $product instanceof WC_Product_Variation ? $product->get_permalink( $item ) : $product->get_permalink();
			}

			$lines[] = array(
				'key'      => (string) $key,
				'title'    => $parent->get_name(),
				'meta'     => $meta,
				'qty'      => $qty,
				'max'      => (int) $product->get_max_purchase_quantity(),
				'single'   => $product->is_sold_individually(),
				'url'      => (string) $url,
				'image'    => $image ? $image : (int) $parent->get_image_id(),
				'subtotal' => (string) $cart->get_product_subtotal( $product, $qty ),
			);
		}

		return $lines;
	}

	/**
	 * Quantity of a cart item.
	 *
	 * @param array<mixed> $item Cart item.
	 * @return int
	 */
	public static function item_qty( array $item ): int {
		return isset( $item['quantity'] ) && is_numeric( $item['quantity'] ) ? (int) $item['quantity'] : 0;
	}

	/**
	 * Free-shipping minimum: the owner's own amount from the settings, else the lowest
	 * "Free shipping" minimum amount in the shipping zones (cached until shipping changes).
	 *
	 * @return float 0 when there is none.
	 */
	public static function free_shipping_min(): float {
		$min = Super5_Side_Cart_Settings::get()['free_shipping_min'];
		if ( $min <= 0 ) {
			$min = self::zones_free_shipping_min();
		}

		/**
		 * Filters the order amount from which shipping is free.
		 *
		 * @param float $min Amount; 0 hides the free-shipping bar.
		 */
		$min = apply_filters( 'super5_side_cart_free_shipping_min', $min );

		return is_numeric( $min ) ? max( 0.0, (float) $min ) : 0.0;
	}

	/**
	 * The lowest "Free shipping" minimum amount across the shipping zones.
	 *
	 * @return float 0 when no enabled free-shipping method has a minimum amount.
	 */
	public static function zones_free_shipping_min(): float {
		$cached = get_transient( self::FREE_MIN_CACHE );
		if ( is_numeric( $cached ) ) {
			return (float) $cached;
		}
		$min = 0.0;
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$methods = array();
			foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
				if ( is_array( $zone ) && isset( $zone['shipping_methods'] ) && is_array( $zone['shipping_methods'] ) ) {
					$methods = array_merge( $methods, $zone['shipping_methods'] );
				}
			}
			$methods = array_merge( $methods, ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) );
			foreach ( $methods as $method ) {
				if ( ! $method instanceof WC_Shipping_Free_Shipping || 'yes' !== $method->enabled ) {
					continue;
				}
				if ( ! in_array( $method->requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					continue;
				}
				$amount = (float) $method->min_amount;
				if ( $amount > 0 && ( 0.0 === $min || $amount < $min ) ) {
					$min = $amount;
				}
			}
		}
		set_transient( self::FREE_MIN_CACHE, (string) $min, DAY_IN_SECONDS );

		return $min;
	}

	/**
	 * Forgets the cached zone minimum (shipping settings changed).
	 */
	public static function clear_free_shipping_cache(): void {
		delete_transient( self::FREE_MIN_CACHE );
	}

	/**
	 * Clears the cached minimum when a free-shipping method's settings are saved.
	 *
	 * @param string $option Option name.
	 */
	public static function maybe_clear_on_option( $option ): void {
		if ( is_string( $option ) && 0 === strpos( $option, 'woocommerce_free_shipping_' ) ) {
			self::clear_free_shipping_cache();
		}
	}

	/**
	 * Progress towards free shipping, on the subtotal after discounts.
	 *
	 * @return array{min: float, total: float, left: float, pct: int}|null Null when there is no minimum.
	 */
	public static function free_shipping_progress(): ?array {
		$cart = self::cart();
		$min  = self::free_shipping_min();
		if ( ! $cart || $min <= 0 ) {
			return null;
		}
		$total = (float) $cart->get_displayed_subtotal() - (float) $cart->get_discount_total();
		if ( $cart->display_prices_including_tax() ) {
			$total -= (float) $cart->get_discount_tax();
		}
		$total = max( 0.0, $total );

		return array(
			'min'   => $min,
			'total' => $total,
			'left'  => max( 0.0, $min - $total ),
			'pct'   => (int) min( 100, round( $total / $min * 100 ) ),
		);
	}

	/**
	 * Products to suggest, never one already in the cart, only ones that can be bought.
	 *
	 * Source "auto": cross-sells of the cart items, else products on sale. "products": the
	 * products picked in the settings. "category": products from the chosen category.
	 *
	 * @return WC_Product[]
	 */
	public static function suggestions(): array {
		$cart     = self::cart();
		$settings = Super5_Side_Cart_Settings::get();
		if ( ! $cart || ! $settings['suggest'] ) {
			return array();
		}
		$limit   = $settings['suggest_count'];
		$in_cart = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( is_array( $item ) && isset( $item['product_id'] ) && is_numeric( $item['product_id'] ) ) {
				$in_cart[] = (int) $item['product_id'];
			}
		}

		switch ( $settings['suggest_source'] ) {
			case 'products':
				$ids = $settings['suggest_products'];
				break;
			case 'category':
				$ids  = array();
				$term = $settings['suggest_category'] ? get_term( $settings['suggest_category'], 'product_cat' ) : null;
				if ( $term instanceof WP_Term ) {
					$found = wc_get_products(
						array(
							'status'       => 'publish',
							'visibility'   => 'catalog',
							'stock_status' => 'instock',
							'category'     => array( $term->slug ),
							'limit'        => $limit + count( $in_cart ),
							'orderby'      => 'menu_order',
							'order'        => 'ASC',
							'return'       => 'ids',
						)
					);
					$ids   = is_array( $found ) ? $found : array();
				}
				break;
			default:
				$ids = $cart->get_cross_sells();
				if ( ! $ids ) {
					$ids = array_slice( wc_get_product_ids_on_sale(), 0, 40 );
				}
		}

		$ids = array_values( array_map( 'absint', array_filter( (array) $ids, 'is_scalar' ) ) );

		/**
		 * Filters the product IDs to suggest, before products in the cart are removed.
		 *
		 * @param int[] $ids     Product IDs.
		 * @param int[] $in_cart Product IDs already in the cart.
		 */
		$ids = apply_filters( 'super5_side_cart_suggestion_ids', $ids, $in_cart );
		$ids = array_diff( array_map( 'absint', is_array( $ids ) ? array_filter( $ids, 'is_scalar' ) : array() ), $in_cart );

		$list = array();
		foreach ( array_unique( $ids ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && 'publish' === $product->get_status() && $product->is_visible() && $product->is_purchasable() && $product->is_in_stock() ) {
				$list[] = $product;
			}
			if ( count( $list ) >= $limit ) {
				break;
			}
		}

		return $list;
	}

	/**
	 * Payment badges for what the shop really accepts: "Cash on delivery" for COD, and
	 * "Card" for any other enabled gateway except bank transfer and cheque. Plain words and
	 * a generic icon, no card brands' artwork.
	 *
	 * @return string[] Badge keys: 'card', 'cod'.
	 */
	public static function payments(): array {
		$list = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() instanceof WC_Payment_Gateways ) {
			foreach ( array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) as $id ) {
				if ( 'cod' === $id ) {
					$list[] = 'cod';
				} elseif ( ! in_array( $id, array( 'bacs', 'cheque' ), true ) ) {
					$list[] = 'card';
				}
			}
		}

		/**
		 * Filters the payment badges under the checkout button.
		 *
		 * @param string[] $list Badge keys: 'card', 'cod'.
		 */
		$list = apply_filters( 'super5_side_cart_payments', array_values( array_unique( $list ) ) );
		$list = array_values( array_intersect( array( 'card', 'cod' ), is_array( $list ) ? $list : array() ) );

		return $list;
	}
}
