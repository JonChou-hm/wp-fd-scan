<?php
/**
 * Builds EventInput payloads (connect-protocol.md §7).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Events;

use DisputeGuard\WooCommerce\Mapping\Money;
use DisputeGuard\WooCommerce\Mapping\OrderMapper;
use DisputeGuard\WooCommerce\Support\Dates;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Support\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Event builders shared by live hooks (pushed ahead of time) and runtime evidence responses.
 *
 * Idempotency keys are deterministic so an event pushed live and re-sent in an evidence response
 * is stored only once.
 */
class EventFactory {

	const MESSAGE_BODY_MAX = 2000;

	/**
	 * Generic event.
	 *
	 * @param string               $type            Event type.
	 * @param mixed                $occurred_at     Date (any shape Dates::iso accepts).
	 * @param string               $idempotency_key Idempotency key.
	 * @param array<string, mixed> $refs            order_external_id, customer_email, ip, user_agent, device_id.
	 * @param array<string, mixed> $data            Type-specific data.
	 * @return array<string, mixed>
	 */
	public static function make( string $type, $occurred_at, string $idempotency_key, array $refs, array $data = array() ): array {
		$event = array(
			'type'              => $type,
			'occurred_at'       => Dates::iso( $occurred_at ) ?? gmdate( 'Y-m-d\TH:i:s\Z' ),
			'order_external_id' => isset( $refs['order_external_id'] ) ? OrderMapper::nullable( $refs['order_external_id'] ) : null,
			'customer_email'    => isset( $refs['customer_email'] ) ? OrderMapper::nullable( $refs['customer_email'] ) : null,
			'ip'                => isset( $refs['ip'] ) ? OrderMapper::nullable( $refs['ip'] ) : null,
			'user_agent'        => isset( $refs['user_agent'] ) ? OrderMapper::nullable( $refs['user_agent'] ) : null,
			'device_id'         => isset( $refs['device_id'] ) ? OrderMapper::nullable( $refs['device_id'] ) : null,
			'idempotency_key'   => substr( $idempotency_key, 0, 191 ),
		);

		$event = OrderMapper::without_nulls( $event );
		$data  = OrderMapper::without_nulls( $data );
		if ( ! empty( $data ) ) {
			$event['data'] = $data;
		}

		return $event;
	}

	/**
	 * Order references (order id + billing email).
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, string>
	 */
	public static function order_refs( $order ): array {
		return array(
			'order_external_id' => (string) $order->get_id(),
			'customer_email'    => (string) $order->get_billing_email(),
		);
	}

	/**
	 * checkout.completed from the checkout signals stored on the order.
	 *
	 * @param \WC_Order|object $order     Order.
	 * @param string|null      $terms_url Terms page URL.
	 * @return array<string, mixed>
	 */
	public static function checkout_completed( $order, ?string $terms_url = null ): array {
		$terms_at    = (string) $order->get_meta( OrderMeta::TERMS_ACCEPTED_AT, true );
		$checkout_at = $order->get_meta( OrderMeta::CHECKOUT_AT, true );
		// Only assert terms_accepted when this plugin observed the checkout (not for older orders).
		$observed = '' !== (string) $checkout_at;

		return self::make(
			'checkout.completed',
			$checkout_at ? $checkout_at : $order->get_date_created(),
			'wc-checkout-' . $order->get_id(),
			self::order_refs( $order ) + array(
				'ip'         => $order->get_customer_ip_address(),
				'user_agent' => $order->get_customer_user_agent(),
				'device_id'  => $order->get_meta( OrderMeta::DEVICE_ID, true ),
			),
			array(
				'accept_language' => OrderMapper::nullable( $order->get_meta( OrderMeta::ACCEPT_LANGUAGE, true ) ),
				'terms_accepted'  => $observed ? '' !== $terms_at : null,
				'terms_url'       => '' !== $terms_at ? $terms_url : null,
				'checkout_type'   => OrderMapper::nullable( $order->get_meta( OrderMeta::CHECKOUT_TYPE, true ) ),
				'payment_method'  => OrderMapper::nullable( $order->get_payment_method_title() ),
			)
		);
	}

