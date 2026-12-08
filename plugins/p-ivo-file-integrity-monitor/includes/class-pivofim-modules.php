<?php
defined( 'ABSPATH' ) || exit;

/**
 * Extension point for optional modules; empty in this package.
 *
 * Hook-up point for feature modules, called once from Pivofim_Plugin::run()
 * after the core classes are loaded.
 */
class Pivofim_Modules {

	public static function register() {
	}
}
