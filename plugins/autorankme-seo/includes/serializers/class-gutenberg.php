<?php
/**
 * Gutenberg block serializer.
 *
 * Splits article HTML into top-level block-level elements (h2-h6, p, ul,
 * ol, blockquote) and wraps each in the matching wp:* block markup so the
 * Gutenberg block editor renders them as proper editable blocks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Serializer_Gutenberg {

	public static function serialize( string $html ): string {
		$blocks = array();
		$pattern = '#<(h[2-6]|p|ul|ol|blockquote)\b[^>]*>.*?</\1>#is';

		$pos = 0;
		if ( preg_match_all( $pattern, $html, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $i => $match ) {
				$chunk_html  = $match[0];
				$chunk_start = $match[1];
				$tag         = strtolower( $matches[1][ $i ][0] );

				// Stray content between blocks → paragraph
				if ( $chunk_start > $pos ) {
					$stray = trim( substr( $html, $pos, $chunk_start - $pos ) );
					if ( $stray !== '' ) {
						$blocks[] = "<!-- wp:paragraph -->\n<p>{$stray}</p>\n<!-- /wp:paragraph -->";
					}
				}

				$blocks[] = self::wrap_block( $tag, $chunk_html );
				$pos      = $chunk_start + strlen( $chunk_html );
			}
		}

		// Trailing content
		$tail = trim( substr( $html, $pos ) );
		if ( $tail !== '' ) {
			$blocks[] = "<!-- wp:paragraph -->\n<p>{$tail}</p>\n<!-- /wp:paragraph -->";
		}

		if ( empty( $blocks ) ) {
			return "<!-- wp:paragraph -->\n<p>" . trim( $html ) . "</p>\n<!-- /wp:paragraph -->";
		}

		return implode( "\n\n", $blocks );
	}

	private static function wrap_block( string $tag, string $chunk ): string {
		if ( preg_match( '/^h([2-6])$/', $tag, $m ) ) {
			$level = (int) $m[1];
			// Inject wp-block-heading class on the inner heading tag
			$chunk = preg_replace_callback(
				"#<h{$level}([^>]*)>#i",
				function ( $mm ) use ( $level ) {
					$attrs = $mm[1];
					if ( stripos( $attrs, 'class=' ) === false ) {
						return "<h{$level}{$attrs} class=\"wp-block-heading\">";
					}
					return $mm[0];
				},
				$chunk,
				1
			);
			return "<!-- wp:heading {\"level\":{$level}} -->\n{$chunk}\n<!-- /wp:heading -->";
		}

		switch ( $tag ) {
			case 'p':
				return "<!-- wp:paragraph -->\n{$chunk}\n<!-- /wp:paragraph -->";
			case 'ul':
				return "<!-- wp:list -->\n{$chunk}\n<!-- /wp:list -->";
			case 'ol':
				return "<!-- wp:list {\"ordered\":true} -->\n{$chunk}\n<!-- /wp:list -->";
			case 'blockquote':
				return "<!-- wp:quote -->\n{$chunk}\n<!-- /wp:quote -->";
		}

		return $chunk;
	}
}
