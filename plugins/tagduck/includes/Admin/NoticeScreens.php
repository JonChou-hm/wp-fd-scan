<?php
/**
 * Where TagDuck's problem notices may appear.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Key, version and library problems are shown on the Dashboard, Plugins, Media (library and Add New
 * Media File) and TagDuck screens only, not on every admin page. Network admin screens are never
 * listed: the notices belong to one site.
 */
final class NoticeScreens {

	/** WP_Screen ids besides the TagDuck ones (any id containing "tagduck"). */
	private const IDS = array( 'dashboard', 'plugins', 'upload', 'media' );

	/**
	 * Whether the current admin screen may show a problem notice.
	 *
	 * @return bool
	 */
	public static function allowed(): bool {
		$id = self::id();

		return null !== $id && ( in_array( $id, self::IDS, true ) || false !== strpos( $id, 'tagduck' ) );
	}

	/**
	 * Whether the current admin screen is one of TagDuck's own.
	 *
	 * @return bool
	 */
	public static function is_tagduck(): bool {
		$id = self::id();

		return null !== $id && false !== strpos( $id, 'tagduck' );
	}

	/**
	 * Id of the current admin screen, or null before there is one.
	 *
	 * @return string|null
	 */
	private static function id(): ?string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return is_object( $screen ) ? (string) $screen->id : null;
	}
}
