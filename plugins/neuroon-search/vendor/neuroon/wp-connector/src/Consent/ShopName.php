<?php

namespace Neuroon\Connector\Consent;

defined( 'ABSPATH' ) || exit;

final class ShopName {
	public const MAX_LENGTH = 80;

	private const ROUNDS = 8;

	public static function normalize( string $raw, string $fallback_host ): string {
		return self::normalize_with( $raw, $fallback_host, class_exists( '\Normalizer' ) );
	}

	public static function normalize_with( string $raw, string $fallback_host, bool $nfc_available ): string {
		$name = self::clean( $raw, $nfc_available );
		$next = self::clean( $name, $nfc_available );
		for ( $round = 0; $round < self::ROUNDS && $next !== $name; $round++ ) {
			$name = $next;
			$next = self::clean( $name, $nfc_available );
		}
		if ( $next !== $name ) {
			$name = '';
		}
		return '' === $name ? trim( self::nfc( $fallback_host, $nfc_available ) ) : $name;
	}

	private static function clean( string $raw, bool $nfc_available ): string {
		$name = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
		$name = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $name );
		$name = strip_tags( $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the tags were already removed with their contents above; wp_strip_all_tags is not loaded in the unit tests
		$name = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $name );
		$name = (string) preg_replace( '/\s+/u', ' ', $name );
		$name = trim( self::nfc( $name, $nfc_available ) );
		return trim( mb_substr( $name, 0, self::MAX_LENGTH, 'UTF-8' ) );
	}

	private static function nfc( string $text, bool $nfc_available ): string {
		if ( ! $nfc_available ) {
			return 0 === preg_match( '/\p{M}/u', $text ) ? $text : '';
		}
		$normalized = \Normalizer::normalize( $text, \Normalizer::FORM_C );
		return false === $normalized ? $text : $normalized;
	}
}
