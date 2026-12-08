<?php
/**
 * What still needs attention across a user's imports: the one place that decides "to review" and "unfinished".
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Everything is derived from the photo rows (no manual "close" step), so the "Unfinished imports" list on top of the
 * Import screen and the Review tab (list and count) can never disagree. Rules:
 *
 * - A photo is **to review** when it is `done`, has no live attachment (an attachment that was deleted or trashed
 *   does not count as added), was not removed, and its import is not expired (TagDuck no longer holds the file).
 * - A photo is **failed** when it failed or was rejected, was not removed, and its import is not expired.
 * - An import is **unfinished** (listed) when it is uploading or interrupted, or processing, or has at least one
 *   photo to review, or is expired but has results that were never added (listed until the user dismisses it).
 *   Fully handled imports (everything added, removed or failed-and-removed) are not listed. Failed photos alone
 *   do not keep an import listed; they are counted next to the Review tab and can be removed there.
 *
 * Imports are per user, like the rest of the Import screen. Two queries for all imports of the user (imports and
 * photos) plus one for the attachments of added photos.
 */
class ImportOverview {

	/** Upper bound of imports read per user (all of them in the retention window in practice). */
	public const MAX_IMPORTS = 200;

	/**
	 * Import operations.
	 *
	 * @var ImportService
	 */
	private ImportService $service;

	/**
	 * Tables.
	 *
	 * @var ImportRepository
	 */
	private ImportRepository $repo;

	/**
	 * Media functions.
	 *
	 * @var MediaWriter
	 */
	private MediaWriter $media;

	/**
	 * Entries built for the current user (per request).
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param ImportService|null    $service Import operations.
	 * @param ImportRepository|null $repo    Tables.
	 * @param MediaWriter|null      $media   Media functions.
	 */
	public function __construct( ?ImportService $service = null, ?ImportRepository $repo = null, ?MediaWriter $media = null ) {
		$this->repo    = $repo ?? new ImportRepository();
		$this->media   = $media ?? new MediaWriter();
		$this->service = $service ?? new ImportService( null, $this->repo, null, $this->media );
	}

	/**
	 * Photos to add and failed photos over all of the user's imports (what the Review tab shows).
	 *
	 * @param int $user_id User.
	 * @return array{toAdd:int,failed:int}
	 */
	public function counters( int $user_id ): array {
		$to_add = 0;
		$failed = 0;
		foreach ( $this->entries( $user_id ) as $entry ) {
			$to_add += count( $entry['toAdd'] );
			$failed += count( $entry['failed'] );
		}

		return array(
			'toAdd'  => $to_add,
			'failed' => $failed,
		);
	}

	/**
	 * The "Unfinished imports" list, newest first.
	 *
	 * @param int $user_id User.
	 * @return list<array<string,mixed>>
	 */
	public function unfinished( int $user_id ): array {
		$out = array();
		foreach ( $this->entries( $user_id ) as $entry ) {
			if ( $this->is_unfinished( $entry ) ) {
				$out[] = $this->summary( $entry );
			}
		}

		return $out;
	}

	/**
	 * One page of the Review tab.
	 *
	 * @param int    $user_id   User.
	 * @param int    $import_id Only this import (0 = all).
	 * @param string $which     `toAdd` (default) or `failed`.
	 * @param int    $page      Page, from 1.
	 * @param int    $per_page  Rows per page.
	 * @return array<string,mixed> `{ items, page, perPage, total, totalPages, counts: { toAdd, failed }, imports }`.
	 */
	public function review( int $user_id, int $import_id, string $which, int $page, int $per_page ): array {
		$entries = $this->entries( $user_id );
		$rows    = array();
		$imports = array();
		$counts  = array(
			'toAdd'  => 0,
			'failed' => 0,
		);
		foreach ( $entries as $entry ) {
			$to_add = count( $entry['toAdd'] );
			$failed = count( $entry['failed'] );
			if ( $to_add + $failed > 0 ) {
				$expires   = $this->service->expires_at( $entry['import'] );
				$imports[] = array(
					'id'           => (int) $entry['import']['id'],
					'createdAt'    => (int) $entry['import']['created_at'],
					'createdLabel' => TimeLabels::label( (int) $entry['import']['created_at'] ),
					'expiresAt'    => $expires,
					'expiresLabel' => TimeLabels::label( $expires ),
					'photos'       => $entry['total'],
					'toAdd'        => $to_add,
					'failed'       => $failed,
				);
			}
			if ( 0 !== $import_id && (int) $entry['import']['id'] !== $import_id ) {
				continue;
			}
			$counts['toAdd']  += $to_add;
			$counts['failed'] += $failed;
			foreach ( 'failed' === $which ? $entry['failed'] : $entry['toAdd'] as $item ) {
				$rows[] = array(
					'item'   => $item,
					'import' => $entry['import'],
				);
			}
		}

		$total = count( $rows );
		$slice = array_slice( $rows, ( max( 1, $page ) - 1 ) * $per_page, $per_page );
		$items = array();
		foreach ( $slice as $row ) {
			$view                = $this->service->item_view( $row['item'], false );
			$view['importId']    = (int) $row['import']['id'];
			$view['importLabel'] = TimeLabels::label( (int) $row['import']['created_at'] );
			$items[]             = $view;
		}

		return array(
			'items'      => $items,
			'page'       => max( 1, $page ),
			'perPage'    => $per_page,
			'total'      => $total,
			'totalPages' => max( 1, (int) ceil( $total / $per_page ) ),
			'counts'     => $counts,
			'imports'    => $imports,
		);
	}

