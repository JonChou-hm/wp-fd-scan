<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates WooCommerce Subscriptions into fct_subscriptions. Only does
 * anything if the WooCommerce Subscriptions plugin is active — plain
 * WooCommerce has no recurring billing concept to migrate.
 */
class PXWFCM_Subscription_Migrator extends PXWFCM_Migrator_Base {

	public function key() {
		return 'subscription';
	}

	public function is_available() {
		return function_exists( 'wcs_get_subscriptions' ) && class_exists( 'WC_Subscriptions' );
	}

	public function total() {
		if ( ! $this->is_available() ) {
			return 0;
		}
		$ids = wcs_get_subscriptions( array( 'subscriptions_per_page' => -1, 'subscription_status' => 'any', 'return' => 'ids' ) );
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	public function process_batch( $offset, $batch_size ) {
		$result = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		if ( ! $this->is_available() ) {
			return $result;
		}

		$ids = wcs_get_subscriptions(
			array(
				'subscriptions_per_page' => $batch_size,
				'offset'                 => $offset,
				'subscription_status'    => 'any',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'return'                 => 'ids',
			)
		);

		foreach ( $ids as $sub_id ) {
			try {
				if ( PXWFCM_Helper::get_mapped_id( 'subscription', $sub_id ) ) {
					$result['skipped']++;
					continue;
				}

				$subscription = wcs_get_subscription( $sub_id );
				if ( ! $subscription ) {
					$result['skipped']++;
					continue;
				}

				$parent_order_id = $subscription->get_parent_id();
				$fc_parent_order_id = $parent_order_id ? PXWFCM_Helper::get_mapped_id( 'order', $parent_order_id ) : 0;
				if ( ! $fc_parent_order_id ) {
					// Parent order hasn't been migrated (or was filtered out) — skip, log for manual review.
					$this->log( 'Subscription #' . $sub_id . ' has no migrated parent order (#' . $parent_order_id . ') — skipped.', 'warning' );
					$result['skipped']++;
					continue;
				}

				$email       = strtolower( trim( $subscription->get_billing_email() ) );
				$customer_id = PXWFCM_Helper::get_mapped_id( 'customer_by_email_hash', crc32( $email ) );
				if ( ! $customer_id ) {
					$customer_id = PXWFCM_Customer_Migrator::ensure_customer_for_email( $email );
				}

				$items = $subscription->get_items();
				$item  = $items ? reset( $items ) : null;
				$wc_product_id   = $item ? $item->get_product_id() : 0;
				$wc_variation_id = $item ? $item->get_variation_id() : 0;
				$fc_post_id = PXWFCM_Helper::get_mapped_id( 'product', $wc_product_id );
				$fc_var_id  = $wc_variation_id
					? PXWFCM_Helper::get_mapped_id( 'product_variation', $wc_variation_id )
					: PXWFCM_Helper::get_mapped_id( 'product_variation', $wc_product_id );

				$status_map = array(
					'active'         => 'active',
					'on-hold'        => 'pending',
					'cancelled'      => 'cancelled',
					'pending-cancel' => 'cancelled',
					'expired'        => 'expired',
					'pending'        => 'pending',
					'switched'       => 'cancelled',
				);
				$status = isset( $status_map[ $subscription->get_status() ] ) ? $status_map[ $subscription->get_status() ] : 'active';

				$interval = PXWFCM_Helper::billing_interval(
					$subscription->get_billing_period(),
					$subscription->get_billing_interval()
				);

				$recurring_total = (float) $subscription->get_total();
				$initial_total   = $parent_order_id ? (float) wc_get_order( $parent_order_id )->get_total() : $recurring_total;
				$signup_fee      = max( 0, $initial_total - $recurring_total );

				$vendor_sub_id = $subscription->get_meta( '_stripe_subscription_id' ) ?: '';

				$renewals = $subscription->get_related_orders( 'ids', 'renewal' );
				$bill_count = count( $renewals ) + 1; // parent order counts as the first bill

				$table = PXWFCM_Helper::table( 'subscriptions' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
				$fc_sub_id = PXWFCM_Writer::db_insert(
					$table,
					array(
						'uuid'                  => PXWFCM_Helper::uuid(),
						'customer_id'           => $customer_id,
						'parent_order_id'       => $fc_parent_order_id,
						'product_id'            => $fc_post_id,
						'item_name'             => $item ? $item->get_name() : $subscription->get_order_number(),
						'quantity'              => $item ? (int) $item->get_quantity() : 1,
						'variation_id'          => $fc_var_id ?: 0,
						'billing_interval'      => $interval,
						'signup_fee'            => PXWFCM_Helper::to_cents( $signup_fee ),
						'initial_tax_total'     => PXWFCM_Helper::to_cents( $subscription->get_total_tax() ),
						'recurring_amount'      => PXWFCM_Helper::to_cents( $recurring_total - $subscription->get_total_tax() ),
						'recurring_tax_total'   => PXWFCM_Helper::to_cents( $subscription->get_total_tax() ),
						'recurring_total'       => PXWFCM_Helper::to_cents( $recurring_total ),
						'bill_times'            => (int) $subscription->get_requires_manual_renewal() ? 0 : 0, // WC has no fixed bill-times limit by default; 0 = until cancelled
						'bill_count'            => $bill_count,
						'expire_at'             => $subscription->get_date( 'end' ) ?: null,
						'trial_ends_at'         => $subscription->get_date( 'trial_end' ) ?: null,
						'canceled_at'           => $subscription->get_date( 'cancelled' ) ?: null,
						'collection_method'     => $subscription->get_requires_manual_renewal() ? 'manual' : 'automatic',
						'next_billing_date'     => $subscription->get_date( 'next_payment' ) ?: null,
						'trial_days'            => 0,
						'vendor_customer_id'    => $subscription->get_customer_id(),
						'vendor_subscription_id' => $vendor_sub_id,
						'status'                => $status,
						'current_payment_method' => $subscription->get_payment_method(),
						'created_at'            => $subscription->get_date( 'date_created' ) ?: current_time( 'mysql' ),
						'updated_at'            => current_time( 'mysql' ),
					)
				);
				PXWFCM_Helper::set_mapped_id( 'subscription', $sub_id, $fc_sub_id );

				// Link renewal orders (already migrated) back to this subscription via parent_id + type.
				$orders_table = PXWFCM_Helper::table( 'orders' );
				foreach ( $renewals as $renewal_wc_id ) {
					$fc_renewal_id = PXWFCM_Helper::get_mapped_id( 'order', $renewal_wc_id );
					if ( $fc_renewal_id ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
						PXWFCM_Writer::db_update(
							$orders_table,
							array( 'parent_id' => $fc_parent_order_id, 'type' => 'renewal' ),
							array( 'id' => $fc_renewal_id )
						);
					}
				}

				if ( PXWFCM_Writer::is_dry_run() ) {
					$this->log( '[DRY RUN] Would migrate subscription #' . $sub_id . ' (' . $status . ')' );
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Subscription #' . $sub_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		return $result;
	}
}
