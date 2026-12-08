<?php

namespace Neuroon\Connector\Connection;

defined( 'ABSPATH' ) || exit;

final class SiteUrl {
	public static function normalize( string $url ): string {
		$normalized = strtolower( $url );
		$normalized = preg_replace( '#^https?://#', '', $normalized, 1 );
		$normalized = preg_replace( '#^www\.#', '', $normalized, 1 );
		return (string) preg_replace( '#/$#', '', $normalized, 1 );
	}

	public static function same( string $stored, string $current ): bool {
		return self::normalize( $stored ) === self::normalize( $current );
	}
}
