<?php
/**
 * Plugin bootstrap and integration registration.
 *
 * @package RemoteMediaBridge
 */

namespace RemoteMediaBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the plugin integrations after WordPress loads.
 *
 * @package RemoteMediaBridge
 */
final class Plugin {

	/**
	 * Start frontend and admin integrations.
	 *
	 * @return void
	 */
	public static function boot() {
		$mapper = new UrlMapper( Settings::get() );
		$media  = new MediaHooks( $mapper );
		$media->register();

		if ( is_admin() ) {
			$admin = new AdminPage();
			$admin->register();
		}
	}
}
