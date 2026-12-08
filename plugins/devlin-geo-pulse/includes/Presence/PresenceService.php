<?php
/**
 * Privacy-first live presence service.
 *
 * @package DevlinGeoPulse\Presence
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Presence;

defined( 'ABSPATH' ) || exit;

final class PresenceService {

	private PresenceStore $store;

	/**
	 * Callable used to retrieve the current Unix timestamp.
	 *
	 * @var callable():int
	 */
	private $time_provider;

	private int $ttl;

	/**
	 * Create the presence service.
	 *
	 * @param PresenceStore       $store         Backing store for active visitor records.
	 * @param callable():int|null $time_provider Optional clock for tests.
	 * @param int                 $ttl           Presence time-to-live in seconds.
	 */
	public function __construct( PresenceStore $store, ?callable $time_provider = null, int $ttl = 45 ) {
		$this->store         = $store;
		$this->time_provider = $time_provider ?? static function (): int {
			return time();
		};
		$this->ttl           = max( 15, $ttl );
	}

	/**
	 * Record or refresh a visitor presence heartbeat.
	 *
	 * @return array<string, mixed>
	 */
	public function record_presence( string $visitor_id, string $country_code, string $device_type, string $page_type = 'storefront' ): array {
		$timestamp   = $this->now();
		$visitor_key = $this->normalize_visitor_id( $visitor_id );
		$active      = $this->store->get_active_visitors( $timestamp );
		$existing    = isset( $active[ $visitor_key ] ) && is_array( $active[ $visitor_key ] ) ? $active[ $visitor_key ] : array();

		$record = array(
			'visitor_id'   => $visitor_key,
			'country_code' => CountryResolver::normalize_country_code( $country_code ),
			'device_type'  => $this->normalize_device_type( $device_type ),
			'page_type'    => $this->normalize_page_type( $page_type ),
			'first_seen'   => isset( $existing['first_seen'] ) ? (int) $existing['first_seen'] : $timestamp,
			'last_seen'    => $timestamp,
			'expires_at'   => $timestamp + $this->ttl,
		);

		$this->store->save_visitor( $visitor_key, $record, $this->ttl );

		return $this->build_summary( $this->store->get_active_visitors( $timestamp ), $timestamp );
	}

	/**
	 * Get a summary of active visitor presence.
	 *
	 * @return array<string, mixed>
	 */
	public function get_summary(): array {
		$timestamp = $this->now();

		return $this->build_summary( $this->store->get_active_visitors( $timestamp ), $timestamp );
	}

	/**
	 * Clear all active visitor state.
	 */
	public function reset(): void {
		$this->store->clear_all();
	}

	/**
	 * Remove active visitors whose identifiers share a common prefix.
	 *
	 * @param string $visitor_prefix Visitor identifier prefix.
	 * @return array<string, mixed>
	 */
	public function remove_visitors_by_prefix( string $visitor_prefix ): array {
		$timestamp = $this->now();
		$records   = $this->store->get_active_visitors( $timestamp );
		$prefix    = strtolower( trim( $visitor_prefix ) );
		$matches   = array();

		if ( '' === $prefix ) {
			return $this->build_summary( $records, $timestamp );
		}

		foreach ( array_keys( $records ) as $visitor_id ) {
			if ( is_string( $visitor_id ) && str_starts_with( $visitor_id, $prefix ) ) {
				$matches[] = $visitor_id;
			}
		}

		if ( array() !== $matches ) {
			$this->store->delete_visitors( $matches );
			$records = $this->store->get_active_visitors( $timestamp );
		}

		return $this->build_summary( $records, $timestamp );
	}

	/**
	 * Return the current TTL.
	 */
	public function get_ttl(): int {
		return $this->ttl;
	}

	/**
	 * Build a response payload from active records.
	 *
	 * @param array<string, array<string, mixed>> $records Active presence records.
	 * @param int                                 $now     Current timestamp.
	 * @return array<string, mixed>
	 */
	private function build_summary( array $records, int $now ): array {
		$country_counts           = array();
		$device_counts            = array();
		$new_visitors_last_minute = 0;

		foreach ( $records as $record ) {
			$country_code = isset( $record['country_code'] ) ? CountryResolver::normalize_country_code( (string) $record['country_code'] ) : 'XX';
			$device_type  = isset( $record['device_type'] ) ? $this->normalize_device_type( (string) $record['device_type'] ) : 'unknown';
			$first_seen   = isset( $record['first_seen'] ) ? (int) $record['first_seen'] : 0;

			if ( ! isset( $country_counts[ $country_code ] ) ) {
				$country_counts[ $country_code ] = 0;
			}

			if ( ! isset( $device_counts[ $device_type ] ) ) {
				$device_counts[ $device_type ] = 0;
			}

			++$country_counts[ $country_code ];
			++$device_counts[ $device_type ];

			if ( $first_seen >= ( $now - 60 ) ) {
				++$new_visitors_last_minute;
			}
		}

		arsort( $country_counts );
		ksort( $device_counts );

		$by_country = array();
		foreach ( $country_counts as $country_code => $visitors ) {
			$by_country[] = array(
				'country_code' => $country_code,
				'visitors'     => $visitors,
			);
		}

		$top_country = ! empty( $by_country ) ? (string) $by_country[0]['country_code'] : 'XX';

		return array(
			'active_visitors'          => count( $records ),
			'countries_active'         => count( $country_counts ),
			'top_country'              => $top_country,
			'new_visitors_last_minute' => $new_visitors_last_minute,
			'by_country'               => $by_country,
			'device_split'             => $device_counts,
			'generated_at'             => $now,
			'ttl'                      => $this->ttl,
		);
	}

	/**
	 * Return the current timestamp.
	 */
	private function now(): int {
		return (int) call_user_func( $this->time_provider );
	}

	/**
	 * Normalize a browser-generated visitor token.
	 */
	private function normalize_visitor_id( string $visitor_id ): string {
		$normalized = strtolower( trim( $visitor_id ) );
		$normalized = preg_replace( '/[^a-z0-9_-]/', '', $normalized ) ?? '';

		if ( '' === $normalized ) {
			return substr( hash( 'sha256', $visitor_id ), 0, 24 );
		}

		if ( 64 < strlen( $normalized ) ) {
			return substr( hash( 'sha256', $normalized ), 0, 24 );
		}

		return $normalized;
	}

	/**
	 * Normalize supported device buckets.
	 */
	private function normalize_device_type( string $device_type ): string {
		$normalized = strtolower( trim( $device_type ) );
		$allowed    = array( 'bot', 'desktop', 'mobile', 'tablet', 'unknown' );

		if ( ! in_array( $normalized, $allowed, true ) ) {
			return 'unknown';
		}

		return $normalized;
	}

	/**
	 * Normalize tracked page types.
	 */
	private function normalize_page_type( string $page_type ): string {
		$normalized = strtolower( trim( $page_type ) );
		$allowed    = array( 'archive', 'cart', 'checkout', 'home', 'page', 'product', 'storefront' );

		if ( ! in_array( $normalized, $allowed, true ) ) {
			return 'storefront';
		}

		return $normalized;
	}
}
