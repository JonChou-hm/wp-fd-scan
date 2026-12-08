<?php
/**
 * Allowlisted local diagnostic report policy, independent of WordPress.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

final class SupportReport {
	private const ENUMS = array(
		'hpos'        => array( 'enabled', 'disabled' ),
		'checkout'    => array( 'classic', 'blocks' ),
		'build'       => array( 'free', 'premium' ),
		'plan'        => array( 'free', 'pro', 'business' ),
		'entitlement' => array( 'free', 'active', 'trial', 'expired', 'inactive' ),
	);

	/**
	 * @param array<string, mixed> $input Untrusted environment values.
	 * @return array<string, string>
	 */
	public static function normalize( array $input ): array {
		$result = array();
		foreach ( array( 'plugin', 'wordpress', 'woocommerce', 'php', 'locale', 'hpos', 'checkout', 'build', 'plan', 'entitlement' ) as $key ) {
			$value = $input[ $key ] ?? null;
			$valid = false;
			if ( is_string( $value ) && strlen( $value ) <= 32 ) {
				if ( isset( self::ENUMS[ $key ] ) ) {
					$valid = in_array( $value, self::ENUMS[ $key ], true );
				} elseif ( 'locale' === $key ) {
					$valid = 1 === preg_match( '/\A[a-z]{2,3}(?:_[A-Z]{2}|_[0-9]{3})?(?:_[A-Za-z0-9]{1,8}){0,2}\z/', $value );
				} else {
					$valid = 1 === preg_match( '/\A[0-9]{1,3}\.[0-9]{1,3}(?:\.[0-9]{1,3})?(?:-?(?:dev|alpha|beta|RC)[0-9]{0,3})?\z/i', $value );
				}
			}
			$result[ $key ] = $valid ? $value : 'unknown';
		}
		return $result;
	}

	/**
	 * @param array<string, mixed>  $input Environment values.
	 * @param array<string, string> $labels Trusted localized field labels.
	 * @param array<string, string> $states Trusted localized enum labels.
	 */
	public static function format( array $input, array $labels, array $states ): string {
		$lines = array();
		foreach ( self::normalize( $input ) as $key => $value ) {
			$lines[] = ( $labels[ $key ] ?? $key ) . ': ' . ( $states[ $value ] ?? $value );
		}
		return implode( "\n", $lines ) . "\n";
	}
}
