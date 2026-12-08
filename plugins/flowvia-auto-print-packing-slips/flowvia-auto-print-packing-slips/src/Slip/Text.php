<?php
/**
 * Text helpers for packing slips.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Slip;

defined( 'ABSPATH' ) || exit;

final class Text {

	/** Plain text from WooCommerce output: no tags, entities decoded, whitespace collapsed. */
	public static function clean( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\u{00A0}", "\u{202F}", "\t" ), ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
