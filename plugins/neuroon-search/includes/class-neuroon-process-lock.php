<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Process_Lock {

	const PIPELINE_GROUP = array('sync', 'autosync', 'autoretry');
	const PIPELINE_GATE = 'pipeline_gate';
	const PIPELINE_GATE_TIMEOUT = 15;

	private static $lock_holder_cache = array();
	private static $locks_table_ensured = false;

	private static function ensure_locks_table_exists() {
		if (self::$locks_table_ensured) {
			return;
		}
		if (!self::locks_table_exists()) {
			self::create_locks_table();
			neuroon_log('Neuroon: Locks table was missing, recreated automatically.');
		}
		self::$locks_table_ensured = true;
	}

	private static function locks_table_exists() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'neuroon_locks';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	private static function create_locks_table() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'neuroon_locks';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$wpdb->prefix}neuroon_locks (
			lock_name VARCHAR(64) NOT NULL,
			lock_holder VARCHAR(128) NOT NULL,
			acquired_at DATETIME NOT NULL,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY (lock_name),
			KEY idx_expires (expires_at)
		) $charset_collate;";

		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		dbDelta($sql);
	}

	private static function generate_lock_holder() {
		$hostname = function_exists('gethostname') ? gethostname() : php_uname('n');
		$pid = getmypid();
		$uuid = wp_generate_uuid4();
		return sprintf('%s:%d:%s', $hostname, $pid, $uuid);
	}

	public static function acquire_process_lock($process_name, $timeout = null) {
		self::ensure_locks_table_exists();

		if ($timeout === null) {
			$timeout = Neuroon_Constants::LOCK_TIMEOUT;
		}

		$lock_name = sanitize_key($process_name);
		if (empty($lock_name) || strlen($lock_name) > 64) {
			return false;
		}

		if (!in_array($lock_name, self::PIPELINE_GROUP, true)) {
			return self::acquire_named_lock($lock_name, $timeout, $process_name);
		}

		if (!self::acquire_named_lock(self::PIPELINE_GATE, self::PIPELINE_GATE_TIMEOUT, null)) {
			return false;
		}

		try {
			foreach (self::PIPELINE_GROUP as $member) {
				if ($member !== $lock_name && self::locked_by_another($member)) {
					neuroon_log(sprintf('Neuroon: Pipeline lock %s refused - %s held by another process', $lock_name, $member));
					return false;
				}
			}
			if (!self::still_holds(self::PIPELINE_GATE)) {
				neuroon_log(sprintf('Neuroon: Pipeline lock %s refused - gate lease expired while checking the group', $lock_name));
				return false;
			}
			if (!self::acquire_named_lock($lock_name, $timeout, $process_name)) {
				return false;
			}
			if (!self::still_holds(self::PIPELINE_GATE)) {
				self::release_named_lock($lock_name, null);
				neuroon_log(sprintf('Neuroon: Pipeline lock %s released - gate lease expired while taking it', $lock_name));
				return false;
			}
			return true;
		} finally {
			self::release_named_lock(self::PIPELINE_GATE, null);
		}
	}

	private static function still_holds($lock_name) {
		global $wpdb;

		$ours = isset(self::$lock_holder_cache[$lock_name]) ? self::$lock_holder_cache[$lock_name] : null;
		if (empty($ours)) {
			return false;
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$holder = $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT lock_holder FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND expires_at > %s",
			$lock_name,
			gmdate('Y-m-d H:i:s')
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $holder === $ours;
	}

	private static function locked_by_another($lock_name) {
		global $wpdb;

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$holder = $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT lock_holder FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND expires_at > %s",
			$lock_name,
			gmdate('Y-m-d H:i:s')
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if (empty($holder)) {
			return false;
		}

		$ours = isset(self::$lock_holder_cache[$lock_name]) ? self::$lock_holder_cache[$lock_name] : null;
		return $holder !== $ours;
	}

	private static function acquire_named_lock($lock_name, $timeout, $display_name) {
		global $wpdb;

		$holder = self::generate_lock_holder();
		$now = gmdate('Y-m-d H:i:s');
		$expires = gmdate('Y-m-d H:i:s', time() + $timeout);

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"DELETE FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND expires_at < %s",
			$lock_name,
			$now
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"INSERT INTO {$wpdb->prefix}neuroon_locks (lock_name, lock_holder, acquired_at, expires_at)
			 VALUES (%s, %s, %s, %s)
			 ON DUPLICATE KEY UPDATE
				lock_holder = IF(expires_at < %s, VALUES(lock_holder), lock_holder),
				acquired_at = IF(expires_at < %s, VALUES(acquired_at), acquired_at),
				expires_at = IF(expires_at < %s, VALUES(expires_at), expires_at)",
			$lock_name,
			$holder,
			$now,
			$expires,
			$now,
			$now,
			$now
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$current_holder = $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT lock_holder FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s",
			$lock_name
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		$acquired = ($current_holder === $holder);

		if ($acquired) {
			self::$lock_holder_cache[$lock_name] = $holder;
			if ($display_name !== null) {
				neuroon_log(sprintf('Neuroon: Process lock acquired for %s (holder: %s)', $display_name, substr($holder, -12)));
			}
		}

		return $acquired;
	}

	public static function renew_process_lock($process_name, $timeout = null) {
		global $wpdb;

		if ($timeout === null) {
			$timeout = Neuroon_Constants::LOCK_TIMEOUT;
		}

		$lock_name = sanitize_key($process_name);
		$holder = isset(self::$lock_holder_cache[$lock_name]) ? self::$lock_holder_cache[$lock_name] : null;

		if (empty($holder)) {
			return false;
		}

		$expires = gmdate('Y-m-d H:i:s', time() + $timeout);

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$renewed = $wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"UPDATE {$wpdb->prefix}neuroon_locks SET expires_at = %s WHERE lock_name = %s AND lock_holder = %s",
			$expires,
			$lock_name,
			$holder
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ($renewed > 0) {
			return true;
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$current_holder = $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT lock_holder FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s",
			$lock_name
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ($current_holder === $holder) {
			return true;
		}

		unset(self::$lock_holder_cache[$lock_name]);
		neuroon_log(sprintf('Neuroon: Process lock %s is no longer held by this process - stopping to avoid overwriting the run that owns it', $lock_name));

		return false;
	}

	public static function release_process_lock($process_name) {
		return self::release_named_lock(sanitize_key($process_name), $process_name);
	}

	private static function release_named_lock($lock_name, $display_name) {
		global $wpdb;

		$holder = isset(self::$lock_holder_cache[$lock_name]) ? self::$lock_holder_cache[$lock_name] : null;

		if ($holder) {
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted = $wpdb->query($wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
				"DELETE FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND lock_holder = %s",
				$lock_name,
				$holder
			));
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

			if ($deleted > 0) {
				unset(self::$lock_holder_cache[$lock_name]);
				if ($display_name !== null) {
					neuroon_log(sprintf('Neuroon: Process lock released for %s', $display_name));
				}
				return true;
			}
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"DELETE FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND expires_at < %s",
			$lock_name,
			gmdate('Y-m-d H:i:s')
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $deleted > 0;
	}

	public static function is_process_locked($process_name) {
		global $wpdb;

		$lock_name = sanitize_key($process_name);
		$table_name = $wpdb->prefix . 'neuroon_locks';
		$now = gmdate('Y-m-d H:i:s');

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$holder = $wpdb->get_var($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"SELECT lock_holder FROM {$wpdb->prefix}neuroon_locks WHERE lock_name = %s AND expires_at > %s",
			$lock_name,
			$now
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return !empty($holder);
	}

	public static function is_any_process_running() {
		return self::is_process_locked('sync')
			|| self::is_process_locked('drift')
			|| self::is_process_locked('autosync')
			|| self::is_process_locked('autoretry')
			|| self::is_process_locked('orphan_detection');
	}

	public static function is_sync_pipeline_busy() {
		return self::is_process_locked('sync') || self::is_process_locked('autosync') || self::is_process_locked('autoretry');
	}

	public static function get_lock_info() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'neuroon_locks';
		$now = gmdate('Y-m-d H:i:s');

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results($wpdb->prepare(
			"SELECT lock_name, lock_holder, acquired_at, expires_at
			 FROM {$wpdb->prefix}neuroon_locks
			 WHERE expires_at > %s",
			$now
		), ARRAY_A);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$locks = array();
		if ($results) {
			foreach ($results as $row) {
				$locks[$row['lock_name']] = array(
					'lock_holder' => $row['lock_holder'],
					'acquired_at' => strtotime($row['acquired_at']),
					'expires_at' => strtotime($row['expires_at']),
					'process' => $row['lock_name'],
					'pid' => self::extract_pid_from_holder($row['lock_holder'])
				);
			}
		}

		return $locks;
	}

	private static function extract_pid_from_holder($holder) {
		$parts = explode(':', $holder);
		return isset($parts[1]) ? intval($parts[1]) : null;
	}

	public static function cleanup_expired_locks() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'neuroon_locks';
		$now = gmdate('Y-m-d H:i:s');

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query($wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			"DELETE FROM {$wpdb->prefix}neuroon_locks WHERE expires_at < %s",
			$now
		));
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ($deleted > 0) {
			neuroon_log(sprintf('Neuroon: Cleaned up %d expired locks', $deleted));
		}

		return $deleted;
	}
}
