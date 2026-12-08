<?php
/**
 * Other formats.
 *
 * 1. Modern copies: a smaller WebP (or AVIF) copy is made beside each JPEG and PNG file, named photo.jpg.webp,
 *    and shown to visitors in place of the original. The original files and their addresses never change, so
 *    nothing on the site can break, and deleting the copies puts everything back exactly as it was.
 * 2. "Save a copy as": one image saved in another format as a new image in the media library.
 *
 * Everything is done on this server with the image library WordPress already uses.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables; every query with a value in it goes through $wpdb->prepare().

/** The formats this plugin can write: key => name, type, file ending. */
function imgw_formats() {
	return array(
		'webp' => array( 'WebP', 'image/webp', 'webp' ),
		'avif' => array( 'AVIF', 'image/avif', 'avif' ),
		'jpeg' => array( 'JPEG', 'image/jpeg', 'jpg' ),
		'png'  => array( 'PNG', 'image/png', 'png' ),
	);
}

/**
 * Can this server write a format?
 *
 * @param string $format webp, avif, jpeg or png.
 * @return bool
 */
function imgw_can_make( $format ) {
	static $can = array();
	$formats = imgw_formats();
	if ( ! isset( $formats[ $format ] ) ) {
		return false;
	}
	if ( ! isset( $can[ $format ] ) ) {
		$can[ $format ] = (bool) wp_image_editor_supports( array( 'mime_type' => $formats[ $format ][1] ) );
	}
	return $can[ $format ];
}

/** The format modern copies are made in: avif if chosen and possible, otherwise webp. '' when the server can make neither. */
function imgw_copy_format() {
	$s = imgw_settings();
	if ( 'avif' === $s['copy_format'] && imgw_can_make( 'avif' ) ) {
		return 'avif';
	}
	return imgw_can_make( 'webp' ) ? 'webp' : '';
}

/** The name of that format, for labels: "WebP" or "AVIF". */
function imgw_copy_name() {
	$formats = imgw_formats();
	$format  = imgw_copy_format();
	return $formats[ '' === $format ? 'webp' : $format ][0];
}

/** Image types that get a modern copy. The same two are written out in the queries that count them. */
function imgw_copy_sources() {
	return array( 'image/jpeg', 'image/png' );
}

/**
 * Removes the modern copies of one image (in either format).
 *
 * @param int        $id   Attachment ID.
 * @param array|null $meta Attachment metadata, if already to hand.
 */
function imgw_remove_copies( $id, $meta = null ) {
	global $wpdb;
	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		foreach ( array( 'webp', 'avif' ) as $ext ) {
			if ( is_file( $path . '.' . $ext ) ) {
				wp_delete_file( $path . '.' . $ext );
			}
		}
	}
	$wpdb->update(
		imgw_table( 'images' ),
		array(
			'conv'       => 0,
			'conv_bytes' => 0,
			'conv_saved' => 0,
		),
		array( 'attachment_id' => (int) $id ),
		array( '%d', '%d', '%d' ),
		array( '%d' )
	);
}

/**
 * Makes a modern copy of each of an image's files. A copy is only kept when it is smaller than the file it stands in for.
 *
 * @param int        $id   Attachment ID.
 * @param array|null $meta Attachment metadata, if already to hand.
 * @return array|WP_Error copies (how many were kept), saved (bytes).
 */
