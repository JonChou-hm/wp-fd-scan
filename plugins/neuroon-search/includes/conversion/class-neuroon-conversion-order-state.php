<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Order_State {

	public static function is_tracked( $order_id ) {
		if ( get_transient( 'neuroon_tracked_' . $order_id ) ) {
			return true;
		}

		$order = wc_get_order( $order_id );
		if ( $order && $order->get_meta( '_neuroon_conversion_tracked' ) ) {
			set_transient( 'neuroon_tracked_' . $order_id, 1, Neuroon_Conversion_Tracking::PRUNE_DAYS * DAY_IN_SECONDS );
			return true;
		}

		return false;
	}

	public static function record_delivery( $order, array $conversions, array $outcome, string $path ): bool {
		$order_id = $order->get_id();
		set_transient( 'neuroon_tracked_' . $order_id, 1, Neuroon_Conversion_Tracking::PRUNE_DAYS * DAY_IN_SECONDS );

		$accepted_ids   = array();
		$rejected_lines = array();
		$rejected_product_ids = array();
		$conflict_lines = 0;

		foreach ( $outcome['attributed'] as $product_id ) {
			$accepted_ids[] = (string) $product_id;
		}
		foreach ( $outcome['rejected'] as $line ) {
			if ( 'search_conversionConflict' === $line['reason'] ) {
				$accepted_ids[] = (string) $line['productId'];
				$conflict_lines++;
				continue;
			}
			$rejected_product_ids[] = (string) $line['productId'];
			$rejected_lines[] = array(
				'productId' => (string) $line['productId'],
				'reason'    => (string) $line['reason'],
			);
		}
		$accepted_ids = array_values( array_unique( $accepted_ids ) );

		$attributed_value = 0.0;
		foreach ( $conversions as $conv ) {
			if ( isset( $conv['productId'], $conv['lineTotal'] ) && in_array( (string) $conv['productId'], $accepted_ids, true ) ) {
				$attributed_value += (float) $conv['lineTotal'];
			}
		}

		$delivered_product_ids = array_merge( $accepted_ids, $rejected_product_ids );
		$delivered_lines       = array();
		foreach ( $conversions as $conv ) {
			if ( isset( $conv['productId'], $conv['searchLogId'] ) && in_array( (string) $conv['productId'], $delivered_product_ids, true ) ) {
				$delivered_lines[] = array(
					'productId'   => (string) $conv['productId'],
					'searchLogId' => (string) $conv['searchLogId'],
				);
			}
		}

		$has_accepted = ! empty( $accepted_ids );
		$has_rejected = ! empty( $rejected_lines );

		self::write_delivery_meta( $order, $accepted_ids, $rejected_lines, $attributed_value, $has_accepted, $has_rejected, $delivered_lines );

		Neuroon_Conversion_Session_Channel::remove_attributed( array_values( array_unique( array_merge( $accepted_ids, $rejected_product_ids ) ) ) );

		self::record_delivery_metrics( $path, $has_accepted, $has_rejected, $rejected_lines, $conflict_lines );
		self::log_delivery_activity( $order_id, $accepted_ids, $rejected_lines, $has_accepted );

		self::release_lock( $order_id );

		return $has_accepted;
	}

	private static function write_delivery_meta( $order, $accepted_ids, $rejected_lines, $attributed_value, $has_accepted, $has_rejected, $delivered_lines ) {
		$order->update_meta_data( '_neuroon_conversion_tracked', 1 );
		$order->update_meta_data( '_neuroon_conversion_attributed', $has_accepted ? '1' : '0' );
		$order->update_meta_data( '_neuroon_delivered_lines', wp_json_encode( $delivered_lines ) );
		if ( $has_accepted ) {
			$order->update_meta_data( '_neuroon_attributed_products', wp_json_encode( $accepted_ids ) );
			$order->update_meta_data( '_neuroon_attributed_value', (float) $attributed_value );
		}
		if ( $has_rejected ) {
			$order->update_meta_data( '_neuroon_rejected_lines', wp_json_encode( $rejected_lines ) );
		}
		$order->save();
	}

	private static function record_delivery_metrics( $path, $has_accepted, $has_rejected, $rejected_lines, $conflict_lines ) {
		if ( $has_accepted ) {
			Neuroon_Conversion_Metrics::increment( 'orders_attributed' );
			if ( $has_rejected ) {
				Neuroon_Conversion_Metrics::increment( 'orders_partially_attributed' );
			}
		} else {
			Neuroon_Conversion_Metrics::increment( 'orders_rejected' );
		}
		foreach ( $rejected_lines as $line ) {
			Neuroon_Conversion_Metrics::increment( 'lines_rejected_' . self::rejection_bucket( $line['reason'] ) );
		}
		for ( $i = 0; $i < $conflict_lines; $i++ ) {
			Neuroon_Conversion_Metrics::increment( 'lines_conflict' );
		}
		if ( 'replay' === $path ) {
			Neuroon_Conversion_Metrics::increment( 'orders_replayed' );
		}
	}

	private static function log_delivery_activity( $order_id, $accepted_ids, $rejected_lines, $has_accepted ) {
		if ( $has_accepted ) {
			Neuroon_Conversion_Logger::activity(
				'conversion_tracked',
				/* translators: 1: WooCommerce order ID, 2: attributed products phrase */
				sprintf( esc_html__( 'Conversion tracked for order #%1$d (%2$s)', 'neuroon-search' ), $order_id, /* translators: %d: number of attributed products */ sprintf( _n( '%d attributed product', '%d attributed products', count( $accepted_ids ), 'neuroon-search' ), count( $accepted_ids ) ) ),
				array( 'order_id' => $order_id, 'count' => count( $accepted_ids ) ),
				'success'
			);
		} else {
			Neuroon_Conversion_Logger::activity(
				'conversion_rejected',
				/* translators: 1: WooCommerce order ID, 2: number of rejected lines */
				sprintf( esc_html__( 'Conversion rejected for order #%1$d (%2$d lines)', 'neuroon-search' ), $order_id, count( $rejected_lines ) ),
				array( 'order_id' => $order_id, 'reasons' => self::count_by_reason( $rejected_lines ) ),
				'warning'
			);
		}
	}

	public static function counts_as_attributed( $order ): bool {
		return '0' !== (string) $order->get_meta( '_neuroon_conversion_attributed' );
	}

	private static function rejection_bucket( $reason ) {
		$known = array( 'productNotFound', 'searchlogNotFound', 'searchlogidInvalid', 'search_log_productNotFound', 'unreported' );
		return in_array( $reason, $known, true ) ? $reason : 'other';
	}

	private static function count_by_reason( array $lines ) {
		$counts = array();
		foreach ( $lines as $line ) {
			$reason            = $line['reason'];
			$counts[ $reason ] = isset( $counts[ $reason ] ) ? $counts[ $reason ] + 1 : 1;
		}
		return $counts;
	}

	public static function claim_lock( $order_id ) {
		$lock_option = 'neuroon_tracking_lock_' . $order_id;

		if ( add_option( $lock_option, time(), '', false ) ) {
			return true;
		}

		$claimed_at = (int) get_option( $lock_option, 0 );
		if ( $claimed_at && ( time() - $claimed_at ) > MINUTE_IN_SECONDS ) {
			update_option( $lock_option, time(), false );
			return true;
		}

		return false;
	}

	public static function release_lock( $order_id ) {
		delete_option( 'neuroon_tracking_lock_' . $order_id );
	}

	public static function sweep_stale_locks() {
		global $wpdb;
		if ( empty( $wpdb->options ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded hourly sweep of orphaned per-order lock rows; no options-API equivalent for LIKE deletes
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( 'neuroon_tracking_lock_' ) . '%',
				time() - HOUR_IN_SECONDS
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}
