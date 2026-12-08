<?php
defined( 'ABSPATH' ) || exit;

/**
 * Condition catalogue and evaluation.
 */
class CARTCOCH_Conditions {

	public static function types() {
		return array(
			'product'         => array( 'label' => __( 'Products in cart', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'category'        => array( 'label' => __( 'Product categories in cart', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'cart_total'      => array( 'label' => __( 'Cart subtotal (before discounts)', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'number' ),
			'weight'          => array( 'label' => __( 'Cart weight', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'number' ),
			'country'         => array( 'label' => __( 'Shipping country', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'shipping_zone'   => array( 'label' => __( 'Shipping zone', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'user_role'       => array( 'label' => __( 'Customer role', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'coupon'          => array( 'label' => __( 'Applied coupon', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
			'shipping_method' => array( 'label' => __( 'Chosen shipping method', 'cart-condition-checkout-rules-for-woocommerce' ), 'kind' => 'list' ),
		);
	}

	public static function operators() {
		return array(
			'in'     => __( 'is any of', 'cart-condition-checkout-rules-for-woocommerce' ),
			'not_in' => __( 'is none of', 'cart-condition-checkout-rules-for-woocommerce' ),
			'lt'     => '<',
			'lte'    => '<=',
			'gt'     => '>',
			'gte'    => '>=',
			'eq'     => '=',
		);
	}

	/**
	 * Does the rule match the current cart?
	 *
	 * @param array      $rule    Stored rule.
	 * @param array|null $package Shipping package, when called while filtering rates.
	 */
	public static function rule_matches( $rule, $package = null ) {
		if ( empty( $rule['conditions'] ) ) {
			return true; // A rule without conditions always applies.
		}
		$any = isset( $rule['match'] ) && 'any' === $rule['match'];
		foreach ( $rule['conditions'] as $cond ) {
			$ok = self::condition_matches( $cond, $package );
			if ( $any && $ok ) {
				return true;
			}
			if ( ! $any && ! $ok ) {
				return false;
			}
		}
		return ! $any;
	}

	public static function condition_matches( $cond, $package = null ) {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return false;
		}
		$type  = $cond['type'];
		$op    = $cond['op'];
		$value = $cond['value'];

		switch ( $type ) {
			case 'cart_total':
				return self::compare( (float) $cart->get_subtotal(), $op, (float) $value );
			case 'weight':
				return self::compare( (float) $cart->get_cart_contents_weight(), $op, (float) $value );
			case 'product':
				$have = self::cart_product_ids( $cart );
				break;
			case 'category':
				$have = self::cart_category_ids( $cart );
				break;
			case 'country':
				$have = array( self::shipping_country( $package ) );
				break;
			case 'shipping_zone':
				$have = array( (string) self::zone_id( $package ) );
				break;
			case 'user_role':
				$have = self::user_roles();
				break;
			case 'coupon':
				$have = array_map( 'strtolower', $cart->get_applied_coupons() );
				$value = array_map( 'strtolower', $value );
				break;
			case 'shipping_method':
				$have = self::chosen_method_keys();
				break;
			default:
				return false;
		}
		$have  = array_map( 'strval', $have );
		$value = array_map( 'strval', $value );
		$hit   = (bool) array_intersect( $have, $value );
		return 'not_in' === $op ? ! $hit : $hit;
	}

	private static function compare( $a, $op, $b ) {
		switch ( $op ) {
			case 'lt':
				return $a < $b;
			case 'lte':
				return $a <= $b;
			case 'gt':
				return $a > $b;
			case 'gte':
				return $a >= $b;
			case 'eq':
				return abs( $a - $b ) < 0.00001;
		}
		return false;
	}

	private static function cart_product_ids( $cart ) {
		$ids = array();
		foreach ( $cart->get_cart() as $item ) {
			$ids[] = (int) $item['product_id'];
			if ( ! empty( $item['variation_id'] ) ) {
				$ids[] = (int) $item['variation_id'];
			}
		}
		return array_unique( $ids );
	}

	private static function cart_category_ids( $cart ) {
		$cats = array();
		foreach ( $cart->get_cart() as $item ) {
			$terms = wp_get_post_terms( (int) $item['product_id'], 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term_id ) {
				$cats[] = (int) $term_id;
				foreach ( get_ancestors( $term_id, 'product_cat', 'taxonomy' ) as $anc ) {
					$cats[] = (int) $anc;
				}
			}
		}
		return array_unique( $cats );
	}

	private static function shipping_country( $package ) {
		if ( is_array( $package ) && ! empty( $package['destination']['country'] ) ) {
			return $package['destination']['country'];
		}
		$c = WC()->customer;
		if ( ! $c ) {
			return '';
		}
		$country = $c->get_shipping_country();
		return $country ? $country : $c->get_billing_country();
	}

	private static function zone_id( $package ) {
		if ( ! is_array( $package ) ) {
			$packages = WC()->shipping() ? WC()->shipping()->get_packages() : array();
			$package  = $packages ? reset( $packages ) : null;
		}
		if ( ! is_array( $package ) ) {
			$package = array(
				'destination' => array(
					'country'  => self::shipping_country( null ),
					'state'    => WC()->customer ? WC()->customer->get_shipping_state() : '',
					'postcode' => WC()->customer ? WC()->customer->get_shipping_postcode() : '',
					'city'     => WC()->customer ? WC()->customer->get_shipping_city() : '',
				),
			);
		}
		$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
		return $zone ? $zone->get_id() : 0;
	}

	private static function user_roles() {
		if ( ! is_user_logged_in() ) {
			return array( 'guest' );
		}
		$user = wp_get_current_user();
		return empty( $user->roles ) ? array( 'guest' ) : array_values( $user->roles );
	}

	private static function chosen_method_keys() {
		$keys   = array();
		$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		foreach ( (array) $chosen as $rate_id ) {
			$keys[] = $rate_id; // For example flat_rate:3.
			$parts  = explode( ':', $rate_id );
			$keys[] = $parts[0]; // For example flat_rate.
		}
		return $keys;
	}
}
