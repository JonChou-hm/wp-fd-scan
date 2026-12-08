<?php
/**
 * Markdown → HTML for article bodies (receiver spec: Conductor sends Markdown).
 *
 * A body that is already HTML (Frontpagely's own publisher, Conductor's
 * body_html sites) passes through untouched. A Markdown body is rendered:
 * headings, paragraphs, bold/italic, inline code, links, images, lists,
 * blockquotes, fenced code, rules and pipe tables. Raw HTML inside Markdown is
 * escaped, never trusted. The caller still runs wp_kses_post on the result.
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Markdown {

	/**
	 * Render $body when it is Markdown; return it unchanged when it is HTML.
	 *
	 * @param string $body
	 * @return string
	 */
	public static function maybe_render( $body ) {
		$body = (string) $body;
		if ( '' === trim( $body ) || self::is_html( $body ) ) {
			return $body;
		}
		return self::to_html( $body );
	}

	/**
	 * Whether the body is already HTML (any block-level or common inline tag).
	 *
	 * @param string $body
	 * @return bool
	 */
	public static function is_html( $body ) {
		return 1 === preg_match( '/<(p|h[1-6]|ul|ol|li|div|table|thead|tbody|tr|blockquote|figure|img|a|strong|em|b|i|br|hr|section|article|pre|code|span)(\s[^>]*)?\/?>|<!-- wp:/i', (string) $body );
	}

	/**
	 * @param string $md
	 * @return string HTML
	 */
	public static function to_html( $md ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $md );
		$out   = array();
		$n     = count( $lines );
		$i     = 0;

		while ( $i < $n ) {
			$line = $lines[ $i ];

			if ( '' === trim( $line ) ) {
				++$i;
				continue;
			}

			// Fenced code.
			if ( preg_match( '/^\s*(```|~~~)/', $line, $m ) ) {
				$fence = $m[1];
				$code  = array();
				++$i;
				while ( $i < $n && ! preg_match( '/^\s*' . preg_quote( $fence, '/' ) . '\s*$/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					++$i;
				}
				++$i; // closing fence.
				$out[] = '<pre><code>' . self::esc( implode( "\n", $code ) ) . '</code></pre>';
				continue;
			}

			// ATX heading.
			if ( preg_match( '/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m ) ) {
				$level = strlen( $m[1] );
				$out[] = '<h' . $level . '>' . self::inline( $m[2] ) . '</h' . $level . '>';
				++$i;
				continue;
			}

			// Horizontal rule.
			if ( preg_match( '/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line ) ) {
				$out[] = '<hr />';
				++$i;
				continue;
			}

			// Blockquote.
			if ( preg_match( '/^\s{0,3}>/', $line ) ) {
				$quote = array();
				while ( $i < $n && preg_match( '/^\s{0,3}>\s?(.*)$/', $lines[ $i ], $m ) ) {
					$quote[] = $m[1];
					++$i;
				}
				$out[] = '<blockquote>' . self::to_html( implode( "\n", $quote ) ) . '</blockquote>';
				continue;
			}

			// Pipe table: header row + separator row.
			if ( false !== strpos( $line, '|' ) && $i + 1 < $n && preg_match( '/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $lines[ $i + 1 ] ) ) {
				$head = self::cells( $line );
				$i   += 2;
				$rows = array();
				while ( $i < $n && '' !== trim( $lines[ $i ] ) && false !== strpos( $lines[ $i ], '|' ) ) {
					$rows[] = self::cells( $lines[ $i ] );
					++$i;
				}
				$html = '<table><thead><tr>';
				foreach ( $head as $c ) {
					$html .= '<th>' . self::inline( $c ) . '</th>';
				}
				$html .= '</tr></thead><tbody>';
				foreach ( $rows as $r ) {
					$html .= '<tr>';
					foreach ( $r as $c ) {
						$html .= '<td>' . self::inline( $c ) . '</td>';
					}
					$html .= '</tr>';
				}
				$out[] = $html . '</tbody></table>';
				continue;
			}

			// Lists (one level; indented continuation lines join the item).
			if ( preg_match( '/^\s{0,3}([-*+]|\d+[.)])\s+/', $line, $m ) ) {
				$ordered = ctype_digit( substr( $m[1], 0, 1 ) );
				$items   = array();
				while ( $i < $n ) {
					$cur = $lines[ $i ];
					if ( preg_match( $ordered ? '/^\s{0,3}\d+[.)]\s+(.*)$/' : '/^\s{0,3}[-*+]\s+(.*)$/', $cur, $mm ) ) {
						$items[] = $mm[1];
					} elseif ( '' !== trim( $cur ) && preg_match( '/^\s{2,}\S/', $cur ) && $items ) {
						$items[ count( $items ) - 1 ] .= ' ' . trim( $cur );
					} else {
						break;
					}
					++$i;
				}
				$tag  = $ordered ? 'ol' : 'ul';
				$html = '<' . $tag . '>';
				foreach ( $items as $it ) {
					$html .= '<li>' . self::inline( $it ) . '</li>';
				}
				$out[] = $html . '</' . $tag . '>';
				continue;
			}

			// Paragraph: until a blank line or another block starts.
			$para = array();
			while ( $i < $n && '' !== trim( $lines[ $i ] ) && ! self::starts_block( $lines, $i ) ) {
				$para[] = trim( $lines[ $i ] );
				++$i;
			}
			if ( ! $para ) { // defensive: a line no rule consumed.
				$para[] = trim( $lines[ $i ] );
				++$i;
			}
			$out[] = '<p>' . self::inline( implode( "\n", $para ) ) . '</p>';
		}

		return implode( "\n", $out );
	}

	/**
	 * @param array<int,string> $lines
	 * @param int               $i
	 * @return bool
	 */
	private static function starts_block( array $lines, $i ) {
		$l = $lines[ $i ];
		if ( preg_match( '/^\s{0,3}(#{1,6}\s|>|```|~~~|[-*+]\s+|\d+[.)]\s+)/', $l ) ) {
			return true;
		}
		if ( preg_match( '/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $l ) ) {
			return true;
		}
		return false !== strpos( $l, '|' ) && isset( $lines[ $i + 1 ] )
			&& 1 === preg_match( '/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $lines[ $i + 1 ] );
	}

	/**
	 * @param string $row
	 * @return array<int,string>
	 */
	private static function cells( $row ) {
		$row = trim( $row );
		$row = preg_replace( '/^\|/', '', $row );
		$row = preg_replace( '/\|$/', '', $row );
		return array_map( 'trim', explode( '|', $row ) );
	}

	/**
	 * Inline spans on escaped text.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function inline( $text ) {
		$codes = array();
		$text  = preg_replace_callback(
			'/`([^`]+)`/',
			static function ( $m ) use ( &$codes ) {
				$codes[] = '<code>' . self::esc( $m[1] ) . '</code>';
				return "\x01" . ( count( $codes ) - 1 ) . "\x01";
			},
			(string) $text
		);

		$text = self::esc( $text );

		// Images, then links.
		$text = preg_replace_callback(
			'/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;[^&]*&quot;)?\)/',
			static function ( $m ) {
				$url = self::safe_url( $m[2] );
				return '' === $url ? $m[1] : '<img src="' . $url . '" alt="' . $m[1] . '" />';
			},
			$text
		);
		$text = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;[^&]*&quot;)?\)/',
			static function ( $m ) {
				$url = self::safe_url( $m[2] );
				return '' === $url ? $m[1] : '<a href="' . $url . '">' . $m[1] . '</a>';
			},
			$text
		);

		$text = preg_replace( '/(\*\*|__)(?=\S)(.+?)(?<=\S)\1/s', '<strong>$2</strong>', $text );
		$text = preg_replace( '/(?<![\*\w])\*(?=\S)(.+?)(?<=\S)\*(?!\*)/s', '<em>$1</em>', $text );
		$text = preg_replace( '/(?<![_\w])_(?=\S)(.+?)(?<=\S)_(?![_\w])/s', '<em>$1</em>', $text );
		$text = preg_replace( '/ {2,}\n/', "<br />\n", $text );

		return preg_replace_callback(
			"/\x01(\d+)\x01/",
			static function ( $m ) use ( $codes ) {
				return $codes[ (int) $m[1] ];
			},
			$text
		);
	}

	/**
	 * Only http(s), mailto, root-relative and fragment links survive.
	 *
	 * @param string $url Already HTML-escaped.
	 * @return string
	 */
	private static function safe_url( $url ) {
		$raw = html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '#^(https?:|mailto:|/|\#)#i', $raw ) ) {
			return self::esc( $raw );
		}
		return '';
	}

	/**
	 * @param string $s
	 * @return string
	 */
	private static function esc( $s ) {
		return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false );
	}
}
