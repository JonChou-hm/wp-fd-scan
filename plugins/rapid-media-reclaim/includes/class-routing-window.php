<?php
/**
 * Conservative routing-check epochs, independent of quarantine age or purge permission.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fresh database reads and compare-and-swap fence every transition and probe callback. */
final class Routing_Window {
	const OPTION = 'safe_media_cleaner_routing_window';
	const FAULT  = 'safe_media_cleaner_routing_fault';
	const HOOK   = 'safe_media_cleaner_routing_check';
	const TTL    = 7200;

	/** Register bounded native cron and admin-only missed-event repair. */
	public static function init(): void {
		add_action( self::HOOK, array( Server_Watch::class, 'cron_probe' ) );
		add_action( 'admin_init', array( __CLASS__, 'repair' ) );
		add_action( 'updated_option', array( __CLASS__, 'changed' ), 10, 1 );
		add_action( 'added_option', array( __CLASS__, 'changed' ), 10, 1 );
		add_action( 'deleted_option', array( __CLASS__, 'changed' ), 10, 1 );
	}

	/**
	 * Invalidate immediately on relevant saved configuration changes, even if reverted later.
	 *
	 * @param string $name Changed option.
	 */
	public static function changed( string $name ): void {
		if ( in_array( $name, array( Settings::OPTION, 'home', 'siteurl', 'upload_path', 'upload_url_path', 'permalink_structure' ), true ) ) {
			self::interrupt( 'configuration_changed' );
			self::repair();
		}
	}

	/** Repair scheduling without performing network work during page rendering. */
	public static function repair(): void {
		self::status();
		Server_Watch::expire_probes();
		if ( empty( Settings::get()['request_watch'] ) ) {
			wp_clear_scheduled_hook( self::HOOK );
			return;
		}
		if ( ! empty( Settings::get()['request_watch'] ) && ! wp_next_scheduled( self::HOOK ) ) {
			if ( ! wp_schedule_event( time() + 60, 'hourly', self::HOOK ) ) {
				self::interrupt( 'scheduling_failed' );
			}
		}
	}

	/**
	 * Effective site scope fingerprint; URLs are never supplied by the caller.
	 *
	 * @return string Hash, without logging URLs or traffic history.
	 */
	public static function scope(): string {
		$uploads = wp_get_upload_dir();
		return hash( 'sha256', wp_json_encode( array( get_current_blog_id(), home_url(), site_url(), $uploads['baseurl'], $uploads['basedir'], Settings::get() ) ) );
	}

