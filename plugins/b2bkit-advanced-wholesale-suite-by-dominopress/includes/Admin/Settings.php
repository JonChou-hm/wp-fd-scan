<?php
/**
 * Settings Framework
 *
 * @package B2BKit\Admin
 */

namespace B2BKit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	/**
	 * Initialize settings hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 100 ); // High priority to run after other modules
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	public function enqueue_scripts( $hook ) {
		if ( isset( $_GET['page'] ) && strpos( $_GET['page'], 'b2bkit-' ) === 0 ) {
			$admin_js_path = B2BKIT_PLUGIN_DIR . 'assets/admin.js';
			$version = file_exists( $admin_js_path ) ? filemtime( $admin_js_path ) : B2BKIT_VERSION;
			
			wp_enqueue_script(
				'b2bkit-admin-react',
				B2BKIT_PLUGIN_URL . 'assets/admin.js',
				array( 'wp-element' ),
				$version,
				true
			);

			wp_localize_script( 'b2bkit-admin-react', 'b2bKitData', array(
				'apiUrl' => esc_url_raw( rest_url( 'b2bkit/v1/' ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'page'   => sanitize_text_field( $_GET['page'] )
			) );
		}
	}

	/**
	 * Register the main B2BKit menu and submenus.
	 */
	public function register_menu() {
		// Main Menu
		add_menu_page(
			__( 'B2BKit', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'B2BKit', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-store',
			55
		);

		// 1. Dashboard
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Dashboard', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Dashboard', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-dashboard',
			array( $this, 'render_dashboard' )
		);

		// 1.5 Purchase Lists
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Purchase Lists', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Purchase Lists', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'edit.php?post_type=b2bkit_purchase_list'
		);

		// 2. Companies (PHP Native)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Companies', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Companies', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-companies',
			array( new \B2BKit\Companies\Company_Manager(), 'render_page' )
		);

		// 3. Pricing & Promotions (React)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Pricing Rules', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Pricing Rules', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-pricing',
			array( $this, 'render_react_shell' )
		);

		// 4. Quotes (PHP Native)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Quotes', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Quotes', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-quotes',
			array( new \B2BKit\Quotes\Quote_Manager(), 'render_page' )
		);

		// 5. Reports (React)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Reports', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Reports', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-reports',
			array( $this, 'render_react_shell' )
		);

		// 6. Tools & Diagnostics (React)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Tools', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Tools', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-diagnostics',
			array( $this, 'render_react_shell' )
		);

		// 7. Settings (React)
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Settings', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Settings', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-settings',
			array( $this, 'render_react_shell' )
		);
	}

	/**
	 * Register settings with the Settings API.
	 */
	public function register_settings() {
		register_setting( 'b2bkit_general_settings', 'b2bkit_store_mode' );
	}

	/**
	 * Render the Dashboard page.
	 */
	public function render_dashboard() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-dashboard"></div>';
	}

	/**
	 * Render the React shell for any generic page.
	 */
	public function render_react_shell() {
		$page = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : 'b2bkit-dashboard';
		echo '<div id="b2bkit-admin-root" data-page="' . esc_attr($page) . '"></div>';
	}
}
