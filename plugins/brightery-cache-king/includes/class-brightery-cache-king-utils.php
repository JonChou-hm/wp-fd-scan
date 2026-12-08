<?php
/**
 * Shared filesystem and request helpers.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Utils {
	const OPTION_SETTINGS       = 'brightery_cache_king_settings';
	const OPTION_VERSION        = 'brightery_cache_king_version';
	const OPTION_LAST_PURGE     = 'brightery_cache_king_last_purge';
	const OPTION_SETUP_MESSAGES = 'brightery_cache_king_setup_messages';
	const OPTION_OWNS_WP_CACHE  = 'brightery_cache_king_owns_wp_cache_constant';
	const OPTION_WARM_TOKEN     = 'brightery_cache_king_warm_token';
	const OPTION_WARM_QUEUE     = 'brightery_cache_king_warm_queue';
	const OPTION_WARM_PROGRESS  = 'brightery_cache_king_warm_progress';

	/** @var WP_Filesystem_Direct|null */
	private static $filesystem;

	/**
	 * Return the WordPress filesystem adapter used for plugin-owned cache files.
	 *
	 * @return WP_Filesystem_Direct
	 */
	public static function filesystem() {
		if ( null === self::$filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			self::$filesystem = new WP_Filesystem_Direct( false );
		}

		return self::$filesystem;
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'             => 1,
			'auto_purge'          => 1,
			'gzip'               => 1,
			'direct_delivery'     => 1,
			'browser_ttl'         => 300,
			'excluded_paths'      => "/cart/\n/checkout/\n/my-account/\n/wc-api/\n/edd-api/",
			'ignored_query_args'  => "utm_*\ngclid\nfbclid\nmsclkid\ndclid\n_ga\n_gl",
			'excluded_cookies'     => "wordpress_logged_in_\nwordpress_sec_\nwp-postpass_\ncomment_author_\nwoocommerce_items_in_cart\nwoocommerce_cart_hash\nwp_woocommerce_session_\nPHPSESSID",
		);
	}

	/**
	 * Return sanitized settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings() {
		$settings = get_option( self::OPTION_SETTINGS, array() );
		$settings = is_array( $settings ) ? $settings : array();

		return self::sanitize_settings( wp_parse_args( $settings, self::defaults() ) );
	}

	/**
	 * Sanitize settings before they are written or exported to the drop-in.
	 *
	 * @param array<string,mixed> $settings Raw settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize_settings( $settings ) {
		$defaults = self::defaults();
		$settings = wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );

		return array(
			'enabled'            => empty( $settings['enabled'] ) ? 0 : 1,
			'auto_purge'         => empty( $settings['auto_purge'] ) ? 0 : 1,
			'gzip'               => empty( $settings['gzip'] ) ? 0 : 1,
			'direct_delivery'    => empty( $settings['direct_delivery'] ) ? 0 : 1,
			'browser_ttl'        => max( 0, min( DAY_IN_SECONDS, absint( $settings['browser_ttl'] ) ) ),
			'excluded_paths'     => self::sanitize_lines( $settings['excluded_paths'] ),
			'ignored_query_args' => self::sanitize_lines( $settings['ignored_query_args'] ),
			'excluded_cookies'   => self::sanitize_lines( $settings['excluded_cookies'] ),
		);
	}

	/**
	 * Normalize newline-separated settings.
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	private static function sanitize_lines( $value ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
		$clean = array();

		foreach ( $lines as $line ) {
			$line = trim( wp_strip_all_tags( $line ) );
			if ( '' !== $line && strlen( $line ) <= 200 ) {
				$clean[] = $line;
			}
		}

		return implode( "\n", array_values( array_unique( $clean ) ) );
	}

	/**
	 * Convert newline-separated values to an array.
	 *
	 * @param string $value Newline-separated values.
	 * @return string[]
	 */
	public static function lines( $value ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Cache root.
	 *
	 * @return string
	 */
	public static function cache_root() {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/brightery-cache-king';
	}

	/**
	 * Static page cache root.
	 *
	 * @return string
	 */
	public static function pages_root() {
		return self::cache_root() . '/pages';
	}

	/**
	 * Drop-in configuration file.
	 *
	 * @return string
	 */
	public static function config_file() {
		return self::cache_root() . '/config.php';
	}

	/**
	 * Normalize a host for use as a cache directory.
	 *
	 * @param string $host Host header or URL host.
	 * @return string
	 */
	public static function normalize_host( $host ) {
		$host = strtolower( preg_replace( '/:\d+$/', '', trim( (string) $host ) ) );
		return preg_match( '/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[a-f0-9:]+\])$/i', $host ) ? $host : '';
	}

	/**
	 * Map a URL path to its static cache file while preserving slash canonicalization.
	 *
	 * @param string $path      Request path.
	 * @param string $home_path Site home path.
	 * @param string $host      Site host.
	 * @return string|false
	 */
	public static function cache_file_for_request( $path, $home_path, $host ) {
		$host = self::normalize_host( $host );
		if ( '' === $host ) {
			return false;
		}

		$relative = self::relative_request_path( $path, $home_path );
		if ( false === $relative ) {
			return false;
		}

		$base = self::pages_root() . '/' . $host;
		if ( '' === $relative ) {
			return $base . '/index.html';
		}

		if ( '/' === substr( $relative, -1 ) ) {
			return $base . '/' . rtrim( $relative, '/' ) . '/index.html';
		}

		return $base . '/' . $relative . '.html';
	}

	/**
	 * Convert a request path to a safe path relative to the site's home URL.
	 *
	 * @param string $path      Request path.
	 * @param string $home_path Site home path.
	 * @return string|false
	 */
	public static function relative_request_path( $path, $home_path ) {
		$path = rawurldecode( (string) $path );
		if ( false !== strpos( $path, "\0" ) || false !== strpos( $path, '\\' ) ) {
			return false;
		}

		$path      = '/' . ltrim( preg_replace( '#/+#', '/', $path ), '/' );
		$home_path = '/' . trim( (string) $home_path, '/' );
		$home_path = '/' === $home_path ? '/' : trailingslashit( $home_path );

		if ( '/' !== $home_path ) {
			$home_without_slash = untrailingslashit( $home_path );
			if ( $path === $home_without_slash ) {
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

	/**
	 * Atomically write a file, creating its parent directory when needed.
	 *
	 * @param string $file    Destination.
	 * @param string $content Contents.
	 * @return bool
	 */
	public static function atomic_write( $file, $content ) {
		$directory = dirname( $file );
		if ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) {
			return false;
		}

		$filesystem = self::filesystem();
		$temp = $file . '.' . wp_generate_password( 8, false, false ) . '.tmp';
		if ( ! $filesystem->put_contents( $temp, $content, 0644 ) ) {
			return false;
		}

		if ( ! $filesystem->move( $temp, $file, true ) ) {
			$filesystem->delete( $temp, false, 'f' );
			return false;
		}

		return true;
	}

	/**
	 * Delete a directory's contents without following symbolic links.
	 *
	 * @param string $directory Directory to empty.
	 * @param bool   $remove_root Remove the directory itself.
	 * @return bool
	 */
	public static function delete_tree( $directory, $remove_root = false ) {
		$root = self::cache_root();
		if ( ! is_dir( $directory ) ) {
			return true;
		}

		$real_directory = realpath( $directory );
		$real_root      = realpath( $root );
		$inside_root = false !== $real_directory && false !== $real_root
			&& ( $real_directory === $real_root || 0 === strpos( $real_directory, $real_root . DIRECTORY_SEPARATOR ) );
		if ( ! $inside_root ) {
			return false;
		}

		$filesystem = self::filesystem();
		$items      = new FilesystemIterator( $real_directory, FilesystemIterator::SKIP_DOTS );
		foreach ( $items as $item ) {
			$path = $item->getPathname();
			if ( $item->isLink() || $item->isFile() ) {
				$filesystem->delete( $path, false, 'f' );
			} elseif ( $item->isDir() ) {
				self::delete_tree( $path, true );
			}
		}

		return ! $remove_root || $filesystem->delete( $real_directory, false, 'd' );
	}

	/**
	 * Count cached HTML files and their disk usage.
	 *
	 * @return array{files:int,bytes:int}
	 */
	public static function cache_stats() {
		$root  = self::pages_root();
		$stats = array( 'files' => 0, 'bytes' => 0 );

		if ( ! is_dir( $root ) ) {
			return $stats;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$stats['bytes'] += $file->getSize();
				if ( '.html' === substr( $file->getFilename(), -5 ) ) {
					++$stats['files'];
				}
			}
		}

		return $stats;
	}

	/**
	 * Current site's host and home path.
	 *
	 * @return array{host:string,path:string}
	 */
	public static function current_site() {
		$parts = wp_parse_url( home_url( '/' ) );
		$path  = isset( $parts['path'] ) ? '/' . trim( $parts['path'], '/' ) : '/';
		return array(
			'host' => isset( $parts['host'] ) ? self::normalize_host( $parts['host'] ) : '',
			'path' => '/' === $path ? '/' : $path . '/',
		);
	}

	/**
	 * Current site's cached homepage filename.
	 *
	 * @return string|false
	 */
	public static function home_cache_file() {
		$site = self::current_site();
		return self::cache_file_for_request( $site['path'], $site['path'], $site['host'] );
	}
}