	/**
	 * Pure conservative transition, also used by deterministic synthetic-time tests.
	 *
	 * @param array  $state Previous state.
	 * @param int    $now Clock.
	 * @param string $scope Current configuration fingerprint.
	 * @param bool   $enabled Watch setting.
	 * @return array Normalized state; no historical timestamps are imported.
	 */
	public static function evaluate( array $state, int $now, string $scope, bool $enabled ): array {
		$valid  = isset( $state['version'], $state['scope'], $state['start'], $state['latest'], $state['expires'], $state['checked'], $state['pending'], $state['interruptions'], $state['reason'], $state['interrupted_at'], $state['last_success'] ) && 1 === $state['version'];
		$reason = ! $valid ? 'unknown' : '';
		if ( $valid ) {
			foreach ( array( 'start', 'latest', 'expires', 'checked', 'interruptions', 'interrupted_at', 'last_success' ) as $key ) {
				if ( ! is_int( $state[ $key ] ) || $state[ $key ] < 0 ) {
					$reason = 'invalid_state';
					$valid  = false;
				}
			}
			if ( ! $valid || ! is_string( $state['scope'] ) || ! is_string( $state['pending'] ) || ! is_string( $state['reason'] ) || ( '' !== $state['pending'] && ! preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $state['pending'] ) ) || $state['checked'] < $state['latest'] || ( ! $state['start'] && $state['expires'] ) || ( $state['start'] && ( '' !== $state['reason'] || $state['latest'] < $state['start'] || $state['last_success'] !== $state['latest'] || $state['expires'] !== $state['latest'] + self::TTL ) ) ) {
				$reason = 'invalid_state';
			} elseif ( $state['scope'] !== $scope ) {
				$reason = 'configuration_changed';
			} elseif ( $now < $state['checked'] || $now < $state['latest'] ) {
				$reason = 'clock_reversed';
			} elseif ( $state['start'] && $now >= $state['expires'] ) {
				$reason = 'expired';
			} elseif ( '' !== $state['pending'] && $now - $state['checked'] > 30 ) {
				$reason = 'worker_interrupted';
			}
		}
		if ( ! $enabled ) {
			$reason = 'disabled';
		}
		if ( '' !== $reason ) {
			if ( ! $valid ) {
				$state = array( 'interruptions' => 0 );
			}
			$changed = ! empty( $state['start'] ) || ! empty( $state['pending'] ) || ( $state['reason'] ?? '' ) !== $reason;
			$state   = array(
				'version'        => 1,
				'scope'          => $scope,
				'start'          => 0,
				'latest'         => $valid && 'clock_reversed' !== $reason ? max( 0, (int) $state['latest'] ) : 0,
				'last_success'   => $valid ? max( 0, (int) $state['last_success'] ) : 0,
				'expires'        => 0,
				'checked'        => $now,
				'pending'        => '',
				'interruptions'  => min( 2147483647, max( 0, (int) $state['interruptions'] ) + ( $changed ? 1 : 0 ) ),
				'reason'         => $reason,
				'interrupted_at' => $changed ? $now : (int) ( $state['interrupted_at'] ?? $now ),
			);
		}
		return $state;
	}

	/**
	 * Read authoritative serialized state, bypassing object/option caches.
	 *
	 * @param string $name Internal state or fault option.
	 * @return string|null Null includes database failure; neither gives credit.
	 */
	private static function raw( string $name = self::OPTION ): ?string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Authoritative state cannot use an option cache.
		return $wpdb->last_error || ! is_string( $value ) ? null : $value;
	}

	/**
	 * Persist and read back a revision-bound transition. No stale callback may recreate a row.
	 *
	 * @param string|null $before Expected exact bytes.
	 * @param array       $state Replacement state.
	 * @return bool Verified current transition.
	 */
	private static function save( ?string $before, array $state ): bool {
		global $wpdb;
		$after = wp_json_encode( $state );
		if ( null === $before ) {
			$result = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", self::OPTION, $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Unique site option is the initialization fence.
		} else {
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s", $after, self::OPTION, $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic compare-and-swap fences concurrent interruptions/status/probes.
		}
		wp_cache_delete( self::OPTION, 'options' );
		$ok = false !== $result && self::raw() === $after;
		if ( ! $ok ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", self::FAULT, wp_generate_uuid4() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Independent fault tombstone survives state-row write failures where the database still accepts it.
			wp_cache_delete( self::FAULT, 'options' );
		}
		return $ok;
	}

	/**
	 * Record a known gap, cancelling any in-flight probe and all prior elapsed credit.
	 *
	 * @param string $reason Internal bounded reason code.
	 */
	public static function interrupt( string $reason ): void {
		for ( $n = 0; $n < 3; ++$n ) {
			$raw                     = self::raw();
			$old                     = json_decode( (string) $raw, true );
			$state                   = self::evaluate( is_array( $old ) ? $old : array(), time(), self::scope(), true );
			$state['start']          = 0;
			$state['expires']        = 0;
			$state['pending']        = '';
			$state['checked']        = time();
			$state['reason']         = $reason;
			$state['interrupted_at'] = time();
			$state['interruptions']  = min( 2147483647, $state['interruptions'] + 1 );
			if ( self::save( $raw, $state ) ) {
				return;
			}
		}
		// Last-resort fail closed: losing diagnostics is preferable to retaining credit.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fail-closed fallback must bypass possibly stale negative option caches.
		wp_cache_delete( self::OPTION, 'options' );
	}

	/**
	 * Fresh state for status/preview/purge; no loopback and no cached verification.
	 *
	 * @return array Routing state only, never deletion authorization.
	 */
	public static function status(): array {
		$raw   = self::raw();
		$fault = self::raw( self::FAULT );
		global $wpdb;
		$read_failed = (bool) $wpdb->last_error;
		$old         = json_decode( (string) $raw, true );
		$state       = self::evaluate( is_array( $old ) ? $old : array(), time(), self::scope(), ! empty( Settings::get()['request_watch'] ) );
		if ( null !== $fault || $read_failed ) {
			self::interrupt( 'persistence_fault' );
			$state['start']   = 0;
			$state['expires'] = 0;
			$state['pending'] = '';
			$state['reason']  = 'persistence_fault';
			return $state;
		}
		if ( '' === $state['pending'] ) {
			$state['checked'] = time();
		}
		if ( ! self::save( $raw, $state ) ) {
			self::interrupt( 'persistence_or_contention' );
			$state['start']   = 0;
			$state['expires'] = 0;
			$state['reason']  = 'persistence_or_contention';
		}
		return $state;
	}

	/**
	 * Reserve a single probe callback, capturing the exact epoch revision.
	 *
	 * @return array|null Ticket, or unavailable/disabled/busy.
	 */
	public static function begin(): ?array {
		$fault = self::raw( self::FAULT );
		if ( null !== $fault ) {
			self::interrupt( 'persistence_recovery' );
			$reset = json_decode( (string) self::raw(), true );
			if ( ! is_array( $reset ) || ! empty( $reset['start'] ) || ! empty( $reset['pending'] ) ) {
				return null;
			}
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s", self::FAULT, $fault ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Clear only this fault revision after the old epoch was durably reset.
			wp_cache_delete( self::FAULT, 'options' );
			if ( null !== self::raw( self::FAULT ) || $wpdb->last_error ) {
				return null;
			}
		}
		$state = self::status();
		if ( empty( Settings::get()['request_watch'] ) || '' !== $state['pending'] ) {
			return null;
		}
		$raw              = wp_json_encode( $state );
		$state['pending'] = wp_generate_uuid4();
		$state['checked'] = time();
		return self::save( $raw, $state ) ? $state : null;
	}

	/**
	 * Accept only a fresh positive canary bound to its unchanged ticket/configuration.
	 *
	 * @param array $ticket Begin state.
	 * @param bool  $success Actual signed HTTP result.
	 */
	public static function finish( array $ticket, bool $success ): void {
		$now     = time();
		$current = self::evaluate( $ticket, $now, self::scope(), ! empty( Settings::get()['request_watch'] ) );
		if ( ! $success || '' === ( $ticket['pending'] ?? '' ) || $current !== $ticket || $now - $ticket['checked'] > 30 ) {
			self::interrupt( 'probe_failed_or_changed' );
			return;
		}
		$state                 = $ticket;
		$state['pending']      = '';
		$state['start']        = $state['start'] ? $state['start'] : $now;
		$state['latest']       = $now;
		$state['last_success'] = $now;
		$state['expires']      = $now + self::TTL;
		$state['checked']      = $now;
		$state['reason']       = '';
		if ( ! self::save( wp_json_encode( $ticket ), $state ) ) {
			self::interrupt( 'stale_probe_or_persistence' );
		}
	}

	/**
	 * Group window: every current sibling must qualify, independently of age permission.
	 *
	 * @param array $records All authoritative sibling records.
	 * @param array $state Fresh routing state.
	 * @param int   $now Clock, explicit for deterministic tests.
	 * @param int   $days Configured minimum.
	 * @return array Observation facts only.
	 */
	public static function group( array $records, array $state, int $now, int $days ): array {
		$start = (int) ( $state['start'] ?? 0 );
		$valid = $start > 0 && $now >= $start && $now < (int) ( $state['expires'] ?? 0 ) && ! empty( $records );
		foreach ( $records as $record ) {
			$created = strtotime( (string) ( $record['created_at'] ?? '' ) . ' UTC' );
			if ( ! $created || $created > $now || 'quarantined' !== ( $record['status'] ?? '' ) || ! empty( $record['hits'] ) || ( $record['recognized_seen'] ?? Request_Watcher::seen( (int) $record['attachment_id'] ) ) ) {
				$valid = false;
			}
			$start = max( $start, (int) $created );
		}
		$elapsed = $valid ? max( 0, $now - $start ) : 0;
		return array(
			'effective_start'          => $valid ? $start : 0,
			'expires_at'               => (int) ( $state['expires'] ?? 0 ),
			'latest_success_at'        => (int) ( $state['last_success'] ?? 0 ),
			'checked_at'               => $now,
			'elapsed_seconds'          => $elapsed,
			'required_days'            => max( 14, $days ),
			'verified_window_complete' => $valid && $elapsed >= max( 14, $days ) * DAY_IN_SECONDS,
			'manual_purge_is_separate' => true,
		);
	}
}
