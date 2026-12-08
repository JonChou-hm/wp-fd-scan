<?php
/**
 * The WordPress side of "Add to Media Library": temp files, sideload, attachment fields.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\KeywordTerms;
use TagDuck\Keywords;
use TagDuck\Queue\AttachmentStore;
use TagDuck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the wp-admin media functions so ImportResults stays testable (tests replace the class).
 * Processed photos are downloaded to the system temp directory — never to the public uploads folder — and
 * only `media_handle_sideload()` puts them there.
 */
class MediaWriter {

	private const META_ALT = '_wp_attachment_image_alt';

	/**
	 * Image keyword terms.
	 *
	 * @var KeywordTerms
	 */
	private KeywordTerms $terms;

	/**
	 * Attachment store (provenance of the terms).
	 *
	 * @var AttachmentStore
	 */
	private AttachmentStore $store;

	/**
	 * Constructor.
	 *
	 * @param KeywordTerms|null    $terms Image keyword terms.
	 * @param AttachmentStore|null $store Attachment store.
	 */
	public function __construct( ?KeywordTerms $terms = null, ?AttachmentStore $store = null ) {
		$this->terms = $terms ?? new KeywordTerms();
		$this->store = $store ?? new AttachmentStore();
	}

	/**
	 * A new, empty temp file in the system temp directory.
	 *
	 * @return string Path, '' on failure.
	 */
	public function temp_file(): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return wp_tempnam( 'tagduck-import-' );
	}

	/**
	 * Deletes a temp file if it is still there (a successful sideload moves it away).
	 *
	 * @param string $path Path.
	 * @return void
	 */
	public function delete_temp( string $path ): void {
		if ( '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Whether an attachment exists.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function exists( int $id ): bool {
		return $id > 0 && 'attachment' === get_post_type( $id ) && 'trash' !== get_post_status( $id );
	}

	/**
	 * URL of an image size of an attachment: the requested size, else the full file. '' when the attachment is
	 * gone or has no URL.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $size Registered image size name.
	 * @return string
	 */
	public function image_url( int $id, string $size ): string {
		if ( ! $this->exists( $id ) ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, $size );
		if ( is_array( $src ) && '' !== $src[0] ) {
			return $src[0];
		}
		$full = wp_get_attachment_url( $id );

		return is_string( $full ) ? $full : '';
	}

	/**
	 * Attachment made from an import photo row, found by its meta (survives a lost database write).
	 *
	 * @param int $item_id Photo row id.
	 * @return int Attachment ID, 0 when there is none.
	 */
	public function find_by_item( int $item_id ): int {
		$ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_key'               => AttachmentStore::META_IMPORT_ITEM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per add, indexed by post id afterwards.
				'meta_value'             => (string) $item_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			)
		);

		// A trashed attachment counts as missing (the photo can be added again).
		return isset( $ids[0] ) && 'trash' !== get_post_status( (int) $ids[0] ) ? (int) $ids[0] : 0;
	}

	/**
	 * Whether the caption setting is on (default off).
	 *
	 * @return bool
	 */
	public function caption_enabled(): bool {
		return Settings::write_caption();
	}

	/**
	 * Whether the image keywords are written as terms (default on).
	 *
	 * @return bool
	 */
	public function keywords_enabled(): bool {
		return Settings::write_keywords();
	}

	/**
	 * Adds keywords to the image as "Image keywords" terms. Only adds, never removes, and calling it again with
	 * the same keywords changes nothing (a repeated request, a retry after a half-finished add). The terms
	 * this call really added (not ones the image already had) are remembered as TagDuck's in `_tagduck_terms`.
	 * The ownership is saved BEFORE the terms are set, so a crash in between cannot lose it (a retry computes the
	 * same "added" set again); when the set fails the ownership is put back.
	 *
	 * @param int          $attachment_id Attachment ID.
	 * @param array<mixed> $keywords      Keywords (normalised here).
	 * @return bool False when the terms could not be written (nothing is left changed except created terms).
	 */
	public function add_keywords( int $attachment_id, array $keywords ): bool {
		$names = Keywords::normalize( $keywords );
		if ( array() === $names ) {
			return true;
		}
		$current = $this->terms->ids( $attachment_id );
		$new     = $this->terms->resolve_all( $names );
		if ( null === $new ) {
			return false;
		}
		$owned = $this->store->tagduck_terms( $attachment_id );
		$added = array_values( array_diff( $new, $current ) );
		if ( array() !== $added ) {
			$this->store->set_tagduck_terms( $attachment_id, array_values( array_unique( array_merge( $owned, $added ) ) ) );
		}
		if ( ! $this->terms->set( $attachment_id, array_values( array_unique( array_merge( $current, $new ) ) ) ) ) {
			if ( array() !== $added ) {
				$this->store->set_tagduck_terms( $attachment_id, $owned );
			}

			return false;
		}

		return true;
	}

	/**
	 * Moves the downloaded file into the Media Library under the given name (WordPress may add a suffix).
	 *
	 * @param string              $tmp_path  Downloaded file.
	 * @param string              $name      File name.
	 * @param array<string,mixed> $post_data Attachment fields (slashed).
	 * @return int|\WP_Error Attachment ID.
	 */
	public function sideload( string $tmp_path, string $name, array $post_data ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		return media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp_path,
			),
			0,
			null,
			$post_data
		);
	}

	/**
	 * Links the attachment to its photo row (used to find it again after a half-finished add).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $item_id       Photo row id.
	 * @return void
	 */
	public function tag_item( int $attachment_id, int $item_id ): void {
		update_post_meta( $attachment_id, AttachmentStore::META_IMPORT_ITEM, $item_id );
	}

	/**
	 * Writes the alt text.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $alt           Alt text.
	 * @return void
	 */
	public function set_alt( int $attachment_id, string $alt ): void {
		update_post_meta( $attachment_id, self::META_ALT, wp_slash( $alt ) );
	}

	/**
	 * The real file name after the sideload (wp_unique_filename may have added a suffix).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public function file_name( int $attachment_id ): string {
		$file = get_attached_file( $attachment_id );

		return is_string( $file ) ? wp_basename( $file ) : '';
	}

	/**
	 * Remembers what TagDuck wrote and when the photo was added, on the attachment itself: the import rows are
	 * purged after 30 days, the "Added" list must not depend on them.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $original_alt  Alt text TagDuck wrote ('' when there was none).
	 * @param ?int   $added_at      Unix time (UTC); null = leave unset (the post date is the fallback).
	 * @return void
	 */
	public function mark_added( int $attachment_id, string $original_alt, ?int $added_at ): void {
		update_post_meta( $attachment_id, AttachmentStore::META_IMPORT_ORIGINAL_ALT, wp_slash( $original_alt ) );
		if ( null !== $added_at ) {
			update_post_meta( $attachment_id, AttachmentStore::META_ADDED_AT, $added_at );
		}
	}

	/**
	 * Which of the given attachments still exist and are not in the trash (one query).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return list<int>
	 */
	public function existing_ids( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$found = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'post__in'               => $ids,
				'fields'                 => 'ids',
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'orderby'                => 'none',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_map( 'intval', $found );
	}

	/**
	 * One page of the attachments made through TagDuck, newest first. One indexed query on the import meta key
	 * (ordered by the primary key, so it stays fast with many thousands of attachments); trashed attachments are
	 * not included.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows per page.
	 * @param int $author   Only this author's attachments (0 = everyone's).
	 * @return array{ids:list<int>,total:int}
	 */
	public function added_page( int $page, int $per_page, int $author ): array {
		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_key'               => AttachmentStore::META_IMPORT_ITEM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed key; this is the Added list.
		);
		if ( $author > 0 ) {
			$args['author'] = $author;
		}

		return $this->run_query( $args );
	}

	/**
	 * Runs a WP_Query for IDs (tests replace this).
	 *
	 * @param array<string,mixed> $args `WP_Query` arguments.
	 * @return array{ids:list<int>,total:int}
	 */
	protected function run_query( array $args ): array {
		$query = new \WP_Query( $args );

		return array(
			'ids'   => array_values( array_map( 'intval', (array) $query->posts ) ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Loads the posts and their meta of a page of attachments into the object cache with one query each, so
	 * reading them row by row costs nothing.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	public function prime( array $ids ): void {
		if ( array() === $ids ) {
			return;
		}
		get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'post__in'               => $ids,
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'orderby'                => 'none',
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
	}

	/**
	 * What the Added list shows about one attachment. Call prime() for the page first: everything here is read
	 * from the object cache.
	 *
	 * @param int $id Attachment ID.
	 * @return array{item:int,original_alt:?string,added_at:?int,alt:string,file:string,thumb:string,time:int}
	 */
	public function added_info( int $id ): array {
		$original = metadata_exists( 'post', $id, AttachmentStore::META_IMPORT_ORIGINAL_ALT ) ? (string) get_post_meta( $id, AttachmentStore::META_IMPORT_ORIGINAL_ALT, true ) : null;
		$added    = get_post_meta( $id, AttachmentStore::META_ADDED_AT, true );
		$time     = get_post_time( 'U', true, $id );

		return array(
			'item'         => (int) get_post_meta( $id, AttachmentStore::META_IMPORT_ITEM, true ),
			'original_alt' => $original,
			'added_at'     => is_numeric( $added ) && (int) $added > 0 ? (int) $added : null,
			'alt'          => (string) get_post_meta( $id, self::META_ALT, true ),
			'file'         => $this->file_name( $id ),
			'thumb'        => $this->image_url( $id, 'thumbnail' ),
			'time'         => is_numeric( $time ) ? (int) $time : 0,
		);
	}
}
