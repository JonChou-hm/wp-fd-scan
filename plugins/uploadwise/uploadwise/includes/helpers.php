<?php
/**
 * Helpers: files on disk, sizes, and the plugin's record of each image.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/**
 * Link to the plugin's admin page for the person looking at it now.
 * It carries the nonce that every tab, filter, search and notice on the admin screens is checked against.
 */
function imgw_base_url() {
	return add_query_arg( '_wpnonce', wp_create_nonce( 'imgw_admin' ), admin_url( 'upload.php?page=uploadwise' ) );
}

/**
 * A value from the address of an admin screen (tab, view, sort, search, page number...).
 * Only read when the link or form it came from carried this plugin's nonce; otherwise the screen shows its defaults.
 *
 * @param string $key Name.
 * @return string
 */
function imgw_get( $key ) {
	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), 'imgw_admin' ) ) {
		return '';
	}
	return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

/** File access through WordPress's own filesystem class. */
function imgw_fs() {
	static $fs = null;
	if ( null === $fs ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		if ( ! defined( 'FS_CHMOD_DIR' ) ) {
			define( 'FS_CHMOD_DIR', ( fileperms( ABSPATH ) & 0777 | 0755 ) );
		}
		if ( ! defined( 'FS_CHMOD_FILE' ) ) {
			define( 'FS_CHMOD_FILE', ( fileperms( ABSPATH . 'index.php' ) & 0777 | 0644 ) );
		}
		$fs = new WP_Filesystem_Direct( null );
	}
	return $fs;
}

/**
 * A size in bytes as text.
 *
 * @param int $bytes Bytes.
 * @return string
 */
function imgw_size( $bytes ) {
	$bytes = (float) $bytes;
	if ( $bytes <= 0 ) {
		return '0 KB';
	}
	return (string) size_format( $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 );
}

/** Image types that can be made smaller. The same three are written out in the queries that count them. */
function imgw_supported_mimes() {
	return array( 'image/jpeg', 'image/png', 'image/webp' );
}

/** Which image library the server has. */
function imgw_engine() {
	$editor = _wp_image_editor_choose();
	if ( 'WP_Image_Editor_Imagick' === $editor ) {
		return 'Imagick';
	}
	if ( 'WP_Image_Editor_GD' === $editor ) {
		return 'GD';
	}
	return $editor ? (string) $editor : '';
}

/**
 * A file's path inside the uploads folder, or false if it is somewhere else.
 *
 * @param string $path Full path.
 * @return string|false
 */
function imgw_rel( $path ) {
	$up   = wp_get_upload_dir();
	$base = trailingslashit( wp_normalize_path( $up['basedir'] ) );
	$path = wp_normalize_path( $path );
	return 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : false;
}

/**
 * The same key for an image and every resized copy of it:
 * 2024/05/photo-300x200.jpg, photo-scaled.jpg and photo.jpg all become 2024/05/photo.jpg.
 *
 * @param string $rel Path inside uploads.
 * @return string md5.
 */
function imgw_key( $rel ) {
	$rel = ltrim( (string) $rel, '/' );
	$rel = preg_replace( '/(?:-scaled|-rotated|-e\d{13}|-\d+x\d+)+(?=\.[a-z0-9]+$)/i', '', $rel );
	return md5( $rel );
}

/**
 * Every file on disk that belongs to an image: path => main, original, size or edit.
 *
 * @param int        $id   Attachment ID.
 * @param array|null $meta Attachment metadata, if already to hand.
 * @return array
 */
function imgw_files( $id, $meta = null ) {
	$main = get_attached_file( $id );
	if ( ! $main ) {
		return array();
	}
	if ( ! is_array( $meta ) ) {
		$meta = wp_get_attachment_metadata( $id );
	}
	$dir = trailingslashit( dirname( $main ) );
	$out = array( $main => 'main' );
	if ( is_array( $meta ) ) {
		if ( ! empty( $meta['original_image'] ) ) {
			$out[ $dir . wp_basename( $meta['original_image'] ) ] = 'original';
		}
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && ! isset( $out[ $dir . wp_basename( $size['file'] ) ] ) ) {
					$out[ $dir . wp_basename( $size['file'] ) ] = 'size';
				}
			}
		}
	}
	/* Copies WordPress keeps when an image is cropped or rotated in the media library. */
	$edits = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
	if ( is_array( $edits ) ) {
		foreach ( $edits as $size ) {
			if ( ! empty( $size['file'] ) && ! isset( $out[ $dir . wp_basename( $size['file'] ) ] ) ) {
				$out[ $dir . wp_basename( $size['file'] ) ] = 'edit';
			}
		}
	}
	return $out;
}

/**
 * Adds or refreshes the plugin's record of an image: its files and how much space they take.
 *
 * @param int        $id   Attachment ID.
 * @param array|null $meta Attachment metadata, if already to hand.
 */
