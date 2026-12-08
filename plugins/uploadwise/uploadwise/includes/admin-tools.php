<?php
/**
 * Admin extras: the CSV download and the dashboard widget.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * One line of a CSV file.
 *
 * @param array $cells Values.
 * @return string
 */
function imgw_csv_line( $cells ) {
	$out = array();
	foreach ( $cells as $cell ) {
		$cell = (string) $cell;
		/* Stop spreadsheet programs from treating text as a formula. */
		if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@' ), true ) ) {
			$cell = "'" . $cell;
		}
		$out[] = '"' . str_replace( '"', '""', $cell ) . '"';
	}
	return implode( ',', $out ) . "\r\n";
}

/* Download the list on the Images screen, as it is filtered, as a spreadsheet. */
add_action(
	'admin_post_imgw_export',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'uploadwise' ) );
		}
		check_admin_referer( 'imgw_export' );
		$in = array();
		foreach ( array( 'view', 'sort', 'type', 's', 'folder' ) as $k ) {
			$in[ $k ] = isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		$a = imgw_list_args( $in );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="uploadwise-' . gmdate( 'Y-m-d' ) . '.csv"' );
		/* The mark at the start tells spreadsheet programs the file is UTF-8. */
		echo "\xEF\xBB\xBF";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML; cells are quoted in imgw_csv_line().
		echo imgw_csv_line(
			array(
				__( 'ID', 'uploadwise' ),
				__( 'File', 'uploadwise' ),
				__( 'Address', 'uploadwise' ),
				__( 'Title', 'uploadwise' ),
				__( 'Alt text', 'uploadwise' ),
				__( 'Caption', 'uploadwise' ),
				__( 'Description', 'uploadwise' ),
				__( 'Folder', 'uploadwise' ),
				__( 'Type', 'uploadwise' ),
				__( 'Width', 'uploadwise' ),
				__( 'Height', 'uploadwise' ),
				__( 'Files', 'uploadwise' ),
				__( 'Space (bytes)', 'uploadwise' ),
				__( 'In use', 'uploadwise' ),
				__( 'Used in (places)', 'uploadwise' ),
				__( 'Optimised', 'uploadwise' ),
				__( 'Saved (bytes)', 'uploadwise' ),
				__( 'Uploaded', 'uploadwise' ),
			)
		);
		$offset = 0;
		do {
			$rows  = imgw_query_rows( $a['view'], $a['like'], $a['sort'], 200, $offset, 0, $a['ftt'], $a['mime'] );
			$usage = imgw_usage_for( wp_list_pluck( $rows, 'attachment_id' ) );
			foreach ( $rows as $r ) {
				$id      = (int) $r->attachment_id;
				$folders = get_the_terms( $id, 'imgw_folder' );
				$used    = 1 === (int) $r->keep ? __( 'Keep', 'uploadwise' ) : ( 1 === (int) $r->used ? __( 'Yes', 'uploadwise' ) : ( 0 === (int) $r->used ? __( 'No', 'uploadwise' ) : __( 'Not checked yet', 'uploadwise' ) ) );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML; cells are quoted in imgw_csv_line().
				echo imgw_csv_line(
					array(
						$id,
						(string) $r->file,
						(string) wp_get_attachment_url( $id ),
						$r->post_title,
						(string) $r->alt,
						$r->post_excerpt,
						$r->post_content,
						is_array( $folders ) ? implode( ', ', wp_list_pluck( $folders, 'name' ) ) : '',
						strtoupper( str_replace( array( 'image/', '+xml' ), '', $r->mime ) ),
						(int) $r->width,
						(int) $r->height,
						(int) $r->files,
						(int) $r->bytes,
						$used,
						isset( $usage[ $id ] ) ? count( $usage[ $id ] ) : 0,
						1 === (int) $r->opt ? __( 'Yes', 'uploadwise' ) : __( 'No', 'uploadwise' ),
						(int) $r->saved,
						$r->post_date,
					)
				);
			}
			$offset += 200;
		} while ( 200 === count( $rows ) );
		exit;
	}
);

/* Dashboard widget. */
add_action(
	'wp_dashboard_setup',
	function () {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'imgw_dashboard', __( 'Uploadwise', 'uploadwise' ), 'imgw_dashboard_widget' );
		}
	}
);

/** What the dashboard widget shows. */
function imgw_dashboard_widget() {
	$t    = imgw_totals();
	$base = imgw_base_url();
	if ( empty( $t['images'] ) ) {
		echo '<p>' . esc_html__( 'Your images have not been checked yet.', 'uploadwise' ) . '</p><p><a class="button button-primary" href="' . esc_url( $base ) . '">' . esc_html__( 'Open Uploadwise', 'uploadwise' ) . '</a></p>';
		return;
	}
	$c      = imgw_counts();
	$health = imgw_health();
	$img    = add_query_arg( 'tab', 'images', $base );
	$cells  = array(
		array( __( 'Library health', 'uploadwise' ), $health['score'] . '/100', '', $base, '' ),
		array( __( 'Images', 'uploadwise' ), number_format_i18n( $t['images'] ), imgw_size( $t['bytes'] ), $img, '' ),
		array( __( 'Saved', 'uploadwise' ), imgw_size( $t['saved'] ), '', add_query_arg( 'view', 'optimised', $img ), 'good' ),
		array( __( 'Not in use', 'uploadwise' ), number_format_i18n( $t['unused'] ), imgw_size( $t['unused_bytes'] ), add_query_arg( 'view', 'unused', $img ), $t['unused'] ? 'bad' : '' ),
		array( __( 'Not optimised', 'uploadwise' ), number_format_i18n( $t['todo'] ), '', add_query_arg( 'view', 'todo', $img ), '' ),
		array( __( 'No alt text', 'uploadwise' ), number_format_i18n( $c['noalt'] ), '', add_query_arg( array( 'tab' => 'text', 'view' => 'noalt' ), $base ), $c['noalt'] ? 'bad' : '' ),
	);
	echo '<div class="imgw-dash">';
	foreach ( $cells as $cell ) {
		printf( '<a href="%s"><span class="l">%s</span><span class="v %s">%s</span><span class="s">%s</span></a>', esc_url( $cell[3] ), esc_html( $cell[0] ), esc_attr( $cell[4] ), esc_html( $cell[1] ), esc_html( $cell[2] ) );
	}
	echo '</div><p class="imgw-dash-foot"><a class="button" href="' . esc_url( $base ) . '">' . esc_html__( 'Open Uploadwise', 'uploadwise' ) . '</a>';
	$last = imgw_last_scan();
	if ( $last ) {
		/* translators: %s: how long ago, such as "5 minutes". */
		echo ' <span>' . esc_html( sprintf( __( 'Last checked %s ago.', 'uploadwise' ), human_time_diff( $last ) ) ) . '</span>';
	}
	echo '</p>';
}
