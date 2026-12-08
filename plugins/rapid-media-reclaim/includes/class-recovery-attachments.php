<?php
/**
 * ID-preserving, journal-owned attachment reconstruction.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Never accepts arbitrary post fields or post meta from an archive. */
final class Recovery_Attachments {
	const MARKER = '_safe_media_cleaner_recovery_import';

	/**
	 * Current existing-post identity. Absence is explicit and never an empty post.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function identity( int $id ): array {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post ) {
			return array( 'missing' => true );
		}
		return array(
			'type'    => $post->post_type,
			'post'    => array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_date, $post->post_date_gmt, $post->post_status, $post->post_mime_type, $post->post_parent, $post->post_author, $post->guid ),
			'file'    => Recovery_Format::meta( $id, '_wp_attached_file' ),
			'meta'    => Recovery_Format::meta( $id, '_wp_attachment_metadata' ),
			'backups' => Recovery_Format::backups( $id ),
			'alt'     => Recovery_Format::meta( $id, '_wp_attachment_image_alt' ),
		);
	}

	/**
	 * Recheck all ID and metadata identities before each media mutation.
	 *
	 * @param array $job Durable confirmed job.
	 */
	public static function check( array $job ): void {
		foreach ( $job['plan']['items'] as $id => $item ) {
			$initial = $job['initial'][ $id ];
			$current = self::identity( $id );
			if ( ! empty( $initial['missing'] ) && ( empty( $item['context'] ) || ! Recovery_Format::context_matches( $item['context'] ) ) ) {
				self::fail();
			}
			if ( empty( $initial['missing'] ) ) {
				if ( $current !== $initial || 'attachment' !== ( $current['type'] ?? '' ) || $current['file'] !== $item['attached_file'] || ! self::same_metadata( $current['meta'], $item['metadata'] ) || ! current_user_can( 'edit_post', $id ) ) {
					self::fail();
				}
			} elseif ( empty( $current['missing'] ) && ( ! self::ours( $job, $id ) || ( '' !== $current['alt'] && $current['alt'] !== $item['context']['alt'] ) ) ) {
				self::fail();
			}
			if ( ! empty( $initial['missing'] ) && ! empty( $current['missing'] ) && 'attachments' !== $job['phase'] ) {
				self::fail();
			}
			if ( ! empty( $initial['missing'] ) && empty( $current['missing'] ) && 'attachments' !== $job['phase'] ) {
				$metadata = false === $item['metadata'] || array() === $item['metadata'] ? '' : $item['metadata'];
				if ( $current['file'] !== $item['attached_file'] || $current['meta'] !== $metadata || $current['backups'] !== $item['backup_sizes'] || $current['alt'] !== $item['context']['alt'] ) {
					self::fail();
				}
			}
		}
	}

	/**
	 * Establish exact journal ownership, including the insertion-before-meta crash window.
	 *
	 * @param array $job Durable job.
	 * @param int   $id Expected original ID.
	 */
	public static function ours( array $job, int $id ): bool {
		global $wpdb;
		$post        = get_post( $id );
		$reservation = $job['insertions'][ $id ] ?? '';
		if ( ! $post || ! $reservation || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || (int) $post->post_author !== $job['plan']['items'][ $id ]['context']['author_id'] || (int) $post->post_parent !== $job['plan']['items'][ $id ]['context']['parent_id'] ) {
			return false;
		}
		$fields = $job['plan']['items'][ $id ]['post'];
		foreach ( $fields as $key => $value ) {
			if ( 'guid' !== $key && $post->$key !== $value ) {
				return false;
			}
		}
		$marker = Recovery_Format::meta( $id, self::MARKER );
		if ( $marker === $job['token'] && in_array( $post->guid, array( $reservation, $fields['guid'] ), true ) ) {
			return true;
		}
		// Only the unguessable journal GUID plus exact expected fields may bridge a crash
		// before WordPress's meta_input hook. Never infer ownership from ID alone.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE guid=%s", $reservation ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- GUID reservation ownership must be checked against current rows.
		return ! $wpdb->last_error && '' === $marker && $post->guid === $reservation && 1 === (int) $count;
	}

