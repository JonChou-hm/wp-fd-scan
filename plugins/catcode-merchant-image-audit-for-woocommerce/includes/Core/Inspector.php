<?php
/**
 * Measures one attachment the way Google Merchant Center will see it: the full-size file
 * WordPress serves at wp_get_attachment_url(), and looks for a larger original of it.
 *
 * Dimensions come from the attachment metadata WordPress wrote on upload; the file is read
 * only when the metadata has no size.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Inspector {

	/** Formats Google Merchant Center accepts for image_link (help page "Image link [image_link]"). */
	public const GOOGLE_MIMES = array( 'image/jpeg', 'image/webp', 'image/png', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/tiff' );

	/** @var array<string,array<string,mixed>> */
	private static $memo = array();

	public static function flush(): void {
		self::$memo = array();
	}

	/**
	 * @return array{id:int,width:int,height:int,bytes:int,mime:string,status:string,below_rec:int,better_id:int,better_w:int,better_h:int,better_kind:string,better_file:string}
	 */
	public static function measure( int $id, ?bool $check_file = null, bool $look_for_better = true ): array {
		if ( null === $check_file ) {
			$check_file = Settings::is_on( 'check_files' );
		}
		$memo_key = $id . '|' . ( $check_file ? 1 : 0 ) . '|' . ( $look_for_better ? 1 : 0 );
		if ( isset( self::$memo[ $memo_key ] ) ) {
			return self::$memo[ $memo_key ];
		}

		$out = array(
			'id'          => $id,
			'width'       => 0,
			'height'      => 0,
			'bytes'       => 0,
			'mime'        => '',
			'status'      => 'broken',
			'below_rec'   => 0,
			'better_id'   => 0,
			'better_w'    => 0,
			'better_h'    => 0,
			'better_kind' => '',
			'better_file' => '',
		);

		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type ) {
			self::$memo[ $memo_key ] = $out;
			return $out;
		}

		$out['mime'] = (string) get_post_mime_type( $id );
		$meta        = wp_get_attachment_metadata( $id );
		$meta        = is_array( $meta ) ? $meta : array();
		$file        = (string) get_attached_file( $id );
		$exists      = '' !== $file && file_exists( $file );

		if ( $check_file && ! $exists ) {
			self::$memo[ $memo_key ] = $out;
			return $out;
		}

		$width  = isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$height = isset( $meta['height'] ) ? (int) $meta['height'] : 0;
		if ( ( $width < 1 || $height < 1 ) && $exists ) {
			$size = wp_getimagesize( $file );
			if ( is_array( $size ) ) {
				$width  = (int) $size[0];
				$height = (int) $size[1];
			}
		}
		$bytes = isset( $meta['filesize'] ) ? (int) $meta['filesize'] : 0;
		if ( $bytes < 1 && $exists ) {
			$bytes = (int) filesize( $file );
		}

		$out['width']  = max( 0, $width );
		$out['height'] = max( 0, $height );
		$out['bytes']  = max( 0, $bytes );

		if ( $width < 1 || $height < 1 ) {
			// Not an image WordPress could read (a PDF, an SVG without a size, a damaged file).
			$out['status'] = 0 === strpos( $out['mime'], 'image/' ) ? 'broken' : 'format';
		} elseif ( ! in_array( $out['mime'], self::GOOGLE_MIMES, true ) ) {
			$out['status'] = 'format';
		} elseif ( $width * $height > Settings::GOOGLE_MAX_PIXELS || $bytes > Settings::GOOGLE_MAX_BYTES ) {
			$out['status'] = 'huge';
		} elseif ( $width < Settings::min_width() || $height < Settings::min_height() ) {
			$out['status'] = 'small';
		} else {
			$out['status'] = 'ok';
		}

		$out['below_rec'] = ( $width < Settings::GOOGLE_RECOMMENDED || $height < Settings::GOOGLE_RECOMMENDED ) ? 1 : 0;

		if ( $look_for_better && 'small' === $out['status'] ) {
			$out = array_merge( $out, self::better_original( $id, $file, $exists ) );
		}

		self::$memo[ $memo_key ] = $out;
		return $out;
	}

	/** Large enough for the configured minimum. */
	public static function big_enough( int $width, int $height ): bool {
		return $width >= Settings::min_width() && $height >= Settings::min_height();
	}

	/**
	 * A larger original of a small attachment, in this order:
	 *  - "edited":  the image was cropped or scaled in the WordPress image editor and the
	 *               untouched original is still kept as a backup ("Restore original image");
	 *  - "library": the file name ends in -300x300 (a thumbnail that was uploaded or imported as
	 *               an image of its own) and the full image with the same name is in the media library;
	 *  - "file":    the same, but the full image is a file in the same folder that is not in the
	 *               media library.
	 *
	 * @return array{better_id:int,better_w:int,better_h:int,better_kind:string,better_file:string}
	 */
	public static function better_original( int $id, string $file, bool $exists ): array {
		$none = array(
			'better_id'   => 0,
			'better_w'    => 0,
			'better_h'    => 0,
			'better_kind' => '',
			'better_file' => '',
		);

		// 1. A backup kept by the WordPress image editor.
		$backups = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		// Same test as WordPress uses for its "Restore original image" button: the backup is not the current file.
		$current = '' !== $file ? wp_basename( $file ) : '';
		if ( is_array( $backups ) && isset( $backups['full-orig'] ) && is_array( $backups['full-orig'] ) && ( ! isset( $backups['full-orig']['file'] ) || $current !== $backups['full-orig']['file'] ) ) {
			$w = isset( $backups['full-orig']['width'] ) ? (int) $backups['full-orig']['width'] : 0;
			$h = isset( $backups['full-orig']['height'] ) ? (int) $backups['full-orig']['height'] : 0;
			if ( self::big_enough( $w, $h ) ) {
				return array(
					'better_id'   => $id,
					'better_w'    => $w,
					'better_h'    => $h,
					'better_kind' => 'edited',
					'better_file' => isset( $backups['full-orig']['file'] ) ? (string) $backups['full-orig']['file'] : '',
				);
			}
		}

		// 2. and 3. A thumbnail-sized copy saved as an image of its own.
		$name = '' !== $file ? wp_basename( $file ) : wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) );
		if ( ! preg_match( '/^(.+)-(\d{2,4})x(\d{2,4})\.([a-z0-9]{3,4})$/i', $name, $m ) ) {
			return $none;
		}
		$base = $m[1];
		$ext  = $m[4];

		$found = self::library_match( $base, $ext, $id );
		if ( $found ) {
			return $found;
		}

		if ( $exists ) {
			$dir = trailingslashit( dirname( $file ) );
			foreach ( array( $base . '.' . $ext, $base . '-scaled.' . $ext ) as $candidate ) {
				$path = $dir . $candidate;
				if ( ! file_exists( $path ) ) {
					continue;
				}
				$size = wp_getimagesize( $path );
				if ( is_array( $size ) && self::big_enough( (int) $size[0], (int) $size[1] ) ) {
					return array(
						'better_id'   => 0,
						'better_w'    => (int) $size[0],
						'better_h'    => (int) $size[1],
						'better_kind' => 'file',
						'better_file' => $path,
					);
				}
			}
		}

		return $none;
	}

	/**
	 * Media library attachment whose file is "<base>.<ext>" or "<base>-scaled.<ext>".
	 * The lookup goes through the indexed post_name (WordPress derives it from the file name),
	 * then confirms the file name itself.
	 *
	 * @return array{better_id:int,better_w:int,better_h:int,better_kind:string,better_file:string}|null
	 */
	private static function library_match( string $base, string $ext, int $self_id ): ?array {
		global $wpdb;
		$slug = sanitize_title( $base );
		// sanitize_title() leaves only a-z, 0-9, "-", "_" and %-encoded bytes — nothing a regular
		// expression treats as special, so the slug goes into REGEXP as it is (no backslashes,
		// which MySQL 5.7, MySQL 8 and MariaDB read differently).
		if ( '' === $slug || ! preg_match( '/^[a-z0-9_%-]+$/', $slug ) ) {
			return null;
		}
		// The prefix alone is not enough: with numbered names ("item-5") hundreds of other
		// attachments share it ("item-50", "item-512-300x300"), and the real original fell out
		// of the 25 newest. Only the name itself, its "-scaled" copy and WordPress's "-2" twins pass.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- indexed lookup during an audit, the result is stored in the audit table.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_name LIKE %s AND post_name REGEXP %s AND ID <> %d ORDER BY ID DESC LIMIT 25",
				$wpdb->esc_like( $slug ) . '%',
				'^' . $slug . '(-scaled)?(-[0-9]+)?$',
				$self_id
			)
		);
		$wanted = array( strtolower( $base . '.' . $ext ), strtolower( $base . '-scaled.' . $ext ) );
		$best   = null;
		foreach ( (array) $ids as $candidate ) {
			$candidate = (int) $candidate;
			$rel       = strtolower( wp_basename( (string) get_post_meta( $candidate, '_wp_attached_file', true ) ) );
			if ( ! in_array( $rel, $wanted, true ) ) {
				continue;
			}
			$m = self::measure( $candidate, null, false );
			if ( 'ok' !== $m['status'] ) {
				continue;
			}
			if ( null === $best || $m['width'] * $m['height'] > $best['better_w'] * $best['better_h'] ) {
				$best = array(
					'better_id'   => $candidate,
					'better_w'    => $m['width'],
					'better_h'    => $m['height'],
					'better_kind' => 'library',
					'better_file' => '',
				);
			}
		}
		return $best;
	}
}
