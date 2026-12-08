<?php
/**
 * WPBakery Page Builder serializer.
 *
 * Wraps article HTML in [vc_row][vc_column][vc_column_text]...[/vc_column_text]
 * [/vc_column][/vc_row] so the WPBakery Backend Editor renders it as a Text
 * Block. The accompanying _wpb_vc_js_status post meta is set in the publisher.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Serializer_WPBakery {
	public static function serialize( string $html ): string {
		return '[vc_row][vc_column][vc_column_text]' . trim( $html ) . '[/vc_column_text][/vc_column][/vc_row]';
	}
}
