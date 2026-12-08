<?php
/**
 * The tiles of one Library page.
 *
 * @package TagDuck
 */

namespace TagDuck\Library;

use TagDuck\Queue\AttachmentStore;
use TagDuck\Queue\EditState;
use TagDuck\Queue\FileSelector;
use TagDuck\Queue\State;

defined( 'ABSPATH' ) || exit;

/**
 * Everything is read in batches: one cache priming for the page (posts and meta), one query for
 * the featured-image links, one for the targets' titles. The number of SQL queries does not grow
 * with the number of tiles. No file is opened: format comes from the MIME type, size and
 * dimensions from the attachment metadata.
 */
class LibraryItems {

	/**
	 * Attachment store.
	 *
	 * @var AttachmentStore
	 */
	private AttachmentStore $attachments;

	/**
	 * Gallery index.
	 *
	 * @var GalleryIndex
	 */
	private GalleryIndex $gallery;

	/**
	 * Constructor.
	 *
	 * @param AttachmentStore|null $attachments Attachment store.
	 * @param GalleryIndex|null    $gallery     Gallery index.
	 */
	public function __construct( ?AttachmentStore $attachments = null, ?GalleryIndex $gallery = null ) {
		$this->attachments = $attachments ?? new AttachmentStore();
		$this->gallery     = $gallery ?? new GalleryIndex();
	}

	/**
	 * Tiles for the IDs, in the same order.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return list<array<string,mixed>>
	 */
	public function rows( array $ids ): array {
		$ids = array_values( array_map( 'intval', $ids ) );
		if ( array() === $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, true );

		$targets = $this->targets( $ids );
		$posts   = array_values( array_unique( array_values( $targets ) ) );
		if ( array() !== $posts ) {
			_prime_post_caches( $posts, false, false );
		}

		$rows = array();
		foreach ( $ids as $id ) {
			$rows[] = $this->row( $id, $targets[ $id ] ?? 0 );
		}

		return $rows;
	}

	/**
	 * Image ID → ID of the post it is attached to (parent, else featured image of, else product gallery).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int,int>
	 */
	private function targets( array $ids ): array {
		global $wpdb;
		$targets = array();
		foreach ( $ids as $id ) {
			$parent = (int) get_post_field( 'post_parent', $id );
			if ( $parent > 0 ) {
				$targets[ $id ] = $parent;
			}
		}
		$rest = array_values( array_diff( $ids, array_keys( $targets ) ) );
		if ( array() === $rest ) {
			return $targets;
		}

		$placeholders = implode( ',', array_fill( 0, count( $rest ), '%s' ) );
		$found        = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One batched lookup for the whole page.
			$wpdb->prepare(
				"SELECT meta_value AS image, MIN(post_id) AS owner FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ( {$placeholders} ) GROUP BY meta_value", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Core table name and a generated placeholder list.
				...array_map( 'strval', $rest )
			),
			ARRAY_A
		);
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			if ( is_array( $row ) && isset( $row['image'], $row['owner'] ) ) {
				$targets[ (int) $row['image'] ] = (int) $row['owner'];
			}
		}

		if ( LibraryQuery::woo_active() ) {
			$map = $this->gallery->map();
			foreach ( $rest as $id ) {
				if ( ! isset( $targets[ $id ] ) && isset( $map[ $id ] ) ) {
					$targets[ $id ] = $map[ $id ];
				}
			}
		}

		return $targets;
	}

	/**
	 * One tile.
	 *
	 * @param int $id     Attachment ID.
	 * @param int $target Post it is attached to (0 = none).
	 * @return array<string,mixed>
	 */
	private function row( int $id, int $target ): array {
		$mime     = (string) get_post_mime_type( $id );
		$file     = get_attached_file( $id );
		$filename = is_string( $file ) ? wp_basename( $file ) : '';
		$state    = $this->attachments->state( $id );
		$meta     = wp_get_attachment_metadata( $id );
		$meta     = is_array( $meta ) ? $meta : array();

		// The post (usually the product) the image belongs to: its title and the stored product text are only for people who may read it.
		$readable = $target > 0 && current_user_can( 'read_post', $target );
		$attached = null;
		if ( $readable ) {
			$attached = array(
				'type'  => (string) get_post_type( $target ),
				'title' => (string) get_the_title( $target ),
			);
		}
		$suggestion = 'suggested' === $state ? $this->attachments->suggestion( $id ) : null;
		// The text Accept would write (an edit made in Review wins over the AI text).
		$draft = 'suggested' === $state ? $this->attachments->draft( $id ) : '';

		$edit = State::ACCEPTED === $state ? EditState::of( $this->attachments, $id ) : null;

		return array(
			'id'             => $id,
			'filename'       => $filename,
			'title'          => (string) get_the_title( $id ),
			'mime'           => $mime,
			'format'         => strtoupper( (string) pathinfo( $filename, PATHINFO_EXTENSION ) ),
			'supported'      => in_array( $mime, FileSelector::ALLOWED_MIME, true ),
			'state'          => $state,
			'currentAlt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			// Accepted, then the alt text or description was changed by hand: what TagDuck wrote (for "Use TagDuck text").
			'edited'         => null !== $edit && $edit['edited'],
			'tagduckAlt'     => null !== $edit && $edit['edited'] ? $edit['text'] : '',
			'thumb'          => (string) wp_get_attachment_image_url( $id, 'medium' ),
			'full'           => (string) wp_get_attachment_image_url( $id, 'large' ),
			'original'       => (string) wp_get_attachment_url( $id ),
			'width'          => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'         => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'filesize'       => isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0,
			'uploaded'       => (int) get_post_time( 'U', true, $id ),
			'attachedTo'     => $attached,
			'productContext' => ( $target > 0 && ! $readable ) ? null : $this->attachments->product_context( $id ),
			'suggestion'     => '' !== $draft ? $draft : ( null === $suggestion ? '' : $suggestion['description'] ),
		);
	}
}