function imgw_convert( $id, $meta = null ) {
	global $wpdb;
	$id     = (int) $id;
	$format = imgw_copy_format();
	if ( '' === $format ) {
		return new WP_Error( 'imgw_format', __( 'Your server cannot make WebP images. Your host can switch this on.', 'uploadwise' ) );
	}
	if ( ! is_array( $meta ) ) {
		$meta = wp_get_attachment_metadata( $id );
	}
	$row = imgw_row( $id );
	if ( ! $row ) {
		imgw_index_attachment( $id, $meta );
		$row = imgw_row( $id );
	}
	if ( ! $row || ! in_array( $row->mime, imgw_copy_sources(), true ) ) {
		return new WP_Error( 'imgw_type', __( 'Copies are only made of JPEG and PNG images.', 'uploadwise' ) );
	}

	$formats = imgw_formats();
	$mime    = $formats[ $format ][1];
	$s       = imgw_settings();
	$images  = imgw_table( 'images' );
	$copies  = 0;
	$bytes   = 0;
	$saved   = 0;

	imgw_remove_copies( $id, $meta );
	/* If the server runs out of memory part-way, the image is left marked as "no copy to be had" and skipped next time. */
	$wpdb->update( $images, array( 'conv' => 2 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
	wp_raise_memory_limit( 'image' );

	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		/* The full-size original WordPress keeps for large uploads is never shown on the site, so it needs no copy. */
		if ( 'edit' === $role || 'original' === $role || ! is_file( $path ) || false === imgw_rel( $path ) ) {
			continue;
		}
		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], imgw_copy_sources(), true ) ) {
			continue;
		}
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			continue;
		}
		$editor->set_quality( $s['quality'] );
		$out = $editor->save( $path . '.' . $formats[ $format ][2], $mime );
		unset( $editor );
		if ( is_wp_error( $out ) || empty( $out['path'] ) || ! is_file( $out['path'] ) ) {
			continue;
		}
		$before = (int) filesize( $path );
		$after  = (int) filesize( $out['path'] );
		if ( $out['mime-type'] !== $mime || $out['path'] !== $path . '.' . $formats[ $format ][2] || $after <= 0 || $after >= $before ) {
			wp_delete_file( $out['path'] );
			continue;
		}
		++$copies;
		$bytes += $after;
		$saved += $before - $after;
	}

	$wpdb->update(
		$images,
		array(
			'conv'       => $copies ? 1 : 2,
			'conv_bytes' => $bytes,
			'conv_saved' => $saved,
		),
		array( 'attachment_id' => $id ),
		array( '%d', '%d', '%d' ),
		array( '%d' )
	);
	return array(
		'copies' => $copies,
		'saved'  => $saved,
	);
}

/** Removes every modern copy. */
function imgw_remove_all_copies() {
	global $wpdb;
	do {
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT attachment_id FROM %i WHERE conv = 1 LIMIT 200', imgw_table( 'images' ) ) );
		foreach ( $ids as $id ) {
			imgw_remove_copies( (int) $id );
		}
	} while ( $ids );
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET conv = 0, conv_bytes = 0, conv_saved = 0', imgw_table( 'images' ) ) );
}

/**
 * Saves one image in another format as a new image in the media library. The image it was made from is left as it is.
 * Called from the admin screens, where WordPress has already loaded what is needed to make an image's smaller sizes.
 *
 * @param int    $id     Attachment ID.
 * @param string $format webp, avif, jpeg or png.
 * @return int|WP_Error The new image's ID.
 */
function imgw_copy_as( $id, $format ) {
	$id      = (int) $id;
	$formats = imgw_formats();
	$source  = (string) get_attached_file( $id );
	if ( ! isset( $formats[ $format ] ) || ! imgw_can_make( $format ) || ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		return new WP_Error( 'imgw_format', __( 'Your server cannot make that type of image.', 'uploadwise' ) );
	}
	if ( '' === $source || ! is_file( $source ) ) {
		return new WP_Error( 'imgw_missing', __( 'The image file could not be found.', 'uploadwise' ) );
	}
	if ( get_post_mime_type( $id ) === $formats[ $format ][1] ) {
		return new WP_Error( 'imgw_same', __( 'This image is already in that format.', 'uploadwise' ) );
	}
	wp_raise_memory_limit( 'image' );
	$editor = wp_get_image_editor( $source );
	if ( is_wp_error( $editor ) ) {
		return new WP_Error( 'imgw_open', __( 'This image could not be opened.', 'uploadwise' ) );
	}
	$s = imgw_settings();
	if ( 'png' !== $format ) {
		$editor->set_quality( $s['quality'] );
	}
	$dir  = dirname( $source );
	$stem = preg_replace( '/(?:-scaled|-rotated|-e\d{13})*\.[a-z0-9]+$/i', '', wp_basename( $source ) );
	$name = wp_unique_filename( $dir, $stem . '.' . $formats[ $format ][2] );
	$out  = $editor->save( trailingslashit( $dir ) . $name, $formats[ $format ][1] );
	unset( $editor );
	if ( is_wp_error( $out ) || empty( $out['path'] ) || ! is_file( $out['path'] ) ) {
		return new WP_Error( 'imgw_save', __( 'The copy could not be saved.', 'uploadwise' ) );
	}

	$old = get_post( $id );
	$new = wp_insert_attachment(
		wp_slash(
			array(
				'post_title'     => $old->post_title,
				'post_excerpt'   => $old->post_excerpt,
				'post_content'   => $old->post_content,
				'post_mime_type' => $formats[ $format ][1],
				'post_status'    => 'inherit',
			)
		),
		$out['path'],
		0,
		true
	);
	if ( is_wp_error( $new ) ) {
		wp_delete_file( $out['path'] );
		return $new;
	}
	wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $out['path'] ) );
	$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
	if ( '' !== $alt ) {
		update_post_meta( $new, '_wp_attachment_image_alt', wp_slash( $alt ) );
	}
	$terms = get_the_terms( $id, 'imgw_folder' );
	if ( is_array( $terms ) && $terms ) {
		imgw_set_folder( $new, (int) $terms[0]->term_id );
	}
	return (int) $new;
}

