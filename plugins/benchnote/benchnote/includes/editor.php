<?php
/**
 * Editor scripts and the projects list in the admin.
 *
 * @package Benchnote
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scripts for the block editor: the project panels on projects, and the period in
 * Post Date blocks everywhere.
 */
function benchnote_editor_assets() {
	$config = array(
		'postType' => BENCHNOTE_POST_TYPE,
		'statuses' => benchnote_statuses(),
	);

	wp_enqueue_script(
		'benchnote-dates',
		BENCHNOTE_URL . 'assets/dates.js',
		array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-i18n' ),
		BENCHNOTE_VERSION,
		true
	);
	wp_add_inline_script( 'benchnote-dates', 'window.benchnoteConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	wp_set_script_translations( 'benchnote-dates', 'benchnote' );

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || BENCHNOTE_POST_TYPE !== $screen->post_type ) {
		return;
	}
	wp_enqueue_script(
		'benchnote-editor',
		BENCHNOTE_URL . 'assets/editor.js',
		array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-compose' ),
		BENCHNOTE_VERSION,
		true
	);
	wp_set_script_translations( 'benchnote-editor', 'benchnote' );
	wp_enqueue_style( 'benchnote-editor', BENCHNOTE_URL . 'assets/editor.css', array(), BENCHNOTE_VERSION );
}
add_action( 'enqueue_block_editor_assets', 'benchnote_editor_assets' );

/**
 * Period and Status columns in the projects list.
 *
 * @param array $columns Columns.
 * @return array
 */
function benchnote_admin_columns( $columns ) {
	$new = array();
	foreach ( $columns as $key => $label ) {
		$new[ $key ] = $label;
		if ( 'title' === $key ) {
			$new['benchnote_period'] = __( 'Period', 'benchnote' );
			$new['benchnote_status'] = __( 'Status', 'benchnote' );
		}
	}
	return $new;
}
add_filter( 'manage_' . BENCHNOTE_POST_TYPE . '_posts_columns', 'benchnote_admin_columns' );

/**
 * Fill the Period and Status columns.
 *
 * @param string $column  Column.
 * @param int    $post_id Project ID.
 */
function benchnote_admin_column_content( $column, $post_id ) {
	$project = benchnote_get_project( $post_id );
	if ( ! $project ) {
		return;
	}
	if ( 'benchnote_period' === $column ) {
		echo esc_html( $project['period'] );
	} elseif ( 'benchnote_status' === $column ) {
		echo esc_html( '' !== $project['status_label'] ? $project['status_label'] : '—' );
	}
}
add_action( 'manage_' . BENCHNOTE_POST_TYPE . '_posts_custom_column', 'benchnote_admin_column_content', 10, 2 );
