<?php
/**
 * Uploadwise inside WordPress's own media library: a folder filter in the list, the grid and the
 * "Add media" window, a folder picker on each image, and an Uploadwise column in the list.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

/* The folder filter above the media library's list view. WordPress applies it itself, as it does for categories on posts. */
add_action(
	'restrict_manage_posts',
	function ( $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'imgw_folder',
				'name'            => 'imgw_folder',
				'value_field'     => 'slug',
				'selected'        => (string) get_query_var( 'imgw_folder' ),
				'show_option_all' => __( 'All folders', 'uploadwise' ),
				'hierarchical'    => true,
				'hide_empty'      => false,
				'hide_if_empty'   => true,
				'orderby'         => 'name',
			)
		);
	}
);

/* The same filter in the grid view and in the "Add media" window. */
add_action(
	'wp_enqueue_media',
	function () {
		$list = array();
		foreach ( imgw_folders() as $fo ) {
			$term = get_term( $fo['id'], 'imgw_folder' );
			if ( $term && ! is_wp_error( $term ) ) {
				$list[] = array(
					'slug' => $term->slug,
					'name' => str_repeat( '— ', $fo['depth'] ) . $fo['name'],
				);
			}
		}
		if ( ! $list ) {
			return;
		}
		wp_enqueue_script( 'imgw-media', IMGW_URL . 'assets/media.js', array( 'media-views' ), IMGW_VERSION, true );
		wp_localize_script(
			'imgw-media',
			'imgwFolders',
			array(
				'all'   => __( 'All folders', 'uploadwise' ),
				'label' => __( 'Filter by folder', 'uploadwise' ),
				'list'  => $list,
			)
		);
	}
);

/* A folder picker in an image's details, in the media library and in the "Add media" window. */
add_filter(
	'attachment_fields_to_edit',
	function ( $fields, $post ) {
		if ( ! is_object( $post ) || ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$all = imgw_folders();
		if ( ! $all ) {
			return $fields;
		}
		$terms   = get_the_terms( $post->ID, 'imgw_folder' );
		$current = is_array( $terms ) && $terms ? $terms[0]->slug : '';
		$html    = '<select name="attachments[' . (int) $post->ID . '][imgw_folder]" id="attachments-' . (int) $post->ID . '-imgw_folder"><option value="">' . esc_html__( 'No folder', 'uploadwise' ) . '</option>';
		foreach ( $all as $fo ) {
			$term = get_term( $fo['id'], 'imgw_folder' );
			if ( $term && ! is_wp_error( $term ) ) {
				$html .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $current, $term->slug, false ) . '>' . esc_html( str_repeat( '— ', $fo['depth'] ) . $fo['name'] ) . '</option>';
			}
		}
		/* WordPress saves this itself: it files an image under whatever is sent for one of its taxonomies. */
		$fields['imgw_folder'] = array(
			'label' => __( 'Folder', 'uploadwise' ),
			'input' => 'html',
			'html'  => $html . '</select>',
		);
		return $fields;
	},
	10,
	2
);

/* An Uploadwise column in the media library's list view: in use or not, the space taken, and a warning when there is no alt text. */
add_filter(
	'manage_media_columns',
	function ( $cols ) {
		$cols['imgw'] = __( 'Uploadwise', 'uploadwise' );
		return $cols;
	}
);

add_action(
	'manage_media_custom_column',
	function ( $col, $id ) {
		if ( 'imgw' !== $col || ! wp_attachment_is_image( $id ) ) {
			return;
		}
		$row = imgw_row( $id );
		if ( ! $row ) {
			echo '<span class="imgw-col muted">' . esc_html__( 'Not checked yet', 'uploadwise' ) . '</span>';
			return;
		}
		if ( 1 === (int) $row->used ) {
			$badge = array( 'good', __( 'In use', 'uploadwise' ) );
		} elseif ( 1 === (int) $row->keep ) {
			$badge = array( 'keep', __( 'Keep', 'uploadwise' ) );
		} elseif ( 0 === (int) $row->used ) {
			$badge = array( 'bad', __( 'Not in use', 'uploadwise' ) );
		} else {
			$badge = array( '', __( 'Not checked yet', 'uploadwise' ) );
		}
		echo '<span class="imgw-col"><span class="b ' . esc_attr( $badge[0] ) . '">' . esc_html( $badge[1] ) . '</span> <span class="sz">' . esc_html( imgw_size( $row->bytes ) ) . '</span>';
		if ( 1 === (int) $row->opt ) {
			/* translators: %s: size saved. */
			echo '<span class="sv">' . esc_html( sprintf( __( 'saved %s', 'uploadwise' ), imgw_size( $row->saved ) ) ) . '</span>';
		}
		if ( '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			echo '<span class="na">' . esc_html__( 'No alt text', 'uploadwise' ) . '</span>';
		}
		echo '</span>';
	},
	10,
	2
);

/* Styles for the column and for the dashboard widget. */
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'upload.php' === $hook || 'index.php' === $hook ) {
			wp_enqueue_style( 'imgw-media', IMGW_URL . 'assets/media.css', array(), IMGW_VERSION );
		}
	}
);
