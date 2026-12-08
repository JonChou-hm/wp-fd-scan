<?php
/**
 * SVG sanitizer.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\SvgUploads;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP's DOM extension names its properties in camelCase.

/**
 * Cleans an SVG file down to drawing markup only, using an allowlist:
 * any element or attribute not listed here is removed. That takes out
 * scripts, event handlers (`onload` …), `<foreignObject>` (HTML inside
 * SVG), links to `javascript:` or other sites, external images, CSS
 * `@import` / `url()` to other sites, comments, and processing
 * instructions. Files declaring entities (`<!ENTITY`, the XXE / "billion
 * laughs" vector) are refused outright, and the XML parser never loads
 * anything over the network.
 */
final class Sanitizer {

	/**
	 * Allowed elements (lowercase local names).
	 */
	private const ELEMENTS = array(
		'svg',
		'g',
		'defs',
		'symbol',
		'use',
		'title',
		'desc',
		'metadata',
		'switch',
		'a',
		'view',
		'path',
		'rect',
		'circle',
		'ellipse',
		'line',
		'polyline',
		'polygon',
		'text',
		'tspan',
		'textpath',
		'lineargradient',
		'radialgradient',
		'stop',
		'pattern',
		'clippath',
		'mask',
		'marker',
		'image',
		'style',
		'filter',
		'feblend',
		'fecolormatrix',
		'fecomponenttransfer',
		'fecomposite',
		'feconvolvematrix',
		'fediffuselighting',
		'fedisplacementmap',
		'fedistantlight',
		'fedropshadow',
		'feflood',
		'fefunca',
		'fefuncb',
		'fefuncg',
		'fefuncr',
		'fegaussianblur',
		'femerge',
		'femergenode',
		'femorphology',
		'feoffset',
		'fepointlight',
		'fespecularlighting',
		'fespotlight',
		'fetile',
		'feturbulence',
	);

	/**
	 * Allowed attributes (lowercase local names). `href` / `xlink:href`
	 * and `style` are allowed but checked separately.
	 */
	private const ATTRIBUTES = array(
		// Core and structure.
		'id',
		'class',
		'lang',
		'tabindex',
		'role',
		'aria-label',
		'aria-labelledby',
		'aria-describedby',
		'aria-hidden',
		'xmlns',
		'version',
		'baseprofile',
		'viewbox',
		'preserveaspectratio',
		'x',
		'y',
		'width',
		'height',
		'transform',
		'href',
		'style',
		'space',
		'requiredfeatures',
		'requiredextensions',
		'systemlanguage',
		// Shapes and text.
		'd',
		'pathlength',
		'cx',
		'cy',
		'r',
		'rx',
		'ry',
		'x1',
		'y1',
		'x2',
		'y2',
		'points',
		'dx',
		'dy',
		'rotate',
		'textlength',
		'lengthadjust',
		'startoffset',
		'method',
		'spacing',
		'side',
		// Presentation.
		'fill',
		'fill-opacity',
		'fill-rule',
		'stroke',
		'stroke-width',
		'stroke-linecap',
		'stroke-linejoin',
		'stroke-miterlimit',
		'stroke-dasharray',
		'stroke-dashoffset',
		'stroke-opacity',
		'opacity',
		'color',
		'display',
		'visibility',
		'overflow',
		'clip',
		'clip-path',
		'clip-rule',
		'mask',
		'filter',
		'marker',
		'marker-start',
		'marker-mid',
		'marker-end',
		'paint-order',
		'vector-effect',
		'shape-rendering',
		'image-rendering',
		'color-interpolation',
		'color-interpolation-filters',
		'color-rendering',
		'mix-blend-mode',
		'isolation',
		'font-family',
		'font-size',
		'font-size-adjust',
		'font-stretch',
		'font-style',
		'font-variant',
		'font-weight',
		'letter-spacing',
		'word-spacing',
		'text-anchor',
		'text-decoration',
		'text-rendering',
		'dominant-baseline',
		'alignment-baseline',
		'baseline-shift',
		'writing-mode',
		'direction',
		'unicode-bidi',
		'stop-color',
		'stop-opacity',
		'flood-color',
		'flood-opacity',
		'lighting-color',
		// Gradients, patterns, masks, markers.
		'gradientunits',
		'gradienttransform',
		'spreadmethod',
		'fx',
		'fy',
		'fr',
		'offset',
		'patternunits',
		'patterncontentunits',
		'patterntransform',
		'clippathunits',
		'maskunits',
		'maskcontentunits',
		'markerunits',
		'markerwidth',
		'markerheight',
		'refx',
		'refy',
		'orient',
		// Filters.
		'filterunits',
		'primitiveunits',
		'in',
		'in2',
		'result',
		'mode',
		'values',
		'type',
		'tablevalues',
		'slope',
		'intercept',
		'amplitude',
		'exponent',
		'operator',
		'k1',
		'k2',
		'k3',
		'k4',
		'order',
		'kernelmatrix',
		'divisor',
		'bias',
		'targetx',
		'targety',
		'edgemode',
		'preservealpha',
		'surfacescale',
		'diffuseconstant',
		'specularconstant',
		'specularexponent',
		'kernelunitlength',
		'scale',
		'xchannelselector',
		'ychannelselector',
		'stddeviation',
		'radius',
		'basefrequency',
		'numoctaves',
		'seed',
		'stitchtiles',
		'azimuth',
		'elevation',
		'z',
		'pointsatx',
		'pointsaty',
		'pointsatz',
		'limitingconeangle',
	);

