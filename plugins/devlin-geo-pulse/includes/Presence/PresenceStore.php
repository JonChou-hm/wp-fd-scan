<?php
/**
 * Presence store contract.
 *
 * @package DevlinGeoPulse\Presence
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Presence;

defined( 'ABSPATH' ) || exit;

interface PresenceStore {

	/**
	 * Persist a single active visitor record for the configured TTL window.
	 *
	 * @param string               $visitor_id Hashed anonymous visitor identifier.
	 * @param array<string, mixed> $record     Visitor presence record.
	 * @param int                  $ttl        Time-to-live in seconds.
	 */
	public function save_visitor( string $visitor_id, array $record, int $ttl ): void;

	/**
	 * Return all active visitor records for the given timestamp.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_active_visitors( int $timestamp ): array;

	/**
	 * Delete a subset of active visitor records.
	 *
	 * @param array<string> $visitor_ids Active visitor identifiers to remove.
	 */
	public function delete_visitors( array $visitor_ids ): void;

	/**
	 * Clear all active visitor state.
	 */
	public function clear_all(): void;
}
