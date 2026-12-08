<?php
/**
 * Organising images: folders, and tidy titles and alt text.
 *
 * Folders are labels kept in WordPress's database (a taxonomy on media). Files are never moved or renamed,
 * so image addresses stay exactly as they are and nothing on the site can break.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		register_taxonomy(
			'imgw_folder',
			'attachment',
			array(
				'labels'                => array(
					'name'              => __( 'Folders', 'uploadwise' ),
					'singular_name'     => __( 'Folder', 'uploadwise' ),
					'menu_name'         => __( 'Folders', 'uploadwise' ),
					'all_items'         => __( 'All folders', 'uploadwise' ),
					'edit_item'         => __( 'Edit folder', 'uploadwise' ),
					'view_item'         => __( 'View folder', 'uploadwise' ),
					'update_item'       => __( 'Update folder', 'uploadwise' ),
					'add_new_item'      => __( 'Add new folder', 'uploadwise' ),
					'new_item_name'     => __( 'New folder name', 'uploadwise' ),
					'parent_item'       => __( 'Inside folder', 'uploadwise' ),
					'parent_item_colon' => __( 'Inside folder:', 'uploadwise' ),
					'search_items'      => __( 'Search folders', 'uploadwise' ),
					'not_found'         => __( 'No folders yet.', 'uploadwise' ),
					'back_to_items'     => __( 'Back to folders', 'uploadwise' ),
				),
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => true,
				'show_admin_column'     => true,
				'show_in_rest'          => false,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'rewrite'               => false,
				'query_var'             => 'imgw_folder',
				'update_count_callback' => '_update_generic_term_count',
			)
		);
	}
);

/**
 * Turns a file name or a slug-like title into readable words:
 * "blue-mug_01-scaled.jpg" becomes "Blue mug 01".
 *
 * @param string $text File name or title.
 * @return string
 */
function imgw_clean_name( $text ) {
	$text = wp_basename( (string) $text );
	$text = preg_replace( '/\.(jpe?g|png|gif|webp|avif|svg|bmp|tiff?|heic|ico)$/i', '', $text );
	$text = preg_replace( '/(?:-scaled|-rotated|-e\d{13}|-\d+x\d+)+$/i', '', $text );
	$text = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[-_.+]+/', ' ', $text ) ) );
	if ( '' === $text ) {
		return '';
	}
	$first = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 ) : ucfirst( $text );
	return $first;
}

/**
 * Does this title look like it was made from the file name (no spaces, words joined by dashes or underscores)?
 *
 * @param string $title Title.
 * @return bool
 */
function imgw_title_is_filename( $title ) {
	$title = trim( (string) $title );
	return '' !== $title && false === strpos( $title, ' ' ) && (bool) preg_match( '/[-_.]|\d{3,}|-scaled$/', $title );
}

/**
 * A sensible alt text for an image that has none.
 *
 * If the image is a product's or a page's main image (or in a product gallery), the name of that product or page
 * describes it best. Otherwise the image's own title is used, tidied up if it came from the file name.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function imgw_suggest_alt( $id ) {
	global $wpdb;
	$id = (int) $id;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
	$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM %i WHERE attachment_id = %d AND kind IN ('featured','gallery') ORDER BY kind ASC, id ASC LIMIT 1", imgw_table( 'usage' ), $id ) );
	if ( $post_id ) {
		$parent = get_post( $post_id );
		/* A variation is described by its product. */
		if ( $parent && 'product_variation' === $parent->post_type && $parent->post_parent ) {
			$parent = get_post( $parent->post_parent );
		}
		if ( $parent && '' !== trim( $parent->post_title ) ) {
			return trim( wp_strip_all_tags( $parent->post_title ) );
		}
	}
	$title = (string) get_the_title( $id );
	return imgw_title_is_filename( $title ) ? imgw_clean_name( $title ) : trim( wp_strip_all_tags( $title ) );
}

/**
 * The folders, as a flat list in tree order.
 *
 * @return array Each: id, tt (term_taxonomy_id), name, depth, count.
 */