	/**
	 * Namespaces whose elements are kept (SVG itself; unprefixed).
	 */
	private const SVG_NS = 'http://www.w3.org/2000/svg';

	/**
	 * Namespaces whose attributes are kept (only `xlink:href` and
	 * `xml:space` are on the allowlist from these).
	 */
	private const ATTRIBUTE_NS = array( '', 'http://www.w3.org/1999/xlink', 'http://www.w3.org/XML/1998/namespace' );

	/**
	 * Sanitize SVG markup.
	 *
	 * @param string $svg Raw SVG.
	 * @return string|null Clean SVG, or null when it isn't a usable SVG.
	 */
	public static function sanitize( string $svg ): ?string {

		// Compressed .svgz isn't supported; a UTF-8 BOM is fine.
		if ( str_starts_with( $svg, "\x1f\x8b" ) ) {
			return null;
		}

		$svg = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $svg );

		// Entities are how XXE and "billion laughs" attacks work; real
		// drawings never need them.
		if ( '' === trim( $svg ) || preg_match( '/<!ENTITY/i', $svg ) ) {
			return null;
		}

		// A DOCTYPE without entities is harmless but useless: drop it.
		$svg = (string) preg_replace( '/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/i', '', $svg );

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$root = $dom->documentElement;

		if ( ! $loaded || ! $root instanceof DOMElement || 'svg' !== strtolower( $root->localName ) ) {
			return null;
		}

		self::clean_children( $dom );
		self::clean_element( $root );

		// Make sure the root declares the SVG namespace, so browsers
		// render it as SVG.
		if ( ! $root->hasAttribute( 'xmlns' ) && self::SVG_NS !== $root->namespaceURI ) {
			$root->setAttribute( 'xmlns', self::SVG_NS );
		}

		$clean = $dom->saveXML( $root );

