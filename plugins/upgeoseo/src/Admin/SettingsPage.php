<?php
/**
 * Settings → UPGeoSEO.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * The settings screen, for users with manage_options. It renders a root element; the admin script, built from
 * assets/src/admin, mounts the settings app into it. Its assets load on this screen only.
 */
final class SettingsPage {

	/**
	 * Page slug: options-general.php?page=upgeoseo.
	 */
	const SLUG = 'upgeoseo';

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'upgeoseo-admin';

	/**
	 * The element the admin script mounts into.
	 */
	const ROOT_ID = 'upgeoseo-settings';

	/**
	 * Adds the screen under Settings. Runs on admin_menu.
	 */
	public static function register(): void {
		$hook_suffix = add_options_page(
			self::title(),
			self::title(),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook_suffix ) {
			add_action( 'load-' . $hook_suffix, array( self::class, 'load' ) );
		}
	}

	/**
	 * Runs when the screen loads: only then are the assets enqueued.
	 */
	public static function load(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueues the admin script with the dependencies its build recorded, and its translations.
	 */
	public static function enqueue(): void {
		$asset_file = dirname( UPGEOSEO_FILE ) . '/build/admin.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'build/admin.js', UPGEOSEO_FILE ),
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::HANDLE, 'upgeoseo' );
		wp_enqueue_style( 'wp-components' );
	}

	/**
	 * The screen's title, in the menu, the browser tab and the heading.
	 */
	private static function title(): string {
		return __( 'UPGeoSEO', 'upgeoseo' );
	}

	/**
	 * Prints the screen: its title and the root element the script mounts into.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="wrap"><h1>%1$s</h1><div id="%2$s"></div></div>',
			esc_html( self::title() ),
			esc_attr( self::ROOT_ID )
		);
	}
}
