<?php
/**
 * WordPress cron coordination for bounded cache cleanup.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use Throwable;
use WP_Upgrader;

/**
 * Registers one recurring event, a resumable cursor, and a concurrency lock.
 */
final class CleanupController {

	public const HOOK     = 'basil_cache_cleanup';
	public const SCHEDULE = 'basil_cache_15_minutes';

	private const CURSOR_OPTION = 'basil_cache_cleanup_cursor_v1';
	private const LOCK_NAME     = 'basil_cache_cleanup_v1';
	private const INTERVAL      = 900;

	/**
	 * Create the cleanup controller.
	 *
	 * @param CleanupService $cleanup Bounded owned-cache cleanup service.
	 */
	public function __construct( private readonly CleanupService $cleanup ) {
	}

	/**
	 * Register the interval and callback without scheduling during plugin load.
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) );
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Add Basil's single 15-minute recurrence.
	 *
	 * @param array<string, array<string, int|string>> $schedules Existing schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public function add_schedule( array $schedules ): array {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 900,
			'display'  => __( 'Every 15 minutes (Basil)', 'basil' ),
		);

		return $schedules;
	}

	/**
	 * Schedule exactly one recurring event, normally during activation.
	 */
	public function schedule(): bool {
		if ( false !== wp_next_scheduled( self::HOOK ) ) {
			return true;
		}

		$result = wp_schedule_event(
			time() + self::INTERVAL,
			self::SCHEDULE,
			self::HOOK,
			array(),
			true
		);

		return true === $result;
	}

	/**
	 * Remove every Basil cleanup event, normally during deactivation.
	 */
	public function unschedule(): bool {
		return false !== wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Remove private continuation and lock state without touching cache content.
	 */
	public function clear_state(): bool {
		$cursor_removed = $this->delete_option_if_present( self::CURSOR_OPTION );
		$lock_removed   = $this->delete_option_if_present( self::LOCK_NAME . '.lock' );

		return $cursor_removed && $lock_removed;
	}

	/**
	 * Run one locked cleanup batch and persist only a validated cursor.
	 */
	public function run(): void {
		if ( ! $this->acquire_lock() ) {
			return;
		}

		try {
			$cursor = $this->stored_cursor();
			$result = $this->cleanup->run( CleanupService::MAX_BATCH, time(), $cursor );
			$this->persist_cursor( $result['cursor'] );
		} catch ( Throwable ) {
			return;
		} finally {
			WP_Upgrader::release_lock( self::LOCK_NAME );
		}
	}

	/**
	 * Load and acquire WordPress's atomic maintenance lock.
	 */
	private function acquire_lock(): bool {
		// The named lock is Basil's option; this does not run an upgrader operation.
		// See https://developer.wordpress.org/reference/classes/wp_upgrader/create_lock/.
		if ( ! class_exists( WP_Upgrader::class, false ) ) {
			$file = ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if ( ! is_readable( $file ) || false === include_once $file ) {
				return false;
			}
		}

		return class_exists( WP_Upgrader::class, false )
			&& WP_Upgrader::create_lock( self::LOCK_NAME, self::INTERVAL );
	}

	/**
	 * Return only a canonical active-entry shard cursor.
	 */
	private function stored_cursor(): ?string {
		$cursor = get_option( self::CURSOR_OPTION, null );

		return is_string( $cursor )
			&& 1 === preg_match( '/\A[0-9a-f]{2}:[0-9a-f]{64}\z/D', $cursor )
			? $cursor
			: null;
	}

	/**
	 * Persist a continuation cursor as a non-autoloaded private option.
	 *
	 * @param string|null $cursor Validated continuation cursor or null.
	 */
	private function persist_cursor( ?string $cursor ): void {
		$current = get_option( self::CURSOR_OPTION, null );
		if ( null === $cursor ) {
			if ( null !== $current ) {
				delete_option( self::CURSOR_OPTION );
			}

			return;
		}

		if ( $cursor === $current ) {
			return;
		}

		if ( null === $current ) {
			add_option( self::CURSOR_OPTION, $cursor, '', false );

			return;
		}

		update_option( self::CURSOR_OPTION, $cursor, false );
	}

	/**
	 * Delete one private option while treating an already absent option as success.
	 *
	 * @param string $name Exact Basil-owned option name.
	 */
	private function delete_option_if_present( string $name ): bool {
		if ( null === get_option( $name, null ) ) {
			return true;
		}

		return delete_option( $name );
	}
}
