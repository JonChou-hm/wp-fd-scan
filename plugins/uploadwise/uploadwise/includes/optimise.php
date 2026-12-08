<?php
/**
 * Making images smaller, keeping a copy of the originals, and putting them back.
 *
 * Everything is done on this server with the image library WordPress already uses
 * (Imagick or GD). Nothing is sent anywhere.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/** Folder inside uploads where untouched originals are kept. */
function imgw_backup_dir() {
	$up = wp_get_upload_dir();
	return trailingslashit( $up['basedir'] ) . 'uploadwise-backup';
}

/**
 * Where the untouched copy of a file is kept.
 *
 * @param string $path Full path of the file in uploads.
 * @return string|false
 */
function imgw_backup_path( $path ) {
	$rel = imgw_rel( $path );
	return false === $rel ? false : imgw_backup_dir() . '/' . $rel;
}

/**
 * Space taken by the kept originals of one image.
 *
 * @param int $id Attachment ID.
 * @return int
 */
function imgw_backup_bytes( $id ) {
	$meta = get_post_meta( $id, '_imgw_backup_meta', true );
	if ( ! is_array( $meta ) ) {
		return 0;
	}
	$bytes = 0;
	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		$b = imgw_backup_path( $path );
		if ( $b && is_file( $b ) ) {
			$bytes += (int) filesize( $b );
		}
	}
	return $bytes;
}

/**
 * Makes one image smaller: the main file, the full-size original WordPress keeps for large uploads, and every thumbnail.
 * A file is only replaced when the new one is at least 5% smaller.
 *
 * @param int        $id        Attachment ID.
 * @param array|null $meta      Attachment metadata, if already to hand.
 * @param bool       $save_meta Save the updated metadata (false while WordPress is still creating the image).
 * @return array|WP_Error saved (bytes), meta.
 */
function imgw_optimise( $id, $meta = null, $save_meta = true ) {
	global $wpdb;
	$id = (int) $id;
	if ( ! is_array( $meta ) ) {
		$meta = wp_get_attachment_metadata( $id );
	}
	if ( ! is_array( $meta ) ) {
		$meta = array();
	}
	$row = imgw_row( $id );
	if ( ! $row ) {
		imgw_index_attachment( $id, $meta );
		$row = imgw_row( $id );
	}
	if ( ! $row ) {
		return new WP_Error( 'imgw_missing', __( 'The image file could not be found.', 'uploadwise' ) );
	}
	if ( ! in_array( $row->mime, imgw_supported_mimes(), true ) ) {
		return new WP_Error( 'imgw_type', __( 'This type of image cannot be optimised.', 'uploadwise' ) );
	}
	if ( 1 === (int) $row->opt || 2 === (int) $row->opt ) {
		/* Already done. Compressing the same file twice only loses quality. */
		return array(
			'saved' => 0,
			'meta'  => $meta,
		);
	}

	$s      = imgw_settings();
	$fs     = imgw_fs();
	$images = imgw_table( 'images' );
	$orig   = $meta;
	$saved  = 0;
	$kept   = false;
	$main   = get_attached_file( $id );

	/* If the server runs out of memory part-way, the image is left marked as "could not be optimised" and skipped next time. */
	$wpdb->update( $images, array( 'opt' => 3 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
	wp_raise_memory_limit( 'image' );

	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		if ( 'edit' === $role || ! is_file( $path ) || false === imgw_rel( $path ) ) {
			continue;
		}
		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], imgw_supported_mimes(), true ) ) {
			continue;
		}
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			continue;
		}
		$resized = false;
		if ( 'size' !== $role ) {
			/* Turn photos the right way up before the camera's note about it is removed. */
			if ( method_exists( $editor, 'maybe_exif_rotate' ) && true === $editor->maybe_exif_rotate() ) {
				$resized = true;
			}
			$dim = $editor->get_size();
			if ( $s['max_dim'] && ( $dim['width'] > $s['max_dim'] || $dim['height'] > $s['max_dim'] ) ) {
				$editor->resize( $s['max_dim'], $s['max_dim'], false );
				$resized = true;
			}
		}
		if ( 'image/png' !== $type['type'] ) {
			$editor->set_quality( $s['quality'] );
		}
		$tmp = trailingslashit( dirname( $path ) ) . 'imgw-tmp-' . strtolower( wp_generate_password( 8, false ) ) . '-' . wp_basename( $path );
		$out = $editor->save( $tmp, $type['type'] );
		unset( $editor );
		if ( is_wp_error( $out ) || empty( $out['path'] ) || ! is_file( $out['path'] ) ) {
			continue;
		}
		$before = (int) filesize( $path );
		$after  = (int) filesize( $out['path'] );
		if ( $out['mime-type'] !== $type['type'] || $after <= 0 || $after > $before * 0.95 ) {
			wp_delete_file( $out['path'] );
			continue;
		}
		if ( $s['backup'] ) {
			$b = imgw_backup_path( $path );
			if ( ! is_file( $b ) ) {
				wp_mkdir_p( dirname( $b ) );
				if ( ! $fs->copy( $path, $b, false ) ) {
					wp_delete_file( $out['path'] );
					continue;
				}
			}
			$kept = true;
		}
		if ( ! $fs->move( $out['path'], $path, true ) ) {
			wp_delete_file( $out['path'] );
			continue;
		}
		$saved += $before - $after;

		/* Keep WordPress's own record of the file in step. */
		if ( $path === $main ) {
			$meta['filesize'] = $after;
			if ( $resized ) {
				$meta['width']  = (int) $out['width'];
				$meta['height'] = (int) $out['height'];
			}
		}
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $name => $size ) {
				if ( ! empty( $size['file'] ) && wp_basename( $size['file'] ) === wp_basename( $path ) && 'size' === $role ) {
					$meta['sizes'][ $name ]['filesize'] = $after;
				}
			}
		}
	}

	if ( $kept ) {
		if ( ! file_exists( imgw_backup_dir() . '/index.php' ) ) {
			$fs->put_contents( imgw_backup_dir() . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! is_array( get_post_meta( $id, '_imgw_backup_meta', true ) ) ) {
			update_post_meta( $id, '_imgw_backup_meta', wp_slash( $orig ) );
		}
	}
	if ( $saved && $save_meta ) {
		wp_update_attachment_metadata( $id, $meta );
	}

	imgw_index_attachment( $id, $meta );
	$wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET opt = %d, saved = saved + %d, backup_bytes = %d WHERE attachment_id = %d',
			$images,
			$saved ? 1 : 2,
			$saved,
			imgw_backup_bytes( $id ),
			$id
		)
	);
	/* The files have changed, so WebP or AVIF copies made from the old ones are made again. */
	if ( $saved && 1 === (int) $row->conv ) {
		imgw_convert( $id, $meta );
	}
	return array(
		'saved' => $saved,
		'meta'  => $meta,
	);
}

