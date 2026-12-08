<?php
/**
 * GA4 ecommerce items built from WooCommerce products, cart lines and order lines.
 *
 * Items carry product data only: IDs, names, categories, brand, variant,
 * prices and quantities. Never anything about the customer.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Item builder.
 */
class AEFF_Items {

	/**
	 * GA4 accepts up to 200 items per event.
	 */
	const MAX_ITEMS = 200;

	/**
	 * GA4 truncates parameter values at 100 characters.
	 */
	const MAX_TEXT = 100;

	/**
	 * Category and brand data per product ID, for this request.
	 *
	 * @var array
	 */
	private static $term_cache = array();

	/**
	 * Plain text for the dataLayer: no tags, entities decoded, one line, at
	 * most 100 characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function text( $value ) {
		$value = wp_check_invalid_utf8( (string) $value, true );
		$value = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' );
		$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_TEXT, 'UTF-8' ) : substr( $value, 0, self::MAX_TEXT );
	}

	/**
	 * Round a money amount to the store's price decimals.
	 *
	 * @param mixed $amount Amount.
	 * @return float
	 */
	public static function money( $amount ) {
		return round( (float) $amount, wc_get_price_decimals() );
	}

	/**
	 * A quantity as an int when it is whole.
	 *
	 * @param mixed $quantity Quantity.
	 * @return int|float
	 */
	public static function quantity( $quantity ) {
		$quantity = (float) $quantity;
		return floor( $quantity ) === $quantity ? (int) $quantity : $quantity;
	}

	/**
	 * The product's current unit price, excluding tax.
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	public static function product_price( WC_Product $product ) {
		return (float) wc_get_price_excluding_tax( $product );
	}

	/**
	 * Item ID by the chosen setting: the product's own SKU (a variation does not
	 * borrow its parent's), else the product or variation ID; or that ID
	 * always; or that ID as Google for WooCommerce sends it to Merchant Center
	 * (gla_ and the ID).
	 *
	 * The SKU is kept as it is apart from whitespace: trimmed, with each run
	 * of whitespace inside it made one space, as the product feed Ad-Efficiency
	 * makes from the store does (the same characters as Python's str.split():
	 * ASCII whitespace, \x1C to \x1F, \x85 and Unicode space, line and
	 * paragraph separators). IDs are cut at GA4's 100 characters. Output
	 * safety comes from the JSON encoding flags (AEFF_Tag::json()).
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function item_id( WC_Product $product ) {
		$id = self::plain_id( $product->get_id() );
		if ( 'sku' === AEFF_Settings::get( 'item_id' ) ) {
			$sku = trim( (string) preg_replace( '/[\s\p{Z}\x{1C}-\x{1F}\x{85}]+/u', ' ', (string) $product->get_sku( 'edit' ) ) );
			if ( '' !== $sku ) {
				$id = mb_substr( $sku, 0, self::MAX_TEXT, 'UTF-8' );
			}
		}
		return $id;
	}

	/**
	 * The item ID of a product or variation ID without its product (a product
	 * deleted since an order, or no SKU to use): the ID, with gla_ in front when
	 * Google for WooCommerce's IDs are chosen.
	 *
	 * @param int|string $id Product or variation ID.
	 * @return string
	 */
	public static function plain_id( $id ) {
		$id = (string) absint( $id );
		return 'gla' === AEFF_Settings::get( 'item_id' ) ? 'gla_' . $id : $id;
	}

