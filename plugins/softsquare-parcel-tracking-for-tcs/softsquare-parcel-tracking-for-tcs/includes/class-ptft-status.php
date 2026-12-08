<?php
/**
 * Reading TCS status wording.
 *
 * TCS reports status as free text plus a short code, and the code is not
 * reliable on its own: "OK" is also sent when a returned parcel is handed back
 * to the shipper. The wording is trusted first.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Status
 */
final class PTFT_Status {

	/**
	 * Delivery stages shown in the progress bar, in order.
	 *
	 * @return array
	 */
	public static function stages() {
		return array(
			'booked'    => __( 'Booked', 'softsquare-parcel-tracking-for-tcs' ),
			'transit'   => __( 'In transit', 'softsquare-parcel-tracking-for-tcs' ),
			'delivery'  => __( 'Out for delivery', 'softsquare-parcel-tracking-for-tcs' ),
			'delivered' => __( 'Delivered', 'softsquare-parcel-tracking-for-tcs' ),
		);
	}

	/**
	 * Whether the text contains any of the phrases.
	 *
	 * @param string $text    Lower-case text.
	 * @param array  $phrases Phrases.
	 * @return bool
	 */
	protected static function has( $text, array $phrases ) {
		foreach ( $phrases as $phrase ) {
			if ( false !== strpos( $text, $phrase ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A failed delivery, which "delivered" must never match.
	 *
	 * @param string $text Lower-case status.
	 * @return bool
	 */
	public static function is_not_delivered( $text ) {
		return self::has( $text, array( 'undelivered', 'un-delivered', 'un delivered', 'not delivered', 'undeliverable', 'unable to deliver', 'could not be delivered', 'delivery failed', 'failed delivery', 'non delivery', 'non-delivery' ) );
	}

	/**
	 * A parcel on its way back to the sender.
	 *
	 * @param string $text Lower-case status.
	 * @param string $code Status code.
	 * @return bool
	 */
	public static function is_returned( $text, $code = '' ) {
		if ( '' !== $text ) {
			return self::has( $text, array( 'returned to sender', 'return to sender', 'returned to shipper', 'return to shipper', 'returned to tcs origin', 'returned to origin', 'return to origin', 'rto' ) );
		}

		return 'RO' === strtoupper( $code );
	}

	/**
	 * A parcel that reached the customer.
	 *
	 * @param string $text Lower-case status.
	 * @param string $code Status code.
	 * @return bool
	 */
	public static function is_delivered( $text, $code = '' ) {
		if ( '' !== $text ) {
			return ! self::is_not_delivered( $text ) && ! self::is_returned( $text ) && false !== strpos( $text, 'delivered' );
		}

		return 'OK' === strtoupper( $code );
	}

	/**
	 * A delivery that was tried and failed.
	 *
	 * @param string $text Lower-case status.
	 * @return bool
	 */
	public static function is_attempted( $text ) {
		if ( '' === $text || self::is_returned( $text ) ) {
			return false;
		}

		return self::has( $text, array( 'undelivered', 'incorrect address', 'wrong address', 'incomplete address', 'address information', 'unable to deliver', 'could not be delivered', 'delivery failed', 'failed delivery', 'refused', 'declined', 'consignee not available', 'customer not available', 'no response' ) );
	}

	/**
	 * The stage a single status line represents.
	 *
	 * @param string $status Status text.
	 * @param string $code   Status code.
	 * @return string Stage key, or `returned`.
	 */
	public static function stage_for( $status, $code = '' ) {
		$text = strtolower( trim( (string) $status ) );
		$code = strtoupper( trim( (string) $code ) );

		if ( '' !== $text ) {
			if ( self::is_delivered( $text ) ) {
				return 'delivered';
			}

			if ( false !== strpos( $text, 'return' ) ) {
				return 'returned';
			}

			if ( self::is_attempted( $text ) ) {
				return 'delivery';
			}

			if ( self::has( $text, array( 'out for delivery', 'out-for-delivery', 'dispatch', 'awaiting receiver', 'awaiting collection', 'with courier' ) ) ) {
				return 'delivery';
			}

			if ( self::has( $text, array( 'transit', 'arrived', 'facility', 'received', 'collection', 'departed', 'scheduled', 'delivery cycle', 'address information', 'attempt', 'delay', 'hold', 'en route', 'forward', 'picked', 'pickup', 'in process' ) ) ) {
				return 'transit';
			}
		}

		if ( 'OK' === $code && ! self::is_not_delivered( $text ) ) {
			return 'delivered';
		}

		if ( 'RO' === $code ) {
			return 'returned';
		}

		return 'booked';
	}

	/**
	 * How far a shipment has really got.
	 *
	 * The furthest stage in the history counts, up to "out for delivery", so a
	 * parcel back in the depot after a failed attempt is not shown as moving
	 * backwards. Delivered and returned only ever come from the latest line.
	 *
	 * @param array  $lines  Every status line, newest first.
	 * @param string $latest Latest status text.
	 * @param string $code   Latest status code.
	 * @return string
	 */
	public static function resolve( array $lines, $latest, $code = '' ) {
		$stage = self::stage_for( $latest, $code );

		if ( 'delivered' === $stage || 'returned' === $stage ) {
			return $stage;
		}

		$order   = array_keys( self::stages() );
		$best    = (int) array_search( $stage, $order, true );
		$ceiling = (int) array_search( 'delivery', $order, true );

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}

			$found = self::stage_for( isset( $line['status'] ) ? $line['status'] : '', isset( $line['code'] ) ? $line['code'] : '' );
			$index = array_search( $found, $order, true );

			if ( false !== $index && 'delivered' !== $found && $index > $best ) {
				$best = min( $index, $ceiling );
			}
		}

		/**
		 * Filter the stage shown on the tracking card.
		 *
		 * @param string $stage  Stage key.
		 * @param string $latest Latest TCS status.
		 */
		return (string) apply_filters( 'ptft_stage', $order[ $best ], $latest );
	}
}
