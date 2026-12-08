<?php
/**
 * Plugin bootstrap.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component to WordPress hooks.
 */
final class Astroblob_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Astroblob_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Astroblob_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Register the stylesheet first so block.json can reference its handle.
		add_action( 'init', array( 'Astroblob_Renderer', 'register_assets' ), 5 );
		add_action( 'init', array( 'Astroblob_Gallery_Renderer', 'register_assets' ), 5 );
		add_action( 'init', array( 'Astroblob_Shortcode', 'register' ) );
		add_action( 'init', array( 'Astroblob_Block', 'register' ) );
		add_action( 'init', array( 'Astroblob_Gallery_Shortcode', 'register' ) );
		add_action( 'init', array( 'Astroblob_Gallery_Block', 'register' ) );

		// Gallery refresh in WP-Cron (never during a visitor's page view, except the very first fetch).
		add_action( Astroblob_Gallery::CRON_HOOK, array( 'Astroblob_Gallery', 'cron_refresh_all' ) );
		add_action( Astroblob_Gallery::REFRESH_HOOK, array( 'Astroblob_Gallery', 'cron_refresh_one' ) );

		if ( is_admin() ) {
			Astroblob_Settings::init();
		}
	}
}
