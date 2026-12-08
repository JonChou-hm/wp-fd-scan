<?php
/**
 * RM24 Hub – loader.
 *
 * Every RM24 plugin ships a copy of this folder. Each copy registers itself
 * here; on `plugins_loaded` the newest version is loaded exactly once, so the
 * menu and dashboard always come from the most recent RM24 plugin installed.
 *
 * Keep this file small and backward compatible: an older plugin's copy of it
 * may be the one that runs the selection.
 *
 * @package RM24_Hub
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $GLOBALS['rm24_hub_candidates'] ) || ! is_array( $GLOBALS['rm24_hub_candidates'] ) ) {
	$GLOBALS['rm24_hub_candidates'] = array();
}
$GLOBALS['rm24_hub_candidates'][] = array(
	'version' => '1.0.0',
	'dir'     => __DIR__,
);

if ( ! function_exists( 'rm24_hub_boot' ) ) {
	/**
	 * Load the newest registered RM24 Hub.
	 */
	function rm24_hub_boot() {
		if ( class_exists( 'RM24_Hub', false ) ) {
			return;
		}
		$best = null;
		foreach ( (array) $GLOBALS['rm24_hub_candidates'] as $candidate ) {
			if ( ! is_array( $candidate ) || empty( $candidate['dir'] ) || empty( $candidate['version'] ) ) {
				continue;
			}
			if ( null === $best || version_compare( $candidate['version'], $best['version'], '>' ) ) {
				$best = $candidate;
			}
		}
		if ( $best && file_exists( $best['dir'] . '/class-rm24-hub.php' ) ) {
			require_once $best['dir'] . '/class-rm24-hub.php';
			RM24_Hub::init( $best['dir'] );
		}
	}
	add_action( 'plugins_loaded', 'rm24_hub_boot', -100 );
}
