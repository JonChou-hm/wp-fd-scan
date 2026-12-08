<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets the merchant enable/disable/reorder/require WooCommerce's built-in
 * checkout fields via a settings screen, instead of editing theme PHP.
 * Pro layer (multistep, order bumps) hooks in on top of this same filter.
 */
class Quickout_Checkout_Fields {

	const OPTION_KEY = 'quickout_checkout_fields';
	const COUPON_META_KEY = '_quickout_enable_coupon';
	const ORDER_NOTES_META_KEY = '_quickout_enable_order_notes';

	public static function init() {
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'apply_customizations' ), 20 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'filter_order_notes_field' ), 20 );
		add_filter( 'woocommerce_coupons_enabled', array( __CLASS__, 'filter_coupon_form' ) );
	}

	/**
	 * Per-funnel "Additional information" (order notes) visibility — shown
	 * by default (matching WooCommerce's own default), hidden only when a
	 * funnel explicitly turns it off via the checkbox in the Funnel's
	 * Products box.
	 */
	public static function filter_order_notes_field( $fields ) {
		$funnel_id = self::get_current_context_funnel_id();
		if ( ! $funnel_id ) {
			return $fields;
		}

		if ( '0' === get_post_meta( $funnel_id, self::ORDER_NOTES_META_KEY, true ) ) {
			unset( $fields['order']['order_comments'] );
		}

		return $fields;
	}

	/**
	 * Funnel ID for the page currently being viewed — a real quickout_step,
	 * or a WooCommerce product page with Quickout Checkout enabled for it
	 * (see Quickout_Product_Checkout). Shared by the per-funnel coupon/order-
	 * notes toggles below so both apply consistently regardless of which
	 * kind of Quickout checkout page is being viewed.
	 */
	private static function get_current_context_funnel_id() {
		if ( is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			return (int) get_post_meta( get_queried_object_id(), '_quickout_funnel_id', true );
		}
		return class_exists( 'Quickout_Product_Checkout' )
			? Quickout_Product_Checkout::get_active_funnel_id_for_current_product()
			: 0;
	}

	/**
	 * Per-funnel, not global, and hidden by default — set via the checkbox
	 * in the Funnel's Products box (see Quickout_Funnel_Products). Only
	 * takes effect on an actual Quickout step; a checkout rendered
	 * anywhere else keeps WooCommerce's own default coupon-form behaviour.
	 *
	 * Hooked to `woocommerce_coupons_enabled`, not
	 * `woocommerce_checkout_show_coupon_form` — WooCommerce's own
	 * checkout/form-coupon.php template gates the ENTIRE "Have a coupon?"
	 * block on `wc_coupons_enabled()` (which applies this filter) and never
	 * even reads `woocommerce_checkout_show_coupon_form`, so hooking that
	 * filter had no effect at all.
	 */
	public static function filter_coupon_form( $show ) {
		$funnel_id = self::get_current_context_funnel_id();
		if ( ! $funnel_id ) {
			return $show;
		}

		return '1' === get_post_meta( $funnel_id, self::COUPON_META_KEY, true );
	}

	/**
	 * Stored shape:
	 * [ 'billing' => [ 'billing_company' => ['enabled' => false, 'required' => false, 'priority' => 30], ... ], ... ]
	 */
	public static function get_settings() {
		$defaults = get_option( self::OPTION_KEY, array() );
		return is_array( $defaults ) ? $defaults : array();
	}

	public static function save_settings( $settings ) {
		update_option( self::OPTION_KEY, $settings );
	}

	public static function apply_customizations( $fields ) {
		$settings = self::get_settings();

		if ( empty( $settings ) ) {
			return $fields;
		}

		foreach ( $settings as $group => $group_fields ) {
			if ( empty( $fields[ $group ] ) ) {
				continue;
			}

			foreach ( $group_fields as $field_key => $config ) {
				if ( empty( $fields[ $group ][ $field_key ] ) ) {
					continue;
				}

				if ( isset( $config['enabled'] ) && ! $config['enabled'] ) {
					unset( $fields[ $group ][ $field_key ] );
					continue;
				}

				if ( isset( $config['required'] ) ) {
					$fields[ $group ][ $field_key ]['required'] = (bool) $config['required'];
				}

				if ( isset( $config['priority'] ) ) {
					$fields[ $group ][ $field_key ]['priority'] = (int) $config['priority'];
				}

				if ( ! empty( $config['label'] ) ) {
					$fields[ $group ][ $field_key ]['label'] = $config['label'];
				}
			}
		}

		return $fields;
	}
}
