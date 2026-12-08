<?php
/**
 * WC_Order → OrderInput (docs/api/openapi.yaml).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Mapping;

use DisputeGuard\WooCommerce\Support\Dates;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Support\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a WooCommerce order onto the Connect API OrderInput schema.
 *
 * Only order CRUD getters are used (HPOS-safe). WooCommerce classes are not type-hinted so the
 * mapper can be exercised with lightweight test doubles.
 */
class OrderMapper {

	const ITEM_DESCRIPTION_MAX = 300;

	/**
	 * Payment detector.
	 *
	 * @var PaymentDetector
	 */
	private $payments;

	/**
	 * Shipment tracking reader.
	 *
	 * @var ShipmentTracking
	 */
	private $tracking;

	/**
	 * Constructor.
	 *
	 * @param PaymentDetector  $payments Payment detector.
	 * @param ShipmentTracking $tracking Tracking reader.
	 */
	public function __construct( PaymentDetector $payments, ShipmentTracking $tracking ) {
		$this->payments = $payments;
		$this->tracking = $tracking;
	}

	/**
	 * Map an order.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, mixed> OrderInput.
	 */
	public function map( $order ): array {
		$currency = strtolower( (string) $order->get_currency() );
		$items    = $this->items( $order );

		$data = array(
			'external_id'     => (string) $order->get_id(),
			'order_number'    => (string) $order->get_order_number(),
			'status'          => StatusMapper::map( (string) $order->get_status() ),
			'amount'          => Money::to_minor( $order->get_total(), $currency ),
			'currency'        => $currency,
			'refunded_amount' => Money::to_minor( $order->get_total_refunded(), $currency ),
			'placed_at'       => Dates::iso( $order->get_date_created() ) ?? gmdate( 'Y-m-d\TH:i:s\Z' ),
			'admin_url'       => (string) $order->get_edit_order_url(),
			'customer'        => $this->customer( $order ),
			'payment'         => $this->payments->detect( $order ),
			'items'           => $items,
			'fulfillment'     => $this->fulfillment( $order, $items ),
			'metadata'        => $this->metadata( $order ),
		);

		$billing = $this->address( $order, 'billing' );
		if ( null !== $billing ) {
			$data['billing_address'] = $billing;
		}
		$shipping = $this->address( $order, 'shipping' );
		if ( null !== $shipping ) {
			$data['shipping_address'] = $shipping;
		}

		$subscription = $this->subscription( $order );
		if ( null !== $subscription ) {
			$data['subscription'] = $subscription;
		}

		if ( '' === $data['admin_url'] ) {
			unset( $data['admin_url'] );
		}
		// Empty PHP arrays encode as JSON [] — drop them so objects are never sent as lists.
		foreach ( array( 'customer', 'payment' ) as $key ) {
			if ( empty( $data[ $key ] ) ) {
				unset( $data[ $key ] );
			}
		}

		/**
		 * Filters the OrderInput payload sent to DisputeGuard.
		 *
		 * @param array     $data  OrderInput.
		 * @param \WC_Order $order Order.
		 */
		return (array) apply_filters( 'disputeguard_order_payload', $data, $order );
	}

	/**
	 * Customer block.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, string>
	 */
	public function customer( $order ): array {
		$customer_id = (int) $order->get_customer_id();
		$name        = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		$customer = array(
			'external_id'        => $customer_id > 0 ? (string) $customer_id : null,
			'email'              => self::nullable( $order->get_billing_email() ),
			'name'               => self::nullable( $name ),
			'phone'              => self::nullable( $order->get_billing_phone() ),
			'account_created_at' => $customer_id > 0 ? $this->account_created_at( $customer_id ) : null,
			'ip'                 => self::nullable( $order->get_customer_ip_address() ),
			'user_agent'         => self::nullable( $order->get_customer_user_agent() ),
			'device_id'          => self::nullable( $order->get_meta( OrderMeta::DEVICE_ID, true ) ),
		);

		return self::without_nulls( $customer );
	}

