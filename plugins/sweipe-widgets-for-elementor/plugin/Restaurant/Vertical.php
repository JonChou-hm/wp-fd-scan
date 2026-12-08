<?php
/**
 * Which vertical this build is (RS-1 §2).
 *
 * A flavor's `flavor.conf` sets FLAVOR_VERTICAL and build-flavor.sh writes it into the
 * staged plugin as `SWEIPE_PLUGIN_VERTICAL`. The single-branded source defines nothing and
 * is `general`. The restaurant post types, widget roles and chrome read this to decide
 * whether they are on by default; nothing is hidden outright, so a general site that wants
 * the menu post type can switch it on in Post Types.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Restaurant;

/**
 * Vertical helper.
 */
final class Vertical {

	/**
	 * Option that overrides the build constant — for a build harness on the source site,
	 * and for a buyer who installs the general edition and runs a restaurant anyway.
	 */
	public const OPTION = 'sweipe_vertical';

	/**
	 * The vertical: `general` or `restaurant` (more to come).
	 *
	 * @return string
	 */
	public static function current(): string {
		$override = get_option( self::OPTION, '' );

		if ( is_string( $override ) && '' !== $override ) {
			return sanitize_key( $override );
		}

		return defined( 'SWEIPE_PLUGIN_VERTICAL' ) ? sanitize_key( (string) SWEIPE_PLUGIN_VERTICAL ) : 'general';
	}

	/**
	 * Whether this is the restaurant edition.
	 *
	 * @return bool
	 */
	public static function is_restaurant(): bool {
		return 'restaurant' === self::current();
	}
}
