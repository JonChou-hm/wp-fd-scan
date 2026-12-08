<?php
/**
 * Classic Editor serializer — raw HTML, no transformation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Serializer_Classic {
	public static function serialize( string $html ): string {
		return trim( $html );
	}
}
