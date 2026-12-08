<?php
/**
 * Admin: the Images screen (list or grid, with folders at the side), the details panel and Duplicates.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/**
 * "In use", "Not in use" or "Not checked yet".
 *
 * @param object $r Row.
 * @return string HTML.
 */
function imgw_used_badge( $r ) {
	if ( 1 === (int) $r->used ) {
		return '<span class="badge b-good">' . esc_html__( 'In use', 'uploadwise' ) . '</span>';
	}
	if ( 1 === (int) $r->keep ) {
		return '<span class="badge b-keep">' . esc_html__( 'Keep', 'uploadwise' ) . '</span>';
	}
	if ( 0 === (int) $r->used ) {
		return '<span class="badge b-bad">' . esc_html__( 'Not in use', 'uploadwise' ) . '</span>';
	}
	return '<span class="badge">' . esc_html__( 'Not checked yet', 'uploadwise' ) . '</span>';
}

/**
 * One place an image is used, as a link where possible.
 *
 * @param object $u Usage row.
 * @return string HTML.
 */
function imgw_usage_label( $u ) {
	$kinds = array(
		'featured' => __( 'featured image', 'uploadwise' ),
		'gallery'  => __( 'product gallery', 'uploadwise' ),
		'content'  => __( 'in the content', 'uploadwise' ),
		'meta'     => __( 'page builder or custom field', 'uploadwise' ),
		'field'    => __( 'custom field', 'uploadwise' ),
	);
	if ( isset( $kinds[ $u->kind ] ) ) {
		$title = get_the_title( $u->object_id );
		$type  = get_post_type_object( (string) get_post_type( $u->object_id ) );
		$title = '' !== $title ? $title : ( $type ? $type->labels->singular_name : '#' . $u->object_id );
		$link  = get_edit_post_link( $u->object_id );
		return ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . ' <span class="muted">' . esc_html( $kinds[ $u->kind ] ) . '</span>';
	}
	if ( 'term' === $u->kind ) {
		$term = get_term( $u->object_id );
		if ( $term && ! is_wp_error( $term ) ) {
			$link = get_edit_term_link( $term );
			return ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>' : esc_html( $term->name ) ) . ' <span class="muted">' . esc_html__( 'category', 'uploadwise' ) . '</span>';
		}
		return esc_html__( 'A category', 'uploadwise' );
	}
	$names = array(
		'site_icon'                         => __( 'Site icon', 'uploadwise' ),
		'custom_logo'                       => __( 'Site logo', 'uploadwise' ),
		'header_image'                      => __( 'Header image', 'uploadwise' ),
		'woocommerce_placeholder_image'     => __( 'WooCommerce placeholder image', 'uploadwise' ),
		'woocommerce_email_header_image_id' => __( 'WooCommerce email header', 'uploadwise' ),
	);
	if ( isset( $names[ $u->note ] ) ) {
		return esc_html( $names[ $u->note ] );
	}
	if ( 0 === strpos( $u->note, 'widget_' ) ) {
		return esc_html__( 'A widget', 'uploadwise' );
	}
	if ( 0 === strpos( $u->note, 'theme_mods_' ) ) {
		return esc_html__( 'Theme settings', 'uploadwise' );
	}
	/* translators: %s: name of a setting in the database. */
	return esc_html( sprintf( __( 'Setting: %s', 'uploadwise' ), $u->note ) );
}


/**
 * What can be done to an image, and how it stands.
 *
 * @param object $r Row from imgw_query_rows().
 * @return array supported, type, can (actions that fit), opt (text), opt_class.
 */
function imgw_state( $r ) {
	$id        = (int) $r->attachment_id;
	$supported = in_array( $r->mime, imgw_supported_mimes(), true );
	$type      = strtoupper( str_replace( array( 'image/', '+xml' ), '', $r->mime ) );
	$can       = array();
	if ( $supported && ( 0 === (int) $r->opt || 3 === (int) $r->opt ) ) {
		$can[] = 'optimise';
	}
	if ( $r->backup_bytes ) {
		$can[] = 'restore';
	}
	if ( 0 === (int) $r->used && 0 === (int) $r->keep && current_user_can( 'delete_post', $id ) ) {
		$can[] = 'delete';
	}
	if ( 0 === (int) $r->conv && in_array( $r->mime, imgw_copy_sources(), true ) && '' !== imgw_copy_format() ) {
		$can[] = 'convert';
	}
	if ( 1 === (int) $r->conv ) {
		$can[] = 'unconvert';
	}
	if ( ! $supported ) {
		/* translators: %s: image type such as GIF. */
		$opt = array( sprintf( __( '%s images are left as they are', 'uploadwise' ), $type ), 'muted' );
	} elseif ( 1 === (int) $r->opt ) {
		$pc = $r->bytes + $r->saved > 0 ? round( 100 * $r->saved / ( $r->bytes + $r->saved ) ) : 0;
		/* translators: 1: size saved, 2: percentage. */
		$opt = array( sprintf( __( 'Saved %1$s (%2$s%%)', 'uploadwise' ), imgw_size( $r->saved ), $pc ), 'good' );
	} elseif ( 2 === (int) $r->opt ) {
		$opt = array( __( 'Already as small as it will go', 'uploadwise' ), 'muted' );
	} elseif ( 3 === (int) $r->opt ) {
		$opt = array( __( 'Could not be optimised', 'uploadwise' ), 'bad' );
	} else {
		$opt = array( __( 'Not optimised', 'uploadwise' ), 'muted' );
	}
	return array(
		'supported' => $supported,
		'type'      => $type,
		'can'       => $can,
		'opt'       => $opt[0],
		'opt_class' => $opt[1],
	);
}

/**
 * The attributes every image carries on the page, whatever it is drawn as.
 *
 * @param object $r  Row.
 * @param array  $st From imgw_state().
 * @return string
 */
function imgw_item_attrs( $r, $st ) {
	return ' data-id="' . (int) $r->attachment_id . '" data-can="' . esc_attr( implode( ' ', $st['can'] ) ) . '" data-keep="' . (int) $r->keep . '" draggable="true"';
}

/**
 * One row of the Images list.
 *
 * @param object $r     Row from imgw_query_rows().
 * @param array  $usage Where it is used.
 * @return string HTML.
 */
