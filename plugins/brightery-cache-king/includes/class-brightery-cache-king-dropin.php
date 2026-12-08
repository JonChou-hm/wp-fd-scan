<?php
/**
 * Tiny early cache runtime. This file loads only the WordPress utilities needed
 * to validate request input and read cache files through WP_Filesystem.
 *
 * @package BrighteryCacheKing
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'BRIGHTERY_CACHE_KING_Dropin', false ) ) {
	final class BRIGHTERY_CACHE_KING_Dropin {
		/** @var WP_Filesystem_Direct|null */
		private static $filesystem;

		/**
		 * Serve a static page and stop WordPress when a safe cache hit exists.
		 *
		 * @param string $config_file Absolute configuration path.
		 * @return void
		 */
		public static function serve( $config_file ) {
			$filesystem = self::filesystem();
			if ( ! $filesystem->is_file( $config_file ) ) {
				return;
			}

			$config = include $config_file;
			if ( ! is_array( $config ) || empty( $config['enabled'] ) || empty( $config['pages_root'] ) ) {
				return;
			}

			$warm_header = self::server_value( 'HTTP_X_BRIGHTERY_CACHE_WARM' );
			if ( '' !== $warm_header && ! empty( $config['warm_token_hash'] )
				&& hash_equals( (string) $config['warm_token_hash'], hash( 'sha256', $warm_header ) ) ) {
				return;
			}

			$method = strtoupper( self::server_value( 'REQUEST_METHOD' ) );
			if ( 'GET' !== $method && 'HEAD' !== $method ) {
				return;
			}

			$host = self::normalize_host( self::server_value( 'HTTP_HOST' ) );
			if ( '' === $host || empty( $config['sites'][ $host ] ) ) {
				return;
			}

			$request_uri = self::server_value( 'REQUEST_URI', '/' );
			$parts       = wp_parse_url( $request_uri );
			$path        = isset( $parts['path'] ) ? $parts['path'] : '/';
			$query       = isset( $parts['query'] ) ? $parts['query'] : '';

			if ( ! self::query_is_ignored( $query, isset( $config['ignored_query_args'] ) ? $config['ignored_query_args'] : array() ) ) {
				return;
			}

			if ( self::has_excluded_cookie( self::server_value( 'HTTP_COOKIE' ), isset( $config['excluded_cookies'] ) ? $config['excluded_cookies'] : array() ) ) {
				return;
			}

			if ( self::path_is_excluded( $path, isset( $config['excluded_paths'] ) ? $config['excluded_paths'] : array() ) ) {
				return;
			}

			$relative = self::relative_path( $path, $config['sites'][ $host ] );
			if ( false === $relative ) {
				return;
			}

			$file = rtrim( $config['pages_root'], '/\\' ) . '/' . $host . '/';
			if ( '' === $relative ) {
				$file .= 'index.html';
			} elseif ( '/' === substr( $relative, -1 ) ) {
				$file .= rtrim( $relative, '/' ) . '/index.html';
			} else {
				$file .= $relative . '.html';
			}

			if ( ! $filesystem->is_file( $file ) || ! $filesystem->is_readable( $file ) ) {
				return;
			}

			$served_file = $file;
			$gzip       = false;
			if ( ! empty( $config['gzip'] ) && self::accepts_gzip() && $filesystem->is_file( $file . '.gz' ) ) {
				$served_file = $file . '.gz';
				$gzip       = true;
			}

			$modified = (int) $filesystem->mtime( $served_file );
			$size     = (int) $filesystem->size( $served_file );
			$etag     = '"brightery-cache-king-' . dechex( max( 0, $modified ) ) . '-' . dechex( max( 0, $size ) ) . '"';

			if ( ! headers_sent() ) {
				header( 'Content-Type: text/html; charset=UTF-8' );
				header( 'X-Brightery-Cache: HIT' );
				header( 'X-Brightery-Cache-Mode: EARLY' );
				header( 'ETag: ' . $etag );
				header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );
				header( 'Cache-Control: public, max-age=' . max( 0, (int) $config['browser_ttl'] ) . ', must-revalidate' );
				header( 'Vary: Accept-Encoding', false );
				if ( $gzip ) {
					header( 'Content-Encoding: gzip' );
				}
			}

			if ( self::is_not_modified( $etag, $modified ) ) {
				http_response_code( 304 );
				exit;
			}

			if ( ! headers_sent() ) {
				header( 'Content-Length: ' . $size );
			}

			if ( 'HEAD' !== $method ) {
				$contents = $filesystem->get_contents( $served_file );
				if ( false !== $contents ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cached HTML is validated before storage and must be served verbatim.
					echo $contents;
				}
			}

			if ( ! defined( 'BRIGHTERY_CACHE_KING_CACHE_HIT' ) ) {
				define( 'BRIGHTERY_CACHE_KING_CACHE_HIT', true );
			}
			exit;
		}

		/** @return string */
		private static function normalize_host( $host ) {
			$host = strtolower( preg_replace( '/:\d+$/', '', trim( (string) $host ) ) );
			return preg_match( '/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[a-f0-9:]+\])$/i', $host ) ? $host : '';
		}

		/** @return string|false */
		private static function relative_path( $path, $home_path ) {
			$path = rawurldecode( (string) $path );
			if ( false !== strpos( $path, "\0" ) || false !== strpos( $path, '\\' ) ) {
				return false;
			}

			$path      = '/' . ltrim( preg_replace( '#/+#', '/', $path ), '/' );
			$home_path = '/' . trim( (string) $home_path, '/' );
			$home_path = '/' === $home_path ? '/' : $home_path . '/';

			if ( '/' !== $home_path ) {
				$without_slash = rtrim( $home_path, '/' );
				if ( $path === $without_slash ) {
					return '';
				}
				if ( 0 !== strpos( $path, $home_path ) ) {
					return false;
				}
				$path = substr( $path, strlen( $home_path ) );
			} else {
				$path = ltrim( $path, '/' );
			}

			foreach ( explode( '/', trim( $path, '/' ) ) as $segment ) {
				if ( '.' === $segment || '..' === $segment ) {
					return false;
				}
			}
			return $path;
		}

		/** @return bool */
		private static function query_is_ignored( $query, $patterns ) {
			if ( '' === (string) $query ) {
				return true;
			}

			parse_str( $query, $args );
			if ( empty( $args ) ) {
				return false;
			}

			foreach ( array_keys( $args ) as $key ) {
				$matched = false;
				foreach ( (array) $patterns as $pattern ) {
					if ( '*' === substr( $pattern, -1 ) ) {
						$matched = 0 === strpos( $key, substr( $pattern, 0, -1 ) );
					} else {
						$matched = hash_equals( (string) $pattern, (string) $key );
					}
					if ( $matched ) {
						break;
					}
				}
				if ( ! $matched ) {
					return false;
				}
			}
			return true;
		}

		/** @return bool */
		private static function has_excluded_cookie( $cookie_header, $patterns ) {
			if ( '' === (string) $cookie_header ) {
				return false;
			}

			foreach ( explode( ';', $cookie_header ) as $cookie ) {
				$name = trim( strstr( $cookie, '=', true ) ?: $cookie );
				foreach ( (array) $patterns as $pattern ) {
					if ( '' !== $pattern && 0 === stripos( $name, $pattern ) ) {
						return true;
					}
				}
			}
			return false;
		}

		/** @return bool */
		private static function path_is_excluded( $path, $patterns ) {
			$path = '/' . ltrim( rawurldecode( (string) $path ), '/' );
			foreach ( (array) $patterns as $pattern ) {
				$pattern = '/' . trim( (string) $pattern, '/' );
				if ( '/' !== $pattern && ( $path === $pattern || 0 === strpos( $path, $pattern . '/' ) ) ) {
					return true;
				}
			}
			return false;
		}

		/** @return bool */
		private static function accepts_gzip() {
			return false !== stripos( self::server_value( 'HTTP_ACCEPT_ENCODING' ), 'gzip' );
		}

		/** @return bool */
		private static function is_not_modified( $etag, $modified ) {
			if ( trim( self::server_value( 'HTTP_IF_NONE_MATCH' ) ) === $etag ) {
				return true;
			}
			$modified_since = self::server_value( 'HTTP_IF_MODIFIED_SINCE' );
			if ( '' !== $modified_since ) {
				$since = strtotime( $modified_since );
				return false !== $since && $since >= $modified;
			}
			return false;
		}

		/** @return WP_Filesystem_Direct */
		private static function filesystem() {
			if ( null === self::$filesystem ) {
				if ( ! function_exists( 'wp_parse_url' ) ) {
					require_once ABSPATH . WPINC . '/http.php';
				}
				require_once ABSPATH . WPINC . '/class-wp-error.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
				self::$filesystem = new WP_Filesystem_Direct( false );
			}

			return self::$filesystem;
		}

		/** @return string */
		private static function server_value( $key, $default = '' ) {
			if ( ! isset( $_SERVER[ $key ] ) ) {
				return $default;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- advanced-cache.php loads before WordPress formatting helpers are available.
			$value = (string) $_SERVER[ $key ];
			if ( function_exists( 'sanitize_text_field' ) && function_exists( 'wp_unslash' ) ) {
				return sanitize_text_field( wp_unslash( $value ) );
			}

			return trim( str_replace( "\0", '', stripslashes( $value ) ) );
		}
	}
}
