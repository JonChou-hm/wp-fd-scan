<?php
/**
 * Reading the plugin's record of the media library: the lists on the Images screen, their counts, duplicates and where images are used.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/**
 * The lists an image can be in, and what they are called.
 *
 * all, used (in use), unused (not in use, and not marked "keep"), kept (marked "keep"),
 * unchecked (uploaded since the last check), todo (can be optimised and has not been), optimised,
 * noconv (a JPEG or PNG with no WebP or AVIF copy yet),
 * dupes (an identical copy exists), missing (its file is gone), noalt, nocaption, nodesc.
 *
 * @return array key => label.
 */
function imgw_views() {
	return array(
		'all'       => __( 'All images', 'uploadwise' ),
		'used'      => __( 'In use', 'uploadwise' ),
		'unused'    => __( 'Not in use', 'uploadwise' ),
		'kept'      => __( 'Marked "keep"', 'uploadwise' ),
		'unchecked' => __( 'Not checked yet', 'uploadwise' ),
		'todo'      => __( 'Not optimised', 'uploadwise' ),
		'optimised' => __( 'Optimised', 'uploadwise' ),
		/* translators: %s: image format, WebP or AVIF. */
		'noconv'    => sprintf( __( 'No %s copy', 'uploadwise' ), imgw_copy_name() ),
		'dupes'     => __( 'Duplicates', 'uploadwise' ),
		'missing'   => __( 'File missing', 'uploadwise' ),
		'noalt'     => __( 'No alt text', 'uploadwise' ),
		'nocaption' => __( 'No caption', 'uploadwise' ),
		'nodesc'    => __( 'No description', 'uploadwise' ),
	);
}

/** Image types the lists can be narrowed to: address value => label. */
function imgw_types() {
	return array(
		'jpeg' => 'JPEG',
		'png'  => 'PNG',
		'webp' => 'WebP',
		'gif'  => 'GIF',
		'avif' => 'AVIF',
		'svg'  => 'SVG',
	);
}

/**
 * How many images are in one of the lists.
 *
 * The SQL is fixed. The list, the search, the type and the folder are chosen by the placeholders.
 *
 * @param string $view   Which list: see imgw_views().
 * @param string $like   Search as a LIKE pattern, or '' for no search.
 * @param int    $folder A folder's term_taxonomy_id, -1 for images in no folder, 0 for any.
 * @param string $mime   A full image type such as image/png, or '' for any.
 * @return int
 */
function imgw_count_rows( $view, $like = '', $folder = 0, $mime = '' ) {
	global $wpdb;
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM %i i
			JOIN {$wpdb->posts} p ON p.ID = i.attachment_id
			LEFT JOIN {$wpdb->postmeta} f ON f.post_id = i.attachment_id AND f.meta_key = '_wp_attached_file'
			LEFT JOIN {$wpdb->postmeta} a ON a.post_id = i.attachment_id AND a.meta_key = '_wp_attachment_image_alt'
			WHERE ( %s = 'all'
				OR ( %s = 'used' AND ( i.used = 1 OR ( i.used = 0 AND i.keep = 1 ) ) )
				OR ( %s = 'unused' AND i.used = 0 AND i.keep = 0 )
				OR ( %s = 'kept' AND i.keep = 1 )
				OR ( %s = 'unchecked' AND i.used = 2 )
				OR ( %s = 'todo' AND i.opt = 0 AND i.mime IN ('image/jpeg','image/png','image/webp') )
				OR ( %s = 'optimised' AND i.opt = 1 )
				OR ( %s = 'noconv' AND i.conv = 0 AND i.mime IN ('image/jpeg','image/png') )
				OR ( %s = 'dupes' AND i.hash <> '' AND EXISTS ( SELECT 1 FROM %i d WHERE d.hash = i.hash AND d.attachment_id <> i.attachment_id ) )
				OR ( %s = 'missing' AND i.files = 0 )
				OR ( %s = 'noalt' AND ( a.meta_value IS NULL OR a.meta_value = '' ) )
				OR ( %s = 'nocaption' AND p.post_excerpt = '' )
				OR ( %s = 'nodesc' AND p.post_content = '' ) )
			AND ( %s = '' OR p.post_title LIKE %s OR f.meta_value LIKE %s OR a.meta_value LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s )
			AND ( %s = '' OR i.mime = %s )
			AND ( %d = 0
				OR ( %d > 0 AND EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = i.attachment_id AND tr.term_taxonomy_id = %d ) )
				OR ( %d < 0 AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = i.attachment_id AND tt.taxonomy = 'imgw_folder' ) ) )",
			imgw_table( 'images' ),
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			imgw_table( 'images' ),
			$view,
			$view,
			$view,
			$view,
			$like,
			$like,
			$like,
			$like,
			$like,
			$like,
			$mime,
			$mime,
			(int) $folder,
			(int) $folder,
			(int) $folder,
			(int) $folder
		)
	);
}

