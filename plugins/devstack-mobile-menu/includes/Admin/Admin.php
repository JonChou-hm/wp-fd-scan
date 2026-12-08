<?php
/**
 * DS Mobile Menu — Admin Bootstrap
 *
 * Registers all admin menu pages and sub-pages, and conditionally enqueues
 * admin assets only on the plugin's own pages.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin panel bootstrap.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class Admin {

	/**
	 * Main menu page slug.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	private const MENU_SLUG = 'devstack-mobile-menu';

	/**
	 * Array of registered admin page hook suffixes.
	 *
	 * @since 1.1.0
	 * @var   array<string>
	 */
	private array $page_hooks = array();

	/**
	 * Register all admin menu and sub-menu pages.
	 *
	 * Hooked to admin_menu (priority 10).
	 *
	 * @since 1.0.0
	 */
	public function register_pages(): void {
		$dashboard = new Dashboard();

		$this->page_hooks[] = add_menu_page(
			esc_html__( 'DS Mobile Menu', 'devstack-mobile-menu' ),
			esc_html__( 'DS Mobile Menu', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG,
			array( $dashboard, 'render' ),
			$this->get_menu_icon(),
			58
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Dashboard', 'devstack-mobile-menu' ),
			esc_html__( 'Dashboard', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG,
			array( $dashboard, 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Menu Builder', 'devstack-mobile-menu' ),
			esc_html__( 'Menu Builder', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-builder',
			array( new MenuBuilder(), 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Appearance', 'devstack-mobile-menu' ),
			esc_html__( 'Appearance', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-appearance',
			array( new Customizer(), 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Layouts', 'devstack-mobile-menu' ),
			esc_html__( 'Layouts', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-layouts',
			array( new LayoutPicker(), 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Visibility', 'devstack-mobile-menu' ),
			esc_html__( 'Visibility', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-visibility',
			array( new VisibilitySettings(), 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'Import & Export', 'devstack-mobile-menu' ),
			esc_html__( 'Import & Export', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-import-export',
			array( new ImportExport(), 'render' )
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			esc_html__( 'System Info', 'devstack-mobile-menu' ),
			esc_html__( 'System Info', 'devstack-mobile-menu' ),
			'manage_options',
			self::MENU_SLUG . '-system-info',
			array( new SystemInfo(), 'render' )
		);
	}

	/**
	 * Enqueue admin assets only on DS Mobile Menu admin pages.
	 *
	 * Hooked to admin_enqueue_scripts (priority 10).
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix The current page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! $this->is_plugin_page( $hook_suffix ) ) {
			return;
		}

		// WP Color Picker (bundled).
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );

		// jQuery UI Sortable (bundled with WP — used for drag-and-drop in Menu Builder).
		wp_enqueue_script( 'jquery-ui-sortable' );

		// Admin stylesheet.
		wp_enqueue_style(
			'dsmm-admin',
			DSMM_ASSETS_URL . 'css/admin.css',
			array( 'wp-color-picker' ),
			DSMM_VERSION
		);

		// Google Fonts — Inter (loaded in admin only, not front-end).
		wp_enqueue_style(
			'dsmm-admin-fonts',
			'https://fonts.googleapis.com/css2?family=Inter:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap',
			array(),
			DSMM_VERSION
		);

		// Admin JavaScript.
		wp_enqueue_script(
			'dsmm-admin',
			DSMM_ASSETS_URL . 'js/admin.js',
			array( 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ),
			DSMM_VERSION,
			true
		);

		// Localise admin JS.
		wp_localize_script(
			'dsmm-admin',
			'dsmmAdmin',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'dsmm_admin_nonce' ),
				'pluginUrl'      => DSMM_URL,
				'assetsUrl'      => DSMM_ASSETS_URL,
				'saving'         => esc_html__( 'Saving…', 'devstack-mobile-menu' ),
				'saved'          => esc_html__( 'Saved!', 'devstack-mobile-menu' ),
				'error'          => esc_html__( 'An error occurred. Please try again.', 'devstack-mobile-menu' ),
				'confirmReset'   => esc_html__( 'Are you sure you want to reset all settings to defaults? This cannot be undone.', 'devstack-mobile-menu' ),
				'confirmDelete'  => esc_html__( 'Delete this item?', 'devstack-mobile-menu' ),
				'exportFilename' => 'dsmm-settings-' . gmdate( 'Y-m-d' ) . '.json',
				'addItemLabel'   => esc_html__( 'New Item', 'devstack-mobile-menu' ),
			)
		);

		/**
		 * Fires after the DS Mobile Menu admin assets have been enqueued.
		 * Allows developers to enqueue their own admin CSS/JS.
		 *
		 * @since 1.0.0
		 * @param string $hook_suffix The current admin page.
		 */
		do_action( 'dsmm_admin_enqueue_scripts', $hook_suffix );
	}

	/**
	 * Add action links to the Plugins page.
	 *
	 * @since 1.1.0
	 * @param array<string> $links Array of plugin action links.
	 * @return array<string>
	 */
	public function add_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) . '">' . esc_html__( 'Settings', 'devstack-mobile-menu' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Check whether the current page is one of our admin pages.
	 *
	 * @since  1.0.0
	 *
	 * @param  string $hook_suffix Current page hook suffix.
	 * @return bool
	 */
	private function is_plugin_page( string $hook_suffix ): bool {
		return in_array( $hook_suffix, $this->page_hooks, true );
	}

	/**
	 * Get the SVG icon for the admin menu as a base64-encoded data URI.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	private function get_menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none">'
			. '<rect x="1" y="13" width="18" height="6" rx="3" fill="#a7aaad"/>'
			. '<circle cx="5" cy="16" r="1.2" fill="#1d2327"/>'
			. '<circle cx="10" cy="16" r="1.2" fill="#1d2327"/>'
			. '<circle cx="15" cy="16" r="1.2" fill="#1d2327"/>'
			. '<rect x="4" y="2" width="12" height="8" rx="2" fill="#a7aaad" opacity="0.45"/>'
			. '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}

