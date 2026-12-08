<?php
/**
 * WordPress-backed presence store.
 *
 * Uses object cache when available and a short-lived transient fallback
 * so active presence can work on standard WordPress hosting.
 *
 * @package DevlinGeoPulse\Presence
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Presence;

defined( 'ABSPATH' ) || exit;

final class WpPresenceStore implements PresenceStore {

	private const CACHE_GROUP = 'devlin_geo_pulse';
	private const CACHE_KEY   = 'presence_state';

	/**
	 * Persist a visitor record.
	 *
	 * @param string               $visitor_id Visitor identifier.
	 * @param array<string, mixed> $record Visitor record.
	 * @param int                  $ttl        Cache lifetime in seconds.
	 */
	public function save_visitor( string $visitor_id, array $record, int $ttl ): void {
		$records                = $this->get_records();
		$records[ $visitor_id ] = $record;

		$this->persist_records( $records, $ttl );
	}

	/**
	 * Return all currently active visitor records.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_active_visitors( int $timestamp ): array {
		$records        = $this->get_records();
		$active_records = $this->purge_expired_records( $records, $timestamp );

		if ( $active_records !== $records ) {
			$this->persist_records( $active_records, 15 );
		}

		return $active_records;
	}

	/**
	 * Delete selected active visitor records.
	 *
	 * @param array<string> $visitor_ids Active visitor identifiers.
	 */
	public function delete_visitors( array $visitor_ids ): void {
		$records = $this->get_records();

		foreach ( $visitor_ids as $visitor_id ) {
			if ( is_string( $visitor_id ) ) {
				unset( $records[ $visitor_id ] );
			}
		}

		$this->persist_records( $records, 15 );
	}

	/**
	 * Clear all active presence state.
	 */
	public function clear_all(): void {
		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
		delete_transient( $this->get_transient_key() );
	}

	/**
	 * Read the current backing records.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_records(): array {
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$records = get_transient( $this->get_transient_key() );

		return is_array( $records ) ? $records : array();
	}

	/**
	 * Persist the active state to cache and transient fallback.
	 *
	 * @param array<string, array<string, mixed>> $records Active records.
	 */
	private function persist_records( array $records, int $fallback_ttl ): void {
		if ( array() === $records ) {
			$this->clear_all();

			return;
		}

		$expires_at = array_map(
			static function ( array $record ): int {
				return isset( $record['expires_at'] ) ? (int) $record['expires_at'] : 0;
			},
			$records
		);

		$max_expiry = ! empty( $expires_at ) ? max( $expires_at ) : 0;
		$ttl        = max( $fallback_ttl, $max_expiry - time(), 15 );

		wp_cache_set( self::CACHE_KEY, $records, self::CACHE_GROUP, $ttl );
		set_transient( $this->get_transient_key(), $records, $ttl );
	}

	/**
	 * Remove expired visitors from the current record set.
	 *
	 * @param array<string, array<string, mixed>> $records Active records.
	 * @return array<string, array<string, mixed>>
	 */
	private function purge_expired_records( array $records, int $timestamp ): array {
		foreach ( $records as $visitor_id => $record ) {
			$expires_at = isset( $record['expires_at'] ) ? (int) $record['expires_at'] : 0;
			if ( $expires_at <= $timestamp ) {
				unset( $records[ $visitor_id ] );
			}
		}

		return $records;
	}

	/**
	 * Get the transient key.
	 */
	private function get_transient_key(): string {
		return 'devlin_geo_pulse_presence_state';
	}
}
