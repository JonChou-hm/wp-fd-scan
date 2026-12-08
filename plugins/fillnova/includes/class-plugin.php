<?php
/**
 * Main plugin bootstrap.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Plugin
 */
final class Fillnova_Plugin {

	/**
	 * Instance.
	 *
	 * @var Fillnova_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return Fillnova_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( 'Fillnova_Forms', 'register_post_type' ) );
		add_action( 'init', array( 'Fillnova_Install', 'maybe_upgrade' ), 5 );

		Fillnova_Submission::init();
		Fillnova_REST::init();
		Fillnova_Share::init();
		Fillnova_Block::init();
		Fillnova_MCP::init();
		Fillnova_Login::init();

		if ( is_admin() ) {
			Fillnova_Admin::init();
			Fillnova_Settings::init();
		}

		/**
		 * Fires when Fillnova is fully loaded. Pro and add-ons hook here.
		 */
		do_action( 'fillnova_loaded' );
	}
}
