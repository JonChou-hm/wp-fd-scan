<?php
/**
 * Price Resolver
 *
 * @package B2BKit\Pricing
 */

namespace B2BKit\Pricing;

use B2BKit\Rules\Context;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Price_Resolver {

	/**
	 * Resolve final price from applied rule actions.
	 *
	 * @param float       $base_price Original retail price.
	 * @param array       $actions    Applied rule actions.
	 * @param \WC_Product $product    The product.
	 * @param Context     $context    The current context.
	 * @return float Final resolved price.
	 */
	public function resolve( $base_price, $actions, $product, Context $context ) {
		if ( empty( $actions ) ) {
			return $base_price;
		}

		$final_price = $base_price;

		foreach ( $actions as $action ) {
			switch ( $action['type'] ) {
				case 'set_fixed_price':
					$final_price = (float) $action['value'];
					break;
				case 'percentage_discount':
					$discount = $final_price * ( (float) $action['value'] / 100 );
					$final_price -= $discount;
					break;
				case 'fixed_discount':
					$final_price -= (float) $action['value'];
					break;
			}
			
			// Ensure price doesn't go below 0
			if ( $final_price < 0 ) {
				$final_price = 0;
			}
		}

		return $final_price;
	}
}