	/**
	 * policy.acknowledged (terms) when terms were accepted at checkout; null otherwise.
	 *
	 * @param \WC_Order|object $order          Order.
	 * @param string|null      $terms_url      Terms page URL.
	 * @param string|null      $policy_version Policy version (terms page modified date).
	 * @return array<string, mixed>|null
	 */
	public static function terms_acknowledged( $order, ?string $terms_url, ?string $policy_version = null ): ?array {
		$terms_at = (string) $order->get_meta( OrderMeta::TERMS_ACCEPTED_AT, true );
		if ( '' === $terms_at ) {
			return null;
		}

		return self::make(
			'policy.acknowledged',
			$terms_at,
			'wc-terms-' . $order->get_id(),
			self::order_refs( $order ) + array(
				'ip'        => $order->get_customer_ip_address(),
				'device_id' => $order->get_meta( OrderMeta::DEVICE_ID, true ),
			),
			array(
				'policy'         => 'terms',
				'policy_version' => $policy_version,
				'url'            => $terms_url,
			)
		);
	}

	/**
	 * customer.login from a login history entry.
	 *
	 * @param int                  $user_id User id.
	 * @param string               $email   Customer email.
	 * @param array<string, mixed> $entry   Entry {t, ip, ua, device_id, method}.
	 * @return array<string, mixed>
	 */
	public static function login( int $user_id, string $email, array $entry ): array {
		$time = isset( $entry['t'] ) ? (int) $entry['t'] : time();

		return self::make(
			'customer.login',
			$time,
			'wc-login-' . $user_id . '-' . $time,
			array(
				'customer_email' => $email,
				'ip'             => isset( $entry['ip'] ) ? $entry['ip'] : null,
				'user_agent'     => isset( $entry['ua'] ) ? $entry['ua'] : null,
				'device_id'      => isset( $entry['device_id'] ) ? $entry['device_id'] : null,
			),
			array( 'method' => isset( $entry['method'] ) ? (string) $entry['method'] : 'password' )
		);
	}

	/**
	 * customer.account_created.
	 *
	 * @param int                  $user_id    User id.
	 * @param string               $email      Email.
	 * @param string               $username   Username.
	 * @param mixed                $created_at Registration date.
	 * @param array<string, mixed> $context    ip, user_agent, device_id.
	 * @return array<string, mixed>
	 */
	public static function account_created( int $user_id, string $email, string $username, $created_at, array $context = array() ): array {
		return self::make(
			'customer.account_created',
			$created_at,
			'wc-account-' . $user_id,
			array( 'customer_email' => $email ) + $context,
			array( 'username' => $username )
		);
	}

	/**
	 * download.accessed. The key is bucketed per minute so a live hook and the download log
	 * entry for the same download collapse into one event.
	 *
	 * @param int                  $order_id     Order id.
	 * @param string               $email        Customer email.
	 * @param string               $download_id  Download (file) id.
	 * @param int                  $timestamp    Unix time of the download.
	 * @param string|null          $product_name Product name.
	 * @param string|null          $file_name    File name.
	 * @param array<string, mixed> $context      ip, user_agent, device_id.
	 * @return array<string, mixed>
	 */
	public static function download( int $order_id, string $email, string $download_id, int $timestamp, ?string $product_name, ?string $file_name, array $context = array() ): array {
		return self::make(
			'download.accessed',
			$timestamp,
			'wc-download-' . $order_id . '-' . md5( $download_id ) . '-' . (int) floor( $timestamp / 60 ),
			array(
				'order_external_id' => (string) $order_id,
				'customer_email'    => $email,
			) + $context,
			array(
				'file_name'    => $file_name,
				'product_name' => $product_name,
			)
		);
	}

	/**
	 * communication.message for a customer-facing order note (merchant → customer).
	 *
	 * @param \WC_Order|object $order   Order.
	 * @param int              $note_id Note (comment) id.
	 * @param string           $content Note content.
	 * @param mixed            $date    Note date.
	 * @return array<string, mixed>
	 */
	public static function customer_note( $order, int $note_id, string $content, $date ): array {
		return self::make(
			'communication.message',
			$date,
			'wc-note-' . $note_id,
			self::order_refs( $order ),
			array(
				'direction' => 'outbound',
				'channel'   => 'note',
				'subject'   => sprintf( 'Order #%s note to customer', $order->get_order_number() ),
				'body'      => Text::truncate( Text::plain( $content ), self::MESSAGE_BODY_MAX ),
			)
		);
	}

