<?php

namespace Neuroon\Connector\Capture;

defined( 'ABSPATH' ) || exit;

final class EvidenceSanitizer {
	public const EMAIL_SHAPE    = '/[^\s@]+@[^\s@]+\.[A-Za-z]{2,}/';
	public const PAGE_URL_MAX   = 300;
	public const USER_AGENT_MAX = 512;

	public static function matching( $value, string $pattern, int $max ): ?string {
		return is_string( $value ) && strlen( $value ) <= $max && 1 === preg_match( $pattern, $value ) ? $value : null;
	}

	public static function looks_like_email( string $value ): bool {
		return 1 === preg_match( self::EMAIL_SHAPE, $value );
	}

	public static function text( $value, int $max ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$clean = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value ) );
		if ( '' === $clean || mb_strlen( $clean, 'UTF-8' ) > $max || self::looks_like_email( $clean ) ) {
			return null;
		}
		return $clean;
	}

	public static function user_agent( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$clean = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value ) );
		$clean = mb_substr( $clean, 0, self::USER_AGENT_MAX, 'UTF-8' );
		return '' === $clean || self::looks_like_email( $clean ) ? null : $clean;
	}

	public static function page_url( $url ): ?string {
		if ( ! is_string( $url ) ) {
			return null;
		}
		$parts = preg_split( '/[?#]/', trim( $url ), 2 );
		$bare  = false === $parts ? '' : (string) $parts[0];
		if ( '' === $bare || strlen( $bare ) > self::PAGE_URL_MAX || false !== strpos( $bare, '@' ) || 1 !== preg_match( '#^https?://[^\s/]+#i', $bare ) ) {
			return null;
		}
		return $bare;
	}

	public static function url( $url, int $max ): ?string {
		$clean = self::text( $url, $max );
		return null !== $clean && 1 === preg_match( '#^https?://[^\s/]+#i', $clean ) ? $clean : null;
	}

	public static function ip( $ip ): array {
		if ( ! is_string( $ip ) || '' === trim( $ip ) ) {
			return array( null, false );
		}
		$literal = trim( $ip );
		return false !== filter_var( $literal, FILTER_VALIDATE_IP ) ? array( $literal, false ) : array( null, true );
	}
}
