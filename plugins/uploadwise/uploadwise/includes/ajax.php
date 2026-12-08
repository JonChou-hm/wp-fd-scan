<?php
/**
 * Admin actions that run in the background: the check, optimising, restoring and deleting.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, and read-only passes over WordPress's tables; every query with a value in it goes through $wpdb->prepare().

/* The check, a few seconds at a time. */
add_action(
	'wp_ajax_imgw_scan',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		wp_send_json_success( imgw_scan_step( ! empty( $_POST['restart'] ) ) );
	}
);

/* Optimise everything that has not been done yet, a few seconds at a time. */
add_action(
	'wp_ajax_imgw_optimise_all',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		global $wpdb;
		$images = imgw_table( 'images' );
		$t0     = microtime( true );
		$saved  = 0;
		$count  = 0;
		do {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attachment_id FROM %i WHERE opt = 0 AND mime IN ('image/jpeg','image/png','image/webp') ORDER BY bytes DESC LIMIT 1", $images ) );
			if ( ! $id ) {
				break;
			}
			$done = imgw_optimise( $id );
			if ( is_wp_error( $done ) ) {
				$wpdb->update( $images, array( 'opt' => 3 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
			} else {
				$saved += $done['saved'];
			}
			++$count;
		} while ( microtime( true ) - $t0 < 8 );

		wp_send_json_success(
			array(
				'count'     => $count,
				'saved'     => $saved,
				'remaining' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE opt = 0 AND mime IN ('image/jpeg','image/png','image/webp')", $images ) ),
			)
		);
	}
);

/* One image: optimise, restore, remove its saved original, delete it, change its text or folder, or mark it "keep". */
add_action(
	'wp_ajax_imgw_item',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		global $wpdb;
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$as  = isset( $_POST['as'] ) ? sanitize_key( wp_unslash( $_POST['as'] ) ) : 'row';
		$row = $id ? imgw_row( $id ) : null;
		if ( ! $row || 'attachment' !== get_post_type( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That image is no longer in the media library.', 'uploadwise' ) ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change this image.', 'uploadwise' ) ) );
		}

		switch ( $do ) {
			case 'optimise':
				if ( 3 === (int) $row->opt ) {
					$wpdb->update( imgw_table( 'images' ), array( 'opt' => 0 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
				}
				$done = imgw_optimise( $id );
				if ( is_wp_error( $done ) ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				break;

			case 'restore':
				$done = imgw_restore( $id );
				if ( is_wp_error( $done ) ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				break;

			case 'drop_backup':
				imgw_delete_backup( $id );
				break;

			case 'convert':
				/* A smaller WebP or AVIF copy beside each of the image's files. */
				$done = imgw_convert( $id );
				if ( is_wp_error( $done ) ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				break;

			case 'unconvert':
				imgw_remove_copies( $id );
				break;

			case 'copy_as':
				/* The image saved in another format as a new image in the media library. */
				if ( ! current_user_can( 'upload_files' ) ) {
					wp_send_json_error( array( 'message' => __( 'You are not allowed to add images.', 'uploadwise' ) ) );
				}
				$done = imgw_copy_as( $id, isset( $_POST['value'] ) ? sanitize_key( wp_unslash( $_POST['value'] ) ) : '' );
				if ( is_wp_error( $done ) ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				wp_send_json_success(
					array(
						'html'    => imgw_item_html( $id, $as ),
						/* translators: %s: file name. */
						'message' => sprintf( __( 'Saved as %s.', 'uploadwise' ), wp_basename( (string) get_attached_file( $done ) ) ),
					)
				);
				break;

			case 'delete':
				if ( ! current_user_can( 'delete_post', $id ) ) {
					wp_send_json_error( array( 'message' => __( 'You are not allowed to delete this image.', 'uploadwise' ) ) );
				}
				if ( 0 !== (int) $row->used || 1 === (int) $row->keep ) {
					wp_send_json_error( array( 'message' => __( 'Only images that the last check found to be not in use can be deleted here.', 'uploadwise' ) ) );
				}
				if ( ! imgw_scan_is_fresh() ) {
					wp_send_json_error( array( 'message' => __( 'The last check is more than a day old. Run "Check now" first so nothing in use is deleted.', 'uploadwise' ) ) );
				}
				if ( imgw_quick_used( $id ) ) {
					$wpdb->update( imgw_table( 'images' ), array( 'used' => 1 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
					wp_send_json_error(
						array(
							'message' => __( 'This image has been put to use since the last check, so it was not deleted.', 'uploadwise' ),
							'html'    => imgw_item_html( $id, $as ),
						)
					);
				}
				if ( ! wp_delete_attachment( $id, ! ( defined( 'MEDIA_TRASH' ) && MEDIA_TRASH ) ) ) {
					wp_send_json_error( array( 'message' => __( 'The image could not be deleted.', 'uploadwise' ) ) );
				}
				wp_send_json_success(
					array(
						'removed' => true,
						'counts'  => imgw_folder_counts(),
					)
				);
				break;

			case 'details':
				/* Everything from the details panel: the four pieces of text and the folder. */
				foreach ( array_keys( imgw_text_fields() ) as $field ) {
					if ( isset( $_POST[ $field ] ) ) {
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned to suit each field in imgw_set_text().
						imgw_set_text( $id, $field, wp_unslash( $_POST[ $field ] ) );
					}
				}
				if ( isset( $_POST['folder'] ) && ! imgw_set_folder( $id, absint( $_POST['folder'] ) ) ) {
					wp_send_json_error( array( 'message' => __( 'That folder no longer exists.', 'uploadwise' ) ) );
				}
				break;

			case 'field':
				/* One piece of text, saved as it is typed on the Alt text and descriptions screen. */
				$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
				if ( ! array_key_exists( $field, imgw_text_fields() ) ) {
					wp_send_json_error( array( 'message' => __( 'Unknown action.', 'uploadwise' ) ) );
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned to suit each field in imgw_set_text().
				imgw_set_text( $id, $field, isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : '' );
				break;

			case 'text':
				/* Text written from a pattern, for many images at once. */
				$field = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
				$mode  = isset( $_POST['mode'] ) && 'all' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'all' : 'empty';
				$tpl   = isset( $_POST['value'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : '';
				if ( ! array_key_exists( $field, imgw_text_fields() ) || '' === $tpl ) {
					wp_send_json_error( array( 'message' => __( 'Type the text to use first.', 'uploadwise' ) ) );
				}
				imgw_apply_text( $id, $field, $mode, $tpl );
				break;

			case 'keep':
				/* "Keep": never list this image as not in use. For images used somewhere the check cannot see. */
				$wpdb->update( imgw_table( 'images' ), array( 'keep' => empty( $_POST['value'] ) ? 0 : 1 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
				break;

			case 'folder':
				if ( ! imgw_set_folder( $id, isset( $_POST['value'] ) ? absint( $_POST['value'] ) : 0 ) ) {
					wp_send_json_error( array( 'message' => __( 'That folder no longer exists.', 'uploadwise' ) ) );
				}
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'uploadwise' ) ) );
		}

		wp_send_json_success(
			array(
				'html'   => imgw_item_html( $id, $as ),
				'counts' => in_array( $do, array( 'details', 'folder' ), true ) ? imgw_folder_counts() : null,
			)
		);
	}
);

/* Remove every saved original. */
add_action(
	'wp_ajax_imgw_delete_backups',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		imgw_delete_all_backups();
		wp_send_json_success();
	}
);

/* The details panel for one image. */
add_action(
	'wp_ajax_imgw_detail',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$html = $id && 'attachment' === get_post_type( $id ) ? imgw_detail_html( $id ) : '';
		if ( '' === $html ) {
			wp_send_json_error( array( 'message' => __( 'That image is no longer in the media library.', 'uploadwise' ) ) );
		}
		wp_send_json_success( array( 'html' => $html ) );
	}
);

/* What a pattern would write for one image, shown before it is applied to many. */
add_action(
	'wp_ajax_imgw_preview_text',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$tpl = isset( $_POST['value'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : '';
		wp_send_json_success( array( 'text' => $id && 'attachment' === get_post_type( $id ) ? imgw_fill_template( $tpl, $id ) : '' ) );
	}
);

/* Folders: add, rename or delete one. Deleting a folder only removes the label; its images stay in the library. */
add_action(
	'wp_ajax_imgw_folder',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$name = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
		if ( 'delete' !== $do && '' === $name ) {
			wp_send_json_error( array( 'message' => __( 'Give the folder a name.', 'uploadwise' ) ) );
		}
		if ( 'add' !== $do && ! term_exists( $id, 'imgw_folder' ) ) {
			wp_send_json_error( array( 'message' => __( 'That folder no longer exists.', 'uploadwise' ) ) );
		}
		if ( 'add' === $do ) {
			$parent = isset( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0;
			$done   = wp_insert_term( $name, 'imgw_folder', array( 'parent' => $parent && term_exists( $parent, 'imgw_folder' ) ? $parent : 0 ) );
		} elseif ( 'rename' === $do ) {
			$done = wp_update_term(
				$id,
				'imgw_folder',
				array(
					'name' => $name,
					'slug' => sanitize_title( $name ),
				)
			);
		} elseif ( 'delete' === $do ) {
			$done = wp_delete_term( $id, 'imgw_folder' );
		} else {
			$done = new WP_Error( 'imgw', __( 'Unknown action.', 'uploadwise' ) );
		}
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => 'term_exists' === $done->get_error_code() ? __( 'There is already a folder with that name here.', 'uploadwise' ) : $done->get_error_message() ) );
		}
		wp_send_json_success( array( 'id' => is_array( $done ) ? (int) $done['term_id'] : $id ) );
	}
);

/* Fill in every missing alt text, a few seconds at a time. Alt text that already exists is never changed. */
add_action(
	'wp_ajax_imgw_fill_all',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		global $wpdb;
		$cursor = isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0;
		$t0     = microtime( true );
		$count  = 0;
		do {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT i.attachment_id FROM %i i
					LEFT JOIN {$wpdb->postmeta} a ON a.post_id = i.attachment_id AND a.meta_key = '_wp_attachment_image_alt'
					WHERE ( a.meta_value IS NULL OR a.meta_value = '' ) AND i.attachment_id > %d
					ORDER BY i.attachment_id ASC LIMIT 25",
					imgw_table( 'images' ),
					$cursor
				)
			);
			foreach ( $ids as $id ) {
				$cursor = (int) $id;
				if ( imgw_apply_text( $cursor, 'alt', 'empty', '{best}' ) ) {
					++$count;
				}
			}
		} while ( $ids && microtime( true ) - $t0 < 5 );

		wp_send_json_success(
			array(
				'cursor'    => $cursor,
				'count'     => $count,
				'done'      => ! $ids,
				'remaining' => (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM %i i
						LEFT JOIN {$wpdb->postmeta} a ON a.post_id = i.attachment_id AND a.meta_key = '_wp_attachment_image_alt'
						WHERE ( a.meta_value IS NULL OR a.meta_value = '' ) AND i.attachment_id > %d",
						imgw_table( 'images' ),
						$cursor
					)
				),
			)
		);
	}
);

