<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class OriginGuard {
	public static function is_allowed_request(): bool {
		$origin = self::server( 'HTTP_ORIGIN' );
		if ( '' !== $origin ) {
			return self::is_origin_allowed( $origin );
		}
		$referer = self::server( 'HTTP_REFERER' );
		return '' !== $referer && self::is_same_origin( $referer );
	}

	public static function method(): string {
		return strtoupper( self::server( 'REQUEST_METHOD' ) );
	}

	public static function consume( string $bucket, int $max, int $window ): bool {
		$key  = $bucket . md5( self::client_ip() );
		$data = get_transient( $key );
		$now  = time();
		if ( ! is_array( $data ) || ! isset( $data['count'], $data['window_start'] ) || $now - $data['window_start'] >= $window ) {
			set_transient(
				$key,
				array(
					'count'        => 1,
					'window_start' => $now,
				),
				$window
			);
			return true;
		}
		if ( $data['count'] >= $max ) {
			return false;
		}
		++$data['count'];
		set_transient( $key, $data, $window );
		return true;
	}

	public static function client_ip(): string {
		$remote = self::server( 'REMOTE_ADDR' );
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return '0.0.0.0';
		}
		$trusted = apply_filters( 'neuroon_trusted_proxies', array() );
		if ( empty( $trusted ) || ! in_array( $remote, $trusted, true ) ) {
			return $remote;
		}
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR' ) as $header ) {
			$value = self::server( $header );
			if ( '' === $value ) {
				continue;
			}
			if ( 'HTTP_X_FORWARDED_FOR' === $header && false !== strpos( $value, ',' ) ) {
				$value = trim( explode( ',', $value )[0] );
			}
			if ( filter_var( $value, FILTER_VALIDATE_IP ) ) {
				return $value;
			}
		}
		return $remote;
	}

	public static function is_origin_allowed( string $origin ): bool {
		$site_host   = wp_parse_url( get_site_url(), PHP_URL_HOST );
		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! is_string( $origin_host ) || ! is_string( $site_host ) ) {
			return false;
		}
		if ( $origin_host === $site_host ) {
			return true;
		}
		if ( apply_filters( 'neuroon_widget_allow_subdomain_origins', false ) && self::is_subdomain( $origin_host, $site_host ) ) {
			return true;
		}
		foreach ( apply_filters( 'neuroon_widget_allowed_origins', array( get_site_url() ) ) as $allowed ) {
			$allowed_host = wp_parse_url( $allowed, PHP_URL_HOST );
			if ( is_string( $allowed_host ) && $origin_host === $allowed_host ) {
				return true;
			}
		}
		return false;
	}

	public static function is_same_origin( string $url ): bool {
		$site = wp_parse_url( get_site_url() );
		$that = wp_parse_url( $url );
		if ( ! is_array( $site ) || ! is_array( $that ) ) {
			return false;
		}
		$site_scheme = isset( $site['scheme'] ) ? $site['scheme'] : 'http';
		$that_scheme = isset( $that['scheme'] ) ? $that['scheme'] : 'http';
		$site_port   = isset( $site['port'] ) ? (int) $site['port'] : ( 'https' === $site_scheme ? 443 : 80 );
		$that_port   = isset( $that['port'] ) ? (int) $that['port'] : ( 'https' === $that_scheme ? 443 : 80 );
		$site_host   = isset( $site['host'] ) ? $site['host'] : '';
		$that_host   = isset( $that['host'] ) ? $that['host'] : '';
		return $site_scheme === $that_scheme && $site_host === $that_host && $site_port === $that_port;
	}

	private static function is_subdomain( string $host, string $parent ): bool {
		return substr( $host, -strlen( '.' . $parent ) ) === '.' . $parent;
	}

	private static function server( string $key ): string {
		if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
	}
}