function imgw_render_row( $r, $usage ) {
	$id      = (int) $r->attachment_id;
	$st      = imgw_state( $r );
	$alt     = isset( $r->alt ) ? (string) $r->alt : '';
	$name    = '' !== $r->post_title ? $r->post_title : wp_basename( (string) $r->file );
	$folders = get_the_terms( $id, 'imgw_folder' );
	$folders = is_array( $folders ) ? $folders : array();
	$btn     = '<button type="button" class="iw-btn small%s" data-do="%s" data-id="' . $id . '">%s</button> ';

	$h  = '<tr class="imgw-item"' . imgw_item_attrs( $r, $st ) . '>';
	$h .= '<td class="cb"><input type="checkbox" class="imgw-cb" value="' . $id . '" aria-label="' . esc_attr__( 'Select image', 'uploadwise' ) . '"></td>';
	$h .= '<td class="th"><button type="button" class="imgw-open" data-id="' . $id . '" aria-label="' . esc_attr__( 'Open details', 'uploadwise' ) . '">' . wp_get_attachment_image( $id, array( 64, 64 ), true ) . '</button></td>';

	$h .= '<td class="main"><button type="button" class="imgw-open link t" data-id="' . $id . '">' . esc_html( $name ) . '</button>';
	$h .= '<div class="muted">' . esc_html( wp_basename( (string) $r->file ) . ' · ' . $st['type'] . ( $r->width ? ' · ' . $r->width . ' × ' . $r->height : '' ) ) . '</div>';
	/* translators: %s: the image's alt text. */
	$h .= '' !== $alt ? '<div class="alt">' . esc_html( sprintf( __( 'Alt: %s', 'uploadwise' ), $alt ) ) . '</div>' : '<div class="alt bad"><span class="dashicons dashicons-warning"></span>' . esc_html__( 'No alt text', 'uploadwise' ) . '</div>';
	foreach ( $folders as $fo ) {
		$h .= '<span class="folder"><span class="dashicons dashicons-category"></span>' . esc_html( $fo->name ) . '</span> ';
	}
	$h .= '</td>';

	$h .= '<td class="n"><strong>' . esc_html( imgw_size( $r->bytes ) ) . '</strong>';
	/* translators: %s: number of files. */
	$h .= '<div class="muted">' . esc_html( sprintf( _n( '%s file', '%s files', (int) $r->files, 'uploadwise' ), number_format_i18n( $r->files ) ) ) . '</div></td>';

	$h .= '<td class="use">' . imgw_used_badge( $r );
	if ( $usage ) {
		$h .= '<ul class="uses">';
		foreach ( array_slice( $usage, 0, 2 ) as $u ) {
			$h .= '<li>' . imgw_usage_label( $u ) . '</li>';
		}
		if ( count( $usage ) > 2 ) {
			/* translators: %s: number of other places. */
			$h .= '<li class="muted">' . esc_html( sprintf( __( 'and %s more', 'uploadwise' ), number_format_i18n( count( $usage ) - 2 ) ) ) . '</li>';
		}
		$h .= '</ul>';
	}
	$h .= '</td>';

	$h .= '<td class="opt"><span class="' . esc_attr( $st['opt_class'] ) . '">' . esc_html( $st['opt'] ) . '</span>';
	if ( 1 === (int) $r->opt && $r->backup_bytes ) {
		$h .= '<div class="muted">' . esc_html__( 'Original kept', 'uploadwise' ) . '</div>';
	}
	if ( 1 === (int) $r->conv ) {
		/* translators: 1: image format, WebP or AVIF, 2: size saved. */
		$h .= '<div class="conv"><span class="dashicons dashicons-images-alt2"></span>' . esc_html( sprintf( __( '%1$s copy saves %2$s', 'uploadwise' ), imgw_copy_name(), imgw_size( $r->conv_saved ) ) ) . '</div>';
	}
	$h .= '</td>';

	$h .= '<td class="act">';
	if ( in_array( 'optimise', $st['can'], true ) ) {
		$h .= sprintf( $btn, ' primary', 'optimise', esc_html__( 'Optimise', 'uploadwise' ) );
	}
	if ( in_array( 'delete', $st['can'], true ) ) {
		$h .= sprintf( $btn, ' danger', 'delete', defined( 'MEDIA_TRASH' ) && MEDIA_TRASH ? esc_html__( 'Bin', 'uploadwise' ) : esc_html__( 'Delete', 'uploadwise' ) );
	}
	$h .= '<button type="button" class="iw-btn small imgw-open" data-id="' . $id . '">' . esc_html__( 'Details', 'uploadwise' ) . '</button>';
	$h .= '</td></tr>';
	return $h;
}

/**
 * One image in the grid.
 *
 * @param object $r Row from imgw_query_rows().
 * @return string HTML.
 */
function imgw_render_card( $r ) {
	$id   = (int) $r->attachment_id;
	$st   = imgw_state( $r );
	$alt  = isset( $r->alt ) ? (string) $r->alt : '';
	$name = '' !== $r->post_title ? $r->post_title : wp_basename( (string) $r->file );
	$h    = '<div class="gcard imgw-item"' . imgw_item_attrs( $r, $st ) . '>';
	$h   .= '<label class="pick"><input type="checkbox" class="imgw-cb" value="' . $id . '" aria-label="' . esc_attr__( 'Select image', 'uploadwise' ) . '"></label>';
	$h   .= '<button type="button" class="imgw-open pic" data-id="' . $id . '" aria-label="' . esc_attr__( 'Open details', 'uploadwise' ) . '">' . wp_get_attachment_image( $id, 'medium', true ) . '</button>';
	$h   .= '<div class="flags">' . imgw_used_badge( $r );
	if ( 1 === (int) $r->opt ) {
		$h .= '<span class="badge b-good" title="' . esc_attr( $st['opt'] ) . '"><span class="dashicons dashicons-performance"></span></span>';
	}
	if ( '' === $alt ) {
		$h .= '<span class="badge b-warn" title="' . esc_attr__( 'No alt text', 'uploadwise' ) . '"><span class="dashicons dashicons-warning"></span></span>';
	}
	$h .= '</div>';
	$h .= '<div class="meta"><button type="button" class="imgw-open link t" data-id="' . $id . '">' . esc_html( $name ) . '</button><div class="muted">' . esc_html( imgw_size( $r->bytes ) . ' · ' . $st['type'] . ( $r->width ? ' · ' . $r->width . ' × ' . $r->height : '' ) ) . '</div></div>';
	$h .= '</div>';
	return $h;
}

