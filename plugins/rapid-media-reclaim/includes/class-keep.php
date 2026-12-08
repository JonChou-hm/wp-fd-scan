<?php
/**
 * "Keep" marks: media the user never wants listed as unused.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep service. */
final class Keep {

	const META = '_safe_media_cleaner_keep';

	/**
	 * Update the keep flag for media items.
	 *
	 * @param array $ids Ids.
	 * @param bool  $keep Keep.
	 */
	public static function set( array $ids, bool $keep ): void {
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			if ( $keep ) {
				update_post_meta( $id, self::META, 1 );
			} else {
				delete_post_meta( $id, self::META );
			}
		}
	}

	/**
	 * Return whether an attachment is protected from cleanup.
	 *
	 * @param int $id Id.
	 */
	public static function is_kept( int $id ): bool {
		return (bool) get_post_meta( $id, self::META, true );
	}
}
