<?php
/**
 * Turns administrator-entered domains into safe header values.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates domains and matches them against a request referrer.
 *
 * @since 1.0.0
 */
class Sources {

	/**
	 * Parses a textarea or list into CSP source expressions.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw Raw submitted value.
	 * @return array{accepted: string[], rejected: string[]}
	 */
	public static function parse_list( $raw ): array {
		$accepted = array();
		$rejected = array();

		foreach ( self::lines( $raw ) as $line ) {
			$source = self::sanitize_source( $line );

			if ( '' === $source ) {
				$rejected[] = self::clip_rejected( $line );
				continue;
			}

			$accepted[] = $source;
		}

		$accepted = array_slice( array_values( array_unique( $accepted ) ), 0, 40 );

		return array(
			'accepted' => $accepted,
			'rejected' => $rejected,
		);
	}

	/**
	 * Host names of this site, with and without a leading www.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function site_hosts(): array {
		$hosts = array();

		foreach ( array( home_url(), site_url() ) as $url ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );

			if ( ! is_string( $host ) || '' === $host ) {
				continue;
			}

			$host    = strtolower( $host );
			$hosts[] = $host;

			if ( str_starts_with( $host, 'www.' ) ) {
				$hosts[] = substr( $host, 4 );
			} else {
				$hosts[] = 'www.' . $host;
			}
		}

		return array_values( array_unique( array_filter( $hosts ) ) );
	}

	/**
	 * Host patterns allowed to display files from this site.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string[]
	 */
	public static function download_patterns( array $settings ): array {
		$patterns = self::site_hosts();
		$mode     = isset( $settings['downloads']['mode'] ) ? $settings['downloads']['mode'] : 'anyone';

		if ( 'allowlist' === $mode && ! empty( $settings['downloads']['hosts'] ) && is_array( $settings['downloads']['hosts'] ) ) {
			foreach ( $settings['downloads']['hosts'] as $source ) {
				$pattern = self::host_pattern( (string) $source );

				if ( '' !== $pattern ) {
					$patterns[] = $pattern;
				}
			}
		}

		/**
		 * Filters the host patterns allowed to display files hosted on this site.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $patterns Host names. A leading "*." matches subdomains only.
		 * @param array    $settings Plugin settings.
		 */
		$filtered = apply_filters( 'jmwsh_download_hosts', $patterns, $settings );

		if ( ! is_array( $filtered ) ) {
			return array_values( array_unique( $patterns ) );
		}

		$safe = array();

		foreach ( $filtered as $pattern ) {
			if ( ! is_string( $pattern ) ) {
				continue;
			}

			$pattern = strtolower( $pattern );

			if ( preg_match( '/^(\*\.)?[a-z0-9.-]{1,253}$/', $pattern ) ) {
				$safe[] = $pattern;
			}
		}

		return array_values( array_unique( $safe ) );
	}

	/**
	 * Whether the current request referrer may use a hosted file.
	 *
	 * An empty referrer is allowed. Visitors who open an image directly, and
	 * browsers that hide the previous address, are not treated as other sites.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $patterns Allowed host patterns.
	 * @return bool
	 */
	public static function referrer_allowed( array $patterns ): bool {
		$referrer = wp_get_raw_referer();

		if ( ! is_string( $referrer ) || '' === $referrer ) {
			return true;
		}

		$host = wp_parse_url( $referrer, PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return true;
		}

		return self::host_matches( strtolower( $host ), $patterns );
	}

	/**
	 * Reduces a CSP source to the host pattern used for referrer checks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source Sanitized CSP source.
	 * @return string
	 */
	public static function host_pattern( string $source ): string {
		$source = preg_replace( '#^https?://#', '', strtolower( $source ) );

		if ( ! is_string( $source ) ) {
			return '';
		}

		$source = explode( '/', $source, 2 )[0];
		$source = preg_replace( '/:\d+$/', '', $source );

		if ( ! is_string( $source ) || ! preg_match( '/^(\*\.)?[a-z0-9.-]{1,253}$/', $source ) ) {
			return '';
		}

		return $source;
	}

