<?php
/**
 * Module registry.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Reads the module list and hands its classes to the plugin.
 *
 * A module is one self-contained feature: a class that registers its hooks
 * and a class that adds its settings to the settings page. The list in
 * modules.php names both. Nothing is discovered: a module that is not listed
 * does not exist for the plugin.
 *
 * @since 1.1.4
 */
final class Modules {

	/**
	 * The module list, read once per request.
	 *
	 * @since 1.1.4
	 * @var array<string,array<string,mixed>>|null
	 */
	private static $list = null;

	/**
	 * The settings panels, created once per request.
	 *
	 * @since 1.1.4
	 * @var Modules\Panel[]|null
	 */
	private static $panels = null;

	/**
	 * Returns the module list.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,array<string,mixed>> Modules keyed by id.
	 */
	public static function all() {

		if ( null === self::$list ) {
			$list       = require dirname( __DIR__ ) . '/modules.php';
			self::$list = is_array( $list ) ? $list : array();
		}

		return self::$list;
	}

	/**
	 * Tells whether a module is part of this plugin.
	 *
	 * @since 1.1.4
	 *
	 * @param string $id Module id.
	 * @return bool True if the module is listed.
	 */
	public static function has( $id ) {
		return isset( self::all()[ $id ] );
	}

	/**
	 * Returns the feature classes of the modules.
	 *
	 * @since 1.1.4
	 *
	 * @return string[] Class names that extend Modules\Feature.
	 */
	public static function features() {

		$classes = array();

		foreach ( self::all() as $module ) {
			if ( ! empty( $module['feature'] ) ) {
				$classes[] = $module['feature'];
			}
		}

		return $classes;
	}

	/**
	 * Returns the settings panels of the modules.
	 *
	 * @since 1.1.4
	 *
	 * @return Modules\Panel[] One panel per module that has settings.
	 */
	public static function panels() {

		if ( null === self::$panels ) {

			self::$panels = array();

			foreach ( self::all() as $module ) {
				if ( ! empty( $module['panel'] ) ) {
					self::$panels[] = new $module['panel']();
				}
			}
		}

		return self::$panels;
	}

	/**
	 * Calls a static method on the feature class of every module.
	 *
	 * @since 1.1.4
	 *
	 * @param string $method One of the methods Modules\Feature declares.
	 */
	public static function call( $method ) {

		foreach ( self::features() as $class ) {
			call_user_func( array( $class, $method ) );
		}
	}

	/**
	 * Returns the boolean switches the modules add, as 'group.key' => class.
	 *
	 * @since 1.1.4
	 *
	 * @return array<string,string> Feature class names keyed by setting path.
	 */
	public static function switches() {

		$map = array();

		foreach ( self::features() as $class ) {
			$map += call_user_func( array( $class, 'switches' ) );
		}

		return $map;
	}

	/**
	 * Runs the deactivation step of every module.
	 *
	 * @since 1.1.4
	 */
	public static function deactivate() {
		self::call( 'deactivate' );
	}
}
