<?php
namespace B2BKit\Quotes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Quote_Manager {

	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
		// Future: Hook for converting quote to order
	}

	public function register_menu() {
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Quotes', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Quotes', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-quotes',
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-quotes"></div>';
	}
}