/**
 * The address of an image file's modern copy, if it has one. Otherwise the address it was given.
 *
 * @param string $url Address of a file in uploads.
 * @return string
 */
function imgw_copy_url( $url ) {
	static $seen = array(), $base = null, $dir = null, $ext = null;
	if ( null === $base ) {
		$up   = wp_get_upload_dir();
		$base = trailingslashit( $up['baseurl'] );
		$dir  = trailingslashit( $up['basedir'] );
		$fmt  = imgw_formats();
		$ext  = imgw_copy_format();
		$ext  = '' === $ext ? '' : $fmt[ $ext ][2];
	}
	$url = (string) $url;
	if ( isset( $seen[ $url ] ) ) {
		return $seen[ $url ];
	}
	$out = $url;
	if ( '' !== $ext && 0 === strpos( $url, $base ) && preg_match( '/\.(?:jpe?g|png)$/i', $url ) ) {
		$rel = rawurldecode( substr( $url, strlen( $base ) ) );
		if ( false === strpos( $rel, '..' ) && is_file( $dir . $rel . '.' . $ext ) ) {
			$out = $url . '.' . $ext;
		}
	}
	$seen[ $url ] = $out;
	return $out;
}

/**
 * The same for a list of addresses with widths, as in an image's "srcset".
 *
 * @param string $srcset Addresses.
 * @return string
 */
function imgw_copy_srcset( $srcset ) {
	$parts = array();
	foreach ( explode( ',', (string) $srcset ) as $part ) {
		$bits = preg_split( '/\s+/', trim( $part ), 2 );
		if ( '' === $bits[0] ) {
			continue;
		}
		$parts[] = imgw_copy_url( $bits[0] ) . ( isset( $bits[1] ) ? ' ' . $bits[1] : '' );
	}
	return implode( ', ', $parts );
}

/**
 * Should visitors be shown the copies on this page load?
 * Not in the admin screens or the editor (so the original address is what gets saved into your pages),
 * not in feeds, and not while an email is being written, because many email programs cannot show these formats.
 */
function imgw_serving() {
	$s = imgw_settings();
	if ( ! $s['copy_serve'] || is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_cron() ) {
		return false;
	}
	return ! did_action( 'woocommerce_email_header' ) && ! doing_filter( 'wp_mail' );
}

/* Images WordPress prints itself: featured images, product images, galleries, logos. */
add_filter(
	'wp_get_attachment_image_attributes',
	function ( $attr ) {
		if ( ! imgw_serving() || ! is_array( $attr ) ) {
			return $attr;
		}
		if ( ! empty( $attr['src'] ) ) {
			$attr['src'] = imgw_copy_url( $attr['src'] );
		}
		if ( ! empty( $attr['srcset'] ) ) {
			$attr['srcset'] = imgw_copy_srcset( $attr['srcset'] );
		}
		return $attr;
	},
	99
);

/* Images inside the content of pages, posts and products. */
add_filter(
	'wp_content_img_tag',
	function ( $tag ) {
		if ( ! imgw_serving() ) {
			return $tag;
		}
		$tag = preg_replace_callback(
			'/(\ssrc=)(["\'])(.*?)\2/i',
			function ( $m ) {
				return $m[1] . $m[2] . esc_url( imgw_copy_url( html_entity_decode( $m[3], ENT_QUOTES ) ) ) . $m[2];
			},
			$tag,
			1
		);
		return preg_replace_callback(
			'/(\ssrcset=)(["\'])(.*?)\2/i',
			function ( $m ) {
				return $m[1] . $m[2] . esc_attr( imgw_copy_srcset( html_entity_decode( $m[3], ENT_QUOTES ) ) ) . $m[2];
			},
			(string) $tag,
			1
		);
	},
	99
);

/* New uploads (off by default, see Settings). Runs after the image has been optimised, so the copy is made from the final files. */
add_filter(
	'wp_generate_attachment_metadata',
	function ( $meta, $id ) {
		$s = imgw_settings();
		if ( $s['copy_auto'] && wp_attachment_is_image( $id ) && in_array( get_post_mime_type( $id ), imgw_copy_sources(), true ) ) {
			imgw_convert( $id, $meta );
		}
		return $meta;
	},
	30,
	2
);

/* When an image is deleted, its copies go with it. */
add_action(
	'delete_attachment',
	function ( $id ) {
		imgw_remove_copies( $id );
	},
	5
);
