<?php
/**
 * Email placeholder substitution, shared by Free and Pro.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replaces `{tag}` placeholders in a subject/body template with real
 * values. The substitution mechanism itself is the same regardless of
 * Free or Pro -- what differs is how many values end up in the array
 * passed to it. Free only ever supplies the handful of placeholders a
 * given email structurally needs to function (e.g. the password reset
 * link); Pro adds further convenience placeholders via the
 * `aiou_email_placeholders` filter (see `Emails\Email::compose()`).
 */
final class Placeholders {

	/**
	 * Substitute `{tag}` placeholders in a string.
	 *
	 * @param string               $text   Template text.
	 * @param array<string,string> $values Tag (without braces) => replacement value.
	 * @return string
	 */
	public static function apply( string $text, array $values ): string {

		$replacements = array();

		foreach ( $values as $tag => $value ) {
			$replacements[ '{' . $tag . '}' ] = (string) $value;
		}

		return strtr( $text, $replacements );
	}
}
