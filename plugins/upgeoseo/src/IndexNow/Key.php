<?php
/**
 * The IndexNow key and its key file.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the site's IndexNow key and serves it at /{key}.txt, or at /?upgeoseo_indexnow_key={key} with plain
 * permalinks. Nothing is written to the site's root. Any other key gets WordPress's normal 404.
 */
final class Key {

	/**
	 * Option holding the key.
	 */
	const OPTION = 'upgeoseo_indexnow_key';

	/**
	 * Query variable the rewrite rule fills.
	 */
	const QUERY_VAR = 'upgeoseo_indexnow_key';

	/**
	 * The rewrite rule's pattern.
	 */
	const RULE = '^([a-z0-9]{32})\.txt$';

	/**
	 * Option recording the plugin version that last flushed the rewrite rules because the rule was missing.
	 */
	const FLUSHED_OPTION = 'upgeoseo_rewrite_flushed';

	/**
	 * Registers the rewrite rule, the query variable and the key-file response.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add_rewrite_rule' ) );
		add_action( 'init', array( self::class, 'ensure_rewrite_rule' ), 99 );
		add_filter( 'query_vars', array( self::class, 'add_query_var' ) );
		add_action( 'template_redirect', array( self::class, 'maybe_serve' ), 0 );
	}

	/**
	 * The rule never changes with the key, so rewrite rules are flushed on activation and deactivation, and by
	 * ensure_rewrite_rule() when the stored rules lack it.
	 */
	public static function add_rewrite_rule(): void {
		add_rewrite_rule( self::RULE, 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Flushes the rewrite rules when pretty permalinks are on and the stored rules lack the key-file rule, as after
	 * an update from a version without it, which runs no activation hook. It flushes at most once per plugin
	 * version, so a plugin that strips the rule cannot make every request flush.
	 */
	public static function ensure_rewrite_rule(): void {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || ! $rules || isset( $rules[ self::RULE ] ) ) {
			return;
		}
		if ( UPGEOSEO_VERSION === get_option( self::FLUSHED_OPTION ) ) {
			return;
		}
		update_option( self::FLUSHED_OPTION, UPGEOSEO_VERSION, false );
		flush_rewrite_rules( false );
	}

	/**
	 * Adds the query variable.
	 *
	 * @param string[] $vars Public query variables.
	 * @return string[]
	 */
	public static function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * The stored key, created when missing or malformed.
	 */
	public static function get(): string {
		$key = get_option( self::OPTION );
		if ( is_string( $key ) && self::is_valid( $key ) ) {
			return $key;
		}
		return self::regenerate();
	}

	/**
	 * Stores a new random key and returns it.
	 */
	public static function regenerate(): string {
		$key = strtolower( wp_generate_password( 32, false, false ) );
		update_option( self::OPTION, $key, false );
		return $key;
	}

	/**
	 * Whether a string has the key's shape: 32 lowercase letters and digits.
	 *
	 * @param string $key Candidate key.
	 */
	public static function is_valid( string $key ): bool {
		return 1 === preg_match( '/^[a-z0-9]{32}$/', $key );
	}

	/**
	 * The key file's URL: /{key}.txt with pretty permalinks, the query-variable form otherwise.
	 */
	public static function url(): string {
		$key = self::get();
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/' . $key . '.txt' );
		}
		return add_query_arg( self::QUERY_VAR, $key, home_url( '/' ) );
	}

	/**
	 * The key file's body when the current request asks for this site's key; null otherwise.
	 */
	public static function response_for_request(): ?string {
		$requested = get_query_var( self::QUERY_VAR );
		if ( ! is_string( $requested ) || '' === $requested ) {
			return null;
		}
		$key = get_option( self::OPTION );
		return ( is_string( $key ) && self::is_valid( $key ) && hash_equals( $key, $requested ) ) ? $key : null;
	}

	/**
	 * Answers a key-file request with the key as plain text. A request for any other key gets a 404, as it would
	 * without the plugin.
	 */
	public static function maybe_serve(): void {
		$requested = get_query_var( self::QUERY_VAR );
		if ( ! is_string( $requested ) || '' === $requested ) {
			return;
		}
		$body = self::response_for_request();
		if ( null === $body ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo esc_html( $body );
		exit;
	}
}
