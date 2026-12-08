<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class Text {
	public static function clip( string $text, int $bytes ): string {
		$cut = substr( $text, 0, $bytes );
		while ( '' !== $cut && 1 !== preg_match( '//u', $cut ) ) {
			$cut = substr( $cut, 0, -1 );
		}
		return $cut;
	}
}
