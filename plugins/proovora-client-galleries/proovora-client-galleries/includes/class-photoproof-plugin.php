<?php
/**
 * Plugin bootstrap.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component to WordPress.
 */
final class Photoproof_Plugin {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'init', array( 'Photoproof_Shortcodes', 'register' ) );
		add_action( 'init', array( 'Photoproof_Block', 'register' ) );
		add_action( 'rest_api_init', array( 'Photoproof_Rest', 'register' ) );
		add_action( 'plugins_loaded', array( 'Photoproof_Elementor', 'boot' ), 20 );
		Photoproof_Login::hooks();
		Photoproof_Settings::hooks();
		add_filter( 'plugin_action_links_' . plugin_basename( PHOTOPROOF_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Load translations. Hooked on init. WordPress.org supplies language packs
	 * from translate.wordpress.org; this call also picks up any files in /languages.
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'proovora-client-galleries', false, dirname( plugin_basename( PHOTOPROOF_FILE ) ) . '/languages' );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . Photoproof_Settings::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'proovora-client-galleries' ) . '</a>' );
		return $links;
	}
}
