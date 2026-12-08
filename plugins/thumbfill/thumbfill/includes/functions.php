<?php
/**
 * The plugin's functions, loaded by the main file.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option name for a content type; posts keep the original names.
 *
 * @param string $base Base option name, e.g. BPFIR_OPT_POOL.
 * @param string $type Content type.
 * @return string
 */
function bpfir_option( string $base, string $type ): string {
	return 'post' === $type ? $base : $base . '_' . $type;
}

/**
 * Creates the plugin's options on activation without overwriting existing values.
 */
function bpfir_activate() {
	foreach ( BPFIR_TYPES as $type ) {
		add_option( bpfir_option( BPFIR_OPT_POOL, $type ), array(), '', 'no' );
		add_option( bpfir_option( BPFIR_OPT_QUEUE, $type ), array(), '', 'no' );
		add_option( bpfir_option( BPFIR_OPT_AUTO, $type ), '0' );
	}
}

/**
 * Loads the plugin's classes and wires its hooks. Safe to call more than once.
 */
function bpfir_bootstrap() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;

	require_once BPFIR_DIR . 'includes/class-bpfir-pool.php';
	require_once BPFIR_DIR . 'includes/class-bpfir-assigner.php';
	require_once BPFIR_DIR . 'includes/class-bpfir-auto-assign.php';
	require_once BPFIR_DIR . 'includes/class-bpfir-ajax.php';
	require_once BPFIR_DIR . 'includes/class-bpfir-admin-page.php';
	require_once BPFIR_DIR . 'includes/class-bpfir-list-filter.php';

	$assigners = array();
	foreach ( BPFIR_TYPES as $type ) {
		$assigners[ $type ] = new BPFIR_Assigner( new BPFIR_Pool( $type ) );
		( new BPFIR_Auto_Assign( $assigners[ $type ], $assigners[ $type ]->pool() ) )->register();
	}
	if ( is_admin() ) {
		( new BPFIR_Ajax( $assigners ) )->register();
		( new BPFIR_Admin_Page( $assigners ) )->register();
		( new BPFIR_List_Filter( $assigners ) )->register();
	}
}
