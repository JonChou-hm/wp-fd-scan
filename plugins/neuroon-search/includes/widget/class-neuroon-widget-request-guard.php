<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Request_Guard {

	public static function check_rate_limit( $prefix, $visitor_max_requests, $ip_max_requests, $window ) {
		$ip      = self::get_client_ip();
		$visitor = self::get_visitor_id();

		if ( '' !== $visitor ) {
			$per_visitor = self::consume_rate_bucket(
				$prefix . md5( $ip . '|' . $visitor ),
				$visitor_max_requests,
				$window
			);

			if ( is_wp_error( $per_visitor ) ) {
				return $per_visitor;
			}
		}

		return self::consume_rate_bucket(
			$prefix . 'ip_' . md5( $ip ),
			$ip_max_requests,
			$window
		);
	}

	public static function consume_rate_bucket( $key, $max_requests, $window ) {
		$data = get_transient( $key );
		$now  = time();

		if ( ! is_array( $data ) || ! isset( $data['count'], $data['window_start'] )
			|| $now - $data['window_start'] >= $window
		) {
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

		if ( $data['count'] >= $max_requests ) {
			return new WP_Error(
				'rate_limit_exceeded',
				sprintf(
					/* translators: %d: number of seconds to wait before the next request */
					__( 'Too many requests. Please wait %d seconds.', 'neuroon-search' ),
					$window - ( $now - $data['window_start'] )
				)
			);
		}

		$data['count']++;
		set_transient( $key, $data, $window );

		return true;
	}

	public static function get_visitor_id() {
		if ( function_exists( 'get_current_user_id' ) ) {
			$user_id = (int) get_current_user_id();
			if ( $user_id > 0 ) {
				return 'user:' . $user_id;
			}
		}

		if ( ! empty( $_COOKIE ) && is_array( $_COOKIE ) ) {
			foreach ( $_COOKIE as $name => $value ) {
				if ( ! is_string( $name ) || ! is_string( $value ) || '' === $value ) {
					continue;
				}

				if ( 0 === strpos( $name, 'wp_woocommerce_session_' ) ) {
					return 'wc:' . sanitize_text_field( wp_unslash( $value ) );
				}
			}
		}

		return '';
	}

	public static function get_client_ip() {
		$remote_addr = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( ! filter_var( $remote_addr, FILTER_VALIDATE_IP ) ) {
			return '0.0.0.0';
		}

		$trusted_proxies = apply_filters( 'neuroon_trusted_proxies', array() );

		if ( empty( $trusted_proxies ) || ! in_array( $remote_addr, $trusted_proxies, true ) ) {
			return $remote_addr;
		}

		$proxy_headers = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
		);

		foreach ( $proxy_headers as $header ) {
			if ( empty( $_SERVER[ $header ] ) ) {
				continue;
			}

			$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );

			if ( 'HTTP_X_FORWARDED_FOR' === $header && strpos( $value, ',' ) !== false ) {
				$value = trim( explode( ',', $value )[0] );
			}

			if ( filter_var( $value, FILTER_VALIDATE_IP ) ) {
				return $value;
			}
		}

		return $remote_addr;
	}

	public static function is_origin_allowed( $origin ) {
		$site_host   = wp_parse_url( get_site_url(), PHP_URL_HOST );
		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );

		if ( ! is_string( $origin_host ) || ! is_string( $site_host ) ) {
			return false;
		}

		if ( $origin_host === $site_host ) {
			return true;
		}

		if ( apply_filters( 'neuroon_widget_allow_subdomain_origins', false )
			&& self::is_subdomain( $origin_host, $site_host )
		) {
			return true;
		}

		$allowed_origins = apply_filters( 'neuroon_widget_allowed_origins', array( get_site_url() ) );

		foreach ( $allowed_origins as $allowed ) {
			$allowed_host = wp_parse_url( $allowed, PHP_URL_HOST );
			if ( is_string( $allowed_host ) && $origin_host === $allowed_host ) {
				return true;
			}
		}

		return false;
	}

	public static function is_subdomain( $host, $parent ) {
		return substr( $host, -strlen( '.' . $parent ) ) === '.' . $parent;
	}

	public static function is_same_origin( $url ) {
		$site_parts = wp_parse_url( get_site_url() );
		$url_parts  = wp_parse_url( $url );

		$site_scheme = isset( $site_parts['scheme'] ) ? $site_parts['scheme'] : 'http';
		$url_scheme  = isset( $url_parts['scheme'] ) ? $url_parts['scheme'] : 'http';

		$site_host = isset( $site_parts['host'] ) ? $site_parts['host'] : '';
		$url_host  = isset( $url_parts['host'] ) ? $url_parts['host'] : '';

		$site_port = isset( $site_parts['port'] ) ? (int) $site_parts['port'] : ( 'https' === $site_scheme ? 443 : 80 );
		$url_port  = isset( $url_parts['port'] ) ? (int) $url_parts['port'] : ( 'https' === $url_scheme ? 443 : 80 );

		return $url_scheme === $site_scheme && $url_host === $site_host && $url_port === $site_port;
	}
}