	/**
	 * Whether a host matches an exact name or a subdomain pattern.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $host     Lowercase host name.
	 * @param string[] $patterns Allowed patterns.
	 * @return bool
	 */
	public static function host_matches( string $host, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			if ( str_starts_with( $pattern, '*.' ) ) {
				$suffix = substr( $pattern, 1 );

				if ( '' !== $suffix && str_ends_with( $host, $suffix ) && $host !== ltrim( $suffix, '.' ) ) {
					return true;
				}

				continue;
			}

			if ( $host === $pattern ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Splits submitted text into individual domain lines.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw Raw submitted value.
	 * @return string[]
	 */
	private static function lines( $raw ): array {
		if ( is_array( $raw ) ) {
			$raw = implode( "\n", $raw );
		}

		if ( ! is_string( $raw ) ) {
			return array();
		}

		$parts = preg_split( '/[\r\n,]+/', $raw );

		if ( ! is_array( $parts ) ) {
			return array();
		}

		$lines = array();

		foreach ( $parts as $part ) {
			$part = trim( $part );

			if ( '' !== $part ) {
				$lines[] = $part;
			}
		}

		return $lines;
	}

	/**
	 * Converts one entered domain into a CSP host source, or an empty string.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw One line from the form.
	 * @return string
	 */
	private static function sanitize_source( string $raw ): string {
		$raw = strtolower( trim( $raw ) );

		if ( '' === $raw || strlen( $raw ) > 200 || preg_match( '/[\s;\'"<>\\\\{}|]/', $raw ) ) {
			return '';
		}

		$scheme    = 'https';
		$remainder = $raw;

		if ( str_starts_with( $raw, 'https://' ) ) {
			$remainder = substr( $raw, 8 );
		} elseif ( str_starts_with( $raw, 'http://' ) ) {
			$scheme    = 'http';
			$remainder = substr( $raw, 7 );
		} elseif ( str_contains( $raw, '://' ) ) {
			return '';
		} elseif ( str_contains( $raw, ':' ) && ! preg_match( '/:\d{1,5}(\/|$)/', $raw ) ) {
			return '';
		}

		$path = '';
		$slash = strpos( $remainder, '/' );

		if ( false !== $slash ) {
			$path      = substr( $remainder, $slash );
			$remainder = substr( $remainder, 0, $slash );

			if ( '/' === $path ) {
				$path = '';
			} elseif ( ! preg_match( '#^/[a-z0-9._~!$&()*+,;=:@%/-]*$#', $path ) ) {
				return '';
			}
		}

		$port = '';

		if ( preg_match( '/:(\d{1,5})$/', $remainder, $matches ) ) {
			$port_number = (int) $matches[1];

			if ( $port_number < 1 || $port_number > 65535 ) {
				return '';
			}

			$port      = ':' . $port_number;
			$remainder = substr( $remainder, 0, -strlen( $matches[0] ) );
		}

		if ( ! self::is_valid_host( $remainder ) ) {
			return '';
		}

		return $scheme . '://' . $remainder . $port . $path;
	}

	/**
	 * Whether a host name is safe to place in a header.
	 *
	 * @since 1.0.0
	 *
	 * @param string $host Host name, optionally with one leading wildcard label.
	 * @return bool
	 */
	private static function is_valid_host( string $host ): bool {
		if ( strlen( $host ) > 253 ) {
			return false;
		}

		if ( str_starts_with( $host, '*.' ) ) {
			$host = substr( $host, 2 );

			if ( str_contains( $host, '*' ) ) {
				return false;
			}
		} elseif ( str_contains( $host, '*' ) ) {
			return false;
		}

		if ( preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host ) ) {
			return true;
		}

		if ( ! preg_match( '/^(?:\d{1,3}\.){3}\d{1,3}$/', $host ) ) {
			return false;
		}

		foreach ( explode( '.', $host ) as $octet ) {
			if ( (int) $octet > 255 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Shortens an invalid line before it is shown to the administrator.
	 *
	 * @since 1.0.0
	 *
	 * @param string $line Original line.
	 * @return string
	 */
	private static function clip_rejected( string $line ): string {
		$line = sanitize_text_field( $line );

		if ( strlen( $line ) > 80 ) {
			$line = substr( $line, 0, 80 );
		}

		return $line;
	}
}