	/**
	 * communication.message for the note the customer left at checkout (customer → merchant).
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<string, mixed>|null
	 */
	public static function checkout_note( $order ): ?array {
		$note = trim( (string) $order->get_customer_note() );
		if ( '' === $note ) {
			return null;
		}

		return self::make(
			'communication.message',
			$order->get_date_created(),
			'wc-checkout-note-' . $order->get_id(),
			self::order_refs( $order ),
			array(
				'direction' => 'inbound',
				'channel'   => 'note',
				'subject'   => 'Order note from customer at checkout',
				'body'      => Text::truncate( Text::plain( $note ), self::MESSAGE_BODY_MAX ),
			)
		);
	}

	/**
	 * refund.issued.
	 *
	 * @param \WC_Order|object        $order  Order.
	 * @param \WC_Order_Refund|object $refund Refund.
	 * @return array<string, mixed>
	 */
	public static function refund( $order, $refund ): array {
		$currency = (string) $order->get_currency();

		return self::make(
			'refund.issued',
			$refund->get_date_created(),
			'wc-refund-' . $refund->get_id(),
			self::order_refs( $order ),
			array(
				'amount'   => Money::to_minor( abs( (float) $refund->get_amount() ), $currency ),
				'currency' => strtolower( $currency ),
				'reason'   => OrderMapper::nullable( $refund->get_reason() ),
			)
		);
	}

	/**
	 * fulfillment.shipped for one tracking entry (idempotent per tracking number).
	 *
	 * @param \WC_Order|object     $order    Order.
	 * @param array<string, mixed> $tracking Normalised tracking entry (ShipmentTracking::normalize).
	 * @return array<string, mixed>
	 */
	public static function shipped( $order, array $tracking ): array {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$items[] = array(
				'name'     => (string) $item->get_name(),
				'quantity' => (int) $item->get_quantity(),
			);
		}

		$number = (string) $tracking['tracking_number'];

		return self::make(
			'fulfillment.shipped',
			null !== $tracking['shipped_at'] ? $tracking['shipped_at'] : time(),
			'wc-shipped-' . $order->get_id() . '-' . preg_replace( '/[^A-Za-z0-9_-]/', '', $number ),
			self::order_refs( $order ),
			array(
				'carrier'         => $tracking['carrier'],
				'tracking_number' => $number,
				'tracking_url'    => $tracking['tracking_url'],
				'items'           => $items,
			)
		);
	}

	/**
	 * subscription.renewed.
	 *
	 * @param \WC_Subscription|object $subscription Subscription.
	 * @param \WC_Order|object        $renewal      Renewal order.
	 * @return array<string, mixed>
	 */
	public static function subscription_renewed( $subscription, $renewal ): array {
		$paid = $renewal->get_date_paid();

		return self::make(
			'subscription.renewed',
			$paid ? $paid : time(),
			'wc-sub-renewed-' . $subscription->get_id() . '-' . $renewal->get_id(),
			self::order_refs( $renewal ),
			array(
				'subscription_id' => (string) $subscription->get_id(),
				'period_start'    => Dates::iso( $paid ? $paid : $renewal->get_date_created() ),
				'period_end'      => Dates::iso( $subscription->get_date( 'next_payment' ) ),
			)
		);
	}

	/**
	 * subscription.cancelled.
	 *
	 * @param \WC_Subscription|object $subscription Subscription.
	 * @param string                  $requested_by customer|merchant|system.
	 * @param string                  $status       Status that triggered the event (cancelled, pending-cancel).
	 * @return array<string, mixed>
	 */
	public static function subscription_cancelled( $subscription, string $requested_by, string $status ): array {
		$cancelled_at = Dates::iso( $subscription->get_date( 'cancelled' ) ) ?? gmdate( 'Y-m-d\TH:i:s\Z' );
		$effective    = Dates::iso( $subscription->get_date( 'end' ) ) ?? Dates::iso( $subscription->get_date( 'next_payment' ) );
		$parent_id    = (int) $subscription->get_parent_id();

		return self::make(
			'subscription.cancelled',
			$cancelled_at,
			'wc-sub-cancelled-' . $subscription->get_id() . '-' . $status,
			array(
				'order_external_id' => $parent_id > 0 ? (string) $parent_id : null,
				'customer_email'    => (string) $subscription->get_billing_email(),
			),
			array(
				'subscription_id' => (string) $subscription->get_id(),
				'cancelled_at'    => $cancelled_at,
				'effective_at'    => 'pending-cancel' === $status ? $effective : ( $effective ?? $cancelled_at ),
				'requested_by'    => $requested_by,
				'status'          => $status,
			)
		);
	}
}
