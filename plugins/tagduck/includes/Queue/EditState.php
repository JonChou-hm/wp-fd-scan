<?php
/**
 * Whether the text TagDuck wrote to an image was changed afterwards.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only: compares the current alt text and description with what TagDuck wrote on Accept / Add
 * (`AttachmentStore::written()`). Keywords and caption are not part of it. Images accepted before the written
 * text was recorded have nothing to compare with and are never "edited". It reads post meta and the post only,
 * which WordPress has already loaded for a list of images, so a list adds no queries per row.
 */
class EditState {

	/**
	 * State of one image.
	 *
	 * @param AttachmentStore $store Attachment store.
	 * @param int             $id    Attachment ID.
	 * @return array{edited:bool,text:string}|null Null when there is nothing to compare with; `text` = what TagDuck wrote.
	 */
	public static function of( AttachmentStore $store, int $id ): ?array {
		$written = $store->written( $id );
		if ( null === $written ) {
			return null;
		}
		$edited = self::flat( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) !== self::flat( $written['alt'] );
		if ( ! $edited && null !== $written['description'] ) {
			$edited = self::flat( (string) get_post_field( 'post_content', $id ) ) !== self::flat( $written['description'] );
		}

		return array(
			'edited' => $edited,
			'text'   => $written['alt'],
		);
	}

	/**
	 * Trims and collapses runs of whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function flat( string $text ): string {
		return trim( (string) preg_replace( '/\\s+/u', ' ', $text ) );
	}
}
