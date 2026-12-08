<?php
/**
 * Divi Builder serializer.
 *
 * Wraps article HTML in a single Divi text module inside one section/row/column
 * so the Divi Builder Backend Editor renders it. Pairs with _et_pb_use_builder
 * post meta set in the publisher.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Serializer_Divi {
	public static function serialize( string $html ): string {
		$inner = trim( $html );
		return '[et_pb_section fb_built="1" admin_label="section" _builder_version="4.0"]'
			. '[et_pb_row admin_label="row" _builder_version="4.0"]'
			. '[et_pb_column type="4_4" _builder_version="4.0"]'
			. '[et_pb_text _builder_version="4.0"]'
			. $inner
			. '[/et_pb_text]'
			. '[/et_pb_column]'
			. '[/et_pb_row]'
			. '[/et_pb_section]';
	}
}
