<?php
/**
 * Watches order status changes and sends the selected ones to Klaviyo in the background.
 */

defined( 'ABSPATH' ) || exit;

class SCFK_Relay {

	const GROUP = 'statuscast-for-klaviyo';

	const ACTION = 'scfk_send_status_event';

	const MAX_ATTEMPTS = 4;

	public static function init() {
		// woocommerce_order_status_changed is skipped when an order is created directly in
		// a status (no "from"), but woocommerce_order_status_{to} always fires.
		foreach ( SCFK_Settings::selected_statuses() as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'on_status' ), 10, 3 );
		}
		add_action( self::ACTION, array( __CLASS__, 'process' ), 10, 6 );
	}

	/**
	 * @param int      $order_id   Order ID.
	 * @param WC_Order $order      Order.
	 * @param array    $transition { from, to, note, manual }.
	 */
	public static function on_status( $order_id, $order = null, $transition = array() ) {
		$to   = $transition['to'] ?? ( $order instanceof WC_Order ? $order->get_status() : '' );
		$from = $transition['from'] ?? '';
		if ( '' === $to || $from === $to ) {
			return;
		}
		self::enqueue( (int) $order_id, (string) $from, (string) $to );
	}

	/**
	 * Queues the event so a slow Klaviyo response never delays checkout or the order screen.
	 */
	public static function enqueue( $order_id, $from, $to, $manual = false ) {
		$args = array( (int) $order_id, (string) $from, (string) $to, time(), $manual ? 'manual' : 'auto' );
		as_enqueue_async_action( self::ACTION, $args, self::GROUP );
	}

	/**
	 * Action Scheduler callback. Retries network errors, 429 and 5xx with backoff.
	 */
	public static function process( $order_id, $from, $to, $changed_at, $origin = 'auto', $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$email = $order->get_billing_email();
		if ( ! is_email( $email ) ) {
			self::note( $order, __( 'Klaviyo: status event not sent, the order has no billing email.', 'statuscast-for-klaviyo' ) );
			return;
		}

		$result = SCFK_Klaviyo::send_event( self::build_attributes( $order, $from, $to, (int) $changed_at, 'manual' === $origin ) );
		$label  = wc_get_order_status_name( $to );

		if ( $result['ok'] ) {
			/* translators: %s: order status name, e.g. "Shipped". */
			self::note( $order, sprintf( __( 'Klaviyo: "%s" status event sent.', 'statuscast-for-klaviyo' ), $label ) );
			return;
		}

		if ( $result['retryable'] && $attempt < self::MAX_ATTEMPTS ) {
			$delay = max( (int) $result['retry_after'], 60 * $attempt * $attempt ) + wp_rand( 0, 30 );
			as_schedule_single_action( time() + $delay, self::ACTION, array( $order_id, $from, $to, $changed_at, $origin, $attempt + 1 ), self::GROUP );
			return;
		}

		$error = $result['code'] ? $result['code'] . ' ' . $result['message'] : $result['message'];
		wc_get_logger()->error( sprintf( 'Order %d, status %s: %s', $order_id, $to, $error ), array( 'source' => self::GROUP ) );
		/* translators: 1: order status name, 2: error returned by Klaviyo. */
		self::note( $order, sprintf( __( 'Klaviyo: "%1$s" status event failed (%2$s).', 'statuscast-for-klaviyo' ), $label, $error ) );
	}

	/**
	 * Event attributes (data.attributes) for one status change.
	 */
	public static function build_attributes( WC_Order $order, $from, $to, $changed_at, $manual = false ) {
		$items      = array();
		$names      = array();
		$categories = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product   = $item->get_product();
			$parent_id = $item->get_product_id();
			$item_cats = wp_get_post_terms( $parent_id, 'product_cat', array( 'fields' => 'names' ) );
			$item_cats = is_wp_error( $item_cats ) ? array() : $item_cats;

			$items[] = array(
				'ProductID'   => $parent_id,
				'VariantID'   => $item->get_variation_id(),
				'SKU'         => $product ? $product->get_sku() : '',
				'ProductName' => $item->get_name(),
				'Quantity'    => $item->get_quantity(),
				'ItemPrice'   => (float) $order->get_item_subtotal( $item, true ),
				'RowTotal'    => (float) $order->get_line_total( $item, true ),
				'ProductURL'  => $product ? $product->get_permalink() : '',
				'ImageURL'    => $product ? (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '',
				'Categories'  => $item_cats,
			);
			$names[]    = $item->get_name();
			$categories = array_merge( $categories, $item_cats );
		}

		$properties = array(
			'OrderId'             => $order->get_id(),
			'OrderNumber'         => $order->get_order_number(),
			'PreviousStatus'      => $from,
			'PreviousStatusLabel' => $from ? wc_get_order_status_name( $from ) : '',
			'NewStatus'           => $to,
			'NewStatusLabel'      => wc_get_order_status_name( $to ),
			'ManualResend'        => (bool) $manual,
			'Total'               => (float) $order->get_total(),
			'Subtotal'            => (float) $order->get_subtotal(),
			'ShippingTotal'       => (float) $order->get_shipping_total(),
			'DiscountTotal'       => (float) $order->get_discount_total(),
			'Currency'            => $order->get_currency(),
			'PaymentMethod'       => $order->get_payment_method_title(),
			'ShippingMethod'      => $order->get_shipping_method(),
			'CouponCodes'         => $order->get_coupon_codes(),
			'ItemCount'           => $order->get_item_count(),
			'ItemNames'           => $names,
			'Categories'          => array_values( array_unique( $categories ) ),
			'Items'               => $items,
			'OrderURL'            => $order->get_view_order_url(),
			'PaymentURL'          => $order->needs_payment() ? $order->get_checkout_payment_url() : '',
			'CustomerNote'        => $order->get_customer_note(),
			'DateCreated'         => $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : '',
		);

		/**
		 * Filters the event properties sent to Klaviyo for a status change.
		 *
		 * @param array    $properties Event properties.
		 * @param WC_Order $order      Order.
		 * @param string   $from       Previous status slug (empty for new orders).
		 * @param string   $to         New status slug.
		 */
		$properties = apply_filters( 'scfk_event_properties', $properties, $order, $from, $to );

		$profile = array_filter(
			array(
				'email'      => $order->get_billing_email(),
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
			)
		);

		$attributes = array(
			'properties'     => $properties,
			'metric'         => array(
				'data' => array(
					'type'       => 'metric',
					'attributes' => array( 'name' => SCFK_Settings::metric_name() ),
				),
			),
			'profile'        => array(
				'data' => array(
					'type'       => 'profile',
					'attributes' => $profile,
				),
			),
			'time'           => gmdate( 'c', $changed_at ),
			'value'          => (float) $order->get_total(),
			'value_currency' => $order->get_currency(),
			// Klaviyo keeps only the first event per profile + metric + unique_id, so retries never double up.
			'unique_id'      => $order->get_id() . '-' . $to . '-' . $changed_at,
		);

		/**
		 * Filters the full event attributes (metric, profile, properties, time, value...).
		 *
		 * @param array    $attributes Event attributes.
		 * @param WC_Order $order      Order.
		 */
		return apply_filters( 'scfk_event_attributes', $attributes, $order );
	}

	private static function note( WC_Order $order, $message ) {
		if ( SCFK_Settings::get( 'order_notes' ) ) {
			$order->add_order_note( $message );
		}
	}
}