function imgw_folders() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'imgw_folder',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	$kids = array();
	foreach ( $terms as $t ) {
		$kids[ (int) $t->parent ][] = $t;
	}
	$out  = array();
	$walk = function ( $parent, $depth ) use ( &$walk, &$out, $kids ) {
		foreach ( $kids[ $parent ] ?? array() as $t ) {
			$out[] = array(
				'id'    => (int) $t->term_id,
				'tt'    => (int) $t->term_taxonomy_id,
				'name'  => $t->name,
				'depth' => $depth,
				'count' => (int) $t->count,
			);
			if ( $depth < 6 ) {
				$walk( (int) $t->term_id, $depth + 1 );
			}
		}
	};
	$walk( 0, 0 );
	return $out;
}

/**
 * Puts an image in one folder, or takes it out of all of them.
 *
 * @param int $id     Attachment ID.
 * @param int $folder Folder (term) ID, or 0 for none.
 * @return bool
 */
function imgw_set_folder( $id, $folder ) {
	$folder = (int) $folder;
	if ( $folder && ! term_exists( $folder, 'imgw_folder' ) ) {
		return false;
	}
	return ! is_wp_error( wp_set_object_terms( (int) $id, $folder ? array( $folder ) : array(), 'imgw_folder' ) );
}

/** The four pieces of text an image has: key => label. */
function imgw_text_fields() {
	return array(
		'title'       => __( 'Title', 'uploadwise' ),
		'alt'         => __( 'Alt text', 'uploadwise' ),
		'caption'     => __( 'Caption', 'uploadwise' ),
		'description' => __( 'Description', 'uploadwise' ),
	);
}

/**
 * One piece of an image's text.
 *
 * @param int    $id    Attachment ID.
 * @param string $field title, alt, caption or description.
 * @return string
 */
function imgw_get_text( $id, $field ) {
	switch ( $field ) {
		case 'title':
			return (string) get_post_field( 'post_title', $id, 'raw' );
		case 'alt':
			return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		case 'caption':
			return (string) get_post_field( 'post_excerpt', $id, 'raw' );
		case 'description':
			return (string) get_post_field( 'post_content', $id, 'raw' );
	}
	return '';
}

/**
 * Saves one piece of an image's text. A title cannot be emptied.
 *
 * @param int    $id    Attachment ID.
 * @param string $field title, alt, caption or description.
 * @param string $value New text, already unslashed.
 * @return bool Whether anything changed.
 */
function imgw_set_text( $id, $field, $value ) {
	$id    = (int) $id;
	$value = (string) $value;
	if ( 'title' === $field || 'alt' === $field ) {
		$value = trim( sanitize_text_field( $value ) );
	} else {
		/* Captions and descriptions may hold simple formatting such as links, exactly as in the media library. */
		$value = trim( wp_kses_post( $value ) );
	}
	if ( imgw_get_text( $id, $field ) === $value || ( 'title' === $field && '' === $value ) ) {
		return false;
	}
	if ( 'alt' === $field ) {
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $value ) );
		return true;
	}
	$keys = array(
		'title'       => 'post_title',
		'caption'     => 'post_excerpt',
		'description' => 'post_content',
	);
	if ( ! isset( $keys[ $field ] ) ) {
		return false;
	}
	wp_update_post(
		array(
			'ID'            => $id,
			$keys[ $field ] => wp_slash( $value ),
		)
	);
	return true;
}

/**
 * The name of the page, post or product an image is used on (the first one the check found), or ''.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function imgw_used_on( $id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
	$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM %i WHERE attachment_id = %d AND kind IN ('featured','gallery','content','meta','field') AND object_id > 0 ORDER BY CASE kind WHEN 'featured' THEN 0 WHEN 'gallery' THEN 1 ELSE 2 END, id ASC LIMIT 1", imgw_table( 'usage' ), (int) $id ) );
	$parent  = $post_id ? get_post( $post_id ) : null;
	if ( $parent && 'product_variation' === $parent->post_type && $parent->post_parent ) {
		$parent = get_post( $parent->post_parent );
	}
	return $parent ? trim( wp_strip_all_tags( $parent->post_title ) ) : '';
}

/** The placeholders that can be used when writing text for many images at once: placeholder => what it becomes. */
function imgw_tokens() {
	return array(
		'{best}'   => __( 'Best guess', 'uploadwise' ),
		'{title}'  => __( 'Image title', 'uploadwise' ),
		'{file}'   => __( 'File name, tidied', 'uploadwise' ),
		'{page}'   => __( 'Page or product it is on', 'uploadwise' ),
		'{folder}' => __( 'Folder', 'uploadwise' ),
		'{site}'   => __( 'Site name', 'uploadwise' ),
	);
}

