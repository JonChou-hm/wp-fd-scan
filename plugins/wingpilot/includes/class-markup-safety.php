<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * What in stored markup could make words run as something else — judged the
 * way a browser reads it, not the way it is spelled.
 *
 * The write guards read the spelling: `&#106;avascript:`, `java&Tab;script:`,
 * a tab inside `javascript:` and `&colon;` all reach the browser as
 * `javascript:`, and `<img/src=x/onerror=…>` uses `/` where the guard expected
 * a space. An administrator with `unfiltered_html` skips kses, so a body or an
 * Elementor layout carrying either would have been stored as written.
 *
 * Here the markup is read as the browser will: character references decoded
 * (numeric ones with or without the semicolon, every HTML5 named one), control
 * characters (which a browser drops inside a URL) removed, and inside every tag
 * `/` and quotes treated as the attribute separators they are. The backend
 * holds the same rules in `backend/src/lib/markup-safety.ts`; both are tested
 * on the same cases (`plugin/tests/markup-safety-test.php`).
 */
final class Markup_Safety {

	/** Every tag, as a browser tokenises one: `<`, a name, up to `>` or the end. */
	private const TAG = '/<\s*[\/!?]?\s*[a-z][^>]*(?:>|$)/i';

	/** Elements that run or embed something whatever their words. */
	private const DANGEROUS_ELEMENT = '/^<\s*\/?\s*(script|style|iframe|frame|frameset|object|embed|applet|link|meta|base|form|input|button|textarea|select|svg|math|template)(?=[\s\/>]|$)/i';

	/** An event-handler attribute, after any separator — whitespace, `/`, a quote. */
	private const HANDLER = '/[\s\/"\'`](on[a-z0-9_-]+)\s*=/i';

	/** A scheme that runs or renders script, at the start of an attribute value (spaces removed first). */
	private const SCHEME = '/=["\'`]?(javascript|vbscript|livescript|data:text\/html|data:image\/svg)/i';

	/** A `data:` or `file:` address in an attribute that loads or follows it. */
	private const URL_ATTRIBUTE_SCHEME = '/[\s\/"\'`](?:href|src|data-src|action|formaction|xlink:href|poster|background)\s*=\s*["\'`]?\s*(data|file)\s*:/i';

	/**
	 * `$text` with character references decoded once, as a browser does, and
	 * control characters removed.
	 */
	public static function normalise( string $text ): string {
		$numeric = preg_replace_callback(
			'/&#(?:(\d{1,8})|[xX]([0-9a-fA-F]{1,8}));?/',
			static function ( array $match ): string {
				$code = '' !== $match[1] ? (int) $match[1] : (int) hexdec( $match[2] );
				return ( $code > 0 && $code <= 0x10FFFF )
					? html_entity_decode( '&#' . $code . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' )
					: '';
			},
			$text
		);
		$decoded = html_entity_decode( (string) $numeric, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $decoded );
	}

	/**
	 * Every unsafe construct in `$markup`, one label per occurrence: an element
	 * that runs something, a PHP tag, an event handler, a scripting scheme, a
	 * `data:`/`file:` address. Labels only — never content.
	 *
	 * @return string[]
	 */
	public static function constructs( string $markup ): array {
		$text  = self::normalise( $markup );
		$found = array();
		if ( preg_match_all( self::TAG, $text, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( self::DANGEROUS_ELEMENT, $tag, $element ) ) {
					$found[] = 'element:' . strtolower( $element[1] );
				}
				if ( preg_match_all( self::HANDLER, $tag, $handlers ) ) {
					foreach ( $handlers[1] as $handler ) {
						$found[] = 'handler:' . strtolower( $handler );
					}
				}
				if ( preg_match_all( self::SCHEME, (string) preg_replace( '/\s+/', '', $tag ), $schemes ) ) {
					foreach ( $schemes[1] as $scheme ) {
						$found[] = 'scheme:' . strtolower( $scheme );
					}
				}
				if ( preg_match_all( self::URL_ATTRIBUTE_SCHEME, $tag, $addresses ) ) {
					foreach ( $addresses[1] as $address ) {
						$found[] = 'address:' . strtolower( $address );
					}
				}
			}
		}
		$php = preg_match_all( '/<\?(?:php|=)?/i', $text );
		for ( $i = 0; $i < (int) $php; $i++ ) {
			$found[] = 'php';
		}
		return $found;
	}

