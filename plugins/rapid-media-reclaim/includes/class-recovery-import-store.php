<?php
/**
 * Durable owner-bound import journals and private upload storage.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Journals are non-autoloaded and precede every payload write. */
final class Recovery_Import_Store {
	const PREFIX = 'safe_media_cleaner_import_';
	const ACTIVE = 'safe_media_cleaner_import_active';

	/** Bound private disk inventory, including expired jobs whose cleanup has failed. */
	public static function room(): bool {
		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name<>%s", $wpdb->esc_like( self::PREFIX ) . '%', self::ACTIVE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Current intake quota includes every retained journal.
		return ! $wpdb->last_error && 20 > (int) $count;
	}

	/** Read the live site lease so pre-lock caches cannot authorize a stale mutation. */
	public static function active(): string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::ACTIVE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live ownership lease is never cacheable.
		return $wpdb->last_error ? 'unreadable' : (string) $value;
	}

	/**
	 * Read a bounded, fresh database journal without object instantiation.
	 *
	 * @param string $token Opaque job identifier.
	 */
	public static function read( string $token ): array {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			self::fail();
		}
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s AND LENGTH(option_value)<=%d", self::PREFIX . $token, 16777216 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh bounded durable journal; never a user-provided serialized object.
		$job = is_string( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- This is our own durable journal; objects remain disabled.
		if ( ! is_array( $job ) || ( $job['token'] ?? '' ) !== $token ) {
			self::fail();
		}
		return $job;
	}

	/**
	 * Persist and verify exact state; retries of an unchanged save are allowed.
	 *
	 * @param array $job Complete job state.
	 * @param bool  $create New journal.
	 */
	public static function save( array $job, bool $create = false ): void {
		if ( $create ) {
			$ok = add_option( self::PREFIX . $job['token'], $job, '', false );
			if ( ! $ok ) {
				self::fail();
			}
		} else {
			update_option( self::PREFIX . $job['token'], $job, false );
		}
		if ( self::read( $job['token'] ) !== $job ) {
			self::fail();
		}
	}

	/**
	 * Authenticate every service request, including reads and retries.
	 *
	 * @param string $token Owner-bound job identifier.
	 */
	public static function owned( string $token ): array {
		self::authorize();
		$job = self::read( $token );
		if ( get_current_user_id() !== $job['owner'] || ( empty( $job['confirmed'] ) && $job['expires'] < time() && self::active() !== $token ) ) {
			self::fail();
		}
		return $job;
	}

	/** Require both media upload permission and the plugin capability. */
	public static function authorize(): void {
		if ( ! get_current_user_id() || ! current_user_can( Plugin::capability() ) || ! current_user_can( 'upload_files' ) ) {
			self::fail();
		}
	}

	/**
	 * Bind to the original private location across configuration changes.
	 *
	 * @param array $job Stored job.
	 */
	public static function archive( array $job ): string {
		$root = $job['root'];
		if ( ! is_string( $root ) || ! Storage::local_path( $root ) || ! is_dir( $root ) || ( fileperms( $root ) & 0077 ) || basename( $root ) !== 'import-' . $job['token'] ) {
			self::fail();
		}
		foreach ( array( ABSPATH, WP_CONTENT_DIR, wp_get_upload_dir()['basedir'], $_SERVER['DOCUMENT_ROOT'] ?? '' ) as $public ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Server-owned roots used only to refuse public storage.
			$public = rtrim( (string) ( false !== realpath( (string) $public ) ? realpath( (string) $public ) : $public ), '/' );
			if ( '' !== $public && 0 === strpos( $root . '/', $public . '/' ) ) {
				self::fail();
			}
		}
		$path = $root . '/backup.zip';
		if ( ! Storage::local_path( $path ) ) {
			self::fail();
		}
		return $path;
	}

	/**
	 * Return bounded owned history, always including the active job.
	 *
	 * @return array Raw owner-bound jobs (never sent directly to clients).
	 */
	public static function recent(): array {
		self::authorize();
		global $wpdb;
		$tokens = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 100", $wpdb->esc_like( self::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded job inventory.
		$active = self::active();
		if ( is_string( $active ) && preg_match( '/^[a-f0-9]{48}$/D', $active ) ) {
			array_unshift( $tokens, self::PREFIX . $active );
		}
		$out = array();
		foreach ( array_unique( $tokens ) as $name ) {
			try {
				$job   = self::owned( substr( $name, strlen( self::PREFIX ) ) );
				$out[] = $job;
			} catch ( \RuntimeException $error ) {
				continue;
			}
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Generic authorization/state refusal without paths or tokens.
	 *
	 * @throws \RuntimeException Invalid state.
	 */
	private static function fail(): void {
		throw new \RuntimeException( __( 'Recovery is unavailable, expired, belongs to another user, or its progress could not be saved. Retry from Tools with an authorized account.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded or escaped at presentation.
	}
}
