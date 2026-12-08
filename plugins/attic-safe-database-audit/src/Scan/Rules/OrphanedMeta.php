<?php
namespace Attic\Scan\Rules;

use Attic\Scan\Cursor;
use Attic\Scan\Finding;
use Attic\Support\Log;
use Attic\Support\Sql;

defined( 'ABSPATH' ) || exit;

/**
 * Rule 6: Orphaned meta entries.
 *
 * Finds meta rows whose parent row no longer exists:
 * - postmeta    → posts
 * - commentmeta → comments
 * - usermeta    → users
 * - termmeta    → terms
 *
 * Each table is scanned in a separate phase. Confidence is 'high' for
 * orphaned meta since the parent row is gone — the meta serves no purpose.
 *
 * Table names come from $wpdb properties, never from string concatenation:
 * users and usermeta are network-global and can be relocated entirely with
 * CUSTOM_USER_TABLE / CUSTOM_USER_META_TABLE, so $wpdb->prefix . 'usermeta'
 * is wrong on multisite and on any install using those constants.
 */
final class OrphanedMeta implements Rule {

	private const CHUNK = 500;

	/**
	 * @return array<int,array{meta:string, parent:string, fk:string, parent_pk:string, meta_pk:string, label:string}>
	 */
	private static function phases(): array {
		global $wpdb;

		return [
			[
				'meta'      => $wpdb->postmeta,
				'parent'    => $wpdb->posts,
				'fk'        => 'post_id',
				'parent_pk' => 'ID',
				'meta_pk'   => 'meta_id',
				'label'     => 'postmeta',
			],
			[
				'meta'      => $wpdb->commentmeta,
				'parent'    => $wpdb->comments,
				'fk'        => 'comment_id',
				'parent_pk' => 'comment_ID',
				'meta_pk'   => 'meta_id',
				'label'     => 'commentmeta',
			],
			[
				'meta'      => $wpdb->usermeta,
				'parent'    => $wpdb->users,
				'fk'        => 'user_id',
				'parent_pk' => 'ID',
				'meta_pk'   => 'umeta_id',
				'label'     => 'usermeta',
			],
			[
				'meta'      => $wpdb->termmeta,
				'parent'    => $wpdb->terms,
				'fk'        => 'term_id',
				'parent_pk' => 'term_id',
				'meta_pk'   => 'meta_id',
				'label'     => 'termmeta',
			],
		];
	}

	public function id(): string {
		return 'orphaned_meta';
	}

	public function label(): string {
		return __( 'Orphaned meta', 'attic-safe-database-audit' );
	}

	public function target_type(): string {
		return Finding::TYPE_META;
	}

	public function batch( Cursor $cursor ): array {
		$phases      = self::phases();
		$phase_index = (int) $cursor->stat( 'phase_index', 0 );

		if ( $phase_index >= count( $phases ) ) {
			return [
				[],
				new Cursor( 0, true, array_merge( $cursor->stats(), [
					'phase_index'  => $phase_index,
					'logged_phase' => 'done',
				] ) ),
			];
		}

		$phase = $phases[ $phase_index ];

		if ( (string) $phase_index !== (string) $cursor->stat( 'logged_phase' ) ) {
			Log::add( 'info', sprintf(
				/* translators: %s: meta table name */
				__( 'Scanning %s for orphaned entries…', 'attic-safe-database-audit' ),
				$phase['label']
			) );
		}

		return $this->scan_phase( $cursor, $phase, $phase_index, count( $phases ) );
	}

	/**
	 * @param array{meta:string, parent:string, fk:string, parent_pk:string, meta_pk:string, label:string} $phase
	 */
	private function scan_phase( Cursor $cursor, array $phase, int $phase_index, int $phase_count ): array {
		global $wpdb;

		// Identifiers are core table/column names quoted by Sql::id() (the %i
		// placeholder needs WordPress 6.2); values stay bound by prepare().
		$meta_pk   = Sql::id( $phase['meta_pk'] );
		$fk        = Sql::id( $phase['fk'] );
		$parent_pk = Sql::id( $phase['parent_pk'] );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifiers quoted by Sql::id() (%i needs WordPress 6.2); values stay bound by prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- orphan scan of core meta tables; no core API exposes parentless rows, and results are unique per scan.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.{$meta_pk} AS attic_meta_id, m.{$fk} AS attic_fk, m.meta_key AS attic_meta_key,
					LENGTH( m.meta_value ) AS attic_size
				FROM " . Sql::id( $phase['meta'] ) . ' m
				LEFT JOIN ' . Sql::id( $phase['parent'] ) . " p ON p.{$parent_pk} = m.{$fk}
				WHERE p.{$parent_pk} IS NULL
					AND m.{$meta_pk} > %d
				ORDER BY m.{$meta_pk} ASC
				LIMIT %d",
				$cursor->last_id,
				self::CHUNK + 1
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$has_more = is_array( $rows ) && count( $rows ) > self::CHUNK;
		$rows     = array_slice( (array) $rows, 0, self::CHUNK );

		$findings = [];
		foreach ( $rows as $row ) {
			Log::add( 'warn', sprintf(
				/* translators: 1: meta table, 2: meta key, 3: orphaned parent ID */
				__( 'Flagged: %1$s.%2$s (parent ID %3$d missing)', 'attic-safe-database-audit' ),
				$phase['label'],
				$row->attic_meta_key,
				(int) $row->attic_fk
			) );

			$findings[] = new Finding(
				[
					'rule'        => $this->id(),
					'target_type' => Finding::TYPE_META,
					// The row id is the addressable target — quarantine needs to
					// find exactly this row, and meta keys are not unique.
					'target_key'  => $phase['label'] . ':' . (int) $row->attic_meta_id,
					'size_bytes'  => (int) $row->attic_size,
					'confidence'  => Finding::CONF_HIGH,
					'evidence'    => [
						'reason'      => 'parent_row_missing',
						'meta_table'  => $phase['label'],
						'meta_id'     => (int) $row->attic_meta_id,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- an array key in the evidence payload, not a query argument.
						'meta_key'    => (string) $row->attic_meta_key,
						'parent_fk'   => (int) $row->attic_fk,
						'parent_name' => $phase['label'] === 'usermeta' ? 'users' : rtrim( $phase['label'], 'meta' ) . 's',
					],
				]
			);
		}

		$last = $rows ? (int) end( $rows )->attic_meta_id : $cursor->last_id;
		$done = ! $has_more && $phase_index + 1 >= $phase_count;

		if ( $done ) {
			Log::add( 'info', sprintf(
				/* translators: %d: number of orphaned meta rows */
				__( 'Orphaned meta scan complete: %d row(s) found.', 'attic-safe-database-audit' ),
				(int) $cursor->stat( 'found_so_far', 0 ) + count( $findings )
			) );
		}

		$new_cursor = new Cursor(
			// The keyset position is per-table. Carrying postmeta's watermark
			// into commentmeta would skip every row below it.
			$has_more ? $last : 0,
			$done,
			array_merge( $cursor->stats(), [
				'phase_index'  => $has_more ? $phase_index : $phase_index + 1,
				'logged_phase' => (string) $phase_index,
				'found_so_far' => (int) $cursor->stat( 'found_so_far', 0 ) + count( $findings ),
			] )
		);

		return [ $findings, $new_cursor ];
	}
}
