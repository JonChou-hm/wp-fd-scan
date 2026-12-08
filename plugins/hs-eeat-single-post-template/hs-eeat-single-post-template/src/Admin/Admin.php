<?php
/**
 * Admin area (wp-admin): CSS/JS and the Settings link on the Plugins screen.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Admin;

use HelloSatya\EEATPostTemplate\Api;
use HelloSatya\EEATPostTemplate\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Admin area.
 */
class Admin extends Api {

	/**
	 * Register admin hooks.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EEAT_PT_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Load admin CSS/JS on this plugin's screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		$screen      = get_current_screen();
		$is_settings = 'settings_page_' . Settings::PAGE === $hook_suffix;
		$is_editor   = $screen && 'post' === $screen->base && in_array( $screen->post_type, Data::post_types(), true );

		if ( ! $is_settings && ! $is_editor ) {
			return;
		}

		$deps = array( 'jquery' );
		if ( $is_settings ) {
			wp_enqueue_style( 'wp-color-picker' );
			$deps[] = 'wp-color-picker';
		}
		wp_enqueue_style( 'eeat-pt-admin', self::asset_url( 'assets/css/admin.css' ), array(), self::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'eeat-pt-admin', self::asset_url( 'assets/js/admin.js' ), $deps, self::asset_version( 'assets/js/admin.js' ), true );
	}

	/**
	 * Add "Settings" next to Deactivate on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function add_settings_link( $links ) {
		$url = admin_url( 'options-general.php?page=' . Settings::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'hs-eeat-single-post-template' ) . '</a>' );
		return $links;
	}
}