/**
 * Rows for one of the lists. See imgw_count_rows() for the lists.
 *
 * @param string $view   Which list.
 * @param string $like   Search as a LIKE pattern, or ''.
 * @param string $sort   size (largest first), small, newest, oldest or name.
 * @param int    $limit  Rows.
 * @param int    $offset Offset.
 * @param int    $only   Fetch just this attachment (0 for no limit).
 * @param int    $folder A folder's term_taxonomy_id, -1 for images in no folder, 0 for any.
 * @param string $mime   A full image type such as image/png, or '' for any.
 * @return array
 */
function imgw_query_rows( $view, $like, $sort, $limit, $offset, $only = 0, $folder = 0, $mime = '' ) {
	global $wpdb;
	return (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT i.*, p.post_title, p.post_date, p.post_excerpt, p.post_content, f.meta_value AS file, a.meta_value AS alt
			FROM %i i
			JOIN {$wpdb->posts} p ON p.ID = i.attachment_id
			LEFT JOIN {$wpdb->postmeta} f ON f.post_id = i.attachment_id AND f.meta_key = '_wp_attached_file'
			LEFT JOIN {$wpdb->postmeta} a ON a.post_id = i.attachment_id AND a.meta_key = '_wp_attachment_image_alt'
			WHERE ( %s = 'all'
				OR ( %s = 'used' AND ( i.used = 1 OR ( i.used = 0 AND i.keep = 1 ) ) )
				OR ( %s = 'unused' AND i.used = 0 AND i.keep = 0 )
				OR ( %s = 'kept' AND i.keep = 1 )
				OR ( %s = 'unchecked' AND i.used = 2 )
				OR ( %s = 'todo' AND i.opt = 0 AND i.mime IN ('image/jpeg','image/png','image/webp') )
				OR ( %s = 'optimised' AND i.opt = 1 )
				OR ( %s = 'noconv' AND i.conv = 0 AND i.mime IN ('image/jpeg','image/png') )
				OR ( %s = 'dupes' AND i.hash <> '' AND EXISTS ( SELECT 1 FROM %i d WHERE d.hash = i.hash AND d.attachment_id <> i.attachment_id ) )
				OR ( %s = 'missing' AND i.files = 0 )
				OR ( %s = 'noalt' AND ( a.meta_value IS NULL OR a.meta_value = '' ) )
				OR ( %s = 'nocaption' AND p.post_excerpt = '' )
				OR ( %s = 'nodesc' AND p.post_content = '' ) )
			AND ( %s = '' OR p.post_title LIKE %s OR f.meta_value LIKE %s OR a.meta_value LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s )
			AND ( %s = '' OR i.mime = %s )
			AND ( %d = 0 OR i.attachment_id = %d )
			AND ( %d = 0
				OR ( %d > 0 AND EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr WHERE tr.object_id = i.attachment_id AND tr.term_taxonomy_id = %d ) )
				OR ( %d < 0 AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = i.attachment_id AND tt.taxonomy = 'imgw_folder' ) ) )
			ORDER BY
				CASE WHEN %s = 'dupes' THEN i.hash END ASC,
				CASE WHEN %s = 'size' THEN i.bytes END DESC,
				CASE WHEN %s = 'small' THEN i.bytes END ASC,
				CASE WHEN %s = 'newest' THEN p.post_date END DESC,
				CASE WHEN %s = 'oldest' THEN p.post_date END ASC,
				CASE WHEN %s = 'name' THEN p.post_title END ASC,
				i.attachment_id DESC
			LIMIT %d OFFSET %d",
			imgw_table( 'images' ),
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			$view,
			imgw_table( 'images' ),
			$view,
			$view,
			$view,
			$view,
			$like,
			$like,
			$like,
			$like,
			$like,
			$like,
			$mime,
			$mime,
			(int) $only,
			(int) $only,
			(int) $folder,
			(int) $folder,
			(int) $folder,
			(int) $folder,
			$sort,
			$sort,
			$sort,
			$sort,
			$sort,
			$sort,
			$limit,
			$offset
		)
	);
}

