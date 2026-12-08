<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Retry_Queue {

	public static function handle_retry( $order_id, $conversions, $attempt ) {
		Neuroon_Conversion_Logger::debug( 'Retry attempt', array( 'order_id' => $order_id, 'attempt' => $attempt ) );
		$order_id = absint( $order_id );
		$order    = self::load_retry_order( $order_id, $attempt );
		if ( ! $order ) {
			return;
		}

		$outcome = Neuroon_Conversion_Api_Client::send( $order, $conversions );

		if ( null !== $outcome ) {
			Neuroon_Conversion_Order_State::record_delivery( $order, $conversions, $outcome, 'retry' );
			Neuroon_Conversion_Logger::log( 'Retry succeeded', array( 'order_id' => $order_id, 'attempt' => $attempt ) );
			return;
		}

		self::reschedule_failed_retry( $order_id, $conversions, $attempt );
	}

	private static function load_retry_order( $order_id, $attempt ) {
		if ( ! $order_id || Neuroon_Conversion_Order_State::is_tracked( $order_id ) ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			Neuroon_Conversion_Logger::log( 'Order not found on retry', array( 'order_id' => $order_id, 'attempt' => $attempt ), 'warning' );
			return null;
		}

		return self::eligible_retry_order( $order, $order_id );
	}

	private static function eligible_retry_order( $order, $order_id ) {
		if ( ! Neuroon_Conversion_Builder::is_order_countable( $order ) ) {
			Neuroon_Conversion_Logger::log( 'Order no longer countable on retry, dropping', array( 'order_id' => $order_id, 'status' => $order->get_status() ), 'warning' );
			return null;
		}

		return false === Neuroon_Conversion_Consent::allows_for_order( $order_id ) ? null : $order;
	}

	private static function reschedule_failed_retry( $order_id, $conversions, $attempt ) {
		$is_rate_limited = Neuroon_Rate_Limit_Handler::is_rate_limited( 'conversion-tracking' );
		$next            = $is_rate_limited ? $attempt : $attempt + 1;

		static $total_retries_key = 'neuroon_total_retries_';
		$total = absint( get_transient( $total_retries_key . $order_id ) ) + 1;
		set_transient( $total_retries_key . $order_id, $total, DAY_IN_SECONDS );

		if ( $total > Neuroon_Conversion_Tracking::MAX_RATE_LIMITED_RETRIES ) {
			Neuroon_Conversion_Logger::log( 'Giving up (too many retries)', array( 'order_id' => $order_id, 'total_retries' => $total ), 'error' );
			self::record_failure( $order_id, $conversions, 'Exceeded max total retries (' . Neuroon_Conversion_Tracking::MAX_RATE_LIMITED_RETRIES . ')' );
			return;
		}

		if ( $next <= Neuroon_Conversion_Tracking::MAX_ATTEMPTS ) {
			self::schedule( $order_id, $conversions, $next );
		} else {
			Neuroon_Conversion_Logger::log( 'Giving up', array( 'order_id' => $order_id, 'attempts' => Neuroon_Conversion_Tracking::MAX_ATTEMPTS ), 'error' );
			self::record_failure( $order_id, $conversions, 'Exhausted all retry attempts' );
		}
	}

	public static function replay_failed() {
		Neuroon_Conversion_Signal_Store::prune_stale_click_meta();
		Neuroon_Conversion_Order_State::sweep_stale_locks();

		$failures = get_option( Neuroon_Conversion_Tracking::OPTION_FAILED, array() );
		if ( empty( $failures ) || ! is_array( $failures ) ) {
			return;
		}

		if ( Neuroon_Rate_Limit_Handler::is_rate_limited( 'conversion-tracking' ) ) {
			return;
		}

		$remaining = $failures;
		$processed = 0;

		foreach ( $failures as $order_id => $entry ) {
			if ( $processed >= Neuroon_Conversion_Tracking::REPLAY_MAX_PER_RUN ) {
				break;
			}

			$order_id    = absint( $order_id );
			$conversions = self::failure_conversions( $entry );
			if ( ! $order_id || Neuroon_Conversion_Order_State::is_tracked( $order_id ) || empty( $conversions ) ) {
				unset( $remaining[ $order_id ] );
				continue;
			}

			$order = self::find_replayable_order( $order_id );
			if ( null === $order ) {
				continue;
			}

			$processed++;

			$outcome = Neuroon_Conversion_Api_Client::send( $order, $conversions );

			if ( null !== $outcome ) {
				Neuroon_Conversion_Order_State::record_delivery( $order, $conversions, $outcome, 'replay' );
				unset( $remaining[ $order_id ] );
				Neuroon_Conversion_Logger::log( 'Replayed failed conversion', array( 'order_id' => $order_id ) );
			}
		}

		if ( $remaining !== $failures ) {
			update_option( Neuroon_Conversion_Tracking::OPTION_FAILED, $remaining, false );
		}
	}

	private static function find_replayable_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Neuroon_Conversion_Builder::is_order_countable( $order ) || false === Neuroon_Conversion_Consent::allows_for_order( $order_id ) ) {
			return null;
		}
		return $order;
	}

	private static function failure_conversions( $entry ) {
		return isset( $entry['conversions'] ) ? $entry['conversions'] : array();
	}

	public static function schedule( $order_id, $conversions, $attempt ) {
		$delays = Neuroon_Conversion_Tracking::RETRY_DELAYS;
		$delay  = $delays[ min( $attempt, Neuroon_Conversion_Tracking::MAX_ATTEMPTS ) - 1 ];

		wp_schedule_single_event(
			time() + $delay,
			Neuroon_Conversion_Tracking::RETRY_HOOK,
			array( $order_id, $conversions, $attempt )
		);

		Neuroon_Conversion_Logger::log( 'Retry scheduled', array( 'order_id' => $order_id, 'attempt' => $attempt, 'delay' => $delay ), 'warning' );
	}

	public static function record_failure( $order_id, $conversions, $reason ) {
		Neuroon_Conversion_Logger::activity(
			'conversion_failed',
			/* translators: 1: WooCommerce order ID, 2: failure reason */
			sprintf( esc_html__( 'Sales tracking failed for order #%1$d: %2$s', 'neuroon-search' ), $order_id, $reason ),
			array( 'order_id' => $order_id, 'reason' => $reason ),
			'error'
		);

		$failures = get_option( Neuroon_Conversion_Tracking::OPTION_FAILED, array() );

		$failures[ $order_id ] = array(
			'reason'      => $reason,
			'failed_at'   => time(),
			'conversions' => $conversions,
		);

		$cutoff   = time() - ( Neuroon_Conversion_Tracking::FAILED_MAX_DAYS * DAY_IN_SECONDS );
		$failures = array_filter(
			$failures,
			function ( $entry ) use ( $cutoff ) {
				return $entry['failed_at'] > $cutoff;
			}
		);

		update_option( Neuroon_Conversion_Tracking::OPTION_FAILED, $failures, false );
	}
}
