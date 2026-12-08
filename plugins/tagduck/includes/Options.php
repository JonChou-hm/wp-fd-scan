<?php
/**
 * Names of every option, transient and user meta key the plugin owns.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Storage keys (all per-site; the plugin never uses *_site_option).
 */
final class Options {

	/** Encrypted API key (autoload no). */
	public const API_KEY = 'tagduck_api_key';

	/** Array of user settings (autoload yes). */
	public const SETTINGS = 'tagduck_settings';

	/** Plugin version for which TagDuck refused the client; blocks only while it equals the running version (autoload yes, read on every admin screen). */
	public const CLIENT_BLOCKED = 'tagduck_client_blocked';

	/** Error code when TagDuck rejected the key / account / site binding (autoload no). */
	public const KEY_REJECTED = 'tagduck_key_rejected';

	/** Installed jobs-table schema version (autoload yes: tiny, read on every admin request). */
	public const DB_VERSION = 'tagduck_db_version';

	/** Output languages from the last successful `/me`: list of `{ code, label }` (autoload no). */
	public const LANGUAGES = 'tagduck_languages';

	/** Pause state of the dispatcher: `{ reason: manual|quota|error, at, available, totalRemaining, message }` (autoload no). */
	public const PAUSED = 'tagduck_paused';

	/** Dispatcher lock: Unix time it was taken; the row is created with INSERT IGNORE so taking it is atomic (autoload no). */
	public const DISPATCH_LOCK = 'tagduck_dispatch_lock';

	/** Prefix of the short per-job / per-import poll locks (row per lock, autoload no; see Queue\\Lock). */
	public const POLL_LOCK_PREFIX = 'tagduck_poll_lock_';

	/** Engine bookkeeping: `{ dispatch_failures, batch_cap }` (autoload no). */
	public const ENGINE = 'tagduck_engine';

	/** Number of images returned to the queue when the API key was replaced or removed; read once by the admin notice (autoload no). */
	public const KEY_CHANGE_NOTICE = 'tagduck_key_change_notice';

	/** One-time admin notice: imports (and their photos) left behind by a key change. Array `{ imports, photos }`. */
	public const KEY_CHANGE_IMPORTS = 'tagduck_key_change_imports';

	/** Transient: Unix time until which background requests wait (rate-limit pacing). */
	public const RATE_WAIT = 'tagduck_rate_wait';

	/** Transient: last failed `/me` result (20 seconds), so screens that read `/me` do not each call a failing API again. */
	public const CONNECTION_FAIL = 'tagduck_connection_fail';

	/** Transient: last `/me` result for display (5 min). */
	public const CONNECTION_CACHE = 'tagduck_connection_cache';

	/** Transient: last `/client-status` result (24 h). */
	public const CLIENT_STATUS = 'tagduck_client_status';

	/** Transient: negative cache after a failed `/client-status` call (holds the plugin version it was set for). */
	public const CLIENT_STATUS_FAIL = 'tagduck_client_status_fail';

	/** User option (per site): settings last used on the Import screen. */
	public const IMPORT_PREFS = 'tagduck_import_prefs';

	/** Transient: the daily sweep of old local imports already ran. */
	public const IMPORT_PURGE = 'tagduck_import_purge';

	/** User meta: latest version whose "update recommended" notice was dismissed. */
	public const DISMISSED_UPDATE = 'tagduck_dismissed_update';

	/** User meta: keys of the upload nudges the person dismissed (array of strings). */
	public const DISMISSED_NUDGES = 'tagduck_dismissed_nudges';

	/** Image ID → product ID map of WooCommerce galleries (transient, dropped when a gallery changes). */
	public const GALLERY_INDEX = 'tagduck_gallery_index';

	/** Set on deactivation (the background actions were cancelled); the next request restarts the queue. */
	public const RESTART = 'tagduck_restart';

	/**
	 * Options (one value per site) removed on uninstall.
	 *
	 * @return string[]
	 */
	public static function all_options(): array {
		return array( self::API_KEY, self::SETTINGS, self::CLIENT_BLOCKED, self::KEY_REJECTED, self::DB_VERSION, self::LANGUAGES, self::PAUSED, self::DISPATCH_LOCK, self::ENGINE, self::KEY_CHANGE_NOTICE, self::KEY_CHANGE_IMPORTS, self::RESTART );
	}

	/**
	 * Transients removed on uninstall.
	 *
	 * @return string[]
	 */
	public static function all_transients(): array {
		return array( self::CONNECTION_CACHE, self::CONNECTION_FAIL, self::CLIENT_STATUS, self::CLIENT_STATUS_FAIL, self::RATE_WAIT, Scheduler::KICK_TRANSIENT, self::GALLERY_INDEX, self::IMPORT_PURGE );
	}
}