/**
 * Writes a piece of text for one image from a pattern such as "{page} - {site}".
 *
 * @param string $tpl Pattern.
 * @param int    $id  Attachment ID.
 * @return string
 */
function imgw_fill_template( $tpl, $id ) {
	$id   = (int) $id;
	$tpl  = (string) $tpl;
	$vals = array();
	foreach ( array_keys( imgw_tokens() ) as $token ) {
		if ( false === strpos( $tpl, $token ) ) {
			continue;
		}
		switch ( $token ) {
			case '{best}':
				$vals[ $token ] = imgw_suggest_alt( $id );
				break;
			case '{title}':
				$vals[ $token ] = trim( wp_strip_all_tags( (string) get_post_field( 'post_title', $id, 'raw' ) ) );
				break;
			case '{file}':
				$vals[ $token ] = imgw_clean_name( (string) get_attached_file( $id ) );
				break;
			case '{page}':
				$vals[ $token ] = imgw_used_on( $id );
				break;
			case '{folder}':
				$terms          = get_the_terms( $id, 'imgw_folder' );
				$vals[ $token ] = is_array( $terms ) && $terms ? $terms[0]->name : '';
				break;
			case '{site}':
				$vals[ $token ] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				break;
		}
	}
	$text = strtr( $tpl, $vals );
	/* Tidy up after placeholders that came out empty: "Mug -  | Shop" should not start or end with a stray dash. */
	$text = preg_replace( '/\s+/', ' ', $text );
	$text = preg_replace( '/(\s[-–—|,:·]){2,}(?=\s)/u', '$1', $text );
	return trim( preg_replace( '/^[\s\-–—|,:·]+|[\s\-–—|,:·]+$/u', '', $text ) );
}

/**
 * Writes one piece of text for an image from a pattern.
 *
 * @param int    $id    Attachment ID.
 * @param string $field title, alt, caption or description.
 * @param string $mode  "empty": only where there is nothing yet (for titles, only titles that still look like a file name). "all": replace.
 * @param string $tpl   Pattern.
 * @return bool Whether anything changed.
 */
function imgw_apply_text( $id, $field, $mode, $tpl ) {
	$now = imgw_get_text( $id, $field );
	if ( 'all' !== $mode ) {
		$empty = 'title' === $field ? imgw_title_is_filename( $now ) : '' === trim( $now );
		if ( ! $empty ) {
			return false;
		}
	}
	$text = imgw_fill_template( $tpl, $id );
	return '' === $text ? false : imgw_set_text( $id, $field, $text );
}

/*
 * New uploads (both off by default, see Settings): tidy the title WordPress made from the file name,
 * and give the image alt text straight away so it never goes onto a page without any.
 */
add_action(
	'add_attachment',
	function ( $id ) {
		if ( ! wp_attachment_is_image( $id ) ) {
			return;
		}
		$s = imgw_settings();
		if ( $s['auto_title'] ) {
			$title = (string) get_post_field( 'post_title', $id, 'raw' );
			if ( imgw_title_is_filename( $title ) ) {
				imgw_set_text( $id, 'title', imgw_clean_name( $title ) );
			}
		}
		if ( $s['auto_alt'] && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			$title = (string) get_post_field( 'post_title', $id, 'raw' );
			imgw_set_text( $id, 'alt', imgw_title_is_filename( $title ) ? imgw_clean_name( $title ) : $title );
		}
	}
);

/**
 * How many images each folder holds, for keeping the folder list up to date after a change.
 *
 * @return array folder ID => count, plus "none" for images in no folder.
 */
function imgw_folder_counts() {
	$out = array();
	foreach ( imgw_folders() as $fo ) {
		$out[ $fo['id'] ] = $fo['count'];
	}
	$out['none'] = imgw_count_rows( 'all', '', -1 );
	return $out;
}
