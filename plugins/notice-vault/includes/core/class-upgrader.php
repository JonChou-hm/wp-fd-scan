<?php
/**
 * Upgrader Class
 *
 * Owns the plugin's database schema and version-gated one-shot
 * migrations. Both Activator (on plugin activation) and Plugin
 * (on every admin request, idempotently) call into this class.
 *
 * @package Notice_Vault
 * @subpackage Core
 */

namespace Notice_Vault\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upgrader Class
 *
 * Migration flags are stored inside the `notice_vault_settings` option under the
 * `migrations` sub-key. Each flag holds the plugin version that ran it,
 * so the same migration never executes twice.
 *
 * @since 1.0.0
 */
class Upgrader {

	/**
	 * Plugin settings option name.
	 *
	 * @var string
	 */
	const OPTION = 'notice_vault_settings';

	/**
	 * Legacy option that held all notices before the table existed.
	 * Removed by migrate_notices_option_to_table().
	 *
	 * @var string
	 */
	const LEGACY_NOTICES_OPTION = 'notice_vault_notices';

	/**
	 * Notices table base name (without prefix).
	 *
	 * @var string
	 */
	const NOTICES_TABLE_BASENAME = 'notice_vault_notices';

	/**
	 * Fully-qualified notices table name for the current blog.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function notices_table() {
		global $wpdb;
		return $wpdb->prefix . self::NOTICES_TABLE_BASENAME;
	}

	/**
	 * Create or update the notices table.
	 *
	 * Called from Activator on plugin activation and from maybe_upgrade()
	 * on existing installs. dbDelta is idempotent.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function ensure_table() {
		global $wpdb;

		$table_name      = self::notices_table();
		$charset_collate = $wpdb->get_charset_collate();

		// IMPORTANT: dbDelta is picky — two spaces between PRIMARY KEY and the
		// column list, indexes on their own lines, no leading whitespace on the
		// CREATE TABLE line.
		// `html` is nullable so dbDelta can ALTER existing tables in place without
		// failing on legacy rows. New rows always write a sanitized HTML payload.
		// `content`/`html` are MEDIUMTEXT (16MB), not TEXT (64KB): a large notice used
		// to fail the INSERT outright on STRICT-mode MySQL, and because the popup branch
		// suppresses dashboard output the notice was then lost from both surfaces.
		$sql = "CREATE TABLE $table_name (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			notice_id VARCHAR(64) NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			notice_type VARCHAR(20) NOT NULL,
			content MEDIUMTEXT NOT NULL,
			html MEDIUMTEXT NULL DEFAULT NULL,
			hash VARCHAR(32) NOT NULL,
			is_read TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY notice_id (notice_id),
			UNIQUE KEY user_hash (user_id, hash),
			KEY user_read (user_id, is_read),
			KEY user_created (user_id, created_at),
			KEY expires_at (expires_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Run pending migrations. Hooked to `init` (priority 0) by Plugin in admin
	 * context, so the table exists before anything touches Notice_Storage, and
	 * called by the cleanup cron. Idempotent — each migration is gated by a flag
	 * in settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_upgrade() {
		// A site that never ran activation has no per-type rules, so every notice
		// falls through to passthrough and the plugin is silently inert. That is
		// exactly what a subsite created AFTER a network activation looks like:
		// maybe_upgrade() builds its table on first admin load, but
		// Activator::activate() only ever ran for the sites that existed then.
		self::seed_missing_type_rules();

		$migrations = self::get_migrations();

		// Migration: ensure schema is in place.
		if ( empty( $migrations['schema_v1'] ) ) {
			self::ensure_table();
			self::stamp_migration( 'schema_v1' );
		}

		// Migration: import legacy option-stored notices into the table.
		if ( empty( $migrations['notices_option_to_table'] ) ) {
			self::migrate_notices_option_to_table();
			self::stamp_migration( 'notices_option_to_table' );
		}

		// Migration: flip the autoload state of notice_vault_settings to 'no'.
		if ( empty( $migrations['settings_autoload_no'] ) ) {
			if ( self::flip_settings_autoload_to_no() ) {
				self::stamp_migration( 'settings_autoload_no' );
			}
		}

		// Migration: add `html` column for sanitized notice markup.
		// dbDelta is idempotent so calling ensure_table() here just adds the missing column.
		if ( empty( $migrations['schema_html_column'] ) ) {
			self::ensure_table();
			self::stamp_migration( 'schema_html_column' );
		}

		// Migration: drop the legacy "hide" per-type rule by rewriting any stored
		// `'hide'` value to `'popup'`. The runtime aliases the same way in
		// Notice_Capture::process_single_notice(), so this migration is purely
		// about making the stored option clean and forward-compatible.
		if ( empty( $migrations['remove_hide_rule'] ) ) {
			self::apply_settings_migration( 'remove_hide_rule', 'migrate_remove_hide_rule' );
		}

		// Migration: move the error rule to 'nothing' so critical alerts render on the dashboard
		// instead of being hidden in the popup. Installs seeded before this migration set every
		// type to 'popup'; this one-time flip corrects only 'error'. Warning is deliberately left
		// alone — the 'warning -> show in popup' default is fresh-install only, so existing
		// installs keep whatever warning rule they are already using.
		if ( empty( $migrations['error_warning_default'] ) ) {
			self::apply_settings_migration( 'error_warning_default', 'migrate_error_warning_to_dashboard' );
		}

		// Migration: re-hash existing notices with the normalized dedupe signature and
		// drop rows that become duplicates under it, so upgrading doesn't leave stale
		// copies of recurring notices in the vault. Runs in bounded batches and only
		// stamps its flag once every row has actually been processed.
		if ( empty( $migrations['rehash_normalized'] ) ) {
			if ( self::migrate_rehash_notices() ) {
				self::stamp_migration( 'rehash_normalized' );
			}
		}

		// Migration: strip each stored notice's own dismiss/close control. Notices
		// captured under the wider allowlist kept their server-rendered ✕, which shows
		// up as a dead, duplicate close button in the popup. Re-sanitizing drops it.
		if ( empty( $migrations['strip_captured_dismiss'] ) ) {
			if ( self::migrate_strip_captured_dismiss() ) {
				self::stamp_migration( 'strip_captured_dismiss' );
			}
		}

		// Migration: widen `content`/`html` from TEXT (64KB) to MEDIUMTEXT (16MB) so an
		// oversized notice can't fail the INSERT. dbDelta is idempotent and issues the
		// ALTER only when the column type actually differs.
		if ( empty( $migrations['schema_mediumtext'] ) ) {
			self::ensure_table();
			self::stamp_migration( 'schema_mediumtext' );
		}

		// Migration: move the system rule to 'nothing' so WordPress core/plugin/theme
		// update and security nags render on the dashboard instead of being hidden in
		// the popup. Installs seeded before this migration routed 'system' to 'popup',
		// which silently suppressed update reminders from wp-admin.
		if ( empty( $migrations['system_default_dashboard'] ) ) {
			self::apply_settings_migration( 'system_default_dashboard', 'migrate_system_to_dashboard' );
		}

		// Migration: collapse duplicate (user_id, hash) rows and promote the index to
		// UNIQUE, so concurrent admin requests can no longer persist the same notice
		// twice and eat the per-user cap. Deferred until the re-hash has finished so
		// the dedupe runs against final hashes. Also picks up the user_created index.
		if ( empty( $migrations['unique_user_hash'] ) && ! empty( self::get_migrations()['rehash_normalized'] ) ) {
			// Only record it once the index is verifiably in place. Stamping after a
			// failed ALTER would mark the migration done and never retry it.
			if ( self::migrate_unique_user_hash() ) {
				self::stamp_migration( 'unique_user_hash' );
			}
		}

		// Migration: decode entity-encoded text already sitting in the vault. Rows
		// captured before extract_content() decoded entities stored the raw source
		// (`caf&#xe9;`), which the display layer escaped a second time and rendered
		// as visible mojibake. New captures are already correct; this backfills the
		// existing ones so the fix applies to the notices users can actually see.
		if ( empty( $migrations['decode_stored_entities'] ) ) {
			if ( self::migrate_decode_stored_entities() ) {
				self::stamp_migration( 'decode_stored_entities' );
			}
		}

		// Migration: re-derive `content` from the sanitized `html` column and re-hash.
		// Capture used to extract the plain-text preview from the RAW markup, before
		// the notice's own dismiss control was stripped, so an accessible close button
		// contributed "Dismiss this notice." to the stored text — and, because content
		// feeds dedup_hash(), to the notice's identity. New captures extract after
		// sanitizing; this rewrites the rows already in the vault so their hashes match
		// what capture now produces (otherwise every affected notice would be stored a
		// second time under its new hash). Deferred until the re-hash has finished so
		// the two never fight over the same rows.
		if ( empty( $migrations['recontent_sanitized'] ) && ! empty( self::get_migrations()['rehash_normalized'] ) ) {
			if ( self::migrate_recontent_sanitized() ) {
				self::stamp_migration( 'recontent_sanitized' );
			}
		}
	}

	/**
	 * Seed per-type rules on a site that has none, leaving existing ones alone.
	 *
	 * Only ever ADDS missing keys — a rule the user deliberately changed is never
	 * touched, and a site that has already been configured is a no-op.
	 *
	 * @since 1.0.6
	 * @return bool True if anything was written.
	 */
	private static function seed_missing_type_rules() {
		$settings = self::read_settings();

		$missing = array();
		foreach ( \Notice_Vault\Core\Activator::default_type_rules() as $key => $value ) {
			if ( ! isset( $settings[ $key ] ) ) {
				$missing[ $key ] = $value;
			}
		}

		if ( empty( $missing ) ) {
			return false;
		}

		update_option( self::OPTION, array_merge( $settings, $missing ), false );

		return true;
	}

