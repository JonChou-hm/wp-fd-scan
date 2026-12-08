<?php
/**
 * Prices typed in a form.
 */

namespace KafeStudio\BookingDeposit\Domain;

defined( 'ABSPATH' ) || exit;

final class Money {

	/** « 45,5 » or « 45.50 » typed in a form → 4550 cents ; null when invalid. */
	public static function parse( string $text ): ?int {
		$t = str_replace( [ ' ', "\u{00A0}", "\u{202F}", '€' ], '', trim( $text ) );
		if ( '' === $t ) {
			return 0;
		}
		$t = str_replace( ',', '.', $t );
		if ( ! preg_match( '/^\d{1,7}(\.\d{1,2})?$/', $t ) ) {
			return null;
		}
		return (int) round( (float) $t * 100 );
	}
}
