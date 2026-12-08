<?php
/**
 * Grid View markup (legacy include path).
 *
 * Prefer Zeventra_EB_Grid_View::render_shortcode() for full AJAX wrapper.
 * This file remains for backward-compatible includes.
 *
 * @package Zeventra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Zeventra_EB_Grid_View' ) ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public filter query args.
	$zozo_eb_raw = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
	// phpcs:enable
	$zozo_eb_context = Zeventra_EB_Grid_View::sanitize_context( $zozo_eb_raw );

	$paged = 1;
	if ( get_query_var( 'paged' ) ) {
		$paged = absint( get_query_var( 'paged' ) );
	} elseif ( get_query_var( 'page' ) ) {
		$paged = absint( get_query_var( 'page' ) );
	}

	$zozo_eb_inner = Zeventra_EB_Grid_View::render_inner( $zozo_eb_context, $paged );
	echo $zozo_eb_inner['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer.
	return;
}

// Legacy fallback if the Grid View class is unavailable.
$paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : ( get_query_var( 'page' ) ? get_query_var( 'page' ) : 1 );

$zozo_eb_args = array(
	'post_type'      => 'zozo_event',
	'posts_per_page' => 6,
	'paged'          => $paged,
	'order'          => 'ASC',
);

$zozo_eb_events_query = new WP_Query( $zozo_eb_args );

if ( $zozo_eb_events_query->have_posts() && class_exists( '\Zeventra\Frontend\Templates' ) ) {
	\Zeventra\Frontend\Templates::render_grid_layout(
		$zozo_eb_events_query,
		array(
			'context' => 'archive',
			'layout'  => 'grid',
			'columns' => 3,
		)
	);
} else {
	echo '<p>' . esc_html__( 'No events found matching your filters.', 'zeventra' ) . '</p>';
}
wp_reset_postdata();