	/**
	 * Number of rows a bounded migration processes per request.
	 *
	 * Batching replaces the old "skip the whole migration if the table has more
	 * than N rows" guard, which counted the entire table (so a busy multi-admin
	 * site skipped one-shot migrations for everyone) and then stamped the flag
	 * anyway, meaning the skipped rows were never revisited.
	 *
	 * @since 1.0.5
	 * @var int
	 */
	const MIGRATION_BATCH = 500;

	/**
	 * Read the plugin settings option as an array.
	 *
	 * @since 1.0.5
	 * @return array
	 */
	private static function read_settings() {
		$settings = get_option( self::OPTION, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Read the migrations map from the freshly-loaded settings option.
	 *
	 * @since 1.0.5
	 * @return array
	 */
	private static function get_migrations() {
		$settings = self::read_settings();

		return ( isset( $settings['migrations'] ) && is_array( $settings['migrations'] ) )
			? $settings['migrations']
			: array();
	}

	/**
	 * Record a migration flag, re-reading the option immediately beforehand.
	 *
	 * Each flag is persisted in its own write rather than batched into a single
	 * end-of-run update. A fatal in a later migration can therefore no longer
	 * roll back the flags of migrations that already completed — which used to
	 * make them re-run and re-clobber user-facing settings. Re-reading right
	 * before the write also avoids trampling a concurrent settings save.
	 *
	 * @since 1.0.5
	 * @param string     $flag  Migration key.
	 * @param mixed|null $value Optional value; defaults to the plugin version.
	 * @return void
	 */
	private static function stamp_migration( $flag, $value = null ) {
		$settings   = self::read_settings();
		$migrations = ( isset( $settings['migrations'] ) && is_array( $settings['migrations'] ) )
			? $settings['migrations']
			: array();

		$migrations[ $flag ]    = ( null === $value ) ? NOTICE_VAULT_VERSION : $value;
		$settings['migrations'] = $migrations;
		$settings['version']    = NOTICE_VAULT_VERSION;

		update_option( self::OPTION, $settings, false );
	}

	/**
	 * Run a migration that mutates user-facing settings, atomically with its flag.
	 *
	 * The option is re-read immediately before mutating, and the mutation and the
	 * flag are written together. The flag can therefore never be lost while the
	 * mutation persists, so a user-facing default override is applied exactly
	 * once and a deliberate later change by the user is never re-clobbered.
	 *
	 * @since 1.0.5
	 * @param string $flag    Migration key.
	 * @param string $mutator Name of a static method on this class that takes the
	 *                        settings array by reference.
	 * @return bool True if the migration ran, false if it was already recorded.
	 */
	private static function apply_settings_migration( $flag, $mutator ) {
		$settings   = self::read_settings();
		$migrations = ( isset( $settings['migrations'] ) && is_array( $settings['migrations'] ) )
			? $settings['migrations']
			: array();

		// Re-check under the fresh read: another request may have just run it.
		if ( ! empty( $migrations[ $flag ] ) ) {
			return false;
		}

		// Braced variable-method syntax so $settings is passed by reference
		// (call_user_func_array cannot honour a by-reference signature).
		self::{$mutator}( $settings );

		$migrations[ $flag ]    = NOTICE_VAULT_VERSION;
		$settings['migrations'] = $migrations;
		$settings['version']    = NOTICE_VAULT_VERSION;

		update_option( self::OPTION, $settings, false );

		return true;
	}

	/**
	 * Collapse duplicate (user_id, hash) rows and promote the index to UNIQUE.
	 *
	 * The in-memory dedupe index only covers a single request, so two concurrent
	 * admin requests could persist the same notice twice and consume the per-user
	 * cap. A database-level constraint closes that race; Notice_Storage::store()
	 * reports the resulting collision as 'duplicate' rather than a failure.
	 *
	 * Deliberately failure-tolerant: if the ALTER cannot be applied the plugin
	 * keeps working exactly as before, just without the extra guarantee.
	 *
	 * @since 1.0.5
	 * @return bool True once the index is verifiably UNIQUE, false to retry later.
	 */
	private static function migrate_unique_user_hash() {
		global $wpdb;
		$table = self::notices_table();

		// Collapse existing duplicates first, keeping the newest row per pair.
		// {$table} is $wpdb->prefix + a class constant and takes no user input.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"DELETE t1 FROM {$table} t1
			INNER JOIN {$table} t2
			ON t1.user_id = t2.user_id AND t1.hash = t2.hash AND t1.id < t2.id"
		);

		$suppress = $wpdb->suppress_errors( true );

		// dbDelta will not convert an existing non-unique KEY into a UNIQUE KEY,
		// so drop it explicitly before letting ensure_table() add the new one.
		$existing = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'user_hash'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! empty( $existing ) && 0 !== (int) $existing[0]->Non_unique ) {
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX user_hash" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Adds UNIQUE KEY user_hash and KEY user_created.
		self::ensure_table();

		// Confirm the constraint actually landed. On a host where the ALTER cannot
		// be applied the plugin keeps working exactly as before — it just retries
		// on a later request instead of silently recording a migration that never
		// happened.
		$after = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'user_hash'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$wpdb->suppress_errors( $suppress );

		return ! empty( $after ) && 0 === (int) $after[0]->Non_unique;
	}

	/**
	 * Decode entity-encoded text in rows captured before extract_content() decoded.
	 *
	 * Legacy rows stored the raw entity source (`caf&#xe9;`, `&#127881;`), which the
	 * display layer then escaped again, so the toolbar preview and content fallback
	 * showed the entity instead of the character. Only `content` is touched; `hash`
	 * is left alone so dedupe identity — and the UNIQUE (user_id, hash) index —
	 * stay stable.
	 *
	 * @since 1.0.5
	 * @return bool True when every row has been processed, false if more remain.
	 */
	private static function migrate_decode_stored_entities() {
		global $wpdb;
		$table = self::notices_table();

		$migrations = self::get_migrations();
		$cursor     = isset( $migrations['decode_stored_entities_cursor'] )
			? (int) $migrations['decode_stored_entities_cursor']
			: 0;

		// One-shot migration over a per-user-capped table — caching not applicable.
		// $table is $wpdb->prefix + a class constant, so it is safe to interpolate.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id, content FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::MIGRATION_BATCH
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return true;
		}

		$halted = false;

		foreach ( $rows as $row ) {
			$content = (string) $row['content'];

			// Only rewrite rows that actually carry an entity, so this is a no-op
			// for anything captured after the decoding fix.
			if ( false !== strpos( $content, '&' ) ) {
				$decoded = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				if ( $decoded !== $content ) {
					$updated = $wpdb->update( $table, array( 'content' => $decoded ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

					// A transient failure must not move the cursor past this row, or it
					// would never be repaired. Stop here; the next request resumes from it.
					if ( false === $updated ) {
						$halted = true;
						break;
					}
				}
			}

			$cursor = max( $cursor, (int) $row['id'] );
		}

		self::stamp_migration( 'decode_stored_entities_cursor', $cursor );

		return ! $halted && count( $rows ) < self::MIGRATION_BATCH;
	}

	/**
	 * Re-derive `content` from the sanitized `html` column and re-hash the row.
	 *
	 * Rows captured before the extract-after-sanitize fix carry the notice's own
	 * dismiss control in their plain text ("Dismiss this notice." and friends),
	 * which both polluted the toolbar preview and became part of the dedupe
	 * signature. Recomputing both keeps stored hashes in step with what
	 * Notice_Capture::store_notice() now produces — without this, every affected
	 * notice would simply be stored again under its new hash on the next request.
	 *
	 * Rows with no `html` payload (pre-1.0.1 captures) keep their existing
	 * content; only the hash is recomputed, so they still line up with capture.
	 *
	 * Processes MIGRATION_BATCH rows per call, resuming from a stored cursor.
	 *
	 * @since 1.0.6
	 * @return bool True when every row has been processed, false if more remain.
	 */
	private static function migrate_recontent_sanitized() {
		global $wpdb;
		$table = self::notices_table();

		$migrations = self::get_migrations();
		$cursor     = isset( $migrations['recontent_sanitized_cursor'] )
			? (int) $migrations['recontent_sanitized_cursor']
			: 0;

		// One-shot migration over a per-user-capped table — caching not applicable.
		// $table is $wpdb->prefix + a class constant, so it is safe to interpolate.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id, notice_type, content, html FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::MIGRATION_BATCH
			),
			ARRAY_A
		);

		if ( ! empty( $rows ) ) {
			$suppress = $wpdb->suppress_errors( true );

			foreach ( $rows as $row ) {
				$html    = isset( $row['html'] ) ? (string) $row['html'] : '';
				$content = (string) $row['content'];

				// The stored html is already the sanitized copy, so extracting from it
				// yields exactly what capture now writes for a fresh notice.
				if ( '' !== $html ) {
					$content = \Notice_Vault\Notices\Notice_Classifier::extract_content( $html );
				}

				$hash = \Notice_Vault\Notices\Notice_Capture::dedup_hash( (string) $row['notice_type'], $content );

				$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$table,
					array(
						'content' => $content,
						'hash'    => $hash,
					),
					array( 'id' => (int) $row['id'] ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				// Re-hashing can collide with a row that already carries the new hash —
				// precisely the duplicate this migration exists to collapse. Gate on the
				// actual error text: $wpdb->update() returns false for ANY failure, and
				// deleting on a bare false would destroy a notice on a transient database
				// hiccup. Same test as Notice_Storage::store().
				if ( false === $updated && false !== stripos( (string) $wpdb->last_error, 'duplicate entry' ) ) {
					$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}

				$cursor = max( $cursor, (int) $row['id'] );
			}

			$wpdb->suppress_errors( $suppress );

			self::stamp_migration( 'recontent_sanitized_cursor', $cursor );

			// A full batch means more rows may remain: resume next request.
			if ( count( $rows ) >= self::MIGRATION_BATCH ) {
				return false;
			}
		}

		// Stored previews changed — clear cached per-user unread counts so the
		// toolbar re-renders from the corrected rows.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_notice_vault_notice_count_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_notice_vault_notice_count_' ) . '%'
			)
		);

