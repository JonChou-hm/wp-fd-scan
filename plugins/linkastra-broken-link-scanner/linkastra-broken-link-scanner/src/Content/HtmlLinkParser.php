<?php
/**
 * Extracts <a href> links from stored HTML without rendering it.
 *
 * Pure PHP (DOM + libxml): no WordPress calls, no filters, no shortcodes.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe HTML link parser (ADR-004).
 */
final class HtmlLinkParser {

	/** Content beyond this many bytes is not parsed (bounded memory on hostile posts). */
	const DEFAULT_MAX_BYTES = 2097152;

	/** Stop after this many links in one document. */
	const DEFAULT_MAX_LINKS = 2000;

	/** Characters of context on each side of the anchor text. */
	const CONTEXT_RADIUS = 60;

	/** Containers larger than this (chars) are too broad to use as context. */
	const MAX_CONTAINER_CHARS = 4000;

	/**
	 * Elements whose descendants are never real, clickable links: code samples,
	 * inert/raw-text containers (libxml's HTML4 parser builds elements inside
	 * <textarea>/<xmp>/<title>, browsers do not), and non-rendered fallbacks.
	 */
	const IGNORED_ANCESTORS = array( 'code', 'pre', 'kbd', 'samp', 'template', 'noscript', 'textarea', 'xmp', 'title', 'script', 'style', 'iframe', 'noembed', 'noframes', 'svg', 'math' );

	/** Elements used as the context container for a link. */
	const CONTEXT_CONTAINERS = array( 'p', 'li', 'td', 'th', 'dd', 'dt', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'figcaption', 'caption', 'summary', 'label', 'div', 'section', 'article' );

	/**
	 * Byte limit.
	 *
	 * @var int
	 */
	private $max_bytes;

	/**
	 * Link limit.
	 *
	 * @var int
	 */
	private $max_links;

	/**
	 * Whether the last parse() hit the byte or link limit.
	 *
	 * @var bool
	 */
	private $truncated = false;

	/**
	 * Constructor.
	 *
	 * @param int $max_bytes Max bytes of HTML to parse.
	 * @param int $max_links Max links to return.
	 */
	public function __construct( $max_bytes = self::DEFAULT_MAX_BYTES, $max_links = self::DEFAULT_MAX_LINKS ) {
		$this->max_bytes = max( 1, (int) $max_bytes );
		$this->max_links = max( 1, (int) $max_links );
	}

	/**
	 * Whether the last parse() was cut short by a limit.
	 *
	 * @return bool
	 */
	public function was_truncated() {
		return $this->truncated;
	}

	/**
	 * Parse HTML and return every <a href> in document order.
	 *
	 * Duplicates are kept here (one entry per element); de-duplication by
	 * resolved URL happens in PostLinkExtractor.
	 *
	 * @param string $html Stored HTML (Classic or block markup).
	 * @return ExtractedLink[]
	 */
	public function parse( $html ) {
		$this->truncated = false;
		$html            = (string) $html;

		if ( false === stripos( $html, '<a' ) ) {
			return array();
			// Fast path: most content checks are this cheap.
		}

		if ( strlen( $html ) > $this->max_bytes ) {
			$html            = substr( $html, 0, $this->max_bytes );
			$this->truncated = true;
		}

		$dom = $this->load( $html );

		if ( null === $dom ) {
			return array();
		}

		$xpath = new \DOMXPath( $dom );
		$nodes = $xpath->query( '//a[@href]' );
		$links = array();

		if ( false === $nodes ) {
			return array();
		}

		foreach ( $nodes as $node ) {
			if ( $this->has_ignored_ancestor( $node ) ) {
				continue;
			}

			if ( count( $links ) >= $this->max_links ) {
				$this->truncated = true;
				break;
			}

			if ( ! $node instanceof \DOMElement ) {
				continue;
			}

			$anchor  = $this->anchor_text( $node );
			$links[] = new ExtractedLink( $node->getAttribute( 'href' ), $anchor, $this->context( $node, $anchor ), ExtractedLink::SOURCE_HTML );
		}

		return $links;
	}