	/**
	 * The product whose categories and brand apply (the parent of a variation).
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	private static function base_id( WC_Product $product ) {
		return $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
	}

	/**
	 * Category path (item_category to item_category5) and brand.
	 *
	 * The deepest assigned category wins, so "Clothing > Hoodies" beats
	 * "Clothing"; ties go to the first category by name.
	 *
	 * @param int $base_id Product ID.
	 * @return array
	 */
	private static function term_data( $base_id ) {
		if ( isset( self::$term_cache[ $base_id ] ) ) {
			return self::$term_cache[ $base_id ];
		}

		$data       = array();
		$best_path  = array();
		$categories = get_the_terms( $base_id, 'product_cat' );
		if ( is_array( $categories ) ) {
			foreach ( $categories as $term ) {
				$path = array();
				foreach ( array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) as $ancestor_id ) {
					$ancestor = get_term( $ancestor_id, 'product_cat' );
					if ( $ancestor instanceof WP_Term ) {
						$path[] = $ancestor->name;
					}
				}
				$path[] = $term->name;
				if ( count( $path ) > count( $best_path ) ) {
					$best_path = $path;
				}
			}
		}
		foreach ( array_slice( $best_path, 0, 5 ) as $level => $name ) {
			$data[ 0 === $level ? 'item_category' : 'item_category' . ( $level + 1 ) ] = self::text( $name );
		}

		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands = get_the_terms( $base_id, 'product_brand' );
			if ( is_array( $brands ) && $brands ) {
				$brand              = reset( $brands );
				$data['item_brand'] = self::text( $brand->name );
			}
		}

		self::$term_cache[ $base_id ] = $data;
		return $data;
	}

	/**
	 * Variation attributes as one line ("M, Red").
	 *
	 * @param array|WC_Product_Variation $attributes Attribute values keyed attribute_*, or a variation.
	 * @return string
	 */
	public static function variant( $attributes ) {
		if ( empty( $attributes ) ) {
			return '';
		}
		return self::text( wc_get_formatted_variation( $attributes, true, false ) );
	}

	/**
	 * Key of the unrounded line total an item carries until its event is
	 * built (AEFF_WooCommerce::event() sums it into value and removes it).
	 */
	const LINE_TOTAL = '_aeff_line_total';

	/**
	 * Run the aeff_item filter and attach the unrounded line total, unless the
	 * filter changed the price or the quantity (then value follows the item).
	 *
	 * @param array           $item       Item.
	 * @param WC_Product|null $product    Product or variation; null for an order line whose product was deleted.
	 * @param string          $context    product, list, cart or order.
	 * @param float           $line_total Unit price x quantity, unrounded.
	 * @return array|null
	 */
	private static function finish( array $item, $product, $context, $line_total ) {
		$price    = $item['price'];
		$quantity = $item['quantity'];

		/**
		 * Filters one GA4 item before it reaches the dataLayer.
		 *
		 * Do not add customer data here.
		 *
		 * @param array           $item    Item.
		 * @param WC_Product|null $product Product or variation; null for an order line whose product was deleted.
		 * @param string          $context product, list, cart or order.
		 */
		$item = apply_filters( 'aeff_item', $item, $product, $context );
		if ( ! is_array( $item ) || ! isset( $item['item_id'] ) ) {
			return null;
		}
		if ( isset( $item['price'], $item['quantity'] ) && $price === $item['price'] && $quantity === $item['quantity'] ) {
			$item[ self::LINE_TOTAL ] = (float) $line_total;
		}
		return $item;
	}

	/**
	 * Assemble an item.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int|float  $quantity Quantity.
	 * @param float      $price    Unit price after discounts, excluding tax.
	 * @param array      $extra    Optional item_variant, discount, index, item_list_id, item_list_name.
	 * @param string     $context  Where the item is used: product, list, cart or order.
	 * @return array|null
	 */
	public static function build( WC_Product $product, $quantity, $price, array $extra, $context ) {
		$item = array(
			'item_id'   => self::item_id( $product ),
			'item_name' => self::text( $product->get_title() ),
		);
		$item = array_merge( $item, self::term_data( self::base_id( $product ) ) );

		if ( isset( $extra['item_variant'] ) && '' !== $extra['item_variant'] ) {
			$item['item_variant'] = self::text( $extra['item_variant'] );
		}
		$item['price']    = self::money( $price );
		$item['quantity'] = self::quantity( $quantity );
		if ( isset( $extra['discount'] ) && $extra['discount'] > 0 ) {
			$item['discount'] = self::money( $extra['discount'] );
		}
		if ( isset( $extra['index'] ) ) {
			$item['index'] = (int) $extra['index'];
		}
		if ( isset( $extra['item_list_id'], $extra['item_list_name'] ) ) {
			$item['item_list_id']   = self::text( $extra['item_list_id'] );
			$item['item_list_name'] = self::text( $extra['item_list_name'] );
		}

		return self::finish( $item, $product, $context, (float) $price * (float) $quantity );
	}

	/**
	 * Item for a product page or a product list.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $extra   Optional index, item_list_id, item_list_name.
	 * @return array|null
	 */
	public static function from_product( WC_Product $product, array $extra = array() ) {
		if ( $product->is_type( 'variation' ) ) {
			$extra['item_variant'] = self::variant( $product );
		}
		$context = isset( $extra['item_list_id'] ) ? 'list' : 'product';
		return self::build( $product, 1, self::product_price( $product ), $extra, $context );
	}

	/**
	 * Item for a cart line.
	 *
	 * @param mixed          $cart_item       Cart line.
	 * @param int|float|null $quantity        Quantity for the event; null for the line's quantity.
	 * @param int|float|null $totals_quantity Quantity the stored line totals belong to; null for the
	 *                                        line's quantity, 0 to ignore them and use the product price.
	 * @return array|null
	 */
	public static function from_cart_item( $cart_item, $quantity = null, $totals_quantity = null ) {
		if ( ! is_array( $cart_item ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
			return null;
		}
		$product   = $cart_item['data'];
		$line_qty  = isset( $cart_item['quantity'] ) ? (float) $cart_item['quantity'] : 0.0;
		$quantity  = null === $quantity ? $line_qty : (float) $quantity;
		$basis     = null === $totals_quantity ? $line_qty : (float) $totals_quantity;
		$extra     = array();
		$has_total = isset( $cart_item['line_total'] ) && is_numeric( $cart_item['line_total'] );

		if ( $quantity <= 0 ) {
			return null;
		}

		if ( $has_total && $basis > 0 ) {
			$price = (float) $cart_item['line_total'] / $basis;
			if ( isset( $cart_item['line_subtotal'] ) && is_numeric( $cart_item['line_subtotal'] ) ) {
				$extra['discount'] = ( (float) $cart_item['line_subtotal'] - (float) $cart_item['line_total'] ) / $basis;
			}
		} else {
			$price = self::product_price( $product );
		}

		if ( $product->is_type( 'variation' ) ) {
			$attributes            = ! empty( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ? $cart_item['variation'] : $product->get_variation_attributes();
			$extra['item_variant'] = self::variant( $attributes );
		}

		return self::build( $product, $quantity, $price, $extra, 'cart' );
	}

	/**
	 * Item for an order line.
	 *
	 * @param WC_Order_Item_Product $line Order line.
	 * @return array|null
	 */
	public static function from_order_item( WC_Order_Item_Product $line ) {
		$quantity = (float) $line->get_quantity();
		if ( $quantity <= 0 ) {
			return null;
		}
		$price    = (float) $line->get_total() / $quantity;
		$discount = ( (float) $line->get_subtotal() - (float) $line->get_total() ) / $quantity;
		$product  = $line->get_product();

		if ( ! $product instanceof WC_Product ) {
			// The product was deleted since: keep the line with what the order stored.
			$item = array(
				'item_id'   => self::plain_id( $line->get_variation_id() ? $line->get_variation_id() : $line->get_product_id() ),
				'item_name' => self::text( $line->get_name() ),
				'price'     => self::money( $price ),
				'quantity'  => self::quantity( $quantity ),
			);
			if ( $discount > 0 ) {
				$item['discount'] = self::money( $discount );
			}
			return self::finish( $item, null, 'order', (float) $line->get_total() );
		}

		$extra = array( 'discount' => $discount );
		if ( $product->is_type( 'variation' ) ) {
			$attributes = array();
			foreach ( $product->get_variation_attributes() as $key => $value ) {
				if ( '' === $value ) {
					// "Any" attribute: the chosen value is stored on the order line.
					$value = (string) $line->get_meta( preg_replace( '/^attribute_/', '', $key ), true );
				}
				$attributes[ $key ] = $value;
			}
			$extra['item_variant'] = self::variant( $attributes );
		}

		return self::build( $product, $quantity, $price, $extra, 'order' );
	}
}
