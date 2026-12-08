<?php
/**
 * Plugin Name:       Bramblecote Alt Text Review
 * Description:       Finds images in your Media Library with missing, filename-style, or overly long alt text, lets you fix them in one screen, and exports a CSV report. No external services, no tracking.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Bramblecote
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bramblecote-alt-text-review
 *
 * @package Bramblecote_Alt_Text_Review
 *
 * Copyright (C) 2026 Bramblecote
 *
 * This program is free software; you can redistribute it and/or modify it under the terms of the
 * GNU General Public License as published by the Free Software Foundation; either version 2 of the
 * License, or (at your option) any later version. This program is distributed in the hope that it
 * will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BCATR_PER_PAGE', 25 );

/**
 * Classify an alt text value. Returns an array of issue codes (empty = fine).
 *
 * @param string $alt      The current alt text.
 * @param string $filename Optional attachment filename, used to detect filename-style alt text.
 * @return string[] Issue codes; empty if the alt text looks fine.
 */
function bcatr_classify( $alt, $filename = '' ) {
	$issues = array();
	$alt    = trim( (string) $alt );
	if ( '' === $alt ) {
		return array( 'missing' );
	}
	if ( preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|heic)$/i', $alt ) || preg_match( '/^(img|dsc|image|photo|screenshot|untitled)[-_ ]?\d*$/i', $alt ) || preg_match( '/^\d{6,}$/', $alt ) ) {
		$issues[] = 'filename';
	} elseif ( '' !== $filename && 0 === strcasecmp( $alt, pathinfo( $filename, PATHINFO_FILENAME ) ) ) {
		$issues[] = 'filename';
	}
	if ( function_exists( 'mb_strlen' ) ? mb_strlen( $alt ) > 125 : strlen( $alt ) > 125 ) {
		$issues[] = 'long';
	}
	if ( preg_match( '/^(image|picture|photo|graphic|screenshot)\s+of\b/i', $alt ) ) {
		$issues[] = 'redundant';
	}
	return $issues;
}

/**
 * Human-readable label for an issue code.
 *
 * @param string $code Issue code from bcatr_classify().
 * @return string
 */
function bcatr_issue_label( $code ) {
	$labels = array(
		'missing'   => __( 'Missing alt text', 'bramblecote-alt-text-review' ),
		'filename'  => __( 'Looks like a filename', 'bramblecote-alt-text-review' ),
		'long'      => __( 'Longer than 125 characters', 'bramblecote-alt-text-review' ),
		'redundant' => __( 'Starts with "image of" / "photo of"', 'bramblecote-alt-text-review' ),
	);
	return isset( $labels[ $code ] ) ? $labels[ $code ] : $code;
}

add_action(
	'admin_menu',
	function () {
		add_media_page(
			__( 'Alt Text Review', 'bramblecote-alt-text-review' ),
			__( 'Alt Text Review', 'bramblecote-alt-text-review' ),
			'upload_files',
			'bramblecote-alt-text-review',
			'bcatr_render_page'
		);
	}
);

/**
 * Fetch one page of image attachments with their alt text and issues.
 *
 * @param int  $paged        1-based page number of the Media Library query.
 * @param bool $only_issues  When true, skip attachments that have no issues.
 * @return array{rows: array, pages: int, total: int}
 */
function bcatr_query( $paged, $only_issues = true ) {
	$q    = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => BCATR_PER_PAGE,
			'paged'          => max( 1, (int) $paged ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
		)
	);
	$rows = array();
	foreach ( $q->posts as $p ) {
		$alt    = get_post_meta( $p->ID, '_wp_attachment_image_alt', true );
		$file   = get_attached_file( $p->ID );
		$issues = bcatr_classify( $alt, $file ? basename( $file ) : '' );
		if ( $only_issues && empty( $issues ) ) {
			continue;
		}
		$rows[] = array(
			'id'     => $p->ID,
			'title'  => get_the_title( $p ),
			'alt'    => (string) $alt,
			'issues' => $issues,
			'thumb'  => wp_get_attachment_image_url( $p->ID, 'thumbnail' ),
			'edit'   => get_edit_post_link( $p->ID, 'raw' ),
		);
	}
	return array(
		'rows'  => $rows,
		'pages' => (int) $q->max_num_pages,
		'total' => (int) $q->found_posts,
	);
}

/**
 * Save edited alt text from the audit screen. Returns the number of images updated.
 *
 * @return int
 */
function bcatr_handle_save() {
	if ( ! isset( $_POST['bcatr_save'] ) ) {
		return 0;
	}
	if ( ! current_user_can( 'upload_files' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'bcatr_save' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'bramblecote-alt-text-review' ), '', array( 'response' => 403 ) );
	}
	$saved = 0;
	$alts  = isset( $_POST['alt'] ) && is_array( $_POST['alt'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['alt'] ) ) : array();
	foreach ( $alts as $id => $value ) {
		$id = absint( $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || 'attachment' !== get_post_type( $id ) ) {
			continue;
		}
		if ( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $value ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $value );
			++$saved;
		}
	}
	return $saved;
}