	/**
	 * Why a post body must not be stored, or null: a script element or PHP tag,
	 * an inline event handler, a scripting scheme or a `data:` address — the
	 * rules `assert_content_safe` has always held, read as a browser reads them.
	 *
	 * @return array{code: string, message: string}|null
	 */
	public static function content_refusal( string $content ): ?array {
		$found = self::constructs( $content );
		if ( in_array( 'element:script', $found, true ) || in_array( 'php', $found, true ) ) {
			return array( 'code' => 'wppilot_unsafe_markup', 'message' => 'Content contains executable scripts or PHP tags.' );
		}
		foreach ( $found as $label ) {
			if ( 0 === strpos( $label, 'handler:' ) ) {
				return array( 'code' => 'wppilot_unsafe_markup', 'message' => 'Content contains inline event handlers.' );
			}
		}
		foreach ( $found as $label ) {
			if ( 0 === strpos( $label, 'scheme:' ) || 'address:data' === $label ) {
				return array( 'code' => 'wppilot_unsafe_url', 'message' => 'Content contains an unsafe URL scheme.' );
			}
		}
		return null;
	}

	/**
	 * Whether `$after` holds more of any unsafe construct than `$before` did —
	 * the rule for a layout whose existing elements are kept as they are.
	 */
	public static function introduces_unsafe( string $before, string $after ): bool {
		$was = array_count_values( self::constructs( $before ) );
		foreach ( array_count_values( self::constructs( $after ) ) as $label => $count ) {
			if ( $count > ( $was[ $label ] ?? 0 ) ) {
				return true;
			}
		}
		// Counting alone lets a change keep the number of scripts and replace
		// what one says. Every unsafe fragment the new value holds must be one
		// the old value already held, byte for byte.
		$had = array_count_values( self::fragments( $before ) );
		foreach ( array_count_values( self::fragments( $after ) ) as $fragment => $count ) {
			if ( $count > ( $had[ $fragment ] ?? 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The unsafe fragments themselves: each script element with its body,
	 * each PHP block, and each tag that is a dangerous element or carries an
	 * event handler or a scripting or data address.
	 *
	 * @return array<int, string>
	 */
	public static function fragments( string $markup ): array {
		$text  = self::normalise( $markup );
		$found = array();
		if ( preg_match_all( '/<\s*script\b.*?(?:<\s*\/\s*script\s*>|$)/is', $text, $scripts ) ) {
			$found = array_merge( $found, $scripts[0] );
		}
		if ( preg_match_all( '/<\?.*?(?:\?>|$)/s', $text, $php ) ) {
			$found = array_merge( $found, $php[0] );
		}
		if ( preg_match_all( self::TAG, $text, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( self::DANGEROUS_ELEMENT, $tag )
					|| preg_match( self::HANDLER, $tag )
					|| preg_match( self::SCHEME, (string) preg_replace( '/\s+/', '', $tag ) )
					|| preg_match( self::URL_ATTRIBUTE_SCHEME, $tag ) ) {
					$found[] = $tag;
				}
			}
		}
		return array_map( 'strval', $found );
	}

	/**
	 * Why a change to stored, owner-visible markup must not be written, or null.
	 *
	 * The one rule every write that keeps markup an editor or a visitor will
	 * see is held to where the value already exists — an Elementor layout, a
	 * Beaver Builder or Bricks text, a custom field, a setting written by the
	 * Advanced Actions module (a post body, and a new draft, are held to the
	 * stricter {@see content_refusal()}): the new value may not hold more of any unsafe
	 * construct ({@see constructs()}) than the value it replaces. What was
	 * already there is the site's own and stays writable around; what is
	 * added is refused. An administrator with `unfiltered_html` skips kses, so
	 * this is the guard that holds for them too.
	 *
	 * The same rule holds for an undo: a value the change removed a script
	 * from is not written back with the script (the refusal says so, and
	 * nothing is written).
	 *
	 * @param string $before The stored value now (every string of it).
	 * @param string $after  The value that would be stored.
	 * @return array{code: string, message: string}|null
	 */
	public static function change_refusal( string $before, string $after ): ?array {
		if ( ! self::introduces_unsafe( $before, $after ) ) {
			return null;
		}
		return array(
			'code'    => 'wppilot_unsafe_markup',
			'message' => 'The new value adds a script, an event handler, an embedded frame or form, or an unsafe address that was not there before; nothing was written.',
		);
	}

	/**
	 * Every string `$value` holds, at any depth, joined — what a page may
	 * print from it. Objects are walked by their public properties (Beaver
	 * Builder's nodes are `stdClass`).
	 *
	 * @param mixed $value
	 */
	public static function strings_of( $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return '';
		}
		$strings = array();
		foreach ( $value as $item ) {
			$text = self::strings_of( $item );
			if ( '' !== $text ) {
				$strings[] = $text;
			}
		}
		return implode( "\n", $strings );
	}

	/**
	 * Every string an Elementor layout holds, joined — what Elementor may print.
	 * Null when the value is not JSON.
	 */
	public static function elementor_strings( string $json ): ?string {
		$decoded = json_decode( $json, true );
		if ( null === $decoded && 'null' !== trim( $json ) ) {
			return null;
		}
		return self::strings_of( $decoded );
	}
}
