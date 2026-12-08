<?php
/**
 * The "Added" tab: every attachment ever added through TagDuck, read from the attachments themselves.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\KeywordTerms;

defined( 'ABSPATH' ) || exit;

/**
 * The source is the attachment meta `_tagduck_import_item` (import rows are purged after 30 days), so the list
 * survives the purge and shrinks only when an attachment is trashed or permanently deleted.
 *
 * - Visibility: the user's own attachments; users who can edit others' posts see everyone's. Every row also needs
 *   `edit_post` on the attachment.
 * - Cost: one indexed query for the page, one query that primes the posts and their meta, then no per-row queries
 *   (everything is read from the object cache). Attachments added before this plugin version stored the original
 *   alt text and added time on the attachment get them copied over once, while their import row still exists.
 * - Keywords: the image's CURRENT "Image keywords" terms (read-only in the tab), from one term-cache query for the page.
 * - "Edited": the current alt text differs from what TagDuck wrote. When the original is unknown (older than the
 *   import rows and the meta) or TagDuck wrote none, a row is never marked edited.
 */
class AddedFeed {

	public const MAX_PER_PAGE = 100;

	/**
	 * Media functions.
	 *
	 * @var MediaWriter
	 */
	private MediaWriter $media;

	/**
	 * Tables.
	 *
	 * @var ImportRepository
	 */
	private ImportRepository $repo;

	/**
	 * Image keyword terms.
	 *
	 * @var KeywordTerms
	 */
	private KeywordTerms $terms;

	/**
	 * Constructor.
	 *
	 * @param MediaWriter|null      $media Media functions.
	 * @param ImportRepository|null $repo  Tables.
	 * @param KeywordTerms|null     $terms Image keyword terms.
	 */
	public function __construct( ?MediaWriter $media = null, ?ImportRepository $repo = null, ?KeywordTerms $terms = null ) {
		$this->media = $media ?? new MediaWriter();
		$this->repo  = $repo ?? new ImportRepository();
		$this->terms = $terms ?? new KeywordTerms();
	}

	/**
	 * Number of attachments the current user sees in the Added tab.
	 *
	 * @param int $user_id User.
	 * @return int
	 */
	public function count( int $user_id ): int {
		return $this->media->added_page( 1, 1, $this->author_scope( $user_id ) )['total'];
	}

	/**
	 * One page, newest first.
	 *
	 * @param int $user_id  User.
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows per page.
	 * @return array<string,mixed> `{ items, page, perPage, total, totalPages }`.
	 */
	public function page( int $user_id, int $page, int $per_page ): array {
		$page     = max( 1, $page );
		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$found    = $this->media->added_page( $page, $per_page, $this->author_scope( $user_id ) );
		$this->media->prime( $found['ids'] );
		$this->terms->prime( $found['ids'] );

		$infos  = array();
		$legacy = array();
		foreach ( $found['ids'] as $id ) {
			$infos[ $id ] = $this->media->added_info( $id );
			if ( null === $infos[ $id ]['original_alt'] && $infos[ $id ]['item'] > 0 ) {
				$legacy[] = $infos[ $id ]['item'];
			}
		}
		$rows = array() !== $legacy ? $this->repo->items_by_ids( $legacy ) : array();

		// Backfill writes post meta during this GET: bounded by the page size and idempotent (only rows without
		// the meta are written, and only once).
		$items = array();
		foreach ( $found['ids'] as $id ) {
			// Known limit: `total` comes from the query and cannot know per-row `edit_post`. The query already
			// scopes to the user's own attachments (or everyone's for `edit_others_posts`), so rows hidden here are
			// rare (a role change, a plugin that restricts attachments); a page may then show fewer than perPage.
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$info = $infos[ $id ];
			if ( null === $info['original_alt'] && isset( $rows[ $info['item'] ] ) ) {
				$row                  = $rows[ $info['item'] ];
				$info['original_alt'] = $row['description'];
				$info['added_at']     = $info['added_at'] ?? $row['added_at'];
				$this->media->mark_added( $id, $row['description'], $info['added_at'] );
			}
			$items[] = $this->row( $id, $info );
		}

		return array(
			'items'      => $items,
			'page'       => $page,
			'perPage'    => $per_page,
			'total'      => $found['total'],
			'totalPages' => max( 1, (int) ceil( $found['total'] / $per_page ) ),
		);
	}

	/**
	 * The row of one attachment.
	 *
	 * @param int                 $id   Attachment ID.
	 * @param array<string,mixed> $info Output of MediaWriter::added_info() (original alt / added time filled in where known).
	 * @return array<string,mixed>
	 */
	private function row( int $id, array $info ): array {
		$added    = null !== $info['added_at'] ? (int) $info['added_at'] : (int) $info['time'];
		$original = null !== $info['original_alt'] ? trim( (string) $info['original_alt'] ) : '';

		return array(
			'id'          => $id,
			'itemId'      => (int) $info['item'],
			'filename'    => (string) $info['file'],
			'alt'         => (string) $info['alt'],
			'originalAlt' => $original,
			'keywords'    => $this->terms->names( $id ),
			'edited'      => '' !== $original && trim( (string) $info['alt'] ) !== $original,
			'addedAt'     => $added,
			'addedLabel'  => TimeLabels::label( $added ),
			'addedDate'   => TimeLabels::date( $added ),
			'addedTime'   => TimeLabels::time( $added ),
			'thumbUrl'    => (string) $info['thumb'],
			'editUrl'     => admin_url( 'post.php?post=' . $id . '&action=edit' ),
			'libraryUrl'  => admin_url( 'upload.php?item=' . $id ),
		);
	}

	/**
	 * Author filter for the query: 0 when the user may see everyone's attachments.
	 *
	 * @param int $user_id User.
	 * @return int
	 */
	private function author_scope( int $user_id ): int {
		return current_user_can( 'edit_others_posts' ) ? 0 : $user_id;
	}
}
