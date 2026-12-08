<?php
/**
 * Maps local uploads URLs to a remote uploads directory.
 *
 * @package RemoteMediaBridge
 */

namespace RemoteMediaBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Maps eligible local uploads URLs to the remote source.
 *
 * @package RemoteMediaBridge
 */
final class UrlMapper {

	/**
	 * Whether remote mapping is enabled.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * Configured remote uploads base URL.
	 *
	 * @var string
	 */
	private $remote_base_url;

	/**
	 * Whether existing local files take precedence.
	 *
	 * @var bool
	 */
	private $prefer_local;

	/**
	 * Current site uploads base URL.
	 *
	 * @var string
	 */
	private $local_base_url;

	/**
	 * Current site uploads filesystem path.
	 *
	 * @var string
	 */
	private $local_base_path;

	/**
	 * Path portion of the current uploads URL.
	 *
	 * @var string
	 */
	private $local_uploads_path;

	/**
	 * Create the URL mapper for the current uploads directory.
	 *
	 * @param array{enabled: bool, remote_url: string, prefer_local: bool} $settings Settings.
	 */
	public function __construct( array $settings ) {
		$uploads = wp_upload_dir( null, false );

		$this->enabled            = ! empty( $settings['enabled'] );
		$this->remote_base_url    = untrailingslashit( (string) $settings['remote_url'] );
		$this->prefer_local       = ! empty( $settings['prefer_local'] );
		$this->local_base_url     = untrailingslashit( (string) $uploads['baseurl'] );
		$this->local_base_path    = untrailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) );
		$this->local_uploads_path = untrailingslashit( (string) wp_parse_url( $this->local_base_url, PHP_URL_PATH ) );
	}

	/**
	 * Rewrite one local uploads URL when remote delivery is applicable.
	 *
	 * @param mixed $url URL.
	 * @return mixed
	 */
	public function map_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || ! $this->is_ready() ) {
			return $url;
		}

		if ( 0 === strpos( $url, $this->remote_base_url . '/' ) ) {
			$remote_relative = substr( $url, strlen( $this->remote_base_url ) + 1 );

			if ( $this->prefer_local && $this->local_file_exists( $remote_relative ) ) {
				return $this->local_base_url . '/' . ltrim( $remote_relative, '/' );
			}

			return $url;
		}

		if ( $url === $this->remote_base_url ) {
			return $url;
		}

		$relative = $this->relative_upload_path( $url );

		if ( null === $relative || '' === $relative ) {
			return $url;
		}

		if ( $this->prefer_local && $this->local_file_exists( $relative ) ) {
			return $url;
		}

		return $this->remote_base_url . '/' . ltrim( $relative, '/' );
	}

	/**
	 * Rewrite URLs inside an HTML/text value, including JSON-escaped URLs.
	 *
	 * @param mixed $content Content.
	 * @return mixed
	 */
	public function map_content( $content ) {
		if ( ! is_string( $content ) || '' === $content || ! $this->is_ready() ) {
			return $content;
		}

		$uploads_path = preg_quote( $this->local_uploads_path, '~' );

		$content = preg_replace_callback(
			'~(?:https?:)?//[^\s"\'<>]+?' . $uploads_path . '/[^\s"\'<>),\]}]+|(?<![A-Za-z0-9])' . $uploads_path . '/[^\s"\'<>),\]}]+~i',
			function ( $matches ) {
				return $this->map_url( $matches[0] );
			},
			$content
		);

		$escaped_path = str_replace( '/', '\\/', $this->local_uploads_path );

		return preg_replace_callback(
			'~https?:\\\\/\\\\/[^\s"\'<>]+?' . preg_quote( $escaped_path, '~' ) . '\\\\/[^\s"\'<>]+~i',
			function ( $matches ) {
				$plain  = str_replace( '\\/', '/', $matches[0] );
				$mapped = $this->map_url( $plain );

				return str_replace( '/', '\\/', $mapped );
			},
			$content
		);
	}

	/**
	 * Rewrite a srcset attribute while preserving descriptors.
	 *
	 * @param mixed $srcset Srcset string.
	 * @return mixed
	 */
	public function map_srcset_string( $srcset ) {
		if ( ! is_string( $srcset ) || '' === $srcset ) {
			return $srcset;
		}

		$candidates = array_map( 'trim', explode( ',', $srcset ) );

		foreach ( $candidates as &$candidate ) {
			if ( preg_match( '/^(\S+)(\s+.+)?$/', $candidate, $parts ) ) {
				$candidate = $this->map_url( $parts[1] ) . ( isset( $parts[2] ) ? $parts[2] : '' );
			}
		}
		unset( $candidate );

		return implode( ', ', $candidates );
	}

	/**
	 * Determine whether URL mapping is active.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return $this->enabled && '' !== $this->remote_base_url && '' !== $this->local_uploads_path;
	}

	/**
	 * Return the remote origin for a browser preconnect hint.
	 *
	 * @return string
	 */
	public function remote_origin() {
		if ( ! $this->is_ready() ) {
			return '';
		}

		$scheme = wp_parse_url( $this->remote_base_url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $this->remote_base_url, PHP_URL_HOST );
		$port   = wp_parse_url( $this->remote_base_url, PHP_URL_PORT );

		if ( ! $scheme || ! $host ) {
			return '';
		}

		return $scheme . '://' . $host . ( $port ? ':' . $port : '' );
	}

	/**
	 * Extract uploads-relative path from a local site URL.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	private function relative_upload_path( $url ) {
		$decoded_url = $url;
		$base_prefix = $this->local_base_url . '/';

		if ( 0 === strpos( $decoded_url, $base_prefix ) ) {
			return substr( $decoded_url, strlen( $base_prefix ) );
		}

		$parts = wp_parse_url( $decoded_url );

		if ( false === $parts || empty( $parts['path'] ) ) {
			return null;
		}

		$path          = (string) $parts['path'];
		$uploads_start = $this->local_uploads_path . '/';

		if ( 0 !== strpos( $path, $uploads_start ) ) {
			return null;
		}

		if ( ! empty( $parts['host'] ) && ! $this->is_local_host( $parts['host'] ) ) {
			return null;
		}

		$relative = substr( $path, strlen( $uploads_start ) );

		if ( isset( $parts['query'] ) ) {
			$relative .= '?' . $parts['query'];
		}

		if ( isset( $parts['fragment'] ) ) {
			$relative .= '#' . $parts['fragment'];
		}

		return $relative;
	}

	/**
	 * Check whether a URL host belongs to the current WordPress installation.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private function is_local_host( $host ) {
		$hosts = array_filter(
			array(
				wp_parse_url( home_url(), PHP_URL_HOST ),
				wp_parse_url( site_url(), PHP_URL_HOST ),
				wp_parse_url( $this->local_base_url, PHP_URL_HOST ),
			)
		);

		return in_array( strtolower( $host ), array_map( 'strtolower', $hosts ), true );
	}

	/**
	 * Check a relative uploads path on local disk without making network calls.
	 *
	 * @param string $relative Relative path, possibly with query/fragment.
	 * @return bool
	 */
	private function local_file_exists( $relative ) {
		$path = (string) wp_parse_url( '/' . ltrim( $relative, '/' ), PHP_URL_PATH );
		$path = rawurldecode( $path );

		if ( '' === $path || false !== strpos( $path, '../' ) || false !== strpos( $path, "\0" ) ) {
			return false;
		}

		return file_exists( $this->local_base_path . '/' . ltrim( wp_normalize_path( $path ), '/' ) );
	}
}
