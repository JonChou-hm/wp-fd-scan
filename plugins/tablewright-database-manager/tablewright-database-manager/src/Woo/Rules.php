<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Woo;

defined( 'ABSPATH' ) || exit;

/**
 * Which orders may be cleaned, and the smallest age allowed for each kind. No WordPress calls, so it is easy to test.
 *
 * Only orders nobody needs are ever offered. Completed, processing, on-hold and refunded orders are the sales record
 * and are not in this list, so no setting or argument can reach them.
 */
final class Rules {
	/** Our name => WooCommerce status, and the least number of days an order of that kind must have waited. */
	public const KINDS = array(
		'draft'     => array(
			'status' => 'checkout-draft',
			'min'    => 1,
			'def'    => 7,
		),
		'failed'    => array(
			'status' => 'failed',
			'min'    => 7,
			'def'    => 30,
		),
		'cancelled' => array(
			'status' => 'cancelled',
			'min'    => 30,
			'def'    => 90,
		),
		'pending'   => array(
			'status' => 'pending',
			'min'    => 7,
			'def'    => 30,
		),
	);

	public const TRASH_MIN_DAYS = 30;
	public const MAX_DAYS       = 3650;
	public const PER_CLICK      = 500;

	/**
	 * Turns whatever was submitted or stored into safe choices: only known kinds, ages pulled into range.
	 *
	 * @param array<mixed> $in
	 * @return array{kinds:array<string,array{on:bool,days:int}>,trash_days:int}
	 */
	public static function normalize( array $in ): array {
		$kinds = array();
		foreach ( self::KINDS as $name => $k ) {
			$row            = isset( $in['kinds'][ $name ] ) && is_array( $in['kinds'][ $name ] ) ? $in['kinds'][ $name ] : array();
			$days           = isset( $row['days'] ) && is_numeric( $row['days'] ) ? (int) $row['days'] : $k['def'];
			$kinds[ $name ] = array(
				'on'   => array_key_exists( 'on', $row ) ? (bool) $row['on'] : true,
				'days' => max( $k['min'], min( self::MAX_DAYS, $days ) ),
			);
		}
		$trash = isset( $in['trash_days'] ) && is_numeric( $in['trash_days'] ) ? (int) $in['trash_days'] : self::TRASH_MIN_DAYS;
		return array(
			'kinds'      => $kinds,
			'trash_days' => max( self::TRASH_MIN_DAYS, min( self::MAX_DAYS, $trash ) ),
		);
	}

	/** True only for the statuses we may clean. Anything else, including 'completed', is refused. */
	public static function allowedStatus( string $status ): bool {
		$status = preg_replace( '/^wc-/', '', strtolower( $status ) );
		foreach ( self::KINDS as $k ) {
			if ( $k['status'] === $status ) {
				return true;
			}
		}
		return 'trash' === $status;
	}

	/**
	 * Whether a single order is safe to move to the trash.
	 * An order is skipped when money moved (a payment date or a refund) or it belongs to a subscription.
	 *
	 * @param array{paid:bool,refunded:float,subscription:bool,status:string} $o
	 */
	public static function mayTrash( array $o ): bool {
		if ( ! self::allowedStatus( $o['status'] ) || 'trash' === preg_replace( '/^wc-/', '', $o['status'] ) ) {
			return false;
		}
		return ! $o['paid'] && $o['refunded'] <= 0.0 && ! $o['subscription'];
	}

	/**
	 * An order already in the WooCommerce trash may be deleted for good unless it belongs to a subscription.
	 *
	 * @param array{subscription:bool,status:string} $o
	 */
	public static function mayPurge( array $o ): bool {
		return 'trash' === preg_replace( '/^wc-/', '', $o['status'] ) && ! $o['subscription'];
	}

	/** The word that has to be typed before orders are deleted for good. */
	public static function confirmWord(): string {
		return 'DELETE';
	}
}
