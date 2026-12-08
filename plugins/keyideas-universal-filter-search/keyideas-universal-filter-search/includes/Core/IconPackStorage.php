<?php
/**
 * Icon pack filesystem operations.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves built-in icon packs bundled with the plugin.
 *
 * Extensions can provide additional storage implementations separately.
 */
class IconPackStorage {

	const STORAGE_BUILTIN = 'builtin';
	const STORAGE_CUSTOM  = 'custom';

	/**
	 * Return filesystem and URL paths for plugin-bundled icon packs.
	 *
	 * @param string $pack_key Icon pack key.
	 * @return array<string,string>
	 */
	public static function get_builtin_paths( $pack_key = '' ) {
		$pack_key = sanitize_key( $pack_key );
		$base_dir = trailingslashit( KUFS_PLUGIN_PATH . 'assets/icons' );
		$base_url = trailingslashit( KUFS_PLUGIN_URL . 'assets/icons' );

		return array(
			'base_dir' => untrailingslashit( $base_dir ),
			'base_url' => untrailingslashit( $base_url ),
			'dir'      => '' !== $pack_key ? trailingslashit( $base_dir ) . $pack_key : untrailingslashit( $base_dir ),
			'url'      => '' !== $pack_key ? trailingslashit( $base_url ) . $pack_key : untrailingslashit( $base_url ),
			'storage'  => self::STORAGE_BUILTIN,
		);
	}

	/**
	 * Return whether a pack exists in plugin assets.
	 *
	 * @param string $pack_key Icon pack key.
	 * @return bool
	 */
	public static function is_builtin_pack( $pack_key ) {
		$paths = self::get_builtin_paths( $pack_key );

		return '' !== sanitize_key( $pack_key ) && is_dir( $paths['dir'] );
	}
}
