<?php
/**
 * Edition of the plugin.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Names the edition of the plugin that is installed.
 *
 * Every edition uses the same option, capability and page slug, so a site
 * keeps its settings when it changes edition.
 *
 * @since 0.42.0
 */
final class Edition {

	/**
	 * Returns the plugin's name as shown in the menu and on its settings page.
	 *
	 * The main plugin file defines the name. It is not translated, because it
	 * is read before `init`, when translations must not be loaded yet.
	 *
	 * @since 0.42.0
	 *
	 * @return string Plugin name of this edition.
	 */
	public static function name() {
		return defined( 'LAZYBEE_ADMIN_NAME' ) ? LAZYBEE_ADMIN_NAME : 'Lazybee Admin';
	}

	/**
	 * Returns the product name as shown wherever the installed plugins are listed.
	 *
	 * @since 0.43.0
	 *
	 * @return string Product name of this edition.
	 */
	public static function product() {
		return self::name();
	}
}
