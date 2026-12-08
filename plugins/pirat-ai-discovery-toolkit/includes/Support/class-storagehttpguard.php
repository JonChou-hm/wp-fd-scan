<?php
/**
 * Synthetic same-site HTTP privacy verification.
 *
 * Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™.
 *
 * @package P_I_R_A_T_Tools
 */

namespace AIST\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Synthetic, same-site HTTP privacy verification. Unknown responses fail closed. */
final class StorageHttpGuard {
	private const BODY_LIMIT = 65536;
	private const EXTENSIONS = array( '.txt', '.json', '.html', '.jsonl', '.log', '.csv', '.xml', '.config', '.bak', '.lock', '' );

	/**
	 * Return technical metadata without private response bodies, tokens or URLs.
	 *
	 * @param bool   $ok Verification result.
	 * @param string $code Technical result code.
	 * @param string $stage Public or private probe stage.
	 * @param string $extension Probe extension label.
	 * @param string $scheme Probe URL scheme.
	 * @param int    $http HTTP response status.
	 * @return array
	 */
	private static function result( bool $ok, string $code, string $stage = '', string $extension = '', string $scheme = '', int $http = 0 ): array {
		return array(
			'ok'        => $ok,
			'code'      => $code,
			'stage'     => $stage,
			'extension' => $extension,
			'scheme'    => $scheme,
			'http'      => $http,
		);
	}

	/**
	 * Describe a result without disclosing any private path.
	 *
	 * @param array $result Technical verification result.
	 * @return string
	 */
	public static function describe( array $result ): string {
		$parts = array_filter( array( $result['stage'] ?? '', $result['extension'] ?? '', strtoupper( (string) ( $result['scheme'] ?? '' ) ), empty( $result['http'] ) ? '' : 'HTTP ' . (int) $result['http'] ) );
		if ( isset( $result['html_public_http'], $result['html_valid_http'] ) ) {
			$parts[] = 'valid HTML public/private: ' . (int) $result['html_public_http'] . '/' . (int) $result['html_valid_http'];
		}
		if ( isset( $result['http_upgrade_status'] ) ) {
			$parts[] = 'HTTP upgrade: ' . (int) $result['http_upgrade_status'] . ' / HTTPS target unverified';
		}
		if ( isset( $result['https_466'] ) ) {
			$parts[] = 'HTTPS HTML 466 also observed';
		}
		if ( isset( $result['storage_scope'] ) ) {
			$parts[] = 'Storage scope: ' . (string) $result['storage_scope'];
		}
		if ( isset( $result['private_checks'] ) ) {
			$parts[] = 'private checks: ' . (int) $result['private_checks'];
		}
		return (string) ( $result['code'] ?? 'STORAGE_HTTP_NOT_TESTED' ) . ( $parts ? ' — ' . implode( ' / ', $parts ) : '' );
	}