/**
 * One copy in a group of duplicates.
 *
 * @param object $r     Row from imgw_query_rows().
 * @param array  $usage Where it is used.
 * @return string HTML.
 */
function imgw_render_dupe( $r, $usage ) {
	$id = (int) $r->attachment_id;
	$st = imgw_state( $r );
	$h  = '<div class="copy imgw-item"' . imgw_item_attrs( $r, $st ) . '>';
	$h .= '<button type="button" class="imgw-open pic" data-id="' . $id . '">' . wp_get_attachment_image( $id, array( 72, 72 ), true ) . '</button>';
	$h .= '<div class="what"><button type="button" class="imgw-open link t" data-id="' . $id . '">' . esc_html( '' !== $r->post_title ? $r->post_title : wp_basename( (string) $r->file ) ) . '</button>';
	/* translators: %s: date. */
	$h .= '<div class="muted">' . esc_html( (string) $r->file . ' · ' . sprintf( __( 'uploaded %s', 'uploadwise' ), mysql2date( get_option( 'date_format' ), $r->post_date ) ) ) . '</div>';
	$h .= '<div class="where">' . imgw_used_badge( $r );
	foreach ( array_slice( $usage, 0, 3 ) as $u ) {
		$h .= ' <span class="u">' . imgw_usage_label( $u ) . '</span>';
	}
	$h .= '</div></div><div class="n">' . esc_html( imgw_size( $r->bytes ) ) . '</div><div class="act">';
	if ( in_array( 'delete', $st['can'], true ) ) {
		$h .= '<button type="button" class="iw-btn small danger" data-do="delete" data-id="' . $id . '">' . ( defined( 'MEDIA_TRASH' ) && MEDIA_TRASH ? esc_html__( 'Bin this copy', 'uploadwise' ) : esc_html__( 'Delete this copy', 'uploadwise' ) ) . '</button> ';
	}
	$h .= '<button type="button" class="iw-btn small imgw-open" data-id="' . $id . '">' . esc_html__( 'Details', 'uploadwise' ) . '</button></div></div>';
	return $h;
}

/**
 * One image, freshly read, drawn the way the screen that asked for it shows images.
 *
 * @param int    $id Attachment ID.
 * @param string $as row, card, text or dupe.
 * @return string HTML.
 */
function imgw_item_html( $id, $as = 'row' ) {
	$rows = imgw_query_rows( 'all', '', 'size', 1, 0, (int) $id );
	if ( ! $rows ) {
		return '';
	}
	if ( 'card' === $as ) {
		return imgw_render_card( $rows[0] );
	}
	if ( 'text' === $as ) {
		return imgw_render_text_row( $rows[0] );
	}
	$usage = imgw_usage_for( array( $id ) );
	$usage = isset( $usage[ $id ] ) ? $usage[ $id ] : array();
	return 'dupe' === $as ? imgw_render_dupe( $rows[0], $usage ) : imgw_render_row( $rows[0], $usage );
}

/**
 * The folder picker used in the details panel, the bulk bar and elsewhere.
 *
 * @param array  $folders From imgw_folders().
 * @param int    $current Selected folder ID.
 * @param string $attrs   Attributes for the select, already escaped.
 * @return string HTML.
 */
function imgw_folder_select( $folders, $current, $attrs ) {
	$h = '<select ' . $attrs . '><option value="0">' . esc_html__( 'No folder', 'uploadwise' ) . '</option>';
	foreach ( $folders as $fo ) {
		$h .= '<option value="' . (int) $fo['id'] . '"' . selected( (int) $current, (int) $fo['id'], false ) . '>' . esc_html( str_repeat( '— ', $fo['depth'] ) . $fo['name'] ) . '</option>';
	}
	return $h . '</select>';
}

/**
 * The details panel for one image.
 *
 * @param int $id Attachment ID.
 * @return string HTML, or '' if the image is not known.
 */
