<?php
/**
 * Base class of a module's feature loader.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Registers what a module does outside the settings page.
 *
 * Every method is optional. load() runs on every request and registers hooks
 * only where the stored settings ask for them. The uninstall methods run
 * without the plugin being loaded and use WordPress functions only.
 *
 * @since 1.1.4
 */
abstract class Feature {

	/**
	 * Registers the module's hooks for the stored settings.
	 *
	 * @since 1.1.4
	 */
	public static function load() {
	}

	/**
	 * Returns the module's plain boolean switches.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,string> Feature class names keyed by 'group.key'.
	 */
	public static function switches() {
		return array();
	}

	/**
	 * Runs when the plugin is deactivated.
	 *
	 * @since 1.1.4
	 */
	public static function deactivate() {
	}

	/**
	 * Removes the module's data from the current site when the plugin is deleted.
	 *
	 * @since 1.1.4
	 */
	public static function uninstall_site() {
	}

	/**
	 * Removes what the module stored outside the database when the plugin is deleted.
	 *
	 * @since 1.1.4
	 */
	public static function uninstall() {
	}
}
