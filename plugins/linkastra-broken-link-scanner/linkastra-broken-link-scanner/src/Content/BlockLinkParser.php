<?php
/**
 * Links stored only in block attributes (dynamic blocks that save no HTML).
 *
 * Static blocks (paragraph, button, list, custom HTML, …) save their <a>
 * markup in post_content and are covered by HtmlLinkParser. A few core
 * dynamic blocks keep the URL only in their comment attributes, e.g.
 * <!-- wp:navigation-link {"label":"Docs","url":"https://…"} /-->.
 *
 * Uses parse_blocks(), which only tokenises block comments — it never
 * renders blocks or runs their callbacks.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block-attribute link extractor.
 */
final class BlockLinkParser {

	/** Nesting depth beyond which inner blocks are ignored. */
	const MAX_DEPTH = 32;

	/**
	 * Block name => [ url attribute, label attribute ].
	 *
	 * @return array<string, array{0:string, 1:string}>
	 */
	public static function default_map() {
		return array(
			'core/navigation-link'    => array( 'url', 'label' ),
			'core/navigation-submenu' => array( 'url', 'label' ),
			'core/social-link'        => array( 'url', 'label' ),
		);
	}

	/**
	 * Extract links from block attributes.
	 *
	 * @param string $content post_content.
	 * @return ExtractedLink[]
	 */
	public function parse( $content ) {
		$content = (string) $content;

		if ( false === strpos( $content, '<!-- wp:' ) || ! function_exists( 'parse_blocks' ) ) {
			return array();
		}

		/**
		 * Filters which blocks carry links in their attributes.
		 *
		 * @param array<string, array{0:string, 1:string}> $map Block name => [ url attribute, label attribute ].
		 */
		$map = apply_filters( 'linkastra_bls_block_link_attributes', self::default_map() );

		if ( ! is_array( $map ) || array() === $map ) {
			return array();
		}

		$links = array();
		$this->walk( parse_blocks( $content ), $map, $links, 0 );

		return $links;
	}

	/**
	 * Depth-first walk over parsed blocks.
	 *
	 * @param array           $blocks Parsed blocks.
	 * @param array           $map    Block map.
	 * @param ExtractedLink[] $links  Output (by reference).
	 * @param int             $depth  Current depth.
	 * @return void
	 */
	private function walk( array $blocks, array $map, array &$links, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			return;
		}

		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';

			if ( isset( $map[ $name ] ) && is_array( $map[ $name ] ) ) {
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				$url   = isset( $attrs[ $map[ $name ][0] ] ) ? $attrs[ $map[ $name ][0] ] : '';
				$label = isset( $map[ $name ][1], $attrs[ $map[ $name ][1] ] ) ? $attrs[ $map[ $name ][1] ] : '';

				if ( is_string( $url ) && '' !== trim( $url ) ) {
					$label   = HtmlLinkParser::squash( wp_strip_all_tags( is_string( $label ) ? $label : '' ) );
					$links[] = new ExtractedLink( $url, $label, $label, ExtractedLink::SOURCE_BLOCK );
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->walk( $block['innerBlocks'], $map, $links, $depth + 1 );
			}
		}
	}
}