	/**
	 * Verify the configured uploads origin without following untrusted redirects.
	 *
	 * @param string     $directory Storage directory to probe.
	 * @param bool       $strong_qa Require representative HTML probes and both transports.
	 * @param float|null $deadline Optional absolute time budget.
	 * @return array
	 */
	public static function verify( string $directory, bool $strong_qa = false, ?float $deadline = null ): array {
		if ( '' === $directory || is_link( $directory ) ) {
			return self::result( false, 'STORAGE_HTTP_INVALID_ROOT' );
		}
		$canonical = realpath( $directory );
		if ( ! is_string( $canonical ) || ! is_dir( $canonical ) ) {
			return self::result( false, 'STORAGE_HTTP_INVALID_ROOT' );
		}
		$root = rtrim( wp_normalize_path( $canonical ), '/' );
		// Preserve the explicitly isolated QA fixture contract, not a production bypass.
		if ( ! $strong_qa && defined( 'DEV203C_QA_MODE' ) && true === DEV203C_QA_MODE && defined( 'AIST_PRIVATE_STORAGE_DIR' ) ) {
			$document_raw = isset( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['DOCUMENT_ROOT'] ) ) : '';
			$document     = '' !== $document_raw ? realpath( $document_raw ) : false;
			$fixture      = realpath( (string) AIST_PRIVATE_STORAGE_DIR );
			if ( is_string( $document ) && is_string( $fixture ) && rtrim( wp_normalize_path( $fixture ), '/' ) === $root ) {
				$document = rtrim( wp_normalize_path( $document ), '/' );
				if ( '' !== $document && $root !== $document && ! str_starts_with( $root, $document . '/' ) ) {
					return self::result( true, 'STORAGE_HTTP_ISOLATED_QA' );
				}
			}
		}
		$upload  = wp_upload_dir( null, false );
		$uploads = is_array( $upload ) && empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ? realpath( (string) $upload['basedir'] ) : false;
		if ( ! is_string( $uploads ) ) {
			return self::result( false, 'STORAGE_HTTP_INVALID_UPLOADS' );
		}
		$uploads = rtrim( wp_normalize_path( $uploads ), '/' );
		if ( ! str_starts_with( $root, $uploads . '/' ) || rtrim( wp_normalize_path( $directory ), '/' ) !== $root ) {
			return self::result( false, 'STORAGE_HTTP_INVALID_ROOT' );
		}
		$relative = ltrim( substr( $root, strlen( $uploads ) ), '/' );
		if ( '' === $relative || str_contains( $relative, '..' ) ) {
			return self::result( false, 'STORAGE_HTTP_INVALID_ROOT' );
		}
		$base_url = rtrim( (string) ( $upload['baseurl'] ?? '' ), '/' );
		$site     = wp_parse_url( home_url( '/' ) );
		$base     = wp_parse_url( $base_url );
		if ( ! is_array( $site ) || ! is_array( $base ) || empty( $site['host'] ) || empty( $base['host'] )
			|| 0 !== strcasecmp( $site['host'], $base['host'] )
			|| ! in_array( $base['scheme'] ?? '', array( 'http', 'https' ), true )
			|| ! in_array( $site['scheme'] ?? '', array( 'http', 'https' ), true )
			|| isset( $base['user'] ) || isset( $base['pass'] ) || isset( $base['query'] ) || isset( $base['fragment'] ) ) {
			return self::result( false, 'STORAGE_HTTP_ORIGIN_MISMATCH' );
		}
		$site_port = (int) ( $site['port'] ?? ( 'https' === $site['scheme'] ? 443 : 80 ) );
		$base_port = (int) ( $base['port'] ?? ( 'https' === $base['scheme'] ? 443 : 80 ) );
		$dual      = $site['scheme'] !== $base['scheme'] || $strong_qa;
		$http_url  = $base_url;
		if ( $dual ) {
			// Only the default-port scheme upgrade is recognized automatically.
			if ( ( 'https' === $site['scheme'] ? 443 : 80 ) !== $site_port
				|| ( 'https' === $base['scheme'] ? 443 : 80 ) !== $base_port ) {
				return self::result( false, 'STORAGE_HTTP_ORIGIN_MISMATCH' );
			}
			$authority_path = $base['host'] . ( $base['path'] ?? '' );
			$canonical_url  = 'https://' . $authority_path;
			$http_url       = 'http://' . $authority_path;
		} else {
			if ( $site['scheme'] !== $base['scheme'] || $site_port !== $base_port ) {
				return self::result( false, 'STORAGE_HTTP_ORIGIN_MISMATCH' );
			}
			$canonical_url = $base_url;
		}
		$scheme       = $dual ? 'https' : $base['scheme'];
		$private_path = '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) ) . '/';
		$nonce        = bin2hex( random_bytes( 12 ) );
		$token        = bin2hex( random_bytes( 16 ) );
		$control_name = 'aist-http-control-' . $nonce . '.txt';
		$probe_base   = 'aist-http-probe-' . $nonce;
		// Additional representative HTML probe: diagnostic evidence only, never a bypass of a failed legacy probe.
		$html     = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Storage test</title></head><body><p>' . $token . '</p></body></html>';
		$created  = array();
		$write    = static function ( string $path, string $bytes ) use ( &$created ): bool {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Exclusive, random, synthetic probe; never overwrite existing files.
			$handle = @fopen( $path, 'xb' );
			if ( ! is_resource( $handle ) ) {
				return false;
			}
			$created[] = $path;
			try {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.PHP.NoSilencedErrors.Discouraged -- Synthetic probe only; detect incomplete writes.
				return @fwrite( $handle, $bytes ) === strlen( $bytes ) && fflush( $handle );
			} finally {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close exclusive probe handle.
				fclose( $handle );
			}
		};
		$deadline = $deadline ?? microtime( true ) + 36.0;
		try {
			if ( ! $write( $uploads . '/' . $control_name, $token ) ) {
				return self::result( false, 'STORAGE_HTTP_PROBE_WRITE_FAILED', 'public', '.txt', $scheme );
			}
			$check = self::check( $canonical_url . '/' . $control_name, $token, $token, false, 'public', '.txt', $scheme, $deadline );
			if ( ! $check['ok'] ) {
				return $check;
			}
			if ( $dual ) {
				$check = self::check( $http_url . '/' . $control_name, $token, $token, false, 'public', '.txt', 'http', $deadline, $canonical_url . '/' . $control_name );
				if ( ! $check['ok'] ) {
					return $check;
				}
			}
			$first_466      = null;
			$extensions_466 = array();
			$private_checks = 0;
			foreach ( self::EXTENSIONS as $extension ) {
				$name  = $probe_base . $extension;
				$label = '' === $extension ? '(no extension)' : $extension;
				$bytes = $token;
				if ( ! $write( $root . '/' . $name, $bytes ) ) {
					return self::result( false, 'STORAGE_HTTP_PROBE_WRITE_FAILED', 'private', $label, $scheme );
				}
				$address = $canonical_url . $private_path . rawurlencode( $name );
				$check   = self::check( $address, $bytes, $token, true, 'private', $label, $scheme, $deadline );
				++$private_checks;
				$https_verified = $check['ok'];
				if ( ! $check['ok'] ) {
					// A second, valid HTML document helps distinguish content-related WAF behavior.
					// The original failure remains authoritative, even if the second probe is denied.
					if ( '.html' === $extension && 466 === $check['http'] && 'STORAGE_HTTP_WAF_466_UNVERIFIED' === $check['code'] ) {
						$html_name = $probe_base . '-valid.html';
						if ( $write( $uploads . '/' . $html_name, $html ) && $write( $root . '/' . $html_name, $html ) ) {
							$html_public  = self::check( $canonical_url . '/' . $html_name, $html, $token, false, 'public', '.html', $scheme, $deadline );
							$html_private = self::check( $canonical_url . $private_path . $html_name, $html, $token, true, 'private', '.html', $scheme, $deadline );
							if ( 'STORAGE_HTTP_PRIVATE_CONTENT_EXPOSED' === $html_private['code'] ) {
								return $html_private;
							}
							$check['html_public_http'] = $html_public['http'];
							$check['html_public_ok']   = $html_public['ok'];
							$check['html_valid_http']  = $html_private['http'];
							$check['html_valid_code']  = $html_private['code'];
						}
					}
					if ( 'STORAGE_HTTP_WAF_466_UNVERIFIED' !== $check['code'] ) {
						return $check;
					}
					$extensions_466[] = $label;
					$first_466        = $first_466 ?? $check;
				}
				if ( $dual ) {
					// Record an exact transport upgrade independently of the unverified HTTPS denial.
					$check = self::check( $http_url . $private_path . rawurlencode( $name ), $bytes, $token, true, 'private', $label, 'http', $deadline, $address, $https_verified );
					++$private_checks;
					if ( ! $check['ok'] ) {
						if ( ! $https_verified && null !== $first_466 && 'STORAGE_HTTP_REDIRECT_TARGET_UNVERIFIED' === $check['code'] ) {
							$first_466['http_upgrade_status'] = $check['http'];
							// Keep the HTTPS failure authoritative; continue looking for actual leaks.
							continue;
						}
						if ( 'STORAGE_HTTP_WAF_466_UNVERIFIED' !== $check['code'] ) {
							if ( null !== $first_466 && '.html' === $first_466['extension'] && 'https' === $first_466['scheme'] ) {
								$check['https_466'] = true;
							}
							return $check;
						}
						$extensions_466[] = $label;
						$first_466        = $first_466 ?? $check;
					}
				}
			}
			// Continue after an isolated 466 to find later disclosure; never turn it into PASS.
			if ( null !== $first_466 ) {
				$first_466['private_checks'] = $private_checks;
				$first_466['extensions_466'] = array_values( array_unique( $extensions_466 ) );
				return $first_466;
			}
			if ( $strong_qa ) {
				// The alternative layout must also pass representative valid HTML
				// on both protocols, even when the original token-only HTML was denied.
				$name = $probe_base . '-valid.html';
				if ( ! $write( $uploads . '/' . $name, $html ) || ! $write( $root . '/' . $name, $html ) ) {
					return self::result( false, 'STORAGE_HTTP_PROBE_WRITE_FAILED', 'private', '.html', $scheme );
				}
				$public  = $canonical_url . '/' . $name;
				$private = $canonical_url . $private_path . $name;
				foreach ( array(
					array( $public, false, 'public', 'https', '' ),
					array( $private, true, 'private', 'https', '' ),
					array( $http_url . '/' . $name, false, 'public', 'http', $public ),
					array( $http_url . $private_path . $name, true, 'private', 'http', $private ),
				) as [$url, $is_private, $stage, $protocol, $redirect] ) {
					$check = self::check( $url, $html, $token, $is_private, $stage, '.html', $protocol, $deadline, $redirect );
					if ( empty( $check['ok'] ) ) {
						return $check; }
				}
			}
			return self::result( true, $dual ? 'STORAGE_HTTP_DUAL_SCHEME_VERIFIED' : 'STORAGE_HTTP_VERIFIED' );
		} finally {
			foreach ( $created as $file ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Only this invocation's exclusive random synthetic probe.
				@unlink( $file );
			}
		}
	}

	/**
	 * Validate one response and only an explicitly expected same-path HTTPS upgrade.
	 *
	 * @param string $address Synthetic probe URL.
	 * @param string $bytes Expected public probe bytes.
	 * @param string $token Random disclosure-detection token.
	 * @param bool   $is_private Whether the probe must be denied.
	 * @param string $stage Probe stage.
	 * @param string $extension Probe extension label.
	 * @param string $scheme Request scheme.
	 * @param float  $deadline Absolute operation deadline.
	 * @param string $expected_redirect Exact expected HTTPS location, if any.
	 * @param bool   $redirect_target_verified Whether the HTTPS destination was independently verified.
	 * @return array
	 */
	private static function check( string $address, string $bytes, string $token, bool $is_private, string $stage, string $extension, string $scheme, float $deadline, string $expected_redirect = '', bool $redirect_target_verified = true ): array {
		$remaining = $deadline - microtime( true );
		if ( $remaining <= 0 ) {
			return self::result( false, 'STORAGE_HTTP_DEADLINE', $stage, $extension, $scheme );
		}
		$response = wp_safe_remote_get(
			$address,
			array(
				'timeout'             => min( 3.0, $remaining ),
				'redirection'         => 0,
				'sslverify'           => true,
				'limit_response_size' => self::BODY_LIMIT,
				'headers'             => array( 'Cache-Control' => 'no-store' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::result( false, 'STORAGE_HTTP_REQUEST_FAILED', $stage, $extension, $scheme );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $is_private && str_contains( $body, $token ) ) {
			return self::result( false, 'STORAGE_HTTP_PRIVATE_CONTENT_EXPOSED', $stage, $extension, $scheme, $code );
		}
		if ( strlen( $body ) >= self::BODY_LIMIT ) {
			return self::result( false, 'STORAGE_HTTP_RESPONSE_TRUNCATED', $stage, $extension, $scheme, $code );
		}
		if ( in_array( $code, array( 301, 308 ), true ) && '' !== $expected_redirect ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( is_string( $location ) && hash_equals( $expected_redirect, $location ) ) {
				// HTTPS endpoint was independently tested before this HTTP request.
				return self::result( $redirect_target_verified, $redirect_target_verified ? 'STORAGE_HTTP_REDIRECT_VERIFIED' : 'STORAGE_HTTP_REDIRECT_TARGET_UNVERIFIED', $stage, $extension, $scheme, $code );
			}
			return self::result( false, 'STORAGE_HTTP_REDIRECT_UNVERIFIED', $stage, $extension, $scheme, $code );
		}
		if ( $is_private ) {
			return self::result( in_array( $code, array( 401, 403, 404 ), true ), in_array( $code, array( 401, 403, 404 ), true ) ? 'STORAGE_HTTP_DENIED' : ( 466 === $code ? 'STORAGE_HTTP_WAF_466_UNVERIFIED' : 'STORAGE_HTTP_DENIAL_UNVERIFIED' ), $stage, $extension, $scheme, $code );
		}
		$ok = 200 === $code && hash_equals( $bytes, $body );
		return self::result( $ok, $ok ? 'STORAGE_HTTP_PUBLIC_OK' : 'STORAGE_HTTP_PUBLIC_CONTROL_FAILED', $stage, $extension, $scheme, $code );
	}
}
