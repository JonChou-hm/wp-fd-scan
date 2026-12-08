<?php
/**
 * Fired during plugin deactivation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager_Deactivator {

	/**
	 * Runs on deactivation:
	 * Flushes rewrite rules cleanly.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}