/**
 * Puts the untouched originals back.
 *
 * @param int $id Attachment ID.
 * @return true|WP_Error
 */
function imgw_restore( $id ) {
	global $wpdb;
	$id   = (int) $id;
	$orig = get_post_meta( $id, '_imgw_backup_meta', true );
	if ( ! is_array( $orig ) ) {
		return new WP_Error( 'imgw_no_backup', __( 'There is no saved original for this image.', 'uploadwise' ) );
	}
	$fs  = imgw_fs();
	$row = imgw_row( $id );
	foreach ( imgw_files( $id, $orig ) as $path => $role ) {
		$b = imgw_backup_path( $path );
		if ( $b && is_file( $b ) ) {
			$fs->move( $b, $path, true );
		}
	}
	wp_update_attachment_metadata( $id, $orig );
	delete_post_meta( $id, '_imgw_backup_meta' );
	imgw_index_attachment( $id, $orig );
	$wpdb->update(
		imgw_table( 'images' ),
		array(
			'opt'          => 0,
			'saved'        => 0,
			'backup_bytes' => 0,
		),
		array( 'attachment_id' => $id ),
		array( '%d', '%d', '%d' ),
		array( '%d' )
	);
	if ( $row && 1 === (int) $row->conv ) {
		imgw_convert( $id, $orig );
	}
	return true;
}

/**
 * Removes the kept originals of one image (the optimised image stays as it is).
 *
 * @param int $id Attachment ID.
 */
function imgw_delete_backup( $id ) {
	global $wpdb;
	$id   = (int) $id;
	$orig = get_post_meta( $id, '_imgw_backup_meta', true );
	if ( ! is_array( $orig ) ) {
		return;
	}
	foreach ( imgw_files( $id, $orig ) as $path => $role ) {
		$b = imgw_backup_path( $path );
		if ( $b && is_file( $b ) ) {
			wp_delete_file( $b );
		}
	}
	delete_post_meta( $id, '_imgw_backup_meta' );
	$wpdb->update( imgw_table( 'images' ), array( 'backup_bytes' => 0 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
}

/** Removes every kept original. */
function imgw_delete_all_backups() {
	global $wpdb;
	$dir = imgw_backup_dir();
	if ( is_dir( $dir ) ) {
		imgw_fs()->delete( $dir, true );
	}
	delete_post_meta_by_key( '_imgw_backup_meta' );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET backup_bytes = 0', imgw_table( 'images' ) ) );
}
