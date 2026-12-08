<?php
/**
 * Price Debugger UX
 *
 * @package B2BKit\Admin
 */

namespace B2BKit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Price_Debugger {

	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
	}

	public function register_menu() {
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Price Debugger', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Price Debugger', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-debugger',
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-debugger"></div>';
	}
}
