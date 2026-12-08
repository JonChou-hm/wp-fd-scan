<?php
/**
 * Admin order screen: review address change requests.
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the review box and handles approve/reject.
 */
class Bahader_OE_Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'admin_post_bahader_oe_review', array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * Register the box on the order screen (HPOS and legacy).
	 *
	 * @param string           $post_type   Post type or screen ID.
	 * @param WP_Post|WC_Order $post_or_order Object being edited.
	 */
	public static function add_box( $post_type, $post_or_order = null ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : ( $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : null );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$has_request = (bool) $order->get_meta( Bahader_OE_Window::META_REQUEST );
		$is_cancel   = $order->has_status( Bahader_OE_Status::CANCEL_REQ );
		$is_open     = $order->has_status( Bahader_OE_Status::OPEN );
		if ( ! $has_request && ! $is_cancel && ! $is_open ) {
			return;
		}

		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'bahader-oe-review', __( 'Edit order after checkout', 'bahader-edit-order-after-checkout-for-woocommerce' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
	}

	/**
	 * Box content.
	 *
	 * @param WP_Post|WC_Order $post_or_order Object being edited.
	 */
	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}

		if ( $order->has_status( Bahader_OE_Status::OPEN ) ) {
			printf(
				'<p>%s</p>',
				sprintf(
					/* translators: %s: date and time */
					esc_html__( 'Held for customer changes until %s, then it moves to Processing automatically. Change the status yourself to release it sooner.', 'bahader-edit-order-after-checkout-for-woocommerce' ),
					esc_html( Bahader_OE_Window::ends_label( $order ) )
				)
			);
		}

		if ( $order->has_status( Bahader_OE_Status::CANCEL_REQ ) ) {
			echo '<p><strong>' . esc_html__( 'The customer asked to cancel.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</strong> ' . esc_html__( 'Refund the payment (Refund button below the items), then set the status to Cancelled.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</p>';
		}

		$request = $order->get_meta( Bahader_OE_Window::META_REQUEST );
		if ( ! is_array( $request ) || empty( $request['address'] ) ) {
			return;
		}

		$formatted = WC()->countries->get_formatted_address( self::prefix_keys( $request['address'] ) );
		echo '<p><strong>' . esc_html__( 'Requested shipping address', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</strong></p>';
		echo '<p>' . wp_kses( $formatted, array( 'br' => array() ) ) . '</p>';
		if ( ! empty( $request['phone'] ) ) {
			/* translators: %s: phone number */
			echo '<p>' . esc_html( sprintf( __( 'Phone: %s', 'bahader-edit-order-after-checkout-for-woocommerce' ), $request['phone'] ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'The country, region or postcode changed. After approving, check shipping and tax and recalculate if needed.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</p>';

		foreach ( array( 'approve' => __( 'Approve', 'bahader-edit-order-after-checkout-for-woocommerce' ), 'reject' => __( 'Reject', 'bahader-edit-order-after-checkout-for-woocommerce' ) ) as $decision => $label ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'bahader_oe_review',
						'order_id' => $order->get_id(),
						'decision' => $decision,
					),
					admin_url( 'admin-post.php' )
				),
				'bahader_oe_review_' . $order->get_id()
			);
			printf(
				'<a class="button%s" href="%s" style="margin-right:6px;">%s</a>',
				'approve' === $decision ? ' button-primary' : '',
				esc_url( $url ),
				esc_html( $label )
			);
		}
	}

	/**
	 * Fill every key WooCommerce's address formatter expects, so missing ones print as blank.
	 *
	 * @param array $address Address props.
	 * @return array
	 */
	protected static function prefix_keys( $address ) {
		$keys = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = isset( $address[ $key ] ) ? $address[ $key ] : '';
		}
		return $out;
	}

	/**
	 * Approve or reject a request.
	 */
	public static function handle_review() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'bahader_oe_review_' . $order_id );

		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
		}

		$order    = wc_get_order( $order_id );
		$decision = isset( $_GET['decision'] ) ? sanitize_key( wp_unslash( $_GET['decision'] ) ) : '';
		$request  = $order ? $order->get_meta( Bahader_OE_Window::META_REQUEST ) : null;
		$result   = 'none';

		if ( $order && is_array( $request ) && ! empty( $request['address'] ) ) {
			if ( 'approve' === $decision ) {
				$current = array();
				foreach ( $request['address'] as $prop => $value ) {
					$getter = 'get_shipping_' . $prop;
					if ( is_callable( array( $order, $getter ) ) && (string) $order->$getter() !== (string) $value ) {
						$current[ $prop ] = $value;
					}
				}
				$phone = ( isset( $request['phone'] ) && $request['phone'] !== $order->get_billing_phone() ) ? $request['phone'] : null;
				$order->delete_meta_data( Bahader_OE_Window::META_REQUEST );
				Bahader_OE_Frontend::apply_address( $order, $current, $phone, __( 'Store (approved customer request)', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
				$result = 'approved';
			} elseif ( 'reject' === $decision ) {
				$order->delete_meta_data( Bahader_OE_Window::META_REQUEST );
				$order->add_order_note( __( 'Address change request rejected. Contact the customer if needed.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
				$order->save();
				$result = 'rejected';
			}
		}

		$back = $order ? $order->get_edit_order_url() : admin_url();
		wp_safe_redirect( add_query_arg( 'bahader_oe_result', $result, $back ) );
		exit;
	}

	/**
	 * Confirmation notice after review.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$result = isset( $_GET['bahader_oe_result'] ) ? sanitize_key( wp_unslash( $_GET['bahader_oe_result'] ) ) : '';
		if ( 'approved' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Address change approved. Check shipping and tax, and recalculate the order if needed.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</p></div>';
		} elseif ( 'rejected' === $result ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Address change rejected.', 'bahader-edit-order-after-checkout-for-woocommerce' ) . '</p></div>';
		}
	}
}
