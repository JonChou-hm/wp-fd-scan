<?php
/**
 * Places the encryption key constant into wp-config.php source.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Security;

use OddevenLeadRouting\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * The text edit, separated from the file so it can be tested without one.
 *
 * Three cases, tried in order:
 *
 * 1. A `define()` of the constant already exists -- malformed or the wrong length,
 *    since a valid one would never reach here. That line is replaced. Nothing was
 *    ever encrypted under an unusable key, so replacing it strands nothing.
 * 2. No define, but the "stop editing" marker WordPress ships is present. The line
 *    goes immediately above it, which is where WordPress tells people to put things.
 * 3. No marker, but the `wp-settings.php` require is present. The line goes above
 *    that, which is the last point at which a constant can still take effect.
 *
 * A file with none of those is not a wp-config.php this code understands, and it is
 * left alone: a guessed insertion point in the file that boots the site is a worse
 * outcome than asking a person to paste one line.
 */
final class WpConfigEditor {

	/**
	 * Matches an existing definition of the constant, however it is spaced or quoted.
	 */
	private const EXISTING = '/^[ \t]*define\s*\(\s*[\'"]' . Encryption::KEY_CONSTANT . '[\'"].*$/m';

	/**
	 * The comment WordPress ships above the wp-settings.php require.
	 */
	private const MARKER = '/^[ \t]*\/\*\s*That\'s all, stop editing!/m';

	/**
	 * The require that ends the configurable part of the file.
	 */
	private const SETTINGS = '/^[ \t]*require(?:_once)?\s*\(?\s*ABSPATH\s*\.\s*[\'"]wp-settings\.php[\'"]/m';

	/**
	 * Return the file contents with the key defined.
	 *
	 * @param string $contents Current wp-config.php source.
	 * @param string $key      Base64 key, as produced by {@see Encryption::generate_key()}.
	 * @return Result Ok with the new contents; fail with `no_anchor`, or `bad_key` when
	 *                the key is not the plain base64 a generated key always is.
	 */
	public static function with_key( string $contents, string $key ): Result {
		// A generated key is 44 characters of base64. Anything else is not something
		// this should be writing into a PHP file inside a quoted string.
		if ( 1 !== preg_match( '/^[A-Za-z0-9+\/]{43}=$/', $key ) ) {
			return Result::fail( 'bad_key', 'The key is not in the form a generated key takes.' );
		}

		$line = sprintf( "define( '%s', '%s' );", Encryption::KEY_CONSTANT, $key );
		$eol  = false !== strpos( $contents, "\r\n" ) ? "\r\n" : "\n";

		if ( 1 === preg_match( self::EXISTING, $contents ) ) {
			$updated = preg_replace( self::EXISTING, $line, $contents, 1 );

			return is_string( $updated ) ? Result::ok( $updated ) : Result::fail( 'no_anchor' );
		}

		foreach ( array( self::MARKER, self::SETTINGS ) as $anchor ) {
			if ( 1 === preg_match( $anchor, $contents, $match, PREG_OFFSET_CAPTURE ) ) {
				$offset = (int) $match[0][1];

				return Result::ok( substr( $contents, 0, $offset ) . $line . $eol . $eol . substr( $contents, $offset ) );
			}
		}

		return Result::fail( 'no_anchor', 'wp-config.php has neither the "stop editing" comment nor the wp-settings.php require, so there is no safe place to add a line.' );
	}

	/**
	 * Whether the contents define the constant with exactly this key.
	 *
	 * Used to confirm a write landed before telling anyone it did.
	 *
	 * @param string $contents wp-config.php source.
	 * @param string $key      The key that should be there.
	 * @return bool
	 */
	public static function defines( string $contents, string $key ): bool {
		$pattern = '/^[ \t]*define\s*\(\s*[\'"]' . Encryption::KEY_CONSTANT . '[\'"]\s*,\s*[\'"]' . preg_quote( $key, '/' ) . '[\'"]\s*\)\s*;/m';

		return 1 === preg_match( $pattern, $contents );
	}
}
