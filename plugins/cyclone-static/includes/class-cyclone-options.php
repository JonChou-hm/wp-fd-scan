<?php
defined( 'ABSPATH' ) || exit;

/**
 * Centralized options management.
 * All settings stored under a single option key to minimize DB overhead.
 */
class Cyclone_Options {

	const OPTION_KEY = 'cyclone_static_options';

	private static $defaults = [
		'enabled'             => true,
		'cache_dir'           => '',        // empty = auto (WP_CONTENT_DIR/cyclone-static)
		'excluded_patterns'   => [],        // array of URL path prefixes
		'cron_interval'       => 30,        // seconds between queue processing (30s handles 4000+ pages in ~2hrs at batch 20)
		'cron_batch_size'     => 2,         // items per cron run
		'cron_throttle_ms'    => 500,       // ms delay between items in a batch
		'include_categories'  => false,
		'include_tags'        => false,
		'cdn_provider'        => 'none',
		'loopback_url'        => '',        // override fetch base URL
		'force_http_loopback' => false,     // use http:// for loopback fetches
		'block_xmlrpc'        => true,      // add xmlrpc.php block to .htaccess
		'custom_headers'      => [],        // extra HTTP headers for fetcher
		'disk_warn_pct'       => 20,        // % free disk remaining — show caution (yellow)
		'disk_critical_pct'   => 10,        // % free disk remaining — show critical (red)
	];

	public static function get( string $key, $default = null ) {
		$options = (array) get_option( self::OPTION_KEY, [] );
		if ( array_key_exists( $key, $options ) ) {
			return $options[ $key ];
		}
		if ( $default !== null ) {
			return $default;
		}
		return self::$defaults[ $key ] ?? null;
	}

	public static function set( string $key, $value ): void {
		$options         = (array) get_option( self::OPTION_KEY, [] );
		$options[ $key ] = $value;
		update_option( self::OPTION_KEY, $options );
	}

	public static function set_all( array $data ): void {
		$options = (array) get_option( self::OPTION_KEY, [] );
		update_option( self::OPTION_KEY, array_merge( $options, $data ) );
	}

	public static function get_all(): array {
		$opts = array_merge( self::$defaults, (array) get_option( self::OPTION_KEY, [] ) );
		$opts['cron_batch_size'] = min( (int) $opts['cron_batch_size'], Cyclone_License::get_batch_limit() );
		return $opts;
	}

	public static function get_cache_dir(): string {
		$dir = self::get( 'cache_dir', '' );
		if ( empty( $dir ) ) {
			$upload_dir = wp_upload_dir();
			return $upload_dir['basedir'] . '/' . CYCLONE_CACHE_DEFAULT_SUBDIR;
		}
		return rtrim( $dir, '/\\' );
	}

	public static function is_enabled(): bool {
		return (bool) self::get( 'enabled', true );
	}

	public static function delete_all(): void {
		delete_option( self::OPTION_KEY );
	}
}
