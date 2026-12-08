<?php
/**
 * Periodic read-only scan of Forminator entries.
 *
 * Result meanings (see readme.txt):
 * - sent:          Forminator reported its HubSpot request succeeded.
 * - failed:        Forminator reported its HubSpot request failed.
 * - unreadable:    a HubSpot result exists but its format was not understood.
 * - no_record:     a monitored form saved the entry but no HubSpot result was recorded after the wait time.
 * - not_monitored: no HubSpot result, and the form is not known to use HubSpot.
 * - pending:       still inside the wait time.
 * - skipped:       marked as spam by Forminator, with no HubSpot result.
 * - deleted:       the entry was removed from Forminator before it was settled.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Direct queries are required: Forminator's entry tables and this plugin's own
// table have no WordPress API, and monitoring must read fresh data, so results
// are deliberately not cached. Every query uses $wpdb->prepare() placeholders.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Sync_Failure_Alerts_Scanner {

	const LAST_ENTRY_OPTION  = 'sync_failure_alerts_last_entry_id';
	const HEALTH_OPTION      = 'sync_failure_alerts_health';
	const LOCK_OPTION        = 'sync_failure_alerts_lock';
	const FORMS_CACHE_OPTION = 'sync_failure_alerts_forms_cache';

	public static function entry_table() {
		global $wpdb;
		return $wpdb->prefix . 'frmt_form_entry';
	}

	public static function meta_table() {
		global $wpdb;
		return $wpdb->prefix . 'frmt_form_entry_meta';
	}

	public static function forminator_tables_exist() {
		global $wpdb;
		foreach ( array( self::entry_table(), self::meta_table() ) as $table ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				return false;
			}
		}
		return true;
	}

	/** Start monitoring from now on, so activation never floods the inbox with old entries. */
	public static function set_baseline() {
		global $wpdb;
		if ( false !== get_option( self::LAST_ENTRY_OPTION, false ) ) {
			return;
		}
		$max = self::forminator_tables_exist() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(entry_id) FROM %i', self::entry_table() ) ) : 0;
		update_option( self::LAST_ENTRY_OPTION, $max, false );
	}

	/**
	 * @param int|null $now Unix time; injectable for tests.
	 * @return array Health record.
	 */
	public static function run( $now = null ) {
		$now = null === $now ? time() : (int) $now;

		if ( ! self::lock( $now ) ) {
			return self::health();
		}
		try {
			if ( ! self::forminator_tables_exist() ) {
				return self::record_health( $now, 'check_failed', 'Forminator entry tables were not found. Is Forminator installed and active?' );
			}
			if ( false === get_option( self::LAST_ENTRY_OPTION, false ) ) {
				self::set_baseline();
				return self::record_health( $now, 'ok', 'Monitoring started. Entries saved from now on will be checked.' );
			}

			self::collect_new_entries( $now );
			self::evaluate_open_entries( $now );

			$problems = Sync_Failure_Alerts_Store::unalerted_problems();
			if ( $problems ) {
				$recipients = Sync_Failure_Alerts_Settings::recipients();
				if ( ! $recipients ) {
					return self::record_health( $now, 'check_failed', 'Problems were found but no valid alert email is configured.' );
				}
				if ( ! Sync_Failure_Alerts_Notifier::send_alert( $problems, $recipients ) ) {
					return self::record_health( $now, 'check_failed', 'Problems were found but WordPress could not send the alert email. It will be retried on the next check.' );
				}
				Sync_Failure_Alerts_Store::mark_alerted( wp_list_pluck( $problems, 'entry_id' ), $now );
			}

			Sync_Failure_Alerts_Store::prune( $now );
			return self::record_health( $now, 'ok', '' );
		} finally {
			self::unlock();
		}
	}

	private static function collect_new_entries( $now ) {
		global $wpdb;
		$last = (int) get_option( self::LAST_ENTRY_OPTION, 0 );
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT entry_id, form_id FROM %i WHERE entry_id > %d ORDER BY entry_id ASC LIMIT 500', self::entry_table(), $last ),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			Sync_Failure_Alerts_Store::add( (int) $row['entry_id'], (int) $row['form_id'], $now );
			$last = max( $last, (int) $row['entry_id'] );
		}
		update_option( self::LAST_ENTRY_OPTION, $last, false );
	}

	private static function evaluate_open_entries( $now ) {
		global $wpdb;
		$grace     = Sync_Failure_Alerts_Settings::get()['grace_minutes'] * MINUTE_IN_SECONDS;
		$monitored = self::monitored_form_ids( $now );
		$like      = $wpdb->esc_like( Sync_Failure_Alerts_Classifier::META_PREFIX ) . '%';
		$skip_cols = self::skip_columns();

		foreach ( Sync_Failure_Alerts_Store::open_entries( $now ) as $entry ) {
			$entry_id = (int) $entry['entry_id'];
			$form_id  = (int) $entry['form_id'];

			// Nothing can change for a form that still is not known to use HubSpot.
			if ( 'not_monitored' === $entry['state'] && ! in_array( $form_id, $monitored, true ) ) {
				continue;
			}
			$source = $skip_cols
				? $wpdb->get_row( $wpdb->prepare( 'SELECT entry_id, is_spam FROM %i WHERE entry_id = %d', self::entry_table(), $entry_id ), ARRAY_A )
				: $wpdb->get_row( $wpdb->prepare( 'SELECT entry_id FROM %i WHERE entry_id = %d', self::entry_table(), $entry_id ), ARRAY_A );
			if ( null === $source ) {
				Sync_Failure_Alerts_Store::update_state( $entry_id, 'deleted', '', $now );
				continue;
			}
			$meta   = $wpdb->get_results(
				$wpdb->prepare( 'SELECT meta_key, meta_value FROM %i WHERE entry_id = %d AND meta_key LIKE %s', self::meta_table(), $entry_id, $like ),
				ARRAY_A
			);
			$result = Sync_Failure_Alerts_Classifier::classify( (array) $meta );
			$state  = $result['state'];

			if ( Sync_Failure_Alerts_Classifier::NO_RECORD === $state ) {
				$age = $now - strtotime( $entry['first_seen'] . ' UTC' );
				if ( self::is_spam( $source ) ) {
					// Entries Forminator marked as spam are not expected to reach HubSpot.
					$state = 'skipped';
				} elseif ( $age < $grace ) {
					$state = 'pending';
				} elseif ( ! in_array( $form_id, $monitored, true ) ) {
					$state = 'not_monitored';
				}
			}
			if ( $state !== $entry['state'] || $result['detail'] !== $entry['detail'] ) {
				Sync_Failure_Alerts_Store::update_state( $entry_id, $state, $result['detail'], $now );
			}
		}
	}

	/**
	 * Optional Forminator spam column, detected rather than assumed because it may
	 * vary by version. Drafts are deliberately NOT skipped: if a completed entry kept
	 * a draft marker, skipping it would hide a real enquiry. A false alarm is safer.
	 *
	 * @return string[]
	 */
	public static function skip_columns() {
		global $wpdb;
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', self::entry_table() ), 0 );
		return array_values( array_intersect( array( 'is_spam' ), (array) $columns ) );
	}

	private static function is_spam( array $source ) {
		return isset( $source['is_spam'] ) && (int) $source['is_spam'] > 0;
	}

	/**
	 * Forms known to use HubSpot: any form with at least one recorded Forminator
	 * HubSpot result, plus form IDs the administrator listed explicitly.
	 *
	 * @return int[]
	 */
	public static function monitored_form_ids( $now = null ) {
		global $wpdb;
		$now   = null === $now ? time() : (int) $now;
		$cache = get_option( self::FORMS_CACHE_OPTION, array() );
		// The full join can be slow on large sites, so it is refreshed at most hourly.
		// An entry wrongly marked not_monitored meanwhile is re-evaluated on later runs.
		if ( is_array( $cache ) && isset( $cache['at'], $cache['ids'] ) && $now - (int) $cache['at'] < HOUR_IN_SECONDS && $now >= (int) $cache['at'] ) {
			$ids = array_map( 'intval', (array) $cache['ids'] );
		} else {
			$like = $wpdb->esc_like( Sync_Failure_Alerts_Classifier::META_PREFIX ) . '%';
			$ids  = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						'SELECT DISTINCT e.form_id FROM %i e INNER JOIN %i m ON m.entry_id = e.entry_id WHERE m.meta_key LIKE %s LIMIT 500',
						self::entry_table(),
						self::meta_table(),
						$like
					)
				)
			);
			update_option(
				self::FORMS_CACHE_OPTION,
				array(
					'at'  => $now,
					'ids' => $ids,
				),
				false
			);
		}
		return array_values( array_unique( array_merge( $ids, Sync_Failure_Alerts_Settings::get()['extra_form_ids'] ) ) );
	}

	/**
	 * Re-create missing scheduled events. Site migrations, cron-cleaner plugins or a
	 * failed activation can remove them, which would otherwise stop monitoring silently.
	 *
	 * @return int Number of events re-created.
	 */
	public static function ensure_scheduled( $now = null ) {
		$now     = null === $now ? time() : (int) $now;
		$created = 0;
		if ( ! wp_next_scheduled( 'sync_failure_alerts_scan' ) ) {
			wp_schedule_event( $now + MINUTE_IN_SECONDS, 'sync_failure_alerts_15min', 'sync_failure_alerts_scan' );
			++$created;
		}
		if ( ! wp_next_scheduled( 'sync_failure_alerts_daily_summary' ) ) {
			wp_schedule_event( $now + HOUR_IN_SECONDS, 'daily', 'sync_failure_alerts_daily_summary' );
			++$created;
		}
		return $created;
	}

	public static function health() {
		$health = get_option( self::HEALTH_OPTION, array() );
		return is_array( $health ) ? $health : array();
	}

	private static function record_health( $now, $status, $message ) {
		$health = array(
			'last_run' => $now,
			'status'   => $status,
			'message'  => $message,
		);
		update_option( self::HEALTH_OPTION, $health, false );
		return $health;
	}

	private static function lock( $now ) {
		if ( add_option( self::LOCK_OPTION, $now, '', false ) ) {
			return true;
		}
		$held_since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $now - $held_since > 10 * MINUTE_IN_SECONDS ) {
			delete_option( self::LOCK_OPTION );
			return add_option( self::LOCK_OPTION, $now, '', false );
		}
		return false;
	}

	private static function unlock() {
		delete_option( self::LOCK_OPTION );
	}
}
