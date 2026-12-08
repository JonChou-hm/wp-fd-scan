<?php
namespace Academy\Customizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sanitize {

	public static function number_dimension( $value ) {
		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'invalid_value', __( 'Expected array.', 'academy' ) );
		}
		$value['desktop'] = intval( sanitize_text_field( $value['desktop'] ) );
		$value['tablet']  = intval( sanitize_text_field( $value['tablet'] ) );
		$value['mobile']  = intval( sanitize_text_field( $value['mobile'] ) );
		return $value;
	}
	public static function sortable( $value ) {
		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'invalid_value', __( 'Expected array.', 'academy' ) );
		}
		return [
			'items' => \Academy\Helper::sanitize_text_or_array_field( $value['items'] ),
		];
	}
	/**
	 * A CSS length unit from a fixed allowlist (default px).
	 *
	 * @param mixed $unit Submitted or stored unit.
	 * @return string
	 */
	public static function css_unit( $unit ) {
		$unit = is_string( $unit ) ? strtolower( trim( $unit ) ) : '';
		return in_array( $unit, array( 'px', 'em', 'rem', '%', 'vh', 'vw' ), true ) ? $unit : 'px';
	}

	public static function dimensions( $value ) {
		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'invalid_value', __( 'Expected array.', 'academy' ) );
		}
		$value['desktop']   = \Academy\Helper::sanitize_text_or_array_field( $value['desktop'] );
		$value['tablet']    = \Academy\Helper::sanitize_text_or_array_field( $value['tablet'] );
		$value['mobile']    = \Academy\Helper::sanitize_text_or_array_field( $value['mobile'] );
		$value['unit']      = self::css_unit( $value['unit'] ?? 'px' );
		$value['isLinked']  = boolval( sanitize_text_field( $value['isLinked'] ) );
		return $value;
	}
}
