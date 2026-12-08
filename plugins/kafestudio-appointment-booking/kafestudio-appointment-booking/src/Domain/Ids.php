<?php
/**
 * Readable booking references (« R-7K3M9QX ») and secret tokens for the
 * « manage my appointment » link.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class Ids {

	/** No 0/O nor 1/I: a reference read over the phone must not be ambiguous. */
	private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

	public static function reference(): string {
		$out = 'R-';
		foreach ( str_split( random_bytes( 7 ) ) as $byte ) {
			$out .= self::ALPHABET[ ord( $byte ) % 32 ];
		}
		return $out;
	}

	/** 32 URL-safe characters (192 bits). */
	public static function token(): string {
		return rtrim( strtr( base64_encode( random_bytes( 24 ) ), '+/', '-_' ), '=' );
	}

	public static function isToken( string $t ): bool {
		return (bool) preg_match( '/^[A-Za-z0-9_-]{32}$/', $t );
	}
}
