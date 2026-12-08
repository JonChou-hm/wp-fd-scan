<?php
/**
 * Bounded, observational repair. Never a cleanup or deletion authorization worker.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Current storage can be observed again; historical destructive success cannot. */
final class Ledger_Reconciler {
	/** Observe at most 20 payloads, 4 MiB manifests, 8 MiB hashes, two seconds cooperatively. */
	public static function step(): array {
		try {
			return Quarantine::recovery_operation( array( __CLASS__, 'observe_locked' ) );
		} catch ( \RuntimeException $error ) {
			return array( 'status' => 'busy' );
		}
	}

	/** Internal callback; callers must use step() to acquire the media lock. */
	public static function observe_locked(): array {
		global $wpdb;
		// Callback is public for PHP 7.4 callable compatibility; enforce lock ownership.
		$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)=CONNECTION_ID()', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live lock ownership.
			return array( 'status' => 'busy' );
		}
		$p      = Installer::table( 'ledger_payloads' );
		$e      = Installer::table( 'ledger_events' );
		$q      = Installer::table( 'quarantine' );
		$cursor = (int) get_option( 'safe_media_cleaner_ledger_cursor', 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Live bounded journal queries with checked writes and internal table identifiers.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$p} WHERE id>%d ORDER BY id LIMIT 20", $cursor ), ARRAY_A );
		if ( $wpdb->last_error ) {
			return array( 'status' => 'unavailable' );
		}
		$checked  = 0;
		$deadline = microtime( true ) + 2;
		foreach ( $rows as $row ) {
			$record = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$q} WHERE id=%d AND OCTET_LENGTH(files)<=4194304", $row['record_id'] ), ARRAY_A );
			if ( $wpdb->last_error ) {
				return array(
					'status'  => 'unavailable',
					'checked' => $checked,
				);
			}
			$files = $record ? json_decode( $record['files'], true ) : null;
			$state = 'unknown';
			foreach ( is_array( $files ) ? $files : array() as $file ) {
				if ( ! is_array( $file ) || ! isset( $file['from'], $file['to'], $file['sha256'], $file['bytes'] ) ) {
					continue;
				}
				$key = Operation_Ledger::identity( $record, $file );
				if ( $row['payload_key'] === $key && hash_equals( $row['root_key'], Operation_Ledger::root_key() ) && (int) $file['bytes'] <= 8388608 ) {
					$state = Operation_Ledger::storage_state( $record, $file );
					break;
				}
			}
			$saved = $wpdb->update(
				$p,
				array(
					'storage_state' => $state,
					'updated_at'    => current_time( 'mysql', true ),
				),
				array( 'id' => $row['id'] )
			);
			$check = $wpdb->get_var( $wpdb->prepare( "SELECT storage_state FROM {$p} WHERE id=%d", $row['id'] ) );
			if ( false === $saved || $check !== $state ) {
				return array(
					'status'  => 'unavailable',
					'checked' => $checked,
				);
			}
			// A vanished file after interruption remains UNKNOWN, even with purge intent.
			$saved   = $wpdb->update(
				$e,
				array(
					'result'     => 'unknown',
					'updated_at' => current_time( 'mysql', true ),
				),
				array(
					'payload_key' => $row['payload_key'],
					'result'      => 'pending',
				)
			);
			$pending = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$e} WHERE payload_key=%s AND result=%s", $row['payload_key'], 'pending' ) );
			if ( false === $saved || $wpdb->last_error || 0 !== (int) $pending ) {
				return array(
					'status'  => 'unavailable',
					'checked' => $checked,
				);
			}
			$cursor = (int) $row['id'];
			++$checked;
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$complete = count( $rows ) === $checked && count( $rows ) < 20;
		update_option( 'safe_media_cleaner_ledger_cursor', $complete ? 0 : $cursor, false );
		return array(
			'status'  => 'observed',
			'checked' => $checked,
		);
	}
}
