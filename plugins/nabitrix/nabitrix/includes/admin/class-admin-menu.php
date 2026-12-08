<?php
/**
 * Admin menu.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Nabitrix menu and loads each page's assets only on that page.
 */
final class Admin_Menu {

	/**
	 * Dashboard menu slug.
	 */
	const DASHBOARD_SLUG = 'nabitrix';

	/**
	 * Settings page.
	 *
	 * @var Settings_Page
	 */
	private $settings_page;

	/**
	 * Hooks the menu and the settings page.
	 *
	 * @return void
	 */
	public function register() {
		$this->settings_page = new Settings_Page();
		$this->settings_page->register();

		add_action( 'admin_menu', array( $this, 'add_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Registers the menu and its pages. Pages check `manage_options` through the menu capability.
	 *
	 * @return void
	 */
	public function add_menus() {
		$dashboard = new Dashboard_Page();

		add_menu_page(
			__( 'Nabitrix', 'nabitrix' ),
			__( 'Nabitrix', 'nabitrix' ),
			'manage_options',
			self::DASHBOARD_SLUG,
			array( $dashboard, 'render' ),
			'dashicons-chart-area',
			58
		);
		add_submenu_page(
			self::DASHBOARD_SLUG,
			__( 'Nabitrix dashboard', 'nabitrix' ),
			__( 'Dashboard', 'nabitrix' ),
			'manage_options',
			self::DASHBOARD_SLUG,
			array( $dashboard, 'render' )
		);

		$this->settings_page->add_menu();
	}

	/**
	 * Loads assets for the plugin's own pages.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'toplevel_page_' . self::DASHBOARD_SLUG === $hook_suffix ) {
			( new Dashboard_Page() )->enqueue();
		} elseif ( false !== strpos( $hook_suffix, Settings_Page::SLUG ) ) {
			wp_enqueue_style( 'nabitrix-admin', NABITRIX_URL . 'assets/css/admin.css', array(), NABITRIX_VERSION );
		}
	}
}