	/**
	 * Rediscover an unexpected import_id fallback even if progress saving failed.
	 *
	 * @param array $job Durable insertion reservations.
	 * @throws \RuntimeException A fallback insertion requires manual review.
	 */
	public static function detect_review( array &$job ): void {
		global $wpdb;
		foreach ( $job['insertions'] as $original => $guid ) {
			$found = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE guid=%s LIMIT 2", $guid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Recover the reservation-to-progress crash window using a live GUID read.
			if ( $wpdb->last_error ) {
				self::fail();
			}
			foreach ( $found as $id ) {
				if ( (int) $id !== $original ) {
					$job['status']          = 'review';
					$job['review_id']       = (int) $id;
					$job['review_original'] = $original;
					Recovery_Import_Store::save( $job );
					throw new \RuntimeException( __( 'WordPress inserted a different attachment ID. Recovery is paused for manual review. No files or posts were deleted.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST encoded at presentation.
				}
			}
		}
	}

	/**
	 * Recreate one deleted attachment, preserving its original ID or stopping for review.
	 *
	 * @param array $job Durable job, updated on a fallback insertion race.
	 * @param int   $id Expected original ID.
	 * @throws \RuntimeException Insertion, metadata or ownership check failed.
	 */
	public static function ensure( array &$job, int $id ): void {
		if ( empty( $job['initial'][ $id ]['missing'] ) ) {
			return;
		}
		$item = $job['plan']['items'][ $id ];
		self::check( $job );
		if ( ! get_post( $id ) ) {
			$fields                   = $item['post'];
			$fields['guid']           = $job['insertions'][ $id ];
			$fields['import_id']      = $id;
			$fields['post_status']    = 'inherit';
			$fields['post_author']    = $item['context']['author_id'];
			$fields['post_parent']    = $item['context']['parent_id'];
			$fields['comment_status'] = 'closed';
			$fields['ping_status']    = 'closed';
			$fields['meta_input']     = array( self::MARKER => $job['token'] );
			$created                  = wp_insert_attachment( wp_slash( $fields ), false, $item['context']['parent_id'], true );
			if ( is_wp_error( $created ) || ! $created ) {
				self::fail();
			}
			if ( (int) $created !== $id ) {
				$job['status']          = 'review';
				$job['review_id']       = (int) $created;
				$job['review_original'] = $id;
				Recovery_Import_Store::save( $job );
				throw new \RuntimeException( __( 'Another writer occupied the original attachment ID during recovery. WordPress created a different ID. Recovery is paused for manual review; no posts or files were deleted.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded at presentation.
			}
		}
		clean_post_cache( $id );
		if ( ! self::ours( $job, $id ) ) {
			self::fail();
		}
		$values = array(
			self::MARKER                  => $job['token'],
			'_wp_attached_file'           => $item['attached_file'],
			'_wp_attachment_metadata'     => $item['metadata'],
			'_wp_attachment_backup_sizes' => $item['backup_sizes'],
			'_wp_attachment_image_alt'    => $item['context']['alt'],
		);
		foreach ( $values as $key => $value ) {
			self::check( $job );
			$before = Recovery_Format::meta( $id, $key );
			if ( '' !== $before && $before !== $value && ! ( '_wp_attachment_backup_sizes' === $key && array() === $value && array() === $before ) ) {
				self::fail();
			}
			// Never overwrite a metadata value added by another writer. Existing exact
			// values need no write; absence is repaired with unique additive insertion.
			// A concurrent duplicate is detected by the bounded readback, never deleted.
			if ( '' === $before && ! in_array( $value, array( '', false, array() ), true ) ) {
				add_post_meta( $id, $key, wp_slash( $value ), true );
			}
			$actual   = '_wp_attachment_backup_sizes' === $key ? Recovery_Format::backups( $id ) : Recovery_Format::meta( $id, $key );
			$expected = false === $value || array() === $value ? ( '_wp_attachment_backup_sizes' === $key ? array() : '' ) : $value;
			if ( $actual !== $expected ) {
				self::fail();
			}
		}
		// Core deliberately keeps the old GUID on wp_update_post(). Finalize only our
		// exact insertion reservation, using a compare-and-swap and a fresh readback.
		global $wpdb;
		self::check( $job );
		if ( get_post( $id )->guid !== $item['post']['guid'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Narrow CAS of a verified owned insertion reservation.
			$updated = $wpdb->update(
				$wpdb->posts,
				array( 'guid' => $item['post']['guid'] ),
				array(
					'ID'          => $id,
					'guid'        => $job['insertions'][ $id ],
					'post_type'   => 'attachment',
					'post_author' => $item['context']['author_id'],
				),
				array( '%s' ),
				array( '%d', '%s', '%s', '%d' )
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Narrow CAS of an owned insertion reservation; never update another post or unvalidated fields.
			if ( 1 !== $updated ) {
				self::fail();
			}
		}
		clean_post_cache( $id );
		if ( ! self::ours( $job, $id ) || get_post( $id )->guid !== $item['post']['guid'] ) {
			self::fail();
		}
	}

	/**
	 * Core represents missing metadata with false, empty strings or empty arrays.
	 *
	 * @param mixed $a Current value.
	 * @param mixed $b Planned value.
	 */
	private static function same_metadata( $a, $b ): bool {
		return $a === $b || ( in_array( $a, array( '', false, array() ), true ) && in_array( $b, array( '', false, array() ), true ) );
	}

	/**
	 * Refuse changed IDs/metadata; the caller retains its complete journal.
	 *
	 * @throws \RuntimeException A fresh identity check failed.
	 */
	private static function fail(): void {
		throw new \RuntimeException( __( 'An attachment ID, permission, or metadata changed, or reconstruction could not be verified. Recovery data was retained. Resolve the conflict and retry in Tools.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at presentation.
	}
}
