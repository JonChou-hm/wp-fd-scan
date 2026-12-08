<?php
/**
 * Server-side WooCommerce Cart Fee, Bundle, Upsell & Tiered Discount Engine.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cartselix_Discounts {

	/**
	 * Register WooCommerce cart fee and item pricing hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_volume_and_bogo_discounts' ), 20, 1 );
	}

	/**
	 * Server-side WooCommerce discount engine ensuring checkout totals match storefront widgets.
	 *
	 * @param WC_Cart $cart WooCommerce cart object.
	 */
	public static function apply_volume_and_bogo_discounts( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		if ( ! $cart || did_action( 'woocommerce_before_calculate_totals' ) > 2 ) {
			return;
		}

		$settings  = cartselix_get_settings();
		$features  = $settings['features'];
		$total_qty = (int) $cart->get_cart_contents_count();
		$subtotal  = (float) $cart->get_subtotal();

		if ( $subtotal <= 0 ) {
			return;
		}

		$qty2_pct = max( 1, min( 60, (int) $settings['qty2_discount_pct'] ) ) / 100;
		$qty3_pct = max( 1, min( 75, (int) $settings['qty3_discount_pct'] ) ) / 100;
		$bogo_pct = max( 5, min( 100, (int) $settings['bogo_discount_pct'] ) ) / 100;
		$fbt_pct  = max( 5, min( 50, (int) $settings['fbt_discount_pct'] ) ) / 100;

		$session_promos = array();
		if ( function_exists( 'WC' ) && WC()->session ) {
			$raw_session    = WC()->session->get( 'cartselix_cart_promos' );
			$session_promos = is_array( $raw_session ) ? $raw_session : array();
		}

		if ( ! empty( $features['quantity_breaks'] ) && $total_qty >= 2 ) {
			$pct = $total_qty >= 3 ? $qty3_pct : $qty2_pct;
			if ( $total_qty >= 3 ) {
				$label = sprintf(
					/* translators: %d: percentage discount */
					__( 'Bundle Pack Savings (%d%% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
					(int) round( $qty3_pct * 100 )
				);
			} else {
				$label = sprintf(
					/* translators: %d: percentage discount */
					__( 'Duo Volume Savings (%d%% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
					(int) round( $qty2_pct * 100 )
				);
			}
			$cart->add_fee( $label, -1 * round( $subtotal * $pct, 2 ) );
		} elseif ( ! empty( $features['bogo_deals'] ) && $total_qty >= 2 ) {
			$bogo_discount = 0.0;
			foreach ( $cart->get_cart() as $cart_item ) {
				$qty = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
				if ( $qty >= 2 && isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) && method_exists( $cart_item['data'], 'get_price' ) ) {
					$unit_price     = (float) $cart_item['data']->get_price();
					$bogo_discount += floor( $qty / 2 ) * ( $unit_price * $bogo_pct );
				}
			}
			if ( $bogo_discount > 0 ) {
				$bogo_lbl = sprintf(
					/* translators: %d: percentage discount */
					__( 'BOGO Deal (%d%% Off 2nd Item)', 'cartselix-conversion-suite-for-woocommerce' ),
					(int) round( $bogo_pct * 100 )
				);
				$cart->add_fee( $bogo_lbl, -1 * round( $bogo_discount, 2 ) );
			}
		} elseif ( ! empty( $features['fbt_bundles'] ) && ! empty( $session_promos['fbt_active'] ) && count( $cart->get_cart() ) >= 2 ) {
			$fbt_lbl = sprintf(
				/* translators: %d: percentage discount */
				__( 'Frequently Bought Together (%d%% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
				(int) round( $fbt_pct * 100 )
			);
			$cart->add_fee( $fbt_lbl, -1 * round( $subtotal * $fbt_pct, 2 ) );
		}

		if ( ! empty( $features['post_purchase_upsell'] ) && ! empty( $session_promos['vip_upsell_id'] ) ) {
			$vip_id = (int) $session_promos['vip_upsell_id'];
			foreach ( $cart->get_cart() as $cart_item ) {
				if ( isset( $cart_item['product_id'] ) && (int) $cart_item['product_id'] === $vip_id && isset( $cart_item['data'] ) && method_exists( $cart_item['data'], 'get_price' ) ) {
					$vip_unit = (float) $cart_item['data']->get_price();
					if ( $vip_unit > 0 ) {
						$cart->add_fee(
							__( 'VIP Checkout Add-On (50% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
							-1 * round( $vip_unit * 0.50, 2 )
						);
					}
					break;
				}
			}
		}

		if ( ! empty( $session_promos['promo_pct'] ) && empty( $cart->get_applied_coupons() ) ) {
			$promo_pct = max( 5, min( 30, (int) $session_promos['promo_pct'] ) ) / 100;
			$promo_lbl = sprintf(
				/* translators: %d: percentage discount */
				__( 'Instant Store Reward (%d%% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
				(int) round( $promo_pct * 100 )
			);
			$cart->add_fee( $promo_lbl, -1 * round( $subtotal * $promo_pct, 2 ) );
		}

		$tier_goal = (float) $settings['tier_disc_goal'];
		if ( ! empty( $features['tiered_cart_rewards'] ) && $tier_goal > 0 && $subtotal >= $tier_goal ) {
			$cart->add_fee(
				__( 'Cart Milestone Reward (10% Off)', 'cartselix-conversion-suite-for-woocommerce' ),
				-1 * round( $subtotal * 0.10, 2 )
			);
		}
	}
}
