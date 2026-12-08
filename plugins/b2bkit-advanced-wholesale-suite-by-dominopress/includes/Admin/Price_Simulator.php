<?php
/**
 * Price Simulator UX
 *
 * @package B2BKit\Admin
 */

namespace B2BKit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Price_Simulator {

	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
	}

	public function register_menu() {
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Price Simulator', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Price Simulator', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-simulator',
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-simulator"></div>';
	}
}
