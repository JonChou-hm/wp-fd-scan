<?php
/**
 * Offer rules shared by the classic checkout, the Checkout block and the cart.
 *
 * Every price and eligibility decision is made here, on the server, from the
 * saved offer configuration. Nothing sent by the browser is trusted.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump;

use SuiteWaveLabs\BoostBump\Admin\OfferPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Offers
 */
class Offers {

	/**
	 * Product types that can be offered as a bump (one click, no options to choose).
	 *
	 * @var string[]
	 */
	const ALLOWED_PRODUCT_TYPES = array( 'simple', 'variation' );

	/**
	 * Per-request cache of active offer IDs.
	 *
	 * @var int[]|null
	 */
	private static $active_offer_ids = null;

	/**
	 * Read the saved configuration of an offer with safe defaults.
	 *
	 * @param int $offer_id Offer ID.
	 * @return array
	 */
	public static function get_settings( $offer_id ) {
		$offer_id = absint( $offer_id );

		$type = get_post_meta( $offer_id, '_boostbump_discount_type', true );
		if ( ! in_array( $type, array( 'percent', 'fixed', 'none' ), true ) ) {
			$type = 'percent';
		}

		$position = get_post_meta( $offer_id, '_boostbump_position', true );
		if ( ! in_array( $position, array( 'before_submit', 'after_order_review', 'after_billing' ), true ) ) {
			$position = 'before_submit';
		}

		$callout  = (string) get_post_meta( $offer_id, '_boostbump_callout', true );
		$headline = (string) get_post_meta( $offer_id, '_boostbump_headline', true );

		return array(
			'product_id'     => absint( get_post_meta( $offer_id, '_boostbump_product_id', true ) ),
			'discount_type'  => $type,
			'discount_value' => max( 0.0, (float) get_post_meta( $offer_id, '_boostbump_discount_value', true ) ),
			'callout'        => '' !== $callout ? $callout : __( 'Special Offer', 'boostbump-for-woocommerce' ),
			'headline'       => '' !== $headline ? $headline : __( 'Yes, add this to my order!', 'boostbump-for-woocommerce' ),
			'description'    => (string) get_post_meta( $offer_id, '_boostbump_description', true ),
			'position'       => $position,
			'min_total'      => max( 0.0, (float) get_post_meta( $offer_id, '_boostbump_min_cart_total', true ) ),
		);
	}

	/**
	 * Whether an offer is published and switched on.
	 *
	 * @param int $offer_id Offer ID.
	 * @return bool
	 */
	public static function is_active( $offer_id ) {
		$offer_id = absint( $offer_id );

		return $offer_id
			&& OfferPostType::POST_TYPE === get_post_type( $offer_id )
			&& 'publish' === get_post_status( $offer_id )
			&& 'active' === get_post_meta( $offer_id, '_boostbump_status', true );
	}

	/**
	 * Whether a product can be sold as a one-click bump.
	 *
	 * @param \WC_Product|false|null $product Product.
	 * @return bool
	 */
	public static function is_valid_product( $product ) {
		return $product instanceof \WC_Product
			&& in_array( $product->get_type(), self::ALLOWED_PRODUCT_TYPES, true )
			&& 'publish' === get_post_status( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() )
			&& $product->is_purchasable()
			&& $product->is_in_stock()
			&& '' !== $product->get_price();
	}

	/**
	 * Get the product an offer sells, if it can currently be sold.
	 *
	 * @param int $offer_id Offer ID.
	 * @return \WC_Product|null
	 */
	public static function get_product( $offer_id ) {
		$settings = self::get_settings( $offer_id );
		$product  = $settings['product_id'] ? wc_get_product( $settings['product_id'] ) : null;

		return self::is_valid_product( $product ) ? $product : null;
	}

	/**
	 * Calculate the offer price of a product.
	 *
	 * @param \WC_Product $product Product (its current, undiscounted price is used).
	 * @param string      $type    'percent', 'fixed' or 'none'.
	 * @param float       $value   Discount amount.
	 * @return float
	 */
	public static function calculate_price( $product, $type, $value ) {
		$original = (float) $product->get_price();
		$value    = (float) $value;
		$decimals = wc_get_price_decimals();

		if ( 'percent' === $type && $value > 0 ) {
			return (float) max( 0.0, round( $original - ( $original * ( min( 100.0, $value ) / 100 ) ), $decimals ) );
		}

		if ( 'fixed' === $type && $value > 0 ) {
			return (float) max( 0.0, round( $original - $value, $decimals ) );
		}

		return $original;
	}