function imgw_detail_html( $id ) {
	$id   = (int) $id;
	$rows = imgw_query_rows( 'all', '', 'size', 1, 0, $id );
	if ( ! $rows ) {
		imgw_index_attachment( $id );
		$rows = imgw_query_rows( 'all', '', 'size', 1, 0, $id );
	}
	if ( ! $rows ) {
		return '';
	}
	$r       = $rows[0];
	$st      = imgw_state( $r );
	$usage   = imgw_usage_for( array( $id ) );
	$usage   = isset( $usage[ $id ] ) ? $usage[ $id ] : array();
	$meta    = wp_get_attachment_metadata( $id );
	$meta    = is_array( $meta ) ? $meta : array();
	$url     = (string) wp_get_attachment_url( $id );
	$large   = wp_get_attachment_image_src( $id, 'large' );
	$src     = $large ? $large[0] : $url;
	$folders = get_the_terms( $id, 'imgw_folder' );
	$folder  = is_array( $folders ) && $folders ? (int) $folders[0]->term_id : 0;
	$alt     = isset( $r->alt ) ? (string) $r->alt : '';
	$name    = '' !== $r->post_title ? $r->post_title : wp_basename( (string) $r->file );
	$bin     = defined( 'MEDIA_TRASH' ) && MEDIA_TRASH;

	$h = '<div class="d-head"><strong>' . esc_html( $name ) . '</strong><button type="button" class="x" data-close aria-label="' . esc_attr__( 'Close', 'uploadwise' ) . '"><span class="dashicons dashicons-no-alt"></span></button></div>';

	/* Picture. With a saved original, a slider compares before and after. */
	/* Shown for the main image when its original was kept, otherwise for the largest smaller size that was. */
	$before = '';
	$after  = '';
	if ( $r->backup_bytes ) {
		$main  = (string) get_attached_file( $id );
		$tries = array( array( $main, $url ) );
		foreach ( array( 'large', 'medium_large', 'medium' ) as $size ) {
			$one = image_get_intermediate_size( $id, $size );
			if ( $one && ! empty( $one['file'] ) && ! empty( $one['url'] ) ) {
				$tries[] = array( trailingslashit( dirname( $main ) ) . wp_basename( $one['file'] ), $one['url'] );
			}
		}
		$up = wp_get_upload_dir();
		foreach ( $tries as $try ) {
			$kept = imgw_backup_path( $try[0] );
			$rel  = imgw_rel( $try[0] );
			if ( $kept && false !== $rel && is_file( $kept ) ) {
				$before = trailingslashit( $up['baseurl'] ) . 'uploadwise-backup/' . $rel;
				$after  = $try[1];
				break;
			}
		}
	}
	if ( '' !== $before ) {
		$h .= '<div class="d-prev compare"><div class="cmp"><img src="' . esc_url( $after ) . '" alt=""><div class="before"><img src="' . esc_url( $before ) . '" alt=""></div><span class="tag l">' . esc_html__( 'Original', 'uploadwise' ) . '</span><span class="tag r">' . esc_html__( 'Optimised', 'uploadwise' ) . '</span><i class="line"></i></div><input type="range" min="0" max="100" value="50" class="cmp-range" aria-label="' . esc_attr__( 'Compare the original with the optimised image', 'uploadwise' ) . '"></div>';
	} else {
		$h .= '<div class="d-prev"><img src="' . esc_url( $src ) . '" alt=""></div>';
	}

	$h .= '<div class="d-status">' . imgw_used_badge( $r ) . ' <span class="badge ' . ( 'good' === $st['opt_class'] ? 'b-good' : ( 'bad' === $st['opt_class'] ? 'b-bad' : '' ) ) . '">' . esc_html( $st['opt'] ) . '</span>';
	if ( 0 === (int) $r->files ) {
		$h .= ' <span class="badge b-bad">' . esc_html__( 'File missing', 'uploadwise' ) . '</span>';
	}
	if ( 1 === (int) $r->conv ) {
		/* translators: 1: image format, WebP or AVIF, 2: size saved. */
		$h .= ' <span class="badge b-good">' . esc_html( sprintf( __( '%1$s copy saves %2$s', 'uploadwise' ), imgw_copy_name(), imgw_size( $r->conv_saved ) ) ) . '</span>';
	}
	$h .= '</div>';

	/* Actions. */
	$btn = '<button type="button" class="iw-btn small%s" data-do="%s" data-id="' . $id . '"%s>%s</button>';
	$h  .= '<div class="d-actions">';
	if ( in_array( 'optimise', $st['can'], true ) ) {
		$h .= sprintf( $btn, ' primary', 'optimise', '', '<span class="dashicons dashicons-performance"></span>' . esc_html__( 'Optimise', 'uploadwise' ) );
	}
	if ( in_array( 'restore', $st['can'], true ) ) {
		$h .= sprintf( $btn, '', 'restore', '', '<span class="dashicons dashicons-undo"></span>' . esc_html__( 'Restore original', 'uploadwise' ) );
	}
	if ( in_array( 'convert', $st['can'], true ) ) {
		/* translators: %s: image format, WebP or AVIF. */
		$h .= sprintf( $btn, '', 'convert', '', '<span class="dashicons dashicons-images-alt2"></span>' . esc_html( sprintf( __( 'Make %s copy', 'uploadwise' ), imgw_copy_name() ) ) );
	}
	if ( in_array( 'unconvert', $st['can'], true ) ) {
		/* translators: %s: image format, WebP or AVIF. */
		$h .= sprintf( $btn, '', 'unconvert', '', esc_html( sprintf( __( 'Remove %s copy', 'uploadwise' ), imgw_copy_name() ) ) );
	}
	if ( 1 !== (int) $r->used ) {
		$h .= $r->keep
			? sprintf( $btn, '', 'keep', ' data-value="0"', '<span class="dashicons dashicons-unlock"></span>' . esc_html__( 'Stop keeping', 'uploadwise' ) )
			: sprintf( $btn, '', 'keep', ' data-value="1" title="' . esc_attr__( 'For an image you know is needed even though the check could not find it. It will no longer be listed as not in use.', 'uploadwise' ) . '"', '<span class="dashicons dashicons-lock"></span>' . esc_html__( 'Keep', 'uploadwise' ) );
	}
	if ( in_array( 'delete', $st['can'], true ) ) {
		$h .= sprintf( $btn, ' danger', 'delete', '', '<span class="dashicons dashicons-trash"></span>' . ( $bin ? esc_html__( 'Bin', 'uploadwise' ) : esc_html__( 'Delete', 'uploadwise' ) ) );
	}
	$h .= '<button type="button" class="iw-btn small" data-copy="' . esc_attr( $url ) . '"><span class="dashicons dashicons-admin-links"></span>' . esc_html__( 'Copy address', 'uploadwise' ) . '</button>';
	$h .= '</div>';

	/* Save a copy in another format, as a new image in the media library. */
	$others = '';
	foreach ( imgw_formats() as $k => $f ) {
		if ( $f[1] !== $r->mime && imgw_can_make( $k ) ) {
			$others .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $f[0] ) . '</option>';
		}
	}
	if ( '' !== $others && 0 !== (int) $r->files && 'image/svg+xml' !== $r->mime ) {
		$h .= '<div class="d-copy"><label for="imgw-copy-as">' . esc_html__( 'Save a copy as', 'uploadwise' ) . '</label><select id="imgw-copy-as">' . $others . '</select><button type="button" class="iw-btn small" data-copy-as="' . $id . '">' . esc_html__( 'Save copy', 'uploadwise' ) . '</button><span class="msg" role="status"></span><small>' . esc_html__( 'Adds a new image to your media library. This one is left as it is.', 'uploadwise' ) . '</small></div>';
	}

	/* Text and folder. */
	$guess = '' === $alt ? imgw_suggest_alt( $id ) : '';
	$h    .= '<form class="d-form" data-id="' . $id . '">';
	$h    .= '<label><span>' . esc_html__( 'Title', 'uploadwise' ) . '</span><input type="text" name="title" value="' . esc_attr( $r->post_title ) . '"></label>';
	$h    .= '<label><span>' . esc_html__( 'Alt text', 'uploadwise' ) . ( '' === $alt ? ' <em class="bad">' . esc_html__( 'missing', 'uploadwise' ) . '</em>' : '' ) . '</span><input type="text" name="alt" value="' . esc_attr( $alt ) . '"><small>' . esc_html__( 'Describes the image for people who cannot see it, and for search engines. Say what is in the picture, in a few words.', 'uploadwise' ) . '</small>';
	if ( '' !== $guess ) {
		$h .= '<button type="button" class="suggest" data-suggest="' . esc_attr( $guess ) . '" data-for="alt"><span class="dashicons dashicons-lightbulb"></span>' . esc_html( $guess ) . '</button>';
	}
	$h .= '</label>';
	$h .= '<label><span>' . esc_html__( 'Caption', 'uploadwise' ) . '</span><textarea name="caption" rows="2">' . esc_textarea( $r->post_excerpt ) . '</textarea><small>' . esc_html__( 'Shown under the image where your theme shows captions.', 'uploadwise' ) . '</small></label>';
	$h .= '<label><span>' . esc_html__( 'Description', 'uploadwise' ) . '</span><textarea name="description" rows="3">' . esc_textarea( $r->post_content ) . '</textarea><small>' . esc_html__( 'A longer note about the image. Shown on the image\'s own page, and used by some galleries and SEO plugins.', 'uploadwise' ) . '</small></label>';
	$h .= '<label><span>' . esc_html__( 'Folder', 'uploadwise' ) . '</span>' . imgw_folder_select( imgw_folders(), $folder, 'name="folder"' ) . '</label>';
	$h .= '<div class="save"><button type="submit" class="iw-btn primary">' . esc_html__( 'Save', 'uploadwise' ) . '</button><span class="msg" role="status"></span></div></form>';

	/* Where it is used. */
	/* translators: %s: number of places. */
	$h .= '<div class="d-sec"><h3>' . esc_html__( 'Used in', 'uploadwise' ) . '<span>' . esc_html( $usage ? sprintf( _n( '%s place', '%s places', count( $usage ), 'uploadwise' ), number_format_i18n( count( $usage ) ) ) : '' ) . '</span></h3>';
	if ( $usage ) {
		$h .= '<ul class="uses">';
		foreach ( array_slice( $usage, 0, 30 ) as $u ) {
			$h .= '<li>' . imgw_usage_label( $u ) . '</li>';
		}
		$h .= '</ul>';
	} elseif ( 2 === (int) $r->used ) {
		$h .= '<p class="muted">' . esc_html__( 'Uploaded since the last check. Run "Check now" on the Overview tab to find out.', 'uploadwise' ) . '</p>';
	} else {
		$h .= '<p class="muted">' . esc_html__( 'The last check did not find this image anywhere on your site.', 'uploadwise' ) . '</p>';
	}
	$h .= '</div>';

	/* Files on disk. */
	$roles = array(
		'main'     => __( 'Main image', 'uploadwise' ),
		'original' => __( 'Full-size original', 'uploadwise' ),
		'size'     => __( 'Smaller size', 'uploadwise' ),
		'edit'     => __( 'Kept from an edit', 'uploadwise' ),
	);
	$dims  = array();
	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) && ! empty( $size['width'] ) ) {
				$dims[ wp_basename( $size['file'] ) ] = $size['width'] . ' × ' . $size['height'];
			}
		}
	}
	/* translators: %s: total size. */
	$h .= '<div class="d-sec"><h3>' . esc_html__( 'Files on your server', 'uploadwise' ) . '<span>' . esc_html( sprintf( __( '%s in all', 'uploadwise' ), imgw_size( $r->bytes ) ) ) . '</span></h3><table class="mini files">';
	foreach ( imgw_files( $id, $meta ) as $path => $role ) {
		$base = wp_basename( $path );
		$dim  = 'main' === $role && $r->width ? $r->width . ' × ' . $r->height : ( isset( $dims[ $base ] ) ? $dims[ $base ] : '' );
		$h   .= '<tr><td>' . esc_html( $base ) . '<br><span class="muted">' . esc_html( $roles[ $role ] . ( $dim ? ' · ' . $dim : '' ) ) . '</span></td><td class="n">' . ( is_file( $path ) ? esc_html( imgw_size( filesize( $path ) ) ) : '<span class="bad">' . esc_html__( 'missing', 'uploadwise' ) . '</span>' ) . '</td></tr>';
	}
	$h .= '</table></div>';

	/* Facts. */
	$author = get_userdata( (int) get_post_field( 'post_author', $id ) );
	$h     .= '<div class="d-sec"><h3>' . esc_html__( 'About this image', 'uploadwise' ) . '</h3><dl class="facts">';
	$h     .= '<dt>' . esc_html__( 'Type', 'uploadwise' ) . '</dt><dd>' . esc_html( $st['type'] . ( $r->width ? ' · ' . $r->width . ' × ' . $r->height : '' ) ) . '</dd>';
	$h     .= '<dt>' . esc_html__( 'Uploaded', 'uploadwise' ) . '</dt><dd>' . esc_html( mysql2date( get_option( 'date_format' ), $r->post_date ) . ( $author ? ' · ' . $author->display_name : '' ) ) . '</dd>';
	$h     .= '<dt>' . esc_html__( 'Address', 'uploadwise' ) . '</dt><dd class="url">' . esc_html( $url ) . '</dd>';
	$h     .= '</dl><p><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Open in the media library', 'uploadwise' ) . '</a></p></div>';
	return $h;
}

