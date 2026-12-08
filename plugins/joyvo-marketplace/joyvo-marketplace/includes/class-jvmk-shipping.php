<?php
/**
 * Seller shipping: each seller sets a first-item rate, an extra-item rate and a free-shipping threshold; the cart's
 * shipping is the sum per seller (items from the site itself use the site's rate). Add "Marketplace seller shipping"
 * to a WooCommerce shipping zone to use it.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'woocommerce_shipping_init',
	static function () {
		if ( class_exists( 'JVMK_Shipping' ) ) { // the hook can fire more than once in a request
			return;
		}
		/**
		 * Per-seller shipping method.
		 */
		class JVMK_Shipping extends WC_Shipping_Method {

			/**
			 * Set up.
			 *
			 * @param int $instance_id Zone instance.
			 */
			public function __construct( $instance_id = 0 ) {
				$this->id                 = 'jvmk_seller_shipping';
				$this->instance_id        = absint( $instance_id );
				$this->method_title       = __( 'Marketplace seller shipping', 'joyvo-marketplace' );
				$this->method_description = __( 'Each seller\'s own rates, added up per seller. Items sold by the site use the rate below.', 'joyvo-marketplace' );
				$this->supports           = array( 'shipping-zones', 'instance-settings' );
				$this->instance_form_fields = array(
					'title' => array( 'title' => __( 'Name at checkout', 'joyvo-marketplace' ), 'type' => 'text', 'default' => __( 'Shipping', 'joyvo-marketplace' ) ),
					'site'  => array( 'title' => __( 'Rate for items the site sells (per order)', 'joyvo-marketplace' ), 'type' => 'price', 'default' => '0' ),
				);
				$this->init_settings();
				$this->title = $this->get_option( 'title' );
			}

			/**
			 * Sum each seller's shipping for their part of the cart.
			 *
			 * @param array $package Package.
			 */
			public function calculate_shipping( $package = array() ) {
				$groups = array();
				foreach ( $package['contents'] as $line ) {
					$p = $line['data'];
					if ( ! $p || ! $p->needs_shipping() ) {
						continue;
					}
					$v = JVMK_Designs::design( $p->get_id() ) ? 0 : JVMK_Orders::vendor_of( $p->get_id() ); // the store ships sellers' designs
					$groups[ $v ]['qty']   = ( $groups[ $v ]['qty'] ?? 0 ) + (int) $line['quantity'];
					$groups[ $v ]['total'] = ( $groups[ $v ]['total'] ?? 0 ) + (float) $line['line_total'];
				}
				$cost = 0.0;
				foreach ( $groups as $vendor => $g ) {
					$cost += self::seller_cost( (int) $vendor, $g['qty'], $g['total'], (float) $this->get_option( 'site' ) );
				}
				$this->add_rate( array( 'id' => $this->get_rate_id(), 'label' => $this->title, 'cost' => $cost ) );
			}

			/**
			 * One seller's shipping for their items.
			 *
			 * @param int   $vendor Seller (0 = the site).
			 * @param int   $qty    Items.
			 * @param float $total  Their subtotal.
			 * @param float $site   The site's rate.
			 * @return float
			 */
			public static function seller_cost( $vendor, $qty, $total, $site ) {
				if ( ! $vendor ) {
					return $site;
				}
				$s = JVMK_Vendor::store( $vendor );
				if ( '' !== $s['free_over'] && $total >= (float) $s['free_over'] ) {
					return 0.0;
				}
				if ( '' === $s['ship_first'] ) {
					return $site;
				}
				return (float) $s['ship_first'] + max( 0, $qty - 1 ) * (float) ( '' === $s['ship_extra'] ? 0 : $s['ship_extra'] );
			}
		}
	}
);

add_filter(
	'woocommerce_shipping_methods',
	static function ( $methods ) {
		$methods['jvmk_seller_shipping'] = 'JVMK_Shipping';
		return $methods;
	}
);
