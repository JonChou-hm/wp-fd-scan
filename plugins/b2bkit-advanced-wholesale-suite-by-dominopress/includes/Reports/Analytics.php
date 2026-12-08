<?php
/**
 * B2B Analytics
 *
 * @package B2BKit\Reports
 */

namespace B2BKit\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Analytics {

	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
	}

	public function register_menu() {
		// Example of where the React app could mount for Analytics
		// We've already implemented the dashboard in B2BKitAdmin.jsx, so this would be a submenu
		add_submenu_page(
			'b2bkit',
			__( 'B2B Analytics', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Analytics', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-analytics',
			array( $this, 'render_analytics' )
		);
	}

	public function render_analytics() {
		echo '<div id="b2bkit-admin-root" data-page="b2bkit-analytics"></div>';
	}
}
