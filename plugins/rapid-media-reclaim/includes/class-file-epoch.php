<?php
/**
 * Fresh mutation markers for long-running standalone-file review.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Complements byte rechecks; native SQL/filesystem writers are outside WP hooks. */
final class File_Epoch {
	const KEY   = 'safe_media_cleaner_file_epoch';
	const FAULT = 'safe_media_cleaner_file_epoch_fault';
	/**
	 * Register relevant source-change hooks; ordinary reads add no queries.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function init(): void {
		foreach ( array( 'wp_after_insert_post', 'deleted_post', 'created_term', 'edited_term', 'delete_term', 'profile_update', 'user_register', 'deleted_user', 'comment_post', 'edit_comment', 'delete_comment' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'changed' ), 100, 0 ); }
		foreach ( array( 'added', 'updated', 'deleted' ) as $event ) {
			foreach ( array( 'post', 'term', 'user', 'comment' ) as $kind ) {
				add_action(
					$event . '_' . $kind . '_meta',
					static function ( $meta, $id, $key, $value = null ) use ( $event ) {
						if ( 0 === strpos( $key, '_safe_media_cleaner_' ) || in_array( $key, array( '_edit_lock', '_edit_last', 'session_tokens' ), true ) || ( 'deleted' !== $event && is_scalar( $value ) && is_numeric( $value ) ) ) {
							return; }
						self::changed();
					},
					100,
					4
				);
			}
			add_action(
				$event . '_option',
				static function ( $name ) {
					if ( ! in_array( $name, array( 'cron', 'elementor_log' ), true ) && ! preg_match( '/^(?:safe_media_cleaner_|_transient_|_site_transient_)/', $name ) ) {
						self::changed(); }
				},
				100,
				1
			);
		}
	}
	/**
	 * Persist a fresh revision; failed writes invalidate every pending approval.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function changed(): ?string {
		global $wpdb;
		$revision = bin2hex( random_bytes( 16 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A single current revision write per relevant mutation; normal front-end reads and numeric counters incur none.
		$saved = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", self::KEY, $revision, 'no' ) );
		if ( false === $saved ) {
			update_option( self::FAULT, true, false );
			return null;
		}
		return $revision;
	}
	/**
	 * Read the authoritative revision without an option/object-cache shortcut.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function read(): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Review fencing must read the current database value, never an earlier request cache.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::KEY ) );
		if ( $wpdb->last_error || ! is_string( $value ) || ! preg_match( '/^[a-f0-9]{32}$/D', $value ) ) {
			throw new \RuntimeException( 'file_approval_epoch_unavailable' ); }
		return $value;
	}
	/**
	 * Begin a fresh audit rather than reusing a previous marker after failure.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function start(): string {
		$revision = self::changed();
		if ( ! $revision || self::read() !== $revision ) {
			throw new \RuntimeException( 'file_approval_epoch_unavailable' );
		}
		delete_option( self::FAULT );
		if ( ! self::matches( $revision ) ) {
			throw new \RuntimeException( 'file_approval_epoch_unavailable' );
		}
		return $revision;
	}
	/**
	 * Verify a revision and any recorded persistence fault.
	 *
	 * @param string $revision Expected marker.
	 * @return bool Still current.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function matches( string $revision ): bool {
		wp_cache_delete( self::FAULT, 'options' );
		return ! get_option( self::FAULT, false ) && hash_equals( $revision, self::read() );
	}
}
