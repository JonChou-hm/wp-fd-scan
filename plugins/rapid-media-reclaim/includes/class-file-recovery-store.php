<?php
/**
 * Non-expiring, raw JSON journals for standalone file recovery.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** The journal precedes every private payload; it is never a transient or lease. */
final class File_Recovery_Store {
	const PREFIX = 'safe_media_cleaner_file_recovery_';

	/**
	 * Fresh bounded read without option-cache authorization or object decoding.
	 *
	 * @param string $token Opaque record identifier.
	 * @return array Valid journal.
	 * @throws \RuntimeException Missing/corrupt journal or failed database read.
	 */
	public static function read( string $token ): array {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			throw new \RuntimeException( 'file_recovery_token_invalid' ); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Recovery reads must be fresh and bounded; option value is JSON, never unserialized.
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(option_value)<=65536,option_value,NULL) FROM {$wpdb->options} WHERE option_name=%s", self::PREFIX . $token ) );
		$value = is_string( $raw ) ? json_decode( $raw, true, 8 ) : null;
		if ( $wpdb->last_error || ! is_array( $value ) || ( $value['token'] ?? null ) !== $token ) {
			throw new \RuntimeException( 'file_recovery_journal_unavailable' ); }
		return File_Recovery_Manifest::validate( $value );
	}

	/**
	 * Save exact JSON and reread it before acknowledging any state transition.
	 *
	 * @param array $job Journal.
	 * @param bool  $create Require a new key.
	 * @throws \RuntimeException Failed or unverified persistence.
	 */
	public static function save( array $job, bool $create = false ): void {
		File_Recovery_Manifest::validate( $job );
		$json = wp_json_encode( $job );
		if ( ! is_string( $json ) || strlen( $json ) > 65536 ) {
			throw new \RuntimeException( 'file_recovery_manifest_invalid' ); }
		if ( $create ) {
			if ( ! add_option( self::PREFIX . $job['token'], $json, '', false ) ) {
				throw new \RuntimeException( 'file_recovery_journal_write_failed' ); }
		} else {
			update_option( self::PREFIX . $job['token'], $json, false ); }
		if ( self::read( $job['token'] ) !== $job ) {
			throw new \RuntimeException( 'file_recovery_journal_write_failed' ); }
	}

	/**
	 * Bounded administrative inventory; a continuation is mandatory when capped.
	 *
	 * @param string $after Last option name, internal cursor.
	 * @return array At most fifty owned site keys.
	 * @throws \RuntimeException Database failure.
	 */
	public static function names( string $after = '' ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Streaming recovery preflight; no whole-library PHP array or option hydration.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name>%s ORDER BY option_name LIMIT 50", $wpdb->esc_like( self::PREFIX ) . '%', $after ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'file_recovery_journal_unavailable' ); }
		return $names;
	}
}
