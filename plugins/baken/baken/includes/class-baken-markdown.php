<?php
/**
 * Minimal HTML to Markdown converter for post content.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts rendered post HTML into compact Markdown suitable for LLMs.
 */
class BAKEN_Markdown {

	/**
	 * Convert HTML to Markdown.
	 *
	 * @param string $html HTML fragment.
	 * @return string
	 */
	public static function from_html( $html ) {
		$html = trim( (string) $html );
		if ( '' === $html ) {
			return '';
		}

		if ( ! class_exists( 'DOMDocument' ) ) {
			return self::cleanup( wp_strip_all_tags( $html ) );
		}

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><div id="baken-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$root = $doc->getElementById( 'baken-root' );
		if ( ! $root ) {
			return self::cleanup( wp_strip_all_tags( $html ) );
		}

		return self::cleanup( self::children( $root ) );
	}

	/**
	 * Render all child nodes.
	 *
	 * @param DOMNode $node Parent.
	 * @return string
	 */
	private static function children( $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$out .= self::node( $child );
		}
		return $out;
	}

	/**
	 * Render one node.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private static function node( $node ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		if ( XML_TEXT_NODE === $node->nodeType ) {
			return preg_replace( '/\s+/u', ' ', $node->nodeValue );
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}

		$tag = strtolower( $node->nodeName );
		// phpcs:enable

		switch ( $tag ) {
			case 'script':
			case 'style':
			case 'noscript':
			case 'iframe':
			case 'svg':
			case 'form':
				return '';
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$level = (int) substr( $tag, 1 );
				return "\n\n" . str_repeat( '#', $level ) . ' ' . trim( self::children( $node ) ) . "\n\n";
			case 'p':
			case 'div':
			case 'section':
			case 'article':
			case 'figure':
				return "\n\n" . trim( self::children( $node ) ) . "\n\n";
			case 'br':
				return "\n";
			case 'hr':
				return "\n\n---\n\n";
			case 'strong':
			case 'b':
				$inner = trim( self::children( $node ) );
				return '' === $inner ? '' : '**' . $inner . '** ';
			case 'em':
			case 'i':
				$inner = trim( self::children( $node ) );
				return '' === $inner ? '' : '*' . $inner . '* ';
			case 'code':
				return '`' . $node->textContent . '`'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			case 'pre':
				return "\n\n```\n" . trim( $node->textContent ) . "\n```\n\n"; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			case 'blockquote':
				$inner = trim( self::cleanup( self::children( $node ) ) );
				return "\n\n> " . str_replace( "\n", "\n> ", $inner ) . "\n\n";
			case 'a':
				$text = trim( self::children( $node ) );
				$href = $node->getAttribute( 'href' );
				if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'javascript:' ) ) {
					return $text;
				}
				if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ) {
					$href = WP_Http::make_absolute_url( $href, home_url( '/' ) );
				}
				return '' === $text ? '' : '[' . $text . '](' . $href . ')';
			case 'img':
				$alt = trim( $node->getAttribute( 'alt' ) );
				return '' === $alt ? '' : '[' . __( 'Image', 'baken' ) . ': ' . $alt . ']';
			case 'ul':
			case 'ol':
				return "\n\n" . self::list_items( $node, 'ol' === $tag ) . "\n\n";
			case 'table':
				return "\n\n" . self::table( $node ) . "\n\n";
			default:
				return self::children( $node );
		}
	}

	/**
	 * Render list items.
	 *
	 * @param DOMNode $list_node UL/OL node.
	 * @param bool    $ordered   Ordered list.
	 * @return string
	 */
	private static function list_items( $list_node, $ordered ) {
		$lines = array();
		$i     = 1;
		foreach ( $list_node->childNodes as $li ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( XML_ELEMENT_NODE !== $li->nodeType || 'li' !== strtolower( $li->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				continue;
			}
			$text = trim( self::cleanup( self::children( $li ) ) );
			if ( '' === $text ) {
				continue;
			}
			// Headings are not allowed inside list items: turn them into bold text.
			$text = preg_replace( '/^#{1,6}\s+(.+)$/mu', '**$1**', $text );
			$text = preg_replace( "/\n{2,}/", "\n", $text );
			if ( preg_match( '/^(?:[-*]|\d+\.)\s/', $text ) ) {
				// The item only wraps a nested list: indent it without an empty bullet.
				$lines[] = '  ' . str_replace( "\n", "\n  ", $text );
			} else {
				$lines[] = ( $ordered ? $i . '. ' : '- ' ) . str_replace( "\n", "\n  ", $text );
			}
			++$i;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Render a table as a Markdown table.
	 *
	 * @param DOMNode $table Table node.
	 * @return string
	 */
	private static function table( $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				if ( XML_ELEMENT_NODE === $cell->nodeType && in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					$cells[] = str_replace( array( '|', "\n" ), array( '\|', ' ' ), trim( self::cleanup( self::children( $cell ) ) ) );
				}
			}
			if ( $cells ) {
				$rows[] = $cells;
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$cols = max( array_map( 'count', $rows ) );
		$out  = array();
		foreach ( $rows as $n => $cells ) {
			$cells = array_pad( $cells, $cols, '' );
			$out[] = '| ' . implode( ' | ', $cells ) . ' |';
			if ( 0 === $n ) {
				$out[] = '|' . str_repeat( ' --- |', $cols );
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Normalise whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function cleanup( $text ) {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n[ \t](?=\S)/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		$text = preg_replace( '/(?<=\S) {2,}/', ' ', $text );
		$text = preg_replace( '/ +([.,;:!?)])/', '$1', $text );
		return trim( $text );
	}
}
