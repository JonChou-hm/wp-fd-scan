<?php

namespace Neuroon\Connector\Connection;

defined( 'ABSPATH' ) || exit;

final class Panel {
	private const PRODUCTION_PANEL = 'https://neuroon.ai';
	private const PRODUCTION_API   = 'https://api.neuroon.ai';
	private const DEVELOPMENT_API_HOST = 'dev-api.neuroon.ai';
	private const DEVELOPMENT_PANEL    = 'https://dev.neuroon.ai';

	public static function url_for_api( string $api_base, string $path ): string {
		$host  = strtolower( (string) wp_parse_url( $api_base, PHP_URL_HOST ) );
		$panel = self::DEVELOPMENT_API_HOST === $host ? self::DEVELOPMENT_PANEL : self::PRODUCTION_PANEL;
		return $panel . '/' . ltrim( $path, '/' );
	}

	public static function api_origin( string $api_base ): string {
		$scheme = wp_parse_url( $api_base, PHP_URL_SCHEME );
		$host   = wp_parse_url( $api_base, PHP_URL_HOST );
		if ( ! is_string( $scheme ) || ! is_string( $host ) || '' === $host ) {
			return self::PRODUCTION_API;
		}
		$port = wp_parse_url( $api_base, PHP_URL_PORT );
		return $scheme . '://' . $host . ( is_int( $port ) ? ':' . $port : '' );
	}
}
