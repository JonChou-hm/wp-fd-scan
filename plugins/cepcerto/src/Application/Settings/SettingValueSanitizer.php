<?php
/** Pure normalization helpers for administrative settings. */

namespace CepCerto\Application\Settings;

final class SettingValueSanitizer {
	public function decimal( $value ) {
		$value = preg_replace( '/[^0-9,.-]+/', '', trim( (string) $value ) );
		if ( false !== strpos( $value, ',' ) ) {
			$value = str_replace( '.', '', $value );
			$value = str_replace( ',', '.', $value );
		}
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	public function clamp( $value, $minimum, $maximum ) {
		return min( (float) $maximum, max( (float) $minimum, $this->decimal( $value ) ) );
	}

	public function dimensions_valid( $width, $height, $length ) {
		return $this->clamp( $width, 15.2, 100 ) + $this->clamp( $height, 10.5, 100 ) + $this->clamp( $length, 20, 100 ) <= 200;
	}

	public function digits( $value ) {
		return (string) preg_replace( '/\D+/', '', (string) $value );
	}
}