	/**
	 * Whether an import has something the user still has to act on.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return bool
	 */
	private function is_unfinished( array $entry ): bool {
		switch ( $entry['state'] ) {
			case 'uploading':
			case 'interrupted':
			case Status::PROCESSING:
				return true;
			case Status::EXPIRED:
				return $entry['lost'] > 0;
		}
		if ( $entry['lost'] > 0 ) {
			// Canceled and past the retention window: same as expired.
			return true;
		}

		return count( $entry['toAdd'] ) > 0;
	}

	/**
	 * The row of the "Unfinished imports" list.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return array<string,mixed>
	 */
	private function summary( array $entry ): array {
		$import  = $entry['import'];
		$created = (int) $import['created_at'];
		$expires = $this->service->expires_at( $import );

		return array(
			'id'           => (int) $import['id'],
			'state'        => $entry['state'],
			'createdAt'    => $created,
			'createdLabel' => TimeLabels::label( $created ),
			'createdDate'  => TimeLabels::date( $created ),
			'createdTime'  => TimeLabels::time( $created ),
			'expiresAt'    => $expires,
			'expiresLabel' => TimeLabels::label( $expires ),
			'photos'       => $entry['total'],
			'counts'       => array(
				'toAdd'      => count( $entry['toAdd'] ),
				'failed'     => count( $entry['failed'] ),
				'added'      => $entry['added'],
				'processing' => $entry['processing'],
				'lost'       => $entry['lost'],
			),
		);
	}

	/**
	 * One entry per import of the user (newest first) with its photos sorted into the buckets above.
	 *
	 * @param int $user_id User.
	 * @return list<array<string,mixed>>
	 */
	private function entries( int $user_id ): array {
		if ( isset( $this->cache[ $user_id ] ) ) {
			return $this->cache[ $user_id ];
		}
		// Every import inside TagDuck's retention window can still hold something to act on, and older ones are
		// purged, so ask for a high cap instead of the repository's default of 50 (a heavy user would silently lose
		// older unfinished imports from the list and the counters).
		$imports = $this->repo->for_user( $user_id, self::MAX_IMPORTS );
		$items   = $this->repo->items_for( array_map( static fn( array $import ): int => (int) $import['id'], $imports ) );

		$attachment_ids = array();
		foreach ( $items as $rows ) {
			foreach ( $rows as $item ) {
				if ( null !== $item['attachment_id'] && Status::ITEM_DISMISSED !== $item['status'] ) {
					$attachment_ids[] = $item['attachment_id'];
				}
			}
		}
		$alive = array_flip( $this->media->existing_ids( $attachment_ids ) );

		$out = array();
		foreach ( $imports as $import ) {
			$state = $this->service->view_state( $import );
			// A canceled import is never "expired" by view_state(), but TagDuck deletes its files after the
			// retention window all the same: past it, its results are gone too.
			$expired = Status::EXPIRED === $state || ( Status::CANCELED === $state && $this->service->files_gone( $import ) );
			$entry   = array(
				'import'     => $import,
				'state'      => $state,
				'total'      => 0,
				'added'      => 0,
				'processing' => 0,
				'lost'       => 0,
				'toAdd'      => array(),
				'failed'     => array(),
			);
			foreach ( $items[ (int) $import['id'] ] ?? array() as $item ) {
				if ( Status::ITEM_DISMISSED === $item['status'] ) {
					continue;
				}
				++$entry['total'];
				if ( null !== $item['attachment_id'] && isset( $alive[ $item['attachment_id'] ] ) ) {
					++$entry['added'];
					continue;
				}
				// A deleted or trashed attachment: the photo is not added any more.
				$item['attachment_id'] = null;
				switch ( $item['status'] ) {
					case Status::ITEM_DONE:
						if ( $expired ) {
							++$entry['lost'];
						} else {
							$entry['toAdd'][] = $item;
						}
						break;
					case Status::ITEM_ERROR:
					case Status::ITEM_MODERATION:
						if ( ! $expired ) {
							$entry['failed'][] = $item;
						}
						break;
					case Status::ITEM_PENDING:
					case Status::ITEM_PROCESSING:
						++$entry['processing'];
						break;
				}
			}
			$out[] = $entry;
		}
		$this->cache[ $user_id ] = $out;

		return $out;
	}
}
