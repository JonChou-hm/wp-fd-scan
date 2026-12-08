<?php
namespace Attic\Quarantine;

use Attic\Support\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A batch is one user action: actor, timestamp, item count, optional note.
 * The Quarantine screen restores a whole batch in one click.
 */
final class Batch {

	public static function create( int $item_count, string $note = '' ): int {
		global $wpdb;

		$settings = Settings::load();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->insert(
			"{$wpdb->prefix}attic_quarantine_batches",
			[
				'created_at' => current_time( 'mysql' ),
				'created_by' => get_current_user_id(),
				'note'       => $note,
				'item_count' => $item_count,
				'purge_after' => gmdate(
					'Y-m-d H:i:s',
					time() + $settings->purge_after_days() * DAY_IN_SECONDS
				),
			]
		);

		return (int) $wpdb->insert_id;
	}

	public static function add_item(
		int $batch_id,
		string $target_type,
		string $target_key,
		array $payload,
		array $restore_hint
	): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; unique operational data, caching not applicable.
		$wpdb->insert(
			"{$wpdb->prefix}attic_quarantine",
			[
				'batch_id'     => $batch_id,
				'target_type'  => $target_type,
				'target_key'   => $target_key,
				'payload'      => wp_json_encode( $payload ),
				'restore_hint' => wp_json_encode( $restore_hint ),
			]
		);
	}

	public static function delete( int $batch_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; cleanup of empty batch.
		$wpdb->delete(
			"{$wpdb->prefix}attic_quarantine_batches",
			[ 'id' => $batch_id ]
		);
	}
}