		return is_string( $clean ) && '' !== $clean ? '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $clean . "\n" : null;
	}

	/**
	 * Remove comments, processing instructions, and disallowed elements
	 * below a node, recursively.
	 *
	 * @param DOMNode $node Node.
	 * @return void
	 */
	private static function clean_children( DOMNode $node ): void {

		// Iterate over a copy: removing nodes while walking a live list
		// would skip siblings.
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {

			if ( XML_COMMENT_NODE === $child->nodeType || XML_PI_NODE === $child->nodeType ) {
				$node->removeChild( $child );
				continue;
			}

			if ( ! $child instanceof DOMElement ) {
				continue;
			}

			if ( ! self::element_allowed( $child ) ) {
				$node->removeChild( $child );
				continue;
			}

			self::clean_element( $child );
		}
	}

	/**
	 * Whether an element is on the allowlist.
	 *
	 * @param DOMElement $element Element.
	 * @return bool
	 */
	private static function element_allowed( DOMElement $element ): bool {

		$ns = (string) $element->namespaceURI;

		if ( '' !== $ns && self::SVG_NS !== $ns ) {
			return false;
		}

		return in_array( strtolower( $element->localName ), self::ELEMENTS, true );
	}

	/**
	 * Clean one allowed element's attributes, then its children.
	 *
	 * @param DOMElement $element Element.
	 * @return void
	 */
	private static function clean_element( DOMElement $element ): void {

		$tag = strtolower( $element->localName );

		foreach ( iterator_to_array( $element->attributes ) as $attribute ) {

			if ( ! $attribute instanceof DOMAttr ) {
				continue;
			}

			$name  = strtolower( $attribute->localName );
			$ns    = (string) $attribute->namespaceURI;
			$value = $attribute->value;

			$keep = in_array( $ns, self::ATTRIBUTE_NS, true )
				&& in_array( $name, self::ATTRIBUTES, true )
				&& ! str_starts_with( $name, 'on' );

			if ( $keep && 'href' === $name ) {
				$keep = self::href_allowed( $tag, $value );
			}

			if ( $keep && 'style' === $name ) {
				$value            = self::clean_css( $value );
				$attribute->value = $value;
			}

			// Presentation attributes may reference other files: url(…).
			if ( $keep && 'style' !== $name && str_contains( strtolower( $value ), 'url(' ) ) {
				$keep = self::urls_local( $value );
			}

			if ( ! $keep ) {
				$element->removeAttributeNode( $attribute );
			}
		}

		// Namespace declarations other than SVG / xlink (e.g. Inkscape's)
		// can only be removed by their prefix.
		$xpath        = new \DOMXPath( $element->ownerDocument );
		$declarations = $xpath->query( 'namespace::*', $element );
		foreach ( false !== $declarations ? $declarations : array() as $declaration ) {
			$prefix = (string) $declaration->prefix;
			if ( '' !== $prefix && 'xml' !== $prefix && 'xlink' !== $prefix && ! in_array( $declaration->nodeValue, array( self::SVG_NS, 'http://www.w3.org/1999/xlink' ), true ) ) {
				$element->removeAttributeNS( (string) $declaration->nodeValue, $prefix );
			}
		}

		if ( 'style' === $tag ) {
			$element->textContent = self::clean_css( $element->textContent );
			return;
		}

		self::clean_children( $element );
	}

	/**
	 * Whether a link is safe: in-document references everywhere, web and
	 * mail links on `<a>`, and embedded raster images on `<image>`.
	 *
	 * @param string $tag   Element name.
	 * @param string $value Link.
	 * @return bool
	 */
	private static function href_allowed( string $tag, string $value ): bool {

		// Browsers ignore whitespace and control characters inside URL
		// schemes ("java\nscript:"), so compare without them.
		$value = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', $value ) );

		if ( '' === $value || str_starts_with( $value, '#' ) ) {
			return true;
		}

		if ( 'a' === $tag ) {
			return (bool) preg_match( '#^(https?:|mailto:|/)#', $value );
		}

		if ( 'image' === $tag ) {
			return (bool) preg_match( '#^data:image/(png|jpe?g|gif|webp);#', $value );
		}

		return false;
	}

	/**
	 * Whether every url(…) in a value points inside the document or at an
	 * embedded raster image.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function urls_local( string $value ): bool {

		preg_match_all( '/url\(\s*([\'"]?)(.*?)\1\s*\)/is', $value, $matches );

		foreach ( $matches[2] as $url ) {
			if ( ! self::href_allowed( 'image', (string) $url ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The UTF-8 character for a CSS escape's hex code point; empty for an
	 * invalid one (0, a surrogate, or beyond U+10FFFF).
	 *
	 * @param string $hex Hex digits, e.g. "40".
	 * @return string
	 */
	private static function code_point( string $hex ): string {
		$entity = '&#x' . $hex . ';';
		$char   = html_entity_decode( $entity, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return ( $entity === $char || "\u{FFFD}" === $char ) ? '' : $char;
	}

	/**
	 * Clean CSS (a `style` attribute or `<style>` element): no imports,
	 * no expressions or behaviors, no outside URLs.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	private static function clean_css( string $css ): string {

		// Decode CSS escapes first, so "\40import" can't hide "@import".
		$decoded = (string) preg_replace_callback(
			'/\\\\([0-9a-f]{1,6})\s?/i',
			static function ( array $m ): string {
				return self::code_point( (string) $m[1] );
			},
			$css
		);
		$decoded = str_replace( '\\', '', $decoded );

		if ( preg_match( '/@import|expression\s*\(|behavior\s*:|-moz-binding|javascript:/i', $decoded ) ) {
			return '';
		}

		return (string) preg_replace_callback(
			'/url\(\s*([\'"]?)(.*?)\1\s*\)/is',
			static function ( array $m ): string {
				return self::href_allowed( 'image', (string) $m[2] ) ? $m[0] : 'none';
			},
			$decoded
		);
	}
}
