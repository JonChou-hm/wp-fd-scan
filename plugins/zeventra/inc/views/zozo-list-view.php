<?php
/**
 * List View markup (legacy include path).
 *
 * Prefer Zeventra_EB_List_View::render_shortcode() for full AJAX wrapper.
 *
 * @package Zeventra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Prevent breaking WordPress REST API JSON responses.
if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
	return;
}

if ( class_exists( 'Zeventra_EB_List_View' ) ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public filter query args.
	$zozo_eb_raw = isset( $_GET ) && is_array( $_GET ) ? $_GET : array();
	// phpcs:enable
	$zozo_eb_context = Zeventra_EB_List_View::sanitize_context( $zozo_eb_raw );

	$paged = 1;
	if ( get_query_var( 'paged' ) ) {
		$paged = absint( get_query_var( 'paged' ) );
	} elseif ( get_query_var( 'page' ) ) {
		$paged = absint( get_query_var( 'page' ) );
	}

	$zozo_eb_inner = Zeventra_EB_List_View::render_inner( $zozo_eb_context, $paged );
	echo $zozo_eb_inner['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared renderer.
	return;
}

echo '<p>' . esc_html__( 'No events found.', 'zeventra' ) . '</p>';