/**
 * The side of the Images screen: the lists, then the folders.
 *
 * @param array  $a    From imgw_list_args().
 * @param string $base Address of the Images screen.
 * @param array  $keep Choices to carry from link to link.
 */
function imgw_sidebar( $a, $base, $keep ) {
	$counts = imgw_view_counts();
	$views  = imgw_views();
	$groups = array(
		__( 'Library', 'uploadwise' ) => array( 'all', 'used', 'unused', 'kept', 'unchecked' ),
		__( 'Space', 'uploadwise' )   => array( 'todo', 'optimised', 'noconv', 'dupes', 'missing' ),
		__( 'Text', 'uploadwise' )    => array( 'noalt', 'nocaption', 'nodesc' ),
	);
	$icons  = array(
		'all'       => 'format-gallery',
		'used'      => 'yes-alt',
		'unused'    => 'hidden',
		'kept'      => 'lock',
		'unchecked' => 'clock',
		'todo'      => 'performance',
		'optimised' => 'saved',
		'noconv'    => 'images-alt2',
		'dupes'     => 'admin-page',
		'missing'   => 'warning',
		'noalt'     => 'editor-textcolor',
		'nocaption' => 'editor-quote',
		'nodesc'    => 'text',
	);
	echo '<aside class="side box">';
	foreach ( $groups as $label => $keys ) {
		echo '<h3>' . esc_html( $label ) . '</h3><ul>';
		foreach ( $keys as $k ) {
			if ( ! $counts[ $k ] && in_array( $k, array( 'kept', 'unchecked', 'missing' ), true ) && $k !== $a['view'] ) {
				continue;
			}
			printf(
				'<li><a class="%s" href="%s"><span class="dashicons dashicons-%s"></span><span class="name">%s</span><span class="c">%s</span></a></li>',
				$k === $a['view'] ? 'on' : '',
				esc_url( add_query_arg( array_merge( $keep, array( 'view' => 'all' === $k ? false : $k ) ), $base ) ),
				esc_attr( $icons[ $k ] ),
				esc_html( $views[ $k ] ),
				esc_html( number_format_i18n( $counts[ $k ] ) )
			);
		}
		echo '</ul>';
	}

	/* Folders. Images can be dragged onto a folder. */
	$fbase = add_query_arg( array_merge( $keep, array( 'folder' => false ) ), $base );
	echo '<h3>' . esc_html__( 'Folders', 'uploadwise' ) . '<button type="button" class="add" id="imgw-folder-add" title="' . esc_attr__( 'New folder', 'uploadwise' ) . '"><span class="dashicons dashicons-plus-alt2"></span></button></h3><ul class="folders" id="imgw-folders">';
	printf( '<li><a class="%s" href="%s"><span class="dashicons dashicons-portfolio"></span><span class="name">%s</span></a></li>', '' === $a['fpick'] ? 'on' : '', esc_url( $fbase ), esc_html__( 'All folders', 'uploadwise' ) );
	printf(
		'<li><a class="%s" href="%s" data-drop="0"><span class="dashicons dashicons-marker"></span><span class="name">%s</span><span class="c" data-f="none">%s</span></a></li>',
		'none' === $a['fpick'] ? 'on' : '',
		esc_url( add_query_arg( 'folder', 'none', $fbase ) ),
		esc_html__( 'Not in a folder', 'uploadwise' ),
		esc_html( number_format_i18n( imgw_count_rows( 'all', '', -1 ) ) )
	);
	foreach ( $a['folders'] as $fo ) {
		printf(
			'<li class="f" data-id="%1$d" data-name="%2$s" style="--d:%3$d"><a class="%4$s" href="%5$s" data-drop="%1$d"><span class="dashicons dashicons-category"></span><span class="name">%6$s</span><span class="c" data-f="%1$d">%7$s</span></a><span class="tools"><button type="button" data-fdo="sub" title="%8$s"><span class="dashicons dashicons-plus"></span></button><button type="button" data-fdo="rename" title="%9$s"><span class="dashicons dashicons-edit"></span></button><button type="button" data-fdo="delete" title="%10$s"><span class="dashicons dashicons-trash"></span></button></span></li>',
			(int) $fo['id'],
			esc_attr( $fo['name'] ),
			(int) $fo['depth'],
			(string) $fo['id'] === $a['fpick'] ? 'on' : '',
			esc_url( add_query_arg( 'folder', $fo['id'], $fbase ) ),
			esc_html( $fo['name'] ),
			esc_html( number_format_i18n( $fo['count'] ) ),
			esc_attr__( 'New folder inside this one', 'uploadwise' ),
			esc_attr__( 'Rename', 'uploadwise' ),
			esc_attr__( 'Delete folder', 'uploadwise' )
		);
	}
	echo '</ul><form class="newfolder" id="imgw-folder-form" hidden><input type="text" maxlength="80" placeholder="' . esc_attr__( 'Folder name', 'uploadwise' ) . '" aria-label="' . esc_attr__( 'Folder name', 'uploadwise' ) . '"><button type="submit" class="iw-btn small primary">' . esc_html__( 'Save', 'uploadwise' ) . '</button><button type="button" class="iw-btn small" data-cancel>' . esc_html__( 'Cancel', 'uploadwise' ) . '</button><span class="msg bad" role="status"></span></form>';
	if ( ! $a['folders'] ) {
		echo '<p class="hint">' . esc_html__( 'Folders are labels: your files are never moved, so no image address changes. Press + to make one, then drag images onto it.', 'uploadwise' ) . '</p>';
	}
	echo '</aside>';
}

