<?php
/**
 * Plugin Name: Publish Time Twins
 * Description: See when scheduled posts and pages will go live in your own time zone, alongside the date shown by WordPress.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: rvlworks
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: publish-time-twins
 *
 * @package PublishTimeTwins
 */

defined( 'ABSPATH' ) || exit;

/**
 * Append a local-time placeholder to scheduled entries in the Date column.
 *
 * @param string  $display_time Date markup supplied by the list table.
 * @param WP_Post $post         Post displayed in the row.
 * @return string
 */
function publish_time_twins_add_local_time( $display_time, $post ) {
	if ( 'future' !== $post->post_status || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
		return $display_time;
	}

	// Use the stored UTC date to distinguish repeated wall-clock times when DST ends.
	$scheduled = get_post_datetime( $post, 'date', 'gmt' );
	if ( ! $scheduled ) {
		return $display_time;
	}

	return $display_time . sprintf(
		'<span class="publish-time-twins-local" hidden><br>%1$s <time datetime="%2$s"></time></span>',
		esc_html__( 'Your time:', 'publish-time-twins' ),
		esc_attr( gmdate( 'Y-m-d\TH:i:s\Z', $scheduled->getTimestamp() ) )
	);
}
add_filter( 'post_date_column_time', 'publish_time_twins_add_local_time', 10, 2 );

/**
 * Load the formatter on the built-in Posts and Pages list screens.
 *
 * @param string $hook_suffix Current admin page.
 */
function publish_time_twins_enqueue_formatter( $hook_suffix ) {
	if ( 'edit.php' !== $hook_suffix ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, array( 'post', 'page' ), true ) ) {
		return;
	}

	wp_enqueue_script(
		'publish-time-twins',
		plugins_url( 'assets/local-time.js', __FILE__ ),
		array(),
		'1.0.0',
		true
	);
}
add_action( 'admin_enqueue_scripts', 'publish_time_twins_enqueue_formatter' );
