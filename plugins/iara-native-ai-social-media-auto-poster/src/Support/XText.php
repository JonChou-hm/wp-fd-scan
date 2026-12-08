<?php
/**
 * X-compatible conservative post-length calculation.
 *
 * URLs cost 23 regardless of length; emoji clusters and most non-Latin
 * code points cost two. Where the abbreviated implementation differs from
 * twitter-text, prefer to reserve extra room rather than risk rejected posts.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class XText {
	const STANDARD_LIMIT = 280;
	const URL_WEIGHT = 23;

	/**
	 * Measure a post's weighted length without relying on mbstring/intl.
	 *
	 * @param string $value Text to measure.
	 * @return int
	 */
	public static function weighted_length( $value ) {
		$value = (string) $value;
		if ( class_exists( '\\Normalizer' ) ) {
			$normalized = \Normalizer::normalize( $value, \Normalizer::FORM_C );
			if ( is_string( $normalized ) ) {
				$value = $normalized;
			}
		}

		$pieces = preg_split( '~(https?://[^\s<>"\']+)~iu', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $pieces ) ) {
			return strlen( $value ); 
		}
		$length = 0;
		foreach ( $pieces as $i => $piece ) {
			if ( '' === $piece ) {
				continue;
			}
			if ( 1 === $i % 2 ) {
				
				$url = rtrim( $piece, '.,!?;:' );
				$length += self::URL_WEIGHT + self::plain_length( substr( $piece, strlen( $url ) ) );
			} else {
				$length += self::plain_length( $piece );
			}
		}
		return $length;
	}

	/** @param string $value Non-URL text. @return int */
	private static function plain_length( $value ) {
		if ( '' === $value ) {
			return 0;
		}
		if ( ! preg_match_all( '/\X/u', $value, $matches ) ) {
			return strlen( $value );
		}
		$length = 0;
		foreach ( $matches[0] as $cluster ) {
			
			if ( preg_match( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{20E3}\x{FE0F}]/u', $cluster ) ) {
				$length += 2;
				continue;
			}
			
			
			if ( preg_match( '/^[\x{0000}-\x{10FF}\x{2000}-\x{200D}\x{2010}-\x{201F}\x{202A}-\x{202E}\x{2030}-\x{204F}\x{20AC}\x{2122}]/u', $cluster ) ) {
				++$length;
			} else {
				$length += 2;
			}
		}
		return $length;
	}
}
