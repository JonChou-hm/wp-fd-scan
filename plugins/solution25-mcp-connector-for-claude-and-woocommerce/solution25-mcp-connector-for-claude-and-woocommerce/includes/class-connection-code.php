<?php
/**
 * The one-time code the gateway's sign-in page shows.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Connection code such as S25-7KQM-2XWP.
 *
 * Mirrors src/pairing/connection-code.ts in the gateway: the prefix S25, two
 * groups of four characters, and an alphabet without 0, 1, I, L, O and U.
 */
final class Connection_Code {

	/**
	 * A normalised connection code.
	 */
	private const PATTERN = '/^S25-[2-9A-HJKMNP-TV-Z]{4}-[2-9A-HJKMNP-TV-Z]{4}$/';

	/**
	 * Groups of the code once spaces and dashes are removed.
	 */
	private const GROUPS = '/^S25([A-Z0-9]{4})([A-Z0-9]{4})$/';

	/**
	 * Brings a typed code into the form the gateway expects.
	 *
	 * Spaces and dashes are optional for the merchant, so "s25 7kqm 2xwp" and
	 * "S257KQM2XWP" both become "S25-7KQM-2XWP".
	 *
	 * @param string $code Code as typed or pasted.
	 */
	public static function normalize( string $code ): string {
		$characters = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $code ) );

		if ( 1 !== preg_match( self::GROUPS, $characters, $groups ) ) {
			return $characters;
		}

		return 'S25-' . $groups[1] . '-' . $groups[2];
	}

	/**
	 * Whether a normalised code has the right form.
	 *
	 * @param string $code Normalised code.
	 */
	public static function is_valid( string $code ): bool {
		return 1 === preg_match( self::PATTERN, $code );
	}
}