	/**
	 * Whether a cart item was added through an order bump.
	 *
	 * @param mixed $cart_item Cart item.
	 * @return bool
	 */
	public static function is_bump_item( $cart_item ) {
		return is_array( $cart_item ) && ! empty( $cart_item['_is_boostbump_offer'] ) && ! empty( $cart_item['_boostbump_offer_id'] );
	}

	/**
	 * Get the cart.
	 *
	 * @param \WC_Cart|null $cart Optional cart.
	 * @return \WC_Cart|null
	 */
	private static function cart( $cart = null ) {
		if ( $cart instanceof \WC_Cart ) {
			return $cart;
		}
		return ( function_exists( 'WC' ) && WC()->cart instanceof \WC_Cart ) ? WC()->cart : null;
	}

	/**
	 * Whether the cart contains at least one item that was not added by a bump.
	 *
	 * @param \WC_Cart|null $cart Cart.
	 * @return bool
	 */
	public static function cart_has_regular_items( $cart = null ) {
		$cart = self::cart( $cart );
		if ( ! $cart ) {
			return false;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( ! self::is_bump_item( $cart_item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Cart subtotal (excluding tax) of the items that were not added by a bump.
	 *
	 * Calculated from the cart items so it is correct even while totals are
	 * being recalculated.
	 *
	 * @param \WC_Cart|null $cart Cart.
	 * @return float
	 */
	public static function get_eligible_subtotal( $cart = null ) {
		$cart = self::cart( $cart );
		if ( ! $cart ) {
			return 0.0;
		}

		$subtotal = 0.0;
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( self::is_bump_item( $cart_item ) || empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof \WC_Product ) {
				continue;
			}
			$subtotal += (float) wc_get_price_excluding_tax( $cart_item['data'], array( 'qty' => (int) $cart_item['quantity'] ) );
		}

		return $subtotal;
	}

	/**
	 * Find the cart key of the item added by an offer.
	 *
	 * @param int           $offer_id Offer ID.
	 * @param \WC_Cart|null $cart     Cart.
	 * @return string Cart item key, or '' if not in the cart.
	 */
	public static function get_bump_cart_key( $offer_id, $cart = null ) {
		$cart = self::cart( $cart );
		if ( ! $cart ) {
			return '';
		}

		foreach ( $cart->get_cart() as $key => $cart_item ) {
			if ( self::is_bump_item( $cart_item ) && absint( $cart_item['_boostbump_offer_id'] ) === absint( $offer_id ) ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * Whether a product is already in the cart as a normal (full price) item.
	 *
	 * @param int           $product_id Product or variation ID.
	 * @param \WC_Cart|null $cart       Cart.
	 * @return bool
	 */
	public static function is_in_cart_as_regular_item( $product_id, $cart = null ) {
		$cart       = self::cart( $cart );
		$product_id = absint( $product_id );
		if ( ! $cart || ! $product_id ) {
			return false;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( self::is_bump_item( $cart_item ) ) {
				continue;
			}
			if ( absint( $cart_item['product_id'] ) === $product_id || absint( $cart_item['variation_id'] ) === $product_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether the current cart qualifies for an offer.
	 *
	 * @param int           $offer_id Offer ID.
	 * @param \WC_Cart|null $cart     Cart.
	 * @return true|\WP_Error
	 */
	public static function check_eligibility( $offer_id, $cart = null ) {
		if ( ! self::is_active( $offer_id ) ) {
			return new \WP_Error( 'boostbump_inactive', __( 'This offer is no longer available.', 'boostbump-for-woocommerce' ) );
		}

		if ( ! self::get_product( $offer_id ) ) {
			return new \WP_Error( 'boostbump_unavailable', __( 'This product is currently out of stock or unavailable.', 'boostbump-for-woocommerce' ) );
		}

		if ( ! self::cart_has_regular_items( $cart ) ) {
			return new \WP_Error( 'boostbump_empty_cart', __( 'This offer is only available together with another product in your cart.', 'boostbump-for-woocommerce' ) );
		}

		$settings = self::get_settings( $offer_id );
		if ( $settings['min_total'] > 0 && self::get_eligible_subtotal( $cart ) < $settings['min_total'] ) {
			$min_total_text = html_entity_decode( wp_strip_all_tags( wc_price( $settings['min_total'] ) ), ENT_QUOTES, 'UTF-8' );
			return new \WP_Error(
				'boostbump_min_total',
				/* translators: %s: minimum cart subtotal required */
				sprintf( __( 'Your cart subtotal must be at least %s to claim this offer.', 'boostbump-for-woocommerce' ), $min_total_text )
			);
		}

		return true;
	}

	/**
	 * IDs of all published, active offers, newest first.
	 *
	 * @return int[]
	 */
	public static function get_active_offer_ids() {
		if ( null !== self::$active_offer_ids ) {
			return self::$active_offer_ids;
		}

		$query = new \WP_Query(
			array(
				'post_type'              => OfferPostType::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 50,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small, indexed lookup of active offers.
				'meta_query'             => array(
					array(
						'key'   => '_boostbump_status',
						'value' => 'active',
					),
				),
				'orderby'                => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
			)
		);

		self::$active_offer_ids = array_map( 'absint', $query->posts );

		return self::$active_offer_ids;
	}

	/**
	 * Clear the per-request offer cache (used when offers change).
	 */
	public static function flush_cache() {
		self::$active_offer_ids = null;
	}

	/**
	 * Find the offer to show for the current cart.
	 *
	 * An offer that the customer already accepted is always preferred, so they
	 * can see it and untick it.
	 *
	 * @param string        $position Classic checkout position, or '' for any position.
	 * @param \WC_Cart|null $cart     Cart.
	 * @return int Offer ID, or 0 if there is nothing to show.
	 */
	public static function find_offer_for_cart( $position = '', $cart = null ) {
		$cart = self::cart( $cart );
		if ( ! $cart || $cart->is_empty() ) {
			return 0;
		}

		$candidates = array();
		foreach ( self::get_active_offer_ids() as $offer_id ) {
			if ( '' !== $position && self::get_settings( $offer_id )['position'] !== $position ) {
				continue;
			}
			$candidates[] = $offer_id;
		}

		// 1. An offer already in the cart.
		foreach ( $candidates as $offer_id ) {
			if ( self::get_bump_cart_key( $offer_id, $cart ) && true === self::check_eligibility( $offer_id, $cart ) ) {
				return $offer_id;
			}
		}

		// 2. The first offer the cart qualifies for, unless its product is already in the cart.
		foreach ( $candidates as $offer_id ) {
			if ( true !== self::check_eligibility( $offer_id, $cart ) ) {
				continue;
			}
			if ( self::is_in_cart_as_regular_item( self::get_settings( $offer_id )['product_id'], $cart ) ) {
				continue;
			}
			return $offer_id;
		}

		return 0;
	}

	/**
	 * Format a price as plain text (no HTML), e.g. "$76.50".
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function format_price_text( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Everything needed to display an offer (used by the classic and block checkouts).
	 *
	 * @param int           $offer_id Offer ID.
	 * @param \WC_Cart|null $cart     Cart.
	 * @return array|null
	 */
	public static function get_display_data( $offer_id, $cart = null ) {
		$product = self::get_product( $offer_id );
		if ( ! $product ) {
			return null;
		}

		$settings    = self::get_settings( $offer_id );
		$regular     = (float) $product->get_price();
		$final       = self::calculate_price( $product, $settings['discount_type'], $settings['discount_value'] );
		$has_saving  = $final < $regular;
		$savings_txt = '';

		if ( $has_saving ) {
			if ( 'percent' === $settings['discount_type'] ) {
				/* translators: %s: percentage discount */
				$savings_txt = sprintf( __( 'Save %s%% Today', 'boostbump-for-woocommerce' ), wc_format_localized_decimal( $settings['discount_value'] + 0 ) );
			} else {
				/* translators: %s: formatted discount savings price */
				$savings_txt = sprintf( __( 'Save %s', 'boostbump-for-woocommerce' ), self::format_price_text( $regular - $final ) );
			}
		}

		$image_id = $product->get_image_id();
		if ( ! $image_id && $product->is_type( 'variation' ) ) {
			$parent   = wc_get_product( $product->get_parent_id() );
			$image_id = $parent ? $parent->get_image_id() : 0;
		}

		return array(
			'offer_id'      => absint( $offer_id ),
			'product_id'    => $product->get_id(),
			'product_name'  => $product->get_name(),
			'image_id'      => absint( $image_id ),
			'image_url'     => $image_id ? (string) wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
			'callout'       => $settings['callout'],
			'headline'      => $settings['headline'],
			'description'   => $settings['description'],
			'regular_price' => $regular,
			'final_price'   => $final,
			'regular_text'  => self::format_price_text( $regular ),
			'final_text'    => self::format_price_text( $final ),
			'has_saving'    => $has_saving,
			'savings_text'  => $savings_txt,
			'is_checked'    => '' !== self::get_bump_cart_key( $offer_id, $cart ),
		);
	}
}