	/**
	 * Address block, or null when empty.
	 *
	 * @param \WC_Order|object $order Order.
	 * @param string           $type  billing|shipping.
	 * @return array<string, string>|null
	 */
	public function address( $order, string $type ): ?array {
		$get = static function ( $field ) use ( $order, $type ) {
			$method = 'get_' . $type . '_' . $field;
			return is_callable( array( $order, $method ) ) ? self::nullable( $order->{$method}() ) : null;
		};

		$name = trim( (string) $get( 'first_name' ) . ' ' . (string) $get( 'last_name' ) );

		$address = self::without_nulls(
			array(
				'line1'       => $get( 'address_1' ),
				'line2'       => $get( 'address_2' ),
				'city'        => $get( 'city' ),
				'state'       => $get( 'state' ),
				'postal_code' => $get( 'postcode' ),
				'country'     => $get( 'country' ),
			)
		);

		if ( empty( $address ) ) {
			return null;
		}

		if ( '' !== $name ) {
			$address = array( 'name' => $name ) + $address;
		}

		return $address;
	}

	/**
	 * Line items.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, array<string, mixed>>
	 */
	public function items( $order ): array {
		$currency = (string) $order->get_currency();
		$items    = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$quantity = max( 0, (int) $item->get_quantity() );
			$product  = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			$product  = is_object( $product ) ? $product : null;

			$line = array(
				'name'        => (string) $item->get_name(),
				'sku'         => $product ? self::nullable( $product->get_sku() ) : null,
				'quantity'    => $quantity,
				'unit_amount' => Money::to_minor( (float) $item->get_subtotal() / max( 1, $quantity ), $currency ),
				'description' => $product ? $this->product_description( $product ) : null,
				'type'        => $this->item_type( $product ),
				'url'         => $product ? self::nullable( $product->get_permalink() ) : null,
			);

			$items[] = self::without_nulls( $line );
		}