	/**
	 * Load HTML into a DOMDocument with network access and error output disabled.
	 *
	 * @param string $html HTML fragment.
	 * @return \DOMDocument|null
	 */
	private function load( $html ) {
		$dom      = new \DOMDocument( '1.0', 'UTF-8' );
		$previous = libxml_use_internal_errors( true );

		// The charset meta makes libxml read the fragment as UTF-8 instead of ISO-8859-1.
		$wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>';
		// PARSEHUGE lifts libxml's 256-level depth limit, beyond which it silently stops
		// parsing (dropping every later link). Input size is already capped by max_bytes.
		$ok = $dom->loadHTML( $wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_PARSEHUGE );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return $ok ? $dom : null;
	}

	/**
	 * Whether a node sits inside code/pre/template etc.
	 *
	 * @param \DOMNode $node Node.
	 * @return bool
	 */
	private function has_ignored_ancestor( \DOMNode $node ) {
		for ( $parent = $node->parentNode; $parent instanceof \DOMElement; $parent = $parent->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			if ( in_array( \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $parent->nodeName ), self::IGNORED_ANCESTORS, true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				return true;
			}
		}

		return false;
	}

	/**
	 * Visible text of a link, falling back to image alt, aria-label, then title.
	 *
	 * @param \DOMElement $node <a> element.
	 * @return string
	 */
	private function anchor_text( \DOMElement $node ) {
		$text = self::squash( $node->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.

		if ( '' !== $text ) {
			return $text;
		}

		foreach ( $node->getElementsByTagName( 'img' ) as $img ) {
			$alt = self::squash( $img->getAttribute( 'alt' ) );
			if ( '' !== $alt ) {
				return $alt;
			}
		}

		foreach ( array( 'aria-label', 'title' ) as $attribute ) {
			$value = self::squash( $node->getAttribute( $attribute ) );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Plain-text excerpt around the link, taken from its nearest block container.
	 *
	 * @param \DOMElement $node   <a> element.
	 * @param string      $anchor Anchor text.
	 * @return string
	 */
	private function context( \DOMElement $node, $anchor ) {
		$container = $node->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.

		while ( $container instanceof \DOMElement && ! in_array( \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $container->nodeName ), self::CONTEXT_CONTAINERS, true ) && 'body' !== \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $container->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			$container = $container->parentNode; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		}

		if ( ! $container instanceof \DOMElement ) {
			return $anchor;
		}

		$text = self::squash( $container->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.

		if ( self::length( $text ) > self::MAX_CONTAINER_CHARS ) {
			$text = self::squash( $node->parentNode->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		}

		return self::window( $text, $anchor, self::CONTEXT_RADIUS );
	}

	/**
	 * Cut $text to $radius characters on each side of the first occurrence of $needle.
	 *
	 * @param string $text   Text.
	 * @param string $needle Anchor text.
	 * @param int    $radius Characters on each side.
	 * @return string
	 */
	public static function window( $text, $needle, $radius ) {
		$len = self::length( $text );

		if ( $len <= 2 * $radius + self::length( $needle ) ) {
			return $text;
		}

		$pos = '' === $needle ? false : mb_strpos( $text, $needle, 0, 'UTF-8' );
		$pos = false === $pos ? 0 : $pos;

		$start  = max( 0, $pos - $radius );
		$end    = min( $len, $pos + self::length( $needle ) + $radius );
		$window = trim( mb_substr( $text, $start, $end - $start, 'UTF-8' ) );

		return ( $start > 0 ? '…' : '' ) . $window . ( $end < $len ? '…' : '' );
	}

	/**
	 * Collapse whitespace (incl. non-breaking spaces) and trim.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function squash( $text ) {
		$text = preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', (string) $text );

		return null === $text ? '' : trim( $text );
	}

	/**
	 * Multibyte length.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return (int) mb_strlen( $text, 'UTF-8' );
	}
}
