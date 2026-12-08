<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Comments;

defined( 'ABSPATH' ) || exit;

/**
 * Which comments may be cleaned, and the smallest age allowed. No WordPress calls, so it is easy to test.
 *
 * Only spam and trashed comments are ever offered. Approved, pending and held comments are not in this list,
 * so no setting or argument can reach them.
 */
final class Rules {
	/** Kind => the status WordPress stores, the least days it must have waited, and the default. */
	public const KINDS = array(
		'spam'  => array(
			'status' => 'spam',
			'min'    => 7,
			'def'    => 15,
		),
		'trash' => array(
			'status' => 'trash',
			'min'    => 7,
			'def'    => 30,
		),
	);

	/** Only these comment types are touched. Plugins that keep their own records in the comments table use other types. */
	public const TYPES = array( '', 'comment', 'pingback', 'trackback', 'review' );

	public const MAX_DAYS  = 3650;
	public const PER_CLICK = 500;

	public static function confirmWord(): string {
		return 'DELETE';
	}

	/**
	 * Turns whatever was submitted or stored into safe ages.
	 *
	 * @param array<mixed> $in
	 * @return array{spam:int,trash:int}
	 */
	public static function normalize( array $in ): array {
		$out = array();
		foreach ( self::KINDS as $name => $k ) {
			$days         = isset( $in[ $name ] ) && is_numeric( $in[ $name ] ) ? (int) $in[ $name ] : $k['def'];
			$out[ $name ] = max( $k['min'], min( self::MAX_DAYS, $days ) );
		}
		return $out;
	}

	/** True only for the statuses we may clean. */
	public static function allowedStatus( string $status ): bool {
		return 'spam' === $status || 'trash' === $status;
	}

	public static function allowedType( string $type ): bool {
		return in_array( $type, self::TYPES, true );
	}
}
