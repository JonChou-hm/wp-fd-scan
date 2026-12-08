<?php
/**
 * Cleanup Class
 *
 * Handles scheduled cleanup tasks.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

use Notice_Vault\Notices\Notice_Storage;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cleanup Class
 *
 * Manages cleanup cron jobs.
 *
 * @since 1.0.0
 */
class Cleanup {

	/**
	 * Initialize cleanup (register the callback and schedule the event).
	 *
	 * Retained for backward compatibility. Plugin now calls register_hook() and
	 * maybe_schedule() separately so the cron callback is registered outside the
	 * admin context — see register_hook() for why that matters.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init() {
		self::register_hook();
		self::maybe_schedule();
	}

	/**
	 * Register the cron callback.
	 *
	 * MUST run on every request, not just in admin. `wp-cron.php` bootstraps
	 * WordPress without defining WP_ADMIN, so `is_admin()` is false on the real
	 * cron path. If this registration were admin-gated the scheduled event would
	 * fire with no listener, WordPress would mark it complete and reschedule it
	 * forever, and expired notices would never be swept.
	 *
	 * @since 1.0.5
	 * @return void
	 */
	public static function register_hook() {
		add_action( 'notice_vault_cleanup_notices', array( __CLASS__, 'cleanup_expired_notices' ) );
	}

	/**
	 * Schedule the daily cleanup event if it is not scheduled yet.
	 *
	 * Scheduling is a write, and the event is also seeded on activation, so this
	 * only needs to run in admin.
	 *
	 * @since 1.0.5
	 * @return void
	 */
	public static function maybe_schedule() {
		if ( ! wp_next_scheduled( 'notice_vault_cleanup_notices' ) ) {
			wp_schedule_event( time(), 'daily', 'notice_vault_cleanup_notices' );
		}
	}

	/**
	 * Cleanup expired notices.
	 *
	 * Delegates to Notice_Storage for single source of truth. Also calls
	 * Upgrader::maybe_upgrade() first so the cron is safe to run even if
	 * it fires before any admin page has loaded after a plugin update
	 * (e.g. wp.org auto-update). Each migration is gated by a flag,
	 * so subsequent cron runs are no-ops.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function cleanup_expired_notices() {
		Upgrader::maybe_upgrade();
		( new Notice_Storage() )->clean_expired();
	}
}