/**
 * Counts that need more than the plugin's own table: text that is missing, and identical copies.
 *
 * @return array noalt, nocaption, nodesc, dupes (images that have an identical copy), dupe_bytes (space the extra copies take).
 */
function imgw_counts() {
	global $wpdb;
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$images = imgw_table( 'images' );
	$row    = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(CASE WHEN a.meta_value IS NULL OR a.meta_value = '' THEN 1 ELSE 0 END), 0) AS noalt,
			COALESCE(SUM(CASE WHEN p.post_excerpt = '' THEN 1 ELSE 0 END), 0) AS nocaption,
			COALESCE(SUM(CASE WHEN p.post_content = '' THEN 1 ELSE 0 END), 0) AS nodesc
			FROM %i i
			JOIN {$wpdb->posts} p ON p.ID = i.attachment_id
			LEFT JOIN {$wpdb->postmeta} a ON a.post_id = i.attachment_id AND a.meta_key = '_wp_attachment_image_alt'",
			$images
		),
		ARRAY_A
	);
	$out    = array_map( 'intval', is_array( $row ) ? $row : array() ) + array(
		'noalt'     => 0,
		'nocaption' => 0,
		'nodesc'    => 0,
	);

	/* Each group of identical files: how many there are and the space they take. All but one of each group is "extra". */
	$out['dupes']      = 0;
	$out['dupe_bytes'] = 0;
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(bytes) AS b, MAX(bytes) AS top FROM %i WHERE hash <> '' GROUP BY hash HAVING COUNT(*) > 1", $images ) ) as $g ) {
		$out['dupes']      += (int) $g->n;
		$out['dupe_bytes'] += (float) $g->b - (float) $g->top;
	}
	return $out;
}

/**
 * How many images are in each list, for the labels on the Images screen.
 *
 * @return array view => count.
 */
function imgw_view_counts() {
	$t = imgw_totals();
	$c = imgw_counts();
	$g = function ( $k ) use ( $t ) {
		return isset( $t[ $k ] ) ? (int) $t[ $k ] : 0;
	};
	return array(
		'all'       => $g( 'images' ),
		'used'      => $g( 'used' ),
		'unused'    => $g( 'unused' ),
		'kept'      => $g( 'kept' ),
		'unchecked' => $g( 'unchecked' ),
		'todo'      => $g( 'todo' ),
		'optimised' => $g( 'optimised' ),
		'noconv'    => $g( 'conv_todo' ),
		'dupes'     => $c['dupes'],
		'missing'   => $g( 'missing' ),
		'noalt'     => $c['noalt'],
		'nocaption' => $c['nocaption'],
		'nodesc'    => $c['nodesc'],
	);
}

/**
 * A score out of 100 for the state of the library, and the three things it is made of.
 *
 * @return array score, parts (each: label, percent, hint).
 */