/**
 * The bar that appears when images are ticked, and the "Write text" box it opens.
 *
 * @param array $folders From imgw_folders().
 */
function imgw_bulk_ui( $folders ) {
	$bin = defined( 'MEDIA_TRASH' ) && MEDIA_TRASH;
	echo '<div id="imgw-bulkbar" class="imgw-bulkbar" hidden><span class="n" role="status"></span>';
	echo '<button type="button" class="iw-btn small" data-bulk="text"><span class="dashicons dashicons-editor-textcolor"></span>' . esc_html__( 'Write text…', 'uploadwise' ) . '</button>';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in imgw_folder_select().
	echo '<span class="grp">' . imgw_folder_select( $folders, 0, 'id="imgw-bulk-folder" aria-label="' . esc_attr__( 'Folder', 'uploadwise' ) . '"' ) . '<button type="button" class="iw-btn small" data-bulk="folder">' . esc_html__( 'Move', 'uploadwise' ) . '</button></span>';
	echo '<button type="button" class="iw-btn small" data-bulk="optimise"><span class="dashicons dashicons-performance"></span>' . esc_html__( 'Optimise', 'uploadwise' ) . '</button>';
	if ( '' !== imgw_copy_format() ) {
		/* translators: %s: image format, WebP or AVIF. */
		echo '<button type="button" class="iw-btn small" data-bulk="convert"><span class="dashicons dashicons-images-alt2"></span>' . esc_html( sprintf( __( 'Make %s copies', 'uploadwise' ), imgw_copy_name() ) ) . '</button>';
	}
	echo '<button type="button" class="iw-btn small" data-bulk="restore">' . esc_html__( 'Restore originals', 'uploadwise' ) . '</button>';
	echo '<button type="button" class="iw-btn small" data-bulk="keep"><span class="dashicons dashicons-lock"></span>' . esc_html__( 'Keep', 'uploadwise' ) . '</button>';
	echo '<button type="button" class="iw-btn small danger" data-bulk="delete"><span class="dashicons dashicons-trash"></span>' . ( $bin ? esc_html__( 'Bin', 'uploadwise' ) : esc_html__( 'Delete', 'uploadwise' ) ) . '</button>';
	echo '<span class="msg" role="status"></span><button type="button" class="clear" data-bulk="clear">' . esc_html__( 'Clear', 'uploadwise' ) . '</button></div>';

	echo '<div id="imgw-textmodal" class="imgw-modal" hidden><div class="shade" data-close></div><div class="dialog" role="dialog" aria-modal="true" aria-labelledby="imgw-tm-h"><h2 id="imgw-tm-h">' . esc_html__( 'Write text for the ticked images', 'uploadwise' ) . '</h2>';
	echo '<div class="f"><span class="lab">' . esc_html__( 'What to write', 'uploadwise' ) . '</span><div class="seg" id="imgw-tm-field">';
	$first = true;
	foreach ( array( 'alt', 'title', 'caption', 'description' ) as $k ) {
		echo '<button type="button" data-field="' . esc_attr( $k ) . '" class="' . ( $first ? 'on' : '' ) . '">' . esc_html( imgw_text_fields()[ $k ] ) . '</button>';
		$first = false;
	}
	echo '</div></div>';
	echo '<div class="f"><label class="lab" for="imgw-tm-tpl">' . esc_html__( 'Text', 'uploadwise' ) . '</label><input type="text" id="imgw-tm-tpl" value="{best}"><div class="chips">';
	foreach ( imgw_tokens() as $token => $label ) {
		echo '<button type="button" data-token="' . esc_attr( $token ) . '">+ ' . esc_html( $label ) . '</button>';
	}
	echo '</div><small>' . esc_html__( 'Type any words you like and add the pieces above. Each piece is filled in for each image: "Best guess" is the name of the product or page an image belongs to, or its own title if it is not on one.', 'uploadwise' ) . '</small></div>';
	echo '<div class="f"><span class="lab">' . esc_html__( 'Which images', 'uploadwise' ) . '</span><label class="radio"><input type="radio" name="imgw-tm-mode" value="empty" checked> <span id="imgw-tm-empty">' . esc_html__( 'Only images that have none yet', 'uploadwise' ) . '</span></label><label class="radio"><input type="radio" name="imgw-tm-mode" value="all"> ' . esc_html__( 'Every ticked image, replacing what is there now', 'uploadwise' ) . '</label></div>';
	echo '<div class="f eg"><span class="lab">' . esc_html__( 'For example, the first ticked image would get', 'uploadwise' ) . '</span><div class="out" id="imgw-tm-preview"></div></div>';
	echo '<div class="btns"><button type="button" class="iw-btn primary" id="imgw-tm-go">' . esc_html__( 'Write it', 'uploadwise' ) . '</button><button type="button" class="iw-btn" data-close>' . esc_html__( 'Cancel', 'uploadwise' ) . '</button></div></div></div>';
}

