<?php
/**
 * Notice Splitter Class
 *
 * Splits a captured admin-notices buffer into its top-level chunks without
 * altering a single byte.
 *
 * @package Notice_Vault
 * @subpackage Notices
 */

namespace Notice_Vault\Notices;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice Splitter Class
 *
 * The capture layer used to parse the buffer with DOMDocument and re-serialize
 * each child. That had two costs: libxml rewrote third-party markup on the way
 * back to the dashboard (it ate `</p>` inside inline scripts, lowercased SVG
 * attributes, restructured block elements inside `<p>`), and any child with no
 * visible text was skipped outright, so inline scripts, styles, image banners
 * and the empty mount nodes JavaScript admin apps render into were deleted
 * from the page.
 *
 * This splitter walks the original string and returns byte ranges. Joining
 * the chunks reproduces the input exactly, so a chunk handed back to the
 * dashboard is the originating plugin's own bytes. It is deliberately a
 * depth tracker, not a parser: it only needs to know where one top-level
 * element ends and the next begins. Quoted attributes may contain `>`,
 * comments and bogus comments are skipped, void elements never open, raw-text
 * elements (`script`, `style`, …) run to their own closer, a block-level opener
 * closes an open `<p>`, a closer pops the stack up to its match and a stray
 * closer is ignored — the same recoveries a browser applies.
 *
 * @since 1.0.7
 */
class Notice_Splitter {

	/**
	 * Elements that never have a closing tag.
	 *
	 * @since 1.0.7
	 * @var string[]
	 */
	const VOID_ELEMENTS = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );

	/**
	 * Elements whose content is raw text up to their own closing tag.
	 *
	 * @since 1.0.7
	 * @var string[]
	 */
	const RAW_TEXT_ELEMENTS = array( 'script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes' );

	/**
	 * Block-level openers that implicitly close an open paragraph.
	 *
	 * @since 1.0.7
	 * @var string[]
	 */
	const CLOSES_PARAGRAPH = array( 'address', 'article', 'aside', 'blockquote', 'details', 'dialog', 'div', 'dl', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'hr', 'main', 'menu', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul' );

	/**
	 * Split markup into top-level chunks.
	 *
	 * Every byte of the input lands in exactly one chunk, in order, so
	 * `implode( '', split( $html ) ) === $html` always holds. Text sitting at
	 * the top level is attached to the element that follows it (a leading
	 * "Heads up:" stays with its notice); trailing text becomes a final chunk.
	 *
	 * @since 1.0.7
	 * @param string $html Captured buffer.
	 * @return string[] Chunks, possibly including whitespace-only ones.
	 */
	public static function split( $html ) {
		$html = (string) $html;
		$len  = strlen( $html );

		if ( 0 === $len ) {
			return array();
		}

		$chunks = array();
		$start  = 0;       // Where the chunk being built began.
		$stack  = array(); // Open element names, innermost last.
		$pos    = 0;

		while ( $pos < $len ) {
			$lt = strpos( $html, '<', $pos );
			if ( false === $lt ) {
				break;
			}

			$next = ( $lt + 1 < $len ) ? $html[ $lt + 1 ] : '';

			// Comment: skip to its terminator.
			if ( '<!--' === substr( $html, $lt, 4 ) ) {
				$end = strpos( $html, '-->', $lt + 4 );
				$pos = ( false === $end ) ? $len : $end + 3;
				continue;
			}

			// Bogus comment, doctype or processing instruction: skip to the next `>`.
			if ( '!' === $next || '?' === $next ) {
				$end = strpos( $html, '>', $lt );
				$pos = ( false === $end ) ? $len : $end + 1;
				continue;
			}

			// Closing tag.
			if ( '/' === $next ) {
				if ( ! preg_match( '/\G<\/([a-zA-Z][^\s\/>]*)/', $html, $m, 0, $lt ) ) {
					$pos = $lt + 1; // A stray "</" is text.
					continue;
				}

				$end = strpos( $html, '>', $lt );
				if ( false === $end ) {
					break; // Unterminated: the rest is one chunk.
				}

				$pos = $end + 1;
				self::pop_to( $stack, strtolower( $m[1] ) );

				if ( empty( $stack ) ) {
					$chunks[] = substr( $html, $start, $pos - $start );
					$start    = $pos;
				}
				continue;
			}

			// Opening tag.
			if ( ! preg_match( '/\G<([a-zA-Z][^\s\/>]*)/', $html, $m, 0, $lt ) ) {
				$pos = $lt + 1; // A bare "<" is text.
				continue;
			}

			$name = strtolower( $m[1] );
			$end  = self::find_tag_end( $html, $lt + strlen( $m[0] ), $len );
			if ( null === $end ) {
				break; // Unterminated: the rest is one chunk.
			}

			// A block-level opener implicitly closes an open paragraph.
			if ( ! empty( $stack ) && 'p' === end( $stack ) && in_array( $name, self::CLOSES_PARAGRAPH, true ) ) {
				array_pop( $stack );
				if ( empty( $stack ) ) {
					$chunks[] = substr( $html, $start, $lt - $start );
					$start    = $lt;
				}
			}

			$pos          = $end + 1;
			$self_closing = '/' === $html[ $end - 1 ];
			$foreign      = 'svg' === $name || 'math' === $name || in_array( 'svg', $stack, true ) || in_array( 'math', $stack, true );

			// Void elements, and self-closed elements inside SVG/MathML, never open.
			if ( in_array( $name, self::VOID_ELEMENTS, true ) || ( $self_closing && $foreign ) ) {
				if ( empty( $stack ) ) {
					$chunks[] = substr( $html, $start, $pos - $start );
					$start    = $pos;
				}
				continue;
			}

			// Raw-text elements run to their own closer; nothing inside is markup.
			if ( in_array( $name, self::RAW_TEXT_ELEMENTS, true ) ) {
				if ( preg_match( '/<\/' . $name . '\s*>/i', $html, $mm, PREG_OFFSET_CAPTURE, $pos ) ) {
					$pos = $mm[0][1] + strlen( $mm[0][0] );
				} else {
					$pos = $len;
				}

				if ( empty( $stack ) ) {
					$chunks[] = substr( $html, $start, $pos - $start );
					$start    = $pos;
				}
				continue;
			}

			$stack[] = $name;
		}

		if ( $start < $len ) {
			$chunks[] = substr( $html, $start );
		}

		return $chunks;
	}

	/**
	 * Find the `>` that ends a tag, honouring quoted attribute values.
	 *
	 * @since 1.0.7
	 * @param string $html Markup.
	 * @param int    $from Offset just after the tag name.
	 * @param int    $len  Length of $html.
	 * @return int|null Offset of the closing `>`, or null if unterminated.
	 */
	private static function find_tag_end( $html, $from, $len ) {
		$quote = '';

		for ( $i = $from; $i < $len; $i++ ) {
			$ch = $html[ $i ];

			if ( '' !== $quote ) {
				if ( $ch === $quote ) {
					$quote = '';
				}
				continue;
			}

			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				continue;
			}

			if ( '>' === $ch ) {
				return $i;
			}
		}

		return null;
	}

	/**
	 * Pop the open-element stack up to and including $name, if it is open.
	 *
	 * A closer with no matching opener is ignored, as a browser would.
	 *
	 * @since 1.0.7
	 * @param string[] $stack Open element names, by reference.
	 * @param string   $name  Lowercase tag name being closed.
	 * @return void
	 */
	private static function pop_to( array &$stack, $name ) {
		for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
			if ( $stack[ $i ] === $name ) {
				$stack = array_slice( $stack, 0, $i );
				return;
			}
		}
	}
}
