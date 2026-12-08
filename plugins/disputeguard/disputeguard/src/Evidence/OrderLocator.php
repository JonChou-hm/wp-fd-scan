<?php
/**
 * Finds the WooCommerce order a dispute refers to.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Evidence;

use DisputeGuard\WooCommerce\Mapping\Money;
use DisputeGuard\WooCommerce\Sync\OrderSync;

defined( 'ABSPATH' ) || exit;

/**
 * Lookup order: data.order.external_id → processor ids (transaction id, then gateway meta) →
 * customer email + amount + currency.
 */
class OrderLocator {

	const CPT_META_QUERY_VAR = 'disputeguard_meta_query';

	/**
	 * Meta keys that may hold a Stripe charge id.
	 *
	 * @var string[]
	 */
	const CHARGE_META_KEYS = array( '_charge_id', '_stripe_charge_id' );

	/**
	 * Meta keys that may hold a Stripe PaymentIntent id.
	 *
	 * @var string[]
	 */
	const INTENT_META_KEYS = array( '_stripe_intent_id', '_intent_id', '_payment_intent_id' );

	/**
	 * Register the CPT query-var bridge so meta lookups work without HPOS too.
	 */
	public function register(): void {
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( $this, 'cpt_meta_query' ), 10, 2 );
	}

	/**
	 * Filter: translate our custom query var into a WP_Query meta_query (legacy post storage).
	 *
	 * @param array<string, mixed> $query      WP_Query args.
	 * @param array<string, mixed> $query_vars wc_get_orders() args.
	 * @return array<string, mixed>
	 */
	public function cpt_meta_query( $query, $query_vars ) {
		if ( ! empty( $query_vars[ self::CPT_META_QUERY_VAR ] ) && is_array( $query_vars[ self::CPT_META_QUERY_VAR ] ) ) {
			$query['meta_query']   = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- exact matches on payment-ID meta keys, run once per dispute.
			$query['meta_query'][] = $query_vars[ self::CPT_META_QUERY_VAR ];
		}
		return $query;
	}

	/**
	 * Locate the order for an evidence.requested payload's `data`.
	 *
	 * @param array<string, mixed> $data Payload data (dispute, order, requested).
	 * @return \WC_Order|null
	 */
	public function locate( array $data ) {
		$dispute = isset( $data['dispute'] ) && is_array( $data['dispute'] ) ? $data['dispute'] : array();

		// 1. DisputeGuard already matched the order.
		if ( isset( $data['order'] ) && is_array( $data['order'] ) && ! empty( $data['order']['external_id'] ) ) {
			$order = $this->by_id( (string) $data['order']['external_id'] );
			if ( null !== $order ) {
				return $order;
			}
		}

		// 2. Processor identifiers.
		$charge_id = isset( $dispute['charge_id'] ) ? trim( (string) $dispute['charge_id'] ) : '';
		$intent_id = isset( $dispute['payment_intent_id'] ) ? trim( (string) $dispute['payment_intent_id'] ) : '';
		$txn_id    = isset( $dispute['transaction_id'] ) ? trim( (string) $dispute['transaction_id'] ) : '';

		foreach ( array( $charge_id, $intent_id, $txn_id ) as $id ) {
			if ( '' === $id ) {
				continue;
			}
			$order = $this->by_transaction_id( $id );
			if ( null !== $order ) {
				return $order;
			}
		}
		if ( '' !== $charge_id ) {
			$order = $this->by_meta( self::CHARGE_META_KEYS, $charge_id );
			if ( null !== $order ) {
				return $order;
			}
		}
		if ( '' !== $intent_id ) {
			$order = $this->by_meta( self::INTENT_META_KEYS, $intent_id );
			if ( null !== $order ) {
				return $order;
			}
		}

		// 3. Customer email + exact amount (+ currency).
		$email = isset( $dispute['customer_email'] ) ? sanitize_email( (string) $dispute['customer_email'] ) : '';
		if ( '' !== $email && isset( $dispute['amount'] ) ) {
			$currency = isset( $dispute['currency'] ) ? (string) $dispute['currency'] : '';
			return $this->by_email_and_amount( $email, (int) $dispute['amount'], $currency );
		}

		return null;
	}

	/**
	 * Order by id when it is a real shop order.
	 *
	 * @param string $external_id External id (order id string).
	 * @return \WC_Order|null
	 */
	public function by_id( string $external_id ) {
		if ( ! ctype_digit( $external_id ) ) {
			return null;
		}
		$order = wc_get_order( (int) $external_id );
		return OrderSync::is_syncable( $order ) ? $order : null;
	}

	/**
	 * Order by WooCommerce transaction id.
	 *
	 * @param string $transaction_id Transaction id.
	 * @return \WC_Order|null
	 */
	public function by_transaction_id( string $transaction_id ) {
		return $this->first(
			array(
				'transaction_id' => $transaction_id,
			)
		);
	}

	/**
	 * Order by any of several meta keys.
	 *
	 * @param string[] $keys  Meta keys.
	 * @param string   $value Value.
	 * @return \WC_Order|null
	 */
	public function by_meta( array $keys, string $value ) {
		$clause = array( 'relation' => 'OR' );
		foreach ( $keys as $key ) {
			$clause[] = array(
				'key'   => $key,
				'value' => $value,
			);
		}

		if ( self::hpos_enabled() ) {
			return $this->first( array( 'meta_query' => array( $clause ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- exact matches on payment-ID meta keys, run once per dispute.
		}
		return $this->first( array( self::CPT_META_QUERY_VAR => $clause ) );
	}

	/**
	 * Most recent order for an email whose total equals the disputed amount.
	 *
	 * @param string $email    Billing email.
	 * @param int    $amount   Amount in minor units.
	 * @param string $currency Currency (optional).
	 * @return \WC_Order|null
	 */
	public function by_email_and_amount( string $email, int $amount, string $currency ) {
		$orders = wc_get_orders(
			array(
				'type'          => 'shop_order',
				'billing_email' => $email,
				'limit'         => 25,
				'orderby'       => 'date',
				'order'         => 'DESC',
			)
		);

		foreach ( (array) $orders as $order ) {
			if ( ! OrderSync::is_syncable( $order ) ) {
				continue;
			}
			if ( '' !== $currency && strtolower( $currency ) !== strtolower( (string) $order->get_currency() ) ) {
				continue;
			}
			if ( Money::to_minor( $order->get_total(), (string) $order->get_currency() ) === $amount ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * First matching shop order.
	 *
	 * @param array<string, mixed> $args Extra wc_get_orders() args.
	 * @return \WC_Order|null
	 */
	private function first( array $args ) {
		$orders = wc_get_orders(
			array_merge(
				array(
					'type'  => 'shop_order',
					'limit' => 1,
				),
				$args
			)
		);
		$order  = is_array( $orders ) && ! empty( $orders ) ? reset( $orders ) : null;
		return OrderSync::is_syncable( $order ) ? $order : null;
	}

	/**
	 * Whether HPOS is the authoritative order storage.
	 */
	public static function hpos_enabled(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}
}