		return $items;
	}

	/**
	 * Item type: subscription, digital (downloadable or virtual) or physical.
	 *
	 * @param \WC_Product|object|null $product Product.
	 */
	public function item_type( $product ): ?string {
		if ( null === $product ) {
			return null;
		}

		$type = is_callable( array( $product, 'get_type' ) ) ? (string) $product->get_type() : '';
		if ( in_array( $type, array( 'subscription', 'variable-subscription', 'subscription_variation' ), true ) ) {
			return 'subscription';
		}
		if ( class_exists( '\WC_Subscriptions_Product' ) && \WC_Subscriptions_Product::is_subscription( $product ) ) {
			return 'subscription';
		}
		if ( $product->is_downloadable() || $product->is_virtual() ) {
			return 'digital';
		}
		return 'physical';
	}

	/**
	 * Fulfillment block derived from tracking data and order status.
	 *
	 * @param \WC_Order|object                 $order Order.
	 * @param array<int, array<string, mixed>> $items Mapped items.
	 * @return array<string, string>
	 */
	public function fulfillment( $order, array $items ): array {
		$status   = (string) $order->get_status();
		$tracking = $this->tracking->items( $order );

		$needs_shipping = empty( $items );
		foreach ( $items as $item ) {
			if ( ! isset( $item['type'] ) || 'physical' === $item['type'] ) {
				$needs_shipping = true;
				break;
			}
		}

		if ( ! empty( $tracking ) ) {
			$first  = $tracking[0];
			$latest = $tracking[ count( $tracking ) - 1 ];

			if ( 'delivered' === $status ) {
				$fulfillment_status = 'delivered';
			} elseif ( 'partial-shipped' === $status ) {
				$fulfillment_status = 'partial';
			} else {
				$fulfillment_status = 'fulfilled';
			}

			return self::without_nulls(
				array(
					'status'          => $fulfillment_status,
					'shipped_at'      => $first['shipped_at'],
					'carrier'         => $latest['carrier'],
					'tracking_number' => $latest['tracking_number'],
					'tracking_url'    => $latest['tracking_url'],
				)
			);
		}

		if ( ! $needs_shipping ) {
			return array( 'status' => 'not_required' );
		}

		if ( in_array( $status, array( 'completed', 'shipped', 'delivered' ), true ) ) {
			return self::without_nulls(
				array(
					'status'     => 'delivered' === $status ? 'delivered' : 'fulfilled',
					'shipped_at' => Dates::iso( $order->get_date_completed() ),
				)
			);
		}

		return array( 'status' => 'unfulfilled' );
	}

	/**
	 * Subscription block when WooCommerce Subscriptions is active.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, string>|null
	 */
	public function subscription( $order ): ?array {
		if ( ! function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			return null;
		}

		$subscriptions = wcs_get_subscriptions_for_order( $order, array( 'order_type' => 'any' ) );
		if ( empty( $subscriptions ) || ! is_array( $subscriptions ) ) {
			return null;
		}

		$subscription = reset( $subscriptions );

		return self::subscription_block( $subscription );
	}

	/**
	 * Map a WC_Subscription to the OrderInput.subscription block.
	 *
	 * @param \WC_Subscription|object $subscription Subscription.
	 * @return array<string, string>
	 */
	public static function subscription_block( $subscription ): array {
		$next = Dates::iso( $subscription->get_date( 'next_payment' ) );
		$end  = Dates::iso( $subscription->get_date( 'end' ) );

		return self::without_nulls(
			array(
				'external_id'        => (string) $subscription->get_id(),
				'status'             => (string) $subscription->get_status(),
				'started_at'         => Dates::iso( $subscription->get_date( 'start' ) ),
				'current_period_end' => null !== $next ? $next : $end,
				'cancelled_at'       => Dates::iso( $subscription->get_date( 'cancelled' ) ),
			)
		);
	}

	/**
	 * Metadata block (free-form, shown in the dashboard).
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, mixed>
	 */
	public function metadata( $order ): array {
		$currency = (string) $order->get_currency();
		$coupons  = is_callable( array( $order, 'get_coupon_codes' ) ) ? array_values( (array) $order->get_coupon_codes() ) : array();

		$meta = array(
			'platform'             => 'woocommerce',
			'payment_method'       => self::nullable( $order->get_payment_method() ),
			'payment_method_title' => self::nullable( $order->get_payment_method_title() ),
			'created_via'          => self::nullable( $order->get_created_via() ),
			'checkout_type'        => self::nullable( $order->get_meta( OrderMeta::CHECKOUT_TYPE, true ) ),
			'terms_accepted_at'    => self::nullable( $order->get_meta( OrderMeta::TERMS_ACCEPTED_AT, true ) ),
			'accept_language'      => self::nullable( $order->get_meta( OrderMeta::ACCEPT_LANGUAGE, true ) ),
			'date_paid'            => Dates::iso( $order->get_date_paid() ),
			'date_completed'       => Dates::iso( $order->get_date_completed() ),
			'shipping_total'       => Money::to_minor( $order->get_shipping_total(), $currency ),
			'discount_total'       => Money::to_minor( $order->get_discount_total(), $currency ),
			'tax_total'            => Money::to_minor( $order->get_total_tax(), $currency ),
			'shipping_method'      => self::nullable( $order->get_shipping_method() ),
			'coupons'              => empty( $coupons ) ? null : $coupons,
		);

		return self::without_nulls( array_merge( $meta, $this->payments->metadata( $order ) ) );
	}

	/**
	 * Plain-text product description (short description, falling back to the long one).
	 *
	 * @param \WC_Product|object $product Product.
	 */
	private function product_description( $product ): ?string {
		$text = Text::plain( (string) $product->get_short_description() );
		if ( '' === $text ) {
			$text = Text::plain( (string) $product->get_description() );
		}
		return '' === $text ? null : Text::truncate( Text::one_line( $text ), self::ITEM_DESCRIPTION_MAX );
	}

	/**
	 * Customer account creation date.
	 *
	 * @param int $customer_id User id.
	 */
	private function account_created_at( int $customer_id ): ?string {
		$user = get_userdata( $customer_id );
		if ( ! $user || empty( $user->user_registered ) ) {
			return null;
		}
		// user_registered is stored in UTC.
		return Dates::iso( (string) $user->user_registered );
	}

	/**
	 * Empty strings → null.
	 *
	 * @param mixed $value Value.
	 */
	public static function nullable( $value ): ?string {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		return '' === $value ? null : $value;
	}

	/**
	 * Drop null entries.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return array<string, mixed>
	 */
	public static function without_nulls( array $data ): array {
		return array_filter(
			$data,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}
}
