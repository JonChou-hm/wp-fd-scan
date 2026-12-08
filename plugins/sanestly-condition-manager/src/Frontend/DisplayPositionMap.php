<?php
/**
 * Display position key → public hook map.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Maps stable setting keys to WooCommerce template hooks.
 */
final class DisplayPositionMap {

	/**
	 * @return array<string, array{hook:string,priority:int}>
	 */
	public static function all() {
		return array(
			'near_price'         => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 11,
			),
			'before_add_to_cart' => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 29,
			),
			'after_add_to_cart'  => array(
				'hook'     => 'woocommerce_single_product_summary',
				'priority' => 31,
			),
			'product_meta'       => array(
				'hook'     => 'woocommerce_product_meta_start',
				'priority' => 10,
			),
		);
	}

	/**
	 * @param string $key Position key.
	 * @return array{hook:string,priority:int}
	 */
	public static function resolve( $key ) {
		$map = self::all();
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		return $map['before_add_to_cart'];
	}
}
