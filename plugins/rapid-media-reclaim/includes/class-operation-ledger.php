<?php
/**
 * Write-ahead, per-payload logical byte accounting. Never deletion authorization.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** All writers run inside Quarantine's existing site operation lock. */
final class Operation_Ledger {
	const VERSION = 1;
	const STARTED = 'safe_media_cleaner_ledger_started';

	/**
	 * Stable identity across retries/siblings, distinct for every new recovery row.
	 *
	 * @param array $record Recovery row.
	 * @param array $file Manifest entry.
	 */
	public static function identity( array $record, array $file ): string {
		return hash( 'sha256', wp_json_encode( array( self::VERSION, (int) $record['id'], $file['from'], $file['to'], (int) $file['bytes'], $file['sha256'] ?? '' ) ) );
	}

	/** Existing storage binding only; an observer must never create a quarantine root. */
	public static function root_key(): string {
		$name = get_option( Quarantine::DIR_OPTION );
		$root = wp_get_upload_dir()['basedir'];
		return is_string( $name ) && preg_match( '/^smc-quarantine-[a-z0-9]{16}$/D', $name ) && Storage::local_path( $root ) ? hash( 'sha256', rtrim( str_replace( '\\', '/', $root ), '/' ) . ':' . $name ) : '';
	}

	/**
	 * Register an immutable payload identity and operation intent, with readback.
	 * A missing identity cannot establish history. Call before filesystem mutation.
	 *
	 * @param array  $record Recovery row.
	 * @param array  $file Manifest entry.
	 * @param string $action quarantine, restore or remove.
	 */
	public static function begin( array $record, array $file, string $action ): bool {
		global $wpdb;
		if ( ! in_array( $action, array( 'quarantine', 'restore', 'remove' ), true ) || empty( $file['sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) ) {
			return false;
		}
		$root_key = self::root_key();
		if ( '' === $root_key ) {
			return false;
		}
		$key    = self::identity( $record, $file );
		$table  = Installer::table( 'ledger_payloads' );
		$events = Installer::table( 'ledger_events' );
		$now    = current_time( 'mysql', true );
		$origin = 0 === strpos( $record['batch'], 'import' ) ? 'import' : ( 'quarantine' === $action ? 'tracked' : 'legacy' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private internal tables, prepared values; live readback required.
		$saved = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (payload_key,root_key,record_id,attachment_id,bytes,manifest_files,origin,storage_state,updated_at) VALUES (%s,%s,%d,%d,%d,%d,%s,%s,%s)", $key, $root_key, $record['id'], $record['attachment_id'], $file['bytes'], count( json_decode( $record['files'], true ) ), $origin, 'unknown', $now ) );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE payload_key=%s", $key ), ARRAY_A );
		if ( false === $saved || ! $row || $row['root_key'] !== $root_key || (int) $row['record_id'] !== (int) $record['id'] || (int) $row['bytes'] !== (int) $file['bytes'] ) {
			return false;
		}
		$saved = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$events} (payload_key,record_id,attachment_id,operation,result,bytes,coverage,created_at,updated_at) VALUES (%s,%d,%d,%s,%s,%d,%s,%s,%s)", $key, $record['id'], $record['attachment_id'], $action, 'pending', $file['bytes'], $row['origin'], $now, $now ) );
		$event = self::event( $key, $action );
		if ( $event && in_array( $event['result'], array( 'failed', 'unknown' ), true ) ) {
			$saved = $wpdb->update(
				$events,
				array( 'result' => 'pending' ),
				array(
					'id'     => $event['id'],
					'result' => $event['result'],
				)
			);
			$event = self::event( $key, $action );
			if ( ! $event || 'pending' !== $event['result'] ) {
				return false;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $saved && null !== $event;
	}

	/**
	 * Save observed storage and an operation result. Verified requires in-process proof.
	 * Failed/unknown retries can become verified only after a new proven mutation.
	 * Once verified, history is immutable, including after restore/import.
	 *
	 * @param array  $record Recovery row.
	 * @param array  $file Manifest entry.
	 * @param string $action Operation.
	 * @param string $result verified, failed or unknown.
	 */
	public static function finish( array $record, array $file, string $action, string $result ): bool {
		global $wpdb;
		$key   = self::identity( $record, $file );
		$event = self::event( $key, $action );
		if ( ! $event || ! in_array( $result, array( 'verified', 'failed', 'unknown' ), true ) ) {
			return false;
		}
		$state = self::storage_state( $record, $file );
		$now   = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Checked private journal writes with exact readback.
		$saved = $wpdb->update(
			Installer::table( 'ledger_payloads' ),
			array(
				'storage_state' => $state,
				'updated_at'    => $now,
			),
			array( 'payload_key' => $key )
		);
		$table = Installer::table( 'ledger_payloads' );
		$check = $wpdb->get_var( $wpdb->prepare( "SELECT storage_state FROM {$table} WHERE payload_key=%s", $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name comes only from Installer, never request input.
		if ( false === $saved || $check !== $state ) {
			return false;
		}
		if ( 'verified' === $event['result'] ) {
			return true;
		}
		$saved = $wpdb->update(
			Installer::table( 'ledger_events' ),
			array(
				'result'     => $result,
				'updated_at' => $now,
			),
			array(
				'id'     => $event['id'],
				'result' => $event['result'],
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$check = self::event( $key, $action );
		return false !== $saved && $check && $check['result'] === $result;
	}

	/**
	 * Live event read, never cached.
	 *
	 * @param string $key Payload key.
	 * @param string $action Operation.
	 * @return array|null Journal entry.
	 */
	private static function event( string $key, string $action ): ?array {
		global $wpdb;
		$table = Installer::table( 'ledger_events' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE payload_key=%s AND operation=%s", $key, $action ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Live internal journal.
	}

	/**
	 * Observe only exact manifest paths with safe ancestors and complete identity.
	 * Absence proves no current storage; it never proves a past deletion.
	 *
	 * @param array $record Recovery row.
	 * @param array $file Manifest entry.
	 */
	public static function storage_state( array $record, array $file ): string {
		if ( ! isset( $file['bytes'], $file['sha256'] ) || ! is_int( $file['bytes'] ) || 0 > $file['bytes'] || ! is_string( $file['sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) ) {
			return 'unknown';
		}
		try {
			$path = self::path( $record, $file );
		} catch ( \RuntimeException $error ) {
			return 'unknown';
		}
		if ( ! $path || ! Storage::local_path( $path ) ) {
			return 'unknown';
		}
		clearstatcache( true, $path );
		$parent = dirname( $path );
		while ( '/' !== $parent ) {
			if ( file_exists( $parent ) && ( ! is_dir( $parent ) || ! is_readable( $parent ) || ! is_executable( $parent ) ) ) {
				return 'unknown';
			}
			$parent = dirname( $parent );
		}
		if ( ! file_exists( $path ) && is_dir( wp_get_upload_dir()['basedir'] ) && is_readable( wp_get_upload_dir()['basedir'] ) ) {
			return 'absent';
		}
		return Recovery_Payload::identical( $path, $file ) ? 'present' : 'unknown';
	}

	/**
	 * Validate relative paths independently; no journal path can authorize mutation.
	 *
	 * @param array $record Recovery row.
	 * @param array $file Manifest entry.
	 */
	private static function path( array $record, array $file ): string {
		foreach ( array( 'from', 'to' ) as $name ) {
			if ( empty( $file[ $name ] ) || ! is_string( $file[ $name ] ) || preg_match( '~(?:^/|[\\\\\x00-\x1f]|(?:^|/)\.\.?(?:/|$))~', $file[ $name ] ) ) {
				return '';
			}
		}
		return '' !== self::root_key() ? rtrim( wp_get_upload_dir()['basedir'], '/' ) . '/' . get_option( Quarantine::DIR_OPTION ) . '/' . (int) $record['attachment_id'] . '/' . $file['to'] : '';
	}

	/**
	 * Independent manifest marker preserves pending accounting if ledger writes fail.
	 *
	 * @param array $record Recovery row.
	 * @param bool  $pending Pending operation.
	 */
	public static function mark( array $record, bool $pending ): bool {
		global $wpdb;
		$table = Installer::table( 'quarantine' );
		$saved = $wpdb->update( $table, array( 'ledger_pending' => $pending ? 1 : 0 ), array( 'id' => $record['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Independent durable recovery marker.
		$check = $wpdb->get_var( $wpdb->prepare( "SELECT ledger_pending FROM {$table} WHERE id=%d", $record['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Checked readback.
		return false !== $saved && null !== $check && ( $pending ? 1 : 0 ) === (int) $check;
	}

	/** Accounting errors retain the existing recovery row for retry. */
	public static function error(): \WP_Error {
		return new \WP_Error( 'safe_media_cleaner_ledger_pending', __( 'Operation accounting is pending. Files and recovery manifests were retained. Retry in Quarantine; check database writes if this persists. Available originals can still be restored.', 'rapid-media-reclaim' ) );
	}

	/** Reconcile through the bounded observer; never authorize or delete files. */
	public static function reconcile(): array {
		return Ledger_Reconciler::step();
	}
}
