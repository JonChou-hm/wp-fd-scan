<?php
/**
 * Settings.
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

/** Default settings. */
function imgw_defaults() {
	return array(
		'quality'             => 80,
		'max_dim'             => 2560,
		'backup'              => 1,
		'auto'                => 0,
		'auto_title'          => 0,
		'auto_alt'            => 0,
		'schedule'            => 'off',
		'copy_format'         => 'webp',
		'copy_serve'          => 1,
		'copy_auto'           => 0,
		'delete_on_uninstall' => 0,
	);
}

/** Current settings. */
function imgw_settings() {
	$s = get_option( 'imgw_settings', array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), imgw_defaults() );
}

/**
 * Cleans settings sent from the form.
 *
 * @param array $in Raw values.
 * @return array
 */
function imgw_sanitize_settings( $in ) {
	$in = is_array( $in ) ? $in : array();
	return array(
		'quality'             => min( 100, max( 40, isset( $in['quality'] ) ? (int) $in['quality'] : 80 ) ),
		'max_dim'             => isset( $in['max_dim'] ) && (int) $in['max_dim'] > 0 ? min( 10000, max( 500, (int) $in['max_dim'] ) ) : 0,
		'backup'              => empty( $in['backup'] ) ? 0 : 1,
		'auto'                => empty( $in['auto'] ) ? 0 : 1,
		'auto_title'          => empty( $in['auto_title'] ) ? 0 : 1,
		'auto_alt'            => empty( $in['auto_alt'] ) ? 0 : 1,
		'schedule'            => isset( $in['schedule'] ) && in_array( $in['schedule'], array( 'daily', 'weekly' ), true ) ? $in['schedule'] : 'off',
		'copy_format'         => isset( $in['copy_format'] ) && 'avif' === $in['copy_format'] ? 'avif' : 'webp',
		'copy_serve'          => empty( $in['copy_serve'] ) ? 0 : 1,
		'copy_auto'           => empty( $in['copy_auto'] ) ? 0 : 1,
		'delete_on_uninstall' => empty( $in['delete_on_uninstall'] ) ? 0 : 1,
	);
}