function imgw_index_attachment( $id, $meta = null ) {
	global $wpdb;
	$id   = (int) $id;
	$main = get_attached_file( $id );
	if ( ! $main ) {
		return;
	}
	if ( ! is_array( $meta ) ) {
		$meta = wp_get_attachment_metadata( $id );
	}
	$bytes = 0;
	$count = 0;
	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		if ( is_file( $path ) ) {
			$bytes += (int) filesize( $path );
			++$count;
		}
	}
	$rel = imgw_rel( $main );
	/* The fingerprint is taken once, from the file as it was uploaded, so copies still match after one of them is optimised. */
	$hash = $wpdb->get_var( $wpdb->prepare( 'SELECT hash FROM %i WHERE attachment_id = %d', imgw_table( 'images' ), $id ) );
	if ( null === $hash || '' === $hash ) {
		$first = is_array( $meta ) && ! empty( $meta['original_image'] ) ? trailingslashit( dirname( $main ) ) . wp_basename( $meta['original_image'] ) : $main;
		$first = is_file( $first ) ? $first : $main;
		$hash  = is_file( $first ) ? (string) md5_file( $first ) : '';
	}
	$wpdb->query(
		$wpdb->prepare(
			'INSERT INTO %i (attachment_id, file_key, mime, width, height, files, bytes, scanned)
			VALUES (%d, %s, %s, %d, %d, %d, %d, %s)
			ON DUPLICATE KEY UPDATE file_key = VALUES(file_key), mime = VALUES(mime), width = VALUES(width), height = VALUES(height), files = VALUES(files), bytes = VALUES(bytes), scanned = VALUES(scanned)',
			imgw_table( 'images' ),
			$id,
			false === $rel ? '' : imgw_key( $rel ),
			(string) get_post_mime_type( $id ),
			is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0,
			is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0,
			$count,
			$bytes,
			gmdate( 'Y-m-d H:i:s' )
		)
	);
	if ( '' !== $hash ) {
		$wpdb->update( imgw_table( 'images' ), array( 'hash' => $hash ), array( 'attachment_id' => $id ), array( '%s' ), array( '%d' ) );
	}
}

/**
 * The plugin's record of one image.
 *
 * @param int $id Attachment ID.
 * @return object|null
 */
function imgw_row( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE attachment_id = %d', imgw_table( 'images' ), $id ) );
}

/** Headline figures for the whole library. */
function imgw_totals() {
	global $wpdb;
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COUNT(*) AS images,
			COALESCE(SUM(bytes), 0) AS bytes,
			COALESCE(SUM(CASE WHEN used = 0 AND keep = 0 THEN 1 ELSE 0 END), 0) AS unused,
			COALESCE(SUM(CASE WHEN used = 0 AND keep = 0 THEN bytes ELSE 0 END), 0) AS unused_bytes,
			COALESCE(SUM(CASE WHEN used = 1 OR ( used = 0 AND keep = 1 ) THEN 1 ELSE 0 END), 0) AS used,
			COALESCE(SUM(CASE WHEN keep = 1 THEN 1 ELSE 0 END), 0) AS kept,
			COALESCE(SUM(CASE WHEN files = 0 THEN 1 ELSE 0 END), 0) AS missing,
			COALESCE(SUM(CASE WHEN mime IN ('image/jpeg','image/png','image/webp') THEN 1 ELSE 0 END), 0) AS can_optimise,
			COALESCE(SUM(CASE WHEN used = 2 THEN 1 ELSE 0 END), 0) AS unchecked,
			COALESCE(SUM(saved), 0) AS saved,
			COALESCE(SUM(backup_bytes), 0) AS backup_bytes,
			COALESCE(SUM(CASE WHEN opt = 1 THEN 1 ELSE 0 END), 0) AS optimised,
			COALESCE(SUM(CASE WHEN opt = 0 AND mime IN ('image/jpeg','image/png','image/webp') THEN 1 ELSE 0 END), 0) AS todo,
			COALESCE(SUM(CASE WHEN conv = 1 THEN 1 ELSE 0 END), 0) AS conv,
			COALESCE(SUM(CASE WHEN conv = 0 AND mime IN ('image/jpeg','image/png') THEN 1 ELSE 0 END), 0) AS conv_todo,
			COALESCE(SUM(conv_bytes), 0) AS conv_bytes,
			COALESCE(SUM(conv_saved), 0) AS conv_saved
			FROM %i",
			imgw_table( 'images' )
		),
		ARRAY_A
	);
	return array_map( 'floatval', is_array( $row ) ? $row : array() );
}

/** When the library was last checked (timestamp), or 0. */
function imgw_last_scan() {
	return (int) get_option( 'imgw_last_scan', 0 );
}

/** Deleting is only offered while the last check is less than a day old. */
function imgw_scan_is_fresh() {
	return imgw_last_scan() > time() - DAY_IN_SECONDS;
}

/* Keep the record in step with the media library. */
add_filter(
	'wp_generate_attachment_metadata',
	function ( $meta, $id ) {
		if ( wp_attachment_is_image( $id ) ) {
			imgw_index_attachment( $id, $meta );
			$s = imgw_settings();
			if ( $s['auto'] ) {
				$done = imgw_optimise( $id, $meta, false );
				if ( ! is_wp_error( $done ) ) {
					$meta = $done['meta'];
				}
			}
		}
		return $meta;
	},
	20,
	2
);

add_action(
	'delete_attachment',
	function ( $id ) {
		global $wpdb;
		imgw_delete_backup( $id );
		$wpdb->delete( imgw_table( 'images' ), array( 'attachment_id' => (int) $id ), array( '%d' ) );
		$wpdb->delete( imgw_table( 'usage' ), array( 'attachment_id' => (int) $id ), array( '%d' ) );
	}
);
