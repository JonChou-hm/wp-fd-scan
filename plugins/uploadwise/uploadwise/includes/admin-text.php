<?php
/**
 * Admin: Alt text and descriptions. Every image's title, alt text, caption and description in one place,
 * saved as you type.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * One image on the Alt text and descriptions screen.
 *
 * @param object $r Row from imgw_query_rows().
 * @return string HTML.
 */
function imgw_render_text_row( $r ) {
	$id    = (int) $r->attachment_id;
	$alt   = isset( $r->alt ) ? (string) $r->alt : '';
	$guess = '' === $alt ? imgw_suggest_alt( $id ) : '';
	$lab   = imgw_text_fields();
	$h     = '<tr class="imgw-item" data-id="' . $id . '" data-can="" data-keep="' . (int) $r->keep . '">';
	$h    .= '<td class="th"><button type="button" class="imgw-open" data-id="' . $id . '" aria-label="' . esc_attr__( 'Open details', 'uploadwise' ) . '">' . wp_get_attachment_image( $id, 'medium', true ) . '</button><div class="muted">' . esc_html( wp_basename( (string) $r->file ) ) . '</div>' . imgw_used_badge( $r ) . '</td>';
	$h    .= '<td class="tf"><label><span>' . esc_html( $lab['title'] ) . '</span><input type="text" class="imgw-f" data-field="title" value="' . esc_attr( $r->post_title ) . '"></label>';
	$h    .= '<label><span>' . esc_html( $lab['alt'] ) . ( '' === $alt ? ' <em class="bad">' . esc_html__( 'missing', 'uploadwise' ) . '</em>' : '' ) . '</span><input type="text" class="imgw-f' . ( '' === $alt ? ' need' : '' ) . '" data-field="alt" value="' . esc_attr( $alt ) . '"></label>';
	if ( '' !== $guess ) {
		$h .= '<button type="button" class="suggest" data-suggest="' . esc_attr( $guess ) . '" data-for="alt"><span class="dashicons dashicons-lightbulb"></span>' . esc_html( $guess ) . '</button>';
	}
	$h .= '</td>';
	$h .= '<td class="tf"><label><span>' . esc_html( $lab['caption'] ) . '</span><textarea class="imgw-f" data-field="caption" rows="2">' . esc_textarea( $r->post_excerpt ) . '</textarea></label></td>';
	$h .= '<td class="tf"><label><span>' . esc_html( $lab['description'] ) . '</span><textarea class="imgw-f" data-field="description" rows="2">' . esc_textarea( $r->post_content ) . '</textarea></label></td>';
	$h .= '<td class="state"><span class="msg" role="status"></span></td></tr>';
	return $h;
}

/** Alt text and descriptions. */
function imgw_page_text() {
	$a     = imgw_list_args();
	$c     = imgw_view_counts();
	$base  = add_query_arg( 'tab', 'text', imgw_base_url() );
	$paged = max( 1, (int) imgw_get( 'paged' ) );
	$per   = 25;
	$views = array(
		'all'       => __( 'All images', 'uploadwise' ),
		'noalt'     => __( 'No alt text', 'uploadwise' ),
		'nocaption' => __( 'No caption', 'uploadwise' ),
		'nodesc'    => __( 'No description', 'uploadwise' ),
	);
	$view  = isset( $views[ $a['view'] ] ) ? $a['view'] : 'all';
	$sort  = '' === imgw_get( 'sort' ) ? 'newest' : $a['sort'];
	$keep  = array_filter(
		array(
			'view'   => 'all' === $view ? '' : $view,
			's'      => $a['q'],
			'folder' => $a['fpick'],
		)
	);
	$here  = add_query_arg( $keep, $base );
	$total = imgw_count_rows( $view, $a['like'], $a['ftt'] );
	$rows  = imgw_query_rows( $view, $a['like'], $sort, $per, ( $paged - 1 ) * $per, 0, $a['ftt'] );

	/* Fill in every missing alt text in one go. */
	if ( $c['noalt'] ) {
		echo '<div class="box fillall"><span class="ic dashicons dashicons-lightbulb"></span><div class="what"><strong>';
		/* translators: %s: number of images. */
		echo esc_html( sprintf( _n( '%s image has no alt text', '%s images have no alt text', $c['noalt'], 'uploadwise' ), number_format_i18n( $c['noalt'] ) ) );
		echo '</strong><span>' . esc_html__( 'Uploadwise can give each of them a sensible starting point: the name of the product or page the image belongs to, or the image\'s own title if it is not on one. Alt text that is already written is never changed, and you can improve any of them below afterwards.', 'uploadwise' ) . '</span>';
		imgw_progress();
		echo '</div><button type="button" class="iw-btn primary" id="imgw-fill-all">' . esc_html__( 'Fill in missing alt text', 'uploadwise' ) . '</button></div>';
	}

	echo '<div class="tablewrap textwrap"><div class="tabs">';
	foreach ( $views as $k => $label ) {
		printf( '<a class="%s" href="%s">%s<span class="c">%s</span></a>', $k === $view ? 'on' : '', esc_url( add_query_arg( array_merge( $keep, array( 'view' => 'all' === $k ? false : $k ) ), $base ) ), esc_html( $label ), esc_html( number_format_i18n( $c[ $k ] ) ) );
	}
	echo '</div><form class="toolbar" method="get" action="' . esc_url( admin_url( 'upload.php' ) ) . '"><input type="hidden" name="page" value="uploadwise"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'imgw_admin' ) ) . '"><input type="hidden" name="tab" value="text">';
	if ( 'all' !== $view ) {
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	}
	imgw_search_box( $a['q'], __( 'Search title, file name, alt text or description', 'uploadwise' ) );
	echo '<span class="tools"><select name="folder" class="auto" aria-label="' . esc_attr__( 'Folder', 'uploadwise' ) . '"><option value="">' . esc_html__( 'All folders', 'uploadwise' ) . '</option><option value="none"' . selected( $a['fpick'], 'none', false ) . '>' . esc_html__( 'Not in a folder', 'uploadwise' ) . '</option>';
	foreach ( $a['folders'] as $fo ) {
		echo '<option value="' . (int) $fo['id'] . '"' . selected( $a['fpick'], (string) $fo['id'], false ) . '>' . esc_html( str_repeat( '— ', $fo['depth'] ) . $fo['name'] ) . '</option>';
	}
	echo '</select><span class="muted autosave"><span class="dashicons dashicons-saved"></span>' . esc_html__( 'Changes are saved as you go', 'uploadwise' ) . '</span></span></form>';

	if ( ! $rows ) {
		echo '<p class="none">' . ( 'all' === $view ? esc_html__( 'No images here.', 'uploadwise' ) : esc_html__( 'Nothing missing here. Nicely done.', 'uploadwise' ) ) . '</p></div>';
		return;
	}
	echo '<table class="tbl text"><tbody id="imgw-items">';
	foreach ( $rows as $r ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in imgw_render_text_row().
		echo imgw_render_text_row( $r );
	}
	echo '</tbody></table></div>';
	imgw_pages( $total, $per, $paged, $here );
}
