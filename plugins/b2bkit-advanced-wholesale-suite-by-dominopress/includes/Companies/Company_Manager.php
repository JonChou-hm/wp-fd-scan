<?php
/**
 * Company Manager
 *
 * @package B2BKit\Companies
 */

namespace B2BKit\Companies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Company_Manager {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
	}

	/**
	 * Register the Companies submenu.
	 */
	public function register_menu() {
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Companies', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Companies', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-companies',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the Companies page.
	 */
	public function render_page() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-companies"></div>';
	}
}