/**
 * Stream a CSV of images that have issues, then exit.
 *
 * @return void
 */
function bcatr_handle_export() {
	if ( ! isset( $_GET['bcatr_export'] ) ) {
		return;
	}
	if ( ! current_user_can( 'upload_files' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'bcatr_export' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'bramblecote-alt-text-review' ), '', array( 'response' => 403 ) );
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="bramblecote-alt-text-review.csv"' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'attachment_id', 'title', 'alt_text', 'issues', 'edit_url' ) );
	$page = 1;
	do {
		$r = bcatr_query( $page, true );
		foreach ( $r['rows'] as $row ) {
			// Prefix formula-leading characters so spreadsheets do not execute cell content.
			$alt = preg_match( '/^[=+\-@]/', $row['alt'] ) ? "'" . $row['alt'] : $row['alt'];
			fputcsv( $out, array( $row['id'], $row['title'], $alt, implode( '|', $row['issues'] ), $row['edit'] ) );
		}
		++$page;
	} while ( $page <= $r['pages'] );
	exit;
}
add_action( 'admin_init', 'bcatr_handle_export' );

/**
 * Render the Media > Alt Text Review admin screen.
 *
 * @return void
 */
function bcatr_render_page() {
	if ( ! current_user_can( 'upload_files' ) ) {
		return;
	}
	$saved = bcatr_handle_save();
	$paged = 1;
	if ( isset( $_GET['paged'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'bcatr_page' ) ) {
		$paged = max( 1, absint( wp_unslash( $_GET['paged'] ) ) );
	}
	$data = bcatr_query( $paged, true );
	$base = admin_url( 'upload.php?page=bramblecote-alt-text-review' );
	echo '<div class="wrap"><h1>' . esc_html__( 'Alt Text Review', 'bramblecote-alt-text-review' ) . '</h1>';
	echo '<p>' . esc_html__( 'Showing images on this page of your Media Library that need attention. Everything runs on your own site; nothing is sent anywhere.', 'bramblecote-alt-text-review' ) . '</p>';
	if ( $saved ) {
		/* translators: %d: number of images updated */
		echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d image updated.', '%d images updated.', $saved, 'bramblecote-alt-text-review' ), $saved ) ) . '</p></div>';
	}
	$export = wp_nonce_url( add_query_arg( 'bcatr_export', '1', $base ), 'bcatr_export' );
	echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Download CSV report', 'bramblecote-alt-text-review' ) . '</a></p>';

	if ( empty( $data['rows'] ) ) {
		echo '<p><strong>' . esc_html__( 'No problems found on this page of results.', 'bramblecote-alt-text-review' ) . '</strong></p>';
	} else {
		echo '<form method="post" action="' . esc_url( wp_nonce_url( add_query_arg( 'paged', $paged, $base ), 'bcatr_page' ) ) . '">';
		wp_nonce_field( 'bcatr_save' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Image', 'bramblecote-alt-text-review' ) . '</th><th>' . esc_html__( 'Issue', 'bramblecote-alt-text-review' ) . '</th><th>' . esc_html__( 'Alt text', 'bramblecote-alt-text-review' ) . '</th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$labels = array_map( 'bcatr_issue_label', $row['issues'] );
			echo '<tr><td>';
			if ( $row['thumb'] ) {
				echo '<img src="' . esc_url( $row['thumb'] ) . '" alt="" width="60" height="60" style="object-fit:cover"> ';
			}
			echo '<a href="' . esc_url( $row['edit'] ) . '">' . esc_html( $row['title'] ) . '</a></td>';
			echo '<td>' . esc_html( implode( '; ', $labels ) ) . '</td>';
			echo '<td><input type="text" class="large-text" name="alt[' . (int) $row['id'] . ']" value="' . esc_attr( $row['alt'] ) . '" aria-label="' . esc_attr__( 'Alt text', 'bramblecote-alt-text-review' ) . '"></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button type="submit" name="bcatr_save" value="1" class="button button-primary">' . esc_html__( 'Save changes', 'bramblecote-alt-text-review' ) . '</button></p></form>';
		echo '<p class="description">' . esc_html__( 'Tip: decorative images can keep empty alt text. Leave the field blank if the image adds no information.', 'bramblecote-alt-text-review' ) . '</p>';
	}
	if ( $data['pages'] > 1 ) {
		echo '<p>';
		if ( $paged > 1 ) {
			echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'paged', $paged - 1, $base ), 'bcatr_page' ) ) . '">&laquo; ' . esc_html__( 'Previous', 'bramblecote-alt-text-review' ) . '</a> ';
		}
		/* translators: 1: current page, 2: total pages */
		echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'bramblecote-alt-text-review' ), $paged, $data['pages'] ) ) . ' ';
		if ( $paged < $data['pages'] ) {
			echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'paged', $paged + 1, $base ), 'bcatr_page' ) ) . '">' . esc_html__( 'Next', 'bramblecote-alt-text-review' ) . ' &raquo;</a>';
		}
		echo '</p>';
	}
	echo '</div>';
}
