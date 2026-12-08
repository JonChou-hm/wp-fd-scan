<?php

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce: both checkouts (classic and blocks) and both order storages (posts and HPOS).
 * Orders are only ever read through WC_Order, never as posts.
 */
class Meow_MWAFF_Shops_WooCommerce extends Meow_MWAFF_Shops_Shop {

	public function __construct( $core ) {
		parent::__construct( $core );
		// Declared whether the shop is switched on or not: our code never touches order storage directly.
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
	}

	public function id() {
		return 'woocommerce';
	}

	public function name() {
		return 'WooCommerce';
	}

	public function is_available() {
		return class_exists( 'WooCommerce' );
	}

	public function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MWAFF_ENTRY, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MWAFF_ENTRY, true );
		}
	}

	public function hooks() {
		// The classic checkout passes the order ID, the block checkout the order itself.
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'on_order_created' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'on_order_created' ) );

		add_action( 'woocommerce_order_status_completed', array( $this, 'on_order_paid' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_order_paid' ) );

		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_order_refunded' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_order_gone' ) );
		add_action( 'woocommerce_order_status_failed', array( $this, 'on_order_gone' ) );
		// Trashed: the first hook is for orders in their own tables (HPOS), the second for orders stored as posts.
		add_action( 'woocommerce_trash_order', array( $this, 'on_order_gone' ) );
		add_action( 'wp_trash_post', array( $this, 'on_order_gone' ) );

		add_action( 'woocommerce_coupon_options', array( $this, 'coupon_field' ), 10, 2 );
		add_action( 'woocommerce_coupon_options_save', array( $this, 'save_coupon_field' ), 10, 2 );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product_fields' ) );
	}

	public function order_url( $order_id ) {
		$order = wc_get_order( $order_id );
		return $order ? $order->get_edit_order_url() : '';
	}

	public function on_order_created( $order ) {
		$order = wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		$with_tax = ! $this->core->get_option( 'exclude_tax' );
		$items    = $order->get_items();
		$shipping = 0;
		if ( $items && ! $this->core->get_option( 'exclude_shipping' ) ) {
			// Shipping is shared equally between the products.
			$shipping = ( (float) $order->get_shipping_total() + ( $with_tax ? (float) $order->get_shipping_tax() : 0 ) ) / count( $items );
		}
		$lines = array();
		foreach ( $items as $item ) {
			$lines[] = array(
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'base'       => (float) $item->get_total() + ( $with_tax ? (float) $item->get_total_tax() : 0 ) + $shipping,
			);
		}
		$this->place( $order->get_id(), $order->get_billing_email(), $lines, $order->get_currency(), $this->coupon_affiliate( $order ) );
	}

	public function on_order_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		// Cash on delivery is "processing" before any money came in: the commission waits for "completed".
		if ( $order && ! ( 'processing' === $order->get_status() && 'cod' === $order->get_payment_method() ) ) {
			$this->confirm( $order->get_id() );
		}
	}

	public function on_order_refunded( $order_id ) {
		if ( $this->core->get_option( 'reject_on_refund' ) ) {
			$this->on_order_gone( $order_id );
		}
	}

	public function on_order_gone( $order_id ) {
		// wp_trash_post fires for every post type, and refunds are orders too: only real orders count.
		$order = wc_get_order( $order_id );
		if ( $order && 'shop_order' === $order->get_type() ) {
			$this->cancel( $order->get_id() );
		}
	}

	/** The affiliate linked to one of the order's coupons, or 0. */
	private function coupon_affiliate( $order ) {
		foreach ( $order->get_coupon_codes() as $code ) {
			$affiliate_id = absint( get_post_meta( wc_get_coupon_id_by_code( $code ), self::COUPON_META, true ) );
			if ( $affiliate_id ) {
				return $affiliate_id;
			}
		}
		return 0;
	}

	public function coupon_field( $coupon_id, $coupon ) {
		echo '<p class="form-field"><label for="mwaff_affiliate">' . esc_html__( 'Affiliate', 'meow-affiliates' ) . '</label>';
		echo wp_kses( $this->affiliate_select( (int) $coupon->get_meta( self::COUPON_META ) ), Meow_MWAFF_Admin::HTML );
		echo wp_kses_post( wc_help_tip( __( 'Orders using this coupon earn this affiliate a commission, even without their link.', 'meow-affiliates' ) ) ) . '</p>';
	}

	/**
	 * WooCommerce already checked its nonce and the user's rights before this runs; we check them again so this
	 * never depends on how it is called.
	 */
	private function can_save( $post_id ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		return wp_verify_nonce( $nonce, 'woocommerce_save_data' ) && current_user_can( 'edit_post', $post_id );
	}

	public function save_coupon_field( $coupon_id, $coupon ) {
		if ( ! $this->can_save( $coupon_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in can_save().
		$affiliate_id = isset( $_POST['mwaff_affiliate'] ) ? absint( $_POST['mwaff_affiliate'] ) : 0;
		if ( $affiliate_id && $this->core->db->get_affiliate( $affiliate_id ) ) {
			update_post_meta( $coupon_id, self::COUPON_META, $affiliate_id );
		} else {
			delete_post_meta( $coupon_id, self::COUPON_META );
		}
	}

	public function product_fields() {
		woocommerce_wp_text_input( array(
			'id'          => self::RATE_META,
			'label'       => __( 'Affiliate rate (%)', 'meow-affiliates' ),
			'description' => __( 'Commission for this product. Empty: the affiliate\'s own rate, or the default one.', 'meow-affiliates' ),
			'desc_tip'    => true,
			'data_type'   => 'decimal',
		) );
		woocommerce_wp_checkbox( array(
			'id'          => self::DISABLED_META,
			'label'       => __( 'No commission', 'meow-affiliates' ),
			'description' => __( 'This product never earns affiliates a commission.', 'meow-affiliates' ),
			'cbvalue'     => '1',
		) );
	}

	public function save_product_fields( $product ) {
		if ( ! $this->can_save( $product->get_id() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in can_save().
		$rate = isset( $_POST[ self::RATE_META ] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST[ self::RATE_META ] ) ) ) : '';
		if ( '' === $rate ) {
			$product->delete_meta_data( self::RATE_META );
		} else {
			$product->update_meta_data( self::RATE_META, $rate );
		}
		if ( empty( $_POST[ self::DISABLED_META ] ) ) {
			$product->delete_meta_data( self::DISABLED_META );
		} else {
			$product->update_meta_data( self::DISABLED_META, 1 );
		}
		// phpcs:enable
	}
}
