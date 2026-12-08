<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the steps inside a funnel together:
 *  - "Next Step" button links forward to the next page in step order
 *    (optionally adding a product to the cart on the way, via WooCommerce's
 *    native ?add-to-cart= GET handling — no custom AJAX needed).
 *  - After an order is placed on a funnel's checkout step, the customer is
 *    sent to that funnel's thank-you step instead of WooCommerce's default
 *    order-received page.
 */
class Quickout_Step_Router {

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'remember_current_step' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'tag_order_with_funnel' ) );
		add_filter( 'woocommerce_get_return_url', array( __CLASS__, 'maybe_redirect_to_thankyou_step' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'maybe_fire_thankyou_tracking' ) );
		add_filter( 'woocommerce_is_checkout', array( __CLASS__, 'treat_step_as_checkout' ) );
	}

	/**
	 * WooCommerce only enqueues checkout.js (the script that listens for the
	 * `update_checkout` event and AJAX-refreshes the order review totals)
	 * when `is_checkout()` is true, which by default only ever matches the
	 * store's one designated Checkout page. A Quickout Landing/Checkout
	 * step is a different, custom-post-type page, so without this filter
	 * `is_checkout()` returns false there — checkout.js never loads, and
	 * ticking/unticking a Buy Box product silently never updates the price
	 * even though the product is actually added or removed server-side.
	 */
	public static function treat_step_as_checkout( $is_checkout ) {
		if ( $is_checkout ) {
			return $is_checkout;
		}

		if ( is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			$step_type = get_post_meta( get_queried_object_id(), '_quickout_step_type', true );
			return in_array( $step_type, array( 'landing', 'checkout' ), true );
		}

		if ( class_exists( 'Quickout_Product_Checkout' ) ) {
			return (bool) Quickout_Product_Checkout::get_active_funnel_id_for_current_product();
		}

		return $is_checkout;
	}

	/**
	 * WooCommerce only fires `woocommerce_thankyou` (the hook every Facebook
	 * Pixel / Google Ads / analytics "Purchase" tracking integration listens
	 * for) from inside its own checkout/thankyou.php template — which only
	 * ever renders on the store's one designated Checkout page. A
	 * Quickout Thank You step is a *different* page, so without this,
	 * every ad-tracking plugin on the site would silently never see a
	 * conversion for funnel orders. Firing it here (with the same real
	 * order ID + a WooCommerce order object already in place) makes every
	 * existing pixel/tracking integration work exactly as it already does
	 * on the normal checkout, no separate Quickout-specific setup needed.
	 */
	public static function maybe_fire_thankyou_tracking() {
		if ( ! is_singular( Quickout_Step_CPT::POST_TYPE ) || ! function_exists( 'WC' ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( 'thankyou' !== get_post_meta( $post_id, '_quickout_step_type', true ) ) {
			return;
		}

		$order_id = isset( $_GET['order-received'] ) ? absint( $_GET['order-received'] ) : 0;
		$key      = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : '';
		if ( ! $order_id || ! $key ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_order_key() !== $key ) {
			return;
		}

		// Fire once per order, ever — a page refresh must not re-count the
		// same purchase as a second conversion in ad platforms/analytics.
		if ( $order->get_meta( '_quickout_thankyou_fired' ) ) {
			return;
		}

		$order->update_meta_data( '_quickout_thankyou_fired', 'yes' );
		$order->save();

		do_action( 'woocommerce_thankyou', $order_id );
	}

	private static function get_funnel_id_for_post( $post_id ) {
		$funnel_id = get_post_meta( $post_id, '_quickout_funnel_id', true );
		return $funnel_id ? (int) $funnel_id : 0;
	}

	/**
	 * While browsing any step of a funnel (the checkout form can live on
	 * the landing step itself in the single-page layout, not just a
	 * dedicated "checkout" step type), remember which funnel it belongs to
	 * so we can tag the resulting order once it's placed.
	 */
	public static function remember_current_step() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		if ( is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			$post_id   = get_queried_object_id();
			$funnel_id = self::get_funnel_id_for_post( $post_id );
		} elseif ( class_exists( 'Quickout_Product_Checkout' )
			&& ( $funnel_id = Quickout_Product_Checkout::get_active_funnel_id_for_current_product() ) ) {
			$post_id = Quickout_Product_Checkout::get_landing_step_id( $funnel_id );
		} else {
			return;
		}

		if ( $funnel_id ) {
			WC()->session->set( 'quickout_active_funnel_id', $funnel_id );
			// The specific step, not just the funnel — WooCommerce's own
			// `update_checkout` AJAX refresh re-renders the payment/button
			// section in a separate request where `is_singular()` no longer
			// resolves to this step, so Quickout_Checkout_Renderer reads
			// this back to know which post's widget settings to re-apply.
			WC()->session->set( 'quickout_active_step_id', $post_id );
		}
	}

	public static function tag_order_with_funnel( $order_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$funnel_id = WC()->session->get( 'quickout_active_funnel_id' );
		if ( $funnel_id ) {
			update_post_meta( $order_id, '_quickout_funnel_id', absint( $funnel_id ) );
			do_action( 'quickout_order_converted', absint( $funnel_id ) );
		}
	}

	public static function maybe_redirect_to_thankyou_step( $url, $order ) {
		if ( ! $order ) {
			return $url;
		}

		$funnel_id = get_post_meta( $order->get_id(), '_quickout_funnel_id', true );
		if ( ! $funnel_id ) {
			return $url;
		}

		$thankyou_page_id = self::find_step_page_id( (int) $funnel_id, 'thankyou' );
		if ( ! $thankyou_page_id ) {
			return $url;
		}

		return add_query_arg(
			array(
				'order-received' => $order->get_id(),
				'key'             => $order->get_order_key(),
			),
			get_permalink( $thankyou_page_id )
		);
	}

	private static function find_step_page_id( $funnel_id, $step_type ) {
		foreach ( Quickout_Funnel_CPT::get_steps( $funnel_id ) as $step ) {
			if ( $step->step_type === $step_type ) {
				return (int) $step->ID;
			}
		}
		return 0;
	}

	/**
	 * URL of the next step after $post_id in its funnel, or empty string if
	 * it's the last step / not part of a funnel.
	 */
	public static function get_next_step_url( $post_id ) {
		$funnel_id = self::get_funnel_id_for_post( $post_id );
		if ( ! $funnel_id ) {
			return '';
		}

		$steps = Quickout_Funnel_CPT::get_steps( $funnel_id );
		$ids   = wp_list_pluck( $steps, 'ID' );
		$index = array_search( (int) $post_id, array_map( 'intval', $ids ), true );

		if ( false === $index || ! isset( $ids[ $index + 1 ] ) ) {
			return '';
		}

		return get_permalink( $ids[ $index + 1 ] );
	}
}