function imgw_health() {
	$t     = imgw_totals();
	$c     = imgw_counts();
	$n     = max( 1, (int) $t['images'] );
	$can   = (int) $t['can_optimise'];
	$alt   = 100 * ( $n - $c['noalt'] ) / $n;
	$opt   = $can ? 100 * ( $can - (int) $t['todo'] ) / $can : 100;
	$known = max( 1, $n - (int) $t['unchecked'] );
	$use   = 100 * ( $known - (int) $t['unused'] ) / $known;
	return array(
		'score' => (int) round( 0.35 * $alt + 0.35 * $opt + 0.3 * $use ),
		'parts' => array(
			array( __( 'Alt text', 'uploadwise' ), (int) round( $alt ), __( 'images that have alt text', 'uploadwise' ) ),
			array( __( 'Optimised', 'uploadwise' ), (int) round( $opt ), __( 'images that have been made smaller', 'uploadwise' ) ),
			array( __( 'In use', 'uploadwise' ), (int) round( $use ), __( 'images that are used on your site', 'uploadwise' ) ),
		),
	);
}

/**
 * Where each of a set of images is used.
 *
 * @param int[] $ids Attachment IDs.
 * @return array attachment ID => rows.
 */
function imgw_usage_for( $ids ) {
	global $wpdb;
	$out = array();
	$ids = array_filter( array_map( 'intval', (array) $ids ) );
	if ( $ids ) {
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only a list of %d placeholders, and the values are passed as one array.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE attachment_id IN ($in) ORDER BY id", array_merge( array( imgw_table( 'usage' ) ), array_values( $ids ) ) ) ) as $u ) {
			$out[ (int) $u->attachment_id ][] = $u;
		}
	}
	return $out;
}

/**
 * Turns the choices in the address of the Images screen into values for the queries above.
 *
 * @param array|null $in The choices (view, sort, type, s, folder), already checked and cleaned. Left out, they are read from the address of the admin screen.
 * @return array view, sort, q, like, type, mime, fpick (folder as written in the address), ftt, folders.
 */
function imgw_list_args( $in = null ) {
	global $wpdb;
	if ( ! is_array( $in ) ) {
		$in = array();
		foreach ( array( 'view', 'sort', 'type', 's', 'folder' ) as $k ) {
			$in[ $k ] = imgw_get( $k );
		}
	}
	$in    = wp_parse_args(
		$in,
		array(
			'view'   => '',
			'sort'   => '',
			'type'   => '',
			's'      => '',
			'folder' => '',
		)
	);
	$views = imgw_views();
	$types = imgw_types();
	$view  = sanitize_key( $in['view'] );
	$sort  = sanitize_key( $in['sort'] );
	$type  = sanitize_key( $in['type'] );
	$q     = trim( (string) $in['s'] );

	/* Folder: a folder's ID from the address, "none" for images in no folder. */
	$folders = imgw_folders();
	$fpick   = sanitize_key( $in['folder'] );
	$ftt     = 'none' === $fpick ? -1 : 0;
	foreach ( $folders as $fo ) {
		if ( (string) $fo['id'] === $fpick ) {
			$ftt = $fo['tt'];
		}
	}
	$type = isset( $types[ $type ] ) ? $type : '';
	return array(
		'view'    => isset( $views[ $view ] ) ? $view : 'all',
		'sort'    => in_array( $sort, array( 'size', 'small', 'newest', 'oldest', 'name' ), true ) ? $sort : 'size',
		'q'       => $q,
		'like'    => '' !== $q ? '%' . $wpdb->esc_like( $q ) . '%' : '',
		'type'    => $type,
		'mime'    => '' === $type ? '' : ( 'svg' === $type ? 'image/svg+xml' : 'image/' . $type ),
		'fpick'   => 0 === $ftt ? '' : $fpick,
		'ftt'     => $ftt,
		'folders' => $folders,
	);
}