		return true;
	}

	/**
	 * Rewrite any per-type rule that's still set to `'hide'` to `'popup'`.
	 *
	 * Mutates the $settings reference in place so the caller's update_option()
	 * write picks up the change. Only inspects keys that start with `notice_`,
	 * leaving everything else untouched.
	 *
	 * @since 1.0.0
	 * @param array $settings Reference to the settings array.
	 * @return void
	 */
	private static function migrate_remove_hide_rule( array &$settings ) {
		foreach ( $settings as $key => $value ) {
			if ( 0 === strpos( (string) $key, 'notice_' ) && 'hide' === $value ) {
				$settings[ $key ] = 'popup';
			}
		}
	}

	/**
	 * Move the per-type rule for error notices to 'nothing' so critical alerts render on
	 * the dashboard instead of being hidden in the popup.
	 *
	 * One-time safety correction for installs seeded with the old all-'popup' default.
	 * Warning is intentionally NOT migrated: the 'warning -> show in popup' default applies
	 * only to fresh installs (see Activator::set_default_options), so existing installs keep
	 * whatever warning rule they are currently using. Mutates the $settings reference in place.
	 *
	 * @since 1.0.4
	 * @param array $settings Reference to the settings array.
	 * @return void
	 */
	private static function migrate_error_warning_to_dashboard( array &$settings ) {
		foreach ( array( 'error' ) as $type ) {
			$key = 'notice_' . $type;
			if ( isset( $settings[ $key ] ) && 'nothing' !== $settings[ $key ] ) {
				$settings[ $key ] = 'nothing';
			}
		}
	}

	/**
	 * Move the per-type rule for system notices to 'nothing' so WordPress core,
	 * plugin, and theme update/security nags render on the dashboard.
	 *
	 * The 'system' bucket collects `update-nag`, `update-message`, `plugin-update-tr`,
	 * and `theme-update-message` (see Notice_Classifier::is_system_notice). Installs
	 * seeded before this migration defaulted it to 'popup', which meant security and
	 * update reminders disappeared from wp-admin into a popup the admin may never
	 * open. This one-time correction mirrors migrate_error_warning_to_dashboard().
	 * Notices are still captured into the vault as a copy when the user opts back in.
	 *
	 * Mutates the $settings reference in place.
	 *
	 * @since 1.0.5
	 * @param array $settings Reference to the settings array.
	 * @return void
	 */
	private static function migrate_system_to_dashboard( array &$settings ) {
		$key = 'notice_system';
		if ( isset( $settings[ $key ] ) && 'nothing' !== $settings[ $key ] ) {
			$settings[ $key ] = 'nothing';
		}
	}

	/**
	 * Re-hash every stored notice with Notice_Capture::dedup_hash() (the normalized
	 * dedupe signature) and remove rows that collide under it, keeping the newest per
	 * (user_id, hash). Runs once on upgrade so existing recurring notices don't leave
	 * stale duplicates once the new dedupe scheme takes effect.
	 *
	 * Processes MIGRATION_BATCH rows per call, resuming from a stored cursor.
	 *
	 * @since 1.0.4
	 * @return bool True when every row has been processed, false if more remain.
	 */
	private static function migrate_rehash_notices() {
		global $wpdb;
		$table = self::notices_table();

		// Resume where the previous batch stopped. Bounding the work per request
		// (instead of skipping the whole migration on large tables) means big vaults
		// still complete — just across several admin requests.
		$migrations = self::get_migrations();
		$cursor     = isset( $migrations['rehash_normalized_cursor'] )
			? (int) $migrations['rehash_normalized_cursor']
			: 0;

		// One-shot migration over a per-user-capped table — caching not applicable.
		// $table is $wpdb->prefix + a class constant, so it is safe to interpolate.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id, notice_type, content FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::MIGRATION_BATCH
			),
			ARRAY_A
		);

		if ( ! empty( $rows ) ) {
			$suppress = $wpdb->suppress_errors( true );

			foreach ( $rows as $row ) {
				$hash    = \Notice_Vault\Notices\Notice_Capture::dedup_hash( (string) $row['notice_type'], (string) $row['content'] );
				$updated = $wpdb->update( $table, array( 'hash' => $hash ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

				// Once (user_id, hash) is UNIQUE the re-hash can collide with a row that
				// already carries the normalized hash. That is precisely the duplicate this
				// migration exists to collapse, so that row is dropped.
				//
				// $wpdb->update() returns false for ANY failure, not just that collision —
				// a deadlock, a lock-wait timeout or a dropped connection all look identical
				// here, and errors are suppressed above. Deleting on a bare `false` would
				// therefore destroy a user's notice on a transient database hiccup, and on
				// this path the UNIQUE index does not exist yet (unique_user_hash is gated on
				// this migration finishing), so a collision is impossible and every false is
				// a genuine error. Only treat a real duplicate-key error as collapsible; any
				// other failure leaves the row untouched with its previous hash, which the
				// later dedupe sweep reconciles. Same test as Notice_Storage::store().
				if ( false === $updated && false !== stripos( (string) $wpdb->last_error, 'duplicate entry' ) ) {
					$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}

				$cursor = max( $cursor, (int) $row['id'] );
			}

			$wpdb->suppress_errors( $suppress );

			self::stamp_migration( 'rehash_normalized_cursor', $cursor );

			// A full batch means more rows may remain: report "not finished" so the
			// flag is not stamped and the next request resumes from the cursor. A
			// short batch was the last one, so fall through to the final sweep.
			if ( count( $rows ) >= self::MIGRATION_BATCH ) {
				return false;
			}
		}

		// Drop rows that now share (user_id, hash), keeping the newest (highest id).
		// {$table} is $wpdb->prefix + a class constant; this query takes no user input. A table
		// name can't be a placeholder, so suppress the interpolation sniff across the statement.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"DELETE t1 FROM {$table} t1
			INNER JOIN {$table} t2
			ON t1.user_id = t2.user_id AND t1.hash = t2.hash AND t1.id < t2.id"
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Stored counts changed — clear cached per-user unread counts so badges refresh.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_notice_vault_notice_count_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_notice_vault_notice_count_' ) . '%'
			)
		);

		return true;
	}

	/**
	 * Re-sanitize every stored notice so its own dismiss/close control is dropped.
	 *
	 * Notices captured under the wider HTML allowlist kept their server-rendered
	 * close button (e.g. `e-notice__dismiss`, `eb-admin-promotion-close`), which
	 * renders as a dead, duplicate ✕ in the popup next to Notice Vault's own
	 * dismiss. Re-running the capture-time sanitizer (which now strips those
	 * controls) cleans the stored payload once on upgrade.
	 *
	 * Processes MIGRATION_BATCH rows per call, resuming from a stored cursor.
	 *
	 * @since 1.0.4
	 * @return bool True when every row has been processed, false if more remain.
	 */
	private static function migrate_strip_captured_dismiss() {
		global $wpdb;
		$table = self::notices_table();

		// Resume where the previous batch stopped so a very large vault still
		// completes, just spread across several admin requests, instead of being
		// skipped wholesale and never revisited.
		$migrations = self::get_migrations();
		$cursor     = isset( $migrations['strip_captured_dismiss_cursor'] )
			? (int) $migrations['strip_captured_dismiss_cursor']
			: 0;

		// One-shot migration over a per-user-capped table — caching not applicable.
		// $table is $wpdb->prefix + a class constant, so it is safe to interpolate.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT id, html FROM {$table} WHERE id > %d AND html IS NOT NULL AND html <> '' ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor,
				self::MIGRATION_BATCH
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return true;
		}

		$halted = false;

		foreach ( $rows as $row ) {
			$clean = \Notice_Vault\Notices\Notice_Capture::sanitize_notice_html( (string) $row['html'] );
			if ( $clean !== (string) $row['html'] ) {
				$updated = $wpdb->update( $table, array( 'html' => $clean ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

				// Same rule as migrate_decode_stored_entities(): never advance past a
				// row that failed to write.
				if ( false === $updated ) {
					$halted = true;
					break;
				}
			}

			$cursor = max( $cursor, (int) $row['id'] );
		}

		self::stamp_migration( 'strip_captured_dismiss_cursor', $cursor );

		// A full batch means more rows may remain.
		return ! $halted && count( $rows ) < self::MIGRATION_BATCH;
	}

	/**
	 * Import legacy `notice_vault_notices` option (an array keyed by notice_id)
	 * into the new custom table. Idempotent — uses INSERT IGNORE on the
	 * notice_id UNIQUE index.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private static function migrate_notices_option_to_table() {
		global $wpdb;

		$legacy = get_option( self::LEGACY_NOTICES_OPTION );
		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			// Nothing to migrate. Clean up an empty/invalid option so it
			// doesn't keep loading.
			delete_option( self::LEGACY_NOTICES_OPTION );
			return;
		}

		$table = self::notices_table();
		$now   = current_time( 'mysql', true );

		foreach ( $legacy as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$notice_id = isset( $row['id'] ) ? (string) $row['id'] : 'notice_' . wp_generate_uuid4();
			$user_id   = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
			$type      = isset( $row['type'] ) ? sanitize_key( $row['type'] ) : 'other';
			$content   = isset( $row['content'] ) ? (string) $row['content'] : '';
			$hash      = isset( $row['hash'] ) ? (string) $row['hash'] : md5( $content );
			$is_read   = ! empty( $row['is_read'] ) ? 1 : 0;
			$created   = isset( $row['created_at'] ) ? (string) $row['created_at'] : $now;
			$expires   = isset( $row['expires_at'] ) ? (string) $row['expires_at'] : gmdate( 'Y-m-d H:i:s', strtotime( '+30 days' ) );

			// INSERT IGNORE so re-running this migration on the same data is harmless.
			// $table is built from $wpdb->prefix + a class constant (see notices_table()), so it is safe to interpolate.
			// One-shot migration write — caching not applicable.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$table}
						(notice_id, user_id, notice_type, content, hash, is_read, created_at, expires_at)
					VALUES (%s, %d, %s, %s, %s, %d, %s, %s)",
					$notice_id,
					$user_id,
					$type,
					$content,
					$hash,
					$is_read,
					$created,
					$expires
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}

		delete_option( self::LEGACY_NOTICES_OPTION );
	}

	/**
	 * Flip the `notice_vault_settings` option from autoload=yes to autoload=no.
	 *
	 * The original activator did not pass an autoload argument, so the
	 * option defaulted to autoload=yes and was loaded on every front-end
	 * request — contradicting the plugin's admin-only design.
	 *
	 * @since 1.0.0
	 * @return bool True if we did something (or the option is already correct).
	 */
	private static function flip_settings_autoload_to_no() {
		global $wpdb;

		// One-shot migration read against the options table — caching not applicable.
		$autoload = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				self::OPTION
			)
		);

		// Option doesn't exist yet — nothing to flip; mark done.
		if ( null === $autoload ) {
			return true;
		}

		// Already not autoloaded — nothing to do.
		if ( ! in_array( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ), true ) ) {
			return true;
		}

		// WP 6.4+ has a sanctioned, atomic API for this, and 6.4 is the plugin's
		// declared minimum. The previous fallback did delete_option() followed by
		// add_option(), which loses every setting if the request dies between the
		// two — a far worse outcome than leaving the option autoloaded.
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( self::OPTION, false );
			return true;
		}

		// No safe path on this core: leave the option as-is and retry next time.
		return false;
	}
}
