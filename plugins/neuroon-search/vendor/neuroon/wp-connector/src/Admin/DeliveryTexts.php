<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Tracker\Decision;
use Neuroon\Connector\Transport\Outcome;

defined( 'ABSPATH' ) || exit;

final class DeliveryTexts {
	public static function state( string $state ): string {
		switch ( $state ) {
			case Fact::FAILED:
				return __( 'Failed', 'neuroon-connector' );
			case Fact::HELD:
				return __( 'Held', 'neuroon-connector' );
			case Fact::SENT:
				return __( 'Sent', 'neuroon-connector' );
			case Fact::QUEUED:
				return __( 'Queued', 'neuroon-connector' );
			default:
				return $state;
		}
	}

	public static function reconciliation( string $outcome ): string {
		switch ( $outcome ) {
			case 'sent':
				return __( 'sent', 'neuroon-connector' );
			case 'retry':
				return __( 'waiting to be sent again', 'neuroon-connector' );
			case 'failed':
				return __( 'failed', 'neuroon-connector' );
			case 'skipped':
				return __( 'not sent', 'neuroon-connector' );
			case 'stopped':
				return __( 'stopped', 'neuroon-connector' );
			default:
				return $outcome;
		}
	}

	public static function delivery_outcome( string $kind ): string {
		switch ( $kind ) {
			case Outcome::SENT:
				return __( 'sent to Neuroon', 'neuroon-connector' );
			case Outcome::RETRY:
				return __( 'waiting to be sent again', 'neuroon-connector' );
			case Outcome::FAILED:
				return __( 'Neuroon did not accept it', 'neuroon-connector' );
			case Outcome::STOP_CHANNEL:
				return __( 'Neuroon refused the requests, so nothing is sent', 'neuroon-connector' );
			case Outcome::HOLD_CAPABILITY:
				return __( 'held until the plan includes this fact', 'neuroon-connector' );
			case Outcome::HOLD_CONSENT:
				return __( 'held until the store-data switch is accepted again', 'neuroon-connector' );
			case Outcome::HOLD_UNKNOWN:
				return __( 'held: Neuroon answered with a code this connector does not know', 'neuroon-connector' );
			default:
				return $kind;
		}
	}

	public static function reconciliation_reason( string $reason, string $min_version = '' ): string {
		switch ( $reason ) {
			case Decision::CHANNEL_STOPPED:
				return __( 'Neuroon refused the requests, so nothing is sent. Nothing is lost: see the notice above.', 'neuroon-connector' );
			case Decision::NOT_CONNECTED:
			case Decision::SWITCH_OFF:
			case Decision::SHOP_CHANGED:
			case Decision::MIN_VERSION:
			case Decision::CAPABILITY_DENIED:
			case Decision::NOT_DECLARED:
				return self::decision( $reason, $min_version );
			default:
				return self::reason( $reason );
		}
	}

	public static function decision( string $reason, string $min_version ): string {
		switch ( $reason ) {
			case Decision::NOT_CONNECTED:
				return self::not_connected();
			case Decision::SWITCH_OFF:
				return self::switch_off();
			case Decision::SHOP_CHANGED:
				return __( 'The acceptance was given for another store: accept again.', 'neuroon-connector' );
			case Decision::MIN_VERSION:
				return sprintf(
					/* translators: %s: minimum connector version */
					__( 'This connector is older than the minimum Neuroon requires (%s): nothing new is queued. Update the Neuroon plugins.', 'neuroon-connector' ),
					$min_version
				);
			case Decision::CAPABILITY_DENIED:
				return __( 'Your Neuroon plan does not include this fact.', 'neuroon-connector' );
			default:
				return __( 'This fact needs the Neuroon plugin that declares it, and it is not active.', 'neuroon-connector' );
		}
	}

	public static function switch_off(): string {
		return __( 'The store-data switch is off: nothing is sent.', 'neuroon-connector' );
	}

	public static function not_connected(): string {
		return __( 'This store is not connected to Neuroon.', 'neuroon-connector' );
	}

	public static function fact( string $type ): string {
		switch ( $type ) {
			case 'order.placed':
				return __( 'Order placed', 'neuroon-connector' );
			case 'commerce.order.paid':
				return __( 'Order paid', 'neuroon-connector' );
			case 'commerce.order.refunded':
				return __( 'Order refunded', 'neuroon-connector' );
			case 'commerce.shopper.identified':
				return __( 'Shopper identified', 'neuroon-connector' );
			case 'commerce.cart.updated':
				return __( 'Cart updated', 'neuroon-connector' );
			default:
				return __( 'Store event', 'neuroon-connector' );
		}
	}

	public static function reason( string $reason ): string {
		foreach ( self::failures() as $prefix => $sentence ) {
			if ( 0 === strpos( $reason, $prefix ) ) {
				return $sentence;
			}
		}
		return __( 'Neuroon did not accept this fact', 'neuroon-connector' );
	}

	private static function failures(): array {
		return array(
			'source_missing'       => __( 'The order or record this fact came from no longer exists', 'neuroon-connector' ),
			'schema:'              => __( 'Neuroon would refuse this fact because a field does not meet its contract', 'neuroon-connector' ),
			'refund:'              => __( 'The refund could not be read: its amount, currency or date is not valid', 'neuroon-connector' ),
			'currency:'            => __( 'The currency is not a three-letter ISO code', 'neuroon-connector' ),
			'held_expired:'        => __( 'It was held for more than 30 days and was given up', 'neuroon-connector' ),
			'capability_bounced:'  => __( 'Neuroon kept answering that your plan does not include this fact', 'neuroon-connector' ),
			'retries_exhausted:'   => __( 'Neuroon did not answer after every retry', 'neuroon-connector' ),
			'consent|switch_off'   => __( 'Waiting: the store-data switch is off', 'neuroon-connector' ),
			'consent|'             => __( 'Waiting for the store-data switch to be accepted again', 'neuroon-connector' ),
			'capability|'          => __( 'Waiting until your Neuroon plan includes this fact', 'neuroon-connector' ),
			'unknown|'             => __( 'Waiting: Neuroon answered with a code this connector does not know', 'neuroon-connector' ),
		);
	}
}