/* Make a WebP or AVIF copy of every image that has none yet, a few seconds at a time. */
add_action(
	'wp_ajax_imgw_convert_all',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		global $wpdb;
		$images = imgw_table( 'images' );
		$t0     = microtime( true );
		$saved  = 0;
		$count  = 0;
		do {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT attachment_id FROM %i WHERE conv = 0 AND mime IN ('image/jpeg','image/png') ORDER BY bytes DESC LIMIT 1", $images ) );
			if ( ! $id ) {
				break;
			}
			$done = imgw_convert( $id );
			if ( is_wp_error( $done ) ) {
				if ( 'imgw_format' === $done->get_error_code() ) {
					wp_send_json_error( array( 'message' => $done->get_error_message() ) );
				}
				$wpdb->update( $images, array( 'conv' => 2 ), array( 'attachment_id' => $id ), array( '%d' ), array( '%d' ) );
			} else {
				$saved += $done['saved'];
			}
			++$count;
		} while ( microtime( true ) - $t0 < 8 );

		wp_send_json_success(
			array(
				'count'     => $count,
				'saved'     => $saved,
				'remaining' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE conv = 0 AND mime IN ('image/jpeg','image/png')", $images ) ),
			)
		);
	}
);

/* Remove every WebP and AVIF copy. The images themselves are not touched. */
add_action(
	'wp_ajax_imgw_delete_copies',
	function () {
		check_ajax_referer( 'imgw', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'uploadwise' ) ), 403 );
		}
		imgw_remove_all_copies();
		wp_send_json_success();
	}
);