/**
 * Page numbers under a list.
 *
 * @param int    $total Rows in all.
 * @param int    $per   Rows per page.
 * @param int    $paged Current page.
 * @param string $base  Address with the current choices.
 */
function imgw_pages( $total, $per, $paged, $base ) {
	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<div class="imgw-pages">' . wp_kses_post(
			(string) paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', $base ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '‹',
					'next_text' => '›',
				)
			)
		) . '</div>';
	}
}

/**
 * The search box, joined to its button.
 *
 * @param string $q           Current search.
 * @param string $placeholder Placeholder.
 */
function imgw_search_box( $q, $placeholder ) {
	echo '<span class="iw-search"><span class="dashicons dashicons-search"></span><input type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr( $placeholder ) . '"><button type="submit">' . esc_html__( 'Search', 'uploadwise' ) . '</button></span>';
}

/** Images. */
function imgw_page_images() {
	$t      = imgw_totals();
	$a      = imgw_list_args();
	$layout = imgw_layout();
	$base   = add_query_arg( 'tab', 'images', imgw_base_url() );
	$paged  = max( 1, (int) imgw_get( 'paged' ) );
	$per    = 'grid' === $layout ? 60 : 40;
	$sorts  = array(
		'size'   => __( 'Largest first', 'uploadwise' ),
		'small'  => __( 'Smallest first', 'uploadwise' ),
		'newest' => __( 'Newest first', 'uploadwise' ),
		'oldest' => __( 'Oldest first', 'uploadwise' ),
		'name'   => __( 'Name', 'uploadwise' ),
	);
	$keep   = array_filter(
		array(
			'view'   => 'all' === $a['view'] ? '' : $a['view'],
			'sort'   => 'size' === $a['sort'] ? '' : $a['sort'],
			's'      => $a['q'],
			'type'   => $a['type'],
			'folder' => $a['fpick'],
		)
	);
	$here   = add_query_arg( $keep, $base );
	$total  = imgw_count_rows( $a['view'], $a['like'], $a['ftt'], $a['mime'] );
	$rows   = imgw_query_rows( $a['view'], $a['like'], $a['sort'], $per, ( $paged - 1 ) * $per, 0, $a['ftt'], $a['mime'] );

	if ( $t['unused'] && ! imgw_scan_is_fresh() ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The last check is more than a day old. Run "Check now" on the Overview tab before deleting images, so nothing that has since been put to use is removed.', 'uploadwise' ) . '</p></div>';
	}

	echo '<div class="lib">';
	imgw_sidebar( $a, $base, $keep );

	echo '<div class="tablewrap"><form class="toolbar" method="get" action="' . esc_url( admin_url( 'upload.php' ) ) . '"><input type="hidden" name="page" value="uploadwise"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'imgw_admin' ) ) . '"><input type="hidden" name="tab" value="images">';
	foreach ( array( 'view', 'folder' ) as $k ) {
		if ( ! empty( $keep[ $k ] ) ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $keep[ $k ] ) . '">';
		}
	}
	echo '<label class="all"><input type="checkbox" id="imgw-all"> <span>' . esc_html__( 'All', 'uploadwise' ) . '</span></label>';
	imgw_search_box( $a['q'], __( 'Search title, file name, alt text or description', 'uploadwise' ) );
	echo '<span class="tools"><select name="type" class="auto" aria-label="' . esc_attr__( 'Image type', 'uploadwise' ) . '"><option value="">' . esc_html__( 'All types', 'uploadwise' ) . '</option>';
	foreach ( imgw_types() as $k => $label ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $a['type'], $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><select name="sort" class="auto" aria-label="' . esc_attr__( 'Order', 'uploadwise' ) . '">';
	foreach ( $sorts as $k => $label ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( $k, $a['sort'], false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><span class="seg icons">';
	foreach (
		array(
			'list' => array( 'list-view', __( 'List', 'uploadwise' ) ),
			'grid' => array( 'grid-view', __( 'Grid', 'uploadwise' ) ),
		) as $k => $v
	) {
		echo '<a class="' . ( $k === $layout ? 'on' : '' ) . '" href="' . esc_url( add_query_arg( 'layout', $k, $here ) ) . '" title="' . esc_attr( $v[1] ) . '" aria-label="' . esc_attr( $v[1] ) . '"><span class="dashicons dashicons-' . esc_attr( $v[0] ) . '"></span></a>';
	}
	echo '</span><a class="iw-btn" href="' . esc_url( wp_nonce_url( add_query_arg( array_merge( $keep, array( 'action' => 'imgw_export' ) ), admin_url( 'admin-post.php' ) ), 'imgw_export' ) ) . '"><span class="dashicons dashicons-download"></span>' . esc_html__( 'Download CSV', 'uploadwise' ) . '</a></span></form>';

	/* translators: %s: number of images. */
	echo '<div class="count">' . esc_html( sprintf( _n( '%s image', '%s images', $total, 'uploadwise' ), number_format_i18n( $total ) ) ) . ( 'all' !== $a['view'] ? ' · ' . esc_html( imgw_views()[ $a['view'] ] ) : '' ) . '</div>';

	if ( ! $rows ) {
		echo '<p class="none">' . esc_html__( 'No images here.', 'uploadwise' ) . '</p></div></div>';
		return;
	}

	if ( 'grid' === $layout ) {
		echo '<div class="iw-grid" id="imgw-items">';
		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in imgw_render_card().
			echo imgw_render_card( $r );
		}
		echo '</div>';
	} else {
		$usage = imgw_usage_for( wp_list_pluck( $rows, 'attachment_id' ) );
		echo '<table class="tbl"><thead><tr><th class="cb"></th><th></th><th>' . esc_html__( 'Image', 'uploadwise' ) . '</th><th class="n">' . esc_html__( 'Space', 'uploadwise' ) . '</th><th>' . esc_html__( 'Used in', 'uploadwise' ) . '</th><th>' . esc_html__( 'Optimisation', 'uploadwise' ) . '</th><th></th></tr></thead><tbody id="imgw-items">';
		foreach ( $rows as $r ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in imgw_render_row().
			echo imgw_render_row( $r, isset( $usage[ (int) $r->attachment_id ] ) ? $usage[ (int) $r->attachment_id ] : array() );
		}
		echo '</tbody></table>';
	}
	echo '</div></div>';
	imgw_pages( $total, $per, $paged, $here );
	imgw_bulk_ui( $a['folders'] );
}

/** Duplicates: groups of identical files. */
function imgw_page_dupes() {
	global $wpdb;
	$images = imgw_table( 'images' );
	$c      = imgw_counts();
	$paged  = max( 1, (int) imgw_get( 'paged' ) );
	$per    = 25;
	$base   = add_query_arg( 'tab', 'dupes', imgw_base_url() );

	if ( ! $c['dupes'] ) {
		echo '<div class="box imgw-empty"><span class="dashicons dashicons-yes-alt good"></span><h2>' . esc_html__( 'No duplicates', 'uploadwise' ) . '</h2><p>' . esc_html__( 'No image in your media library has been uploaded more than once. Uploadwise compares the files themselves, so it finds copies even when they have different names.', 'uploadwise' ) . '</p></div>';
		return;
	}
	$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( SELECT hash FROM %i WHERE hash <> '' GROUP BY hash HAVING COUNT(*) > 1 ) g", $images ) );
	$groups = $wpdb->get_results( $wpdb->prepare( "SELECT hash, COUNT(*) AS n, SUM(bytes) AS b, MAX(bytes) AS top FROM %i WHERE hash <> '' GROUP BY hash HAVING COUNT(*) > 1 ORDER BY SUM(bytes) DESC LIMIT %d OFFSET %d", $images, $per, ( $paged - 1 ) * $per ) );

	echo '<div class="box intro"><span class="dashicons dashicons-admin-page"></span><div><strong>';
	/* translators: 1: number of groups, 2: size on disk. */
	echo esc_html( sprintf( _n( '%1$s image has been uploaded more than once. The extra copies take up %2$s.', '%1$s images have been uploaded more than once. The extra copies take up %2$s.', $total, 'uploadwise' ), number_format_i18n( $total ), imgw_size( $c['dupe_bytes'] ) ) );
	echo '</strong><p>' . esc_html__( 'These files were identical when they were uploaded, even where the names differ. Keep the copy that is in use and delete the others. A copy can only be deleted here when the last check found it is not used anywhere; if two copies are both in use, change one of those pages to use the other copy first, then run "Check now".', 'uploadwise' ) . '</p></div></div>';

	foreach ( $groups as $g ) {
		$ids   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT attachment_id FROM %i WHERE hash = %s ORDER BY used DESC, attachment_id ASC', $images, $g->hash ) ) );
		$usage = imgw_usage_for( $ids );
		echo '<div class="box group"><h2>';
		/* translators: %s: number of copies. */
		echo esc_html( sprintf( __( '%s identical copies', 'uploadwise' ), number_format_i18n( $g->n ) ) );
		/* translators: %s: size on disk. */
		echo '<span class="muted">' . esc_html( sprintf( __( '%s could be freed', 'uploadwise' ), imgw_size( $g->b - $g->top ) ) ) . '</span></h2>';
		foreach ( $ids as $id ) {
			$rows = imgw_query_rows( 'all', '', 'size', 1, 0, $id );
			if ( $rows ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in imgw_render_dupe().
				echo imgw_render_dupe( $rows[0], isset( $usage[ $id ] ) ? $usage[ $id ] : array() );
			}
		}
		echo '</div>';
	}
	imgw_pages( $total, $per, $paged, $base );
}
