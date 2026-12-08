<?php
/**
 * Images chosen in the Media Library, handed to the TagDuck page.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * The bulk action cannot carry thousands of IDs in a URL, so they wait in a
 * short-lived transient that belongs to one user; the URL carries a random token.
 */
final class StartSelection {

	public const TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Stores the IDs and returns the token.
	 *
	 * @param int   $user_id User.
	 * @param int[] $ids     Attachment IDs.
	 * @return string
	 */
	public static function store( int $user_id, array $ids ): string {
		$token = strtolower( str_replace( '-', '', wp_generate_uuid4() ) );
		set_transient( self::key( $user_id, $token ), array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ), self::TTL );

		return $token;
	}

	/**
	 * IDs for a token; null when it is unknown, expired or belongs to someone else.
	 *
	 * @param int    $user_id User.
	 * @param string $token   Token.
	 * @return list<int>|null
	 */
	public static function load( int $user_id, string $token ): ?array {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$ids = get_transient( self::key( $user_id, $token ) );

		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : null;
	}

	/**
	 * Transient name (user-bound, so another user's token finds nothing).
	 *
	 * @param int    $user_id User.
	 * @param string $token   Token.
	 * @return string
	 */
	private static function key( int $user_id, string $token ): string {
		return 'tagduck_start_' . $user_id . '_' . $token;
	}
}
