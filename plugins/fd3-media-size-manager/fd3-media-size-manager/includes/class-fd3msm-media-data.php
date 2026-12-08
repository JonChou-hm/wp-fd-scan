<?php
/**
 * Media Data Handler
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FD3MSM_Media_Data {

	/**
	 * Collect sizes, stats and cached usage for the whole library in one pass.
	 *
	 * Attachments are loaded in chunks of IDs so large libraries don't load
	 * every post object into memory at once.
	 *
	 * @return array { stats: array, items: array }
	 */
	public static function get_library_data() {
		$stats = array(
			'total_files'       => 0,
			'total_disk_bytes'  => 0,
			'images_count'      => 0,
			'images_disk_bytes' => 0,
			'videos_count'      => 0,
			'audio_count'       => 0,
			'documents_count'   => 0,
			'other_count'       => 0,
			'oversized_count'   => 0, // Files > 1MB.
			'missing_files'     => 0,
			'scanned_count'     => 0,
			'unused_count'      => 0,
			'unused_bytes'      => 0,
			'last_scan'         => 0,
		);
		$items = array();

		$ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$stats['total_files'] = count( $ids );

		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			// Load this chunk's posts and metadata in two queries instead of one per file.
			get_posts(
				array(
					'post_type'              => 'attachment',
					'post_status'            => 'inherit',
					'post__in'               => $chunk,
					'posts_per_page'         => count( $chunk ),
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $chunk as $id ) {
				$item    = self::get_item( $id );
				$items[] = $item;

				switch ( $item['type_group'] ) {
					case 'image':
						++$stats['images_count'];
						$stats['images_disk_bytes'] += $item['total_size'];
						break;
					case 'video':
						++$stats['videos_count'];
						break;
					case 'audio':
						++$stats['audio_count'];
						break;
					case 'document':
						++$stats['documents_count'];
						break;
					default:
						++$stats['other_count'];
				}

				if ( ! $item['file_exists'] ) {
					++$stats['missing_files'];
				}

				$stats['total_disk_bytes'] += $item['total_size'];

				if ( $item['total_size'] > MB_IN_BYTES ) {
					++$stats['oversized_count'];
				}

				if ( null !== $item['usage'] ) {
					++$stats['scanned_count'];
					$stats['last_scan'] = max( $stats['last_scan'], $item['usage']['time'] );
					if ( 0 === $item['usage']['count'] ) {
						++$stats['unused_count'];
						$stats['unused_bytes'] += $item['total_size'];
					}
				}
			}
		}

		return array(
			'stats' => $stats,
			'items' => $items,
		);
	}

	/**
	 * Size, dimension and usage details for one attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return array
	 */
	public static function get_item( $id ) {
		$attached_file = get_attached_file( $id );
		$file_exists   = ( $attached_file && file_exists( $attached_file ) );
		$is_image      = wp_attachment_is_image( $id );
		$mime_type     = (string) get_post_mime_type( $id );
		$extension     = $attached_file ? strtolower( pathinfo( $attached_file, PATHINFO_EXTENSION ) ) : '';

		$main_size        = $file_exists ? (int) filesize( $attached_file ) : 0;
		$subsizes_count   = 0;
		$subsizes_bytes   = 0;
		$missing_subsizes = 0;
		$dimensions       = '';
		$aspect_ratio     = '';
		$width            = 0;
		$height           = 0;

		if ( $is_image ) {
			$metadata = wp_get_attachment_metadata( $id );
			if ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
				$width        = (int) $metadata['width'];
				$height       = (int) $metadata['height'];
				$dimensions   = $width . ' × ' . $height;
				$aspect_ratio = self::calculate_aspect_ratio( $width, $height );
			}

			if ( $attached_file ) {
				$upload_dir = dirname( $attached_file );
				foreach ( self::get_extra_files( $metadata ) as $file ) {
					$path = $upload_dir . '/' . $file;
					if ( file_exists( $path ) ) {
						$subsizes_bytes += (int) filesize( $path );
						++$subsizes_count;
					} else {
						++$missing_subsizes;
					}
				}
			}
		}

		$post     = get_post( $id );
		$file_url = wp_get_attachment_url( $id );

		return array(
			'id'               => $id,
			'title'            => get_the_title( $id ),
			'filename'         => $attached_file ? wp_basename( $attached_file ) : __( 'Unknown File', 'fd3-media-size-manager' ),
			'file_exists'      => $file_exists,
			'is_image'         => $is_image,
			'mime_type'        => $mime_type,
			'extension'        => $extension,
			'type_group'       => self::get_file_type_group( $mime_type, $extension ),
			'dimensions'       => $dimensions,
			'aspect_ratio'     => $aspect_ratio,
			'width'            => $width,
			'height'           => $height,
			'main_size'        => $main_size,
			'total_size'       => $main_size + $subsizes_bytes,
			'subsizes_count'   => $subsizes_count,
			'subsizes_bytes'   => $subsizes_bytes,
			'missing_subsizes' => $missing_subsizes,
			'formatted_main'   => size_format( $main_size, 1 ),
			'formatted_total'  => size_format( $main_size + $subsizes_bytes, 1 ),
			'date'             => $post ? strtotime( $post->post_date ) : 0,
			'formatted_date'   => get_the_date( 'Y-m-d', $id ),
			'file_url'         => $file_url ? $file_url : '',
			'usage'            => FD3MSM_Usage::get_cached( $id ),
		);
	}

	/**
	 * File names of every generated size plus the unscaled original, safe to join to the upload folder.
	 *
	 * @param mixed $metadata Attachment metadata.
	 * @return string[]
	 */
	private static function get_extra_files( $metadata ) {
		$files = array();
		if ( ! is_array( $metadata ) ) {
			return $files;
		}
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
					// wp_basename() keeps a tampered value like "../../wp-config.php" inside the upload folder.
					$files[] = wp_basename( $size['file'] );
				}
			}
		}
		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$files[] = wp_basename( $metadata['original_image'] );
		}
		return array_unique( $files );
	}

	/**
	 * Get detailed breakdown of all generated sub-sizes for a single image.
	 *
	 * @param int $attachment_id
	 * @return array|false
	 */
	public static function get_subsizes_breakdown( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}

		$attached_file = get_attached_file( $attachment_id );
		if ( ! $attached_file || ! file_exists( $attached_file ) ) {
			return false;
		}

		$upload_dir      = dirname( $attached_file );
		$upload_url_base = dirname( wp_get_attachment_url( $attachment_id ) );
		$metadata        = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}

		$main_file_size = filesize( $attached_file );
		$main_width     = ! empty( $metadata['width'] ) ? (int) $metadata['width'] : 0;
		$main_height    = ! empty( $metadata['height'] ) ? (int) $metadata['height'] : 0;

		$breakdown = array(
			'attachment_id'  => $attachment_id,
			'title'          => get_the_title( $attachment_id ),
			'filename'       => wp_basename( $attached_file ),
			'main_size'      => $main_file_size,
			'formatted_main' => size_format( $main_file_size, 1 ),
			'main_url'       => wp_get_attachment_url( $attachment_id ),
			'dimensions'     => $main_width && $main_height ? $main_width . ' × ' . $main_height : '',
			'sizes'          => array(),
			'total_size'     => $main_file_size,
		);

		// Add original full size entry
		$breakdown['sizes'][] = array(
			'key'        => 'full',
			'name'       => __( 'Full / Original', 'fd3-media-size-manager' ),
			'file'       => wp_basename( $attached_file ),
			'width'      => $main_width,
			'height'     => $main_height,
			'dimensions' => $main_width && $main_height ? $main_width . ' × ' . $main_height : '',
			'filesize'   => $main_file_size,
			'formatted'  => size_format( $main_file_size, 1 ),
			'url'        => wp_get_attachment_url( $attachment_id ),
			'is_main'    => true,
		);

		// Check if there is an unscaled backup original (WP 5.3+)
		if ( ! empty( $metadata['original_image'] ) ) {
			$orig_name = wp_basename( $metadata['original_image'] );
			$orig_file = $upload_dir . '/' . $orig_name;
			if ( file_exists( $orig_file ) ) {
				$orig_size                = filesize( $orig_file );
				$breakdown['total_size'] += $orig_size;
				$breakdown['sizes'][]     = array(
					'key'        => 'original_backup',
					'name'       => __( 'Original Backup (Unscaled)', 'fd3-media-size-manager' ),
					'file'       => $orig_name,
					'width'      => 0,
					'height'     => 0,
					'dimensions' => __( 'Full Resolution', 'fd3-media-size-manager' ),
					'filesize'   => $orig_size,
					'formatted'  => size_format( $orig_size, 1 ),
					'url'        => $upload_url_base . '/' . rawurlencode( $orig_name ),
					'is_main'    => false,
				);
			}
		}

		// Add all intermediate generated thumbnail sizes
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_key => $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}

				$sub_name = wp_basename( $size_info['file'] );
				$sub_path = $upload_dir . '/' . $sub_name;
				$exists   = file_exists( $sub_path );
				$sub_size = $exists ? filesize( $sub_path ) : 0;

				if ( $exists ) {
					$breakdown['total_size'] += $sub_size;
				}

				$w = ! empty( $size_info['width'] ) ? (int) $size_info['width'] : 0;
				$h = ! empty( $size_info['height'] ) ? (int) $size_info['height'] : 0;

				$breakdown['sizes'][] = array(
					'key'        => $size_key,
					'name'       => ucwords( str_replace( array( '_', '-' ), ' ', $size_key ) ),
					'file'       => $sub_name,
					'width'      => $w,
					'height'     => $h,
					'dimensions' => $w && $h ? $w . ' × ' . $h : '',
					'filesize'   => $sub_size,
					'formatted'  => $exists ? size_format( $sub_size, 1 ) : __( 'Missing', 'fd3-media-size-manager' ),
					'url'        => $upload_url_base . '/' . rawurlencode( $sub_name ),
					'exists'     => $exists,
					'is_main'    => false,
				);
			}
		}

		$breakdown['formatted_total'] = size_format( $breakdown['total_size'], 1 );
		$breakdown['subsizes_count']  = count( $breakdown['sizes'] ) - 1;

		return $breakdown;
	}

	/**
	 * Calculate simplified aspect ratio from width and height.
	 *
	 * @param int $width
	 * @param int $height
	 * @return string
	 */
	public static function calculate_aspect_ratio( $width, $height ) {
		if ( $width <= 0 || $height <= 0 ) {
			return '';
		}

		$gcd     = self::greatest_common_divisor( $width, $height );
		$ratio_w = (int) ( $width / $gcd );
		$ratio_h = (int) ( $height / $gcd );

		// Simplify standard common ratios.
		$quotient = round( $width / $height, 2 );
		if ( self::near( $quotient, 1.0 ) ) {
			return '1:1';
		} elseif ( self::near( $quotient, 1.78 ) || ( 16 === $ratio_w && 9 === $ratio_h ) ) {
			return '16:9';
		} elseif ( self::near( $quotient, 1.33 ) || ( 4 === $ratio_w && 3 === $ratio_h ) ) {
			return '4:3';
		} elseif ( self::near( $quotient, 1.5 ) || ( 3 === $ratio_w && 2 === $ratio_h ) ) {
			return '3:2';
		} elseif ( self::near( $quotient, 0.56 ) || ( 9 === $ratio_w && 16 === $ratio_h ) ) {
			return '9:16';
		} elseif ( self::near( $quotient, 0.75 ) || ( 3 === $ratio_w && 4 === $ratio_h ) ) {
			return '3:4';
		} elseif ( self::near( $quotient, 2.33 ) || self::near( $quotient, 2.37 ) || self::near( $quotient, 2.39 ) ) {
			return '21:9';
		}

		if ( $ratio_w <= 20 && $ratio_h <= 20 ) {
			return $ratio_w . ':' . $ratio_h;
		}

		return $quotient . ':1';
	}

	/**
	 * Are two ratios equal to two decimal places?
	 *
	 * @param float $a First value.
	 * @param float $b Second value.
	 * @return bool
	 */
	private static function near( $a, $b ) {
		return abs( (float) $a - (float) $b ) < 0.005;
	}

	/**
	 * Compute greatest common divisor.
	 *
	 * @param int $a
	 * @param int $b
	 * @return int
	 */
	private static function greatest_common_divisor( $a, $b ) {
		$a = (int) $a;
		$b = (int) $b;
		while ( 0 !== $b ) {
			$remainder = $a % $b;
			$a         = $b;
			$b         = $remainder;
		}
		return $a;
	}

	/**
	 * Categorize MIME type and extension into a high-level group.
	 *
	 * @param string $mime_type
	 * @param string $extension
	 * @return string
	 */
	public static function get_file_type_group( $mime_type, $extension ) {
		$mime_type = strtolower( $mime_type );
		$extension = strtolower( $extension );

		if ( strpos( $mime_type, 'image' ) === 0 || in_array( $extension, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'avif', 'ico' ), true ) ) {
			return 'image';
		}

		if ( strpos( $mime_type, 'video' ) === 0 || in_array( $extension, array( 'mp4', 'mov', 'avi', 'wmv', 'flv', 'webm', 'mkv', 'm4v' ), true ) ) {
			return 'video';
		}

		if ( strpos( $mime_type, 'audio' ) === 0 || in_array( $extension, array( 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac', 'wma' ), true ) ) {
			return 'audio';
		}

		$doc_exts = array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf', 'csv', 'odt', 'ods' );
		if ( strpos( $mime_type, 'pdf' ) !== false || strpos( $mime_type, 'document' ) !== false || strpos( $mime_type, 'text' ) !== false || in_array( $extension, $doc_exts, true ) ) {
			return 'document';
		}

		$archive_exts = array( 'zip', 'rar', 'tar', 'gz', '7z' );
		if ( strpos( $mime_type, 'zip' ) !== false || in_array( $extension, $archive_exts, true ) ) {
			return 'archive';
		}

		return 'other';
	}
}
