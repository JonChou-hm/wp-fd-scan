<?php
/**
 * Activation routine.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting;

use OddevenLeadRouting\Admin\DeadLetterAlert;
use OddevenLeadRouting\Admin\Notices;
use OddevenLeadRouting\Data\Migrations;
use OddevenLeadRouting\Data\Schema;
use OddevenLeadRouting\Security\Capabilities;
use OddevenLeadRouting\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when the plugin is activated.
 *
 * Creates or migrates the tables, syncs capabilities and seeds defaults.
 *
 * The defaults are deliberate product positions, not conveniences, and every one is
 * argued in DEFAULTS.md. Two of them are the opposite of what integration plugins
 * usually ship:
 *
 * - **Payload logging is off.** Form payloads are the site visitor's personal data,
 *   not diagnostic exhaust. Retaining them is opt-in.
 * - **Uninstall removes data.** Leaving a site's tables and credentials behind after
 *   the user deleted the plugin is data retention nobody consented to. The opt-out is
 *   on the settings screen, and uninstall writes a configuration snapshot first.
 *
 * Network activation on multisite is not supported in the MVP; this sets up the
 * current site only.
 */
final class Activator {

	/**
	 * Option controlling whether raw payloads are retained.
	 */
	public const OPTION_LOG_PAYLOADS = 'lbsf_log_payloads';

	/**
	 * Option holding the retention window, in days, for submissions and logs.
	 */
	public const OPTION_RETENTION_DAYS = 'lbsf_retention_days';

	/**
	 * Option holding the retention window, in days, for retained payloads.
	 */
	public const OPTION_PAYLOAD_RETENTION_DAYS = 'lbsf_payload_retention_days';

	/**
	 * Option controlling whether the daily retention purge runs.
	 */
	public const OPTION_PURGE_ENABLED = 'lbsf_purge_enabled';

	/**
	 * Option controlling whether uninstall destroys the plugin's data.
	 */
	public const OPTION_DELETE_DATA_ON_UNINSTALL = 'lbsf_delete_data_on_uninstall';

	/**
	 * Default retention window in days, applied to submissions, logs and payloads.
	 */
	public const DEFAULT_RETENTION_DAYS = 30;

	/**
	 * Activate the plugin.
	 *
	 * @return void
	 */
	public static function activate(): void {
		// maybe_run() covers the fresh install too: with no recorded version every
		// step is skipped and dbDelta creates the current schema directly.
		Migrations::maybe_run();

		if ( Schema::needs_upgrade() ) {
			// The lock was held by a concurrent request, or a step bailed. Get the
			// tables in place regardless; the migration is re-runnable.
			Schema::install();
		}

		self::ensure_baseline();

		// The retention policy is only a policy if something enforces it on a clock.
		// Scheduling is idempotent and cheap, and the sweep itself is a no-op while
		// lbsf_purge_enabled is off, so it is safe to ensure on every activation.
		Plugin::instance()->scheduler()->ensure_retention_sweep();

		// The global notice is owed once, at activation, and is dismissible for good.
		// Everything after that is a status region on our own screens and a Site
		// Health test, neither of which interrupts anyone.
		update_option( Notices::OPTION_PENDING, 1, false );
	}

	/**
	 * The state the plugin needs true whether or not activation ever ran.
	 *
	 * The activation hook is not guaranteed to fire. A plugin updated by file copy
	 * never fires it, and neither does one whose bootstrap bailed out before
	 * registering the hook -- which is exactly what happens on a host with no sodium
	 * extension, since the guard clause returns above `register_activation_hook()`.
	 *
	 * That case is the reason this exists. WordPress records such a plugin as active
	 * while none of its activation work has happened; enable sodium later and the
	 * plugin boots, the migration on `admin_init` builds its tables, and an
	 * administrator is then told they do not have permission to view their own
	 * screens -- because the capabilities were never granted and nothing was ever
	 * going to grant them. Deactivating and reactivating fixes it, which is not a
	 * thing anybody would guess.
	 *
	 * Both halves are idempotent: `Capabilities::add()` checks `has_cap()` before
	 * writing, and `add_option()` will not overwrite an option that exists. So this
	 * is cheap to call on every admin request and writes nothing once satisfied.
	 *
	 * @return void
	 */
	public static function ensure_baseline(): void {
		Capabilities::add();
		self::add_default_options();
	}

	/**
	 * Write the shipped defaults, without disturbing an existing choice.
	 *
	 * @return void
	 */
	private static function add_default_options(): void {
		add_option( Plugin::OPTION_LOG_LEVEL, Logger::LEVEL_INFO );

		// Off, and it stays off until an administrator turns it on: payloads are the
		// visitor's personal data, and we cannot consent on their behalf.
		add_option( self::OPTION_LOG_PAYLOADS, 0 );

		// Off, like every other thing that sends mail on someone's behalf. A plugin
		// that starts emailing on activation has decided something for the site owner
		// that was theirs to decide.
		add_option( DeadLetterAlert::OPTION_ENABLED, 0 );
		add_option( DeadLetterAlert::OPTION_RECIPIENT, get_option( 'admin_email', '' ) );

		add_option( self::OPTION_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS );
		add_option( self::OPTION_PAYLOAD_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS );

		// Enabled by default. Retention that only runs when someone remembers to
		// enable it is not retention.
		add_option( self::OPTION_PURGE_ENABLED, 1 );

		// On by default. Deleting the plugin is an instruction to remove it, and
		// silently keeping a site's leads and encrypted credentials afterwards is
		// retention nobody asked for. Mitigations: the opt-out lives on the settings
		// screen, changing it needs lbsf_uninstall, the confirmation states the row
		// counts, and uninstall writes a secret-free configuration snapshot first.
		add_option( self::OPTION_DELETE_DATA_ON_UNINSTALL, 1 );
	}
}
